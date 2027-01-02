<?php

declare(strict_types=1);

namespace AlFalaq\GeomagneticKernel\Geodesy;

use AlFalaq\GeomagneticKernel\Support\Finite;
use InvalidArgumentException;

/**
 * WGS84 geodetic latitude, longitude and ellipsoid height.
 *
 * Latitude and longitude are degrees within [-90, 90] and [-180, 180].
 * Height is kilometres above the WGS84 ellipsoid (HAE), with no terrain or
 * mean-sea-level assumption; finite negative heights are accepted by this
 * numeric primitive and model packages enforce their own supported range.
 * Heights at or beyond the ellipsoid's rotation axis are rejected by
 * {@see Wgs84::toGeocentric()}.
 *
 * Coordinates follow the WGS84 geodetic convention of [WMM2025-TR §1.2]
 * (full bibliography in DESIGN.md §"References and attribution").
 */
final readonly class GeodeticPoint
{
    /** WGS84 geodetic latitude in degrees, within [-90, 90]. */
    public float $latitudeDegrees;

    /** WGS84 geodetic longitude in degrees, within [-180, 180]. */
    public float $longitudeDegrees;

    /** Height above the WGS84 ellipsoid (HAE) in kilometres. */
    public float $heightKm;

    /**
     * Bind one validated geodetic point.
     *
     * @param mixed $latitudeDegrees WGS84 geodetic latitude in degrees.
     * @param mixed $longitudeDegrees WGS84 geodetic longitude in degrees.
     * @param mixed $heightKm Height above the WGS84 ellipsoid in kilometres.
     */
    public function __construct(mixed $latitudeDegrees, mixed $longitudeDegrees, mixed $heightKm)
    {
        $latitude = Finite::float($latitudeDegrees, 'latitudeDegrees');
        $longitude = Finite::float($longitudeDegrees, 'longitudeDegrees');
        $height = Finite::float($heightKm, 'heightKm');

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

        $this->latitudeDegrees = $latitude;
        $this->longitudeDegrees = $longitude;
        $this->heightKm = $height;
    }
}
