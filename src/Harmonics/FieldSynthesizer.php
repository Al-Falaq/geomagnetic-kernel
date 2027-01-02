<?php

declare(strict_types=1);

namespace AlFalaq\GeomagneticKernel\Harmonics;

use AlFalaq\GeomagneticKernel\Geodesy\GeodeticPoint;
use AlFalaq\GeomagneticKernel\Geodesy\Wgs84;
use AlFalaq\GeomagneticKernel\Support\Finite;
use InvalidArgumentException;

/**
 * Synthesizes local geodetic NED field components from caller-supplied coefficients.
 *
 * The pipeline converts the WGS84 geodetic point to geocentric spherical
 * coordinates, evaluates the Schmidt semi-normalized harmonic sum at the
 * caller-supplied spherical reference radius, and rotates the geocentric
 * north/east/down vector into the local geodetic NED frame. The reference
 * radius is an explicit parameter because it is a model convention, not a
 * kernel or WGS84 constant. No coefficient table, epoch or validity decision
 * lives here.
 *
 * Formula provenance (full bibliography in DESIGN.md §"References and
 * attribution"): the spherical-harmonic potential, radial factor
 * (referenceRadius/radius)^(n+2), geocentric north/east/down synthesis and the
 * rotation into the ellipsoidal NED frame by psi = geodetic - geocentric
 * latitude follow [WMM2025-TR §1.2], with the standard main-field convention
 * cross-checked against [IGRF14]. Finite-result guards are kernel-specific.
 *
 * @see https://doi.org/10.25923/prbc-s316
 * @see https://doi.org/10.1186/s40623-026-02382-2
 */
final class FieldSynthesizer
{
    private function __construct() {}

    /**
     * Evaluate local geodetic NED components at one geodetic point.
     *
     * @param GeodeticPoint $point WGS84 geodetic latitude/longitude in degrees and HAE height in km.
     * @param GaussCoefficients $coefficients Caller-supplied Gauss coefficient table.
     * @param mixed $referenceRadiusKm Finite strictly positive spherical reference radius in km.
     * @return NedField Local geodetic north/east/down components in the coefficient unit.
     */
    public static function synthesize(
        GeodeticPoint $point,
        GaussCoefficients $coefficients,
        mixed $referenceRadiusKm,
    ): NedField {
        $referenceRadius = Finite::positive($referenceRadiusKm, 'referenceRadiusKm');
        $geocentric = Wgs84::toGeocentric($point);
        $maxDegree = $coefficients->maxDegree();
        $basis = SchmidtLegendre::evaluate($maxDegree, $geocentric->latitudeDegrees);

        $longitudeRadians = deg2rad($geocentric->longitudeDegrees);
        $cosOrder = [];
        $sinOrder = [];
        for ($order = 0; $order <= $maxDegree; $order++) {
            $cosOrder[$order] = cos($order * $longitudeRadians);
            $sinOrder[$order] = sin($order * $longitudeRadians);
        }

        $ratio = $referenceRadius / $geocentric->radiusKm;
        if (! is_finite($ratio)) {
            throw new InvalidArgumentException(
                'Invalid reference radius: non-finite radius ratio rejected.',
            );
        }

        $geocentricNorth = 0.0;
        $geocentricEast = 0.0;
        $geocentricDown = 0.0;

        for ($degree = 1; $degree <= $maxDegree; $degree++) {
            $radialFactor = $ratio ** ($degree + 2);
            if (! is_finite($radialFactor)) {
                throw new InvalidArgumentException(
                    'Invalid field evaluation: non-finite radial term rejected.',
                );
            }

            for ($order = 0; $order <= $degree; $order++) {
                $g = $coefficients->g($degree, $order);
                $h = $coefficients->h($degree, $order);
                if ($g === 0.0 && $h === 0.0) {
                    continue;
                }

                $cosComponent = $g * $cosOrder[$order] + $h * $sinOrder[$order];
                $geocentricNorth += $radialFactor
                    * $cosComponent
                    * $basis->derivative($degree, $order);
                $geocentricDown -= ($degree + 1)
                    * $radialFactor
                    * $cosComponent
                    * $basis->normalized($degree, $order);

                if ($order > 0) {
                    $eastComponent = $g * $sinOrder[$order] - $h * $cosOrder[$order];
                    $geocentricEast += $radialFactor
                        * $order
                        * $eastComponent
                        * $basis->normalizedOverSinTheta($degree, $order);
                }
            }
        }

        $psi = deg2rad($point->latitudeDegrees - $geocentric->latitudeDegrees);
        $cosPsi = cos($psi);
        $sinPsi = sin($psi);
        $north = $geocentricNorth * $cosPsi + $geocentricDown * $sinPsi;
        $east = $geocentricEast;
        $down = -$geocentricNorth * $sinPsi + $geocentricDown * $cosPsi;

        if (! is_finite($north) || ! is_finite($east) || ! is_finite($down)) {
            throw new InvalidArgumentException(
                'Invalid field evaluation: synthesis produced a non-finite component.',
            );
        }

        return new NedField($north, $east, $down);
    }
}
