<?php

declare(strict_types=1);

namespace AlFalaq\GeomagneticKernel\Harmonics;

use InvalidArgumentException;

/**
 * Immutable caller-supplied Gauss coefficient table.
 *
 * Terms are unique (degree, order) pairs with degree >= 1 and 0 <= order <=
 * degree. Absent terms are read as zero by {@see g()} and {@see h()}, which
 * lets a degree-limited secular-variation table share one helper with a full
 * main-field table. The table carries no model identity, epoch or validity
 * policy.
 */
final readonly class GaussCoefficients
{
    /** @var list<GaussTerm> */
    private array $terms;

    /** @var array<int, array<int, float>> */
    private array $g;

    /** @var array<int, array<int, float>> */
    private array $h;

    /** @var array<int, array<int, bool>> */
    private array $present;

    private int $maxDegree;

    private int $maxOrder;

    /**
     * Bind one validated coefficient table.
     *
     * @param array<array-key, mixed> $terms Non-empty list of GaussTerm objects.
     */
    public function __construct(array $terms)
    {
        if ($terms === [] || ! array_is_list($terms)) {
            throw new InvalidArgumentException(
                'Invalid coefficient terms: expected a non-empty list of GaussTerm objects.',
            );
        }

        $validated = [];
        $g = [];
        $h = [];
        $present = [];
        $maxDegree = 0;
        $maxOrder = 0;

        foreach ($terms as $term) {
            if (! $term instanceof GaussTerm) {
                throw new InvalidArgumentException(
                    'Invalid coefficient terms: every element must be a GaussTerm.',
                );
            }

            $degree = $term->degree;
            $order = $term->order;

            if (isset($present[$degree][$order])) {
                throw new InvalidArgumentException(sprintf(
                    'Duplicate Gauss coefficient for degree %d, order %d.',
                    $degree,
                    $order,
                ));
            }

            $validated[] = $term;
            $present[$degree][$order] = true;
            $g[$degree][$order] = $term->g;
            $h[$degree][$order] = $term->h;
            $maxDegree = max($maxDegree, $degree);
            $maxOrder = max($maxOrder, $order);
        }

        $this->terms = $validated;
        $this->g = $g;
        $this->h = $h;
        $this->present = $present;
        $this->maxDegree = $maxDegree;
        $this->maxOrder = $maxOrder;
    }

    /**
     * Highest degree present in the table.
     *
     * @return int Maximum degree n.
     */
    public function maxDegree(): int
    {
        return $this->maxDegree;
    }

    /**
     * Highest order present in the table.
     *
     * @return int Maximum order m.
     */
    public function maxOrder(): int
    {
        return $this->maxOrder;
    }

    /**
     * Original validated terms in caller-supplied order.
     *
     * @return list<GaussTerm> Coefficient terms.
     */
    public function terms(): array
    {
        return $this->terms;
    }

    /**
     * Whether the table explicitly supplies a (degree, order) term.
     *
     * @param int $degree Degree n, at least 1.
     * @param int $order Order m, within [0, degree].
     * @return bool True when the term is present, including a zero-valued term.
     */
    public function hasTerm(int $degree, int $order): bool
    {
        $this->assertShape($degree, $order);

        return isset($this->present[$degree][$order]);
    }

    /**
     * Cosine coefficient g_n^m; absent terms read as zero.
     *
     * @param int $degree Degree n, at least 1.
     * @param int $order Order m, within [0, degree].
     * @return float Finite coefficient, or 0.0 when absent.
     */
    public function g(int $degree, int $order): float
    {
        $this->assertShape($degree, $order);

        return $this->g[$degree][$order] ?? 0.0;
    }

    /**
     * Sine coefficient h_n^m; absent terms read as zero.
     *
     * @param int $degree Degree n, at least 1.
     * @param int $order Order m, within [0, degree].
     * @return float Finite coefficient, or 0.0 when absent.
     */
    public function h(int $degree, int $order): float
    {
        $this->assertShape($degree, $order);

        return $this->h[$degree][$order] ?? 0.0;
    }

    /**
     * Reject invalid degree/order shapes.
     *
     * @param int $degree Degree n.
     * @param int $order Order m.
     */
    private function assertShape(int $degree, int $order): void
    {
        if ($degree < 1 || $order < 0 || $order > $degree) {
            throw new InvalidArgumentException(sprintf(
                'Invalid degree/order (%d, %d): expected degree >= 1 and 0 <= order <= degree.',
                $degree,
                $order,
            ));
        }
    }
}
