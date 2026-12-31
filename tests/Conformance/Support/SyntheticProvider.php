<?php

declare(strict_types=1);

namespace AlFalaq\GeomagneticKernel\Tests\Conformance\Support;

use AlFalaq\AlFalaq\Geomagnetism\Contracts\GeomagneticModel;
use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticEpoch;
use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticEvaluation;
use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticHeight;
use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticRequest;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CalculationSource;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;

/**
 * Synthetic core-contract provider used only by conformance harness tests.
 *
 * It claims no real geomagnetic model: its field values are illustrative and
 * its identity is a test fixture. Constructor flags inject specific defects so
 * tests can prove the conformance harness fails closed.
 */
final class SyntheticProvider implements GeomagneticModel
{
    /** Illustrative lowercase 64-hex placeholder digest. */
    public const DIGEST = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    /**
     * Configure a synthetic provider.
     *
     * @param float $north North component in nT.
     * @param float $east East component in nT.
     * @param float $down Down component in nT.
     * @param bool $ignoreHeight Deliberately compute as if height were zero while echoing the request.
     * @param bool $echoRequest Deliberately replace the request with a surface request when false.
     * @param bool $varyRevision Deliberately change revision by longitude sign.
     * @param string $revision Base model revision.
     */
    public function __construct(
        private readonly float $north = 100.0,
        private readonly float $east = 10.0,
        private readonly float $down = -50.0,
        private readonly bool $ignoreHeight = false,
        private readonly bool $echoRequest = true,
        private readonly bool $varyRevision = false,
        private readonly string $revision = 'test-revision-v1',
    ) {}

    /**
     * Evaluate the synthetic field.
     *
     * @param GeomagneticRequest $request Caller request.
     * @return GeomagneticEvaluation Synthetic evaluation.
     */
    public function evaluate(GeomagneticRequest $request): GeomagneticEvaluation
    {
        $returnedRequest = $request;
        if (! $this->echoRequest) {
            $returnedRequest = new GeomagneticRequest(
                $request->coordinates,
                $request->epoch,
                GeomagneticHeight::surface(),
            );
        }

        $heightKm = $this->ignoreHeight ? 0.0 : $request->height->kilometres();
        $north = $this->north + 0.01 * $heightKm;
        $east = $this->east + 0.005 * $heightKm;
        $down = $this->down - 0.02 * $heightKm;

        $revision = $this->revision;
        if ($this->varyRevision) {
            $revision = $request->coordinates->longitude > 0.0
                ? 'test-revision-positive'
                : 'test-revision-negative';
        }

        return new GeomagneticEvaluation(
            request: $returnedRequest,
            modelFamily: 'geomagnetic.model.test',
            modelRevision: $revision,
            evaluatorSource: self::evaluatorSource(),
            coefficientSource: self::coefficientSource(),
            northNanotesla: $north,
            eastNanotesla: $east,
            downNanotesla: $down,
        );
    }

    /**
     * Synthetic evaluator source.
     *
     * @return CalculationSource Algorithm source with a test version.
     */
    public static function evaluatorSource(): CalculationSource
    {
        return CalculationSource::algorithm('geomagnetic.evaluator.test', '1.0.0');
    }

    /**
     * Synthetic coefficient source.
     *
     * @return CalculationSource Official-data source with pinned digest and range.
     */
    public static function coefficientSource(): CalculationSource
    {
        return CalculationSource::officialData(
            'geomagnetic.coefficients.test',
            self::DIGEST,
            '2025.0..2030.0',
        );
    }

    /**
     * Synthetic request used by harness tests.
     *
     * @param float $heightKm Height in km HAE.
     * @return GeomagneticRequest Explicit request.
     */
    public static function request(float $heightKm = 0.0): GeomagneticRequest
    {
        return new GeomagneticRequest(
            Coordinates::fromDegrees(3.139, 101.6869),
            GeomagneticEpoch::fromDecimalYear(2025.0),
            GeomagneticHeight::fromKilometres($heightKm),
        );
    }
}
