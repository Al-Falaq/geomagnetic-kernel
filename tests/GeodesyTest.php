<?php

declare(strict_types=1);

namespace AlFalaq\GeomagneticKernel\Tests;

use AlFalaq\GeomagneticKernel\Geodesy\GeocentricPoint;
use AlFalaq\GeomagneticKernel\Geodesy\GeodeticPoint;
use AlFalaq\GeomagneticKernel\Geodesy\Wgs84;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * WGS84 geodetic<->geocentric conversion contract (PR 3 Task 2).
 */
final class GeodesyTest extends TestCase
{
    public function testWgs84ConstantsAreTheDocumentedWgs84Ellipsoid(): void
    {
        self::assertSame(6378137.0, Wgs84::SEMI_MAJOR_AXIS_M);
        self::assertSame(1.0 / 298.257223563, Wgs84::FLATTENING);
        self::assertSame(6378.137, Wgs84::SEMI_MAJOR_AXIS_KM);
        self::assertSame(
            (1.0 / 298.257223563) * (2.0 - (1.0 / 298.257223563)),
            Wgs84::ECCENTRICITY_SQUARED,
        );
    }

    public function testEquatorAtEllipsoidSurfaceHasEquatorialRadiusAndZeroGeocentricLatitude(): void
    {
        $geocentric = Wgs84::toGeocentric(new GeodeticPoint(0.0, 17.25, 0.0));

        self::assertSame(0.0, $geocentric->latitudeDegrees);
        self::assertEqualsWithDelta(6378.137, $geocentric->radiusKm, 1.0e-12);
        self::assertSame(17.25, $geocentric->longitudeDegrees);
    }

    public function testMidLatitudeReferencePointUsesWgs84GeodeticNotGeocentricLatitude(): void
    {
        $geocentric = Wgs84::toGeocentric(new GeodeticPoint(45.0, -75.0, 0.0));

        self::assertEqualsWithDelta(44.80757678401803, $geocentric->latitudeDegrees, 1.0e-11);
        self::assertEqualsWithDelta(6367.489543863466, $geocentric->radiusKm, 1.0e-9);
        self::assertSame(-75.0, $geocentric->longitudeDegrees);
    }

    public function testPolesUseTheSemiMinorAxisAtTheSurface(): void
    {
        $north = Wgs84::toGeocentric(new GeodeticPoint(90.0, 123.0, 0.0));
        $south = Wgs84::toGeocentric(new GeodeticPoint(-90.0, -42.0, 0.0));

        self::assertSame(90.0, $north->latitudeDegrees);
        self::assertSame(-90.0, $south->latitudeDegrees);
        self::assertEqualsWithDelta(6356.752314245179, $north->radiusKm, 1.0e-9);
        self::assertEqualsWithDelta(6356.752314245179, $south->radiusKm, 1.0e-9);
        self::assertSame(123.0, $north->longitudeDegrees);
        self::assertSame(-42.0, $south->longitudeDegrees);
    }

    /**
     * @return iterable<string, array{0: float, 1: float, 2: float}>
     */
    public static function roundTripCases(): iterable
    {
        yield 'equator surface' => [0.0, 0.0, 0.0];
        yield 'mid latitude positive height' => [45.123456, -75.987654, 1.234];
        yield 'mid latitude negative height' => [-33.865143, 151.2099, -0.45];
        yield 'high altitude' => [3.139, 101.6869, 100.0];
        yield 'north pole' => [90.0, 123.0, 0.0];
        yield 'south pole negative height' => [-90.0, -42.0, -1.5];
        yield 'near north pole' => [89.999, 15.0, 2.5];
        yield 'near south pole' => [-89.999, -150.0, 0.0];
        yield 'antimeridian' => [10.0, 180.0, 0.0];
    }

    #[DataProvider('roundTripCases')]
    public function testGeodeticGeocentricGeodeticRoundTripIsStable(
        float $latitudeDegrees,
        float $longitudeDegrees,
        float $heightKm,
    ): void {
        $original = new GeodeticPoint($latitudeDegrees, $longitudeDegrees, $heightKm);
        $geocentric = Wgs84::toGeocentric($original);
        $roundTripped = Wgs84::toGeodetic($geocentric);

        self::assertEqualsWithDelta($latitudeDegrees, $roundTripped->latitudeDegrees, 1.0e-10);
        self::assertEqualsWithDelta($longitudeDegrees, $roundTripped->longitudeDegrees, 1.0e-10);
        self::assertEqualsWithDelta($heightKm, $roundTripped->heightKm, 1.0e-8);
    }

    /**
     * @return iterable<string, array{0: float, 1: float}>
     */
    public static function invalidPairCases(): iterable
    {
        yield 'NaN latitude' => [NAN, 0.0];
        yield 'INF longitude' => [0.0, INF];
        yield '-INF latitude' => [-INF, 0.0];
        yield 'latitude above 90' => [90.0001, 0.0];
        yield 'latitude below -90' => [-90.0001, 0.0];
        yield 'longitude above 180' => [0.0, 180.0001];
        yield 'longitude below -180' => [0.0, -180.0001];
        yield 'NaN longitude' => [0.0, NAN];
    }

