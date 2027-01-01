# Design — `al-falaq/geomagnetic-kernel`

`al-falaq/geomagnetic-kernel` is the shared, pure-PHP numerical layer below
`al-falaq/al-falaq` and the geomagnetic model packages. It is used by model
packages and is never imported by core. The kernel and core follow independent
Semantic Versioning; `1.0.0` is a compatibility baseline, not a production
readiness claim.

## Boundary

The kernel owns reusable numerical primitives only:

- WGS84 geodetic ↔ geocentric coordinate conversion.
- Validated caller-supplied Gauss coefficient terms and linear coefficient
  interpolation helpers.
- Schmidt semi-normalized associated Legendre basis evaluation without the
  Condon–Shortley phase, including the pole-safe `P_n^m / sin(theta)` ratio.
- Local geodetic north-east-down (NED) field synthesis over caller-supplied
  coefficients and an explicit spherical reference radius.
- Development-only provider conformance tooling under `tools/` and `tests/`.

The runtime package (`src/`) owns **none** of the following:

- Model coefficients or compiled/embedded coefficient tables.
- Model epochs, reference epochs, validity intervals or out-of-range clamping
  policy.
- Model selection or model-family names.
- Declination accuracy claims, compass-zone rules or thresholds.
- Model or data identities, provenance payloads or provider selection.
- Wire schemas, JSON envelopes or `status`/`applicability` concepts.

Those decisions belong to each model package and its admission record. For
example, a reference radius is a model convention, so
`FieldSynthesizer::synthesize()` requires the caller to pass it explicitly;
the kernel defines no default radius. Similarly, `CoefficientInterpolator`
performs pure arithmetic on finite epochs without deciding whether an epoch is
supported by a model.

The core `al-falaq/al-falaq` package never imports this package. Model packages
implement `AlFalaq\AlFalaq\Geomagnetism\Contracts\GeomagneticModel` and may use
the kernel internally; third-party providers may use their own evaluator with
no kernel runtime dependency.

## Numeric conventions

### Geodesy

- Geodetic latitude and longitude are degrees in `[-90, 90]` and
  `[-180, 180]`. Geodetic longitude is normalised by the caller before entering
  the kernel; values outside `[-180, 180]` are rejected rather than wrapped.
- Height is kilometres above the WGS84 ellipsoid (HAE). There is no terrain,
  mean-sea-level or geoid model assumption. Negative heights are accepted as
  numeric primitives; model packages enforce their own supported interval.
  `Wgs84::toGeocentric()` rejects heights at or past the ellipsoid's rotation
  axis (`primeVerticalKm + heightKm <= 0`), because the caller's longitude and
  the geocentric-to-geodetic frame rotation are undefined across the axis.
- Geocentric radius is kilometres from the WGS84 Earth centre and is strictly
  positive.
- WGS84 constants are the semi-major axis `6378137.0 m`, flattening
  `1 / 298.257223563`, and first eccentricity squared `f * (2 - f)`.
- `Wgs84::toGeocentric()` converts in closed form. `Wgs84::toGeodetic()` uses
  the iterative inverse with a `1e-15` radian convergence threshold and a
  bounded iteration count; a point whose iteration has not converged within
  the bound (only possible very close to the Earth centre) is rejected
  rather than returned unconverged. Polar points use the exact polar branch
  and preserve the input longitude; "polar" is tested by horizontal radius
  relative to the geocentric radius, not by an absolute distance.

Decimal-year conversion from a civil date (`year + (dayOfYear - 1) / 365.25`)
is defined by the core value type. The kernel consumes only the resulting
finite decimal-year number; it does not compute dates or read a clock.

### Harmonics and synthesis

- The spherical-harmonic basis is Schmidt semi-normalized with **no**
  Condon–Shortley phase. `normalized(n, m)` returns `P_n^m` as a function of
  geocentric colatitude `theta`; `derivative(n, m)` returns `dP_n^m/dtheta`;
  `normalizedOverSinTheta(n, m)` returns the pole-safe `P_n^m / sin(theta)`
  ratio for `m >= 1`.
- Valid degree/order indices are `0 <= m <= n <= maxDegree` for basis terms,
  and `n >= 1` for Gauss terms. Degrees above `SchmidtLegendre::MAX_DEGREE`
  (1024, far above every published geomagnetic reference model) are rejected
  before allocation, because the basis is stored as dense triangular tables.
  Absent Gauss terms read as zero.
- `FieldSynthesizer` converts the WGS84 geodetic point to geocentric spherical
  coordinates, evaluates the harmonic sum with radial factor
  `(referenceRadius / radius)^(n + 2)`, then rotates the geocentric vector into
  the local geodetic NED frame using the geodetic-minus-geocentric latitude
  angle `psi`:

  ```text
  X =  Σ (a/r)^(n+2) (g cos mφ + h sin mφ) dP_n^m/dθ       (geocentric north)
  Y =  Σ (a/r)^(n+2) m (g sin mφ - h cos mφ) P_n^m/sin θ   (geocentric east)
  Z = -Σ (n+1)(a/r)^(n+2) (g cos mφ + h sin mφ) P_n^m      (geocentric down)

  N =  X cos(psi) + Z sin(psi)
  E =  Y
  D = -X sin(psi) + Z cos(psi)
  ```

  `P_n^m/sin(theta)` is evaluated through the pole-safe recurrence in
  `SchmidtLegendre`, so exact poles remain finite. The result is
  east-positive and down-positive in the local geodetic frame.
