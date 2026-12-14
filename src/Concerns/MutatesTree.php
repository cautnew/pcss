<?php

declare(strict_types=1);

namespace CN\PCSS\Concerns;

use CN\PCSS\Core\BLOCK;
use CN\PCSS\Core\NODE;
use CN\PCSS\Core\RULE;
use CN\PCSS\Core\STYLESHEET;
use CN\PCSS\Query\Selector;
use LogicException;
use ReflectionClass;
use Stringable;

/**
 * Changing what a block holds, in the way of the DOM: a node has a single
 * parent, so inserting it moves it. A stylesheet gives its content away, as a
 * DocumentFragment does.
 */
trait MutatesTree
{
    /** Add nodes at the end. */
    public function append(NODE ...$nodes): static
    {
        return $this->insertBefore(null, ...$nodes);
    }

    /** Add nodes before the first one. */
    public function prepend(NODE ...$nodes): static
    {
        return $this->insertBefore($this->nodes[0] ?? null, ...$nodes);
    }

    /**
     * Insert nodes before one of the children, or at the end when it is null.
     *
     * @throws LogicException If the reference is not a child, or a node cannot be held here.
     */
    public function insertBefore(?NODE $reference, NODE ...$nodes): static
    {
        if ($reference !== null && $reference->getParent() !== $this) {
            throw new LogicException('The reference node is not a child of this one.');
        }

        $moved = $this->expand($nodes);

        // If the reference is moving too, insert before the next node that stays.
        while ($reference !== null && in_array($reference, $moved, true)) {
            $reference = $reference->nextSibling();
        }

        foreach ($moved as $node) {
            $node->remove();
        }

        if ($reference === null) {
            array_push($this->nodes, ...$moved);
        } else {
            array_splice($this->nodes, (int) array_search($reference, $this->nodes, true), 0, $moved);
        }

        foreach ($moved as $node) {
            $node->parent = $this;
        }

        return $this;
    }

    /** @throws LogicException If the node is not a child of this one. */
    public function removeChild(NODE $node): static
    {
        if ($node->getParent() !== $this) {
            throw new LogicException('The node is not a child of this one.');
        }

        $this->nodes = array_values(array_filter($this->nodes, static fn (NODE $child) => $child !== $node));
        $node->parent = null;

        return $this;
    }

    /**
     * The rule with exactly these selectors, added at the end if there is none,
     * with the given declarations set. If there are several, it is the last one,
     * which wins the cascade.
     *
     * @param array<string, string|int|float|Stringable|array<string|int|float|Stringable>> $declarations By property.
     */
    public function rule(string $selectors, array $declarations = []): RULE
    {
        // Building it first validates everything before anything changes.
        $rule = new RULE($selectors, $declarations);
        $existing = $this->findChildRule($rule->getSelectors());

        if ($existing === null) {
            $this->append($rule);

            return $rule;
        }

        $existing->setAttributesFrom($rule);

        return $existing;
    }

    /**
     * @internal Append a node read by the parser, which keeps even what is not valid CSS.
     */
    public function appendParsed(NODE $node): void
    {
        $this->nodes[] = $node;
        $node->parent = $this;
    }

    /**
     * The last child rule with exactly these selectors, in any order.
     *
     * @param list<string> $selectors
     */
    protected function findChildRule(array $selectors): ?RULE
    {
        $wanted = self::selectorKeys($selectors);

        foreach (array_reverse($this->nodes) as $node) {
            if ($node instanceof RULE && self::selectorKeys($node->getSelectors()) === $wanted) {
                return $node;
            }
        }

        return null;
    }

    /**
     * @param list<string> $selectors
     * @return list<string>
     */
    private static function selectorKeys(array $selectors): array
    {
        $keys = array_map(static fn (string $selector) => Selector::tryParse($selector)?->key() ?? $selector, $selectors);
        sort($keys);

        return $keys;
    }

    /**
     * The nodes to insert, with stylesheets replaced by their content, checked and each once.
     *
     * @param array<NODE> $nodes
     * @return list<NODE>
     */
    private function expand(array $nodes): array
    {
        $expanded = [];

        foreach ($nodes as $node) {
            if ($node === $this || ($node instanceof BLOCK && $node->contains($this))) {
                throw new LogicException('A node cannot be moved inside itself.');
            }

            foreach ($node instanceof STYLESHEET ? $node->childNodes() : [$node] as $child) {
                if (!$this->canHold($child)) {
                    throw new LogicException(sprintf(
                        '%s cannot hold %s.',
                        (new ReflectionClass($this))->getShortName(),
                        (new ReflectionClass($child))->getShortName(),
                    ));
                }

                // A node given twice stays where it was given last.
                unset($expanded[spl_object_id($child)]);
                $expanded[spl_object_id($child)] = $child;
            }
        }

        return array_values($expanded);
    }
}
