<?php

declare(strict_types=1);

namespace Tooling;

use RuntimeException;

/**
 * Class Runtime
 */
final class Runtime
{
    public readonly string $main;
    public readonly string $project;

    /**
     * Constructs Runtime
     */
    public function __construct(public readonly string $root)
    {
        if (
            trim(Command::capture(['git', 'rev-parse', '--show-toplevel'])) !== $root
            || getenv('GIT_INDEX_FILE') !== false
        ) {
            throw new RuntimeException('Use the registered checkout and its native Git index.');
        }
        $worktrees = explode("\0\0", Command::capture(['git', 'worktree', 'list', '--porcelain', '-z']));
        $this->main = substr(explode("\0", $worktrees[0])[0], strlen('worktree '));
        $common = ['rev-parse', '--path-format=absolute', '--git-common-dir'];
        $commonDirectory = realpath(trim(Command::capture(['git', ...$common])));
        $mainCommonDirectory = realpath(trim(Command::capture(['git', '-C', $this->main, ...$common])));
        if (
            realpath($this->main) !== $this->main || $commonDirectory === false
            || $commonDirectory !== $mainCommonDirectory
        ) {
            throw new RuntimeException('Canonical main Git ownership mismatch.');
        }
        $registered = array_any($worktrees, static fn (string $block): bool => str_starts_with(
            $block,
            'worktree '.$root."\0"
        ));
        if (!$registered) {
            throw new RuntimeException('Use an exact registered Git checkout.');
        }
        $config = Storage::json(Storage::read('etc/local-tooling.json'));
        $worktreeHash = hash('sha256', $this->main."\0".$root);
        $this->project = $root === $this->main ? (string) $config['project'] : 'fight-wt-'.substr($worktreeHash, 0, 12);
        if (!preg_match('/^[a-z0-9][a-z0-9_-]*$/D', $this->project)) {
            throw new RuntimeException('Invalid checkout Compose project name.');
        }
    }

    /**
     * Resolves durable gate evidence for this exact checkout under canonical main
     */
    public function verificationEvidence(): string
    {
        $path = '.runs/build/verification/'.$this->project;
        Storage::ignored($path, $this->main);

        return Storage::directory($path, $this->main);
    }

    /**
     * Acquires the canonical lock shared by host verification commands for this checkout
     *
     * @return resource
     */
    public function checkoutLock(): mixed
    {
        return Storage::lock($this->verificationEvidence().'/checkout.lock');
    }

    /**
     * Finds the single running, owned app and proves its source bind
     *
     * @return array{id: string, start: string, image: string}
     */
    public function app(): array
    {
        try {
            $containers = $this->resources('container', 'com.docker.compose.service=app');
            if (count($containers) !== 1) {
                throw new RuntimeException('Expected one project app, including stopped containers.');
            }
            $app = $containers[0];
            if (
                !$app['State']['Running'] || $app['State']['Paused'] || $app['State']['Restarting']
                || $app['Config']['WorkingDir'] !== '/app'
                || ($app['Config']['Labels']['com.docker.compose.oneoff'] ?? 'False') !== 'False'
                || !$this->validSource($app['Mounts'])
            ) {
                throw new RuntimeException('App is unavailable or does not mount this exact checkout at /app.');
            }

            return ['id' => $app['Id'], 'start' => $app['State']['StartedAt'], 'image' => $app['Image']];
        } catch (RuntimeException $error) {
            $selector = $this->main === $this->root ? '' : ' --worktree "$PWD"';
            throw new RuntimeException(
                $error->getMessage()."\nPrepare with ./bin/up --verification".$selector.'.',
                previous: $error
            );
        }
    }

    /**
     * Builds argv for a non-TTY command in the exact inspected container
     *
     * @param string $id
     * @param string[] $command
     *
     * @return list<string>
     */
    public function exec(string $id, array $command): array
    {
        $user = trim(Command::capture(['id', '-u'])).':'.trim(Command::capture(['id', '-g']));

        $exec = ['docker', 'exec', '-i', '--user', $user, '--workdir', '/app', '--env', 'HOME=/tmp'];

        return [...$exec, $id, ...array_values($command)];
    }

    /**
     * Starts only the verification app, or stops only the verification-owned project
     */
    public function prepare(string $action): int
    {
        $lock = $this->checkoutLock();
        try {
            if ($this->main === $this->root) {
                Storage::ignored('var/cache/verification');
                $directory = Storage::directory('var/cache/verification');
            } else {
                $directory = trim(Command::capture([
                    './bin/runtime', 'verification-state', '--worktree', $this->root
                ]));
            }

            return $this->lifecycle($action, $directory);
        } finally {
            fclose($lock);
        }
    }

