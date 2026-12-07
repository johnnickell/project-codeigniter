<?php

declare(strict_types=1);

namespace Tooling;

use InvalidArgumentException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * Class Planning
 */
final class Planning
{
    public const KINDS = ['epics' => 'EPIC', 'tickets' => 'TICKET', 'tasks' => 'TASK'];
    public const TERMINAL = ['done', 'wontfix'];
    public const LINK = '~!?\[[^\]]*\]\(([^\s)]+)\)~u';
    public const MAP = '~^\*\*Label:\*\*.*wayfinder:map~m';

    private const STATUSES = [
        'needs-triage', 'needs-info', 'ready-for-agent', 'ready-for-human', 'in-progress', 'done', 'wontfix'
    ];
    private const BLOCK = '~<!-- planning:([a-z-]+) -->\n.*?<!-- /planning:\1 -->~s';

    /** @var array<string, array{string, array<string, string>}> */
    private array $records = [];
    /** @var list<string> */
    private array $errors = [];

    /**
     * Finds Markdown inputs in deterministic path order, without following directory links
     *
     * @return list<string>
     */
    public static function files(string $directory, string $prefix = ''): array
    {
        $files = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory)) as $file) {
            if (
                $file instanceof SplFileInfo && $file->isFile() && $file->getExtension() === 'md'
                && str_starts_with($file->getFilename(), $prefix)
            ) {
                $files[] = $file->getPathname();
            }
        }
        sort($files, SORT_STRING);

        return $files;
    }

    /**
     * Reads normalized Markdown without writing it
     */
    public static function text(string $path): string
    {
        return str_replace(["\r\n", "\r"], "\n", Storage::read($path));
    }

    /**
     * Reads a field from a Wayfinder record
     */
    public static function field(string $path, string $field): string
    {
        preg_match('~^\*\*'.preg_quote($field, '~').':\*\*\s*(.*?)$~mu', self::text($path), $matches);

        return trim($matches[1] ?? '');
    }

    /**
     * Lists local Markdown link targets without resolving fragments
     *
     * @return list<string>
     */
    public static function links(string $text): array
    {
        if (preg_match_all(self::LINK, $text, $matches) === false) {
            throw new RuntimeException('Invalid UTF-8 in planning Markdown.');
        }

        return $matches[1];
    }

    /**
     * Lists TASK dependency IDs in declared order
     *
     * @param array<string, string> $data
     *
     * @return list<string>
     */
    public static function dependencies(array $data): array
    {
        return array_values(array_filter(
            array_map(trim(...), explode(',', $data['blocked_by'] ?? '')),
            static fn (string $value): bool => $value !== ''
        ));
    }

    /**
     * Identifies an archive record or view
     */
    public static function archived(string $path): bool
    {
        return str_contains($path, '/archive/');
    }

    /**
     * Validates metadata and links, then checks or writes deterministic views
     */
    public function run(bool $writing): int
    {
        $this->load();
        $decisions = self::files('planning/wayfinder/tickets', 'WF-');
        $this->validateDecisions($decisions);
        $this->validateLinks();
        if ($this->errors === []) {
            $closures = $this->completeParents();
            if (!$writing && $closures !== []) {
                $this->errors[] = 'parent completion out of sync; run ./bin/planning-check --write';
            }
            $pending = $this->views($writing, $writing ? $closures : [], $decisions);
            if ($this->errors === []) {
                foreach ($pending as $path => $text) {
                    Storage::write($path, $text);
                }
            }
        }
        if ($this->errors !== []) {
            fwrite(STDOUT, "Planning validation failed:\n- ".implode("\n- ", $this->errors)."\n");

            return 1;
        }
        $active = count(array_filter($this->records, static fn (array $record): bool =>
            !in_array($record[1]['status'], self::TERMINAL, true)));
        printf(
            "Planning validation passed: %d records, %d active; generated views %s\n",
            count($this->records),
            $active,
            $writing ? 'refreshed' : 'current'
        );

        return 0;
    }

    /**
     * Reads simple key-value frontmatter with unique keys
     *
     * @return array<string, string>
     */
    private function frontmatter(string $path): array
    {
        $text = self::text($path);
        if (!str_starts_with($text, "---\n") || !str_contains(substr($text, 4), "\n---\n")) {
            throw new InvalidArgumentException('missing frontmatter');
        }
        $values = [];
        foreach (explode("\n", explode("\n---\n", substr($text, 4), 2)[0]) as $line) {
            [$key, $value] = array_pad(explode(':', $line, 2), 2, null);
            $key = trim($key);
            if ($value === null || isset($values[$key])) {
                throw new InvalidArgumentException('invalid or duplicate frontmatter field: '.$line);
            }
            $values[$key] = trim($value);
        }

        return $values;
    }

    /**
     * Loads live and archived records and checks their parent and blocker graph
     */
    private function load(): void
    {
        foreach (self::KINDS as $directory => $kind) {
            foreach (self::files('planning/'.$directory) as $path) {
                $name = basename($path);
                if (str_starts_with($name, '_') || in_array($name, ['README.md', 'BOARD.md'], true)) {
                    continue;
                }
                try {
                    $data = $this->frontmatter($path);
                    $id = $this->validateRecord($path, $kind, $data);
                    $this->records[$id] = [$path, $data];
                } catch (InvalidArgumentException $error) {
                    $this->errors[] = $path.': '.$error->getMessage();
                }
            }
        }
        foreach ($this->records as $id => [, $data]) {
            $task = str_starts_with($id, 'TASK-');
            $parentKey = $task ? 'ticket' : 'epic';
            $parent = $data[$parentKey] ?? '';
            if (
                $parent !== '' && (!isset($this->records[$parent])
                || !str_starts_with($parent, $task ? 'TICKET-' : 'EPIC-'))
            ) {
                $this->errors[] = "{$id}: invalid {$parentKey} parent {$parent}";
            }
            if ($task && $parent === '' && !in_array($data['kind'] ?? '', ['chore', 'bug'], true)) {
                $this->errors[] = "{$id}: requires a TICKET parent or explicit standalone chore/bug kind";
            }
            if (str_starts_with($id, 'TICKET-') && $parent === '') {
                $this->errors[] = "{$id}: requires an EPIC parent";
            }
            if (isset($data['prd'])) {
                $this->errors[] = "{$id}: legacy prd field must be ticket";
            }
            foreach (self::dependencies($data) as $blocker) {
                if (!isset($this->records[$blocker]) || !str_starts_with($blocker, 'TASK-')) {
                    $this->errors[] = "{$id}: invalid TASK blocker {$blocker}";
                }
            }
        }
        $seen = [];
        foreach (array_keys($this->records) as $id) {
            $this->visit($id, $seen);
        }
    }

    /**
     * Checks one record's identifier, filename and lifecycle fields
     *
     * @param string $path
     * @param string $kind
     * @param array<string, string> $data
     */
    private function validateRecord(string $path, string $kind, array $data): string
    {
        $id = $data['id'] ?? '';
        if (!preg_match('/^'.$kind.'-([0-9]{5})$/D', $id, $matches)) {
            throw new InvalidArgumentException("invalid {$kind} identifier: {$id}");
        }
        if (basename($path) !== $matches[1].'-'.$kind.'.md') {
            throw new InvalidArgumentException('filename and identifier disagree');
        }
        if (isset($this->records[$id])) {
            throw new InvalidArgumentException('duplicate identifier: '.$id);
        }
        if (!in_array($data['status'] ?? '', self::STATUSES, true) || ($data['title'] ?? '') === '') {
            throw new InvalidArgumentException('missing title or invalid status');
        }
        $order = $data['order'] ?? '';
        if ($order !== '' && (!ctype_digit($order) || (int) $order < 1)) {
            throw new InvalidArgumentException('order must be a positive integer');
        }
        if (($data['pr'] ?? '') !== '' && !preg_match('~^https://[^\s|)]+/pull/\d+$~Du', $data['pr'])) {
            throw new InvalidArgumentException('pr must be a pull-request URL');
        }
        if (self::archived($path) && !in_array($data['status'], self::TERMINAL, true)) {
            throw new InvalidArgumentException('archived record is not terminal');
        }

        return $id;
    }

    /**
     * Detects a cycle in the TASK blocker graph
     *
     * @param string $id
     * @param array<string, bool> $seen
     *
     * @param-out array<string, bool> $seen
     */
    private function visit(string $id, array &$seen): void
    {
        if (isset($seen[$id])) {
            if (!$seen[$id]) {
                $this->errors[] = 'dependency cycle at '.$id;
            }

            return;
        }
        if (!isset($this->records[$id])) {
            return;
        }
        $seen[$id] = false;
        foreach (self::dependencies($this->records[$id][1]) as $blocker) {
            $this->visit($blocker, $seen);
        }
        $seen[$id] = true;
    }

    /**
     * Checks Wayfinder metadata, map ownership and declared dependencies
     *
     * @param string[] $decisions
     */
    private function validateDecisions(array $decisions): void
    {
        $ids = [];
        $paths = array_map(realpath(...), $decisions);
        foreach ($decisions as $decision) {
            $id = substr(basename($decision), 0, 6);
            if (isset($ids[$id])) {
                $this->errors[] = 'duplicate Wayfinder identifier: '.$id;
            }
            $ids[$id] = true;
            foreach (['Map', 'Status', 'Mode', 'Labels', 'Depends on'] as $field) {
                if (self::field($decision, $field) === '') {
                    $this->errors[] = "{$decision}: missing {$field}";
                }
            }
            $owner = self::links(self::field($decision, 'Map'))[0] ?? null;
            $map = $owner === null ? null : dirname($decision).'/'.$owner;
            if ($map === null || !is_file($map) || !preg_match(self::MAP, self::text($map))) {
                $this->errors[] = $decision.': requires an owning Wayfinder map';
            }
            foreach (self::links(self::field($decision, 'Depends on')) as $target) {
                $dep = realpath(dirname($decision).'/'.$target);
                if ($dep === false || !in_array($dep, $paths, true)) {
                    $this->errors[] = $decision.': invalid Wayfinder dependency '.$target;
                }
            }
        }
    }

    /**
     * Checks local Markdown links and verifies the required scratch ignore
     */
    private function validateLinks(): void
    {
        foreach (self::files('planning') as $path) {
            if (str_starts_with(basename($path), '_')) {
                continue;
            }
            foreach (self::links(self::text($path)) as $target) {
                $destination = explode('#', $target, 2)[0];
                if (
                    str_ends_with($destination, '.md') && !preg_match('~^(/|https?:|mailto:)~', $destination)
                    && !is_file(dirname($path).'/'.$destination)
                ) {
                    $this->errors[] = "{$path}: broken local Markdown link {$target}";
                }
            }
        }
        try {
            Command::capture(['git', 'check-ignore', '-q', '--', '.runs/planning-check']);
        } catch (RuntimeException) {
            $this->errors[] = '.runs/ must be gitignored';
        }
    }

    /**
     * Computes eligible parent closures bottom-up, including archived children
     *
     * @return array<string, string>
     */
    private function completeParents(): array
    {
        $pending = [];
        foreach (['TICKET-' => 'ticket', 'EPIC-' => 'epic'] as $kind => $parentKey) {
            foreach ($this->records as $id => [$path, $data]) {
                if (
                    !str_starts_with($id, $kind) || self::archived($path)
                    || in_array($data['status'], self::TERMINAL, true)
                ) {
                    continue;
                }
                $children = array_filter($this->records, static fn (array $record): bool =>
                    ($record[1][$parentKey] ?? '') === $id);
                if (
                    $children === [] || array_any($children, static fn (array $record): bool =>
                    !in_array($record[1]['status'], self::TERMINAL, true))
                ) {
                    continue;
                }
                $status = array_all($children, static fn (array $record): bool =>
                    $record[1]['status'] === 'wontfix') ? 'wontfix' : 'done';
                [$header, $body] = explode("\n---\n", substr(self::text($path), 4), 2);
                $header = preg_replace('/^status:[^\n]*$/m', 'status: '.$status, $header, 1);
                $pending[$path] = "---\n{$header}\n---\n{$body}";
                $this->records[$id][1]['status'] = $status;
            }
        }

        return $pending;
    }

    /**
     * Checks or updates exactly one marked block per requested projection
     *
     * @param boolean $writing
     * @param array<string, string> $pending
     * @param string[] $decisions
     *
     * @return array<string, string>
     */
    private function views(bool $writing, array $pending, array $decisions): array
    {
        foreach ((new PlanningViews($this->records))->all($decisions) as [$path, $name, $content]) {
            if (!is_file($path)) {
                $this->errors[] = 'missing view: '.$path;
                continue;
            }
            $text = $pending[$path] ?? self::text($path);
            preg_match_all(self::BLOCK, $text, $blocks, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            $matches = array_values(array_filter($blocks, static fn (array $match): bool => $match[1][0] === $name));
            if (count($matches) !== 1) {
                $this->errors[] = "{$path}: requires one planning:{$name} block";
                continue;
            }
            [$original, $offset] = $matches[0][0];
            $expected = "<!-- planning:{$name} -->\n{$content}\n<!-- /planning:{$name} -->";
            if ($original !== $expected) {
                if ($writing) {
                    $pending[$path] = substr_replace($text, $expected, $offset, strlen($original));
                } else {
                    $this->errors[] = "{$path}: stale {$name} view; run ./bin/planning-check --write";
                }
            }
        }

        return $pending;
    }
}
