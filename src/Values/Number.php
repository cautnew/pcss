<?php

declare(strict_types=1);

namespace CN\PCSS\Values;

use CN\PCSS\Exceptions\InvalidValueException;

/**
 * How numbers are written in CSS.
 */
final class Number
{
    /** Up to 5 decimal places, without trailing zeros or exponents: 16, 0.875, -2.5. */
    public static function format(float $number): string
    {
        if (!is_finite($number)) {
            throw new InvalidValueException('A CSS number must be finite.');
        }

        $formatted = rtrim(rtrim(number_format($number, 5, '.', ''), '0'), '.');

        return $formatted === '-0' ? '0' : $formatted;
    }
}
