<?php

declare(strict_types=1);

namespace CN\PCSS\Values;

/**
 * Reads the sRGB notations of CSS: hexadecimal, names, rgb(), hsl() and hwb().
 */
final class ColorParser
{
    private const NUMBER = '[+-]?(?:\d*+\.\d++|\d++)(?:e[+-]?\d++)?';

    /** Null if the text is not one of these notations, or uses var() or calc(). */
    public function parse(string $css): ?Color
    {
        $css = trim($css);
        $name = strtolower($css);

        if ($name === 'transparent' || NamedColors::hex($name) !== null) {
            return Color::named($name);
        }

        if (preg_match('/^#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $css) === 1) {
            return Color::hex($css)->writtenAs($css);
        }

        if (preg_match('/^(rgba?|hsla?|hwb)\((.*)\)$/is', $css, $match) !== 1) {
            return null;
        }

        $channels = $this->channels($match[2]);

        if ($channels === null) {
            return null;
        }

        $color = match (rtrim(strtolower($match[1]), 'a')) {
            'rgb' => $this->rgb(...$channels),
            'hsl' => $this->hsl(...$channels),
            default => $this->hwb(...$channels),
        };

        return $color?->writtenAs($css);
    }

    /**
     * Both syntaxes: "r, g, b, a" and "r g b / a".
     *
     * @return array{string, string, string, string}|null The channels and the opacity.
     */
    private function channels(string $arguments): ?array
    {
        $arguments = trim($arguments);

        if (str_contains($arguments, ',')) {
            $parts = array_map(trim(...), explode(',', $arguments));
        } elseif (preg_match('~^([^\s/]++)\s++([^\s/]++)\s++([^\s/]++)(?:\s*+/\s*+([^\s/]++))?$~', $arguments, $match) === 1) {
            $parts = array_slice($match, 1);
        } else {
            return null;
        }

        if (count($parts) < 3 || count($parts) > 4) {
            return null;
        }

        return [$parts[0], $parts[1], $parts[2], $parts[3] ?? '1'];
    }

    private function rgb(string $red, string $green, string $blue, string $alpha): ?Color
    {
        $r = $this->amount($red, 255);
        $g = $this->amount($green, 255);
        $b = $this->amount($blue, 255);
        $a = $this->amount($alpha, 1);

        return $r === null || $g === null || $b === null || $a === null ? null : Color::rgb($r, $g, $b, $a);
    }

    private function hsl(string $hue, string $saturation, string $lightness, string $alpha): ?Color
    {
        $h = $this->hue($hue);
        $s = $this->amount($saturation, 100);
        $l = $this->amount($lightness, 100);
        $a = $this->amount($alpha, 1);

        return $h === null || $s === null || $l === null || $a === null ? null : Color::hsl($h, $s, $l, $a);
    }

    private function hwb(string $hue, string $whiteness, string $blackness, string $alpha): ?Color
    {
        $h = $this->hue($hue);
        $w = $this->amount($whiteness, 100);
        $b = $this->amount($blackness, 100);
        $a = $this->amount($alpha, 1);

        return $h === null || $w === null || $b === null || $a === null ? null : Color::hwb($h, $w, $b, $a);
    }

    /** A number, or a percentage of $full. */
    private function amount(string $text, float $full): ?float
    {
        if (strcasecmp($text, 'none') === 0) {
            return 0.0;
        }

        if (preg_match('/^(' . self::NUMBER . ')(%?)$/i', $text, $match) !== 1) {
            return null;
        }

        return $match[2] === '%' ? (float) $match[1] * $full / 100 : (float) $match[1];
    }

    /** Degrees from a number or an angle. */
    private function hue(string $text): ?float
    {
        if (strcasecmp($text, 'none') === 0) {
            return 0.0;
        }

        if (preg_match('/^(' . self::NUMBER . ')(deg|grad|rad|turn)?$/i', $text, $match) !== 1) {
            return null;
        }

        return (float) $match[1] * match (strtolower($match[2] ?? '')) {
            'grad' => 0.9,
            'rad' => 180 / M_PI,
            'turn' => 360.0,
            default => 1.0,
        };
    }
}
