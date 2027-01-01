<?php

declare(strict_types=1);

namespace AlFalaq\GeomagneticKernel\Conformance;

use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CalculationSource;

/**
 * Exact immutable model/data identity a provider is expected to report.
 *
 * Development-only conformance input; it is compared verbatim against the
 * identity carried by every `GeomagneticEvaluation`.
 */
final readonly class ConformanceIdentity
{
    /**
     * Declare expected provider identity.
     *
     * @param string $modelFamily Expected stable lowercase model-family id.
     * @param string $modelRevision Expected immutable revision string.
     * @param CalculationSource $evaluatorSource Expected evaluator source.
     * @param CalculationSource $coefficientSource Expected coefficient source with pinned digest and range.
     */
    public function __construct(
        public string $modelFamily,
        public string $modelRevision,
        public CalculationSource $evaluatorSource,
        public CalculationSource $coefficientSource,
    ) {}
}
