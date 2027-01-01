<?php

declare(strict_types=1);

namespace AlFalaq\GeomagneticKernel\Support;

use InvalidArgumentException;

/**
 * Finite-number guard shared by the kernel primitives.
 *
 * The kernel has no runtime dependency on al-falaq/al-falaq, so every invalid
 * input (non-finite values, wrong scalar types, out-of-range coordinates)
 * raises the SPL InvalidArgumentException consistently.
 */
final class Finite
{
    private function __construct() {}

    /**
     * Require a finite int or float and normalize it to float.
     *
     * @param mixed $value Candidate scalar.
     * @param string $name Field name for the error message.
     * @return float Validated finite value.
     */
    public static function float(mixed $value, string $name): float
    {
        if (is_bool($value) || (! is_int($value) && ! is_float($value))) {
            throw new InvalidArgumentException(sprintf(
                'Invalid %s: expected finite float, got %s.',
                $name,
                gettype($value),
            ));
        }

        $float = (float) $value;

        if (! is_finite($float)) {
            throw new InvalidArgumentException(sprintf(
                'Invalid %s: non-finite value rejected.',
                $name,
            ));
        }

        return $float;
    }

    /**
     * Require a strictly positive finite value.
     *
     * @param mixed $value Candidate scalar.
     * @param string $name Field name for the error message.
     * @return float Validated positive finite value.
     */
    public static function positive(mixed $value, string $name): float
    {
        $float = self::float($value, $name);

        if ($float <= 0.0) {
            throw new InvalidArgumentException(sprintf(
                'Invalid %s: expected a strictly positive finite value.',
                $name,
            ));
        }

        return $float;
    }

    /**
     * Require an integer greater than or equal to a documented minimum.
     *
     * @param mixed $value Candidate integer.
     * @param int $minimum Smallest accepted value.
     * @param string $name Field name for the error message.
     * @return int Validated integer.
     */
    public static function integerAtLeast(mixed $value, int $minimum, string $name): int
    {
        if (! is_int($value)) {
            throw new InvalidArgumentException(sprintf(
                'Invalid %s: expected integer, got %s.',
                $name,
                gettype($value),
            ));
        }

        if ($value < $minimum) {
            throw new InvalidArgumentException(sprintf(
                'Invalid %s: expected an integer at least %d.',
                $name,
                $minimum,
            ));
        }

        return $value;
    }
}
