<?php

declare(strict_types=1);

namespace AlFalaq\GeomagneticKernel\Tests\Conformance;

use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticEpoch;
use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticHeight;
use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticRequest;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\GeomagneticKernel\Conformance\ConformanceHarness;
use AlFalaq\GeomagneticKernel\Conformance\ConformanceIdentity;
use AlFalaq\GeomagneticKernel\Conformance\ConformanceSubject;
use AlFalaq\GeomagneticKernel\Conformance\ConformanceVector;
use AlFalaq\GeomagneticKernel\Tests\Conformance\Support\ConformanceTestSupport;
use AlFalaq\GeomagneticKernel\Tests\Conformance\Support\SyntheticProvider;
use PHPUnit\Framework\TestCase;

/**
 * Development-only provider conformance harness contract (PR 3 Task 4).
 */
final class ConformanceHarnessTest extends TestCase
{
    public function testCompliantProviderPassesBatteryAndExpectedVector(): void
    {
        $subject = $this->compliantSubject();

        $report = ConformanceHarness::run($subject);

        self::assertTrue($report->passed, implode("\n", $report->failures));
        self::assertSame([], $report->failures);
        self::assertGreaterThanOrEqual(2, $report->evaluations);
    }

    public function testHarnessFailsWhenProviderReplacesTheCallerRequest(): void
    {
        $provider = new SyntheticProvider(echoRequest: false);
        $request = SyntheticProvider::request(100.0);

        $report = ConformanceHarness::run(new ConformanceSubject($provider, [$request]));

        self::assertFalse($report->passed);
        self::assertNotSame([], $report->failures);
        self::assertStringContainsString('request', strtolower(implode("\n", $report->failures)));
    }

    public function testHarnessFailsWhenProviderSilentlyIgnoresHeightAcrossPairedRequests(): void
    {
        $provider = new SyntheticProvider(ignoreHeight: true);
        $requests = [
            SyntheticProvider::request(0.0),
            SyntheticProvider::request(100.0),
        ];

        $report = ConformanceHarness::run(new ConformanceSubject($provider, $requests));

        self::assertFalse($report->passed);
        self::assertStringContainsString('height', strtolower(implode("\n", $report->failures)));
    }

    public function testHarnessPassesWhenProviderRespondsToPairedHeights(): void
    {
        $provider = new SyntheticProvider();
        $requests = [
            SyntheticProvider::request(0.0),
            SyntheticProvider::request(100.0),
        ];

        $report = ConformanceHarness::run(new ConformanceSubject($provider, $requests));

        self::assertTrue($report->passed, implode("\n", $report->failures));
    }

    public function testDefaultBatteryDetectsSilentHeightIgnoringProvider(): void
    {
        $report = ConformanceHarness::run(ConformanceSubject::default(
            new SyntheticProvider(ignoreHeight: true),
        ));

        self::assertFalse($report->passed);
        self::assertStringContainsString('height', strtolower(implode("\n", $report->failures)));
    }

    public function testHarnessAcceptsCoreNonBlankRevisionSemantics(): void
    {
        $provider = new SyntheticProvider(revision: "\0");
        $request = SyntheticProvider::request();
        $identity = new ConformanceIdentity(
            'geomagnetic.model.test',
            "\0",
            SyntheticProvider::evaluatorSource(),
            SyntheticProvider::coefficientSource(),
        );

        $report = ConformanceHarness::run(new ConformanceSubject($provider, [$request], [], $identity));

        self::assertTrue($report->passed, implode("\n", $report->failures));
    }

    public function testHarnessFailsWhenIdentityChangesBetweenRequests(): void
    {
        $provider = new SyntheticProvider(varyRevision: true);
        $requests = [
            SyntheticProvider::request(),
            new GeomagneticRequest(
                Coordinates::fromDegrees(51.5074, -0.1278),
                GeomagneticEpoch::fromDecimalYear(2025.0),
                GeomagneticHeight::surface(),
            ),
        ];

        $report = ConformanceHarness::run(new ConformanceSubject($provider, $requests));

        self::assertFalse($report->passed);
        self::assertStringContainsString(
            'identity changed',
            strtolower(implode("\n", $report->failures)),
        );
    }

