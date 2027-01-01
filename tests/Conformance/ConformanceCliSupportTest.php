<?php

declare(strict_types=1);

namespace AlFalaq\GeomagneticKernel\Tests\Conformance;

use AlFalaq\GeomagneticKernel\Conformance\ConformanceCli;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Unit contract for the development-only conformance CLI support class.
 */
final class ConformanceCliSupportTest extends TestCase
{
    /** @var list<string> */
    private array $temporaryFiles = [];

    public function testParseArgumentsAcceptsProviderAndAutoloadOptions(): void
    {
        $provider = $this->temporaryFile('provider.php');
        $autoload = $this->temporaryFile('autoload.php');
        $parsed = ConformanceCli::parseArguments([
            'conformance.php',
            '--provider=' . $provider,
            '--autoload',
            $autoload,
        ]);

        self::assertFalse($parsed['help']);
        self::assertNull($parsed['error']);
        self::assertSame($provider, $parsed['provider']);
        self::assertSame($autoload, $parsed['autoload']);
        self::assertFalse($parsed['worker']);
    }

    public function testParseArgumentsShortCircuitsOnHelp(): void
    {
        $parsed = ConformanceCli::parseArguments(['conformance.php', '-h', '--unknown']);

        self::assertTrue($parsed['help']);
        self::assertNull($parsed['error']);
    }

    /**
     * @return iterable<string, array{0: list<string>, 1: string}>
     */
    public static function invalidArguments(): iterable
    {
        yield 'unknown option' => [['conformance.php', '--nope'], 'Unknown argument: --nope'];
        yield 'duplicate provider' => [
            ['conformance.php', '--provider=/tmp/a.php', '--provider=/tmp/b.php'],
            'Duplicate --provider option.',
        ];
        yield 'missing provider value' => [['conformance.php', '--provider', '--help'], 'Missing value after --provider.'];
        yield 'empty inline provider' => [['conformance.php', '--provider='], 'Missing --provider=<file.php>.'];
        yield 'missing provider' => [['conformance.php'], 'Missing --provider=<file.php>.'];
        yield 'worker without autoload' => [['conformance.php', '--worker', '--provider=/tmp/a.php'], 'Missing --autoload=<file.php>.'];
        yield 'worker without report' => [
            ['conformance.php', '--worker', '--provider=/tmp/a.php', '--autoload=/tmp/autoload.php'],
            'Missing --report=<file>.',
        ];
    }

    /**
     * @param list<string> $arguments Raw CLI arguments.
     * @param string $expectedError Expected usage error message.
     */
    #[DataProvider('invalidArguments')]
    public function testParseArgumentsRejectsInvalidUsage(array $arguments, string $expectedError): void
    {
        $parsed = ConformanceCli::parseArguments($arguments);

        self::assertSame($expectedError, $parsed['error']);
    }

    public function testParseArgumentsAcceptsWorkerModeWithRequiredPaths(): void
    {
        $parsed = ConformanceCli::parseArguments([
            'conformance.php',
            '--worker',
            '--provider=/tmp/provider.php',
            '--autoload=/tmp/autoload.php',
            '--report=/tmp/report.json',
        ]);

        self::assertNull($parsed['error']);
        self::assertTrue($parsed['worker']);
        self::assertSame('/tmp/provider.php', $parsed['provider']);
        self::assertSame('/tmp/autoload.php', $parsed['autoload']);
        self::assertSame('/tmp/report.json', $parsed['report']);
    }

    public function testResolveAutoloadPrefersExplicitThenComposerHookThenPackageRelative(): void
    {
        $explicit = $this->temporaryFile('autoload-explicit.php');
        $hook = $this->temporaryFile('autoload-hook.php');

        self::assertSame(
            $explicit,
            ConformanceCli::resolveAutoload($explicit, ['_composer_autoload_path' => $hook]),
        );
        self::assertSame(
            $hook,
            ConformanceCli::resolveAutoload(null, ['_composer_autoload_path' => $hook]),
        );
        self::assertSame(
            dirname(__DIR__, 2) . '/vendor/autoload.php',
            ConformanceCli::resolveAutoload('/nonexistent/autoload.php', ['_composer_autoload_path' => '/nonexistent/hook.php']),
        );
    }

