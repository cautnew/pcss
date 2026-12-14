<?php

declare(strict_types=1);

/**
 * Turn CSS into PCSS objects and render them back, formatted or minified.
 */

use CN\PCSS\CSSParser;
use CN\PCSS\PCSS;

require __DIR__ . '/../../../vendor/autoload.php';

$parser = new CSSParser();

$css = $parser->parse(<<<'CSS'
    /*! Buttons v1.0 */
    :root{--brand:#0d6efd}
    .btn,.link{color:var(--brand);padding:8px 16px}
    @media (max-width: 768px){.btn{width:100%!important}}
    CSS);

// Every part of the stylesheet is an object of its own class.
foreach ($css->childNodes() as $node) {
    echo $node::class, PHP_EOL;
}

echo PHP_EOL, $css, PHP_EOL, PHP_EOL;

// Minified: spaces and comments are removed, except the comments starting with "!".
echo $css->minify(), PHP_EOL, PHP_EOL;

// PCSS::parse() is a shortcut. CSS is read as browsers read it: what is left open
// is closed, and what is not understood (old browser hacks) is kept.
echo PCSS::parse('a { color: red; *zoom: 1; .icon { margin: 0 '), PHP_EOL;

// To save the result: file_put_contents('app.min.css', $css->minify());
