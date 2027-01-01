#!/usr/bin/env php
<?php

declare(strict_types=1);

require_once __DIR__ . '/Conformance/ConformanceCli.php';

use AlFalaq\GeomagneticKernel\Conformance\ConformanceCli;

$usage = <<<'TEXT'
Usage: php tools/conformance.php --provider=<file.php> [--autoload=<file.php>]
       vendor/bin/conformance.php --provider=<file.php>

Runs the al-falaq/geomagnetic-kernel development-only provider conformance
suite against a provider loader file. The loader file must return either a
GeomagneticModel instance or a ConformanceSubject instance. A plain model uses
the default global 2025.0 request battery (including paired heights); providers
with narrower coverage or published reference vectors should return a
ConformanceSubject declaring their own requests, expected identity and
expected NED vectors.

The provider is evaluated in an isolated worker process; any output it writes
directly to STDOUT or STDERR is forwarded to STDERR so STDOUT carries only the
JSON report.

Options:
  --provider=<file.php>  PHP file returning GeomagneticModel or ConformanceSubject.
  --autoload=<file.php>  Explicit Composer autoload file (detected otherwise).
  --help, -h             Show this help and exit.

Exit codes:
  0  Conformance passed.
  1  Conformance ran and recorded failures; JSON report is printed to stdout.
  2  Usage, loader or runtime error before a conformance report was produced.
TEXT;

$parsed = ConformanceCli::parseArguments($argv ?? []);
if ($parsed['help']) {
    fwrite(STDOUT, $usage . "\n");
    exit(0);
}
if ($parsed['error'] !== null) {
    fwrite(STDERR, $parsed['error'] . "\n\n" . $usage);
    exit(2);
}

$autoload = ConformanceCli::resolveAutoload($parsed['autoload'], $GLOBALS);
if ($autoload === null) {
    fwrite(STDERR, "Unable to locate vendor/autoload.php; pass --autoload=<file.php> or install core.\n");
    exit(2);
}

if ($parsed['worker']) {
    exit(ConformanceCli::runWorker($autoload, (string) $parsed['provider'], (string) $parsed['report']));
}

$reportPath = tempnam(sys_get_temp_dir(), 'kernel_conformance_report_');
if (! is_string($reportPath)) {
    fwrite(STDERR, "Unable to allocate a temporary conformance report file.\n");
    exit(2);
}
register_shutdown_function(static function () use ($reportPath): void {
    if (is_file($reportPath)) {
        unlink($reportPath);
    }
});

$worker = ConformanceCli::spawnWorker(
    __FILE__,
    (string) $parsed['provider'],
    $autoload,
    $reportPath,
);
$report = ConformanceCli::readValidReport($reportPath);
if ($report === null || ! in_array($worker['exit'], [0, 1], true)) {
    if ($worker['output'] !== '') {
        fwrite(STDERR, $worker['output']);
    }
    fwrite(STDERR, "Conformance run terminated before a valid report was produced.\n");
    exit(2);
}

// Emit the small JSON report before forwarding potentially large worker output
// so a consumer that drains stdout before stderr cannot deadlock.
fwrite(STDOUT, $report['raw']);
if ($worker['output'] !== '') {
    fwrite(STDERR, $worker['output']);
}
exit($report['passed'] ? 0 : 1);
