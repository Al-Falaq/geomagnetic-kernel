<?php

declare(strict_types=1);

namespace AlFalaq\GeomagneticKernel\Harmonics;

use AlFalaq\GeomagneticKernel\Support\Finite;
use InvalidArgumentException;

/**
 * Pure linear coefficient-interpolation helpers over caller-supplied tables.
 *
 * Epoch semantics, validity intervals and clamping policy belong to the model
 * package. These helpers only apply the supplied finite epochs mathematically
 * and reject non-finite or structurally mismatched inputs with
 * InvalidArgumentException.
 *
 * Formula provenance (full bibliography in DESIGN.md §"References and
 * attribution"): linear secular variation g(t) = g_base + (t - baseEpoch) * g_sv
 * follows [WMM2025-TR §1.2]; betweenEpochs() is ordinary linear interpolation
 * between two caller-supplied tables with exact endpoint preservation, not a
 * model-specific epoch policy.
 *
 * @see https://doi.org/10.25923/prbc-s316
 */
final class CoefficientInterpolator
{
    private function __construct() {}

    /**
     * Apply linear secular variation from a base epoch to a query epoch.
     *
     * g(t) = g_base + (t - baseEpoch) * g_sv and likewise for h. The secular
     * variation table may cover a subset of the base terms; absent variation
     * terms contribute zero. Variation terms absent from the base table are
     * rejected rather than inventing terms.
     *
     * @param GaussCoefficients $base Caller-supplied base coefficients.
     * @param GaussCoefficients $secularVariation Caller-supplied linear rates per year.
     * @param mixed $baseEpoch Finite decimal year of the base coefficients.
     * @param mixed $epoch Finite decimal-year query epoch.
     * @return GaussCoefficients Interpolated caller-supplied coefficient table.
     */
    public static function withSecularVariation(
        GaussCoefficients $base,
        GaussCoefficients $secularVariation,
        mixed $baseEpoch,
        mixed $epoch,
    ): GaussCoefficients {
        $validatedBaseEpoch = Finite::float($baseEpoch, 'baseEpoch');
        $validatedEpoch = Finite::float($epoch, 'epoch');
        $deltaYears = $validatedEpoch - $validatedBaseEpoch;

        if (! is_finite($deltaYears)) {
            throw new InvalidArgumentException(
                'Invalid epoch difference: non-finite year delta rejected.',
            );
        }

        foreach ($secularVariation->terms() as $term) {
            if (! $base->hasTerm($term->degree, $term->order)) {
                throw new InvalidArgumentException(sprintf(
                    'Secular variation term (%d, %d) is absent from the base coefficient table.',
                    $term->degree,
                    $term->order,
                ));
            }
        }

        $terms = [];
        foreach ($base->terms() as $term) {
            $degree = $term->degree;
            $order = $term->order;
            $terms[] = new GaussTerm(
                $degree,
                $order,
                $term->g + $deltaYears * $secularVariation->g($degree, $order),
                $term->h + $deltaYears * $secularVariation->h($degree, $order),
            );
        }

        return new GaussCoefficients($terms);
    }

    /**
     * Linearly interpolate between two coefficient tables on distinct epochs.
     *
     * Both tables must supply exactly the same (degree, order) term set.
     * Epoch bounds are not enforced here; model packages enforce their own
     * validity intervals.
     *
     * @param GaussCoefficients $start Coefficients at startEpoch.
     * @param mixed $startEpoch Finite decimal year of the start table.
     * @param GaussCoefficients $end Coefficients at endEpoch.
     * @param mixed $endEpoch Finite decimal year of the end table.
     * @param mixed $epoch Finite decimal-year query epoch.
     * @return GaussCoefficients Interpolated caller-supplied coefficient table.
     */
    public static function betweenEpochs(
        GaussCoefficients $start,
        mixed $startEpoch,
        GaussCoefficients $end,
        mixed $endEpoch,
        mixed $epoch,
    ): GaussCoefficients {
        $validatedStart = Finite::float($startEpoch, 'startEpoch');
        $validatedEnd = Finite::float($endEpoch, 'endEpoch');
        $validatedEpoch = Finite::float($epoch, 'epoch');
        $span = $validatedEnd - $validatedStart;

        if ($span === 0.0 || ! is_finite($span)) {
            throw new InvalidArgumentException(
                'Invalid epoch pair: startEpoch and endEpoch must be finite and distinct.',
            );
        }

        $startTerms = $start->terms();
        $endTerms = $end->terms();
        if (count($startTerms) !== count($endTerms)) {
            throw new InvalidArgumentException(
                'Mismatched coefficient tables: both epochs must supply the same term set.',
            );
        }

        foreach ($startTerms as $term) {
            if (! $end->hasTerm($term->degree, $term->order)) {
                throw new InvalidArgumentException(sprintf(
                    'Mismatched coefficient tables: term (%d, %d) is missing at the end epoch.',
                    $term->degree,
                    $term->order,
                ));
            }
        }

        // Return endpoint tables verbatim so the supplied coefficients survive
        // exactly even when a subtract-then-add interpolation would lose
        // precision at large magnitudes.
        if ($validatedEpoch === $validatedStart) {
            return $start;
        }
        if ($validatedEpoch === $validatedEnd) {
            return $end;
        }

        $fraction = ($validatedEpoch - $validatedStart) / $span;
        if (! is_finite($fraction)) {
            throw new InvalidArgumentException(
                'Invalid epoch interpolation: non-finite interpolation fraction rejected.',
            );
        }

        $terms = [];
        foreach ($startTerms as $term) {
            $degree = $term->degree;
            $order = $term->order;
            $startG = $term->g;
            $startH = $term->h;
            $endG = $end->g($degree, $order);
            $endH = $end->h($degree, $order);
            $terms[] = new GaussTerm(
                $degree,
                $order,
                $startG + $fraction * ($endG - $startG),
                $startH + $fraction * ($endH - $startH),
            );
        }

        return new GaussCoefficients($terms);
    }
}
