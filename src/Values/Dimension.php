<?php

declare(strict_types=1);

namespace CN\PCSS\Values;

use CN\PCSS\Exceptions\InvalidValueException;
use Stringable;

/**
 * A number with its unit: a distance, a percentage, a time, an angle... It is
 * immutable: every operation returns a new one.
 *
 *     Dimension::px(24)->toRem();   // 1.5rem
 */
final readonly class Dimension implements Stringable
{
    /** Units that convert into one another, with their size in the first unit of each group. */
    private const GROUPS = [
        'length' => ['px' => 1, 'in' => 96, 'cm' => 96 / 2.54, 'mm' => 96 / 25.4, 'q' => 96 / 101.6, 'pt' => 96 / 72, 'pc' => 16],
        'angle' => ['deg' => 1, 'grad' => 0.9, 'rad' => 180 / M_PI, 'turn' => 360],
        'time' => ['ms' => 1, 's' => 1000],
        'frequency' => ['hz' => 1, 'khz' => 1000],
        'resolution' => ['dppx' => 1, 'x' => 1, 'dpi' => 1 / 96, 'dpcm' => 2.54 / 96],
    ];

    private function __construct(
        public float $number,
        public string $unit,
    ) {
    }

    /** @param string $unit A CSS unit, "%" for a percentage, or "" for a plain number. */
    public static function of(int|float $number, string $unit = ''): self
    {
        if (preg_match('/^(?:[a-z]++|%)?$/i', $unit) !== 1) {
            throw new InvalidValueException("Invalid CSS unit: {$unit}");
        }

        return new self($number, strtolower($unit));
    }

    public static function px(int|float $number): self
    {
        return new self($number, 'px');
    }

    public static function rem(int|float $number): self
    {
        return new self($number, 'rem');
    }

    public static function em(int|float $number): self
    {
        return new self($number, 'em');
    }

    public static function percent(int|float $number): self
    {
        return new self($number, '%');
    }

    public static function vw(int|float $number): self
    {
        return new self($number, 'vw');
    }

    public static function vh(int|float $number): self
    {
        return new self($number, 'vh');
    }

    /** @throws InvalidValueException */
    public static function parse(string $css): self
    {
        return self::tryParse($css) ?? throw new InvalidValueException("Invalid CSS measure: {$css}");
    }

    public static function tryParse(string $css): ?self
    {
        if (preg_match('/^([+-]?(?:\d*+\.\d++|\d++)(?:e[+-]?\d++)?)([a-z]++|%)?$/i', trim($css), $match) !== 1) {
            return null;
        }

        return new self((float) $match[1], strtolower($match[2] ?? ''));
    }

    /** Add a number, in the same unit, or a measure that converts into it. */
    public function add(self|int|float $other): self
    {
        return new self($this->number + $this->amountOf($other), $this->unit);
    }

    public function subtract(self|int|float $other): self
    {
        return new self($this->number - $this->amountOf($other), $this->unit);
    }

    public function multiply(int|float $factor): self
    {
        return new self($this->number * $factor, $this->unit);
    }

    public function divide(int|float $divisor): self
    {
        if ((float) $divisor === 0.0) {
            throw new InvalidValueException('Cannot divide a measure by zero.');
        }

        return new self($this->number / $divisor, $this->unit);
    }

    /**
     * An absolute length in rem.
     *
     * @param int|float $rootFontSize The font size of the page, in pixels.
     */
    public function toRem(int|float $rootFontSize = 16): self
    {
        if ($this->unit === 'rem') {
            return $this;
        }

        if ($rootFontSize <= 0) {
            throw new InvalidValueException('The root font size must be positive.');
        }

        return new self($this->convertTo('px')->number / $rootFontSize, 'rem');
    }

    /** @param int|float $fontSize The pixels of 1rem, or of 1em where the measure is used. */
    public function toPx(int|float $fontSize = 16): self
    {
        return $this->unit === 'rem' || $this->unit === 'em'
            ? new self($this->number * $fontSize, 'px')
            : $this->convertTo('px');
    }

    /**
     * Convert between units of a fixed ratio, such as cm and px, or s and ms.
     *
     * @throws InvalidValueException If the units do not convert into each other.
     */
    public function convertTo(string $unit): self
    {
        $unit = strtolower($unit);

        if ($unit === $this->unit) {
            return $this;
        }

        foreach (self::GROUPS as $units) {
            if (isset($units[$this->unit], $units[$unit])) {
                return new self($this->number * $units[$this->unit] / $units[$unit], $unit);
            }
        }

        throw new InvalidValueException("Cannot convert {$this} into \"{$unit}\".");
    }

    /** Whether both are written the same way. */
    public function equals(self $other): bool
    {
        return (string) $this === (string) $other;
    }

    public function __toString(): string
    {
        return Number::format($this->number) . $this->unit;
    }

    private function amountOf(self|int|float $other): float
    {
        return $other instanceof self ? $other->convertTo($this->unit)->number : $other;
    }
}
