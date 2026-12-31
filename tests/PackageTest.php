<?php

declare(strict_types=1);

namespace AlFalaq\GeomagneticKernel\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Composer package boundary: PHP-only runtime and dev-only conformance dependency.
 */
final class PackageTest extends TestCase
{
    public function testRuntimeRequirementIsPhpOnlyAndCoreIsDevOnly(): void
    {
        $composer = $this->composerManifest();

        self::assertSame(['php' => '>=8.2'], $composer['require'] ?? null);
        $requireDev = $composer['require-dev'] ?? null;
        self::assertIsArray($requireDev);
        self::assertSame('^1.0.0', $requireDev['al-falaq/al-falaq'] ?? null);
        self::assertArrayNotHasKey('repositories', $composer);
    }

    public function testPackageExposesKernelAndDevelopmentConformanceAutoloading(): void
    {
        $composer = $this->composerManifest();

        $autoload = $composer['autoload'] ?? null;
        self::assertIsArray($autoload);
        self::assertSame(
            ['AlFalaq\\GeomagneticKernel\\' => 'src/'],
            $autoload['psr-4'] ?? null,
        );

        $autoloadDev = $composer['autoload-dev'] ?? null;
        self::assertIsArray($autoloadDev);
        self::assertSame(
            [
                'AlFalaq\\GeomagneticKernel\\Conformance\\' => 'tools/Conformance/',
                'AlFalaq\\GeomagneticKernel\\Tests\\' => 'tests/',
            ],
            $autoloadDev['psr-4'] ?? null,
        );

        $bin = $composer['bin'] ?? null;
        self::assertIsArray($bin);
        self::assertContains('tools/conformance.php', $bin);
    }

    public function testNonPhpRuntimeDependencyCannotBeResolvedAsPackage(): void
    {
        $root = dirname(__DIR__);
        $lockPath = null;
        foreach ([$root . '/composer.lock', $root . '/composer.local.lock'] as $candidate) {
            if (is_file($candidate)) {
                $lockPath = $candidate;
                break;
            }
        }

        if ($lockPath === null) {
            self::markTestSkipped('No Composer lock file yet; run the documented bootstrap before testing.');
        }

        $lock = json_decode((string) file_get_contents($lockPath), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($lock);
        self::assertSame([], $lock['packages'] ?? null);
    }

    /**
     * @return array<string, mixed>
     */
    private function composerManifest(): array
    {
        $raw = file_get_contents(dirname(__DIR__) . '/composer.json');
        self::assertIsString($raw);
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        $manifest = [];
        foreach ($decoded as $key => $value) {
            self::assertIsString($key);
            $manifest[$key] = $value;
        }

        return $manifest;
    }
}
