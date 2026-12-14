<?php

declare(strict_types=1);

namespace CN\PCSS\Examples\Css;

use CN\PCSS\Core\AT_RULE;
use CN\PCSS\Core\RULE;
use CN\PCSS\Values\CssString;

/**
 * The "@theme" at-rule of 10_CustomAtRules.php, which is not part of CSS: it
 * holds design tokens and is turned into custom properties.
 */
final class ThemeRule extends AT_RULE
{
    public function getThemeName(): string
    {
        return $this->getPrelude();
    }

    /** The contrast between two tokens, such as the text on a background. */
    public function contrast(string $foreground, string $background): ?float
    {
        $color = $this->color($foreground);
        $behind = $this->color($background);

        return $color === null || $behind === null ? null : $color->contrastRatio($behind);
    }

    /** The theme as standard CSS: custom properties on the element it applies to. */
    public function compile(): RULE
    {
        $selector = $this->getThemeName() === 'default'
            ? ':root'
            : '[data-theme=' . CssString::quote($this->getThemeName()) . ']';
        $rule = new RULE($selector);

        foreach ($this->declarations() as $token) {
            $rule->setAttribute("--{$token->getProperty()}", $token->getValue());
        }

        return $rule;
    }
}
