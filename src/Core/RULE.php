<?php

declare(strict_types=1);

namespace CN\PCSS\Core;

use CN\PCSS\Exceptions\InvalidSelectorException;
use CN\PCSS\Query\Selector;
use LogicException;
use Stringable;

/**
 * A style rule, such as ".btn, .link { color: red }". It holds declarations and
 * may hold nested rules and at-rules.
 */
class RULE extends BLOCK
{
    /** @var list<string> */
    private array $selectors = [];

    /**
     * @param string|array<string> $selectors A selector, a comma separated list, or several of them.
     * @param array<string, string|int|float|Stringable|array<string|int|float|Stringable>> $declarations By property.
     * @throws InvalidSelectorException
     */
    public function __construct(string|array $selectors, array $declarations = [])
    {
        $this->setSelector($selectors);

        foreach ($declarations as $property => $value) {
            $this->setAttribute($property, $value);
        }
    }

    /** @return list<string> */
    public function getSelectors(): array
    {
        return $this->selectors;
    }

    /** The selectors as a comma separated list. */
    public function getSelector(): string
    {
        return implode(', ', $this->selectors);
    }

    /**
     * @param string|array<string> $selectors
     * @throws InvalidSelectorException
     */
    public function setSelector(string|array $selectors): static
    {
        $list = [];

        foreach ((array) $selectors as $selector) {
            array_push($list, ...$this->readSelectors($selector));
        }

        if ($list === []) {
            throw new InvalidSelectorException('');
        }

        $this->selectors = array_values(array_unique($list));

        return $this;
    }

    public function addSelector(string ...$selectors): static
    {
        return $this->setSelector([...$this->selectors, ...array_values($selectors)]);
    }

    /** Whether the rule has all the selectors given, however they are written. */
    public function hasSelector(string $selector): bool
    {
        return array_diff(
            array_map($this->selectorKey(...), $this->readSelectors($selector)),
            array_map($this->selectorKey(...), $this->selectors),
        ) === [];
    }

    /** @throws LogicException If no selector would be left. */
    public function removeSelector(string $selector): static
    {
        $removed = array_map($this->selectorKey(...), $this->readSelectors($selector));
        $kept = array_values(array_filter(
            $this->selectors,
            fn (string $own) => !in_array($this->selectorKey($own), $removed, true),
        ));

        if ($kept === []) {
            throw new LogicException('A rule needs a selector: use remove() to remove the whole rule.');
        }

        $this->selectors = $kept;

        return $this;
    }

    /**
     * The selectors as they match the page, with the nesting around the rule
     * applied: "&:hover" inside ".btn" is ".btn:hover".
     *
     * @return list<string>
     */
    public function resolvedSelectors(): array
    {
        $outer = $this->getParent();

        while ($outer !== null && !$outer instanceof RULE) {
            $outer = $outer->getParent();
        }

        if ($outer === null) {
            return $this->selectors;
        }

        $resolved = [];

        foreach ($outer->resolvedSelectors() as $parent) {
            foreach ($this->selectors as $selector) {
                $resolved[] = Selector::nest($selector, $parent);
            }
        }

        return $resolved;
    }

    /**
     * The rule for a state of this one, such as ".btn:hover" for ".btn". It is
     * created after this rule if it does not exist.
     *
     * @param string $pseudo A pseudo-class or pseudo-element, such as ":focus-visible" or "::after".
     * @throws InvalidSelectorException
     * @throws LogicException If the rule is not inside a stylesheet or another block.
     */
    public function on(string $pseudo): RULE
    {
        $parent = $this->getParent()
            ?? throw new LogicException('A rule needs a parent to have states: append it to a stylesheet first.');

        $selectors = array_map(
            static fn (string $selector) => (string) Selector::parse($selector)->withPseudo($pseudo),
            $this->selectors,
        );
        $state = $parent->findChildRule($selectors);

        if ($state !== null) {
            return $state;
        }

        // States are kept in the order they are asked for, after the rule.
        $reference = $this->nextSibling();

        while ($reference instanceof RULE && $this->isStateOfThis($reference)) {
            $reference = $reference->nextSibling();
        }

        $state = new RULE($selectors);
        $parent->insertBefore($reference, $state);

        return $state;
    }

    public function onHover(): RULE
    {
        return $this->on(':hover');
    }

    public function onFocus(): RULE
    {
        return $this->on(':focus');
    }

    public function onActive(): RULE
    {
        return $this->on(':active');
    }

    /**
     * @internal Set the selectors read by the parser, as they are.
     *
     * @param list<string> $selectors
     */
    public function initialize(array $selectors): static
    {
        $this->selectors = $selectors;

        return $this;
    }

    /**
     * @return list<string> The selectors of the list, validated.
     * @throws InvalidSelectorException
     */
    protected function readSelectors(string $selectors): array
    {
        $list = Selector::split($selectors);

        foreach ($list as $selector) {
            Selector::parse($selector);
        }

        return $list;
    }

    /** A form of the selector that is equal for the same selector written differently. */
    protected function selectorKey(string $selector): string
    {
        return Selector::tryParse($selector)?->key() ?? $selector;
    }

    protected function canHold(NODE $node): bool
    {
        return !$node instanceof KEYFRAME;
    }

    private function isStateOfThis(RULE $rule): bool
    {
        if (count($rule->selectors) !== count($this->selectors)) {
            return false;
        }

        foreach ($rule->selectors as $index => $selector) {
            $base = Selector::tryParse($this->selectors[$index] ?? '');

            if ($base === null || Selector::tryParse($selector)?->isStateOf($base) !== true) {
                return false;
            }
        }

        return true;
    }
}
