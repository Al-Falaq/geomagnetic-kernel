# Numerical fixtures

These files are **test-only evidence** for `tests/GeodesyTest.php` and
`tests/HarmonicsTest.php`. Nothing under `src/` reads them, bundles them or
contains their coefficient values; the kernel runtime accepts caller-supplied
coefficients only.

All files were accessed or generated on **2026-12-31**. SHA-256 digests below
were computed from the checked-in bytes.

| Fixture file | SHA-256 |
|---|---|
| `WMM2025.COF` | `dfa8597825af4e0b87ff4198a5b4fb661b3c49f4cd090cd0164e0259b075582f` |
| `WMM2025_TEST_VALUES.txt` | `ae289c94e2200e4deeae2dfdedf543a8a0e93096512b30d6a754199731f570d0` |
| `IGRF14_COEFFS.txt` | `8f8d88403028fc4ee92c4f38d97b46e0a87e2cfc496045b43c9e26c1d6b0903c` |
| `IGRF14_TEST_VALUES.txt` | `565ac8603655e8bc13a0d24abbb4227ec135684f55609560db980fcb68c0d6cc` |
| `INDEPENDENT_WMM2025_VECTORS.csv` | `7cca8746aa04c6da98b48f18dfd7764e20b4c032da64f81de5ce7b3c3d5a1c69` |
| `schmidt_legendre.json` | `912a38dfc08de82fc59c2b9781e1bf998f30444344135e447e272d99ff4d7905` |

## Official WMM2025 fixtures

- **Publisher:** NOAA National Centers for Environmental Information (NCEI),
  World Magnetic Model 2025 (header `2025.0 WMM-2025 11/13/2024`, degree/order
  12, 90 coefficient rows).
- **`WMM2025_TEST_VALUES.txt` source:** NCEI WMM2025 test-values table,
  <https://www.ncei.noaa.gov/sites/default/files/2025-02/WMM2025_TEST_VALUES.txt>
  (accessed 2026-12-31; re-fetch SHA-256 matched). The table has 12 data rows
  covering epochs 2025.0 and 2027.5, heights 0 km and 100 km HAE, and three
  geodetic locations (80°N 0°E, 0°N 120°E, 80°S 240°E). Published precision is
  0.1 nT for `X`, `Y`, `Z`, `H`, `F` and 0.01° for angles. The test uses
  columns `X`/`Y`/`Z` as north/east/down. NOAA publishes two test longitudes as
  240°; the test normalizes them to −120° because the kernel `GeodeticPoint`
  contract uses `[-180, 180]`.
- **`WMM2025.COF` source:** the direct NCEI URL
  <https://www.ncei.noaa.gov/sites/default/files/2025-02/WMM2025.COF> returned
  HTTP 404 on 2026-12-31. The checked-in file has the official WMM2025 header
  and matches byte-for-byte with the independently hosted copies at:
  - AVSLab/Basilisk commit `2b1127967e72c1126b6d7d1bb0324e077f65b25e`, path
    `supportData/MagneticField/WMM2025.COF`:
    <https://raw.githubusercontent.com/AVSLab/basilisk/2b1127967e72c1126b6d7d1bb0324e077f65b25e/supportData/MagneticField/WMM2025.COF>;
  - Tronald/CoordinateSharp commit `38a5a2d00e219ae0abbc015763000816fbd0fe8b`,
    path `CoordinateSharp.Magnetic/Documents/2025/WMM2025.COF`:
    <https://raw.githubusercontent.com/Tronald/CoordinateSharp/38a5a2d00e219ae0abbc015763000816fbd0fe8b/CoordinateSharp.Magnetic/Documents/2025/WMM2025.COF>;
  - the `WMM_2025.COF` / `WMM.COF` files bundled with pygeomag 1.1.0.

  All four copies share SHA-256
  `dfa8597825af4e0b87ff4198a5b4fb661b3c49f4cd090cd0164e0259b075582f`. It is
  used only as a test input to derive caller-supplied coefficient tables; the
  kernel itself ships no coefficients.
- **Measured agreement:** maximum absolute component difference between the
  kernel and the 12 published WMM2025 test rows is **0.048682587905205 nT**.
  The test tolerance is **0.051 nT**, covering the published 0.1 nT rounding
  (half-unit 0.05 nT) plus floating-point slack.
