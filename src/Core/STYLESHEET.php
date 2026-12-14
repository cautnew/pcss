<?php

declare(strict_types=1);

namespace CN\PCSS\Core;

/**
 * The root of a CSS file, holding rules, at-rules and comments. Appending it to
 * another block moves its content, like the DocumentFragment of the DOM.
 */
final class STYLESHEET extends BLOCK
{
    public function __construct(NODE ...$nodes)
    {
        $this->append(...$nodes);
    }

    protected function canHold(NODE $node): bool
    {
        return !$node instanceof DECLARATION && !$node instanceof KEYFRAME;
    }
}
