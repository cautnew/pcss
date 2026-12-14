# PCSS

Read, change and write CSS with PHP objects instead of string concatenation and regular expressions. Parse a stylesheet, find rules by selector, change declarations, colors and measures, and render it again, formatted or minified.

PCSS works like [PHTML](https://github.com/cautnew/phtml) does for HTML: a parser, a tree of objects, `find()`, `setAttribute()` and render.

## Why not `str_replace()`?

The same color can be written in many ways, and the same text can appear where it is not a color:

```php
use CN\PCSS\PCSS;

$source = '.a{color:#0D6EFD}.b{color:rgb(13,110,253)}.c{color:hsl(216,98%,52%)}.d::after{content:"#0d6efd"}';

echo str_replace('#0d6efd', 'red', $source), PHP_EOL;
echo PCSS::parse($source)->replaceColor('#0d6efd', 'red')->minify(), PHP_EOL;
```

```text
.a{color:#0D6EFD}.b{color:rgb(13,110,253)}.c{color:hsl(216,98%,52%)}.d::after{content:"red"}
.a{color:red}.b{color:red}.c{color:red}.d::after{content:"#0d6efd"}
```

`str_replace()` missed the three colors and changed the only text that had to stay.

## Features

- **CSS in, objects out.** A parser written in PHP, following [CSS Syntax Level 3](https://www.w3.org/TR/css-syntax-3/): CSS Nesting, `@media`, `@supports`, `@layer`, `@container`, `@keyframes`, `@font-face`, custom properties, comments and `!important`.
- **Search** by selector, by the class, id or state used, by property and by at-rule.
- **Edit** with the method names PHTML uses for HTML: `setAttribute()`, `removeAttribute()`, `append()`, `before()`, `remove()`...
- **Colors** in hex, names, `rgb()`, `hsl()` and `hwb()`: replace, lighten, darken, mix and check contrast.
- **Measures:** convert between `px`, `rem` and `em`, and calculate with them.
- **Safe to feed with user input:** values, names and selectors set from PHP are validated against CSS injection.
- **Tolerant:** broken CSS is read as browsers read it, and what is not understood is kept.
- **No dependencies** and no PHP extensions.

## Installation

Requires PHP 8.4 or newer.

```bash
composer require cautnew/pcss
```

## Quick start

```php
use CN\PCSS\PCSS;
use CN\PCSS\Values\Dimension;

$css = PCSS::parse(<<<'CSS'
    .btn { background-color: #0d6efd; padding: 6px 12px; box-shadow: 0 0 0 1px #000 }
    .link:hover { color: rgb(13, 110, 253) }
    CSS);

$button = $css->findOne('.btn');
$button->setAttribute('padding', '.5rem 1rem')->removeAttribute('box-shadow');
$button->onHover()->setAttribute('background-color', $button->color('background-color')->darken(10));

$css->replaceColor('#0d6efd', 'rebeccapurple');
$css->append(PCSS::media('(prefers-color-scheme: dark)', PCSS::rule(':root', ['--bg' => '#111'])));

echo $css, PHP_EOL;
```

```css
.btn {
    background-color: rebeccapurple;
    padding: .5rem 1rem;
}

.btn:hover {
    background-color: #0257d5;
}

.link:hover {
    color: rebeccapurple;
}

@media (prefers-color-scheme: dark) {
    :root {
        --bg: #111;
    }
}
```

(The hover color was derived before the replacement, so it kept the darkened blue.)

The same stylesheet, minified:

```php
echo $css->minify(), PHP_EOL;
```

```css
.btn{background-color:rebeccapurple;padding:.5rem 1rem}.btn:hover{background-color:#0257d5}.link:hover{color:rebeccapurple}@media (prefers-color-scheme:dark){:root{--bg:#111}}
```

To work with files, read and write them as usual:

```php
$css = PCSS::parse(file_get_contents(__DIR__ . '/app.css'));
file_put_contents(__DIR__ . '/app.min.css', $css->minify());
```

## Reading CSS

`PCSS::parse()` is a shortcut for `(new CSSParser())->parse()`. It returns a `STYLESHEET` holding objects:

| Class | For |
|-------|-----|
| `RULE` | `.a, .b { ... }`, including nested rules |
| `DECLARATION` | `color: red !important` |
| `MEDIA`, `KEYFRAMES`, `FONT_FACE` | `@media`, `@keyframes`, `@font-face` |
| `AT_RULE` | Every other at-rule: `@supports`, `@layer`, `@import`... |
| `KEYFRAME` | A step of an animation: `from`, `50%` |
| `COMMENT` | `/* ... */` between rules or declarations |
| `RAW` | What is not valid CSS, such as old browser hacks, kept as written |

All of them are in the `CN\PCSS\Core` namespace.

## Finding

```php
$css = PCSS::parse(<<<'CSS'
    .btn { color: white; &:hover { color: #eee } }
    .btn-primary { color: blue }
    .card > .btn { margin: 0 }
    @media print { .btn { display: none } }
    CSS);

echo count($css->find('.btn')), PHP_EOL;                    // 2
echo $css->findOne('.btn:hover')->getSelector(), PHP_EOL;   // &:hover
echo count($css->findUsing('.btn')), PHP_EOL;               // 4
echo count($css->findDeclarations('color')), PHP_EOL;       // 3
echo count($css->findAtRules('media')), PHP_EOL;            // 1
```

| Method | Finds |
|--------|-------|
| `find($selector)` | Every rule with exactly that selector, at any depth, with nesting applied: `.btn:hover` finds `&:hover` inside `.btn`. Spacing and quotes do not matter. |
| `findOne($selector)` | The first of them, or `null`. |
| `findUsing($compound)` | Every rule using a class, id, element, attribute or state anywhere in its selector: `.btn` matches `.card > .btn:hover`, not `.btn-primary`. |
| `findDeclarations($property)` | Every declaration of a property (all of them without argument). |
| `findAtRules($name)` | Every at-rule with that name (all of them without argument). |
| `rule($selectors, $declarations)` | The rule to change: the last direct child with those selectors, created if there is none. |

A selector that cannot be read throws `CN\PCSS\Exceptions\InvalidSelectorException`.

## Changing rules

Declarations are read and changed like HTML attributes in PHTML:

```php
use CN\PCSS\Values\Dimension;

$rule = PCSS::rule('.card', ['color' => 'red', 'margin' => '0 !important']);

$rule->setAttribute('color', 'blue')
    ->setAttribute('padding', [Dimension::rem(1), 'auto'])  // Parts are joined with spaces.
    ->setAttribute('z-index', 10)
    ->removeAttribute('margin')
    ->addSelector('.panel');

echo $rule->getAttribute('color'), PHP_EOL;  // blue
echo $rule->getSelector(), PHP_EOL;          // .card, .panel
echo $rule, PHP_EOL;
```

```css
.card,
.panel {
    color: blue;
    padding: 1rem auto;
    z-index: 10;
}
```

`setAttribute()` replaces the property and its duplicates. To keep a fallback, append a second declaration: `$rule->append(PCSS::declaration('width', 'stretch'))`.

States are created next to their rule:

```php
$css = PCSS::parse('.btn { color: white }');
$button = $css->findOne('.btn');

$button->onHover()->setAttribute('color', '#eee');
$button->onFocus()->setAttribute('outline', '2px solid');
$button->on('::after')->setAttribute('content', '"→"');

echo $css->minify(), PHP_EOL;
```

```css
.btn{color:white}.btn:hover{color:#eee}.btn:focus{outline:2px solid}.btn::after{content:"→"}
```

Nodes move as in the DOM, where each one has a single parent:

```php
$css = PCSS::parse('.a { x: 1 } .b { y: 2 } .c { z: 3 }');

$css->append($css->findOne('.a'));                       // Moved to the end.
$css->findOne('.c')->remove();
$css->append(PCSS::media('print', $css->findOne('.b')));  // Moved into @media.

$copy = clone $css->findOne('.a');                       // A deep copy, without parent.
$css->prepend($copy->setSelector('.d'));

// Appending a stylesheet to another one moves its rules: an easy way to join files.
$css->append(PCSS::parse('footer { color: gray }'));

echo $css->minify(), PHP_EOL;
```

```css
.d{x:1}.a{x:1}@media print{.b{y:2}}footer{color:gray}
```

## Colors

`Color` is an immutable value: every operation returns a new one.

```php
use CN\PCSS\Values\Color;

$brand = Color::hex('#0d6efd');

echo $brand->toRgb(), PHP_EOL;                      // rgb(13, 110, 253)
echo $brand->toHsl(), PHP_EOL;                      // hsl(215.75, 98.36%, 52.16%)
echo $brand->darken(10), PHP_EOL;                   // #0257d5
echo $brand->withAlpha(0.5), PHP_EOL;               // #0d6efd80
echo $brand->mix(Color::named('white')), PHP_EOL;   // #86b7fe
echo round($brand->contrastRatio(Color::named('white')), 2), PHP_EOL;  // 4.5
echo Color::parse('hsl(120, 100%, 25%)')->toHex(), PHP_EOL;            // #008000
```

In a stylesheet, colors are also found inside gradients, shadows and custom properties. `replaceColor()` changes one color into another in any notation, keeping the transparency. `mapColors()` can turn colors into anything else, such as a variable:

```php
$css = PCSS::parse(':root { --c: #0d6efd } .a { background: linear-gradient(#0d6efd, white) }');

$css->findOne('.a')->mapColors(
    fn (Color $color) => $color->equals(Color::hex('#0d6efd')) ? 'var(--c)' : $color->darken(10),
);

echo $css->minify(), PHP_EOL;
```

```css
:root{--c:#0d6efd}.a{background:linear-gradient(var(--c),#e6e6e6)}
```

Words such as `tan` or `gold` are colors only in properties that take colors, so `font-family: Tan` is left alone.

## Measures

```php
use CN\PCSS\Values\Dimension;

echo Dimension::px(24)->toRem(), PHP_EOL;              // 1.5rem
echo Dimension::rem(2)->toPx(), PHP_EOL;               // 32px
echo Dimension::parse('1in')->convertTo('cm'), PHP_EOL;  // 2.54cm
echo Dimension::px(10)->add(5)->multiply(2), PHP_EOL;  // 30px
```

Change every measure of a stylesheet, or of one declaration:

```php
$css = PCSS::parse('.grid { gap: 24px; width: calc(100% - 32px); border: 1px solid }');

// From px to rem, keeping the 1px borders.
$css->mapDimensions(fn (Dimension $size) => $size->unit === 'px' && $size->number > 1 ? $size->toRem() : $size);

// Make the gap 50% larger.
foreach ($css->findDeclarations('gap') as $gap) {
    $gap->mapDimensions(fn (Dimension $size) => $size->multiply(1.5));
}

echo $css->minify(), PHP_EOL;
echo $css->findOne('.grid')->dimension('gap')->toPx(), PHP_EOL;  // 36px
```

```css
.grid{gap:2.25rem;width:calc(100% - 2rem);border:1px solid}
```

## Writing CSS from scratch

```php
use CN\PCSS\Values\Color;

$css = PCSS::stylesheet(
    PCSS::comment('Generated'),
    PCSS::rule(':root', ['--brand' => Color::hex('#0d6efd')]),
    PCSS::rule('.card', ['border-radius' => '.5rem', 'padding' => '1rem']),
    PCSS::media('(min-width: 768px)', PCSS::rule('.card', ['display' => 'flex'])),
    PCSS::keyframes('fade', ['from' => ['opacity' => 0], 'to' => ['opacity' => 1]]),
);

echo $css, PHP_EOL;
```

```css
/* Generated */
:root {
    --brand: #0d6efd;
}

.card {
    border-radius: .5rem;
    padding: 1rem;
}

@media (min-width: 768px) {
    .card {
        display: flex;
    }
}

@keyframes fade {
    from {
        opacity: 0;
    }

    to {
        opacity: 1;
    }
}
```

| Factory | Creates |
|---------|---------|
| `PCSS::stylesheet(...$nodes)` | A stylesheet |
| `PCSS::rule($selectors, $declarations)` | A rule |
| `PCSS::declaration($property, $value, $important)` | A declaration |
| `PCSS::media($query, ...$nodes)` | `@media` |
| `PCSS::supports($condition, ...$nodes)` | `@supports` |
| `PCSS::keyframes($name, $steps)` | `@keyframes` |
| `PCSS::fontFace($declarations)` | `@font-face` |
| `PCSS::import($url, $media)` | `@import` |
| `PCSS::atRule($name, $prelude, $hasBlock)` | Any other at-rule |
| `PCSS::comment($text)` | A comment |

A `<style>` element can receive the result directly: `</style` is escaped, so CSS cannot close it.

## Your own at-rules

Give an at-rule a class of its own with `NodeFactory`, as `PHTML` does for custom elements:

```php
use CN\PCSS\CSSParser;
use CN\PCSS\Examples\Css\ThemeRule;
use CN\PCSS\Parser\NodeFactory;

$parser = new CSSParser(new NodeFactory(['theme' => ThemeRule::class]));
$css = $parser->parse('@theme dark { primary: #6ea8fe; surface: #212529 }');

foreach ($css->findAtRules('theme') as $theme) {
    echo round($theme->contrast('primary', 'surface'), 2), PHP_EOL;  // 6.39
    $theme->replaceWith($theme->compile());
}

echo $css->minify(), PHP_EOL;
```

```css
[data-theme="dark"]{--primary:#6ea8fe;--surface:#212529}
```

[`ThemeRule`](src/Examples/Css/ThemeRule.php) is a small class extending `AT_RULE`.

## Security

Values, property names, selectors, at-rule names and preludes set from PHP are checked, so they cannot write other declarations or rules:

```php
use CN\PCSS\Exceptions\InvalidValueException;

$input = 'red; } body { display: none';

try {
    PCSS::rule('.a')->setAttribute('color', $input);
} catch (InvalidValueException $error) {
    echo $error->getMessage(), PHP_EOL;
}
```

```text
Invalid or unsafe CSS value: red; } body { display: none
```

Validation protects the structure of the stylesheet, not its meaning. A valid value can still load an external resource with `url()`, so accept only what you expect:

```php
use CN\PCSS\Values\Color;

$color = Color::tryParse('javascript') ?? Color::named('black');

echo $color, PHP_EOL;  // black
```

Parsed CSS is kept as written, including what is not valid: do not treat the output of parsing untrusted CSS as safe.

## What to expect

- The output is equivalent to the source, not identical: indentation and spacing are normalized, and comments inside selectors and values are dropped.
- Shorthands are not expanded: `margin-top` does not read or change `margin`.
- `lab()`, `lch()`, `oklab()`, `oklch()` and `color()` are kept, but not converted or counted as colors.
- Values of `var()` are not resolved.
- PCSS does not apply CSS to HTML: `find()` searches the stylesheet, not a page.
- Parsing Bootstrap 5.3 (280 KB, 5,500 declarations) takes about 0.1 s without Xdebug, so parse at build time or cache the result for large files.

## API

**`STYLESHEET`, `RULE` and at-rules**

| Method | Description |
|--------|-------------|
| `find()`, `findOne()`, `findUsing()`, `findDeclarations()`, `findAtRules()`, `rule()` | [Finding](#finding) |
| `setAttribute($property, $value, $important)`, `getAttribute()`, `getAttributes()`, `hasAttribute()`, `removeAttribute()` | Declarations of the block |
| `color($property)`, `dimension($property)` | First color or measure of a property |
| `colors()`, `dimensions()`, `mapColors()`, `replaceColor()`, `mapDimensions()` | Every value inside |
| `childNodes()`, `children()`, `declarations()`, `descendants()`, `contains()` | Walking the tree |
| `append()`, `prepend()`, `insertBefore()`, `removeChild()` | Changing the content |

**Every node:** `getParent()`, `nextSibling()`, `previousSibling()`, `before()`, `after()`, `replaceWith()`, `remove()`, `render()` (or `echo`), `minify()`.

**`RULE`:** `getSelector()`, `getSelectors()`, `setSelector()`, `addSelector()`, `removeSelector()`, `hasSelector()`, `resolvedSelectors()`, `on()`, `onHover()`, `onFocus()`, `onActive()`.

**`Color`:** `hex()`, `rgb()`, `hsl()`, `hwb()`, `named()`, `parse()`, `tryParse()`; `toHex()`, `toRgb()`, `toHsl()`, `toHwb()`; `lighten()`, `darken()`, `saturate()`, `desaturate()`, `grayscale()`, `rotate()`, `mix()`, `withAlpha()`; `luminance()`, `contrastRatio()`, `isDark()`, `equals()`.

**`Dimension`:** `of()`, `px()`, `rem()`, `em()`, `percent()`, `vw()`, `vh()`, `parse()`, `tryParse()`; `toPx()`, `toRem()`, `convertTo()`; `add()`, `subtract()`, `multiply()`, `divide()`, `equals()`.

## Examples

Clone the repository, install the dependencies and run any of them:

```bash
composer install
php src/Examples/Css/01_ParseAndRender.php
```

| Script in `src/Examples/Css` | What it shows |
|------------------------------|---------------|
| `01_ParseAndRender.php` | Parsing, formatting, minifying and broken CSS. |
| `02_SelectRules.php` | `find()`, `findOne()`, `findUsing()`, at-rules and `rule()`. |
| `03_WalkTheTree.php` | Children, parents, nesting and `descendants()`. |
| `04_ExtractDesignTokens.php` | Variables, palette, font sizes and contrast of a design. |
| `05_ChangeDeclarations.php` | Declarations, `!important`, selectors, states and fallbacks. |
| `06_ChangeColors.php` | Replacing, deriving and turning colors into variables. |
| `07_ChangeDistances.php` | `px` to `rem`, spacing scale and breakpoints. |
| `08_MoveAndRemove.php` | Moving, merging and removing rules and comments. |
| `09_BuildAStylesheet.php` | A stylesheet from scratch, with variants and dark mode. |
| `10_CustomAtRules.php` | A custom at-rule with its own class (`ThemeRule.php`). |

## Development

```bash
composer install
composer test      # PHPUnit
composer analyse   # PHPStan, at the maximum level
composer lint      # PHP-CS-Fixer (PSR-12)
composer check     # All of the above
```

## License

[MIT](LICENSE)