- Field components carry the same unit as the supplied Gauss coefficients
  (nanoteslas by convention); the kernel performs no unit conversion.
- `CoefficientInterpolator::withSecularVariation()` applies
  `g(t) = g_base + (t - baseEpoch) * g_sv` (and likewise for `h`). Variation
  terms absent from the base table are rejected; variation terms may cover a
  subset of base terms and contribute zero otherwise.
  `CoefficientInterpolator::betweenEpochs()` linearly interpolates two tables
  that must contain exactly the same `(degree, order)` term set and returns the
  supplied endpoint table verbatim when the query equals an endpoint epoch, so
  endpoint coefficients survive without subtract-then-add rounding. Neither
  helper checks or clamps to a validity interval.

## Error contract

Every kernel primitive validates its numeric values, coordinate ranges,
degree/order shapes, epoch inputs and coefficient-table structures with the
SPL `\InvalidArgumentException` consistently. The kernel has no runtime
dependency on core, so it does not import core's `ValidationException` or any
kernel-specific exception class.

Rejected inputs include non-finite values (`NaN`, `INF`, `-INF`), booleans or
other non-numeric scalar types where a finite number is required, out-of-range
latitudes/longitudes, heights crossing the ellipsoid rotation axis,
non-positive radii/reference radii, invalid degree/order
shapes, degrees above `SchmidtLegendre::MAX_DEGREE`, unconverged geodetic-inverse
iterations, duplicate or foreign coefficient terms, mismatched interpolation term
sets, equal interpolation epochs, and non-finite epoch differences. Iterative
and arithmetic overflow checks reject non-finite intermediate or derived
results before construction. No kernel primitive returns `NaN` or an infinite
component. Model-package policy errors (such as an unsupported epoch or height)
are outside the kernel and remain the model package's responsibility.

## Determinism and purity

Runtime code under `src/` is pure arithmetic plus SPL and value objects. It
performs no I/O, no network access, no environment reads, no clock reads, no
randomness and no mutable global state. `tests/BoundaryTest.php` checks this
with heuristic word-boundary token scans for listed I/O, process, network and
clock entry points plus a numeric-literal coefficient-array scan, and proves
the scan is non-vacuous by seeding a violation and removing it in the same
test. The scans are a tripwire over the listed tokens, not a proof of purity:
expression- or string-encoded tables and unlisted entry points can evade
them, so the boundary is ultimately a code-review obligation.
`tests/PackageTest.php` enforces the PHP-only runtime dependency and
dev-only core dependency.

## Development-only conformance suite

The conformance suite lives under `tools/Conformance/` with the CLI entry
point `tools/conformance.php`. It is development tooling, not runtime code:
`src/` never imports `AlFalaq\AlFalaq\*` or the conformance classes, and core
never imports this package. The suite compares a provider implementing core's
`GeomagneticModel` contract against:

- deterministic request round-trip and response to paired heights;
- the exact core evaluation payload key set and JSON safety;
- finite NED components, east-positive declination and down-positive
  inclination sign conventions;
- core-derived declination, inclination, horizontal intensity and total
  intensity consistency;
- exact stable model family, revision, evaluator source and coefficient source
  identity, including a required non-null coefficient digest and range;
- optional provider-supplied expected NED vectors with per-vector tolerance;
- absence of `status`, `applicability_status` and `unavailable` keys in both
  the provider payload and the report.

The harness reports a deterministic pass/fail JSON document and never owns
model coefficients, model policy or wire schemas. A plain `GeomagneticModel`
uses the default representative request battery, including paired surface and
100 km height requests. Providers with narrower coverage or published reference
vectors return a `ConformanceSubject` declaring their own requests, expected
identity and expected vectors. They can run the same suite as a development
dependency without a kernel runtime dependency. See `README.md` for the
command line and loader examples.

A pass against a provider-supplied `ConformanceSubject` attests only that
the provider is internally consistent with the requests, expected vectors
and identity it declared for itself; the suite imposes no minimum request
count or tolerance ceiling on custom subjects. Admission decisions must
therefore pin the expected identity and vectors externally rather than
treating a CLI exit code of 0 as certification.

The CLI evaluates the provider in an isolated worker process
(`tools/Conformance/ConformanceCli.php`) and writes the JSON report through a
temporary file. Any loader/provider output — including direct `fwrite(STDOUT, ...)`,
nested output buffers or an early `exit()` — is either forwarded to stderr or
prevents a valid report, so stdout carries only the JSON report. The CLI
resolves `vendor/autoload.php` from an explicit `--autoload` option, Composer's
`_composer_autoload_path` hook, or package-relative locations; it never walks
up from the working directory. `phpunit.xml` includes `src/` and `tools/Conformance/`
in coverage scope (excluding the thin CLI entry script).
