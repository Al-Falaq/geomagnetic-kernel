<?php

declare(strict_types=1);

namespace AlFalaq\GeomagneticKernel\Tests;

use AlFalaq\GeomagneticKernel\Geodesy\GeodeticPoint;
use AlFalaq\GeomagneticKernel\Harmonics\CoefficientInterpolator;
use AlFalaq\GeomagneticKernel\Harmonics\FieldSynthesizer;
use AlFalaq\GeomagneticKernel\Harmonics\GaussCoefficients;
use AlFalaq\GeomagneticKernel\Harmonics\GaussTerm;
use AlFalaq\GeomagneticKernel\Harmonics\NedField;
use AlFalaq\GeomagneticKernel\Harmonics\SchmidtLegendre;
use AlFalaq\GeomagneticKernel\Tests\Support\Fixtures;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Schmidt semi-normalized harmonic basis and NED synthesis contract (PR 3 Task 3).
 */
final class HarmonicsTest extends TestCase
{
    public function testSchmidtBasisMatchesIndependentSymbolicFixture(): void
    {
        $rows = Fixtures::schmidtLegendreRows();
        self::assertCount(630, $rows);

        $seenZonal = false;
        $seenDiagonal = false;
        $seenHighDegree = false;

        foreach ($rows as $row) {
            $basis = SchmidtLegendre::evaluate(13, $row['latitudeDegrees']);
            $label = sprintf(
                'P_%d^%d lat=%.1f',
                $row['degree'],
                $row['order'],
                $row['latitudeDegrees'],
            );

            self::assertEqualsWithDelta(
                $row['p'],
                $basis->normalized($row['degree'], $row['order']),
                1.0e-12,
                $label,
            );
            self::assertEqualsWithDelta(
                $row['dp'],
                $basis->derivative($row['degree'], $row['order']),
                1.0e-12,
                $label . ' d/dtheta',
            );

            if ($row['degree'] === 13 && $row['order'] === 0) {
                $seenZonal = true;
            }
            if ($row['degree'] === $row['order']) {
                $seenDiagonal = true;
            }
            if ($row['degree'] === 13) {
                $seenHighDegree = true;
            }
        }

        self::assertTrue($seenZonal, 'fixture must cover m=0 at high degree');
        self::assertTrue($seenDiagonal, 'fixture must cover n=m');
        self::assertTrue($seenHighDegree, 'fixture must cover degree 13');
    }

    public function testSchmidtLowDegreeAnalyticValuesAtFortyFiveDegrees(): void
    {
        $basis = SchmidtLegendre::evaluate(3, 45.0);
        self::assertSame(3, $basis->maxDegree());
        $sqrtTwo = sqrt(2.0);

        self::assertSame(1.0, $basis->normalized(0, 0));
        self::assertEqualsWithDelta($sqrtTwo / 2.0, $basis->normalized(1, 0), 1.0e-14);
        self::assertEqualsWithDelta($sqrtTwo / 2.0, $basis->normalized(1, 1), 1.0e-14);
        self::assertEqualsWithDelta(0.25, $basis->normalized(2, 0), 1.0e-14);
        self::assertEqualsWithDelta(sqrt(3.0) / 2.0, $basis->normalized(2, 1), 1.0e-14);
        self::assertEqualsWithDelta(sqrt(3.0) / 4.0, $basis->normalized(2, 2), 1.0e-14);
        self::assertEqualsWithDelta(-$sqrtTwo / 8.0, $basis->normalized(3, 0), 1.0e-14);

        self::assertEqualsWithDelta(-$sqrtTwo / 2.0, $basis->derivative(1, 0), 1.0e-14);
        self::assertEqualsWithDelta($sqrtTwo / 2.0, $basis->derivative(1, 1), 1.0e-14);
        self::assertEqualsWithDelta(-1.5, $basis->derivative(2, 0), 1.0e-14);
        self::assertEqualsWithDelta(0.0, $basis->derivative(2, 1), 1.0e-14);
        self::assertEqualsWithDelta(sqrt(3.0) / 2.0, $basis->derivative(2, 2), 1.0e-14);
    }

