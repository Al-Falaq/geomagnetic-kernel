<?php

declare(strict_types=1);

namespace AlFalaq\GeomagneticKernel\Conformance;

use AlFalaq\AlFalaq\Geomagnetism\Contracts\GeomagneticModel;
use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticEpoch;
use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticHeight;
use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticRequest;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use InvalidArgumentException;

/**
 * Provider plus the requests and optional evidence a conformance run should check.
 *
 * Requests and expected vectors are supplied by the provider so third-party
 * providers can declare their own covered locations, epochs, heights and
 * published reference vectors while using one shared harness.
 */
final readonly class ConformanceSubject
{
    /**
     * Bind one conformance subject.
     *
     * @param GeomagneticModel $model Provider under test.
     * @param list<GeomagneticRequest> $requests Representative request battery; may be empty when vectors are supplied.
     * @param list<ConformanceVector> $vectors Optional expected NED vectors.
     * @param ConformanceIdentity|null $expectedIdentity Optional exact expected identity.
     */
    public function __construct(
        public GeomagneticModel $model,
        public array $requests,
        public array $vectors = [],
        public ?ConformanceIdentity $expectedIdentity = null,
    ) {
        if (! array_is_list($requests)) {
            throw new InvalidArgumentException(
                'Invalid conformance subject: requests must be a list.',
            );
        }

        foreach ($requests as $request) {
            if (! $request instanceof GeomagneticRequest) {
                throw new InvalidArgumentException(
                    'Invalid conformance subject: every request must be a GeomagneticRequest.',
                );
            }
        }

        if (! array_is_list($vectors)) {
            throw new InvalidArgumentException(
                'Invalid conformance subject: vectors must be a list.',
            );
        }

        foreach ($vectors as $vector) {
            if (! $vector instanceof ConformanceVector) {
                throw new InvalidArgumentException(
                    'Invalid conformance subject: every vector must be a ConformanceVector.',
                );
            }
        }

        if ($requests === [] && $vectors === []) {
            throw new InvalidArgumentException(
                'Invalid conformance subject: supply at least one request or expected vector.',
            );
        }
    }

    /**
     * Default representative request battery for a plain GeomagneticModel.
     *
     * Providers with narrower coverage should construct a ConformanceSubject
     * with their own accepted requests instead of relying on these defaults.
     *
     * @param GeomagneticModel $model Provider under test.
     * @return self Subject with paired surface/altitude, global and polar requests at 2025.0.
     */
    public static function default(GeomagneticModel $model): self
    {
        return new self($model, [
            new GeomagneticRequest(
                Coordinates::fromDegrees(3.139, 101.6869),
                GeomagneticEpoch::fromDecimalYear(2025.0),
                GeomagneticHeight::surface(),
            ),
            new GeomagneticRequest(
                Coordinates::fromDegrees(3.139, 101.6869),
                GeomagneticEpoch::fromDecimalYear(2025.0),
                GeomagneticHeight::fromKilometres(100.0),
            ),
            new GeomagneticRequest(
                Coordinates::fromDegrees(51.5074, -0.1278),
                GeomagneticEpoch::fromDecimalYear(2025.0),
                GeomagneticHeight::surface(),
            ),
            new GeomagneticRequest(
                Coordinates::fromDegrees(-33.8688, 151.2093),
                GeomagneticEpoch::fromDecimalYear(2025.0),
                GeomagneticHeight::surface(),
            ),
            new GeomagneticRequest(
                Coordinates::fromDegrees(80.0, 0.0),
                GeomagneticEpoch::fromDecimalYear(2025.0),
                GeomagneticHeight::fromKilometres(100.0),
            ),
            new GeomagneticRequest(
                Coordinates::fromDegrees(-80.0, -120.0),
                GeomagneticEpoch::fromDecimalYear(2025.0),
                GeomagneticHeight::surface(),
            ),
            new GeomagneticRequest(
                Coordinates::fromDegrees(0.0, 0.0),
                GeomagneticEpoch::fromDecimalYear(2025.0),
                GeomagneticHeight::fromKilometres(100.0),
            ),
        ]);
    }
}
