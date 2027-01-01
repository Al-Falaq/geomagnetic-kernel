<?php

declare(strict_types=1);

namespace AlFalaq\GeomagneticKernel\Conformance;

use AlFalaq\AlFalaq\Geomagnetism\Contracts\GeomagneticModel;
use JsonException;
use RuntimeException;
use Throwable;

/**
 * Development-only CLI support for the provider conformance suite.
 *
 * The outer CLI runs the provider inside an isolated worker process so direct
 * STDOUT writes, leftover output buffers or an early exit() in a provider
 * loader cannot corrupt the JSON report printed by the outer command.
 */
final class ConformanceCli
{
    private function __construct() {}

    /**
     * Parse CLI arguments into validated options or a usage error.
     *
     * @param list<string> $arguments Raw arguments including the script path.
     * @return array{help: bool, provider: string|null, autoload: string|null, report: string|null, worker: bool, error: string|null}
     */
    public static function parseArguments(array $arguments): array
    {
        $values = ['provider' => null, 'autoload' => null, 'report' => null];
        $seen = ['provider' => false, 'autoload' => false, 'report' => false];
        $worker = false;

        $count = count($arguments);
        for ($index = 1; $index < $count; $index++) {
            $argument = $arguments[$index];
            if ($argument === '--help' || $argument === '-h') {
                return self::parseResult(help: true);
            }
            if ($argument === '--worker') {
                $worker = true;
                continue;
            }

            $name = null;
            $inlineValue = null;
            foreach (array_keys($values) as $candidate) {
                if ($argument === '--' . $candidate) {
                    $name = $candidate;
                    break;
                }
                if (str_starts_with($argument, '--' . $candidate . '=')) {
                    $name = $candidate;
                    $inlineValue = substr($argument, strlen('--' . $candidate . '='));
                    break;
                }
            }

            if ($name === null) {
                return self::parseResult(error: sprintf('Unknown argument: %s', $argument));
            }
            if ($seen[$name]) {
                return self::parseResult(error: sprintf('Duplicate --%s option.', $name));
            }

            if ($inlineValue !== null) {
                $value = $inlineValue;
            } else {
                $next = $arguments[$index + 1] ?? null;
                if (! is_string($next) || $next === '' || str_starts_with($next, '--') || $next === '-h') {
                    return self::parseResult(error: sprintf('Missing value after --%s.', $name));
                }
                $value = $next;
                $index++;
            }

            $seen[$name] = true;
            $values[$name] = $value;
        }

        $provider = $values['provider'];
        $autoload = $values['autoload'];
        $report = $values['report'];

        if ($worker) {
            if ($provider === null || $provider === '') {
                return self::parseResult(error: 'Missing --provider=<file.php>.');
            }
            if ($autoload === null || $autoload === '') {
                return self::parseResult(error: 'Missing --autoload=<file.php>.');
            }
            if ($report === null || $report === '') {
                return self::parseResult(error: 'Missing --report=<file>.');
            }

            return self::parseResult(provider: $provider, autoload: $autoload, report: $report, worker: true);
        }

        if ($provider === null || $provider === '') {
            return self::parseResult(error: 'Missing --provider=<file.php>.');
        }
        if (! is_file($provider)) {
            return self::parseResult(error: sprintf('Provider loader file not found: %s', $provider));
        }
        if ($autoload !== null && ! is_file($autoload)) {
            return self::parseResult(error: sprintf('Autoload file not found: %s', $autoload));
        }
        if ($report !== null) {
            return self::parseResult(error: 'Unknown argument: --report');
        }

        return self::parseResult(provider: $provider, autoload: $autoload);
    }

