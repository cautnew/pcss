<?php

declare(strict_types=1);

namespace CN\PCSS\Core;

use CN\PCSS\CSSRenderer;
use LogicException;
use Stringable;

/**
 * Base class of everything in a stylesheet: rules, at-rules, declarations and
 * comments. A node has at most one parent, as in the DOM.
 */
abstract class NODE implements Stringable
{
    protected ?BLOCK $parent = null;

    /** The stylesheet, rule or at-rule that holds this node. */
    final public function getParent(): ?BLOCK
    {
        return $this->parent;
    }

    final public function nextSibling(): ?NODE
    {
        return $this->sibling(1);
    }

    final public function previousSibling(): ?NODE
    {
        return $this->sibling(-1);
    }

    /** Take this node out of its parent. It keeps its own content. */
    final public function remove(): static
    {
        $this->parent?->removeChild($this);

        return $this;
    }

    /**
     * Insert nodes right before this one. If this node is among them, the given
     * order is kept.
     *
     * @throws LogicException If this node is not inside another one.
     */
    final public function before(NODE ...$nodes): static
    {
        $this->parentOrFail()->insertBefore($this, ...$nodes);

        return $this;
    }

    /**
     * Insert nodes right after this one. If this node is among them, the given
     * order is kept.
     *
     * @throws LogicException If this node is not inside another one.
     */
    final public function after(NODE ...$nodes): static
    {
        return $this->before(...(in_array($this, $nodes, true) ? $nodes : [$this, ...$nodes]));
    }

    /**
     * Put the nodes where this one is, taking it out unless it is among them.
     *
     * @throws LogicException If this node is not inside another one.
     */
    final public function replaceWith(NODE ...$nodes): static
    {
        $this->before(...$nodes);

        return in_array($this, $nodes, true) ? $this : $this->remove();
    }

    /** The CSS of the node, formatted to be read. */
    public function render(): string
    {
        return (new CSSRenderer())->render($this);
    }

    /** The CSS of the node, as short as possible without rewriting values. */
    final public function minify(): string
    {
        return (new CSSRenderer(minify: true))->render($this);
    }

    public function __toString(): string
    {
        return $this->render();
    }

    /** A copy belongs to nothing until it is inserted somewhere. */
    public function __clone()
    {
        $this->parent = null;
    }

    private function parentOrFail(): BLOCK
    {
        return $this->parent ?? throw new LogicException('Only a node inside another one can have siblings.');
    }

    private function sibling(int $offset): ?NODE
    {
        $siblings = $this->parent?->childNodes() ?? [];
        $position = array_search($this, $siblings, true);

        return $position === false ? null : $siblings[$position + $offset] ?? null;
    }
}
