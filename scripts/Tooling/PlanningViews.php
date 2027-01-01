<?php

declare(strict_types=1);

namespace Tooling;

use Generator;

/**
 * Class PlanningViews
 */
final class PlanningViews
{
    /**
     * Constructs PlanningViews
     *
     * @param array<string, array{string, array<string, string>}> $records
     */
    public function __construct(private readonly array $records)
    {
    }

    /**
     * Generates all marked planning projections without writing any files
     *
     * @param string[] $decisions
     *
     * @return Generator<int, array{string, string, string}>
     */
    public function all(array $decisions): Generator
    {
        $records = $this->records;
        ksort($records, SORT_STRING);
        $live = array_filter($records, static fn (array $record): bool => !Planning::archived($record[0]));
        $board = 'planning/tasks/BOARD.md';
        $tasks = array_filter(
            $live,
            static fn (string $id): bool => str_starts_with($id, 'TASK-')
                && !in_array($live[$id][1]['status'], Planning::TERMINAL, true),
            ARRAY_FILTER_USE_KEY
        );
        $rank = static fn (string $id): array => [(int) (($tasks[$id][1]['order'] ?? '') ?: 999999), $id];
        uksort($tasks, static fn (string $a, string $b): int => $rank($a) <=> $rank($b));
        yield [$board, 'board', $this->board($board, $tasks)];
        foreach (Planning::KINDS as $directory => $kind) {
            foreach ([false, true] as $archived) {
                $source = 'planning/'.$directory.($archived ? '/archive' : '').'/README.md';
                $rows = [];
                foreach ($records as $id => [$path, $data]) {
                    if (!str_starts_with($id, $kind.'-') || Planning::archived($path) !== $archived) {
                        continue;
                    }
                    $parent = ($data['ticket'] ?? '') ?: ($data['epic'] ?? '');
                    $rows[] = [
                        self::link($source, $path, $id), self::cell($data['title']), self::cell($data['status']),
                        $parent === '' ? '—' : self::link($source, $records[$parent][0], $parent)
                    ];
                }
                yield [$source, 'records', self::table(['ID', 'Title', 'Status', 'Parent'], $rows)];
            }
        }
        yield from $this->roadmap($live, $records);
        yield from $this->wayfinder($decisions);
    }

    /**
     * Formats a Markdown table cell and represents empty values consistently
     */
    private static function cell(string $value): string
    {
        return $value === '' ? '—' : str_replace(['|', "\n"], ['&#124;', ' '], $value);
    }

    /**
     * Links a record relative to the generated view containing it
     */
    private static function link(string $source, string $target, string $label): string
    {
        $from = explode('/', dirname($source));
        $to = explode('/', $target);
        if (str_starts_with($target, '/')) {
            $from = explode('/', realpath(dirname($source)) ?: dirname($source));
        }
        while ($from !== [] && $from[0] === $to[0]) {
            array_shift($from);
            array_shift($to);
        }

        return '['.self::cell($label).']('.str_repeat('../', count($from)).implode('/', $to).')';
    }

    /**
     * Builds a deterministic Markdown table including its empty-state row
     *
     * @param string[] $header
     * @param string[][] $rows
     */
    private static function table(array $header, array $rows): string
    {
        if ($rows === []) {
            $rows[] = ['None', ...array_fill(0, count($header) - 1, '—')];
        }
        $line = static fn (array $row): string => '| '.implode(' | ', $row).' |';

        return implode("\n", [$line($header), '|'.str_repeat('---|', count($header)), ...array_map($line, $rows)]);
    }

    /**
     * Generates the Board with open blockers and parent links
     *
     * @param string $board
     * @param array<string, array{string, array<string, string>}> $tasks
     */
    private function board(string $board, array $tasks): string
    {
        $groups = array_fill_keys([
            'Active Work', 'Ready Frontier', 'Waiting', 'Needs Info', 'Human Action', 'Needs Triage'
        ], []);
        foreach ($tasks as $id => [$path, $data]) {
            $blockers = array_filter(Planning::dependencies($data), fn (string $key): bool =>
                !in_array($this->records[$key][1]['status'], Planning::TERMINAL, true));
            $status = $data['status'];
            $group = match ($status) {
                'in-progress' => 'Active Work',
                'needs-info' => 'Needs Info',
                'ready-for-human' => 'Human Action',
                'needs-triage' => 'Needs Triage',
                default => $blockers === [] ? 'Ready Frontier' : 'Waiting'
            };
            $parent = $data['ticket'] ?? '';
            $parentLabel = $parent === '' ? '— (standalone '.($data['kind'] ?? 'task').')' : self::link(
                $board,
                $this->records[$parent][0],
                $parent.' — '.$this->records[$parent][1]['title']
            );
            $pr = $data['pr'] ?? '';
            $groups[$group][] = [
                self::cell($data['order'] ?? ''), self::link($board, $path, $id), self::cell($data['title']),
                $parentLabel, self::cell($status),
                implode(', ', array_map(fn (string $key): string =>
                    self::link($board, $this->records[$key][0], $key), $blockers)) ?: '—',
                $pr === '' ? '—' : '[PR #'.basename($pr).']('.$pr.')'
            ];
        }
        $sections = [];
        foreach (array_filter($groups) as $name => $rows) {
            $sections[] = '## '.$name."\n\n".self::table(
                ['Order', 'TASK ID', 'Title', 'Parent TICKET', 'Status', 'Blocked by', 'PR'],
                $rows
            );
        }

        return $sections === [] ? 'No open TASKs.' : implode("\n\n", $sections);
    }

