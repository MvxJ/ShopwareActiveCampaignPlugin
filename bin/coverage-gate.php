<?php

declare(strict_types=1);

/*
 * Line coverage per source directory from a Clover report, with minimum percentages.
 *
 * Usage: php bin/coverage-gate.php <clover.xml> <dir>=<min> [<dir>=<min> ...] [--report=<dir>,<dir>]
 *   php bin/coverage-gate.php build/coverage/clover.xml src/Api=80 src/Sync=80 src/Mapping=80
 *
 * Directories with a minimum fail the run below it; --report directories and the total are only
 * printed. The table also goes to $GITHUB_STEP_SUMMARY when it is set.
 */

$args = array_slice($argv, 1);
$clover = array_shift($args);
if ($clover === null || !is_file($clover)) {
    fwrite(STDERR, "Usage: php bin/coverage-gate.php <clover.xml> <dir>=<min> ... [--report=<dir>,...]\n");
    exit(2);
}

$gates = [];
$report = [];
foreach ($args as $arg) {
    if (str_starts_with($arg, '--report=')) {
        $report = array_merge($report, array_filter(explode(',', substr($arg, 9))));
        continue;
    }
    [$dir, $min] = array_pad(explode('=', $arg, 2), 2, '');
    $gates[rtrim($dir, '/')] = (float) $min;
}

$xml = simplexml_load_file($clover);
if ($xml === false) {
    fwrite(STDERR, "Cannot read $clover\n");
    exit(2);
}

$root = realpath(dirname(__DIR__)) . '/';
$dirs = array_merge(array_keys($gates), $report);
$totals = array_fill_keys([...$dirs, 'total'], [0, 0]);

foreach ($xml->xpath('//file') ?: [] as $file) {
    $metrics = $file->metrics;
    $statements = (int) $metrics['statements'];
    $covered = (int) $metrics['coveredstatements'];
    $name = (string) $file['name'];
    // Clover paths are absolute (inside the shop in CI): match on the part after the plugin root.
    $relative = str_starts_with($name, $root) ? substr($name, strlen($root)) : (preg_replace('#^.*?/(src/)#', '$1', $name) ?? $name);

    $totals['total'][0] += $statements;
    $totals['total'][1] += $covered;
    foreach ($dirs as $dir) {
        if (str_starts_with($relative, rtrim($dir, '/') . '/')) {
            $totals[$dir][0] += $statements;
            $totals[$dir][1] += $covered;
        }
    }
}

$failed = false;
$lines = ['| Directory | Lines | Covered | Coverage | Minimum |', '|---|---:|---:|---:|---:|'];
foreach ($totals as $dir => [$statements, $covered]) {
    $percent = $statements > 0 ? 100 * $covered / $statements : 0.0;
    $min = $gates[$dir] ?? null;
    $ok = $min === null || $percent >= $min;
    $failed = $failed || !$ok;
    $lines[] = sprintf(
        '| %s | %d | %d | %.1f %% | %s |',
        $dir,
        $statements,
        $covered,
        $percent,
        $min === null ? 'report only' : sprintf('%.0f %% %s', $min, $ok ? 'ok' : 'FAILED'),
    );
}

$table = implode("\n", $lines) . "\n";
echo $table;
$summary = getenv('GITHUB_STEP_SUMMARY');
if (is_string($summary) && $summary !== '') {
    file_put_contents($summary, "### Line coverage\n\n" . $table, FILE_APPEND);
}

exit($failed ? 1 : 0);
