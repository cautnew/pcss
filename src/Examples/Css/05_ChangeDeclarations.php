<?php

declare(strict_types=1);

/**
 * Read and change declarations, selectors and states, with the names PHTML uses
 * for attributes.
 */

use CN\PCSS\PCSS;

require __DIR__ . '/../../../vendor/autoload.php';

$css = PCSS::parse(<<<'CSS'
    .btn, input[type=button] {
        color: red;
        padding: 4px;
        -webkit-appearance: none;
        box-shadow: 0 0 3px #000;
    }
    .btn:disabled { opacity: .5 }
    CSS);

$button = $css->findOne('.btn');

if ($button === null) {
    exit('There is no .btn rule.' . PHP_EOL);
}

print_r($button->getAttributes());

$button->setAttribute('color', '#fff')
    ->setAttribute('padding', '.5rem 1rem')
    ->setAttribute('cursor', 'pointer')
    ->setAttribute('margin', '0 !important')
    ->removeAttribute('box-shadow', '-webkit-appearance');

echo 'Has box-shadow: ', $button->hasAttribute('box-shadow') ? 'yes' : 'no', PHP_EOL;
echo 'Margin: ', $button->getAttribute('margin'), PHP_EOL;

// Selectors can be added and removed.
$button->addSelector('.button')->removeSelector('input[type=button]');

// States are created right after the rule, in the order they are asked for.
$button->onHover()->setAttribute('filter', 'brightness(1.1)');
$button->onFocus()->setAttribute('outline', '2px solid #0d6efd');
$button->on('::after')->setAttribute('content', '""');

// To keep a fallback, append a second declaration of the same property.
$button->append(
    PCSS::declaration('width', '100%'),
    PCSS::declaration('width', 'stretch'),
);

$css->findOne('.btn:disabled')?->setAttribute('pointer-events', 'none');

echo PHP_EOL, $css, PHP_EOL;
