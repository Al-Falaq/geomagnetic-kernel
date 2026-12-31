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

    /**
     * Run the conformance CLI without a shell.
     *
     * @param list<string> $arguments CLI arguments after the script path.
     * @return array{exit: int, stdout: string, stderr: string}
     */
    private function runCli(array $arguments): array
    {
        $command = array_merge([PHP_BINARY, 'tools/conformance.php'], $arguments);
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $process = proc_open($command, $descriptors, $pipes, dirname(__DIR__, 2));
        self::assertIsResource($process);

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);

        self::assertIsString($stdout);
        self::assertIsString($stderr);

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

    /**
     * @param array<string, mixed> $payload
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
