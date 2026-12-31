<?php

declare(strict_types=1);

namespace AlFalaq\GeomagneticKernel\Conformance;

use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticRequest;
use InvalidArgumentException;

/**
 * Expected local geodetic NED vector for one conformance request.
 *
 * Development-only expected evidence supplied by the provider's own admission
 * record (or a synthetic test fixture). The harness compares the provider's
 * returned north/east/down components against these values to verify NED signs
 * and orientation.
 */
final readonly class ConformanceVector
{
    /**
     * Declare one expected NED vector.
     *
     * @param GeomagneticRequest $request Request to evaluate.
     * @param float $northNt Expected north component in nT.
     * @param float $eastNt Expected east component in nT.
     * @param float $downNt Expected down component in nT.
     * @param float $toleranceNt Non-negative absolute component tolerance in nT.
     */
    public function __construct(
        public GeomagneticRequest $request,
        public float $northNt,
        public float $eastNt,
        public float $downNt,
        public float $toleranceNt = 0.0,
    ) {
        if (! is_finite($northNt) || ! is_finite($eastNt) || ! is_finite($downNt)) {
            throw new InvalidArgumentException(
                'Invalid expected NED vector: components must be finite.',
            );
        }

        if (! is_finite($toleranceNt) || $toleranceNt < 0.0) {
            throw new InvalidArgumentException(
                'Invalid expected NED vector: tolerance must be finite and non-negative.',
            );
        }
    }
}
