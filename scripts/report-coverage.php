<?php

declare(strict_types=1);

use PHPUnit\Runner\Version;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Node\File;
use SebastianBergmann\CodeCoverage\Report\Html\Facade as HtmlReport;

require __DIR__.'/../vendor/autoload.php';

/**
 * Identifies lines containing only literal template output, not PHP code
 *
 * @return array<int, true>
 */
$literalMarkupLines = static function (string $path): array {
    $source = file_get_contents($path);
    if ($source === false) {
        throw new RuntimeException('Could not read the measured source: '.$path);
    }
    $markup = [];
    $code = [];
    foreach (PhpToken::tokenize($source) as $token) {
        if ($token->isIgnorable() || $token->is(T_CLOSE_TAG)) {
            continue;
        }
        $last = $token->line + substr_count(rtrim($token->text, "\r\n"), "\n");
        for ($line = $token->line; $line <= $last; $line++) {
            if ($token->is(T_INLINE_HTML)) {
                $markup[$line] = true;
            } else {
                $code[$line] = true;
            }
        }
    }

    return array_diff_key($markup, $code);
};

$directory = $argv[1] ?? '';
if ($directory === '' || !is_file($directory.'/coverage.php') || !is_file($directory.'/junit.xml')) {
    throw new RuntimeException('Incomplete coverage: expected fresh PHPUnit coverage and JUnit artifacts.');
}

// This is PHPUnit's native PHP report, generated locally in this gate's private staging directory.
$coverage = require $directory.'/coverage.php';
$junit = simplexml_load_file($directory.'/junit.xml', options: LIBXML_NONET);
if (!$coverage instanceof CodeCoverage || $junit === false) {
    throw new RuntimeException('Incomplete coverage: invalid PHPUnit artifacts.');
}

$suites = ['Unit', 'Integration', 'Functional'];
$summary = ['Combined' => ['covered' => 0]];
$tests = [];
foreach ($suites as $suite) {
    $counts = ['covered' => 0, 'cases' => 0, 'skipped' => 0, 'seconds' => 0.0];
    foreach ($junit->xpath('//testsuite[@name="'.$suite.'"]//testcase') ?: [] as $case) {
        // PHPUnit 10's JUnit display name and coverage ID use different data-set separators.
        $name = preg_replace('/ with data set (?:#(\d+)|"(.*)")$/', '#$1$2', (string) $case['name']);
        $id = (string) $case['class'].'::'.$name;
        if (isset($tests[$id])) {
            throw new RuntimeException('Duplicate PHPUnit case: '.$id);
        }
        $tests[$id] = $suite;
        $counts['cases']++;
        $counts['skipped'] += isset($case->skipped) ? 1 : 0;
        $counts['seconds'] += (float) $case['time'];
    }
    $summary[$suite] = $counts;
}
if ($tests === [] || count($tests) !== count($junit->xpath('//testcase') ?: [])) {
    throw new RuntimeException('Incomplete coverage: expected disjoint suite membership for every PHPUnit case.');
}

$report = $coverage->getReport();
$total = 0;
$root = dirname(__DIR__).DIRECTORY_SEPARATOR;
$files = [];
foreach ($report as $file) {
    if (!$file instanceof File) {
        continue;
    }
    $source = $file->pathAsString();
    $path = substr($source, strlen($root));
    $markup = $literalMarkupLines($source);
    $excluded = [];
    $nativeCovered = 0;
    $nativeExecutable = 0;
    $uncovered = [];
    $counts = array_fill_keys(array_keys($summary), 0);
    foreach ($file->lineCoverageData() as $line => $hits) {
        if ($hits === null) {
            continue; // PHPUnit did not count this as executable.
        }
        $nativeExecutable++;
        $nativeCovered += $hits === [] ? 0 : 1;
        if (isset($markup[$line])) {
            $excluded[] = $line;
            continue;
        }
        if ($hits === []) {
            $uncovered[] = $line;
            continue;
        }
        $counts['Combined']++;
        $contributors = [];
        foreach ($hits as $id) {
            $suite = $tests[$id] ?? throw new RuntimeException('Unknown coverage test ID: '.$id);
            $contributors[$suite] = true;
        }
        foreach (array_keys($contributors) as $suite) {
            $counts[$suite]++;
        }
    }
    if (
        $nativeCovered !== $file->numberOfExecutedLines()
        || $nativeExecutable !== $file->numberOfExecutableLines()
    ) {
        throw new RuntimeException('Coverage counts disagree for '.$path);
    }
    foreach ($counts as $suite => $covered) {
        $summary[$suite]['covered'] += $covered;
    }
    sort($excluded);
    sort($uncovered);
    $executable = $nativeExecutable - count($excluded);
    $total += $executable;
    $files[$path] = [
        'executable'              => $executable,
        'covered'                 => $counts,
        'uncovered'               => $uncovered,
        'excluded_literal_markup' => $excluded
    ];
}
if ($total === 0) {
    throw new RuntimeException('Incomplete coverage: no executable PHP lines measured.');
}
ksort($files);
$unexecuted = array_filter($files, static fn (array $file): bool => $file['uncovered'] !== []
    && $file['covered']['Combined'] === 0);
$result = [
    'php'        => PHP_VERSION,
    'driver'     => ['name' => 'Xdebug', 'version' => phpversion('xdebug')],
    'native'     => ['covered' => $report->numberOfExecutedLines(), 'executable' => $report->numberOfExecutableLines()],
    'executable' => $total,
    'summary'    => $summary,
    'unexecuted' => array_keys($unexecuted),
    'files'      => $files
];
// Run the native renderer directly so its exceptions and asset-copy warnings fail the gate.
$index = $directory.'/html/index.html';
set_error_handler(static function (int $severity, string $message): never {
    throw new RuntimeException('Could not write HTML coverage: '.$message);
}, E_WARNING);
try {
    $renderer = new HtmlReport(sprintf(' and <a href="https://phpunit.de/">PHPUnit %s</a>', Version::id()));
    $renderer->process($coverage, $directory.'/html');
} finally {
    restore_error_handler();
}
if (!is_file($index) || !filesize($index)) {
    throw new RuntimeException('Incomplete coverage: expected a nonempty HTML index.');
}

$json = json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT)."\n";
if (file_put_contents($directory.'/summary.json', $json) !== strlen($json)) {
    throw new RuntimeException('Could not write the coverage summary.');
}

foreach ($summary as $suite => $counts) {
    printf("%s PHP lines: %d/%d (%.2f%%)\n", $suite, $counts['covered'], $total, 100 * $counts['covered'] / $total);
}