    public function testNormalizedOverSinThetaHasFinitePoleLimits(): void
    {
        $equator = SchmidtLegendre::evaluate(4, 0.0);
        self::assertEqualsWithDelta(1.0, $equator->normalizedOverSinTheta(1, 1), 1.0e-14);
        self::assertEqualsWithDelta(0.0, $equator->normalizedOverSinTheta(2, 1), 1.0e-14);

        $midLatitude = SchmidtLegendre::evaluate(4, 45.0);
        self::assertEqualsWithDelta(
            sqrt(3.0 / 2.0),
            $midLatitude->normalizedOverSinTheta(2, 1),
            1.0e-14,
        );

        $northPole = SchmidtLegendre::evaluate(4, 90.0);
        self::assertEqualsWithDelta(1.0, $northPole->normalizedOverSinTheta(1, 1), 1.0e-14);
        self::assertEqualsWithDelta(sqrt(3.0), $northPole->normalizedOverSinTheta(2, 1), 1.0e-14);
        self::assertEqualsWithDelta(sqrt(6.0), $northPole->normalizedOverSinTheta(3, 1), 1.0e-14);

        $southPole = SchmidtLegendre::evaluate(4, -90.0);
        self::assertEqualsWithDelta(1.0, $southPole->normalizedOverSinTheta(1, 1), 1.0e-14);
        self::assertEqualsWithDelta(-sqrt(3.0), $southPole->normalizedOverSinTheta(2, 1), 1.0e-14);
        self::assertEqualsWithDelta(sqrt(6.0), $southPole->normalizedOverSinTheta(3, 1), 1.0e-14);
    }

    public function testOfficialWmm2025FieldVectorsMatchNedSynthesis(): void
    {
        $wmm = Fixtures::wmm2025Coefficients();
        $vectors = Fixtures::wmm2025TestVectors();
        self::assertCount(12, $vectors);

        foreach ($vectors as $vector) {
            $coefficients = CoefficientInterpolator::withSecularVariation(
                $wmm['base'],
                $wmm['secularVariation'],
                $wmm['epoch'],
                $vector['epoch'],
            );
            $field = FieldSynthesizer::synthesize(
                new GeodeticPoint(
                    $vector['latitudeDegrees'],
                    self::normalizeLongitude($vector['longitudeDegrees']),
                    $vector['heightKm'],
                ),
                $coefficients,
                Fixtures::REFERENCE_RADIUS_KM,
            );

            $label = sprintf(
                'WMM2025 epoch=%.1f h=%.0f lat=%.0f lon=%.0f',
                $vector['epoch'],
                $vector['heightKm'],
                $vector['latitudeDegrees'],
                $vector['longitudeDegrees'],
            );
            // Official vectors are published to 0.1 nT; measured max difference is 0.0487 nT.
            self::assertEqualsWithDelta($vector['northNt'], $field->north, 0.051, $label . ' N');
            self::assertEqualsWithDelta($vector['eastNt'], $field->east, 0.051, $label . ' E');
            self::assertEqualsWithDelta($vector['downNt'], $field->down, 0.051, $label . ' D');
        }
    }

    public function testOfficialIgrf14FieldVectorsMatchNedSynthesis(): void
    {
        $vectors = Fixtures::igrf14TestVectors();
        self::assertCount(16, $vectors);

        foreach ($vectors as $vector) {
            $coefficients = Fixtures::igrf14CoefficientsForEpoch($vector['epoch']);
            $field = FieldSynthesizer::synthesize(
                new GeodeticPoint(
                    $vector['latitudeDegrees'],
                    $vector['longitudeDegrees'],
                    $vector['heightKm'],
                ),
                $coefficients,
                Fixtures::REFERENCE_RADIUS_KM,
            );

            $label = sprintf(
                'IGRF-14 epoch=%.1f h=%.0f lat=%.0f lon=%.0f',
                $vector['epoch'],
                $vector['heightKm'],
                $vector['latitudeDegrees'],
                $vector['longitudeDegrees'],
            );
            // Official vectors are published to 0.1 nT; measured max difference is 0.0479 nT.
            self::assertEqualsWithDelta($vector['northNt'], $field->north, 0.051, $label . ' N');
            self::assertEqualsWithDelta($vector['eastNt'], $field->east, 0.051, $label . ' E');
            self::assertEqualsWithDelta($vector['downNt'], $field->down, 0.051, $label . ' D');
        }
    }

