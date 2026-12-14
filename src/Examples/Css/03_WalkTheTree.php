<?php

declare(strict_types=1);

/**
 * Walk the tree of a stylesheet: children, parents and nesting.
 */

use CN\PCSS\Core\AT_RULE;
use CN\PCSS\Core\BLOCK;
use CN\PCSS\Core\COMMENT;
use CN\PCSS\Core\DECLARATION;
use CN\PCSS\Core\RULE;
use CN\PCSS\PCSS;

require __DIR__ . '/../../../vendor/autoload.php';

$css = PCSS::parse(<<<'CSS'
    /* Card */
    .card {
        padding: 1rem;
        .title { font-size: 1.25rem; & + p { margin: 0 } }
        @media (min-width: 768px) { display: flex }
    }
    @keyframes pulse { 50% { opacity: .5 } }
    CSS);

$outline = static function (BLOCK $block, int $depth = 0) use (&$outline): void {
    foreach ($block->childNodes() as $node) {
        $label = match (true) {
            $node instanceof RULE => 'rule ' . $node->getSelector()
                . ($node->resolvedSelectors() === $node->getSelectors() ? '' : ' => ' . implode(', ', $node->resolvedSelectors())),
            $node instanceof AT_RULE => "at-rule @{$node->getName()} {$node->getPrelude()}",
            $node instanceof DECLARATION => "{$node->getProperty()}: {$node->getValue()}",
            $node instanceof COMMENT => 'comment ' . trim($node->getContent()),
            default => $node::class,
        };

        echo str_repeat('  ', $depth), $label, PHP_EOL;

        if ($node instanceof BLOCK) {
            $outline($node, $depth + 1);
        }
    }
};

$outline($css);

// From any node, getParent() goes up to the stylesheet.
$node = $css->findOne('.card .title + p')?->declarations('margin')[0];
$path = [];

while ($node !== null) {
    $path[] = new ReflectionClass($node)->getShortName();
    $node = $node->getParent();
}

echo PHP_EOL, implode(' < ', $path), PHP_EOL;

// descendants() visits every node in document order.
$counts = [];

foreach ($css->descendants() as $node) {
    $class = new ReflectionClass($node)->getShortName();
    $counts[$class] = ($counts[$class] ?? 0) + 1;
}

print_r($counts);
