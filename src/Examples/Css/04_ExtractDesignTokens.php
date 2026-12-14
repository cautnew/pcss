<?php

declare(strict_types=1);

/**
 * Read the design of a stylesheet: variables, colors, sizes and contrast.
 */

use CN\PCSS\Core\MEDIA;
use CN\PCSS\PCSS;
use CN\PCSS\Values\Dimension;

require __DIR__ . '/../../../vendor/autoload.php';

$css = PCSS::parse(<<<'CSS'
    :root { --primary: #0d6efd; --text: hsl(210, 11%, 15%); --space: 1rem }
    body { color: #212529; background: white; font-size: 16px }
    .alert { color: rgb(102, 77, 3); background-color: #fff3cd; border: 1px solid #ffe69c }
    .link { color: rgb(13 110 253); font-size: .875rem }
    .muted { color: #ccc; background: #fff }
    h1 { font-size: 2.5rem; margin: 0 0 var(--space) }
    @media (min-width: 992px) { h1 { font-size: 3rem } }
    CSS);

echo 'Custom properties of :root:', PHP_EOL;
foreach ($css->findOne(':root')?->getAttributes() ?? [] as $name => $value) {
    echo "  {$name}: {$value}", PHP_EOL;
}

// The same color written in different notations is counted once.
$palette = [];
foreach ($css->colors() as $color) {
    $hex = $color->toHex();
    $palette[$hex] = ($palette[$hex] ?? 0) + 1;
}
arsort($palette);

echo PHP_EOL, 'Palette:', PHP_EOL;
foreach ($palette as $hex => $uses) {
    echo "  {$hex} used {$uses} time(s)", PHP_EOL;
}

$sizes = array_map(
    static fn ($declaration) => (string) $declaration->getValue(),
    $css->findDeclarations('font-size'),
);
echo PHP_EOL, 'Font sizes: ', implode(', ', array_unique($sizes)), PHP_EOL;

$breakpoints = [];
foreach ($css->findAtRules('media') as $media) {
    if ($media instanceof MEDIA) {
        $breakpoints[] = $media->getQuery();
    }
}
echo 'Media queries: ', implode(', ', $breakpoints), PHP_EOL;

// WCAG asks for a contrast of at least 4.5 between text and background.
echo PHP_EOL, 'Contrast of text on its background:', PHP_EOL;
foreach (['body', '.alert', '.muted'] as $selector) {
    $rule = $css->findOne($selector);
    $text = $rule?->color('color');
    $background = $rule?->color('background-color') ?? $rule?->color('background');

    if ($text === null || $background === null) {
        continue;
    }

    $ratio = $text->contrastRatio($background);
    printf("  %-7s %5.2f %s\n", $selector, $ratio, $ratio >= 4.5 ? 'ok' : 'too low');
}

// Measures are objects with a number and a unit.
$pixels = array_filter($css->dimensions(), static fn (Dimension $size) => $size->unit === 'px');
echo PHP_EOL, 'Measures in px: ', implode(', ', array_map('strval', $pixels)), PHP_EOL;