    public function testIndependentPygeomagVectorsCoverFractionalEpochsPolesAndHeights(): void
    {
        $wmm = Fixtures::wmm2025Coefficients();
        $vectors = Fixtures::independentWmm2025Vectors();
        self::assertCount(9, $vectors);

        foreach ($vectors as $vector) {
            $coefficients = CoefficientInterpolator::withSecularVariation(
                $wmm['base'],
                $wmm['secularVariation'],
                $wmm['epoch'],
                $vector['epoch'],
            );
            $field = FieldSynthesizer::synthesize(
                new GeodeticPoint(
                    $vector['latitudeDegrees'],
                    $vector['longitudeDegrees'],
                    $vector['heightKm'],
                ),
                $coefficients,
                Fixtures::REFERENCE_RADIUS_KM,
            );

            $label = sprintf(
                'pygeomag epoch=%.2f h=%.2f lat=%.3f lon=%.3f',
                $vector['epoch'],
                $vector['heightKm'],
                $vector['latitudeDegrees'],
                $vector['longitudeDegrees'],
            );
            // Independent implementation output exported to 12 decimals; measured max difference is 1.1e-6 nT.
            self::assertEqualsWithDelta($vector['northNt'], $field->north, 1.0e-5, $label . ' N');
            self::assertEqualsWithDelta($vector['eastNt'], $field->east, 1.0e-5, $label . ' E');
            self::assertEqualsWithDelta($vector['downNt'], $field->down, 1.0e-5, $label . ' D');
        }
    }

    public function testExactPoleSynthesisIsFiniteAndMatchesPoleLimit(): void
    {
        $wmm = Fixtures::wmm2025Coefficients();
        $coefficients = CoefficientInterpolator::withSecularVariation(
            $wmm['base'],
            $wmm['secularVariation'],
            $wmm['epoch'],
            2025.0,
        );

        $north = FieldSynthesizer::synthesize(
            new GeodeticPoint(90.0, 0.0, 0.0),
            $coefficients,
            Fixtures::REFERENCE_RADIUS_KM,
        );
        $south = FieldSynthesizer::synthesize(
            new GeodeticPoint(-90.0, 0.0, 0.0),
            $coefficients,
            Fixtures::REFERENCE_RADIUS_KM,
        );

        foreach ([$north->north, $north->east, $north->down, $south->north, $south->east, $south->down] as $component) {
            self::assertTrue(is_finite($component));
        }
        self::assertNotSame(0.0, $north->east);
        self::assertNotSame(0.0, $south->east);
        self::assertEqualsWithDelta(1734.799, $north->north, 0.01);
        self::assertEqualsWithDelta(432.739, $north->east, 0.01);
        self::assertEqualsWithDelta(56860.379, $north->down, 0.01);
    }

    public function testCoefficientInterpolationHelpersAreLinear(): void
    {
        $base = new GaussCoefficients([
            new GaussTerm(1, 0, 100.0, 0.0),
            new GaussTerm(1, 1, 20.0, -10.0),
        ]);
        $secularVariation = new GaussCoefficients([
            new GaussTerm(1, 0, 10.0, 0.0),
        ]);

        $interpolated = CoefficientInterpolator::withSecularVariation(
            $base,
            $secularVariation,
            2020.0,
            2021.5,
        );
        self::assertSame(115.0, $interpolated->g(1, 0));
        self::assertSame(20.0, $interpolated->g(1, 1));
        self::assertSame(-10.0, $interpolated->h(1, 1));
        self::assertSame(1, $interpolated->maxDegree());

        $start = new GaussCoefficients([new GaussTerm(2, 0, 0.0, 0.0)]);
        $end = new GaussCoefficients([new GaussTerm(2, 0, 40.0, 0.0)]);
        $midpoint = CoefficientInterpolator::betweenEpochs($start, 2000.0, $end, 2010.0, 2002.5);
        self::assertSame(10.0, $midpoint->g(2, 0));
    }

