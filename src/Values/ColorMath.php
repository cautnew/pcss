<?php

declare(strict_types=1);

namespace CN\PCSS\Values;

/**
 * Conversions between the notations of CSS Color Module Level 4 that stay within
 * sRGB. Channels go from 0 to 255, hues are degrees, and saturation, lightness,
 * whiteness and blackness are percentages.
 */
final class ColorMath
{
    /** @return array{float, float, float} Hue, saturation and lightness. */
    public static function rgbToHsl(float $red, float $green, float $blue): array
    {
        $r = $red / 255;
        $g = $green / 255;
        $b = $blue / 255;
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $lightness = ($max + $min) / 2;
        $delta = $max - $min;

        if ($delta === 0.0) {
            return [0.0, 0.0, $lightness * 100];
        }

        $hue = 60 * match ($max) {
            $r => fmod(($g - $b) / $delta, 6),
            $g => ($b - $r) / $delta + 2,
            default => ($r - $g) / $delta + 4,
        };
        $saturation = $delta / (1 - abs(2 * $lightness - 1));

        return [$hue < 0 ? $hue + 360 : $hue, min(1.0, $saturation) * 100, $lightness * 100];
    }

    /** @return array{float, float, float} Red, green and blue. */
    public static function hslToRgb(float $hue, float $saturation, float $lightness): array
    {
        $hue = fmod(fmod($hue, 360) + 360, 360);
        $l = $lightness / 100;
        $amplitude = $saturation / 100 * min($l, 1 - $l);

        $channel = static function (int $offset) use ($hue, $l, $amplitude): float {
            $k = fmod($offset + $hue / 30, 12);

            return 255 * ($l - $amplitude * max(-1, min($k - 3, 9 - $k, 1)));
        };

        return [$channel(0), $channel(8), $channel(4)];
    }

    /** @return array{float, float, float} Red, green and blue. */
    public static function hwbToRgb(float $hue, float $whiteness, float $blackness): array
    {
        $white = $whiteness / 100;
        $black = $blackness / 100;

        if ($white + $black >= 1) {
            $gray = 255 * $white / ($white + $black);

            return [$gray, $gray, $gray];
        }

        [$red, $green, $blue] = self::hslToRgb($hue, 100, 50);
        $scale = 1 - $white - $black;

        return [$red * $scale + $white * 255, $green * $scale + $white * 255, $blue * $scale + $white * 255];
    }

    /** Relative luminance, as WCAG defines it: 0 for black, 1 for white. */
    public static function luminance(float $red, float $green, float $blue): float
    {
        $linear = static function (float $channel): float {
            $value = $channel / 255;

            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        };

        return 0.2126 * $linear($red) + 0.7152 * $linear($green) + 0.0722 * $linear($blue);
    }
}
