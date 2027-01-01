<?php

declare(strict_types=1);

namespace AlFalaq\GeomagneticKernel\Conformance;

use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticEvaluation;
use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticRequest;
use JsonException;
use Throwable;

/**
 * Development-only conformance harness for core geomagnetic provider contracts.
 *
 * It runs only outside the kernel runtime (`tools/` and tests) and imports core
 * types solely to check request/result invariants: deterministic request
 * round-trip, response to distinct requested heights, finite NED components,
 * east-positive/down-positive sign conventions, core-derived declination and
 * intensity consistency, exact stable model/data identity, JSON-safe nested
 * sources and absence of `status`, `applicability_status` or `unavailable`
 * keys.
 */
final class ConformanceHarness
{
    /** @var list<string> */
    private const FORBIDDEN_KEYS = ['status', 'applicability_status', 'unavailable'];

    /** @var list<string> */
    private const EVALUATION_KEYS = [
        'request',
        'model_family',
        'model_revision',
        'evaluator_source',
        'coefficient_source',
        'north_nt',
        'east_nt',
        'down_nt',
        'declination_degrees_east',
        'inclination_degrees',
        'horizontal_intensity_nt',
        'total_intensity_nt',
        'declination_accuracy',
        'compass_zone_assessment',
    ];

    /** @var list<string> */
    private const SOURCE_KEYS = ['id', 'kind', 'version', 'digest', 'range'];

    /** @var list<string> */
    private const EVALUATOR_KINDS = ['algorithm', 'generated_data', 'official_data', 'caller_input'];

    /** @var list<string> */
    private const COEFFICIENT_KINDS = ['generated_data', 'official_data'];

    /**
     * Minimum height gap (km) for the height-sensitivity check. Closer pairs
     * may legitimately produce identical floating-point field values.
     */
    private const MIN_HEIGHT_SEPARATION_KM = 1.0e-6;

    /**
     * Non-whitespace class matching ECMAScript `\S` used by core JSON Schema patterns.
     *
     * Mirrors the core value-object guard so model revisions and assessment
     * text follow the same Unicode non-blank rule.
     */
    private const ECMASCRIPT_NON_WHITESPACE = '/[^\x20\x09\x0A\x0B\x0C\x0D\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]/u';

    private function __construct() {}

    /**
     * Run all configured conformance checks against one provider subject.
     *
     * @param ConformanceSubject $subject Provider, requests and optional expected evidence.
     * @return ConformanceReport Deterministic pass/fail report with failure evidence.
     */
    public static function run(ConformanceSubject $subject): ConformanceReport
    {
        $failures = [];
        $evaluations = 0;
        $identity = null;
        /** @var list<array{label: string, request: GeomagneticRequest, evaluation: GeomagneticEvaluation}> $successful */
        $successful = [];

        /** @var list<array{request: GeomagneticRequest, vector: ConformanceVector|null, label: string}> $cases */
        $cases = [];
        foreach ($subject->requests as $index => $request) {
            $cases[] = [
                'request' => $request,
                'vector' => null,
                'label' => sprintf('request[%d]', $index),
            ];
        }
        foreach ($subject->vectors as $index => $vector) {
            $cases[] = [
                'request' => $vector->request,
                'vector' => $vector,
                'label' => sprintf('vector[%d]', $index),
            ];
        }

        foreach ($cases as $case) {
            $label = $case['label'];
            try {
                $evaluation = $subject->model->evaluate($case['request']);
            } catch (Throwable $throwable) {
                $failures[] = sprintf(
                    '%s: provider threw %s: %s',
                    $label,
                    $throwable::class,
                    $throwable->getMessage(),
                );
                continue;
            }

            $evaluations++;
            $successful[] = [
                'label' => $label,
                'request' => $case['request'],
                'evaluation' => $evaluation,
            ];
            $failures = array_merge(
                $failures,
                self::inspectEvaluation($evaluation, $case['request'], $label),
            );

            $currentIdentity = self::identityOf($evaluation);
            if ($identity === null) {
                $identity = $currentIdentity;
            } elseif ($identity !== $currentIdentity) {
                $failures[] = sprintf('%s: identity changed between evaluations.', $label);
            }

            $vector = $case['vector'];
            if ($vector instanceof ConformanceVector) {
                $failures = array_merge($failures, self::compareVector($evaluation, $vector, $label));
            }
        }

        if ($evaluations === 0) {
            $failures[] = 'No evaluations were produced.';
        }

        $failures = array_merge($failures, self::heightSensitivityFailures($successful));

        $expectedIdentity = $subject->expectedIdentity;
        if ($expectedIdentity instanceof ConformanceIdentity) {
            $expectedArray = self::expectedIdentityArray($expectedIdentity);
            if ($identity === null) {
                $failures[] = 'Expected identity could not be checked because no evaluation succeeded.';
            } elseif ($identity !== $expectedArray) {
                $failures[] = sprintf(
                    'Expected identity mismatch: expected %s, got %s.',
                    self::encodeForMessage($expectedArray),
                    self::encodeForMessage($identity),
                );
            }
        }

        return new ConformanceReport($failures === [], $evaluations, $failures);
    }