- **Licence/notice:** the NCEI WMM product page states that WMM source code is
  in the public domain and not under copyright, with the standard U.S.
  Government material notice request. See
  <https://www.ncei.noaa.gov/products/world-magnetic-model>. These fixture
  files are retained for numerical verification and attribution only.

## Official IGRF-14 fixtures

- **Publisher:** International Association of Geomagnetism and Aeronomy (IAGA)
  Working Group V-MOD, distributed through the NOAA NCEI Vmod portal.
- **`IGRF14_COEFFS.txt` source:**
  <https://www.ngdc.noaa.gov/IAGA/vmod/coeffs/igrf14coeffs.txt> (accessed
  2026-12-31; re-fetch SHA-256 matched). It contains degree 1–13 Schmidt
  semi-normalised main-field coefficients for epochs 1900–2025 in columns and
  the 2025–2030 secular-variation column. The test reads the exact columns for
  the test-row epochs and derives no coefficients of its own.
- **`IGRF14_TEST_VALUES.txt` source:**
  <https://www.ngdc.noaa.gov/IAGA/vmod/IGRF14_TEST_VALUES.txt> (accessed
  2026-12-31; re-fetch SHA-256 matched). This is the IAGA IGRF-14 test-values
  table: 16 rows (4 locations × epochs 1900.0, 1980.0, 2020.0, 2025.0) at
  heights 0, 1, 2 and 5 km HAE. Published precision is 0.1 nT for `H`, `F`,
  `X`, `Y`, `Z` and 0.001° for angles. The test uses columns `X`/`Y`/`Z` as
  north/east/down.
- **Measured agreement:** maximum absolute component difference between the
  kernel and the 16 published IGRF-14 test rows is **0.047884404448268 nT**.
  The test tolerance is **0.051 nT**, covering the published 0.1 nT rounding
  plus floating-point slack.
- **Attribution:** IAGA Division V Working Group V-MOD, IGRF-14. Retained for
  numerical verification only.

## Independent WMM2025 implementation cross-check

- **Source:** pygeomag **1.1.0** (MIT), <https://pypi.org/project/pygeomag/1.1.0/>
  and <https://github.com/boxpet/pygeomag>, accessed 2026-12-31. Evaluated with
  its bundled `WMM_2025.COF` (same SHA-256 as the official fixture) via
  `GeoMag(coefficients_file=...).calculate(glat, glon, alt, time)`, which
  returns geodetic `X`, `Y`, `Z` in nT.
- **`INDEPENDENT_WMM2025_VECTORS.csv`:** programmatically generated table of 9
  vectors on 2026-12-31, exported to 12 fractional digits. It covers a
  fractional epoch (2026.25), exact north and south poles, near-pole (89.999°),
  high altitude (500 km), negative height (−1.5 km), antimeridian (180°) and
  equator (0°, 0°). Columns are epoch decimal year, height km HAE, geodetic
  latitude/longitude degrees, and north/east/down nT.
- **Measured agreement:** maximum absolute component difference between the
  kernel and pygeomag is **1.0985895642079e-6 nT** across the nine vectors. The
  test tolerance is **1e-5 nT**.

## Independent Schmidt basis fixture

- **Source:** `schmidt_legendre.json`, generated on 2026-12-31 with SymPy
  **1.14.0** (BSD-3-Clause, <https://sympy.org>) using explicit factorial
  Schmidt semi-normalization `sqrt((2 - delta_{m0}) * (n - m)! / (n + m)!)`
  (factor 1 when `m = 0`) applied to
  unnormalized associated Legendre functions with the Condon–Shortley phase
  removed, evaluated symbolically at 60 decimal digits.
- **Coverage:** all degree/order pairs with `0 <= m <= n <= 13` (105 pairs,
  including `m = 0`, `n = m` and degree 13) at geocentric latitudes
  `[0, 30, 45, 80, -45, -80]` degrees (630 rows). Each row stores `p = P_n^m`
  and `dp = dP_n^m/dtheta` for geocentric colatitude `theta`, rounded to
  double precision.
- **Measured agreement:** maximum absolute difference between the kernel and
  the 60-digit fixture is **2.3592239273284576e-15** for `P_n^m` and
  **1.8207657603852567e-14** for `dP_n^m/dtheta`. The test tolerance is
  **1e-12**.
