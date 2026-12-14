<?php

declare(strict_types=1);

/**
 * Change measures: convert units, scale the spacing and move breakpoints.
 */

use CN\PCSS\Core\MEDIA;
use CN\PCSS\PCSS;
use CN\PCSS\Values\Dimension;

require __DIR__ . '/../../../vendor/autoload.php';

$css = PCSS::parse(<<<'CSS'
    .grid { gap: 24px; padding: 16px 24px; border: 1px solid #ccc }
    .grid > .item { margin: 8px 0; width: calc(50% - 12px) }
    h1 { font-size: 32px; line-height: 1.2 }
    @media (min-width: 768px) { .grid { padding: 48px } }
    CSS);

// From px to rem, keeping the 1px lines.
$css->mapDimensions(static fn (Dimension $size) => $size->unit === 'px' && $size->number > 1 ? $size->toRem() : $size);

// Make only the spacing 25% larger.
foreach (['gap', 'margin', 'padding'] as $property) {
    foreach ($css->findDeclarations($property) as $declaration) {
        $declaration->mapDimensions(static fn (Dimension $size) => $size->multiply(1.25));
    }
}

// Measures can be read and calculated with.
$grid = $css->findOne('.grid');
$gap = $grid?->dimension('gap');

if ($grid !== null && $gap !== null) {
    echo 'Gap: ', $gap, ' = ', $gap->toPx(), PHP_EOL;
    $grid->setAttribute('margin', ['0', $gap->divide(2)->multiply(-1)]);
}

// Move the breakpoints of the media queries.
foreach ($css->findAtRules('media') as $media) {
    if ($media instanceof MEDIA) {
        $media->setQuery(str_replace('768px', '48em', $media->getQuery()));
    }
}

echo PHP_EOL, $css, PHP_EOL;