    /**
     * Validate one evaluation's payload, request round-trip, sources and derivation.
     *
     * @param GeomagneticEvaluation $evaluation Provider result.
     * @param GeomagneticRequest $request Original request.
     * @param string $label Case label for failure messages.
     * @return list<string> Failure messages (empty when compliant).
     */
    private static function inspectEvaluation(
        GeomagneticEvaluation $evaluation,
        GeomagneticRequest $request,
        string $label,
    ): array {
        $failures = [];
        $payload = $evaluation->toArray();

        try {
            json_encode($payload, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            $failures[] = sprintf('%s: evaluation payload is not JSON-safe: %s', $label, $exception->getMessage());
        }

        $failures = array_merge($failures, self::keySetFailures($payload, self::EVALUATION_KEYS, $label . '.payload'));
        $failures = array_merge($failures, self::forbiddenKeyFailures($payload, $label . '.payload'));

        if ($evaluation->request->toArray() !== $request->toArray()) {
            $failures[] = sprintf('%s: request invariant violation: evaluation request does not match caller request.', $label);
        }
        if ($payload['request'] !== $request->toArray()) {
            $failures[] = sprintf('%s: request payload does not match caller request.', $label);
        }

        if ($payload['model_family'] !== $evaluation->modelFamily) {
            $failures[] = sprintf('%s: model_family payload diverge from evaluation property.', $label);
        }
        if ($payload['model_revision'] !== $evaluation->modelRevision) {
            $failures[] = sprintf('%s: model_revision payload diverge from evaluation property.', $label);
        }
        if ($payload['evaluator_source'] !== $evaluation->evaluatorSource->toArray()) {
            $failures[] = sprintf('%s: evaluator_source payload diverge from evaluation property.', $label);
        }
        if ($payload['coefficient_source'] !== $evaluation->coefficientSource->toArray()) {
            $failures[] = sprintf('%s: coefficient_source payload diverge from evaluation property.', $label);
        }

        if (preg_match('/\A[a-z0-9][a-z0-9._-]*\z/', $evaluation->modelFamily) !== 1) {
            $failures[] = sprintf('%s: invalid model_family grammar.', $label);
        }
        if (! self::isNonBlankUtf8($evaluation->modelRevision)) {
            $failures[] = sprintf('%s: model_revision must be non-blank valid UTF-8.', $label);
        }

        $failures = array_merge(
            $failures,
            self::sourceFailures($payload['evaluator_source'], $label . '.evaluator_source', false),
            self::sourceFailures($payload['coefficient_source'], $label . '.coefficient_source', true),
            self::assessmentFailures($payload['declination_accuracy'], $payload['compass_zone_assessment'], $label),
        );

        $north = $evaluation->northNanotesla;
        $east = $evaluation->eastNanotesla;
        $down = $evaluation->downNanotesla;
        if (! is_finite($north) || ! is_finite($east) || ! is_finite($down)) {
            $failures[] = sprintf('%s: NED components must be finite.', $label);
        }
        if ($payload['north_nt'] !== $north || $payload['east_nt'] !== $east || $payload['down_nt'] !== $down) {
            $failures[] = sprintf('%s: NED payload values diverge from evaluation properties.', $label);
        }

        $horizontal = hypot($north, $east);
        $total = hypot($horizontal, $down);
        $declination = rad2deg(atan2($east, $north));
        $inclination = rad2deg(atan2($down, $horizontal));

        if (! is_finite($horizontal) || $horizontal <= 0.0) {
            $failures[] = sprintf('%s: horizontal intensity must be finite and strictly positive.', $label);
        }
        if (! is_finite($total) || ! is_finite($declination) || ! is_finite($inclination)) {
            $failures[] = sprintf('%s: derived field quantities must be finite.', $label);
        }

        if (! self::nearlyEqual($evaluation->declinationDegreesEast(), $declination)
            || ! self::nearlyEqual($payload['declination_degrees_east'], $declination)
        ) {
            $failures[] = sprintf('%s: declination is inconsistent with atan2(E, N).', $label);
        }
        if (! self::nearlyEqual($evaluation->inclinationDegrees(), $inclination)
            || ! self::nearlyEqual($payload['inclination_degrees'], $inclination)
        ) {
            $failures[] = sprintf('%s: inclination is inconsistent with atan2(D, H).', $label);
        }
        if (! self::nearlyEqual($evaluation->horizontalIntensityNt(), $horizontal)
            || ! self::nearlyEqual($payload['horizontal_intensity_nt'], $horizontal)
        ) {
            $failures[] = sprintf('%s: horizontal intensity is inconsistent with hypot(N, E).', $label);
        }
        if (! self::nearlyEqual($evaluation->totalIntensityNt(), $total)
            || ! self::nearlyEqual($payload['total_intensity_nt'], $total)
        ) {
            $failures[] = sprintf('%s: total intensity is inconsistent with hypot(H, D).', $label);
        }

        // atan2(E, N) has the sign of E whenever E is nonzero; at E = 0 the
        // declination is 0 or +/-180 degrees depending on the sign of N. Check
        // the provider's reported property and payload rather than recomputing
        // the local $declination, so a sign divergence in either is caught.
        if ($east !== 0.0) {
            $expectedDeclinationSign = $east > 0.0 ? 1 : -1;
            foreach ([
                'evaluation' => $evaluation->declinationDegreesEast(),
                'payload' => $payload['declination_degrees_east'],
            ] as $source => $reportedDeclination) {
                $actualDeclinationSign = $reportedDeclination > 0.0 ? 1 : ($reportedDeclination < 0.0 ? -1 : 0);
                if ($expectedDeclinationSign !== $actualDeclinationSign) {
                    $failures[] = sprintf(
                        '%s: NED sign convention violation: east-positive %s declination disagrees with E sign.',
                        $label,
                        $source,
                    );
                }
            }
        }

        // Check the provider's reported inclination property and payload rather
        // than the locally recomputed $inclination, so a sign divergence is caught.
        if ($down !== 0.0) {
            $expectedInclinationSign = $down > 0.0 ? 1 : -1;
            foreach ([
                'evaluation' => $evaluation->inclinationDegrees(),
                'payload' => $payload['inclination_degrees'],
            ] as $source => $reportedInclination) {
                $actualInclinationSign = $reportedInclination > 0.0 ? 1 : ($reportedInclination < 0.0 ? -1 : 0);
                if ($expectedInclinationSign !== $actualInclinationSign) {
                    $failures[] = sprintf(
                        '%s: NED sign convention violation: down-positive %s inclination disagrees with D sign.',
                        $label,
                        $source,
                    );
                }
            }
        } else {
            foreach ([$evaluation->inclinationDegrees(), $payload['inclination_degrees']] as $reportedInclination) {
                if (abs($reportedInclination) > 1.0e-12) {
                    $failures[] = sprintf(
                        '%s: NED sign convention violation: zero down requires zero inclination.',
                        $label,
                    );
                    break;
                }
            }
        }

        $accuracyPayload = $payload['declination_accuracy'];
        if ($accuracyPayload !== $evaluation->declinationAccuracy?->toArray()) {
            $failures[] = sprintf('%s: declination_accuracy payload diverge from evaluation property.', $label);
        }
        $zonePayload = $payload['compass_zone_assessment'];
        if ($zonePayload !== $evaluation->compassZoneAssessment?->toArray()) {
            $failures[] = sprintf('%s: compass_zone_assessment payload diverge from evaluation property.', $label);
        }

        return $failures;
    }

    /**
     * Detect a provider that returns identical NED values for paired heights.
     *
     * Core's provider contract says a non-zero height is never silently
     * ignored. When a subject includes two successful requests with identical
     * coordinates and epoch but meaningfully different heights, their NED
     * vectors cannot be bit-for-bit identical; a provider must either evaluate
     * the height effect or reject an unsupported height before conformance.
     * Pairs closer than {@see self::MIN_HEIGHT_SEPARATION_KM} are skipped
     * because distinct heights can round to identical floating-point results.
     *
     * @param list<array{label: string, request: GeomagneticRequest, evaluation: GeomagneticEvaluation}> $successful Successful evaluations.
     * @return list<string> Failure messages.
     */
    private static function heightSensitivityFailures(array $successful): array
    {
        $failures = [];
        $count = count($successful);

        for ($left = 0; $left < $count; $left++) {
            $leftRequest = $successful[$left]['request'];
            $leftEvaluation = $successful[$left]['evaluation'];

            for ($right = $left + 1; $right < $count; $right++) {
                $rightRequest = $successful[$right]['request'];
                $rightEvaluation = $successful[$right]['evaluation'];

                if (
                    $leftRequest->coordinates->latitude !== $rightRequest->coordinates->latitude
                    || $leftRequest->coordinates->longitude !== $rightRequest->coordinates->longitude
                    || $leftRequest->epoch->decimalYear() !== $rightRequest->epoch->decimalYear()
                    || abs($leftRequest->height->kilometres() - $rightRequest->height->kilometres())
                        < self::MIN_HEIGHT_SEPARATION_KM
                ) {
                    continue;
                }

                if (
                    $leftEvaluation->northNanotesla === $rightEvaluation->northNanotesla
                    && $leftEvaluation->eastNanotesla === $rightEvaluation->eastNanotesla
                    && $leftEvaluation->downNanotesla === $rightEvaluation->downNanotesla
                ) {
                    $failures[] = sprintf(
                        '%s and %s: height was silently ignored: requests differ only in height but returned identical NED components.',
                        $successful[$left]['label'],
                        $successful[$right]['label'],
                    );
                }
            }
        }

        return $failures;
    }

    /**
     * Compare provider NED components against an expected vector.
     *
     * @param GeomagneticEvaluation $evaluation Provider result.
     * @param ConformanceVector $vector Expected vector.
     * @param string $label Case label.
     * @return list<string> Failure messages.
     */
    private static function compareVector(
        GeomagneticEvaluation $evaluation,
        ConformanceVector $vector,
        string $label,
    ): array {
        $failures = [];

        $componentChecks = [
            ['north', $evaluation->northNanotesla, $vector->northNt],
            ['east', $evaluation->eastNanotesla, $vector->eastNt],
            ['down', $evaluation->downNanotesla, $vector->downNt],
        ];

        foreach ($componentChecks as [$name, $actual, $expected]) {
            if (abs($actual - $expected) > $vector->toleranceNt) {
                $failures[] = sprintf(
                    '%s: %s NED sign/component mismatch: expected %.12g nT, got %.12g nT.',
                    $label,
                    $name,
                    $expected,
                    $actual,
                );
            }
        }

        // NED sign conventions are enforced in inspectEvaluation().

        return $failures;
    }

    /**
     * Validate a nested calculation-source payload.
     *
     * @param mixed $source Candidate source payload.
     * @param string $path Payload path for messages.
     * @param bool $requireCoefficientIdentity Require non-null digest/range and data kind.
     * @return list<string> Failure messages.
     */
    private static function sourceFailures(mixed $source, string $path, bool $requireCoefficientIdentity): array
    {
        if (! is_array($source)) {
            return [sprintf('%s: expected nested source object.', $path)];
        }

        $failures = self::keySetFailures($source, self::SOURCE_KEYS, $path);

        $id = $source['id'] ?? null;
        if (! is_string($id) || preg_match('/\A[a-z0-9][a-z0-9._-]*\z/', $id) !== 1) {
            $failures[] = sprintf('%s.id: invalid source id.', $path);
        }

        $kind = $source['kind'] ?? null;
        $allowedKinds = $requireCoefficientIdentity ? self::COEFFICIENT_KINDS : self::EVALUATOR_KINDS;
        if (! is_string($kind) || ! in_array($kind, $allowedKinds, true)) {
            $failures[] = sprintf('%s.kind: unexpected source kind.', $path);
        }

        foreach (['version', 'range'] as $field) {
            $value = $source[$field] ?? null;
            if ($value !== null && (! is_string($value) || ! self::isSourceText($value))) {
                $failures[] = sprintf('%s.%s: expected null or non-blank valid UTF-8 string.', $path, $field);
            }
        }

        $digest = $source['digest'] ?? null;
        if ($digest !== null && (! is_string($digest) || preg_match('/\A[a-f0-9]{64}\z/', $digest) !== 1)) {
            $failures[] = sprintf('%s.digest: expected null or lowercase 64-hex SHA-256.', $path);
        }
        if ($requireCoefficientIdentity && $digest === null) {
            $failures[] = sprintf('%s.digest: coefficient digest must be non-null.', $path);
        }

        $range = $source['range'] ?? null;
        if ($requireCoefficientIdentity && $range === null) {
            $failures[] = sprintf('%s.range: coefficient range must be non-null.', $path);
        }

        return $failures;
    }

    /**
     * Validate optional assessment payloads.
     *
     * @param mixed $accuracy Accuracy payload or null.
     * @param mixed $zone Compass-zone payload or null.
     * @param string $label Case label.
     * @return list<string> Failure messages.
     */
    private static function assessmentFailures(mixed $accuracy, mixed $zone, string $label): array
    {
        $failures = [];

        if ($accuracy !== null) {
            $path = $label . '.declination_accuracy';
            if (! is_array($accuracy)) {
                $failures[] = sprintf('%s: expected object or null.', $path);
            } else {
                $failures = array_merge(
                    $failures,
                    self::keySetFailures($accuracy, ['quantity', 'unit', 'metric_id', 'value', 'source'], $path),
                );
                foreach (['quantity', 'unit', 'metric_id'] as $field) {
                    $value = $accuracy[$field] ?? null;
                    if (! is_string($value) || ! self::isNonBlankUtf8($value)) {
                        $failures[] = sprintf('%s.%s: expected non-blank valid UTF-8 string.', $path, $field);
                    }
                }
                $number = $accuracy['value'] ?? null;
                if ((! is_int($number) && ! is_float($number)) || ! is_finite((float) $number)) {
                    $failures[] = sprintf('%s.value: expected finite number.', $path);
                }
                $failures = array_merge(
                    $failures,
                    self::sourceFailures($accuracy['source'] ?? null, $path . '.source', false),
                );
            }
        }

        if ($zone !== null) {
            $path = $label . '.compass_zone_assessment';
            if (! is_array($zone)) {
                $failures[] = sprintf('%s: expected object or null.', $path);
            } else {
                $failures = array_merge(
                    $failures,
                    self::keySetFailures($zone, ['scheme_id', 'zone_id', 'source'], $path),
                );
                foreach (['scheme_id', 'zone_id'] as $field) {
                    $value = $zone[$field] ?? null;
                    if (! is_string($value) || ! self::isNonBlankUtf8($value)) {
                        $failures[] = sprintf('%s.%s: expected non-blank valid UTF-8 string.', $path, $field);
                    }
                }
                $failures = array_merge(
                    $failures,
                    self::sourceFailures($zone['source'] ?? null, $path . '.source', false),
                );
            }
        }

        return $failures;
    }

    /**
     * Record missing, extra or non-string keys against an exact key list.
     *
     * @param array<array-key, mixed> $value Candidate object payload.
     * @param list<string> $expectedKeys Exact expected keys.
     * @param string $path Payload path for messages.
     * @return list<string> Failure messages.
     */
    private static function keySetFailures(array $value, array $expectedKeys, string $path): array
    {
        $failures = [];
        $actualKeys = [];
        foreach (array_keys($value) as $key) {
            if (! is_string($key)) {
                $failures[] = sprintf('%s: non-string object key %s.', $path, (string) $key);
                continue;
            }
            $actualKeys[] = $key;
        }

        sort($actualKeys);
        $sortedExpected = $expectedKeys;
        sort($sortedExpected);

        $missing = array_values(array_diff($sortedExpected, $actualKeys));
        if ($missing !== []) {
            $failures[] = sprintf('%s: missing keys %s.', $path, implode(', ', $missing));
        }
        $extra = array_values(array_diff($actualKeys, $sortedExpected));
        if ($extra !== []) {
            $failures[] = sprintf('%s: unexpected keys %s.', $path, implode(', ', $extra));
        }

        return $failures;
    }

    /**
     * Find forbidden status/applicability/unavailable keys recursively.
     *
     * @param mixed $value Candidate payload node.
     * @param string $path Payload path for messages.
     * @return list<string> Failure messages.
     */
    private static function forbiddenKeyFailures(mixed $value, string $path): array
    {
        if (! is_array($value)) {
            return [];
        }

        $failures = [];
        foreach ($value as $key => $child) {
            $childPath = $path;
            if (is_string($key)) {
                $childPath = $path . '.' . $key;
                if (in_array($key, self::FORBIDDEN_KEYS, true)) {
                    $failures[] = sprintf('%s: forbidden key emitted.', $childPath);
                }
            }
            if (is_array($child)) {
                $failures = array_merge($failures, self::forbiddenKeyFailures($child, $childPath));
            }
        }

        return $failures;
    }

    /**
     * Exact identity projected from one evaluation.
     *
     * @param GeomagneticEvaluation $evaluation Provider result.
     * @return array{model_family: string, model_revision: string, evaluator_source: array{id: string, kind: string, version: string|null, digest: string|null, range: string|null}, coefficient_source: array{id: string, kind: string, version: string|null, digest: string|null, range: string|null}}
     */
    private static function identityOf(GeomagneticEvaluation $evaluation): array
    {
        return [
            'model_family' => $evaluation->modelFamily,
            'model_revision' => $evaluation->modelRevision,
            'evaluator_source' => $evaluation->evaluatorSource->toArray(),
            'coefficient_source' => $evaluation->coefficientSource->toArray(),
        ];
    }

    /**
     * Exact identity projected from expected conformance input.
     *
     * @param ConformanceIdentity $identity Expected identity.
     * @return array{model_family: string, model_revision: string, evaluator_source: array{id: string, kind: string, version: string|null, digest: string|null, range: string|null}, coefficient_source: array{id: string, kind: string, version: string|null, digest: string|null, range: string|null}}
     */
    private static function expectedIdentityArray(ConformanceIdentity $identity): array
    {
        return [
            'model_family' => $identity->modelFamily,
            'model_revision' => $identity->modelRevision,
            'evaluator_source' => $identity->evaluatorSource->toArray(),
            'coefficient_source' => $identity->coefficientSource->toArray(),
        ];
    }

    /**
     * Whether a string is non-blank valid UTF-8 under core's Unicode rule.
     *
     * @param string $value Candidate string.
     * @return bool True when valid UTF-8 and containing an ECMAScript non-whitespace character.
     */
    private static function isNonBlankUtf8(string $value): bool
    {
        return preg_match('//u', $value) === 1
            && preg_match(self::ECMASCRIPT_NON_WHITESPACE, $value) === 1;
    }

    /**
     * Whether a nested source version or range is null or non-blank valid UTF-8.
     *
     * Core applies the ASCII trim blank rule plus UTF-8 validity to source
     * version and range strings, which differs from the Unicode rule used for
     * revisions and assessment text.
     *
     * @param string $value Candidate source text.
     * @return bool True when trim is non-empty and PCRE UTF-8 validation passes.
     */
    private static function isSourceText(string $value): bool
    {
        return trim($value) !== '' && preg_match('//u', $value) === 1;
    }

    /**
     * Compare two finite floats with tight absolute and relative tolerance.
     *
     * @param float $actual Computed or reported value.
     * @param float $expected Independently computed value.
     * @return bool True when both are finite and within tolerance.
     */
    private static function nearlyEqual(float $actual, float $expected): bool
    {
        if (! is_finite($actual) || ! is_finite($expected)) {
            return false;
        }

        $scale = max(1.0, abs($actual), abs($expected));

        return abs($actual - $expected) <= 1.0e-12 + 1.0e-12 * $scale;
    }

    /**
     * JSON-encode a message fragment without throwing.
     *
     * @param array<string, mixed> $value Message data.
     * @return string Compact JSON representation.
     */
    private static function encodeForMessage(array $value): string
    {
        try {
            return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        } catch (JsonException) {
            return '<unencodable>';
        }
    }
}
