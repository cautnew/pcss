<?php

declare(strict_types=1);

/**
 * Find rules, declarations and at-rules.
 */

use CN\PCSS\Core\MEDIA;
use CN\PCSS\Core\RULE;
use CN\PCSS\PCSS;

require __DIR__ . '/../../../vendor/autoload.php';

$css = PCSS::parse(<<<'CSS'
    .btn { color: #fff; background: #0d6efd; &:hover { background: #0b5ed7 } }
    .btn-primary { font-weight: 600 }
    .card > .btn { margin-top: auto }
    nav a.active, .btn:focus-visible { outline: 2px solid }
    @media (max-width: 576px) { .btn { width: 100% } }
    CSS);

$describe = static function (RULE $rule): string {
    $parent = $rule->getParent();
    $context = $parent instanceof MEDIA ? " (inside @media {$parent->getQuery()})" : '';

    return implode(', ', $rule->resolvedSelectors()) . $context;
};

// find(): the rules with exactly this selector, also inside @media.
echo 'find(.btn):', PHP_EOL;
foreach ($css->find('.btn') as $rule) {
    echo '  ', $describe($rule), PHP_EOL;
}

// Nesting is applied, so "&:hover" inside ".btn" is found by ".btn:hover".
echo 'findOne(.btn:hover): ', $css->findOne('.btn:hover')?->getSelector(), PHP_EOL;

// findUsing(): every rule using the class, but not ".btn-primary".
echo 'findUsing(.btn):', PHP_EOL;
foreach ($css->findUsing('.btn') as $rule) {
    echo '  ', $describe($rule), PHP_EOL;
}

echo 'Rules using :focus-visible: ', count($css->findUsing(':focus-visible')), PHP_EOL;
echo 'Declarations of background: ', count($css->findDeclarations('background')), PHP_EOL;

foreach ($css->findAtRules('media') as $media) {
    echo '@media ', $media->getPrelude(), ' has ', count($media->children()), ' rule(s)', PHP_EOL;
}

// rule() returns the rule to change: the last one with these selectors, or a new one.
$css->rule('.btn')->setAttribute('border-radius', '.375rem');
$css->rule('.badge', ['font-size' => '.75em']);

echo PHP_EOL, $css, PHP_EOL;
