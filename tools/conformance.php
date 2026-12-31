#!/usr/bin/env php
<?php

declare(strict_types=1);

use AlFalaq\AlFalaq\Geomagnetism\Contracts\GeomagneticModel;
use AlFalaq\GeomagneticKernel\Conformance\ConformanceHarness;
use AlFalaq\GeomagneticKernel\Conformance\ConformanceSubject;

$usage = <<<'TEXT'
Usage: php tools/conformance.php --provider=<file.php>
       vendor/bin/conformance.php --provider=<file.php>

Runs the al-falaq/geomagnetic-kernel development-only provider conformance
suite against a provider loader file. The loader file must return either a
GeomagneticModel instance or a ConformanceSubject instance. A plain model uses
the default global 2025.0 request battery (including paired heights); providers
with narrower coverage or published reference vectors should return a
ConformanceSubject declaring their own requests, expected identity and
expected NED vectors.

Options:
  --provider=<file.php>  PHP file returning GeomagneticModel or ConformanceSubject.
  --help, -h             Show this help and exit.

Exit codes:
  0  Conformance passed.
  1  Conformance ran and recorded failures; JSON report is printed to stdout.
  2  Usage, loader or runtime error before a conformance report was produced.
TEXT;

$arguments = $argv ?? [];
$providerPath = null;

for ($index = 1; $index < count($arguments); $index++) {
    $argument = $arguments[$index];
    if ($argument === '--help' || $argument === '-h') {
        fwrite(STDOUT, $usage . "\n");
        exit(0);
    }
    if (str_starts_with($argument, '--provider=')) {
        $providerPath = substr($argument, strlen('--provider='));
        continue;
    }
    if ($argument === '--provider') {
        $next = $arguments[$index + 1] ?? null;
        if (! is_string($next) || $next === '') {
            fwrite(STDERR, "Missing value after --provider.\n");
            exit(2);
        }
        $providerPath = $next;
        $index++;
        continue;
    }

    fwrite(STDERR, sprintf("Unknown argument: %s\n\n%s\n", $argument, $usage));
    exit(2);
}

if ($providerPath === null || $providerPath === '') {
    fwrite(STDERR, sprintf("Missing --provider=<file.php>.\n\n%s\n", $usage));
    exit(2);
}

if (! is_file($providerPath)) {
    fwrite(STDERR, sprintf("Provider loader file not found: %s\n", $providerPath));
    exit(2);
}

$autoload = null;
$composerAutoload = $GLOBALS['_composer_autoload_path'] ?? null;
if (is_string($composerAutoload) && is_file($composerAutoload)) {
    $autoload = $composerAutoload;
}

if ($autoload === null) {
    $candidates = [
        __DIR__ . '/../vendor/autoload.php',
        getcwd() . '/vendor/autoload.php',
    ];
    foreach ($candidates as $candidate) {
        if (is_file($candidate)) {
            $autoload = $candidate;
            break;
        }
    }
}

if ($autoload === null) {
    fwrite(STDERR, "Unable to locate vendor/autoload.php; pass a project with core installed.\n");
    exit(2);
}

require_once $autoload;
require_once __DIR__ . '/Conformance/ConformanceIdentity.php';
require_once __DIR__ . '/Conformance/ConformanceVector.php';
require_once __DIR__ . '/Conformance/ConformanceSubject.php';
require_once __DIR__ . '/Conformance/ConformanceReport.php';
require_once __DIR__ . '/Conformance/ConformanceHarness.php';

try {
    $loaded = require $providerPath;
    if ($loaded instanceof GeomagneticModel) {
        $subject = ConformanceSubject::default($loaded);
    } elseif ($loaded instanceof ConformanceSubject) {
        $subject = $loaded;
    } else {
        fwrite(STDERR, "Provider loader must return GeomagneticModel or ConformanceSubject.\n");
        exit(2);
    }

    $report = ConformanceHarness::run($subject);
    $json = json_encode($report->toArray(), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
} catch (Throwable $throwable) {
    fwrite(STDERR, sprintf("Conformance run failed to execute: %s: %s\n", $throwable::class, $throwable->getMessage()));
    exit(2);
}

fwrite(STDOUT, $json . "\n");
exit($report->passed ? 0 : 1);
