<?php

declare(strict_types=1);

namespace AlFalaq\GeomagneticKernel\Geodesy;

use AlFalaq\GeomagneticKernel\Support\Finite;
use InvalidArgumentException;

/**
 * Geocentric spherical position: radius, geocentric latitude and longitude.
 *
 * Radius is kilometres from the WGS84 Earth centre and must be strictly
 * positive. Latitude and longitude are degrees within [-90, 90] and
 * [-180, 180]. Longitude is preserved through polar conversions where the
 * meridian is otherwise geometrically degenerate.
 *
 * Coordinates follow the geocentric spherical convention of [WMM2025-TR §1.2]
 * (full bibliography in DESIGN.md §"References and attribution").
 */
final readonly class GeocentricPoint
{
    /** Distance from the Earth centre in kilometres, strictly positive. */
    public float $radiusKm;

    /** Geocentric latitude in degrees, within [-90, 90]. */
    public float $latitudeDegrees;

    /** Geocentric longitude in degrees, within [-180, 180]. */
    public float $longitudeDegrees;

    /**
     * Bind one validated geocentric point.
     *
     * @param mixed $radiusKm Distance from the Earth centre in kilometres.
     * @param mixed $latitudeDegrees Geocentric latitude in degrees.
     * @param mixed $longitudeDegrees Geocentric longitude in degrees.
     */
    public function __construct(mixed $radiusKm, mixed $latitudeDegrees, mixed $longitudeDegrees)
    {
        $radius = Finite::positive($radiusKm, 'radiusKm');
        $latitude = Finite::float($latitudeDegrees, 'latitudeDegrees');
        $longitude = Finite::float($longitudeDegrees, 'longitudeDegrees');

        if ($latitude < -90.0 || $latitude > 90.0) {
            throw new InvalidArgumentException(
                'Invalid latitudeDegrees: expected a value within [-90, 90].',
            );
        }

        if ($longitude < -180.0 || $longitude > 180.0) {
            throw new InvalidArgumentException(
                'Invalid longitudeDegrees: expected a value within [-180, 180].',
            );
        }

        $this->radiusKm = $radius;
        $this->latitudeDegrees = $latitude;
        $this->longitudeDegrees = $longitude;
    }
}