    public function testBetweenEpochsPreservesEndpointCoefficientsExactly(): void
    {
        $start = new GaussCoefficients([new GaussTerm(1, 0, 1.0e16, -1.0e16)]);
        $end = new GaussCoefficients([new GaussTerm(1, 0, 1.0, -1.0)]);

        self::assertSame($start, CoefficientInterpolator::betweenEpochs($start, 2020.0, $end, 2025.0, 2020.0));
        self::assertSame($end, CoefficientInterpolator::betweenEpochs($start, 2020.0, $end, 2025.0, 2025.0));
    }

    public function testZeroCoefficientSetProducesFiniteZeroField(): void
    {
        $coefficients = new GaussCoefficients([new GaussTerm(1, 0, 0.0, 0.0)]);
        $field = FieldSynthesizer::synthesize(
            new GeodeticPoint(12.0, 34.0, 0.0),
            $coefficients,
            Fixtures::REFERENCE_RADIUS_KM,
        );

        self::assertSame(0.0, $field->north);
        self::assertSame(0.0, $field->east);
        self::assertSame(0.0, $field->down);
    }

    public function testCoefficientInterpolationRejectsNonFiniteEpochDifference(): void
    {
        $base = new GaussCoefficients([new GaussTerm(1, 0, 1.0, 0.0)]);
        $secularVariation = new GaussCoefficients([new GaussTerm(1, 0, 1.0, 0.0)]);

        $this->expectException(InvalidArgumentException::class);

        CoefficientInterpolator::withSecularVariation($base, $secularVariation, -PHP_FLOAT_MAX, PHP_FLOAT_MAX);
    }

    public function testBetweenEpochsRejectsNonFiniteInterpolationFraction(): void
    {
        $first = new GaussCoefficients([new GaussTerm(1, 0, 0.0, 0.0)]);
        $second = new GaussCoefficients([new GaussTerm(1, 0, 1.0, 0.0)]);

        $this->expectException(InvalidArgumentException::class);

        CoefficientInterpolator::betweenEpochs($first, -1.0e308, $second, 1.0e293, PHP_FLOAT_MAX);
    }

    /**
     * @return iterable<string, array{0: mixed, 1: mixed, 2: mixed, 3: mixed}>
     */
    public static function invalidTerms(): iterable
    {
        yield 'degree zero' => [0, 0, 1.0, 0.0];
        yield 'degree above maximum' => [SchmidtLegendre::MAX_DEGREE + 1, 0, 1.0, 0.0];
        yield 'negative degree' => [-1, 0, 1.0, 0.0];
        yield 'negative order' => [1, -1, 1.0, 0.0];
        yield 'order above degree' => [2, 3, 1.0, 0.0];
        yield 'float degree' => [1.0, 0, 1.0, 0.0];
        yield 'bool degree' => [true, 0, 1.0, 0.0];
        yield 'NaN g' => [1, 0, NAN, 0.0];
        yield 'INF h' => [1, 1, 1.0, INF];
        yield '-INF g' => [1, 1, -INF, 0.0];
        yield 'string g' => [1, 0, '1.0', 0.0];
        yield 'bool h' => [1, 1, 1.0, false];
        yield 'null h' => [1, 1, 1.0, null];
    }

    #[DataProvider('invalidTerms')]
    public function testGaussTermRejectsInvalidShapeAndValues(
        mixed $degree,
        mixed $order,
        mixed $g,
        mixed $h,
    ): void {
        $this->expectException(InvalidArgumentException::class);

        new GaussTerm($degree, $order, $g, $h);
    }

    public function testGaussCoefficientsExposeTermsAndReadAbsentTermsAsZero(): void
    {
        $zonal = new GaussTerm(1, 0, 100.0, 0.0);
        $tesseral = new GaussTerm(2, 1, 20.0, -10.0);
        $zeroTerm = new GaussTerm(2, 2, 0.0, 0.0);
        $coefficients = new GaussCoefficients([$zonal, $tesseral, $zeroTerm]);

        self::assertSame([$zonal, $tesseral, $zeroTerm], $coefficients->terms());
        self::assertSame(2, $coefficients->maxDegree());
        self::assertTrue($coefficients->hasTerm(1, 0));
        self::assertTrue($coefficients->hasTerm(2, 2));
        self::assertFalse($coefficients->hasTerm(2, 0));
        self::assertSame(100.0, $coefficients->g(1, 0));
        self::assertSame(20.0, $coefficients->g(2, 1));
        self::assertSame(-10.0, $coefficients->h(2, 1));
        self::assertSame(0.0, $coefficients->g(2, 0));
        self::assertSame(0.0, $coefficients->h(2, 0));
    }