    /**
     * Generates the Roadmap, decomposition frontiers and live parent child tables
     *
     * @param array<string, array{string, array<string, string>}> $live
     * @param array<string, array{string, array<string, string>}> $records
     *
     * @return Generator<int, array{string, string, string}>
     */
    private function roadmap(array $live, array $records): Generator
    {
        $roadmap = 'planning/ROADMAP.md';
        $epics = $openEpics = $openTickets = [];
        foreach ($live as $id => [$path, $data]) {
            if (str_starts_with($id, 'TASK-')) {
                continue;
            }
            $epic = str_starts_with($id, 'EPIC-');
            $key = $epic ? 'epic' : 'ticket';
            if ($epic) {
                $epics[] = [self::link($roadmap, $path, $id), self::cell($data['title']),
                    self::cell($data['target'] ?? ''), self::cell($data['status'])];
            }
            $children = array_filter($live, static fn (array $record): bool => ($record[1][$key] ?? '') === $id);
            if ($children === [] && !in_array($data['status'], Planning::TERMINAL, true)) {
                $row = [self::link($roadmap, $path, $id), self::cell($data['title'])];
                if ($epic) {
                    $openEpics[] = [...$row, self::cell($data['status'])];
                } else {
                    $parent = $data['epic'];
                    $openTickets[] = [...$row, self::link($roadmap, $records[$parent][0], $parent),
                        self::cell($data['status'])];
                }
            }
            $rows = [];
            foreach ($records as $childId => [$child, $meta]) {
                if (($meta[$key] ?? '') === $id) {
                    $rows[] = [self::link($path, $child, $childId), self::cell($meta['title']),
                        self::cell($meta['status'])];
                }
            }
            yield [$path, 'children', self::table(['ID', 'Title', 'Status'], $rows)];
        }
        yield [$roadmap, 'epics', self::table(['EPIC ID', 'Title', 'Target', 'Status'], $epics)];
        $epicTable = self::table(['EPIC ID', 'Title', 'Status'], $openEpics);
        $ticketTable = self::table(['TICKET ID', 'Title', 'Parent EPIC', 'Status'], $openTickets);
        $frontier = "### EPICs without TICKETs\n\n{$epicTable}\n\n### TICKETs without TASKs\n\n{$ticketTable}";
        yield [$roadmap, 'frontier', $frontier];
    }

    /**
     * Generates Wayfinder decision tables and live and archived map indexes
     *
     * @param string[] $decisions
     *
     * @return Generator<int, array{string, string, string}>
     */
    private function wayfinder(array $decisions): Generator
    {
        $maps = array_filter(Planning::files('planning/wayfinder'), static fn (string $path): bool =>
            !str_starts_with(basename($path), '_') && preg_match(Planning::MAP, Planning::text($path)) === 1);
        foreach ($maps as $path) {
            $rows = [];
            foreach ($decisions as $decision) {
                $owner = Planning::links(Planning::field($decision, 'Map'))[0] ?? null;
                if ($owner === null || realpath(dirname($decision).'/'.$owner) !== realpath($path)) {
                    continue;
                }
                $deps = [];
                foreach (Planning::links(Planning::field($decision, 'Depends on')) as $target) {
                    $other = realpath(dirname($decision).'/'.$target);
                    if ($other === false) {
                        throw new \RuntimeException('Wayfinder dependency moved during validation.');
                    }
                    $deps[] = self::link($path, $other, substr(basename($other), 0, 6));
                }
                $title = ltrim(explode("\n", Planning::text($decision), 2)[0], '# ');
                $rows[] = [
                    self::link($path, $decision, substr(basename($decision), 0, 6)), self::cell($title),
                    self::cell(str_replace('`', '', Planning::field($decision, 'Labels'))),
                    self::cell(Planning::field($decision, 'Mode')), self::cell(Planning::field($decision, 'Status')),
                    implode(', ', $deps) ?: '—', self::cell(Planning::field($decision, 'Gate'))
                ];
            }
            yield [$path, 'decisions', self::table(
                ['Decision ID', 'Title', 'Type', 'Mode', 'Status', 'Depends on', 'Gate'],
                $rows
            )];
        }
        foreach ([false, true] as $archived) {
            $source = 'planning/wayfinder/'.($archived ? 'archive/maps/' : '').'README.md';
            $rows = [];
            foreach ($maps as $path) {
                if (Planning::archived($path) === $archived) {
                    $rows[] = [self::link($source, $path, basename($path, '.md')),
                        self::cell(Planning::field($path, 'Status'))];
                }
            }
            yield [$source, 'maps', self::table(['Map', 'Status'], $rows)];
        }
    }
}
