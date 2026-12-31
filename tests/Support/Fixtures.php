<?php

declare(strict_types=1);

namespace AlFalaq\GeomagneticKernel\Tests\Support;

use AlFalaq\GeomagneticKernel\Harmonics\GaussCoefficients;
use AlFalaq\GeomagneticKernel\Harmonics\GaussTerm;
use RuntimeException;

/**
 * Loads the cited numerical fixtures under tests/Vectors/.
 *
 * These files are test-only evidence: no coefficient table or published vector
 * is shipped in src/ or read by runtime primitives.
 */
final class Fixtures
{
    /** Spherical-harmonic reference radius in km for the WMM2025 and IGRF-14 test fixtures. */
    public const REFERENCE_RADIUS_KM = 6371.2;

    /** Official WMM2025.COF terminator line (48 nines). */
    private const WMM2025_END_SENTINEL = '999999999999999999999999999999999999999999999999';

    private function __construct() {}

    /**
     * Load the pinned WMM2025 coefficient fixture and its secular-variation table.
     *
     * @return array{epoch: float, base: GaussCoefficients, secularVariation: GaussCoefficients}
     */
    public static function wmm2025Coefficients(): array
    {
        $lines = file(self::path('WMM2025.COF'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false || $lines === []) {
            throw new RuntimeException('Unable to read WMM2025.COF fixture.');
        }

        $header = preg_split('/\s+/', trim($lines[0]));
        if ($header === false || ! isset($header[0]) || ! is_numeric($header[0])) {
            throw new RuntimeException('Malformed WMM2025.COF header.');
        }

        $epoch = (float) $header[0];
        $base = [];
        $secularVariation = [];

        foreach (array_slice($lines, 1) as $line) {
            $parts = preg_split('/\s+/', trim($line));
            if ($parts === false || $parts === []) {
                continue;
            }
            if ($parts[0] === self::WMM2025_END_SENTINEL) {
                break;
            }
            if (count($parts) < 6) {
                throw new RuntimeException('Malformed WMM2025.COF row.');
            }
            if (! ctype_digit($parts[0]) || ! ctype_digit($parts[1])) {
                throw new RuntimeException('Malformed WMM2025.COF degree/order.');
            }

            $base[] = new GaussTerm((int) $parts[0], (int) $parts[1], (float) $parts[2], (float) $parts[3]);
            $secularVariation[] = new GaussTerm((int) $parts[0], (int) $parts[1], (float) $parts[4], (float) $parts[5]);
        }

        if (count($base) !== 90) {
            throw new RuntimeException('Malformed WMM2025.COF fixture: expected 90 coefficient rows.');
        }

        return [
            'epoch' => $epoch,
            'base' => new GaussCoefficients($base),
            'secularVariation' => new GaussCoefficients($secularVariation),
        ];
    }

    /**
     * Load the 12 official WMM2025 test rows (date, height, lat, lon, X, Y, Z).
     *
     * @return list<array{epoch: float, heightKm: float, latitudeDegrees: float, longitudeDegrees: float, northNt: float, eastNt: float, downNt: float}>
     */
    public static function wmm2025TestVectors(): array
    {
        $lines = file(self::path('WMM2025_TEST_VALUES.txt'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            throw new RuntimeException('Unable to read WMM2025_TEST_VALUES.txt fixture.');
        }

        $vectors = [];
        foreach ($lines as $line) {
            if (str_starts_with(ltrim($line), '#') || trim($line) === '') {
                continue;
            }

            $parts = preg_split('/\s+/', trim($line));
            if ($parts === false || count($parts) < 7) {
                throw new RuntimeException('Malformed WMM2025 test-vector row.');
            }

            $vectors[] = [
                'epoch' => (float) $parts[0],
                'heightKm' => (float) $parts[1],
                'latitudeDegrees' => (float) $parts[2],
                'longitudeDegrees' => (float) $parts[3],
                'northNt' => (float) $parts[4],
                'eastNt' => (float) $parts[5],
                'downNt' => (float) $parts[6],
            ];
        }

        return $vectors;
    }

    /**
     * Build IGRF-14 coefficients for an exact epoch column of the pinned coefficient fixture.
     *
     * @param float $epoch Exact decimal year present in IGRF14_COEFFS.txt.
     * @return GaussCoefficients Caller-supplied coefficients for kernel input.
     */
    public static function igrf14CoefficientsForEpoch(float $epoch): GaussCoefficients
    {
        $lines = file(self::path('IGRF14_COEFFS.txt'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false || $lines === []) {
            throw new RuntimeException('Unable to read IGRF14_COEFFS.txt fixture.');
        }

        $yearIndex = null;
        $start = null;
        foreach ($lines as $index => $line) {
            if (! str_starts_with($line, 'c/s')) {
                continue;
            }

            $yearParts = preg_split('/\s+/', trim($lines[$index + 1] ?? ''));
            if ($yearParts === false || count($yearParts) < 5) {
                throw new RuntimeException('Malformed IGRF-14 year header.');
            }

            $years = array_map(
                static fn(string $part): float => (float) $part,
                array_slice($yearParts, 3, -1),
            );
            foreach ($years as $candidate => $year) {
                if (abs($year - $epoch) < 1.0e-6) {
                    $yearIndex = $candidate;
                    break;
                }
            }

            $start = $index + 2;
            break;
        }

        if ($yearIndex === null || $start === null) {
            throw new RuntimeException(sprintf('IGRF-14 epoch %.4f not found in fixture.', $epoch));
        }

        /** @var array<int, array<int, float>> $g */
        $g = [];
        /** @var array<int, array<int, float>> $h */
        $h = [];

        foreach (array_slice($lines, $start) as $line) {
            $parts = preg_split('/\s+/', trim($line));
            if ($parts === false || count($parts) < 4) {
                continue;
            }

            $kind = $parts[0];
            $degree = (int) $parts[1];
            $order = (int) $parts[2];
            $value = (float) $parts[3 + $yearIndex];

            if ($kind === 'g') {
                $g[$degree][$order] = $value;
            } elseif ($kind === 'h') {
                $h[$degree][$order] = $value;
            }
        }

        $terms = [];
        foreach ($g as $degree => $orders) {
            foreach ($orders as $order => $value) {
                $terms[] = new GaussTerm($degree, $order, $value, $h[$degree][$order] ?? 0.0);
            }
        }

        return new GaussCoefficients($terms);
    }

    /**
     * Load the 16 official IGRF-14 test rows (date, height, lat, lon, X, Y, Z).
     *
     * @return list<array{epoch: float, heightKm: float, latitudeDegrees: float, longitudeDegrees: float, northNt: float, eastNt: float, downNt: float}>
     */
    public static function igrf14TestVectors(): array
    {
        $lines = file(self::path('IGRF14_TEST_VALUES.txt'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            throw new RuntimeException('Unable to read IGRF14_TEST_VALUES.txt fixture.');
        }

        $vectors = [];
        foreach ($lines as $line) {
            if (str_starts_with(ltrim($line), '#') || trim($line) === '') {
                continue;
            }

            $parts = preg_split('/\s+/', trim($line));
            if ($parts === false || count($parts) < 11) {
                throw new RuntimeException('Malformed IGRF-14 test-vector row.');
            }

            $vectors[] = [
                'epoch' => (float) $parts[0],
                'heightKm' => (float) $parts[1],
                'latitudeDegrees' => (float) $parts[2],
                'longitudeDegrees' => (float) $parts[3],
                'northNt' => (float) $parts[8],
                'eastNt' => (float) $parts[9],
                'downNt' => (float) $parts[10],
            ];
        }

        return $vectors;
    }

    /**
     * Load independent WMM2025 vectors generated with pygeomag 1.1.0.
     *
     * @return list<array{epoch: float, heightKm: float, latitudeDegrees: float, longitudeDegrees: float, northNt: float, eastNt: float, downNt: float}>
     */
    public static function independentWmm2025Vectors(): array
    {
        $lines = file(self::path('INDEPENDENT_WMM2025_VECTORS.csv'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false || $lines === []) {
            throw new RuntimeException('Unable to read INDEPENDENT_WMM2025_VECTORS.csv fixture.');
        }

        $vectors = [];
        foreach (array_slice($lines, 1) as $line) {
            $parts = explode(',', trim($line));
            if (count($parts) < 7) {
                throw new RuntimeException('Malformed independent WMM2025 vector row.');
            }

            $vectors[] = [
                'epoch' => (float) $parts[0],
                'heightKm' => (float) $parts[1],
                'latitudeDegrees' => (float) $parts[2],
                'longitudeDegrees' => (float) $parts[3],
                'northNt' => (float) $parts[4],
                'eastNt' => (float) $parts[5],
                'downNt' => (float) $parts[6],
            ];
        }

        return $vectors;
    }

    /**
     * Load the independently computed Schmidt Legendre basis fixture.
     *
     * @return list<array{latitudeDegrees: float, degree: int, order: int, p: float, dp: float}>
     */
    public static function schmidtLegendreRows(): array
    {
        $raw = file_get_contents(self::path('schmidt_legendre.json'));
        if ($raw === false) {
            throw new RuntimeException('Unable to read schmidt_legendre.json fixture.');
        }

        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($decoded) || ! isset($decoded['rows']) || ! is_array($decoded['rows'])) {
            throw new RuntimeException('Malformed schmidt_legendre.json fixture.');
        }

        $rows = [];
        foreach ($decoded['rows'] as $row) {
            if (! is_array($row)) {
                throw new RuntimeException('Malformed Schmidt row.');
            }

            $lat = $row['latitude_degrees'] ?? null;
            $degree = $row['degree'] ?? null;
            $order = $row['order'] ?? null;
            $p = $row['p'] ?? null;
            $dp = $row['dp'] ?? null;

            if (
                (! is_int($lat) && ! is_float($lat))
                || ! is_int($degree)
                || ! is_int($order)
                || (! is_int($p) && ! is_float($p))
                || (! is_int($dp) && ! is_float($dp))
            ) {
                throw new RuntimeException('Malformed Schmidt fixture value.');
            }

            $rows[] = [
                'latitudeDegrees' => (float) $lat,
                'degree' => $degree,
                'order' => $order,
                'p' => (float) $p,
                'dp' => (float) $dp,
            ];
        }

        return $rows;
    }

    /**
     * Absolute path to a fixture file.
     *
     * @param string $name Fixture filename.
     * @return string Absolute path under tests/Vectors.
     */
    private static function path(string $name): string
    {
        return __DIR__ . '/../Vectors/' . $name;
    }
}
