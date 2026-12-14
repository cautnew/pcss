<?php

declare(strict_types=1);

namespace CN\PCSS\Core;

use CN\PCSS\Concerns\AccessesAttributes;
use CN\PCSS\Concerns\MutatesTree;
use CN\PCSS\Concerns\NavigatesTree;
use CN\PCSS\Concerns\TransformsValues;

/**
 * A node that holds other nodes: the stylesheet, a rule or an at-rule.
 */
abstract class BLOCK extends NODE
{
    use AccessesAttributes;
    use MutatesTree;
    use NavigatesTree;
    use TransformsValues;

    /** @var list<NODE> */
    private array $nodes = [];

    /** Whether CSS allows the node inside this one. */
    abstract protected function canHold(NODE $node): bool;

    /** The copy gets copies of the content. */
    public function __clone()
    {
        parent::__clone();

        $this->nodes = array_map(function (NODE $node): NODE {
            $copy = clone $node;
            $copy->parent = $this;

            return $copy;
        }, $this->nodes);
    }
}
