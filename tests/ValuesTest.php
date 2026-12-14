<?php

declare(strict_types=1);

namespace CN\PCSS\Tests;

use CN\PCSS\Exceptions\InvalidValueException;
use CN\PCSS\PCSS;
use CN\PCSS\Values\Color;
use CN\PCSS\Values\Dimension;
use CN\PCSS\Values\NamedColors;
use CN\PCSS\Values\Value;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ValuesTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function colorProvider(): iterable
    {
        yield 'short hex' => ['#06f', '#0066ff'];
        yield 'hex with alpha' => ['#0D6EFD80', '#0d6efd80'];
        yield 'short hex with alpha' => ['#f008', '#ff000088'];
        yield 'name' => ['RebeccaPurple', '#663399'];
        yield 'transparent' => ['transparent', '#00000000'];
        yield 'rgb' => ['rgb(13, 110, 253)', '#0d6efd'];
        yield 'rgb percentages' => ['rgb(100% 0% 0%)', '#ff0000'];
        yield 'rgba' => ['rgba(13,110,253,.5)', '#0d6efd80'];
        yield 'modern alpha' => ['rgb(13 110 253 / 50%)', '#0d6efd80'];
        yield 'hsl' => ['hsl(0, 100%, 50%)', '#ff0000'];
        yield 'hsl modern' => ['hsl(120deg 100% 25%)', '#008000'];
        yield 'hsl turns' => ['hsl(0.5turn 100% 50%)', '#00ffff'];
        yield 'hsl negative hue' => ['hsl(-120 100% 50%)', '#0000ff'];
        yield 'hwb' => ['hwb(0 0% 0%)', '#ff0000'];
        yield 'hwb gray' => ['hwb(90 50% 50%)', '#808080'];
        yield 'none' => ['rgb(none 0 0)', '#000000'];
    }

    #[DataProvider('colorProvider')]
    public function testColorNotations(string $css, string $hex): void
    {
        $color = Color::parse($css);

        $this->assertSame($hex, $color->toHex());
        $this->assertSame(strtolower($css) === 'rebeccapurple' ? 'rebeccapurple' : $css, (string) $color);
    }

    /** @return iterable<string, array{string}> */
    public static function notColorProvider(): iterable
    {
        yield 'word' => ['solid'];
        yield 'long hex' => ['#1234567'];
        yield 'variables' => ['rgb(var(--a), 0.5)'];
        yield 'calc' => ['rgb(calc(1) 0 0)'];
        yield 'too few channels' => ['rgb(1, 2)'];
        yield 'alpha without slash' => ['rgb(1 2 3 4)'];
        yield 'current color' => ['currentColor'];
        yield 'other space' => ['oklch(62% 0.19 259)'];
    }

    #[DataProvider('notColorProvider')]
    public function testWhatIsNotAColor(string $css): void
    {
        $this->assertNull(Color::tryParse($css));

        $this->expectException(InvalidValueException::class);
        Color::parse($css);
    }

    public function testThereAreAllTheNamedColors(): void
    {
        $this->assertCount(148, NamedColors::all());

        foreach (NamedColors::all() as $name => $hex) {
            $this->assertSame("#{$hex}", Color::named($name)->toHex());
        }
    }

    public function testNotations(): void
    {
        $blue = Color::hex('#0d6efd');

        $this->assertSame('rgb(13, 110, 253)', $blue->toRgb());
        $this->assertSame('hsl(215.75, 98.36%, 52.16%)', $blue->toHsl());
        $this->assertSame('hwb(215.75 5.1% 0.78%)', $blue->toHwb());
        $this->assertSame('rgba(13, 110, 253, 0.25)', $blue->withAlpha(0.25)->toRgb());
        $this->assertSame('#0d6efd', (string) $blue);
        $this->assertSame('rgb(255, 0, 0)', (string) Color::rgb(300, -5, 0));
        $this->assertSame('hsl(120, 100%, 25%)', (string) Color::hsl(120, 100, 25));
        $this->assertSame('hwb(0 0% 0%)', (string) Color::hwb(0, 0, 0));
    }

    public function testColorOperations(): void
    {
        $blue = Color::hex('#0d6efd');
        $red = Color::named('red');

        $this->assertSame('#0257d5', (string) $blue->darken(10));
        $this->assertSame('#408cfd', (string) $blue->lighten(10));
        $this->assertSame('#808080', (string) $red->grayscale());
        $this->assertSame('#00ffff', (string) $red->rotate(180));
        $this->assertSame('#bf4040', (string) $red->desaturate(50));
        $this->assertSame('#808080', (string) Color::hex('#000')->mix(Color::hex('#fff')));
        $this->assertSame('#bf0040', (string) $red->mix(Color::named('blue'), 0.25));
        $this->assertSame('#ff000080', (string) $red->withAlpha(0.5));
        $this->assertSame('#0d6efd', (string) $blue, 'Colors do not change.');
    }

    public function testContrast(): void
    {
        $white = Color::named('white');

        $this->assertSame(21.0, round($white->contrastRatio(Color::named('black')), 2));
        $this->assertSame(4.5, round(Color::hex('#0d6efd')->contrastRatio($white), 2));
        $this->assertTrue(Color::named('navy')->isDark());
        $this->assertFalse(Color::named('yellow')->isDark());
    }

    public function testEqualityAcrossNotations(): void
    {
        $blue = Color::hex('#0d6efd');

        $this->assertTrue($blue->equals(Color::parse('rgb(13, 110, 253)')));
        $this->assertTrue($blue->equals(Color::parse('hsl(216, 98%, 52%)')));
        $this->assertTrue(Color::parse('hsl(216 98% 52%)')->equals($blue));
        $this->assertFalse($blue->equals(Color::parse('#0d6efe')));
        $this->assertFalse($blue->equals($blue->withAlpha(0.5)));
        $this->assertTrue($blue->withAlpha(0.5)->matches($blue));
        $this->assertFalse($blue->matches($blue->withAlpha(0.5)));
    }

    public function testReplaceColorInAnyNotation(): void
    {
        $css = PCSS::parse(<<<'CSS'
            :root { --brand: #0D6EFD }
            .a { color: rgb(13, 110, 253); background: linear-gradient(to right, #0d6efd, white) }
            .b { border: 1px solid hsl(216, 98%, 52%); box-shadow: 0 0 0 1px rgba(13,110,253,.25) }
            .c::after { content: "#0d6efd"; background: url(#0d6efd) }
            CSS)->replaceColor('#0d6efd', 'rebeccapurple');

        $this->assertSame(
            ':root{--brand:rebeccapurple}'
            . '.a{color:rebeccapurple;background:linear-gradient(to right,rebeccapurple,white)}'
            . '.b{border:1px solid rebeccapurple;box-shadow:0 0 0 1px rgba(102,51,153,0.25)}'
            . '.c::after{content:"#0d6efd";background:url(#0d6efd)}',
            $css->minify(),
        );
    }

    public function testATranslucentSearchReplacesOnlyThatOpacity(): void
    {
        $rule = PCSS::rule('.a', ['color' => '#000', 'background' => 'rgba(0, 0, 0, 0.5)'])
            ->replaceColor('rgba(0, 0, 0, 0.5)', 'white');

        $this->assertSame(['color' => '#000', 'background' => 'white'], $rule->getAttributes());
    }

    public function testWordsAreColorsOnlyWhereColorsGo(): void
    {
        $rule = PCSS::rule('.a', [
            'font-family' => 'Tan, serif',
            'animation-name' => 'gold',
            'border-top' => '1px solid tan',
            '--accent' => 'gold',
            '-webkit-tap-highlight-color' => 'tan',
            'border-image' => 'linear-gradient(navy, transparent) 1',
        ]);

        $this->assertSame(['tan', 'gold', 'tan', 'navy'], array_map(strval(...), $rule->colors()));
    }

    public function testMapColorsCanReturnAnyValue(): void
    {
        $rule = PCSS::rule('.a', ['border' => '1px solid #ff0000', 'color' => 'blue'])
            ->mapColors(static fn (Color $color) => $color->equals(Color::named('red')) ? 'var(--danger)' : $color);

        $this->assertSame(['border' => '1px solid var(--danger)', 'color' => 'blue'], $rule->getAttributes());
    }

    public function testColorsInsideFunctionsThatUseVariables(): void
    {
        $value = Value::parse('rgb(var(--a, red), 0.5) var(--b, #000)');

        $this->assertSame(['red', '#000'], array_map(strval(...), $value->colors()));
    }

    /** @return iterable<string, array{Dimension, string}> */
    public static function dimensionProvider(): iterable
    {
        yield 'px to rem' => [Dimension::px(24)->toRem(), '1.5rem'];
        yield 'px to rem with another root' => [Dimension::px(15)->toRem(10), '1.5rem'];
        yield 'rem to rem' => [Dimension::rem(2)->toRem(), '2rem'];
        yield 'rem to px' => [Dimension::rem(1.5)->toPx(), '24px'];
        yield 'em to px' => [Dimension::em(2)->toPx(10), '20px'];
        yield 'inches' => [Dimension::parse('1in')->toPx(), '96px'];
        yield 'centimeters' => [Dimension::parse('1in')->convertTo('cm'), '2.54cm'];
        yield 'points' => [Dimension::parse('72pt')->convertTo('PX'), '96px'];
        yield 'seconds' => [Dimension::parse('1.5s')->convertTo('ms'), '1500ms'];
        yield 'turns' => [Dimension::parse('.5turn')->convertTo('deg'), '180deg'];
        yield 'add' => [Dimension::px(10)->add(5), '15px'];
        yield 'add another unit' => [Dimension::px(4)->add(Dimension::parse('1pc')), '20px'];
        yield 'subtract' => [Dimension::percent(50)->subtract(12.5), '37.5%'];
        yield 'multiply' => [Dimension::vw(10)->multiply(1.5), '15vw'];
        yield 'divide' => [Dimension::vh(10)->divide(3), '3.33333vh'];
        yield 'plain number' => [Dimension::of(1.5)->multiply(-2), '-3'];
        yield 'exponent' => [Dimension::parse('1e3PX'), '1000px'];
        yield 'negative zero' => [Dimension::parse('-0.000001px'), '0px'];
    }

    #[DataProvider('dimensionProvider')]
    public function testDimensions(Dimension $dimension, string $expected): void
    {
        $this->assertSame($expected, (string) $dimension);
    }

    /** @return iterable<string, array{callable(): mixed}> */
    public static function invalidDimensionProvider(): iterable
    {
        yield 'em to rem' => [static fn () => Dimension::em(1)->toRem()];
        yield 'percentage to px' => [static fn () => Dimension::percent(1)->toPx()];
        yield 'px to seconds' => [static fn () => Dimension::px(1)->convertTo('s')];
        yield 'division by zero' => [static fn () => Dimension::px(1)->divide(0)];
        yield 'zero root' => [static fn () => Dimension::px(1)->toRem(0)];
        yield 'bad unit' => [static fn () => Dimension::of(1, 'px;')];
        yield 'not a measure' => [static fn () => Dimension::parse('auto')];
        yield 'infinity' => [static fn () => (string) Dimension::of(INF)];
    }

    #[DataProvider('invalidDimensionProvider')]
    public function testInvalidDimensions(callable $operation): void
    {
        $this->expectException(InvalidValueException::class);

        $operation();
    }

    public function testMapDimensions(): void
    {
        $css = PCSS::parse(<<<'CSS'
            .a { margin: 8px -16px 0 1.5px; width: calc(100% - 32px); color: hsl(0, 100%, 50%) }
            @media (min-width: 768px) { .a { padding: var(--x, 16px) } }
            @font-face { unicode-range: U+0000-00FF }
            CSS)->mapDimensions(static fn (Dimension $size) => $size->unit === 'px' ? $size->toRem() : $size);

        $this->assertSame(
            '.a{margin:0.5rem -1rem 0 0.09375rem;width:calc(100% - 2rem);color:hsl(0,100%,50%)}'
            . '@media (min-width:768px){.a{padding:var(--x,1rem)}}'
            . '@font-face{unicode-range:U+0000-00FF}',
            $css->minify(),
        );
    }

    public function testMeasuresThatStayTheSameAreNotRewritten(): void
    {
        $rule = PCSS::rule('.a', ['margin' => '.5em 0'])->mapDimensions(static fn (Dimension $size) => $size->multiply(1));

        $this->assertSame('.5em 0', $rule->getAttribute('margin'));
    }

    public function testCollectColorsAndMeasures(): void
    {
        $stylesheet = PCSS::parse('.a { color: red; border: 2px solid #000 } .b { margin: 1em auto 50% }');

        $this->assertSame(['red', '#000'], array_map(strval(...), $stylesheet->colors()));
        $this->assertSame(['2px', '1em', '50%'], array_map(strval(...), $stylesheet->dimensions()));
    }
}
