<?php

declare(strict_types=1);

namespace AlFalaq\GeomagneticKernel\Tests\Conformance;

use PHPUnit\Framework\TestCase;

/**
 * End-to-end conformance CLI contract: JSON report, exit codes and loader errors.
 */
final class ConformanceCliTest extends TestCase
{
    /** @var list<string> */
    private array $loaderFiles = [];

    public function testCliPassesCompliantProviderAndEmitsCleanJson(): void
    {
        $loader = $this->loaderFile(<<<'PHP'
<?php

declare(strict_types=1);

return new \AlFalaq\GeomagneticKernel\Tests\Conformance\Support\SyntheticProvider();
PHP);

        $result = $this->runCli(['--provider=' . $loader]);

        self::assertSame(0, $result['exit']);
        self::assertSame('', $result['stderr']);
        $report = $this->decodeReport($result['stdout']);
        self::assertSame(['evaluations', 'failures', 'passed'], $this->sortedKeys($report));
        self::assertTrue($report['passed']);
        self::assertSame([], $report['failures']);
        self::assertGreaterThanOrEqual(2, $report['evaluations']);
        self::assertSame([], $this->findForbiddenKeys($report));
    }

    public function testCliFailsBrokenProviderWithExitOneAndVectorEvidence(): void
    {
        $loader = $this->loaderFile(<<<'PHP'
<?php

declare(strict_types=1);

use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticEpoch;
use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticHeight;
use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticRequest;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\GeomagneticKernel\Conformance\ConformanceSubject;
use AlFalaq\GeomagneticKernel\Conformance\ConformanceVector;
use AlFalaq\GeomagneticKernel\Tests\Conformance\Support\SyntheticProvider;

$request = new GeomagneticRequest(
    Coordinates::fromDegrees(3.139, 101.6869),
    GeomagneticEpoch::fromDecimalYear(2025.0),
    GeomagneticHeight::surface(),
);

return new ConformanceSubject(
    new SyntheticProvider(east: -10.0),
    [],
    [new ConformanceVector($request, 100.0, 10.0, -50.0, 1.0e-9)],
);
PHP);

        $result = $this->runCli(['--provider=' . $loader]);

        self::assertSame(1, $result['exit']);
        self::assertSame('', $result['stderr']);
        $report = $this->decodeReport($result['stdout']);
        self::assertFalse($report['passed']);
        self::assertNotSame([], $report['failures']);
        $evidence = strtolower(implode("\n", $report['failures']));
        self::assertStringContainsString('east', $evidence);
        self::assertStringContainsString('ned sign', $evidence);
        self::assertSame([], $this->findForbiddenKeys($report));
    }

    public function testCliReturnsExitTwoForMissingLoaderAndLoaderFailure(): void
    {
        $missing = sys_get_temp_dir() . '/kernel-conformance-missing-' . bin2hex(random_bytes(4)) . '.php';
        $missingResult = $this->runCli(['--provider=' . $missing]);
        self::assertSame(2, $missingResult['exit']);
        self::assertSame('', $missingResult['stdout']);
        self::assertStringContainsString('Provider loader file not found', $missingResult['stderr']);

        $throwingLoader = $this->loaderFile(<<<'PHP'
<?php

declare(strict_types=1);

throw new RuntimeException('loader boom');
PHP);
        $throwResult = $this->runCli(['--provider=' . $throwingLoader]);
        self::assertSame(2, $throwResult['exit']);
        self::assertSame('', $throwResult['stdout']);
        self::assertStringContainsString('loader boom', $throwResult['stderr']);
    }

    public function testCliReturnsExitTwoForInvalidLoaderReturnValue(): void
    {
        $loader = $this->loaderFile(<<<'PHP'
<?php

declare(strict_types=1);

return 'not a provider';
PHP);

        $result = $this->runCli(['--provider=' . $loader]);

        self::assertSame(2, $result['exit']);
        self::assertSame('', $result['stdout']);
        self::assertStringContainsString('must return GeomagneticModel or ConformanceSubject', $result['stderr']);
    }

    /**
     * Create a temporary provider loader file.
     *
     * @param string $contents Complete PHP file contents.
     * @return string Absolute path to the loader file.
     */
    private function loaderFile(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'kernel_conformance_');
        self::assertIsString($path);
        $phpPath = $path . '.php';

        try {
            rename($path, $phpPath);
            file_put_contents($phpPath, $contents);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }

        $this->loaderFiles[] = $phpPath;

