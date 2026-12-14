<?php

declare(strict_types=1);

namespace CN\PCSS\Core;

use Closure;
use CN\PCSS\Exceptions\InvalidValueException;
use CN\PCSS\Parser\Tokens;
use CN\PCSS\Values\Color;
use CN\PCSS\Values\Dimension;
use CN\PCSS\Values\Value;
use Stringable;

/**
 * A property and its value, such as "color: red !important".
 */
final class DECLARATION extends NODE
{
    /** Properties where a word such as "tan" or "gold" is a color. */
    private const PROPERTIES_WITH_NAMED_COLORS = '/^(?:--|(?:-(?:webkit|moz|ms|o)-)?(?:(?:[a-z-]*-)?color|'
        . 'background(?:-image)?|border(?:-(?:top|right|bottom|left|block|inline)(?:-(?:start|end))?)?|outline|'
        . 'border-image(?:-source)?|mask(?:-image)?|list-style-image|box-shadow|text-shadow|column-rule|text-decoration|text-emphasis|text-stroke|fill|stroke|filter|'
        . 'backdrop-filter)$)/i';

    private readonly string $property;
    private Value $value;
    private bool $important = false;

    /**
     * @param string|int|float|Stringable|array<string|int|float|Stringable> $value A value such as
     *        "1px solid red", a Color, a Dimension, or parts to be separated by spaces.
     * @param ?bool $important Null takes it from a trailing "!important" in the value.
     * @throws InvalidValueException
     */
    public function __construct(string $property, string|int|float|Stringable|array $value, ?bool $important = null)
    {
        if (!Tokens::isIdentifier($property)) {
            throw new InvalidValueException("Invalid CSS property name: {$property}");
        }

        $this->property = $property;
        $this->setValue($value);
        $this->important = $important ?? $this->important;
    }

    /** The name in the form used to compare it: lowercase, except for custom properties. */
    public static function normalizeProperty(string $property): string
    {
        return str_starts_with($property, '--') ? $property : strtolower($property);
    }

    public function getProperty(): string
    {
        return $this->property;
    }

    public function isNamed(string $property): bool
    {
        return self::normalizeProperty($this->property) === self::normalizeProperty($property);
    }

    public function getValue(): Value
    {
        return $this->value;
    }

    /**
     * @param string|int|float|Stringable|array<string|int|float|Stringable> $value A value ending
     *        with "!important" also makes the declaration important.
     * @throws InvalidValueException
     */
    public function setValue(string|int|float|Stringable|array $value): static
    {
        $important = $this->important;

        if (is_string($value) && preg_match('/^(.*?)\s*!\s*important\s*$/is', $value, $match) === 1) {
            $value = $match[1];
            $important = true;
        }

        $this->value = Value::from($value, str_starts_with($this->property, '--'));
        $this->important = $important;

        return $this;
    }

    public function isImportant(): bool
    {
        return $this->important;
    }

    public function setImportant(bool $important = true): static
    {
        $this->important = $important;

        return $this;
    }

    /** @return list<Color> */
    public function colors(): array
    {
        return $this->holdsValues() ? $this->value->colors($this->acceptsNamedColors()) : [];
    }

    /** @return list<Dimension> */
    public function dimensions(): array
    {
        return $this->holdsValues() ? $this->value->dimensions() : [];
    }

    /** @param Closure(Color): (Color|string) $callback */
    public function mapColors(Closure $callback): static
    {
        if ($this->holdsValues()) {
            $this->value = $this->value->mapColors($callback, $this->acceptsNamedColors());
        }

        return $this;
    }

    public function replaceColor(Color|string $search, Color|string $replacement): static
    {
        $search = Color::from($search);
        $replacement = Color::from($replacement);

        return $this->mapColors(static fn (Color $color) => $color->replace($search, $replacement));
    }

    /** @param Closure(Dimension): (Dimension|string) $callback */
    public function mapDimensions(Closure $callback): static
    {
        if ($this->holdsValues()) {
            $this->value = $this->value->mapDimensions($callback);
        }

        return $this;
    }

    /** The codes of "unicode-range" look like numbers with units, but are not. */
    private function holdsValues(): bool
    {
        return strcasecmp($this->property, 'unicode-range') !== 0;
    }

    private function acceptsNamedColors(): bool
    {
        return preg_match(self::PROPERTIES_WITH_NAMED_COLORS, $this->property) === 1;
    }
}