    public function testRunWorkerWritesValidReportForCompliantProvider(): void
    {
        $loader = $this->temporaryFile('provider.php', <<<'PHP'
<?php

declare(strict_types=1);

return new \AlFalaq\GeomagneticKernel\Tests\Conformance\Support\SyntheticProvider();
PHP);
        $reportPath = $this->temporaryFile('report.json', '');

        $exit = ConformanceCli::runWorker(
            dirname(__DIR__, 2) . '/vendor/autoload.php',
            $loader,
            $reportPath,
        );

        self::assertSame(0, $exit);
        $report = ConformanceCli::readValidReport($reportPath);
        self::assertNotNull($report);
        self::assertTrue($report['passed']);
    }

    public function testRunWorkerReturnsTwoWithoutReportForInvalidLoaderReturn(): void
    {
        $loader = $this->temporaryFile('invalid-provider.php', "<?php\n\nreturn 'not a provider';\n");
        $reportPath = $this->temporaryFile('empty-report.json', '');

        self::assertSame(
            2,
            ConformanceCli::runWorker(dirname(__DIR__, 2) . '/vendor/autoload.php', $loader, $reportPath),
        );
        self::assertNull(ConformanceCli::readValidReport($reportPath));
    }

    public function testSpawnWorkerWritesReportAndForwardsDirectStdoutNoise(): void
    {
        $loader = $this->temporaryFile('noisy-provider.php', <<<'PHP'
<?php

declare(strict_types=1);

fwrite(STDOUT, "DIRECT-NOISE\n");

return new \AlFalaq\GeomagneticKernel\Tests\Conformance\Support\SyntheticProvider();
PHP);
        $reportPath = $this->temporaryFile('worker-report.json', '');

        $worker = ConformanceCli::spawnWorker(
            dirname(__DIR__, 2) . '/tools/conformance.php',
            $loader,
            dirname(__DIR__, 2) . '/vendor/autoload.php',
            $reportPath,
        );

        self::assertSame(0, $worker['exit']);
        self::assertStringContainsString('DIRECT-NOISE', $worker['output']);
        $report = ConformanceCli::readValidReport($reportPath);
        self::assertNotNull($report);
        self::assertTrue($report['passed']);
    }

    public function testSpawnWorkerReportsFailuresWithExitOne(): void
    {
        $loader = $this->temporaryFile('broken-provider.php', <<<'PHP'
<?php

declare(strict_types=1);

return new \AlFalaq\GeomagneticKernel\Tests\Conformance\Support\SyntheticProvider(ignoreHeight: true);
PHP);
        $reportPath = $this->temporaryFile('failed-report.json', '');

        $worker = ConformanceCli::spawnWorker(
            dirname(__DIR__, 2) . '/tools/conformance.php',
            $loader,
            dirname(__DIR__, 2) . '/vendor/autoload.php',
            $reportPath,
        );

        self::assertSame(1, $worker['exit']);
        $report = ConformanceCli::readValidReport($reportPath);
        self::assertNotNull($report);
        self::assertFalse($report['passed']);
    }

    public function testReadValidReportRejectsMalformedJsonAndMissingFields(): void
    {
        $malformed = $this->temporaryFile('malformed.json', '{not json');
        $incomplete = $this->temporaryFile('incomplete.json', '{"passed":true}');

        self::assertNull(ConformanceCli::readValidReport($malformed));
        self::assertNull(ConformanceCli::readValidReport($incomplete));
        self::assertNull(ConformanceCli::readValidReport('/nonexistent/report.json'));
    }

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        $this->temporaryFiles = [];
        parent::tearDown();
    }

    /**
     * @param string $contents Initial file contents.
     * @return string Absolute path.
     */
    private function temporaryFile(string $name, string $contents = "<?php\n"): string
    {
        $path = sys_get_temp_dir() . '/kernel_cli_support_' . bin2hex(random_bytes(4)) . '_' . $name;
        file_put_contents($path, $contents);
        $this->temporaryFiles[] = $path;

        return $path;
    }
}