        return $phpPath;
    }

    protected function tearDown(): void
    {
        foreach ($this->loaderFiles as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        $this->loaderFiles = [];
        parent::tearDown();
    }

    public function testCliRedirectsLoaderAndProviderOutputToStderr(): void
    {
        $loader = $this->loaderFile(<<<'PHP'
<?php

declare(strict_types=1);

use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticEvaluation;
use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticRequest;
use AlFalaq\GeomagneticKernel\Tests\Conformance\Support\SyntheticProvider;

echo "LOADER-NOISE\n";

return new class implements \AlFalaq\AlFalaq\Geomagnetism\Contracts\GeomagneticModel {
    public function evaluate(GeomagneticRequest $request): GeomagneticEvaluation
    {
        echo "EVAL-NOISE\n";

        return (new SyntheticProvider())->evaluate($request);
    }
};
PHP);

        $result = $this->runCli(['--provider=' . $loader]);

        self::assertSame(0, $result['exit']);
        self::assertStringContainsString('LOADER-NOISE', $result['stderr']);
        self::assertStringContainsString('EVAL-NOISE', $result['stderr']);
        $report = $this->decodeReport($result['stdout']);
        self::assertTrue($report['passed']);
    }

    public function testCliReportsFailureWhenProviderExceptionMessageContainsInvalidUtf8(): void
    {
        $loader = $this->loaderFile(<<<'PHP'
<?php

declare(strict_types=1);

use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticEvaluation;
use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticRequest;

return new class implements \AlFalaq\AlFalaq\Geomagnetism\Contracts\GeomagneticModel {
    public function evaluate(GeomagneticRequest $request): GeomagneticEvaluation
    {
        throw new RuntimeException("boom \xFF\xFE");
    }
};
PHP);

        $result = $this->runCli(['--provider=' . $loader]);

        self::assertSame(1, $result['exit']);
        $report = $this->decodeReport($result['stdout']);
        self::assertFalse($report['passed']);
        self::assertNotSame([], $report['failures']);
    }

    public function testCliRejectsDuplicateProviderOption(): void
    {
        $result = $this->runCli(['--provider=/nonexistent-a.php', '--provider=/nonexistent-b.php']);

        self::assertSame(2, $result['exit']);
        self::assertSame('', $result['stdout']);
        self::assertStringContainsString('Duplicate --provider', $result['stderr']);
    }

    public function testCliRejectsOptionTokenAsProviderValue(): void
    {
        $result = $this->runCli(['--provider', '--help']);

        self::assertSame(2, $result['exit']);
        self::assertSame('', $result['stdout']);
        self::assertStringContainsString('Missing value after --provider', $result['stderr']);
    }

    public function testCliRunsFromSubdirectoryWorkingDirectory(): void
    {
        $loader = $this->loaderFile(<<<'PHP'
<?php

declare(strict_types=1);

return new \AlFalaq\GeomagneticKernel\Tests\Conformance\Support\SyntheticProvider();
PHP);

        $result = $this->runCli(['--provider=' . $loader], __DIR__);

        self::assertSame(0, $result['exit']);
        $report = $this->decodeReport($result['stdout']);
        self::assertTrue($report['passed']);
    }

    public function testCliRedirectsDirectStdoutWritesAndNestedProviderBuffersToStderr(): void
    {
        $loader = $this->loaderFile(<<<'PHP'
<?php

declare(strict_types=1);

use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticEvaluation;
use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticRequest;
use AlFalaq\GeomagneticKernel\Tests\Conformance\Support\SyntheticProvider;

fwrite(STDOUT, "DIRECT-NOISE\n");
echo "LOADER-NOISE\n";
ob_start();
echo "NESTED-NOISE\n";

return new class implements \AlFalaq\AlFalaq\Geomagnetism\Contracts\GeomagneticModel {
    public function evaluate(GeomagneticRequest $request): GeomagneticEvaluation
    {
        fwrite(STDOUT, "EVAL-DIRECT-NOISE\n");

        return (new SyntheticProvider())->evaluate($request);
    }
};
PHP);

        $result = $this->runCli(['--provider=' . $loader]);

        self::assertSame(0, $result['exit']);
        self::assertStringContainsString('DIRECT-NOISE', $result['stderr']);
        self::assertStringContainsString('LOADER-NOISE', $result['stderr']);
        self::assertStringContainsString('NESTED-NOISE', $result['stderr']);
        self::assertStringContainsString('EVAL-DIRECT-NOISE', $result['stderr']);
        $report = $this->decodeReport($result['stdout']);
        self::assertTrue($report['passed']);
    }

    public function testCliReturnsExitTwoWhenProviderLoaderExitsEarly(): void
    {
        $loader = $this->loaderFile(<<<'PHP'
<?php

exit(0);
PHP);

        $result = $this->runCli(['--provider=' . $loader]);

        self::assertSame(2, $result['exit']);
        self::assertSame('', $result['stdout']);
        self::assertStringContainsString('terminated before a valid report', $result['stderr']);
    }

    public function testCliDrainsLargeStderrWhenStdoutWritesOnlyOneByte(): void
    {
        $loader = $this->loaderFile(<<<'PHP'
<?php

declare(strict_types=1);

echo "x";
fwrite(STDERR, str_repeat("e", 262144));

return null;
PHP);

        $result = $this->runCli(['--provider=' . $loader]);

        self::assertSame(2, $result['exit']);
        self::assertSame('', $result['stdout']);
        self::assertStringContainsString(str_repeat('e', 1024), $result['stderr']);
    }

    public function testCliAcceptsExplicitAutoloadOption(): void
    {
        $loader = $this->loaderFile(<<<'PHP'
<?php

declare(strict_types=1);

return new \AlFalaq\GeomagneticKernel\Tests\Conformance\Support\SyntheticProvider();
PHP);

        $result = $this->runCli([
            '--provider=' . $loader,
            '--autoload=' . dirname(__DIR__, 2) . '/vendor/autoload.php',
        ]);

        self::assertSame(0, $result['exit']);
        self::assertTrue($this->decodeReport($result['stdout'])['passed']);
    }

    /**
     * Run the conformance CLI without a shell.
     *
     * @param list<string> $arguments CLI arguments after the script path.
     * @return array{exit: int, stdout: string, stderr: string}
     */
    private function runCli(array $arguments, ?string $workingDirectory = null): array
    {
        $command = array_merge([PHP_BINARY, dirname(__DIR__, 2) . '/tools/conformance.php'], $arguments);
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $process = proc_open($command, $descriptors, $pipes, $workingDirectory ?? dirname(__DIR__, 2));
        self::assertIsResource($process);

        fclose($pipes[0]);
        $stdout = '';
        $stderr = '';
        $open = [1 => $pipes[1], 2 => $pipes[2]];
        while ($open !== []) {
            $read = $open;
            $write = null;
            $except = null;
            if (stream_select($read, $write, $except, 1) === false) {
                break;
            }
            foreach ($read as $stream) {
                $chunk = fread($stream, 8192);
                $key = array_search($stream, $open, true);
                if ($key === false) {
                    continue;
                }
                if ($chunk === false || $chunk === '') {
                    fclose($stream);
                    unset($open[$key]);
                    continue;
                }
                if ($key === 1) {
                    $stdout .= $chunk;
                } else {
                    $stderr .= $chunk;
                }
            }
        }
        foreach ($open as $stream) {
            fclose($stream);
        }
        $exit = proc_close($process);

        return [
            'exit' => $exit,
            'stdout' => $stdout,
            'stderr' => $stderr,
        ];
    }

    /**
     * Decode the CLI JSON report.
     *
     * @param string $stdout Captured standard output.
     * @return array{passed: bool, evaluations: int, failures: list<string>}
     */
    private function decodeReport(string $stdout): array
    {
        $decoded = json_decode($stdout, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        self::assertSame(['evaluations', 'failures', 'passed'], $this->sortedKeys($decoded));
        self::assertSame([], $this->findForbiddenKeys($decoded));
        $passed = $decoded['passed'] ?? null;
        self::assertIsBool($passed);
        $evaluations = $decoded['evaluations'] ?? null;
        self::assertIsInt($evaluations);
        $failures = $decoded['failures'] ?? null;
        self::assertIsArray($failures);
        $failureList = [];
        foreach ($failures as $failure) {
            self::assertIsString($failure);
            $failureList[] = $failure;
        }

        return [
            'passed' => $passed,
            'evaluations' => $evaluations,
            'failures' => $failureList,
        ];
    }

    public function testReportKeyAssertionsDetectForbiddenExtraKeys(): void
    {
        $payload = ['passed' => true, 'evaluations' => 1, 'failures' => [], 'status' => 'unexpected'];

        self::assertNotSame(['evaluations', 'failures', 'passed'], $this->sortedKeys($payload));
        self::assertSame(['status'], $this->findForbiddenKeys($payload));
    }

    /**
     * @param array<array-key, mixed> $payload
     * @return list<string>
     */
    private function sortedKeys(array $payload): array
    {
        $keys = array_map(static fn(int|string $key): string => (string) $key, array_keys($payload));
        sort($keys);

        return $keys;
    }

    /**
     * @param array<array-key, mixed> $payload
     * @return list<string>
     */
    private function findForbiddenKeys(array $payload): array
    {
        $forbidden = ['status', 'applicability_status', 'unavailable'];
        $found = [];

        foreach ($payload as $key => $value) {
            if (is_string($key) && in_array($key, $forbidden, true)) {
                $found[] = $key;
            }
            if (is_array($value)) {
                $found = array_merge($found, $this->findForbiddenKeys($value));
            }
        }

        return $found;
    }
}
