<?php

declare(strict_types=1);

namespace CN\PCSS\Core;

use CN\PCSS\Exceptions\InvalidSelectorException;
use LogicException;

/**
 * A step of an animation inside @keyframes, such as "from" or "50%".
 */
final class KEYFRAME extends RULE
{
    public function resolvedSelectors(): array
    {
        return $this->getSelectors();
    }

    public function on(string $pseudo): RULE
    {
        throw new LogicException('A step of an animation has no states.');
    }

    protected function readSelectors(string $selectors): array
    {
        return array_map(static function (string $step) use ($selectors): string {
            $step = strtolower(trim($step));

            if (preg_match('/^(?:from|to|(?:100(?:\.0+)?|\d{1,2}(?:\.\d+)?|\.\d+)%)$/', $step) !== 1) {
                throw new InvalidSelectorException($selectors);
            }

            return $step;
        }, explode(',', $selectors));
    }

    /** "from" and "to" are the same steps as "0%" and "100%". */
    protected function selectorKey(string $selector): string
    {
        return match ($selector) {
            'from' => '0%',
            'to' => '100%',
            default => $selector,
        };
    }

    protected function canHold(NODE $node): bool
    {
        return $node instanceof DECLARATION || $node instanceof COMMENT || $node instanceof RAW;
    }

    /** @return list<string> The steps in a form that can be compared. */
    public function stepKeys(): array
    {
        $keys = array_map($this->selectorKey(...), $this->getSelectors());
        sort($keys);

        return $keys;
    }
}