    /**
     * @return iterable<string, array{0: int, 1: int}>
     */
    public static function invalidCoefficientAccessorShapes(): iterable
    {
        yield 'degree zero' => [0, 0];
        yield 'negative degree' => [-1, 0];
        yield 'negative order' => [1, -1];
        yield 'order above degree' => [1, 2];
    }

    #[DataProvider('invalidCoefficientAccessorShapes')]
    public function testGaussCoefficientsRejectInvalidAccessorShape(int $degree, int $order): void
    {
        $coefficients = new GaussCoefficients([new GaussTerm(1, 0, 100.0, 0.0)]);

        $this->assertInvalidArgument(static fn(): float => $coefficients->g($degree, $order));
        $this->assertInvalidArgument(static fn(): float => $coefficients->h($degree, $order));
        $this->assertInvalidArgument(static fn(): bool => $coefficients->hasTerm($degree, $order));
    }

    public function testGaussCoefficientsRejectsEmptySet(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new GaussCoefficients([]);
    }

    public function testGaussCoefficientsRejectsDuplicateTerm(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new GaussCoefficients([
            new GaussTerm(1, 0, 1.0, 0.0),
            new GaussTerm(1, 0, 2.0, 0.0),
        ]);
    }

    public function testGaussCoefficientsRejectsForeignTerm(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new GaussCoefficients(['not a term']);
    }

    /**
     * @return iterable<string, array{0: mixed, 1: mixed}>
     */
    public static function invalidEpochPairs(): iterable
    {
        yield 'NaN base epoch' => [NAN, 2025.0];
        yield 'INF epoch' => [2025.0, INF];
        yield '-INF epoch' => [2025.0, -INF];
        yield 'string epoch' => [2025.0, '2025.0'];
        yield 'bool base epoch' => [false, 2025.0];
    }

    #[DataProvider('invalidEpochPairs')]
    public function testCoefficientInterpolationRejectsNonFiniteEpochs(mixed $baseEpoch, mixed $epoch): void
    {
        $base = new GaussCoefficients([
            new GaussTerm(1, 0, 100.0, 0.0),
            new GaussTerm(1, 1, 20.0, -10.0),
        ]);
        $secularVariation = new GaussCoefficients([new GaussTerm(1, 0, 10.0, 0.0)]);

        $this->expectException(InvalidArgumentException::class);

        CoefficientInterpolator::withSecularVariation($base, $secularVariation, $baseEpoch, $epoch);
    }

    public function testCoefficientInterpolationRejectsUnknownSecularVariationTerms(): void
    {
        $base = new GaussCoefficients([new GaussTerm(1, 0, 100.0, 0.0)]);
        $secularVariation = new GaussCoefficients([new GaussTerm(2, 0, 10.0, 0.0)]);

        $this->expectException(InvalidArgumentException::class);

        CoefficientInterpolator::withSecularVariation($base, $secularVariation, 2020.0, 2025.0);
    }

    /**
     * @return iterable<string, array{0: mixed, 1: mixed, 2: mixed}>
     */
    public static function invalidBetweenEpochsValues(): iterable
    {
        yield 'NaN start epoch' => [NAN, 2025.0, 2022.0];
        yield 'INF end epoch' => [2020.0, INF, 2022.0];
        yield 'non-numeric query epoch' => [2020.0, 2025.0, '2022.0'];
        yield 'bool query epoch' => [2020.0, 2025.0, true];
    }

    #[DataProvider('invalidBetweenEpochsValues')]
    public function testBetweenEpochsRejectsInvalidEpochInputs(mixed $start, mixed $end, mixed $epoch): void
    {
        $first = new GaussCoefficients([new GaussTerm(1, 0, 100.0, 0.0)]);
        $second = new GaussCoefficients([new GaussTerm(1, 0, 200.0, 0.0)]);

        $this->expectException(InvalidArgumentException::class);

        CoefficientInterpolator::betweenEpochs($first, $start, $second, $end, $epoch);
    }

