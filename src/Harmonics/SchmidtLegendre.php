<?php

declare(strict_types=1);

namespace AlFalaq\GeomagneticKernel\Harmonics;

use AlFalaq\GeomagneticKernel\Support\Finite;
use InvalidArgumentException;

/**
 * Schmidt semi-normalized associated Legendre basis without Condon-Shortley phase.
 *
 * For geocentric colatitude theta (radians), P_n^m is the Schmidt
 * semi-normalized associated Legendre function used by standard geomagnetic
 * spherical-harmonic models. Terms require 0 <= m <= n <= maxDegree.
 * {@see derivative()} returns dP_n^m/dtheta. {@see normalizedOverSinTheta()}
 * returns P_n^m/sin(theta) for m >= 1 using a recurrence that stays finite at
 * the geographic poles; order 0 is rejected because the east-component ratio
 * is only defined for m >= 1.
 *
 * Formula provenance (full bibliography in DESIGN.md §"References and
 * attribution"): the Schmidt semi-normalization factor (sqrt(2*(n-m)!/(n+m)!)
 * for m > 0, 1 for m = 0) is [WMM2025-TR §1.2] eq. 5, applied to the ordinary
 * unnormalized P_{n,m} without the Condon–Shortley phase defined in
 * [H&M 1967 eq. 1-60] and [Langel 1987 eq. 8]; [A&S 1972] Ch. 8 / [G&R 1994]
 * §8.7 use the opposite-sign convention related by (-1)^m in [WMM2025-TR §1.2].
 * The main-field convention is cross-checked against [IGRF14]. The recurrences
 * (including the pole-safe P_n^m/sin(theta) arrangement and MAX_DEGREE bound)
 * are kernel-specific numerical forms of those standard recurrences.
 *
 * @see https://doi.org/10.25923/prbc-s316
 * @see https://doi.org/10.1186/s40623-026-02382-2
 */
