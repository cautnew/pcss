<?php

declare(strict_types=1);

namespace CN\PCSS\Tests;

use CN\PCSS\Core\RULE;
use CN\PCSS\Core\STYLESHEET;
use CN\PCSS\Exceptions\InvalidSelectorException;
use CN\PCSS\PCSS;
use CN\PCSS\Query\Selector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SearchTest extends TestCase
{
    private function stylesheet(): STYLESHEET
    {
        return PCSS::parse(<<<'CSS'
            .btn { color: red }
            .btn-primary { color: blue }
            .card > .btn:hover, a[type=submit] { color: green }
            .btn, .link { margin: 0 }
            .menu { .btn { z-index: 1 } &:before { content: "" } }
            @media print { .btn { display: none } }
            @keyframes btn { from { opacity: 0 } }
            CSS);
    }

    /**
     * @param list<RULE> $rules
     * @return list<string>
     */
    private function selectorsOf(array $rules): array
    {
        return array_map(static fn (RULE $rule) => $rule->getSelector(), $rules);
    }

    public function testFindMatchesWholeSelectorsAtAnyDepth(): void
    {
        $this->assertSame(['.btn', '.btn, .link', '.btn'], $this->selectorsOf($this->stylesheet()->find('.btn')));
    }

    public function testFindAcceptsAListOfSelectors(): void
    {
        $this->assertSame(
            ['.btn-primary', '.btn, .link'],
            $this->selectorsOf($this->stylesheet()->find('.btn-primary, .link')),
        );
    }

    public function testFindResolvesNesting(): void
    {
        $stylesheet = $this->stylesheet();

        $this->assertSame(['.btn'], $this->selectorsOf($stylesheet->find('.menu .btn')));
        $this->assertSame(['&:before'], $this->selectorsOf($stylesheet->find('.menu::before')));
    }

    public function testFindComparesSelectorsHoweverTheyAreWritten(): void
    {
        $this->assertSame(
            ['.card > .btn:hover, a[type=submit]'],
            $this->selectorsOf($this->stylesheet()->find('.card>.btn:hover')),
        );
        $this->assertCount(1, $this->stylesheet()->find("a[ type = 'submit' ]"));
    }

    public function testFindOne(): void
    {
        $stylesheet = $this->stylesheet();

        $this->assertSame('red', $stylesheet->findOne('.btn')?->getAttribute('color'));
        $this->assertNull($stylesheet->findOne('table'));
        $this->assertSame([], $stylesheet->find('table'));
    }

    public function testKeyframeStepsAreNotSelectors(): void
    {
        $this->assertSame([], $this->stylesheet()->find('from'));
    }

    public function testFindUsing(): void
    {
        $stylesheet = $this->stylesheet();

        $this->assertSame(
            ['.btn', '.card > .btn:hover, a[type=submit]', '.btn, .link', '.btn', '.btn'],
            $this->selectorsOf($stylesheet->findUsing('.btn')),
        );
        $this->assertSame(['.card > .btn:hover, a[type=submit]'], $this->selectorsOf($stylesheet->findUsing(':hover')));
        $this->assertSame(['.card > .btn:hover, a[type=submit]'], $this->selectorsOf($stylesheet->findUsing('a')));
        $this->assertSame(['.menu', '.btn', '&:before'], $this->selectorsOf($stylesheet->findUsing('.menu')));
    }

    public function testFindUsingLooksInsideIsAndWhere(): void
    {
        $stylesheet = PCSS::parse(':is(.a, .b) {} :where(.b) {} :not(.b) {}');

        $this->assertSame([':is(.a, .b)', ':where(.b)'], $this->selectorsOf($stylesheet->findUsing('.b')));
    }

    public function testFindUsingTakesOneCompound(): void
    {
        $this->expectException(InvalidSelectorException::class);

        $this->stylesheet()->findUsing('.a .b');
    }

    public function testFindDeclarationsAndAtRules(): void
    {
        $stylesheet = $this->stylesheet();

        $this->assertCount(3, $stylesheet->findDeclarations('COLOR'));
        $this->assertCount(8, $stylesheet->findDeclarations());
        $this->assertCount(1, $stylesheet->findAtRules('@media'));
        $this->assertCount(2, $stylesheet->findAtRules());
    }

    public function testRuleReturnsTheLastExactMatchOrCreatesIt(): void
    {
        $stylesheet = PCSS::parse('.a { color: red } .a, .b {} .a { margin: 0 }');

        $this->assertSame(['margin' => '0', 'color' => 'blue'], $stylesheet->rule('.a', ['color' => 'blue'])->getAttributes());
        $this->assertSame('.a, .b', $stylesheet->rule('.b , .a')->getSelector());
        $this->assertCount(3, $stylesheet->childNodes());

        $new = $stylesheet->rule('.c');
        $this->assertSame($stylesheet, $new->getParent());
        $this->assertCount(4, $stylesheet->childNodes());
    }

    public function testRuleChangesNothingWhenADeclarationIsRefused(): void
    {
        $stylesheet = new STYLESHEET();

        try {
            $stylesheet->rule('.a', ['color' => 'red; }']);
            $this->fail('The value should be refused.');
        } catch (\InvalidArgumentException) {
            $this->assertSame([], $stylesheet->childNodes());
        }
    }

    /** @return iterable<string, array{string}> */
    public static function invalidSelectorProvider(): iterable
    {
        yield 'empty' => [''];
        yield 'trailing combinator' => ['a >'];
        yield 'two combinators' => ['a > > b'];
        yield 'block' => ['a {'];
        yield 'injection' => ['a{}b'];
        yield 'semicolon' => ['a;'];
        yield 'dot without a name' => ['.'];
        yield 'colons without a name' => ['::'];
        yield 'open attribute' => ['a['];
        yield 'open function' => [':not(a'];
        yield 'open string' => ['[a="b'];
        yield 'empty item' => ['a,,b'];
        yield 'trailing comma' => ['a,'];
        yield 'type after class' => ['.a[x]div'];
    }

    #[DataProvider('invalidSelectorProvider')]
    public function testInvalidSelectorsAreReported(string $selector): void
    {
        $this->expectException(InvalidSelectorException::class);

        $this->stylesheet()->find($selector);
    }

    /** @return iterable<string, array{string}> */
    public static function validSelectorProvider(): iterable
    {
        yield 'universal' => ['*'];
        yield 'namespace' => ['svg|a'];
        yield 'escaped class' => ['.hover\:bg-blue-500:hover'];
        yield 'escaped digit' => ['.\32 xl\:p-4'];
        yield 'attribute with flag' => ['[data-x="a b" i]'];
        yield 'language attribute' => ['[lang|=en]'];
        yield 'pseudo element' => ['a::-webkit-scrollbar-thumb:hover'];
        yield 'nth child' => ['li:nth-child(2n + 1 of .a)'];
        yield 'has' => ['a:has(> img)'];
        yield 'siblings' => ['a ~ b + c > d e'];
    }

    #[DataProvider('validSelectorProvider')]
    public function testSelectorsAreUnderstood(string $selector): void
    {
        $this->assertSame($selector, (string) Selector::parse($selector));
    }

    public function testSelectorKeys(): void
    {
        $key = static fn (string $selector) => Selector::parse($selector)->key();

        $this->assertSame($key('[type="submit"]'), $key('[type=submit]'));
        $this->assertSame($key("[type='submit' I]"), $key('[type="submit" i]'));
        $this->assertSame($key('a::before'), $key('a:before'));
        $this->assertNotSame($key('.a.b'), $key('.a .b'));
        $this->assertNotSame($key('.A'), $key('.a'));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function nestingProvider(): iterable
    {
        yield 'suffix' => ['&:hover', '.btn', '.btn:hover'];
        yield 'descendant' => ['.icon', '.btn', '.btn .icon'];
        yield 'child' => ['> .icon', '.btn', '.btn > .icon'];
        yield 'ancestor' => ['.dark &', '.btn', '.dark .btn'];
        yield 'twice' => ['& + &', '.btn', '.btn + .btn'];
        yield 'complex parent first' => ['&.on', '.a .b', '.a .b.on'];
        yield 'complex parent later' => ['.dark &', '.a .b', '.dark :is(.a .b)'];
        yield 'element parent glued' => ['.on&', 'button', '.on:is(button)'];
        yield 'ampersand in a string' => ['[data-x="&"]', '.btn', '.btn [data-x="&"]'];
    }

    #[DataProvider('nestingProvider')]
    public function testNesting(string $nested, string $parent, string $expected): void
    {
        $this->assertSame($expected, Selector::nest($nested, $parent));
    }

    public function testResolvedSelectorsCombineEveryParent(): void
    {
        $stylesheet = PCSS::parse('.a, .b { @media print { & > i, &:hover { x: y } } }');
        $nested = $stylesheet->findOne('.b:hover');

        $this->assertSame(['.a > i', '.a:hover', '.b > i', '.b:hover'], $nested?->resolvedSelectors());
    }
}