    public function testBetweenEpochsRejectsSameSizeDifferentTermSets(): void
    {
        $first = new GaussCoefficients([new GaussTerm(1, 0, 100.0, 0.0)]);
        $second = new GaussCoefficients([new GaussTerm(2, 0, 200.0, 0.0)]);

        $this->expectException(InvalidArgumentException::class);

        CoefficientInterpolator::betweenEpochs($first, 2020.0, $second, 2025.0, 2022.0);
    }

    public function testBetweenEpochsRejectsDifferentTermSetSizes(): void
    {
        $first = new GaussCoefficients([new GaussTerm(1, 0, 100.0, 0.0)]);
        $second = new GaussCoefficients([
            new GaussTerm(1, 0, 200.0, 0.0),
            new GaussTerm(1, 1, 10.0, 0.0),
        ]);

        $this->expectException(InvalidArgumentException::class);

        CoefficientInterpolator::betweenEpochs($first, 2020.0, $second, 2025.0, 2022.0);
    }

    public function testBetweenEpochsAllowsLinearExtrapolationWithoutValidityClamping(): void
    {
        $first = new GaussCoefficients([new GaussTerm(1, 0, 100.0, 0.0)]);
        $second = new GaussCoefficients([new GaussTerm(1, 0, 200.0, 0.0)]);

        $before = CoefficientInterpolator::betweenEpochs($first, 2020.0, $second, 2030.0, 2015.0);
        $after = CoefficientInterpolator::betweenEpochs($first, 2020.0, $second, 2030.0, 2035.0);

        self::assertSame(50.0, $before->g(1, 0));
        self::assertSame(250.0, $after->g(1, 0));
    }

    public function testBetweenEpochsRejectsEqualEpochs(): void
    {
        $first = new GaussCoefficients([new GaussTerm(1, 0, 100.0, 0.0)]);
        $second = new GaussCoefficients([new GaussTerm(1, 0, 200.0, 0.0)]);

        $this->expectException(InvalidArgumentException::class);

        CoefficientInterpolator::betweenEpochs($first, 2020.0, $second, 2020.0, 2020.0);
    }

    public function testBetweenEpochsRejectsMismatchedTerms(): void
    {
        $first = new GaussCoefficients([new GaussTerm(1, 0, 100.0, 0.0)]);
        $mismatched = new GaussCoefficients([new GaussTerm(2, 0, 20.0, 0.0)]);

        $this->expectException(InvalidArgumentException::class);

        CoefficientInterpolator::betweenEpochs($first, 2020.0, $mismatched, 2025.0, 2022.0);
    }

    public function testCoefficientInterpolationRejectsOverflowingResult(): void
    {
        $base = new GaussCoefficients([new GaussTerm(1, 0, 1.0e308, 0.0)]);
        $secularVariation = new GaussCoefficients([new GaussTerm(1, 0, 1.0e308, 0.0)]);

        $this->expectException(InvalidArgumentException::class);

        CoefficientInterpolator::withSecularVariation($base, $secularVariation, 0.0, 2.0);
    }

    /**
     * @return iterable<string, array{0: mixed, 1: mixed}>
     */
    public static function invalidBasisInputs(): iterable
    {
        yield 'negative degree' => [-1, 0.0];
        yield 'degree above maximum' => [SchmidtLegendre::MAX_DEGREE + 1, 0.0];
        yield 'float degree' => [1.0, 0.0];
        yield 'bool degree' => [true, 0.0];
        yield 'NaN latitude' => [4, NAN];
        yield 'INF latitude' => [4, INF];
        yield '-INF latitude' => [4, -INF];
        yield 'latitude above 90' => [4, 90.0001];
        yield 'latitude below -90' => [4, -90.0001];
        yield 'string latitude' => [4, '45'];
        yield 'bool latitude' => [4, true];
    }

    #[DataProvider('invalidBasisInputs')]
    public function testSchmidtEvaluationRejectsInvalidDegreeAndLatitude(mixed $degree, mixed $latitude): void
    {
        $this->expectException(InvalidArgumentException::class);

        SchmidtLegendre::evaluate($degree, $latitude);
    }

