<?php

declare(strict_types=1);

namespace Tooling;

use Fight\Tooling\VerificationSelection;

/**
 * Class VerificationScope
 */
final class VerificationScope
{
    /**
     * Reports the planning and application checks needed for the comparison
     *
     * @return array<string, mixed>
     */
    public static function report(string $base, ?string $head = null): array
    {
        $planning = static fn (string $path): bool => self::planningPath($path, $head);

        $owners = static fn (string $path): array => $planning($path) ? ['planning'] : ['planning', 'application'];

        // @phpstan-ignore class.notFound (Host-only API loaded by the managed launcher, not app Composer.)
        $report = VerificationSelection::report($base, $head, ['planning', 'application'], $owners, $planning);
        if ($report['planning_only'] !== true && $report['passes']['application']['selected'] === false) {
            $full = ['selected' => true, 'reason' => 'No changes found; check the whole checkout.'];
            $report['passes'] = ['planning' => $full, 'application' => $full];
        }

        return $report;
    }

    /**
     * Checks whitespace against the exact comparison, including pending changes for local work
     *
     * @param array<string, mixed> $report
     */
    public static function whitespace(array $report): bool
    {
        $base = $report['comparison_base'];
        $head = $report['candidate'];

        if (!is_string($base) || !is_string($head)) {
            return false;
        }

        // @phpstan-ignore class.notFound (Host-only API loaded by the managed launcher, not app Composer.)
        return VerificationSelection::whitespace($base, $head, $report['scope'] === 'working_tree');
    }

    /**
     * Checks whether the offline validator owns the path
     */
    private static function planningPath(string $path, ?string $head): bool
    {
        $views = ['planning/ROADMAP.md', 'planning/tasks/BOARD.md', 'planning/wayfinder/README.md',
            'planning/wayfinder/archive/maps/README.md'];
        if (in_array($path, $views, true)) {
            return true;
        }
        foreach (Planning::KINDS as $directory => $kind) {
            $pattern = '~\Aplanning/'.$directory.'/(?:archive/)?(?:[0-9]{5}-'.$kind.'|README)\.md\z~';
            if (preg_match($pattern, $path) === 1) {
                return true;
            }
        }
        if (preg_match('~\Aplanning/wayfinder/tickets/(?:archive/)?WF-[0-9]{3}[^/]*\.md\z~', $path) === 1) {
            return true;
        }
        if (preg_match('~\Aplanning/wayfinder/(?:archive/maps/)?[^_/][^/]*\.md\z~', $path) !== 1) {
            return false;
        }
        if ($head === null) {
            $text = realpath($path) === getcwd().'/'.$path && is_file($path) ? @file_get_contents($path) : false;
        } else {
            // @phpstan-ignore class.notFound (Host-only API loaded by the managed launcher, not app Composer.)
            $text = VerificationSelection::git(['show', $head.':'.$path, '--']);
        }

        return is_string($text) && preg_match(Planning::MAP, $text) === 1;
    }
}
