# al-falaq/geomagnetic-kernel

Pure-PHP WGS84 geodesy and Schmidt semi-normalized spherical-harmonic
primitives for geomagnetic models, plus a development-only provider conformance
suite.

This is the shared numerical kernel below
[`al-falaq/al-falaq`](https://github.com/Al-Falaq/al-falaq) and the geomagnetic
model packages. It is never imported by core, owns no model coefficients or
model policy, and has no runtime dependency beyond PHP.

- **Runtime requirement:** `php >=8.2` only.
- **Namespace:** `AlFalaq\GeomagneticKernel\`.
- **Core dev dependency:** `al-falaq/al-falaq: ^1.0.0` is used only by the
  development conformance suite.

See [`DESIGN.md`](DESIGN.md) for the boundary, numeric conventions and error
contract.

## Runtime boundary

`src/` provides:

- WGS84 geodetic ↔ geocentric conversion (`Geodesy\Wgs84`,
  `Geodesy\GeodeticPoint`, `Geodesy\GeocentricPoint`).
- Caller-supplied Gauss coefficients (`Harmonics\GaussTerm`,
  `Harmonics\GaussCoefficients`) and linear interpolation helpers
  (`Harmonics\CoefficientInterpolator`).
- Schmidt semi-normalized associated Legendre basis without the
  Condon–Shortley phase (`Harmonics\SchmidtLegendre`).
- Local geodetic north-east-down field synthesis
  (`Harmonics\FieldSynthesizer`, `Harmonics\NedField`).

It does **not** contain coefficients, model epochs, validity intervals, compass
zones, accuracy claims, model identities or wire schemas. Model packages select
their own coefficients and apply their own coverage policy before constructing
a core `GeomagneticEvaluation`. A spherical reference radius is always supplied
explicitly by the caller.

All runtime primitives throw SPL `\InvalidArgumentException` for non-finite,
out-of-range or malformed inputs. No primitive returns `NaN` or an infinite
component.

## Quick start

Illustrative, non-model coefficients:

```php
<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use AlFalaq\GeomagneticKernel\Geodesy\GeodeticPoint;
use AlFalaq\GeomagneticKernel\Harmonics\FieldSynthesizer;
use AlFalaq\GeomagneticKernel\Harmonics\GaussCoefficients;
use AlFalaq\GeomagneticKernel\Harmonics\GaussTerm;

$point = new GeodeticPoint(3.139, 101.6869, 0.0); // lat/lon degrees, km HAE
$coefficients = new GaussCoefficients([
    new GaussTerm(1, 0, 100.0, 0.0),  // illustrative values, not a real model
    new GaussTerm(1, 1, 20.0, -30.0),
]);

$field = FieldSynthesizer::synthesize(
    $point,
    $coefficients,
    referenceRadiusKm: 6371.0, // caller-supplied model convention
);

$declinationDegreesEast = rad2deg(atan2($field->east, $field->north));
$horizontalIntensity = hypot($field->north, $field->east);
$inclinationDegrees = rad2deg(atan2($field->down, $horizontalIntensity));
```

Geodetic latitude/longitude are degrees in `[-90, 90]` / `[-180, 180]`, height
is kilometres above the WGS84 ellipsoid (HAE), and NED components are
east-positive/down-positive in the coefficient unit (nanoteslas by convention).

## Development

The kernel declares `al-falaq/al-falaq: ^1.0.0` in `require-dev` for the
conformance suite, but that package is not tagged yet. Bootstrap a local
checkout against the pinned PR 2 core commit through a temporary, gitignored
manifest; never commit a path repository or `composer.local.lock`:

```bash
git clone git@github.com:Al-Falaq/al-falaq.git ../al-falaq
git -C ../al-falaq checkout 979c4b24b78bbda9bbd7c8265ceae01dd5386fdb

cp composer.json composer.local.json
COMPOSER=composer.local.json composer config --json repositories.core \
  '{"type":"path","url":"../al-falaq","options":{"versions":{"al-falaq/al-falaq":"1.0.0"}}}'
COMPOSER=composer.local.json composer install --no-interaction --no-progress
```

`composer.local.json`, `composer.local.lock` and `vendor/` are gitignored. The
committed `composer.json` keeps the normal `^1.0.0` constraint and no
repositories entry. Delete the local override before tagging a release.

Run the local gate:

```bash
composer validate --strict
composer lint
composer cs
composer stan
composer test
composer conformance:help
```

`composer test` runs PHPUnit, including `tests/BoundaryTest.php` (word-boundary
no-I/O/network/clock and coefficient-free runtime checks),
`tests/PackageTest.php` (PHP-only runtime and dev-only core checks), and
conformance harness/CLI tests. `phpunit.xml` scopes coverage to `src/` and
`tools/Conformance/` (excluding the thin `tools/conformance.php` script whose
logic lives in `ConformanceCli`).
`composer ci` runs all of the above.

CI runs on Ubuntu across PHP 8.2, 8.3 and 8.4. It checks out
`Al-Falaq/al-falaq` at the pinned commit above, exposes it as the sibling
`../al-falaq`, and creates the same CI-only `composer.local.json` path
repository before installing. The committed `composer.json` is never modified
and contains no path repository.

## Numerical verification fixtures

Fixtures under `tests/Vectors/` are test-only evidence; they are not read by or
bundled into `src/`. [`tests/Vectors/README.md`](https://github.com/Al-Falaq/geomagnetic-kernel/blob/main/tests/Vectors/README.md)
records each file's source URL or mirror commit, access date `2026-12-31`,
coverage, SHA-256 digest, attribution and measured precision.
In summary:

- Official NOAA NCEI WMM2025 test vectors and coefficient file: 12 rows across
  epochs 2025.0/2027.5, heights 0/100 km and polar/equatorial locations.
  Measured maximum difference **0.048682587905205 nT**; tolerance `0.051 nT`
  for published 0.1 nT precision.
- Official IAGA IGRF-14 test vectors and coefficient columns: 16 rows across
  epochs 1900–2025 and heights 0–5 km. Measured maximum difference
  **0.047884404448268 nT**; tolerance `0.051 nT`.
- Independent pygeomag 1.1.0 WMM2025 cross-check vectors: fractional epoch,
  exact/near poles, 500 km altitude, negative height, antimeridian and equator.
  Measured maximum difference **1.0985895642079e-6 nT**; tolerance `1e-5 nT`.
- Independent SymPy 1.14.0 Schmidt basis fixture: 630 degree/order/latitude
  rows through degree 13. Measured maximum difference **2.36e-15** for
  `P_n^m` and **1.82e-14** for derivatives; tolerance `1e-12`.

## Provider conformance suite

The development conformance suite lives under `tools/Conformance/` and is
reusable by first-party model packages and third-party providers. It validates
the core `GeomagneticRequest` / `GeomagneticEvaluation` contract, NED sign
conventions, derived declination/inclination/intensity consistency, exact
model/data identity and optional expected NED vectors. It does not evaluate
astronomy or own model policy, and its report contains no `status`,
`applicability_status` or `unavailable` key.

Run it with a PHP loader file that returns either a
`GeomagneticModel` instance or a `ConformanceSubject` instance:

```bash
php tools/conformance.php --provider=path/to/provider-loader.php
vendor/bin/conformance.php --provider=path/to/provider-loader.php
```

An optional `--autoload=<file.php>` overrides autoload detection. The provider
is evaluated in an isolated worker process: any output it writes to stdout or
stderr is forwarded to stderr, and an early `exit()` cannot be mistaken for a
pass, so stdout carries only the JSON report.

Exit codes: `0` when conformance passes, `1` when the harness records failures
(with a JSON report on stdout), and `2` for usage, loader or runtime errors
before a report is produced.

A plain `GeomagneticModel` loader uses the default representative 2025.0
request battery, including paired surface and 100 km height requests:

```php
<?php

declare(strict_types=1);

return require __DIR__ . '/make-provider.php'; // returns GeomagneticModel
```

A provider with narrower coverage or published reference vectors should return
a `ConformanceSubject` declaring its own requests, expected identity and
expected NED vectors. This example is illustrative; supply your provider's
actual requests, identity and vectors:

```php
<?php

declare(strict_types=1);

use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticEpoch;
use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticHeight;
use AlFalaq\AlFalaq\Geomagnetism\ValueObjects\GeomagneticRequest;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CalculationSource;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\GeomagneticKernel\Conformance\ConformanceIdentity;
use AlFalaq\GeomagneticKernel\Conformance\ConformanceSubject;
use AlFalaq\GeomagneticKernel\Conformance\ConformanceVector;

$provider = require __DIR__ . '/make-provider.php'; // your GeomagneticModel
$request = new GeomagneticRequest(
    Coordinates::fromDegrees(3.139, 101.6869),
    GeomagneticEpoch::fromDecimalYear(2025.0),
    GeomagneticHeight::surface(),
);

return new ConformanceSubject(
    model: $provider,
    requests: [$request],
    vectors: [
        new ConformanceVector($request, northNt: 100.0, eastNt: 10.0, downNt: -50.0, toleranceNt: 0.051),
    ],
    expectedIdentity: new ConformanceIdentity(
        modelFamily: 'geomagnetic.model.example',
        modelRevision: 'example-v1',
        evaluatorSource: CalculationSource::algorithm('geomagnetic.evaluator.example', '1.0.0'),
        coefficientSource: CalculationSource::officialData(
            'geomagnetic.coefficients.example',
            str_repeat('0', 64), // your lowercase 64-hex SHA-256 digest
            '2025.0..2030.0',
        ),
    ),
);
```

Third-party providers need the kernel only as a development dependency for the
conformance CLI; their runtime package implements core's `GeomagneticModel`
without depending on the kernel. The CLI bootstrap requires the conformance
classes directly from the installed kernel package, so no kernel runtime
autoload is required.

## References and attribution

The arithmetic in `src/` independently implements standard published geodesy
and geomagnetism equations — it is not an original formula or copied source
code. Each formula-bearing runtime class docblock carries short citation tags
mapping its formulas to the primary references in
[`DESIGN.md` §"References and attribution"](DESIGN.md) (`Support\Finite` is
validation-only and implements no cited formula):

- `[WMM2025-TR §1.2]` — Chulliat et al. (2025), *The US/UK World Magnetic Model
  for 2025–2030: Technical Report*, NOAA NCEI,
  <https://doi.org/10.25923/prbc-s316> (eq. 5 Schmidt semi-normalization;
  eqs. 7–8 WGS84 constants and geodetic→geocentric conversion; eq. 9 linear
  secular variation; spherical-harmonic synthesis and ellipsoidal frame
  rotation).
- `[Bowring 1976]` — Bowring (1976), *Transformation from spatial to
  geographical coordinates*, Survey Review 23(181), 323–327,
  <https://doi.org/10.1179/sre.1976.23.181.323> (iterative inverse).
- `[H&M 1967 eq. 1-60]`, `[Langel 1987 eq. 8]` — ordinary (unnormalized)
  associated Legendre definitions used as the base `P_{n,m}` for eq. 5;
  `[IGRF14]` — Beggan et al.
  (2026), *Earth, Planets and Space* 78:126,
  <https://doi.org/10.1186/s40623-026-02382-2>.
- `[A&S 1972]`, `[G&R 1994]`, `[Vermeille 2002]` — supporting Legendre and
  geodesy references listed in full in `DESIGN.md`.

Test-only datasets, independent cross-check tools and measured precision are
attributed in
[`tests/Vectors/README.md`](https://github.com/Al-Falaq/geomagnetic-kernel/blob/main/tests/Vectors/README.md).

## License

MIT. Numerical fixtures retain the attribution recorded in
[`tests/Vectors/README.md`](https://github.com/Al-Falaq/geomagnetic-kernel/blob/main/tests/Vectors/README.md).
