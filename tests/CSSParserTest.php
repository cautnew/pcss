<?php

declare(strict_types=1);

namespace CN\PCSS\Tests;

use CN\PCSS\Core\AT_RULE;
use CN\PCSS\Core\COMMENT;
use CN\PCSS\Core\DECLARATION;
use CN\PCSS\Core\FONT_FACE;
use CN\PCSS\Core\KEYFRAME;
use CN\PCSS\Core\KEYFRAMES;
use CN\PCSS\Core\MEDIA;
use CN\PCSS\Core\RAW;
use CN\PCSS\Core\RULE;
use CN\PCSS\Core\STYLESHEET;
use CN\PCSS\CSSParser;
use CN\PCSS\Parser\NodeFactory;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

final class CSSParserTest extends TestCase
{
    private function parse(string $css): STYLESHEET
    {
        return (new CSSParser())->parse($css);
    }

    private function assertParsedAs(string $expected, string $css): void
    {
        $this->assertSame($expected, $this->parse($css)->minify());
    }

    public function testCssBecomesObjects(): void
    {
        $stylesheet = $this->parse(<<<'CSS'
            /* Buttons */
            .btn, .link { color: red !important; margin : 0 }
            @media (min-width: 768px) { .btn { padding: 1rem } }
            @keyframes fade { from { opacity: 0 } 50%, 75% { opacity: .5 } }
            @font-face { font-family: "Open Sans" }
            @import url(a.css);
            CSS);

        [$comment, $rule, $media, $keyframes, $fontFace, $import] = $stylesheet->childNodes();

        $this->assertInstanceOf(COMMENT::class, $comment);
        $this->assertInstanceOf(RULE::class, $rule);
        $this->assertInstanceOf(MEDIA::class, $media);
        $this->assertInstanceOf(KEYFRAMES::class, $keyframes);
        $this->assertInstanceOf(FONT_FACE::class, $fontFace);
        $this->assertInstanceOf(AT_RULE::class, $import);

        $this->assertSame(' Buttons ', $comment->getContent());
        $this->assertSame(['.btn', '.link'], $rule->getSelectors());
        $this->assertSame(['color' => 'red', 'margin' => '0'], $rule->getAttributes());
        $this->assertTrue($rule->declarations('color')[0]->isImportant());
        $this->assertSame('(min-width: 768px)', $media->getQuery());
        $this->assertSame('fade', $keyframes->getAnimationName());
        $this->assertContainsOnlyInstancesOf(KEYFRAME::class, $keyframes->children());
        $this->assertSame('Open Sans', $fontFace->getFamily());
        $this->assertFalse($import->hasBlock());
        $this->assertSame('url(a.css)', $import->getPrelude());
        $this->assertSame($stylesheet, $rule->getParent());
    }

    public function testNestedRulesAndAtRules(): void
    {
        $card = $this->parse('.card { color: red; & .title { color: blue } a:hover { color: green } @media print { color: black } }')
            ->childNodes()[0];
        $this->assertInstanceOf(RULE::class, $card);

        [$color, $title, $link, $media] = $card->childNodes();

        $this->assertInstanceOf(DECLARATION::class, $color);
        $this->assertInstanceOf(RULE::class, $title);
        $this->assertSame('& .title', $title->getSelector());
        $this->assertInstanceOf(RULE::class, $link);
        $this->assertSame('a:hover', $link->getSelector());
        $this->assertInstanceOf(MEDIA::class, $media);
        $this->assertSame('black', $media->getAttribute('color'));
    }

    public function testSelectorsAreSpacedConsistently(): void
    {
        $rule = $this->parse("a>b~c  +\n d  e:not(f>g),h{}")->childNodes()[0];
        $this->assertInstanceOf(RULE::class, $rule);

        $this->assertSame(['a > b ~ c + d e:not(f>g)', 'h'], $rule->getSelectors());
    }

    public function testCustomPropertiesMayHoldBraces(): void
    {
        $rule = $this->parse(':root { --a: { b: c; d: e }; --empty:; f: g }')->childNodes()[0];
        $this->assertInstanceOf(RULE::class, $rule);

        $this->assertSame(['--a' => '{ b: c; d: e }', '--empty' => '', 'f' => 'g'], $rule->getAttributes());
    }

    /** @return iterable<string, array{string, string}> */
    public static function recoveryProvider(): iterable
    {
        yield 'unclosed block' => ['a{color:red', 'a{color:red}'];
        yield 'unclosed string' => ['a{content:"x', 'a{content:"x"}'];
        yield 'unclosed comment' => ['a{}/* x', 'a{}'];
        yield 'unclosed function' => ['a{width:calc(1px + (2px', 'a{width:calc(1px + (2px))}'];
        yield 'unclosed at-rule' => ['@media print{a{b:c}', '@media print{a{b:c}}'];
        yield 'rule without a block' => ['a{} .b', 'a{}.b{}'];
        yield 'statement without semicolon' => ['@import "a.css"', '@import "a.css";'];
        yield 'extra semicolons' => ['a{;;b:c;;}', 'a{b:c}'];
        yield 'html comment markers' => ['<!-- a{} -->', 'a{}'];
        yield 'star hack' => ['a{*zoom:1;_b:c}', 'a{*zoom:1;_b:c}'];
        yield 'missing colon' => ['a{color red;b:c}', 'a{color red;b:c}'];
        yield 'stray closing brace' => ['a{}}b{c:d}e{}', 'a{}}b{c:d}e{}'];
        yield 'declarations at the top' => ['color: red; .a{}', 'color: red; .a{}'];
        yield 'block without selector' => ['{a:b}', '{a:b}'];
        yield 'empty selector in the list' => ['a,,b{c:d}', 'a,,b{c:d}'];
        yield 'byte order mark and CR LF' => ["\u{FEFF}a {\r\n b: c;\r\n}", 'a{b:c}'];
    }

