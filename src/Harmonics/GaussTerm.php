<?php

declare(strict_types=1);

namespace AlFalaq\GeomagneticKernel\Harmonics;

use AlFalaq\GeomagneticKernel\Support\Finite;
use InvalidArgumentException;

/**
 * One caller-supplied Gauss coefficient pair (g, h) for degree n and order m.
 *
 * Degree must be at least 1 and at most {@see SchmidtLegendre::MAX_DEGREE},
 * and order must satisfy 0 <= m <= n. Both coefficients must be finite. The
 * kernel never supplies coefficient values, model epochs or validity bounds;
 * callers own their coefficient tables.
 *
 * The g_n^m / h_n^m Gauss coefficient convention follows [WMM2025-TR §1.2]
 * and [IGRF14]; full bibliography in DESIGN.md §"References and attribution".
 */
final readonly class GaussTerm
{
    /** Spherical-harmonic degree n, at least 1. */
    public int $degree;

    /** Spherical-harmonic order m, within [0, degree]. */
    public int $order;

    /** Cosine coefficient g_n^m in the caller's coefficient unit (nT conventionally). */
    public float $g;

    /** Sine coefficient h_n^m in the caller's coefficient unit (nT conventionally). */
    public float $h;

    /**
     * Bind one validated coefficient pair.
     *
     * @param mixed $degree Integer degree within [1, SchmidtLegendre::MAX_DEGREE].
     * @param mixed $order Integer order within [0, degree].
     * @param mixed $g Finite cosine coefficient.
     * @param mixed $h Finite sine coefficient.
     */
    public function __construct(mixed $degree, mixed $order, mixed $g, mixed $h)
    {
        $validatedDegree = Finite::integerAtLeast($degree, 1, 'degree');

        if ($validatedDegree > SchmidtLegendre::MAX_DEGREE) {
            throw new InvalidArgumentException(sprintf(
                'Invalid degree: expected an integer at most %d.',
                SchmidtLegendre::MAX_DEGREE,
            ));
        }

        $validatedOrder = Finite::integerAtLeast($order, 0, 'order');

        if ($validatedOrder > $validatedDegree) {
            throw new InvalidArgumentException(sprintf(
                'Invalid order: expected order within [0, %d], got %d.',
                $validatedDegree,
                $validatedOrder,
            ));
        }

        $this->degree = $validatedDegree;
        $this->order = $validatedOrder;
        $this->g = Finite::float($g, 'g');
        $this->h = Finite::float($h, 'h');
    }
}
