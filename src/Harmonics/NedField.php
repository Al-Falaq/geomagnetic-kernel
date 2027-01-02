<?php

declare(strict_types=1);

namespace AlFalaq\GeomagneticKernel\Harmonics;

use AlFalaq\GeomagneticKernel\Support\Finite;

/**
 * Local geodetic north-east-down (NED) field components.
 *
 * North is positive toward geodetic north, east toward geodetic east and down
 * toward the ellipsoid interior. Values carry the same unit as the supplied
 * Gauss coefficients (nanoteslas for standard geomagnetic models); the kernel
 * applies no unit conversion.
 *
 * The north/east/down component convention (X/Y/Z in [WMM2025-TR §1.2] and
 * [IGRF14]) is documented in DESIGN.md §"References and attribution".
 */
final readonly class NedField
{
    /** North component in the coefficient unit (nT conventionally). */
    public float $north;

    /** East component in the coefficient unit (nT conventionally). */
    public float $east;

    /** Down component in the coefficient unit (nT conventionally). */
    public float $down;

    /**
     * Bind one validated finite NED vector.
     *
     * @param mixed $north Finite north component.
     * @param mixed $east Finite east component.
     * @param mixed $down Finite down component.
     */
    public function __construct(mixed $north, mixed $east, mixed $down)
    {
        $this->north = Finite::float($north, 'north');
        $this->east = Finite::float($east, 'east');
        $this->down = Finite::float($down, 'down');
    }
}
