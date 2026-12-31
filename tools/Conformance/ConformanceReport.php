<?php

declare(strict_types=1);

namespace AlFalaq\GeomagneticKernel\Conformance;

/**
 * Result of one conformance run; emits no status, applicability or unavailable key.
 */
final readonly class ConformanceReport
{
    /**
     * Bind one conformance result.
     *
     * @param bool $passed True only when no failure was recorded.
     * @param int $evaluations Number of provider evaluations inspected.
     * @param list<string> $failures Human-readable failure evidence.
     */
    public function __construct(
        public bool $passed,
        public int $evaluations,
        public array $failures,
    ) {}

    /**
     * JSON-safe report payload.
     *
     * @return array{passed: bool, evaluations: int, failures: list<string>}
     */
    public function toArray(): array
    {
        return [
            'passed' => $this->passed,
            'evaluations' => $this->evaluations,
            'failures' => $this->failures,
        ];
    }
}
