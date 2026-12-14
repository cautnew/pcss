<?php

declare(strict_types=1);

namespace CN\PCSS\Concerns;

use Closure;
use CN\PCSS\Core\AT_RULE;
use CN\PCSS\Core\BLOCK;
use CN\PCSS\Core\DECLARATION;
use CN\PCSS\Core\KEYFRAME;
use CN\PCSS\Core\NODE;
use CN\PCSS\Core\RULE;
use CN\PCSS\Exceptions\InvalidSelectorException;
use CN\PCSS\Query\Selector;
use Generator;

/**
 * Walking and searching the content of a block.
 */
trait NavigatesTree
{
    /** @return list<NODE> Declarations, rules, at-rules and comments, in order. */
    public function childNodes(): array
    {
        return $this->nodes;
    }

    /** @return list<BLOCK> The child rules and at-rules. */
    public function children(): array
    {
        return array_values(array_filter($this->nodes, static fn (NODE $node) => $node instanceof BLOCK));
    }

    /** @return list<DECLARATION> The declarations of this block itself, or those of a property. */
    public function declarations(?string $property = null): array
    {
        return array_values(array_filter(
            $this->nodes,
            static fn (NODE $node) => $node instanceof DECLARATION && ($property === null || $node->isNamed($property)),
        ));
    }

    /** @return Generator<int, NODE> Every node inside this one, in document order. */
    public function descendants(): Generator
    {
        foreach ($this->nodes as $node) {
            yield $node;

            if ($node instanceof BLOCK) {
                yield from $node->descendants();
            }
        }
    }

    /** Whether the node is inside this one, at any depth. */
    public function contains(NODE $node): bool
    {
        for ($parent = $node->getParent(); $parent !== null; $parent = $parent->getParent()) {
            if ($parent === $this) {
                return true;
            }
        }

        return false;
    }

    /**
     * The rules having one of the given selectors, in document order, at any depth
     * and with nesting applied: find('.btn:hover') also finds "&:hover" inside ".btn".
     *
     * @return list<RULE>
     * @throws InvalidSelectorException
     */
    public function find(string $selector): array
    {
        $wanted = array_map(static fn (Selector $parsed) => $parsed->key(), Selector::parseList($selector));

        return $this->filterRules(static fn (RULE $rule) => array_intersect(
            array_map(static fn (string $own) => Selector::tryParse($own)?->key() ?? $own, $rule->resolvedSelectors()),
            $wanted,
        ) !== []);
    }

    /**
     * The first rule that find() would return.
     *
     * @throws InvalidSelectorException
     */
    public function findOne(string $selector): ?RULE
    {
        return $this->find($selector)[0] ?? null;
    }

    /**
     * The rules using a class, id, element, attribute or state in any position:
     * findUsing('.btn') matches ".card > .btn:hover", but not ".btn-primary".
     *
     * @param string $compound Without combinators, such as ".btn" or "a:hover".
     * @return list<RULE>
     * @throws InvalidSelectorException
     */
    public function findUsing(string $compound): array
    {
        $wanted = Selector::parse($compound);

        if (!$wanted->isCompound()) {
            throw new InvalidSelectorException($compound);
        }

        return $this->filterRules(static function (RULE $rule) use ($wanted): bool {
            foreach ($rule->resolvedSelectors() as $selector) {
                if (Selector::tryParse($selector)?->uses($wanted) === true) {
                    return true;
                }
            }

            return false;
        });
    }

    /** @return list<DECLARATION> Every declaration inside, at any depth, or those of a property. */
    public function findDeclarations(?string $property = null): array
    {
        $found = [];

        foreach ($this->descendants() as $node) {
            if ($node instanceof DECLARATION && ($property === null || $node->isNamed($property))) {
                $found[] = $node;
            }
        }

        return $found;
    }

    /**
     * @param ?string $name Such as "media"; null for every at-rule.
     * @return list<AT_RULE>
     */
    public function findAtRules(?string $name = null): array
    {
        $found = [];

        foreach ($this->descendants() as $node) {
            if ($node instanceof AT_RULE && ($name === null || strcasecmp($node->getName(), ltrim($name, '@')) === 0)) {
                $found[] = $node;
            }
        }

        return $found;
    }

    /**
     * @param Closure(RULE): bool $matches
     * @return list<RULE>
     */
    private function filterRules(Closure $matches): array
    {
        $rules = [];

        foreach ($this->descendants() as $node) {
            // The steps of an animation are not selectors of the page.
            if ($node instanceof RULE && !$node instanceof KEYFRAME && $matches($node)) {
                $rules[] = $node;
            }
        }

        return $rules;
    }
}
