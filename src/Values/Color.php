<?php

declare(strict_types=1);

namespace CN\PCSS\Values;

use CN\PCSS\Exceptions\InvalidValueException;
use Stringable;

/**
 * An sRGB color. It is immutable: every change returns a new color, written in
 * the same notation, except for names, which become hexadecimal.
 *
 *     Color::hex('#0d6efd')->darken(10)->withAlpha(0.5);
 */
final readonly class Color implements Stringable
{
    private function __construct(
        public float $red,
        public float $green,
        public float $blue,
        public float $alpha,
        private ColorFormat $format,
        private ?string $source = null,
    ) {
    }

    /** Channels from 0 to 255 and opacity from 0 to 1; values outside are clamped. */
    public static function rgb(int|float $red, int|float $green, int|float $blue, int|float $alpha = 1): self
    {
        return self::create($red, $green, $blue, $alpha, ColorFormat::Rgb);
    }

    /** Hue in degrees, saturation and lightness in percent. */
    public static function hsl(int|float $hue, int|float $saturation, int|float $lightness, int|float $alpha = 1): self
    {
        [$red, $green, $blue] = ColorMath::hslToRgb($hue, self::clamp($saturation, 100), self::clamp($lightness, 100));

        return self::create($red, $green, $blue, $alpha, ColorFormat::Hsl);
    }

    /** Hue in degrees, whiteness and blackness in percent. */
    public static function hwb(int|float $hue, int|float $whiteness, int|float $blackness, int|float $alpha = 1): self
    {
        [$red, $green, $blue] = ColorMath::hwbToRgb($hue, self::clamp($whiteness, 100), self::clamp($blackness, 100));

        return self::create($red, $green, $blue, $alpha, ColorFormat::Hwb);
    }

    /** Such as "#06f", "#0d6efd" or "#0d6efd80"; the "#" is optional. */
    public static function hex(string $hex): self
    {
        $digits = str_starts_with($hex, '#') ? substr($hex, 1) : $hex;

        if (preg_match('/^(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $digits) !== 1) {
            throw new InvalidValueException("Invalid hexadecimal color: {$hex}");
        }

        if (strlen($digits) <= 4) {
            $digits = preg_replace('/./', '$0$0', $digits) ?? $digits;
        }

        $digits = str_pad($digits, 8, 'f');

        return self::create(
            (int) hexdec(substr($digits, 0, 2)),
            (int) hexdec(substr($digits, 2, 2)),
            (int) hexdec(substr($digits, 4, 2)),
            (int) hexdec(substr($digits, 6, 2)) / 255,
            ColorFormat::Hex,
        );
    }

    /** A CSS color name, such as "rebeccapurple" or "transparent". */
    public static function named(string $name): self
    {
        $name = strtolower($name);

        if ($name === 'transparent') {
            return new self(0, 0, 0, 0, ColorFormat::Named, $name);
        }

        $hex = NamedColors::hex($name) ?? throw new InvalidValueException("Unknown color name: {$name}");
        $color = self::hex($hex);

        return new self($color->red, $color->green, $color->blue, 1, ColorFormat::Named, $name);
    }

    /** @throws InvalidValueException */
    public static function parse(string $css): self
    {
        return self::tryParse($css) ?? throw new InvalidValueException("Invalid color: {$css}");
    }

    public static function tryParse(string $css): ?self
    {
        return (new ColorParser())->parse($css);
    }

    /** The color itself, or the one the text stands for. */
    public static function from(self|string $color): self
    {
        return $color instanceof self ? $color : self::parse($color);
    }

    /** Without the opacity it is "#rrggbb", otherwise "#rrggbbaa". */
    public function toHex(): string
    {
        $channels = [$this->red, $this->green, $this->blue];

        if ($this->alpha < 1) {
            $channels[] = $this->alpha * 255;
        }

        return '#' . implode('', array_map(static fn (float $channel) => sprintf('%02x', (int) round($channel)), $channels));
    }

    public function toRgb(): string
    {
        $channels = implode(', ', [round($this->red), round($this->green), round($this->blue)]);

        return $this->alpha < 1
            ? "rgba({$channels}, " . Number::format($this->alpha) . ')'
            : "rgb({$channels})";
    }

    public function toHsl(): string
    {
        [$hue, $saturation, $lightness] = $this->hslValues();
        $values = self::decimal($hue) . ', ' . self::decimal($saturation) . '%, ' . self::decimal($lightness) . '%';

        return $this->alpha < 1
            ? "hsla({$values}, " . Number::format($this->alpha) . ')'
            : "hsl({$values})";
    }

    public function toHwb(): string
    {
        [$hue, $whiteness, $blackness] = $this->hwbValues();
        $values = self::decimal($hue) . ' ' . self::decimal($whiteness) . '% ' . self::decimal($blackness) . '%';

        return $this->alpha < 1
            ? "hwb({$values} / " . Number::format($this->alpha) . ')'
            : "hwb({$values})";
    }

    /** @return array{float, float, float} Hue in degrees, saturation and lightness in percent. */
    public function hslValues(): array
    {
        return ColorMath::rgbToHsl($this->red, $this->green, $this->blue);
    }

    /** Add percentage points of lightness, as Sass does. */
    public function lighten(int|float $amount): self
    {
        [$hue, $saturation, $lightness] = $this->hslValues();

        return $this->withHsl($hue, $saturation, $lightness + $amount);
    }

    public function darken(int|float $amount): self
    {
        return $this->lighten(-$amount);
    }

    public function saturate(int|float $amount): self
    {
        [$hue, $saturation, $lightness] = $this->hslValues();

        return $this->withHsl($hue, $saturation + $amount, $lightness);
    }

    public function desaturate(int|float $amount): self
    {
        return $this->saturate(-$amount);
    }

    public function grayscale(): self
    {
        return $this->desaturate(100);
    }

    /** Turn the hue around the color wheel. */
    public function rotate(int|float $degrees): self
    {
        [$hue, $saturation, $lightness] = $this->hslValues();

        return $this->withHsl($hue + $degrees, $saturation, $lightness);
    }

    public function withAlpha(int|float $alpha): self
    {
        return $this->with($this->red, $this->green, $this->blue, $alpha);
    }

    /**
     * Mix in sRGB, as CSS color-mix() does.
     *
     * @param int|float $weight How much of the other color: 0 to 1.
     */
    public function mix(self $other, int|float $weight = 0.5): self
    {
        $weight = self::clamp($weight, 1);
        $own = $this->alpha * (1 - $weight);
        $theirs = $other->alpha * $weight;
        $alpha = $own + $theirs;
        $blend = static fn (float $a, float $b) => $alpha > 0 ? ($a * $own + $b * $theirs) / $alpha : 0.0;

        return $this->with(
            $blend($this->red, $other->red),
            $blend($this->green, $other->green),
            $blend($this->blue, $other->blue),
            $alpha,
        );
    }

    /** Relative luminance, from 0 (black) to 1 (white). */
    public function luminance(): float
    {
        return ColorMath::luminance($this->red, $this->green, $this->blue);
    }

    /** The WCAG contrast ratio, from 1 to 21; 4.5 or more is readable text. */
    public function contrastRatio(self $other): float
    {
        $lighter = max($this->luminance(), $other->luminance());
        $darker = min($this->luminance(), $other->luminance());

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    /** Whether white text reads better on it than black text. */
    public function isDark(): bool
    {
        return $this->contrastRatio(self::named('white')) > $this->contrastRatio(self::named('black'));
    }

    /** Whether it is the same color, however it is written. */
    public function equals(self $other): bool
    {
        return $this->hasSameColor($other) && $this->hasSameAlpha($other);
    }

    /** Whether it is the color searched for. An opaque search matches it at any opacity. */
    public function matches(self $search): bool
    {
        return $this->hasSameColor($search) && ($search->alpha >= 1 || $this->hasSameAlpha($search));
    }

    /**
     * The replacement if this color matches the search, otherwise this color. A
     * translucent color matched by an opaque search keeps its opacity.
     */
    public function replace(self $search, self $replacement): self
    {
        if (!$this->matches($search)) {
            return $this;
        }

        if ($this->alpha >= 1 || $search->alpha < 1) {
            return $replacement;
        }

        return $this->with($replacement->red, $replacement->green, $replacement->blue, $this->alpha * $replacement->alpha);
    }

    /** @internal Keep the text the color was read from, so that it is written back as it was. */
    public function writtenAs(string $source): self
    {
        return new self($this->red, $this->green, $this->blue, $this->alpha, $this->format, $source);
    }

    public function __toString(): string
    {
        return $this->source ?? match ($this->format) {
            ColorFormat::Rgb => $this->toRgb(),
            ColorFormat::Hsl => $this->toHsl(),
            ColorFormat::Hwb => $this->toHwb(),
            ColorFormat::Hex, ColorFormat::Named => $this->toHex(),
        };
    }

    private static function create(float $red, float $green, float $blue, float $alpha, ColorFormat $format): self
    {
        return new self(
            self::clamp($red, 255),
            self::clamp($green, 255),
            self::clamp($blue, 255),
            self::clamp($alpha, 1),
            $format,
        );
    }

    private static function clamp(float $value, float $max): float
    {
        return max(0.0, min($max, $value));
    }

    private static function decimal(float $value): string
    {
        return Number::format(round($value, 2));
    }

    private function withHsl(float $hue, float $saturation, float $lightness): self
    {
        [$red, $green, $blue] = ColorMath::hslToRgb($hue, self::clamp($saturation, 100), self::clamp($lightness, 100));

        return $this->with($red, $green, $blue, $this->alpha);
    }

    private function with(float $red, float $green, float $blue, float $alpha): self
    {
        $format = $this->format === ColorFormat::Named ? ColorFormat::Hex : $this->format;

        return self::create($red, $green, $blue, $alpha, $format);
    }

    /**
     * Whether red, green and blue are the same. Rounded hsl() and hwb() values
     * drift a unit or two from the hexadecimal ones, so those are compared in
     * their own notation, at the precision they are usually written.
     */
    private function hasSameColor(self $other): bool
    {
        $formats = [$this->format, $other->format];

        return match (true) {
            in_array(ColorFormat::Hsl, $formats, true) => self::rounded($this->hslValues()) === self::rounded($other->hslValues()),
            in_array(ColorFormat::Hwb, $formats, true) => self::rounded($this->hwbValues()) === self::rounded($other->hwbValues()),
            default => round($this->red) === round($other->red)
                && round($this->green) === round($other->green)
                && round($this->blue) === round($other->blue),
        };
    }

    /**
     * @param array{float, float, float} $values A hue in degrees and two percentages.
     * @return array{int, int, int}
     */
    private static function rounded(array $values): array
    {
        return [(int) round($values[0]) % 360, (int) round($values[1]), (int) round($values[2])];
    }

    /** @return array{float, float, float} Hue in degrees, whiteness and blackness in percent. */
    private function hwbValues(): array
    {
        return [
            $this->hslValues()[0],
            min($this->red, $this->green, $this->blue) / 2.55,
            100 - max($this->red, $this->green, $this->blue) / 2.55,
        ];
    }

    private function hasSameAlpha(self $other): bool
    {
        return abs($this->alpha - $other->alpha) < 0.002;
    }
}