final readonly class SchmidtLegendre
{
    /**
     * Maximum supported degree. The basis is stored as dense triangular
     * tables, so an unbounded degree would exhaust memory; degrees above
     * this bound are rejected before allocation. The bound is far above
     * the degrees used by published geomagnetic reference models.
     */
    public const MAX_DEGREE = 1024;

    private int $maxDegree;

    /** @var array<int, array<int, float>> */
    private array $p;

    /** @var array<int, array<int, float>> */
    private array $derivative;

    /** @var array<int, array<int, float>> */
    private array $overSinTheta;

    /**
     * Evaluate the basis up to a maximum degree at one geocentric latitude.
     *
     * @param mixed $maxDegree Integer maximum degree, at least 0.
     * @param mixed $geocentricLatitudeDegrees Finite geocentric latitude in [-90, 90] degrees.
     */
    private function __construct(mixed $maxDegree, mixed $geocentricLatitudeDegrees)
    {
        $validatedMaxDegree = Finite::integerAtLeast($maxDegree, 0, 'maxDegree');

        if ($validatedMaxDegree > self::MAX_DEGREE) {
            throw new InvalidArgumentException(sprintf(
                'Invalid maxDegree: expected an integer at most %d.',
                self::MAX_DEGREE,
            ));
        }

        $latitude = Finite::float($geocentricLatitudeDegrees, 'geocentricLatitudeDegrees');

        if ($latitude < -90.0 || $latitude > 90.0) {
            throw new InvalidArgumentException(
                'Invalid geocentricLatitudeDegrees: expected a value within [-90, 90].',
            );
        }

        $latitudeRadians = deg2rad($latitude);
        // theta = pi/2 - latitude; sin(theta) = cos(latitude), cos(theta) = sin(latitude).
        $sinTheta = cos($latitudeRadians);
        $cosTheta = sin($latitudeRadians);
        // Triangular storage: row n holds orders 0..n only.
        $p = [];
        $derivative = [];
        $overSinTheta = [];
        for ($row = 0; $row <= $validatedMaxDegree; $row++) {
            $p[$row] = array_fill(0, $row + 1, 0.0);
            $derivative[$row] = array_fill(0, $row + 1, 0.0);
            $overSinTheta[$row] = array_fill(0, $row + 1, 0.0);
        }

        $p[0][0] = 1.0;

        if ($validatedMaxDegree >= 1) {
            $p[1][1] = $sinTheta;
            $derivative[1][1] = $cosTheta;
            $overSinTheta[1][1] = 1.0;

            $p[1][0] = $cosTheta;
            $derivative[1][0] = -$sinTheta;
        }

        for ($order = 2; $order <= $validatedMaxDegree; $order++) {
            $factor = sqrt((2.0 * $order - 1.0) / (2.0 * $order));
            $p[$order][$order] = $factor * $sinTheta * $p[$order - 1][$order - 1];
            $derivative[$order][$order] = $factor * (
                $cosTheta * $p[$order - 1][$order - 1]
                + $sinTheta * $derivative[$order - 1][$order - 1]
            );
            $overSinTheta[$order][$order] = $factor * $sinTheta * $overSinTheta[$order - 1][$order - 1];
        }

        for ($degree = 2; $degree <= $validatedMaxDegree; $degree++) {
            $twoNMinusOne = 2.0 * $degree - 1.0;
            $p[$degree][0] = (
                $twoNMinusOne * $cosTheta * $p[$degree - 1][0]
                - ($degree - 1.0) * $p[$degree - 2][0]
            ) / $degree;
            $derivative[$degree][0] = (
                $twoNMinusOne * (
                    -$sinTheta * $p[$degree - 1][0]
                    + $cosTheta * $derivative[$degree - 1][0]
                )
                - ($degree - 1.0) * $derivative[$degree - 2][0]
            ) / $degree;
        }

        for ($order = 1; $order <= $validatedMaxDegree; $order++) {
            for ($degree = $order + 1; $degree <= $validatedMaxDegree; $degree++) {
                $twoNMinusOne = 2.0 * $degree - 1.0;
                $lowerFactor = sqrt(($degree - 1.0) * ($degree - 1.0) - $order * $order);
                $denominator = sqrt($degree * $degree - $order * $order);

                // When degree = order + 1 the (degree - 2, order) cell does
                // not exist in triangular storage; its value is zero and
                // $lowerFactor is zero there as well.
                $previousP = $p[$degree - 1][$order];
                $previousDerivative = $derivative[$degree - 1][$order];
                $previousOverSinTheta = $overSinTheta[$degree - 1][$order];
                $lowerP = $p[$degree - 2][$order] ?? 0.0;
                $lowerDerivative = $derivative[$degree - 2][$order] ?? 0.0;
                $lowerOverSinTheta = $overSinTheta[$degree - 2][$order] ?? 0.0;

                $p[$degree][$order] = (
                    $twoNMinusOne * $cosTheta * $previousP
                    - $lowerFactor * $lowerP
                ) / $denominator;

                $derivative[$degree][$order] = (
                    $twoNMinusOne * (
                        -$sinTheta * $previousP
                        + $cosTheta * $previousDerivative
                    )
                    - $lowerFactor * $lowerDerivative
                ) / $denominator;

                $overSinTheta[$degree][$order] = (
                    $twoNMinusOne * $cosTheta * $previousOverSinTheta
                    - $lowerFactor * $lowerOverSinTheta
                ) / $denominator;
            }
        }

        $this->maxDegree = $validatedMaxDegree;
        $this->p = $p;
        $this->derivative = $derivative;
        $this->overSinTheta = $overSinTheta;
    }

    /**
     * Evaluate the basis up to a maximum degree at one geocentric latitude.
     *
     * @param mixed $maxDegree Integer maximum degree, at least 0.
     * @param mixed $geocentricLatitudeDegrees Finite geocentric latitude in [-90, 90] degrees.
     * @return self Immutable basis evaluation.
     */
    public static function evaluate(mixed $maxDegree, mixed $geocentricLatitudeDegrees): self
    {
        return new self($maxDegree, $geocentricLatitudeDegrees);
    }

    /**
     * Maximum degree available in this evaluation.
     *
     * @return int Maximum degree n.
     */
    public function maxDegree(): int
    {
        return $this->maxDegree;
    }

    /**
     * Schmidt semi-normalized P_n^m without Condon-Shortley phase.
     *
     * @param int $degree Degree n within [0, maxDegree].
     * @param int $order Order m within [0, degree].
     * @return float Finite basis value.
     */
    public function normalized(int $degree, int $order): float
    {
        $this->assertIndex($degree, $order);

        return $this->p[$degree][$order];
    }

    /**
     * Derivative dP_n^m/dtheta with theta the geocentric colatitude in radians.
     *
     * @param int $degree Degree n within [0, maxDegree].
     * @param int $order Order m within [0, degree].
     * @return float Finite derivative value.
     */
    public function derivative(int $degree, int $order): float
    {
        $this->assertIndex($degree, $order);

        return $this->derivative[$degree][$order];
    }

    /**
     * Stable P_n^m / sin(theta) ratio for east-component synthesis.
     *
     * @param int $degree Degree n within [0, maxDegree].
     * @param int $order Order m within [1, degree].
     * @return float Finite ratio, including the pole limit.
     */
    public function normalizedOverSinTheta(int $degree, int $order): float
    {
        $this->assertIndex($degree, $order);

        if ($order === 0) {
            throw new InvalidArgumentException(
                'Invalid order 0: P_n^m / sin(theta) is only defined for order >= 1.',
            );
        }

        $value = $this->overSinTheta[$degree][$order] ?? null;
        if ($value === null) {
            throw new InvalidArgumentException(sprintf(
                'Invalid degree/order (%d, %d): basis value not available.',
                $degree,
                $order,
            ));
        }

        return $value;
    }

    /**
     * Reject invalid degree/order indexes for this basis evaluation.
     *
     * @param int $degree Degree n.
     * @param int $order Order m.
     */
    private function assertIndex(int $degree, int $order): void
    {
        if ($degree < 0 || $degree > $this->maxDegree || $order < 0 || $order > $degree) {
            throw new InvalidArgumentException(sprintf(
                'Invalid degree/order (%d, %d): expected 0 <= order <= degree <= %d.',
                $degree,
                $order,
                $this->maxDegree,
            ));
        }
    }
}