    public function testHarnessFailsWhenExpectedIdentityMismatchesExactly(): void
    {
        $provider = new SyntheticProvider();
        $expected = new ConformanceIdentity(
            'geomagnetic.model.test',
            'test-revision-expected',
            SyntheticProvider::evaluatorSource(),
            SyntheticProvider::coefficientSource(),
        );

        $report = ConformanceHarness::run(new ConformanceSubject(
            $provider,
            [SyntheticProvider::request()],
            [],
            $expected,
        ));

        self::assertFalse($report->passed);
        self::assertStringContainsString(
            'expected identity',
            strtolower(implode("\n", $report->failures)),
        );
    }

    public function testHarnessFailsOnFlippedEastSignAgainstExpectedVector(): void
    {
        $provider = new SyntheticProvider(east: -10.0);
        $request = SyntheticProvider::request();
        $vector = new ConformanceVector($request, 100.0, 10.0, -50.0, 1.0e-9);

        $report = ConformanceHarness::run(new ConformanceSubject($provider, [], [$vector]));

        self::assertFalse($report->passed);
        $message = implode("\n", $report->failures);
        self::assertStringContainsString('east', strtolower($message));
        self::assertStringContainsString('NED sign', $message);
    }

    public function testHarnessAppliesExpectedVectorToleranceToSignNearZero(): void
    {
        $provider = new SyntheticProvider(north: 100.0, east: -0.01, down: -50.0);
        $request = SyntheticProvider::request();
        $vector = new ConformanceVector($request, 100.0, 0.01, -50.0, 0.1);

        $report = ConformanceHarness::run(new ConformanceSubject($provider, [], [$vector]));

        self::assertTrue($report->passed, implode("\n", $report->failures));
        self::assertSame([], $report->failures);
    }

    public function testHarnessChecksDeclinationSignForNegativeNorthEastComponents(): void
    {
        $provider = new SyntheticProvider(north: -100.0, east: -10.0, down: 50.0);
        $report = ConformanceHarness::run(new ConformanceSubject($provider, [SyntheticProvider::request()]));

        self::assertTrue($report->passed, implode("\n", $report->failures));
        self::assertSame([], $report->failures);
    }

    public function testHarnessAcceptsNegativeNorthWithZeroEast(): void
    {
        $provider = new SyntheticProvider(north: -100.0, east: 0.0, down: 50.0);
        $report = ConformanceHarness::run(new ConformanceSubject($provider, [SyntheticProvider::request()]));

        self::assertTrue($report->passed, implode("\n", $report->failures));
        self::assertSame([], $report->failures);
    }

    public function testHarnessSkipsHeightSensitivityForSubMillimetreHeightPair(): void
    {
        $provider = new SyntheticProvider(ignoreHeight: true);
        $requests = [
            SyntheticProvider::request(0.0),
            SyntheticProvider::request(1.0e-14),
        ];

        $report = ConformanceHarness::run(new ConformanceSubject($provider, $requests));

        self::assertTrue($report->passed, implode("\n", $report->failures));
        self::assertSame([], $report->failures);
    }

    public function testHarnessFailsWhenProviderThrowsOnDegenerateField(): void
    {
        $provider = new SyntheticProvider(north: 0.0, east: 0.0, down: 10.0);

        $report = ConformanceHarness::run(new ConformanceSubject($provider, [SyntheticProvider::request()]));

        self::assertFalse($report->passed);
        self::assertStringContainsString('threw', strtolower(implode("\n", $report->failures)));
    }

    public function testReportEmitsNoForbiddenStatusOrUnavailableKeys(): void
    {
        $report = ConformanceHarness::run($this->compliantSubject());
        $payload = $report->toArray();

        self::assertSame(['evaluations', 'failures', 'passed'], ConformanceTestSupport::sortedKeys($payload));
        self::assertSame([], ConformanceTestSupport::findForbiddenKeys($payload));

        $encoded = json_encode($payload, JSON_THROW_ON_ERROR);
        foreach (['"status"', '"applicability_status"', '"unavailable"'] as $forbidden) {
            self::assertStringNotContainsString($forbidden, $encoded);
        }
    }

    private function compliantSubject(): ConformanceSubject
    {
        $provider = new SyntheticProvider();
        $request = SyntheticProvider::request();
        $expectedIdentity = new ConformanceIdentity(
            'geomagnetic.model.test',
            'test-revision-v1',
            SyntheticProvider::evaluatorSource(),
            SyntheticProvider::coefficientSource(),
        );
        $vector = new ConformanceVector($request, 100.0, 10.0, -50.0, 1.0e-9);

        return new ConformanceSubject(
            $provider,
            [$request],
            [$vector],
            $expectedIdentity,
        );
    }

}
