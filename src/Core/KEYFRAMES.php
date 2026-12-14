<?php

declare(strict_types=1);

namespace CN\PCSS\Core;

use CN\PCSS\Exceptions\InvalidValueException;
use CN\PCSS\Parser\Tokens;
use CN\PCSS\Values\CssString;
use Stringable;

/**
 * "@keyframes", the steps of an animation.
 */
class KEYFRAMES extends AT_RULE
{
    public function __construct(string $animationName)
    {
        parent::__construct('keyframes', self::formatName($animationName));
    }

    public function getAnimationName(): string
    {
        return CssString::unquote($this->getPrelude());
    }

    public function setAnimationName(string $animationName): static
    {
        return $this->setPrelude(self::formatName($animationName));
    }

    /**
     * The step of the animation, added at the end if there is none, with the
     * given declarations set.
     *
     * @param string $selector Such as "from", "to", "50%" or "0%, 100%".
     * @param array<string, string|int|float|Stringable|array<string|int|float|Stringable>> $declarations By property.
     */
    public function step(string $selector, array $declarations = []): KEYFRAME
    {
        // Building it first validates everything before anything changes.
        $step = new KEYFRAME($selector, $declarations);

        foreach (array_reverse($this->childNodes()) as $existing) {
            if ($existing instanceof KEYFRAME && $existing->stepKeys() === $step->stepKeys()) {
                $existing->setAttributesFrom($step);

                return $existing;
            }
        }

        $this->append($step);

        return $step;
    }

    /** The rules of an animation are its steps. */
    public function rule(string $selectors, array $declarations = []): RULE
    {
        return $this->step($selectors, $declarations);
    }

    protected function canHold(NODE $node): bool
    {
        return $node instanceof KEYFRAME || $node instanceof COMMENT || $node instanceof RAW;
    }

    private static function formatName(string $name): string
    {
        if ($name === '') {
            throw new InvalidValueException('An animation needs a name.');
        }

        return Tokens::isIdentifier($name) ? $name : CssString::quote($name);
    }
}
