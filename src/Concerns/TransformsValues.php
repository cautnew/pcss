<?php

declare(strict_types=1);

namespace CN\PCSS\Concerns;

use Closure;
use CN\PCSS\Core\DECLARATION;
use CN\PCSS\Values\Color;
use CN\PCSS\Values\Dimension;

/**
 * Reading and changing the colors and measures of every declaration inside a
 * block, including those in gradients, shadows, calc() and custom properties.
 */
trait TransformsValues
{
    /** @return list<Color> */
    public function colors(): array
    {
        return array_merge([], ...array_map(
            static fn (DECLARATION $declaration) => $declaration->colors(),
            $this->findDeclarations(),
        ));
    }

    /** @return list<Dimension> */
    public function dimensions(): array
    {
        return array_merge([], ...array_map(
            static fn (DECLARATION $declaration) => $declaration->dimensions(),
            $this->findDeclarations(),
        ));
    }

    /**
     * @param Closure(Color): (Color|string) $callback Return the color itself to keep it, or
     *        another color or any value, such as "var(--primary)".
     */
    public function mapColors(Closure $callback): static
    {
        foreach ($this->findDeclarations() as $declaration) {
            $declaration->mapColors($callback);
        }

        return $this;
    }

    /**
     * Replace a color wherever it is used, in any notation. An opaque color to
     * search for also matches it with transparency, which is kept.
     */
    public function replaceColor(Color|string $search, Color|string $replacement): static
    {
        $search = Color::from($search);
        $replacement = Color::from($replacement);

        return $this->mapColors(static fn (Color $color) => $color->replace($search, $replacement));
    }

    /**
     * @param Closure(Dimension): (Dimension|string) $callback Return the measure itself to keep it,
     *        or another one or any value, such as "var(--space)".
     */
    public function mapDimensions(Closure $callback): static
    {
        foreach ($this->findDeclarations() as $declaration) {
            $declaration->mapDimensions($callback);
        }

        return $this;
    }
}