    /**
     * Applies explicit app-only Compose setup or cleanup
     */
    private function lifecycle(string $action, string $directory): int
    {
        $override = $directory.'/verification-compose.json';
        $labels = ['io.fight.checkout' => $this->root, 'io.fight.verification-runtime' => '1'];
        // Do not adopt another runtime (including an ordinary web stack) or remove shared storage.
        $owned = [];
        foreach (['container', 'network', 'volume'] as $kind) {
            foreach ($this->resources($kind) as $resource) {
                $existing = $resource['Config']['Labels'] ?? $resource['Labels'];
                if (
                    $kind === 'volume' || ($existing['io.fight.verification-runtime'] ?? '') !== '1'
                    || ($kind === 'container' && (($existing['com.docker.compose.service'] ?? '') !== 'app'
                    || !$this->validSource($resource['Mounts'])))
                ) {
                    throw new RuntimeException('Another runtime owns this project; use its existing lifecycle.');
                }
                if ($kind === 'container') {
                    $owned[] = $resource['Id'];
                }
                if (
                    $kind === 'network' && ($resource['Name'] !== $this->project.'_default'
                    || array_diff(array_keys($resource['Containers'] ?? []), $owned) !== [])
                ) {
                    throw new RuntimeException('A foreign consumer or unexpected network uses this project.');
                }
            }
        }
        // Keep app in the down model: Compose drops its default network if no service uses it.
        $services = ['app' => ['image' => $this->project.'-app', 'labels' => $labels]];
        $common = null;
        if ($action === 'up' && $this->main !== $this->root) {
            $common = trim(Command::capture(['git', 'rev-parse', '--path-format=absolute', '--git-common-dir']));
            $services['app']['volumes'][] = [
                'type' => 'bind', 'source' => $common, 'target' => $common, 'read_only' => true
            ];
        }
        $model = [
            'services' => $services,
            'networks' => ['default' => ['name' => $this->project.'_default', 'labels' => $labels]]
        ];
        // Compose treats dollar signs as interpolation even in JSON.
        $json = json_encode($model, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        Storage::write($override, str_replace('$', '$$', $json)."\n");
        foreach (array_keys(getenv()) as $variable) {
            if (str_starts_with($variable, 'COMPOSE_')) {
                putenv($variable);
            }
        }
        $compose = ['docker', 'compose', '--project-directory', $this->root, '--project-name', $this->project,
            '--env-file', '/dev/null'];
        if ($action === 'down') {
            $status = Command::run([...$compose, '--file', $override, 'down', '--remove-orphans']);
            if ($status === 0 && ($this->resources('container') !== [] || $this->resources('network') !== [])) {
                throw new RuntimeException('Cleanup incomplete; verification containers or networks remain.');
            }

            return $status;
        }
        $compose = [...$compose, '--file', 'compose.yaml', '--file', $override];
        $config = Storage::json(Command::capture([...$compose, 'config', '--format=json']));
        $app = $config['services']['app'];
        if (
            ($config['volumes'] ?? []) !== [] || array_keys($config['networks']) !== ['default']
            || ($config['networks']['default']['external'] ?? false) || ($app['depends_on'] ?? []) !== []
            || ($app['ports'] ?? []) !== [] || isset($app['network_mode'])
            || array_keys($app['networks']) !== ['default'] || $app['working_dir'] !== '/app'
        ) {
            throw new RuntimeException('Verification setup expects the app alone on a private network, without ports.');
        }
        $source = false;
        foreach ($app['volumes'] as $mount) {
            $target = $mount['target'];
            if (
                $mount['type'] === 'bind' && $target === '/app' && realpath($mount['source']) === $this->root
                && !($mount['read_only'] ?? false)
            ) {
                $source = true;
            } elseif (
                $mount['type'] !== 'bind' || $mount['source'] !== $common || $target !== $common
                || !($mount['read_only'] ?? false)
            ) {
                throw new RuntimeException('Verification setup found an unexpected app mount.');
            }
        }
        if (!$source) {
            throw new RuntimeException('Verification setup requires the exact /app source mount.');
        }
        $built = Command::run(['env', 'BUILDX_NO_DEFAULT_ATTESTATIONS=1', ...$compose, 'build', '--pull', 'app']);
        if ($built !== 0) {
            return $built;
        }

        return Command::run([...$compose, 'up', '--detach', '--no-build', '--wait', '--wait-timeout', '120', 'app']);
    }

    /**
     * Lists only resources with the exact Compose project and checkout labels
     *
     * @return list<array<string, mixed>>
     */
    private function resources(string $kind, ?string $filter = null): array
    {
        $ids = Command::capture(['docker', $kind, $kind === 'container' ? 'ps' : 'ls',
            $kind === 'container' ? '-aq' : '-q', '--filter', 'label=com.docker.compose.project='.$this->project,
            ...($filter === null ? [] : ['--filter', 'label='.$filter])]);
        $ids = preg_split('/\s+/', trim($ids), -1, PREG_SPLIT_NO_EMPTY);
        if ($ids === false || $ids === []) {
            return [];
        }
        $output = Storage::json(Command::capture(['docker', $kind, 'inspect', ...$ids]));
        foreach ($output as $resource) {
            $labels = $resource['Config']['Labels'] ?? $resource['Labels'];
            if (
                ($labels['io.fight.checkout'] ?? '') !== $this->root
                || ($labels['com.docker.compose.project'] ?? '') !== $this->project
            ) {
                throw new RuntimeException('Foreign resource uses the selected Compose project; retain it.');
            }
        }

        return array_values($output);
    }

    /**
     * Checks the exact writable /app bind and rejects shadowing mounts
     *
     * @param list<array<string, mixed>> $mounts
     */
    private function validSource(array $mounts): bool
    {
        $found = false;
        foreach ($mounts as $mount) {
            $target = $mount['Destination'];
            if ($target === '/app') {
                if ($found || $mount['Type'] !== 'bind' || $mount['Source'] !== $this->root || !$mount['RW']) {
                    return false;
                }
                $found = true;
            } elseif ($target === '/' || str_starts_with($target, '/app/')) {
                return false;
            }
        }

        return $found;
    }
}