    /**
     * @return iterable<string, array{0: int, 1: int}>
     */
    public static function invalidDegreeOrderPairs(): iterable
    {
        yield 'negative degree' => [-1, 0];
        yield 'order greater than degree' => [2, 3];
        yield 'negative order' => [2, -1];
        yield 'degree above basis max' => [4, 0];
    }

    #[DataProvider('invalidDegreeOrderPairs')]
    public function testBasisAccessorsRejectInvalidDegreeOrder(int $degree, int $order): void
    {
        $basis = SchmidtLegendre::evaluate(3, 30.0);

        $this->expectException(InvalidArgumentException::class);

        $basis->normalized($degree, $order);
    }

    public function testOverSinThetaRejectsZonalOrder(): void
    {
        $basis = SchmidtLegendre::evaluate(3, 30.0);

        $this->expectException(InvalidArgumentException::class);

        $basis->normalizedOverSinTheta(2, 0);
    }

    /**
     * @return iterable<string, array{0: mixed}>
     */
    public static function invalidReferenceRadii(): iterable
    {
        yield 'zero' => [0.0];
        yield 'negative' => [-6371.2];
        yield 'NaN' => [NAN];
        yield 'INF' => [INF];
        yield 'string' => ['6371.2'];
        yield 'bool' => [true];
    }

    #[DataProvider('invalidReferenceRadii')]
    public function testFieldSynthesisRejectsInvalidReferenceRadius(mixed $radius): void
    {
        $coefficients = new GaussCoefficients([new GaussTerm(1, 0, 100.0, 0.0)]);

        $this->expectException(InvalidArgumentException::class);

        FieldSynthesizer::synthesize(new GeodeticPoint(0.0, 0.0, 0.0), $coefficients, $radius);
    }

    public function testFieldSynthesisRejectsOverflowingField(): void
    {
        $coefficients = new GaussCoefficients([new GaussTerm(1, 0, 1.0e308, 0.0)]);

        $this->expectException(InvalidArgumentException::class);

        FieldSynthesizer::synthesize(
            new GeodeticPoint(0.0, 0.0, 0.0),
            $coefficients,
            1.0e200,
        );
    }

    public function testFieldSynthesisRejectsNonFiniteRadiusRatio(): void
    {
        $coefficients = new GaussCoefficients([new GaussTerm(1, 0, 1.0, 0.0)]);

        $this->expectException(InvalidArgumentException::class);

        // Geocentric radius 0.5 km against a maximal reference radius makes
        // the radius ratio itself overflow before any radial power is taken.
        FieldSynthesizer::synthesize(
            new GeodeticPoint(0.0, 0.0, -6377.637),
            $coefficients,
            PHP_FLOAT_MAX,
        );
    }

    public function testFieldSynthesisRejectsOverflowingComponentSum(): void
    {
        $coefficients = new GaussCoefficients([
            new GaussTerm(1, 0, 1.7e308, 0.0),
            new GaussTerm(1, 1, 1.7e308, 1.7e308),
        ]);

        $this->expectException(InvalidArgumentException::class);

        FieldSynthesizer::synthesize(
            new GeodeticPoint(45.0, 30.0, 0.0),
            $coefficients,
            Fixtures::REFERENCE_RADIUS_KM,
        );
    }

    public function testNedFieldRejectsNonFiniteComponents(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new NedField(1.0, NAN, 3.0);
    }

    /**
     * Assert that a closure throws the kernel's InvalidArgumentException.
     *
     * @param callable(): mixed $callback Operation expected to reject invalid input.
     */
    private function assertInvalidArgument(callable $callback): void
    {
        try {
            $callback();
            self::fail('Expected InvalidArgumentException.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
    }

    /**
     * Normalize official WMM test longitudes in [0, 360] to the kernel's [-180, 180] contract.
     *
     * @param float $longitudeDegrees Official test longitude.
     * @return float Equivalent longitude within [-180, 180].
     */
    private static function normalizeLongitude(float $longitudeDegrees): float
    {
        return $longitudeDegrees > 180.0 ? $longitudeDegrees - 360.0 : $longitudeDegrees;
    }
}
