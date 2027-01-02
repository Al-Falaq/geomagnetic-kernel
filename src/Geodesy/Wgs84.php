<?php

declare(strict_types=1);

namespace AlFalaq\GeomagneticKernel\Geodesy;

use InvalidArgumentException;

/**
 * WGS84 ellipsoid constants and geodetic<->geocentric conversion primitives.
 *
 * Geodetic latitude/longitude are degrees and height is kilometres above the
 * WGS84 ellipsoid (HAE). The conversion is pure arithmetic with no terrain,
 * mean-sea-level or geoid model assumptions.
 *
 * Formula provenance (full bibliography in DESIGN.md §"References and
 * attribution"): WGS84 ellipsoid constants and the geodetic→geocentric
 * conversion follow [WMM2025-TR §1.2]; the iterative geocentric→geodetic
 * inverse follows [Bowring 1976] (see also [Vermeille 2002] for a direct
 * alternative). The iteration bound, convergence threshold and axis-crossing
 * rejection are kernel-specific numerical guards.
 *
 * @see https://doi.org/10.25923/prbc-s316
 * @see https://doi.org/10.1179/sre.1976.23.181.323
 */
final class Wgs84
{
    /** WGS84 semi-major axis in metres. */
    public const SEMI_MAJOR_AXIS_M = 6378137.0;

    /** WGS84 flattening (1 / 298.257223563). */
    public const FLATTENING = 1.0 / 298.257223563;

    /** WGS84 semi-major axis in kilometres. */
    public const SEMI_MAJOR_AXIS_KM = self::SEMI_MAJOR_AXIS_M / 1000.0;

    /** WGS84 first eccentricity squared, f * (2 - f). */
    public const ECCENTRICITY_SQUARED = self::FLATTENING * (2.0 - self::FLATTENING);

    /** Semi-minor axis in kilometres, a * (1 - f). */
    private const SEMI_MINOR_AXIS_KM = self::SEMI_MAJOR_AXIS_KM * (1.0 - self::FLATTENING);

    /** Convergence threshold in radians for the inverse conversion. */
    private const INVERSE_TOLERANCE_RAD = 1.0e-15;

    /** Maximum inverse iterations before the result is rejected as unconverged. */
    private const INVERSE_MAX_ITERATIONS = 20;

    /**
     * Horizontal radius relative to the geocentric radius below which the
     * point is treated as polar. The test is relative so that points very
     * close to the Earth centre are not misclassified as polar merely
     * because their absolute horizontal radius is tiny.
     */
    private const POLAR_HORIZONTAL_RATIO = 1.0e-12;

    private function __construct() {}

    /**
     * Convert WGS84 geodetic coordinates to geocentric spherical coordinates.
     *
     * @param GeodeticPoint $geodetic Geodetic latitude/longitude in degrees and HAE height in km.
     * @return GeocentricPoint Geocentric radius in km, latitude and longitude in degrees.
     */
    public static function toGeocentric(GeodeticPoint $geodetic): GeocentricPoint
    {
        $latitude = deg2rad($geodetic->latitudeDegrees);
        $longitude = deg2rad($geodetic->longitudeDegrees);
        $sinLatitude = sin($latitude);
        $cosLatitude = cos($latitude);
        $heightKm = $geodetic->heightKm;

        $primeVerticalKm = self::SEMI_MAJOR_AXIS_KM / sqrt(
            1.0 - self::ECCENTRICITY_SQUARED * $sinLatitude * $sinLatitude,
        );

        // A height at or beyond -primeVerticalKm places the point on or across
        // the ellipsoid's rotation axis, where the geodetic meridian longitude
        // and the geocentric-to-geodetic frame rotation are no longer defined
        // by the caller's longitude. Reject rather than silently flip sides.
        if ($primeVerticalKm + $heightKm <= 0.0) {
            throw new InvalidArgumentException(
                'Invalid geodetic point: height crosses the ellipsoid rotation axis.',
            );
        }

        $horizontalKm = ($primeVerticalKm + $heightKm) * $cosLatitude;
        $xKm = $horizontalKm * cos($longitude);
        $yKm = $horizontalKm * sin($longitude);
        $zKm = ($primeVerticalKm * (1.0 - self::ECCENTRICITY_SQUARED) + $heightKm) * $sinLatitude;

        $radiusKm = hypot(hypot($xKm, $yKm), $zKm);

        if (! is_finite($radiusKm) || $radiusKm <= 0.0) {
            throw new InvalidArgumentException(
                'Invalid geodetic point: conversion produced a non-positive or non-finite radius.',
            );
        }

        $latitudeGeocentric = rad2deg(atan2($zKm, hypot($xKm, $yKm)));

        return new GeocentricPoint($radiusKm, $latitudeGeocentric, $geodetic->longitudeDegrees);
    }

    /**
     * Convert geocentric spherical coordinates to WGS84 geodetic coordinates.
     *
     * @param GeocentricPoint $geocentric Geocentric radius in km, latitude and longitude in degrees.
     * @return GeodeticPoint Geodetic latitude/longitude in degrees and HAE height in km.
     */
    public static function toGeodetic(GeocentricPoint $geocentric): GeodeticPoint
    {
        $latitudeGeocentric = deg2rad($geocentric->latitudeDegrees);
        $radiusKm = $geocentric->radiusKm;
        $cosLatitude = cos($latitudeGeocentric);
        $sinLatitude = sin($latitudeGeocentric);

        $horizontalKm = $radiusKm * $cosLatitude;
        $zKm = $radiusKm * $sinLatitude;

        if ($horizontalKm < $radiusKm * self::POLAR_HORIZONTAL_RATIO) {
            return new GeodeticPoint(
                $zKm >= 0.0 ? 90.0 : -90.0,
                $geocentric->longitudeDegrees,
                $radiusKm - self::SEMI_MINOR_AXIS_KM,
            );
        }

        $latitude = atan2(
            $zKm,
            $horizontalKm * (1.0 - self::ECCENTRICITY_SQUARED),
        );

        $converged = false;

        for ($iteration = 0; $iteration < self::INVERSE_MAX_ITERATIONS; $iteration++) {
            $sinLatitude = sin($latitude);
            $primeVerticalKm = self::SEMI_MAJOR_AXIS_KM / sqrt(
                1.0 - self::ECCENTRICITY_SQUARED * $sinLatitude * $sinLatitude,
            );
            $nextLatitude = atan2(
                $zKm + self::ECCENTRICITY_SQUARED * $primeVerticalKm * $sinLatitude,
                $horizontalKm,
            );

            if (abs($nextLatitude - $latitude) < self::INVERSE_TOLERANCE_RAD) {
                $latitude = $nextLatitude;
                $converged = true;
                break;
            }

            $latitude = $nextLatitude;
        }

        if (! $converged) {
            // Points very close to the Earth centre make the fixed-point
            // iteration converge arbitrarily slowly; reject them instead
            // of returning an unconverged latitude.
            throw new InvalidArgumentException(
                'Invalid geocentric point: geodetic latitude iteration did not converge.',
            );
        }

        $sinLatitude = sin($latitude);
        $cosLatitude = cos($latitude);
        $heightKm = $horizontalKm * $cosLatitude
            + $zKm * $sinLatitude
            - self::SEMI_MAJOR_AXIS_KM * sqrt(
                1.0 - self::ECCENTRICITY_SQUARED * $sinLatitude * $sinLatitude,
            );

        return new GeodeticPoint(rad2deg($latitude), $geocentric->longitudeDegrees, $heightKm);
    }
}
