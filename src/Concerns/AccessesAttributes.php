<?php

declare(strict_types=1);

namespace CN\PCSS\Concerns;

use CN\PCSS\Core\BLOCK;
use CN\PCSS\Core\DECLARATION;
use CN\PCSS\Exceptions\InvalidValueException;
use CN\PCSS\Values\Color;
use CN\PCSS\Values\Dimension;
use LogicException;
use Stringable;

/**
 * Reading and changing the declarations of a block, with the method names that
 * PHTML uses for HTML attributes. Property names are not case sensitive, except
 * for custom properties (--name). Shorthands are not expanded: setting
 * "margin-top" does not read or change "margin".
 */
trait AccessesAttributes
{
    /**
     * Set a property, replacing its declarations. To keep a fallback, append a
     * second DECLARATION instead.
     *
     * @param string|int|float|Stringable|array<string|int|float|Stringable> $value A value such as
     *        "1px solid red", a Color, a Dimension, or parts to be separated by spaces.
     * @param ?bool $important Null keeps it as it is, unless the value ends with "!important".
     * @throws InvalidValueException
     * @throws LogicException If this block cannot hold declarations.
     */
    public function setAttribute(string $property, string|int|float|Stringable|array $value, ?bool $important = null): static
    {
        $declaration = new DECLARATION($property, $value, $important);
        $current = $this->winningDeclaration($property);

        if ($current === null) {
            $this->addDeclaration($declaration);

            return $this;
        }

        $current->setValue($declaration->getValue());

        if ($important !== null || $declaration->isImportant()) {
            $current->setImportant($declaration->isImportant());
        }

        foreach ($this->declarations($property) as $duplicate) {
            if ($duplicate !== $current) {
                $duplicate->remove();
            }
        }

        return $this;
    }

    /** The value that applies, without "!important", or null if the property is not declared. */
    public function getAttribute(string $property): ?string
    {
        $declaration = $this->winningDeclaration($property);

        return $declaration === null ? null : (string) $declaration->getValue();
    }

    /** @return array<string, string> The value that applies, by property name in lowercase. */
    public function getAttributes(): array
    {
        $attributes = [];

        foreach ($this->declarations() as $declaration) {
            $property = DECLARATION::normalizeProperty($declaration->getProperty());
            $attributes[$property] = (string) $this->getAttribute($property);
        }

        return $attributes;
    }

    public function hasAttribute(string $property): bool
    {
        return $this->declarations($property) !== [];
    }

    public function removeAttribute(string ...$properties): static
    {
        foreach ($properties as $property) {
            foreach ($this->declarations($property) as $declaration) {
                $declaration->remove();
            }
        }

        return $this;
    }

    /** The first color of a property, such as the "red" of "1px solid red". */
    public function color(string $property): ?Color
    {
        return $this->winningDeclaration($property)?->colors()[0] ?? null;
    }

    /** The first measure of a property, such as the "1px" of "1px solid red". */
    public function dimension(string $property): ?Dimension
    {
        return $this->winningDeclaration($property)?->dimensions()[0] ?? null;
    }

    /** Set here every declaration of another block. */
    protected function setAttributesFrom(BLOCK $source): void
    {
        foreach ($source->declarations() as $declaration) {
            $this->setAttribute(
                $declaration->getProperty(),
                $declaration->getValue(),
                $declaration->isImportant() ?: null,
            );
        }
    }

    /** The last "!important" declaration of a property, otherwise the last one. */
    private function winningDeclaration(string $property): ?DECLARATION
    {
        $winner = null;

        foreach ($this->declarations($property) as $declaration) {
            if ($winner === null || $declaration->isImportant() || !$winner->isImportant()) {
                $winner = $declaration;
            }
        }

        return $winner;
    }

    /** New declarations go after the others, and before nested rules. */
    private function addDeclaration(DECLARATION $declaration): void
    {
        $declarations = $this->declarations();
        $reference = $declarations === []
            ? $this->children()[0] ?? null
            : $declarations[array_key_last($declarations)]->nextSibling();

        $this->insertBefore($reference, $declaration);
    }
}