    /**
     * Locate an existing Composer autoload file without walking parent directories.
     *
     * @param string|null $explicit Explicit --autoload path.
     * @param array<array-key, mixed> $composerGlobals Composer globals array.
     * @return string|null Existing autoload path, or null when none is available.
     */
    public static function resolveAutoload(?string $explicit, array $composerGlobals = []): ?string
    {
        $candidates = [];
        if ($explicit !== null && $explicit !== '') {
            $candidates[] = $explicit;
        }
        $composerAutoload = $composerGlobals['_composer_autoload_path'] ?? null;
        if (is_string($composerAutoload) && $composerAutoload !== '') {
            $candidates[] = $composerAutoload;
        }
        // Standalone checkout, then installation as a Composer dependency.
        $candidates[] = __DIR__ . '/../../vendor/autoload.php';
        $candidates[] = __DIR__ . '/../../../../autoload.php';

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                $resolved = realpath($candidate);

                return is_string($resolved) ? $resolved : $candidate;
            }
        }

        return null;
    }

    /**
     * Execute one provider inside the worker process and persist its JSON report.
     *
     * @param string $autoload Existing Composer autoload path.
     * @param string $providerPath Provider loader file returning a model or subject.
     * @param string $reportPath Path where the JSON report must be written.
     * @return int 0 when conformance passed, 1 when failures were recorded, 2 on runtime error.
     */
    public static function runWorker(string $autoload, string $providerPath, string $reportPath): int
    {
        require_once $autoload;
        require_once __DIR__ . '/ConformanceIdentity.php';
        require_once __DIR__ . '/ConformanceVector.php';
        require_once __DIR__ . '/ConformanceSubject.php';
        require_once __DIR__ . '/ConformanceReport.php';
        require_once __DIR__ . '/ConformanceHarness.php';

        try {
            $loaded = require $providerPath;
            if ($loaded instanceof GeomagneticModel) {
                $subject = ConformanceSubject::default($loaded);
            } elseif ($loaded instanceof ConformanceSubject) {
                $subject = $loaded;
            } else {
                $subject = null;
            }

            $report = $subject !== null ? ConformanceHarness::run($subject) : null;
        } catch (Throwable $throwable) {
            fwrite(STDERR, sprintf(
                "Conformance run failed to execute: %s: %s\n",
                $throwable::class,
                $throwable->getMessage(),
            ));

            return 2;
        }

        if ($report === null) {
            fwrite(STDERR, "Provider loader must return GeomagneticModel or ConformanceSubject.\n");

            return 2;
        }

        try {
            $json = json_encode(
                $report->toArray(),
                JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES,
            );
            if (file_put_contents($reportPath, $json . "\n", LOCK_EX) === false) {
                throw new RuntimeException('Unable to write the conformance report.');
            }
        } catch (Throwable $throwable) {
            fwrite(STDERR, sprintf(
                "Conformance run failed to execute: %s: %s\n",
                $throwable::class,
                $throwable->getMessage(),
            ));

            return 2;
        }

        return $report->passed ? 0 : 1;
    }

    /**
     * Spawn the isolated worker, forwarding all worker output to the caller's stderr.
     *
     * @param string $script Outer CLI script path, re-entered in worker mode.
     * @param string $providerPath Provider loader file path.
     * @param string $autoload Existing Composer autoload path.
     * @param string $reportPath Path where the worker writes its JSON report.
     * @return array{exit: int, output: string} Worker exit code and captured output.
     */
    public static function spawnWorker(
        string $script,
        string $providerPath,
        string $autoload,
        string $reportPath,
    ): array {
        $command = [
            PHP_BINARY,
            '-d', 'display_errors=stderr',
            $script,
            '--worker',
            '--provider=' . $providerPath,
            '--autoload=' . $autoload,
            '--report=' . $reportPath,
        ];
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $process = proc_open($command, $descriptors, $pipes);
        if (! is_resource($process)) {
            return ['exit' => 2, 'output' => "Unable to start conformance worker process.\n"];
        }

        fclose($pipes[0]);
        $output = '';
        $open = [1 => $pipes[1], 2 => $pipes[2]];
        while ($open !== []) {
            $read = $open;
            $write = null;
            $except = null;
            if (stream_select($read, $write, $except, 1) === false) {
                break;
            }
            foreach ($read as $stream) {
                // fread() returns whatever is ready without waiting for a full
                // chunk, so a small stdout write cannot stall stderr draining.
                $chunk = fread($stream, 8192);
                if ($chunk === false || $chunk === '') {
                    $key = array_search($stream, $open, true);
                    if ($key !== false) {
                        fclose($stream);
                        unset($open[$key]);
                    }
                    continue;
                }
                $output .= $chunk;
            }
        }
        foreach ($open as $stream) {
            fclose($stream);
        }
        $exit = proc_close($process);

        return ['exit' => $exit, 'output' => $output];
    }

    /**
     * Read and validate the JSON report produced by the worker.
     *
     * @param string $reportPath Path where the worker wrote its report.
     * @return array{raw: string, passed: bool}|null Valid report text and pass flag, or null.
     */
    public static function readValidReport(string $reportPath): ?array
    {
        if (! is_file($reportPath)) {
            return null;
        }
        $raw = file_get_contents($reportPath);
        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (! is_array($decoded)) {
            return null;
        }
        if (! array_key_exists('passed', $decoded) || ! is_bool($decoded['passed'])
            || ! array_key_exists('evaluations', $decoded) || ! is_int($decoded['evaluations'])
            || ! array_key_exists('failures', $decoded) || ! is_array($decoded['failures'])
        ) {
            return null;
        }

        return ['raw' => $raw, 'passed' => $decoded['passed']];
    }

    /**
     * Build the normalised parse result shape.
     *
     * @param bool $help Whether help was requested.
     * @param string|null $provider Provider loader path.
     * @param string|null $autoload Explicit autoload path.
     * @param string|null $report Worker report path.
     * @param bool $worker Whether worker mode was requested.
     * @param string|null $error Usage error message.
     * @return array{help: bool, provider: string|null, autoload: string|null, report: string|null, worker: bool, error: string|null}
     */
    private static function parseResult(
        bool $help = false,
        ?string $provider = null,
        ?string $autoload = null,
        ?string $report = null,
        bool $worker = false,
        ?string $error = null,
    ): array {
        return [
            'help' => $help,
            'provider' => $provider,
            'autoload' => $autoload,
            'report' => $report,
            'worker' => $worker,
            'error' => $error,
        ];
    }
}
