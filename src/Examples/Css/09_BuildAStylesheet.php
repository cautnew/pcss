<?php

declare(strict_types=1);

/**
 * Write a stylesheet from scratch, with variants and a dark mode.
 */

use CN\PCSS\PCSS;
use CN\PCSS\Values\Color;
use CN\PCSS\Values\Dimension;

require __DIR__ . '/../../../vendor/autoload.php';

$css = PCSS::stylesheet(
    PCSS::comment('Generated with PCSS'),
    PCSS::import('https://fonts.example.com/inter.css'),
    PCSS::rule(':root', ['--surface' => '#fff', '--text' => '#212529']),
    PCSS::rule('body', ['background' => 'var(--surface)', 'color' => 'var(--text)', 'font-family' => '"Inter", sans-serif']),
);

$button = PCSS::rule('.btn', [
    'display' => 'inline-block',
    'padding' => [Dimension::rem(0.5), Dimension::rem(1)],
    'border' => '1px solid transparent',
    'border-radius' => Dimension::px(6),
    'animation' => 'fade-in .3s ease',
]);
$css->append($button);

// One variant for each color, with a readable text on top of it.
foreach (['primary' => '#0b5ed7', 'warning' => '#ffc107', 'danger' => '#b02a37'] as $name => $hex) {
    $color = Color::hex($hex);
    $variant = PCSS::rule(".btn-{$name}", ['background' => $color, 'color' => $color->isDark() ? '#fff' : '#000']);
    $css->append($variant);
    $variant->onHover()->setAttribute('background', $color->darken(8));
}

// A clone is a deep copy that can be changed on its own.
$small = clone $button;
$small->setSelector('.btn-sm')->removeAttribute('animation')->setAttribute('font-size', '.875rem');
$button->after($small);

$css->append(
    PCSS::media('(prefers-color-scheme: dark)', PCSS::rule(':root', ['--surface' => '#212529', '--text' => '#f8f9fa'])),
    PCSS::supports('(backdrop-filter: blur(4px))', PCSS::rule('.overlay', ['backdrop-filter' => 'blur(4px)'])),
    PCSS::keyframes('fade-in', ['from' => ['opacity' => 0], 'to' => ['opacity' => 1]]),
);

echo $css, PHP_EOL, PHP_EOL;
echo $css->minify(), PHP_EOL;
