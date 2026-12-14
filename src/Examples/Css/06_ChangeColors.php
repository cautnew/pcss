<?php

declare(strict_types=1);

/**
 * Change colors, whatever the notation they are written in.
 */

use CN\PCSS\PCSS;
use CN\PCSS\Values\Color;

require __DIR__ . '/../../../vendor/autoload.php';

$css = PCSS::parse(<<<'CSS'
    .btn { background: #0d6efd; border-color: rgb(13, 110, 253); box-shadow: 0 0 0 4px rgba(13,110,253,.25) }
    .badge { background: linear-gradient(90deg, #0D6EFD, hsl(216, 98%, 52%)); color: white }
    .card { color: #212529; background: #f8f9fa; border: 1px solid #dee2e6 }
    CSS);

// Colors are immutable objects: each operation returns a new one.
$brand = Color::hex('#0d6efd');
echo 'rgb: ', $brand->toRgb(), PHP_EOL;
echo 'hsl: ', $brand->toHsl(), PHP_EOL;
echo 'darker: ', $brand->darken(10), PHP_EOL;
echo 'half transparent: ', $brand->withAlpha(0.5), PHP_EOL;
echo 'mixed with white: ', $brand->mix(Color::named('white'), 0.5), PHP_EOL;
echo 'contrast with white: ', round($brand->contrastRatio(Color::named('white')), 2), PHP_EOL, PHP_EOL;

// Replace a color everywhere: hex, rgb(), hsl(), gradients and shadows.
// Its transparent versions keep their transparency.
$css->replaceColor($brand, 'rebeccapurple');

// Replace a color by a variable, declared once.
$css->mapColors(static fn (Color $color) => $color->equals(Color::named('white')) ? 'var(--on-brand)' : $color);
$css->prepend(PCSS::rule(':root', ['--on-brand' => '#fff']));

// Change every color of one rule.
$css->findOne('.card')?->mapColors(static fn (Color $color) => $color->darken(5));

// Take a color from a rule and derive another one from it.
$button = $css->findOne('.btn');
$background = $button?->color('background');

if ($button !== null && $background !== null) {
    $button->onHover()->setAttribute('background', $background->darken(10));
}

echo $css, PHP_EOL;
