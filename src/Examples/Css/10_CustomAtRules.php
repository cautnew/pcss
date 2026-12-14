<?php

declare(strict_types=1);

/**
 * Give your own at-rules a class of their own, with their own methods.
 */

use CN\PCSS\CSSParser;
use CN\PCSS\Examples\Css\ThemeRule;
use CN\PCSS\Parser\NodeFactory;

require __DIR__ . '/../../../vendor/autoload.php';

$parser = new CSSParser(new NodeFactory(['theme' => ThemeRule::class]));

$css = $parser->parse(<<<'CSS'
    @theme default {
        primary: #0d6efd;
        surface: #ffffff;
        radius: .5rem;
    }

    @theme dark {
        primary: #6ea8fe;
        surface: #212529;
    }

    .button {
        background: var(--primary);
        border-radius: var(--radius);
    }
    CSS);

foreach ($css->findAtRules('theme') as $theme) {
    if (!$theme instanceof ThemeRule) {
        continue;
    }

    printf("%s: primary on surface has a contrast of %.2f\n", $theme->getThemeName(), $theme->contrast('primary', 'surface'));

    $theme->replaceWith($theme->compile());
}

echo PHP_EOL, $css, PHP_EOL;
