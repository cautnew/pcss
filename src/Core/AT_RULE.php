<?php

declare(strict_types=1);

namespace CN\PCSS\Core;

use CN\PCSS\Exceptions\InvalidValueException;
use CN\PCSS\Parser\Tokens;
use CN\PCSS\Values\Value;

/**
 * An at-rule, such as "@supports (display: grid) { ... }" or "@import url(a.css);".
 * Those with a class of their own are MEDIA, KEYFRAMES and FONT_FACE.
 */
class AT_RULE extends BLOCK
{
    private string $name = '';
    private string $prelude = '';
    private bool $block = true;

    /**
     * @param string $name Without the "@", such as "supports".
     * @param string $prelude What comes before the block, such as "(display: grid)".
     * @param bool $hasBlock False for a statement, which ends with ";".
     * @throws InvalidValueException
     */
    public function __construct(string $name, string $prelude = '', bool $hasBlock = true)
    {
        if (!Tokens::isIdentifier($name)) {
            throw new InvalidValueException("Invalid at-rule name: {$name}");
        }

        $this->initialize(Tokens::terminateEscape($name), (string) Value::parse($prelude, allowEmpty: true), $hasBlock);
    }

    /** @internal Set the parts read by the parser, as they are. */
    final public function initialize(string $name, string $prelude, bool $hasBlock): static
    {
        $this->name = $name;
        $this->prelude = $prelude;
        $this->block = $hasBlock;

        return $this;
    }

    /** The name without the "@". */
    public function getName(): string
    {
        return $this->name;
    }

    public function getPrelude(): string
    {
        return $this->prelude;
    }

    /** @throws InvalidValueException */
    public function setPrelude(string $prelude): static
    {
        $this->prelude = (string) Value::parse($prelude, allowEmpty: true);

        return $this;
    }

    public function hasBlock(): bool
    {
        return $this->block;
    }

    protected function canHold(NODE $node): bool
    {
        return $this->block && !$node instanceof KEYFRAME;
    }
}