    #[DataProvider('invalidPairCases')]
    public function testPointsRejectNonFiniteOrOutOfRangeCoordinates(float $latitude, float $longitude): void
    {
        $this->expectException(InvalidArgumentException::class);

        new GeodeticPoint($latitude, $longitude, 0.0);
    }

    #[DataProvider('invalidPairCases')]
    public function testGeocentricPointsRejectNonFiniteOrOutOfRangeCoordinates(float $latitude, float $longitude): void
    {
        $this->expectException(InvalidArgumentException::class);

        new GeocentricPoint(6371.2, $latitude, $longitude);
    }

    /**
     * @return iterable<string, array{0: mixed}>
     */
    public static function invalidNumericValues(): iterable
    {
        yield 'NaN' => [NAN];
        yield 'INF' => [INF];
        yield '-INF' => [-INF];
        yield 'bool' => [true];
        yield 'string' => ['0.0'];
        yield 'null' => [null];
    }

    #[DataProvider('invalidNumericValues')]
    public function testGeodeticHeightRejectsNonFiniteOrNonNumericValues(mixed $height): void
    {
        $this->expectException(InvalidArgumentException::class);

        new GeodeticPoint(0.0, 0.0, $height);
    }

    #[DataProvider('invalidNumericValues')]
    public function testGeocentricRadiusRejectsNonFiniteOrNonNumericValues(mixed $radius): void
    {
        $this->expectException(InvalidArgumentException::class);

        new GeocentricPoint($radius, 0.0, 0.0);
    }

    /**
     * @return iterable<string, array{0: float}>
     */
    public static function nonPositiveRadii(): iterable
    {
        yield 'zero' => [0.0];
        yield 'negative' => [-6371.2];
        yield 'negative zero' => [-0.0];
    }

    #[DataProvider('nonPositiveRadii')]
    public function testGeocentricRadiusMustBeStrictlyPositive(float $radius): void
    {
        $this->expectException(InvalidArgumentException::class);

        new GeocentricPoint($radius, 0.0, 0.0);
    }

    public function testNegativeHeightIsAcceptedAsLongAsThePointIsNotAtEarthCenter(): void
    {
        $point = new GeodeticPoint(12.5, -44.5, -1.25);
        $geocentric = Wgs84::toGeocentric($point);

        self::assertSame(-1.25, $point->heightKm);
        self::assertGreaterThan(0.0, $geocentric->radiusKm);
    }

    public function testToGeodeticRejectsNearCentrePointWhoseIterationDoesNotConverge(): void
    {
        $this->expectException(InvalidArgumentException::class);

        // 40 km from the centre: the fixed-point iteration needs far more
        // than the bounded iteration count, so the result is rejected
        // instead of returning an unconverged latitude.
        Wgs84::toGeodetic(new GeocentricPoint(40.0, 0.5, 0.0));
    }

    public function testTinyRadiusEquatorialPointIsNotMisclassifiedAsPolar(): void
    {
        $geodetic = Wgs84::toGeodetic(new GeocentricPoint(1.0e-12, 0.0, 10.0));

        self::assertEqualsWithDelta(0.0, $geodetic->latitudeDegrees, 1.0e-9);
        self::assertEqualsWithDelta(-6378.137, $geodetic->heightKm, 1.0e-9);
    }

    public function testPoleAtSemiMinorAxisHeightRemainsFiniteNearEarthCentre(): void
    {
        // Floating-point cos(90 deg) is nonzero, so this stays just above the
        // axis and returns a tiny positive finite radius rather than NaN.
        $geocentric = Wgs84::toGeocentric(new GeodeticPoint(90.0, 123.0, -6356.7523142451792));

        self::assertGreaterThan(0.0, $geocentric->radiusKm);
        self::assertTrue(is_finite($geocentric->radiusKm));
        self::assertTrue(is_finite($geocentric->latitudeDegrees));
    }

    /**
     * @return iterable<string, array{0: float, 1: float, 2: float}>
     */
    public static function heightsCrossingEllipsoidAxis(): iterable
    {
        yield 'equator past axis' => [0.0, 0.0, -7000.0];
        yield 'equator at axis' => [0.0, 0.0, -6378.137];
        yield 'mid latitude past axis' => [45.0, 30.0, -7000.0];
        yield 'pole past axis' => [90.0, 123.0, -6400.0];
    }

    #[DataProvider('heightsCrossingEllipsoidAxis')]
    public function testToGeocentricRejectsHeightAtOrPastEllipsoidAxis(
        float $latitudeDegrees,
        float $longitudeDegrees,
        float $heightKm,
    ): void {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('height crosses the ellipsoid rotation axis');

        Wgs84::toGeocentric(new GeodeticPoint($latitudeDegrees, $longitudeDegrees, $heightKm));
    }
}