    #[DataProvider('recoveryProvider')]
    public function testInvalidCssIsKept(string $css, string $expected): void
    {
        $this->assertParsedAs($expected, $css);
    }

    public function testWhatIsNotUnderstoodBecomesRaw(): void
    {
        $rule = $this->parse('a{*zoom:1}')->childNodes()[0];
        $this->assertInstanceOf(RULE::class, $rule);
        $this->assertInstanceOf(RAW::class, $rule->childNodes()[0]);

        $this->assertInstanceOf(RAW::class, $this->parse('}b{}')->childNodes()[0]);
    }

    /** @return iterable<string, array{string}> */
    public static function stabilityProvider(): iterable
    {
        foreach (self::recoveryProvider() as $name => [$css]) {
            yield $name => [$css];
        }

        yield 'nesting' => ['.a{&:hover{x:y}.b &{z:w}>c{d:e}@media print{f:g}}'];
        yield 'keyframes' => ['@keyframes x{from{a:b}50%,75%{a:c}to{a:d}}'];
        yield 'supports' => ['@supports (display:grid) and selector(a :hover){.a{display:grid}}'];
        yield 'data uri' => ['a{b:url(data:image/svg+xml;utf8,<svg>{}</svg>) no-repeat}'];
        yield 'escapes' => ['.w-1\/2,.hover\:x:hover{a:b}.a\{b{c:d}'];
        yield 'escaped semicolon' => ['a{b:c\;}d{e:f}'];
        yield 'backslash before a line break' => ["a{b:c\\\n;d:e}"];
        yield 'bad string' => ["a{b:'c\nd:e}f{g:h}"];
        yield 'bad string before !important' => ["a{b:'c\n!important;d:e}"];
        yield 'bad string ending a block' => ["a{b:'c\n}d{e:f}"];
        yield 'bad string in a selector' => ["a[b='c\n]{d:e}f{g:h}"];
        yield 'bad string in a list of selectors' => ["a 'c\n,b{d:e}"];
        yield 'bad string in a prelude' => ["@x 'c\n{d:e}@y 'f\n;g{h:i}"];
        yield 'bad string in raw' => ["a{b 'c\n;d:e}f{g '}\n}h{i:j}"];
        yield 'bad url' => ['a{b:url(c d);e:f}'];
        yield 'byte order mark after a comment' => ["/* a */\u{FEFF}b{c:d}"];
        yield 'escaped backslash before a closing brace' => [';a{\\\\}b{c:d\\\;}'];
        yield 'escape before the block' => ['*\\b'];
        yield 'escape before a combinator' => ['a\\62>c{d:e\\f!important}'];
        yield 'escape before a comment' => ['a\\62/**/c{d:e}'];
        yield 'escape in an at-rule name' => ['@a\\62"x";@b\\63{}'];
        yield 'garbage' => ['@;@@{{{}}}((]] "x'];
        yield 'lone braces' => ['}}}'];
        yield 'open everything' => ['@media{a{b:c([{"'];
    }

    #[DataProvider('stabilityProvider')]
    public function testRenderedCssIsReadTheSameWayAgain(string $css): void
    {
        $formatted = (string) $this->parse($css);
        $minified = $this->parse($css)->minify();

        $this->assertSame($formatted, (string) $this->parse($formatted));
        $this->assertSame($minified, $this->parse($formatted)->minify());
        $this->assertSame($minified, $this->parse($minified)->minify());
    }

    public function testKeyframesAndRulesInUnexpectedPlacesAreKept(): void
    {
        $this->assertParsedAs('@keyframes a{color:red;@media print{b:c}}', '@keyframes a { color: red; @media print { b: c } }');
    }

    public function testCustomAtRuleClasses(): void
    {
        $theme = new class ('theme') extends AT_RULE {
        };
        $parser = new CSSParser(new NodeFactory(['@Theme' => $theme::class]));

        $this->assertInstanceOf($theme::class, $parser->parse('@theme { --a: 1 }')->childNodes()[0]);
    }

    public function testCustomClassesMustBeAtRules(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new NodeFactory(['theme' => stdClass::class]);
    }

    public function testEmptyInput(): void
    {
        $this->assertSame('', (string) $this->parse(''));
        $this->assertSame([], $this->parse("  \n ")->childNodes());
    }
}
