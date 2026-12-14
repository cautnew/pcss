<?php

declare(strict_types=1);

/**
 * Move, merge and remove rules, as in the DOM: a node has a single parent.
 */

use CN\PCSS\Core\COMMENT;
use CN\PCSS\Core\RULE;
use CN\PCSS\PCSS;

require __DIR__ . '/../../../vendor/autoload.php';

$css = PCSS::parse(<<<'CSS'
    /* TODO: split this file */
    .menu { display: flex }
    .no-print { display: none }
    .menu { gap: 1rem; display: inline-flex }
    .ad { display: none }
    a.no-print::after { content: "" }
    .footer { color: gray }
    CSS);

// Put every rule using .no-print inside a single @media print at the end.
$print = PCSS::media('print');

foreach ($css->findUsing('.no-print') as $rule) {
    $print->append($rule);
}

$css->append($print);

// Remove rules and comments.
$css->findOne('.ad')?->remove();

foreach ($css->childNodes() as $node) {
    if ($node instanceof COMMENT) {
        $node->remove();
    }
}

// Merge the rules that repeat a selector into the first one. Do it only when
// nothing between them depends on their order.
$first = [];

foreach ($css->children() as $node) {
    if (!$node instanceof RULE) {
        continue;
    }

    $selector = $node->getSelector();

    if (!isset($first[$selector])) {
        $first[$selector] = $node;
        continue;
    }

    foreach ($node->declarations() as $declaration) {
        $first[$selector]->setAttribute($declaration->getProperty(), $declaration->getValue(), $declaration->isImportant() ?: null);
    }

    $node->remove();
}

// before(), after() and replaceWith() place nodes next to others.
$footer = $css->findOne('.footer');
$footer?->before(PCSS::comment('Footer'));
$footer?->prepend(PCSS::declaration('border-top', '1px solid'));

echo $css, PHP_EOL;
