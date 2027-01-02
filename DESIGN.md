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

## References and attribution

The formulas implemented in `src/` are **not original to Al-Falaq**. They are
independently written PHP implementations of standard published geodesy and
geomagnetism equations; no source code was copied from WMM, IGRF, pygeomag or
SymPy. The short citation tags below are used in the `src/` class docblocks so
a reader can trace each formula directly to its authoritative derivation, check
the conventions and report mistakes.

| Citation tag | Formula / component | Source |
|---|---|---|
| `[WMM2025-TR §1.2]` | WGS84 constants and geodetic→geocentric conversion (`Wgs84`, `GeodeticPoint`, `GeocentricPoint`); Schmidt semi-normalized Legendre definition (`SchmidtLegendre`); spherical-harmonic potential, linear secular variation, geocentric NED synthesis, geocentric→ellipsoidal rotation (`FieldSynthesizer`, `CoefficientInterpolator`, `GaussCoefficients`, `GaussTerm`, `NedField`) | **[WMM2025-TR]** §1.2 "Relevant model equations", pp. 12–15 |
| `[Bowring 1976]` | Iterative geocentric→geodetic latitude/height inverse (`Wgs84::toGeodetic()`); the kernel's fixed iteration bound and `1e-15` rad convergence check are implementation guards | **[Bowring 1976]** |
| `[Vermeille 2002]` | Related direct geocentric→geodetic inverse (reference for alternative formulations; not the algorithm implemented here) | **[Vermeille 2002]** |
| `[H&M 1967 eq. 1-60]` | Definition of the ordinary (unnormalized) associated Legendre function `P_{n,m}` without the Condon–Shortley phase, cited by `[WMM2025-TR §1.2]` for the base function | **[H&M 1967]**, eq. 1–60 |
| `[Langel 1987 eq. 8]` | Same ordinary associated Legendre definition, cited by `[WMM2025-TR §1.2]` | **[Langel 1987]**, eq. 8 |
| `[A&S 1972]` / `[G&R 1994]` | Ordinary associated Legendre definitions with Condon–Shortley phase; relation `P_{n,m} = (-1)^m P_n^m` given in `[WMM2025-TR §1.2]` | **[A&S 1972]** Ch. 8; **[G&R 1994]** §8.7 |

The Schmidt semi-normalization factor itself (`sqrt(2 * (n - m)! / (n + m)!)`
for `m > 0`, `1` for `m = 0`) is `[WMM2025-TR §1.2]` eq. 5, applied to the
ordinary `P_{n,m}` of `[H&M 1967 eq. 1-60]` / `[Langel 1987 eq. 8]`.
| `[IGRF14]` | Independent standard reference for the Schmidt semi-normalized spherical-harmonic main-field formulation and Gauss coefficient conventions | **[Beggan et al. 2026]** |

Core's `Geomagnetism` context derives `H`, `F`, `I` and `D` from the NED
components using the final step of `[WMM2025-TR §1.2]`; those derived quantities
live in `al-falaq/al-falaq`, not in this package's `src/`.

The citation tags in `src/` docblocks are documentation pointers only — no
model coefficients, epochs, validity rules or model identifiers appear in
runtime code, and `tests/BoundaryTest.php` continues to forbid bare
`WMM`/`WMMHR`/`IGRF` tokens under `src/`.

Kernel-specific additions beyond the published equations are limited to
validation guards (finite/range checks, `SchmidtLegendre::MAX_DEGREE`, inverse
convergence bound, axis-crossing rejection in `Wgs84::toGeocentric()`, pole-safe
`P_n^m / sin(theta)` recurrence) and the choice to accept caller-supplied
coefficients, epochs and spherical reference radius instead of model constants.

### Bibliographic entries

- **[WMM2025-TR]** Chulliat, A., Brown, W., Nair, M., Gomez Perez, N., Young,
  L.-Y., Watson, C., Boneh, N., Beggan, C., Meyer, B. & Paniccia, M. (2025).
  *The US/UK World Magnetic Model for 2025–2030: Technical Report*. NOAA
  National Centers for Environmental Information.
  <https://doi.org/10.25923/prbc-s316> — §1.2, pp. 12–15; bibliography p. 107.
- **[Bowring 1976]** Bowring, B. R. (1976). Transformation from spatial to
  geographical coordinates. *Survey Review*, 23(181), 323–327.
  <https://doi.org/10.1179/sre.1976.23.181.323>.
- **[Vermeille 2002]** Vermeille, H. (2002). Direct transformation from
  geocentric coordinates to geodetic coordinates. *Journal of Geodesy*, 76,
  451–454. <https://doi.org/10.1007/s00190-002-0273-6>.
- **[H&M 1967]** Heiskanen, W. & Moritz, H. (1967). *Physical Geodesy*.
  San Francisco: W. H. Freeman and Company.
- **[Langel 1987]** Langel, R. A. (1987). The main field. In J. A. Jacobs
  (ed.), *Geomagnetism*, Academic Press, 249–512.
- **[A&S 1972]** Abramowitz, M. & Stegun, I. A. (1972). *Handbook of
  Mathematical Functions with Formulas, Graphs, and Mathematical Tables*.
  Washington, D.C.: U.S. Dept. of Commerce, National Bureau of Standards.
- **[G&R 1994]** Gradshteyn, I. S. & Ryzhik, I. M. (1994). *Table of Integrals,
  Series and Products* (5th ed.). San Diego: Academic Press.
- **[Beggan et al. 2026]** Beggan, C. D., Kloss, C., Grayver, A., Alken, P.,
  Balasis, G., Brown, W. et al. (2026). Evaluation of candidate models for the
  14th generation International Geomagnetic Reference Field.
  *Earth, Planets and Space*, 78, 126.
  <https://doi.org/10.1186/s40623-026-02382-2>.

Dataset, independent implementation and symbolic cross-check provenance
(NOAA NCEI WMM2025, IAGA IGRF-14, pygeomag 1.1.0 MIT, SymPy 1.14.0
BSD-3-Clause, SHA-256 digests, access dates and measured precision) is recorded
in [`tests/Vectors/README.md`](https://github.com/Al-Falaq/geomagnetic-kernel/blob/main/tests/Vectors/README.md)
and summarised in `README.md`.
