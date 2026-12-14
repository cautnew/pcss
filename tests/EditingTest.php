<?php

declare(strict_types=1);

namespace CN\PCSS\Tests;

use CN\PCSS\Core\DECLARATION;
use CN\PCSS\Core\MEDIA;
use CN\PCSS\Core\RULE;
use CN\PCSS\Core\STYLESHEET;
use CN\PCSS\PCSS;
use CN\PCSS\Values\Color;
use CN\PCSS\Values\Dimension;
use LogicException;
use PHPUnit\Framework\TestCase;

final class EditingTest extends TestCase
{
    public function testSetAttributeAcceptsStringsNumbersObjectsAndParts(): void
    {
        $rule = PCSS::rule('.a')
            ->setAttribute('color', Color::hex('#FFF'))
            ->setAttribute('width', Dimension::percent(50))
            ->setAttribute('z-index', 10)
            ->setAttribute('line-height', 1.5)
            ->setAttribute('margin', [Dimension::px(8), 'auto']);

        $this->assertSame(
            ".a {\n    color: #ffffff;\n    width: 50%;\n    z-index: 10;\n    line-height: 1.5;\n    margin: 8px auto;\n}",
            (string) $rule,
        );
    }

    public function testSetAttributeReplacesTheValueInPlaceAndRemovesDuplicates(): void
    {
        $rule = PCSS::rule('.a');
        $rule->append(PCSS::declaration('color', 'red'), PCSS::declaration('margin', '0'), PCSS::declaration('COLOR', 'blue'));

        $rule->setAttribute('color', 'green');

        $this->assertSame('.a{margin:0;COLOR:green}', $rule->minify());
    }

    public function testImportance(): void
    {
        $rule = PCSS::rule('.a', ['color' => 'red !important']);
        $this->assertSame('red', $rule->getAttribute('color'));

        $rule->setAttribute('color', 'blue');
        $this->assertSame('.a{color:blue!important}', $rule->minify());

        $rule->setAttribute('color', 'blue', important: false);
        $this->assertSame('.a{color:blue}', $rule->minify());

        $rule->setAttribute('color', 'blue ! IMPORTANT');
        $this->assertSame('.a{color:blue!important}', $rule->minify());
    }

    public function testTheImportantDeclarationWins(): void
    {
        $rule = PCSS::parse('.a { color: red !important; color: blue }')->findOne('.a');

        $this->assertSame('red', $rule?->getAttribute('color'));
        $this->assertSame(['color' => 'red'], $rule->getAttributes());
    }

    public function testReadAndRemoveAttributes(): void
    {
        $rule = PCSS::rule('.a', ['border' => '1px solid #ccc', '--Gap' => '4px']);

        $this->assertTrue($rule->hasAttribute('BORDER'));
        $this->assertFalse($rule->hasAttribute('--gap'));
        $this->assertSame('#ccc', (string) $rule->color('border'));
        $this->assertSame('1px', (string) $rule->dimension('border'));
        $this->assertNull($rule->color('margin'));
        $this->assertNull($rule->dimension('margin'));
        $this->assertNull($rule->getAttribute('margin'));

        $this->assertSame([], $rule->removeAttribute('border', '--Gap')->getAttributes());
    }

    public function testNewDeclarationsGoBeforeNestedRules(): void
    {
        $rule = PCSS::parse('.a { b: c; .d {} }')->findOne('.a');

        $this->assertSame('.a{b:c;e:f;.d{}}', $rule?->setAttribute('e', 'f')->minify());
        $this->assertSame('.a{g:h;.d{}}', PCSS::parse('.a { .d {} }')->findOne('.a')?->setAttribute('g', 'h')->minify());
    }

    public function testSelectors(): void
    {
        $rule = PCSS::rule('.a , .b>.c');

        $rule->addSelector('.d', '.a');
        $this->assertSame(['.a', '.b > .c', '.d'], $rule->getSelectors());
        $this->assertTrue($rule->hasSelector('.b>.c'));
        $this->assertFalse($rule->hasSelector('.e'));

        $rule->removeSelector('.b > .c');
        $this->assertSame('.a, .d', $rule->getSelector());

        $this->assertSame('.z', $rule->setSelector(['.z'])->getSelector());

        $this->expectException(LogicException::class);
        $rule->removeSelector('.z');
    }

    public function testStatesAreCreatedAfterTheRule(): void
    {
        $stylesheet = PCSS::parse('.a, .b::after {} .c {}');
        $rule = $stylesheet->findOne('.a');
        $this->assertNotNull($rule);

        $hover = $rule->onHover()->setAttribute('x', 1);
        $focus = $rule->onFocus();
        $rule->onActive();

        $this->assertSame($hover, $rule->onHover());
        $this->assertSame(
            '.a,.b::after{}.a:hover,.b:hover::after{x:1}.a:focus,.b:focus::after{}.a:active,.b:active::after{}.c{}',
            $stylesheet->minify(),
        );
        $this->assertSame($stylesheet, $focus->getParent());
        $this->assertSame('.a::before,.b::after::before', str_replace(' ', '', PCSS::stylesheet(PCSS::rule('.a, .b::after'))->rule('.a, .b::after')->on('::before')->getSelector()));
    }

    public function testStatesNeedAParent(): void
    {
        $this->expectException(LogicException::class);

        PCSS::rule('.a')->onHover();
    }

    public function testMovingNodes(): void
    {
        $a = PCSS::rule('.a');
        $b = PCSS::rule('.b');
        $c = PCSS::rule('.c');
        $stylesheet = PCSS::stylesheet($a, $b, $c);

        $stylesheet->append($a);
        $this->assertSame('.b{}.c{}.a{}', $stylesheet->minify());

        $stylesheet->prepend($a);
        $c->before($a, $c);
        $this->assertSame('.b{}.a{}.c{}', $stylesheet->minify());

        $b->after($c);
        $this->assertSame('.b{}.c{}.a{}', $stylesheet->minify());

        $a->replaceWith($b);
        $this->assertSame('.c{}.b{}', $stylesheet->minify());
        $this->assertNull($a->getParent());

        $b->remove();
        $this->assertSame([$c], $stylesheet->childNodes());
        $this->assertNull($c->nextSibling());
        $this->assertNull($b->previousSibling());
    }

    public function testMovingRulesIntoAMediaQuery(): void
    {
        $stylesheet = PCSS::parse('.a { b: c } .d {}');
        $rule = $stylesheet->findOne('.a');
        $this->assertNotNull($rule);

        $media = new MEDIA('print');
        $rule->replaceWith($media);
        $media->append($rule);

        $this->assertSame('@media print{.a{b:c}}.d{}', $stylesheet->minify());
        $this->assertTrue($stylesheet->contains($rule));
    }

    public function testAStylesheetGivesItsContentAway(): void
    {
        $source = PCSS::parse('.a {} .b {}');
        $target = PCSS::stylesheet(PCSS::rule('.c'))->append($source);

        $this->assertSame('.c{}.a{}.b{}', $target->minify());
        $this->assertSame([], $source->childNodes());
    }

    public function testClonesAreDeepAndDetached(): void
    {
        $stylesheet = PCSS::parse('.btn { color: red; &:hover { color: blue } }');
        $original = $stylesheet->findOne('.btn');
        $this->assertNotNull($original);

        $copy = clone $original;
        $copy->setSelector('.copy')->setAttribute('color', 'green');
        $copy->findDeclarations('color')[1]->setValue('black');

        $this->assertNull($copy->getParent());
        $this->assertSame('.btn{color:red;&:hover{color:blue}}', $original->minify());
        $this->assertSame('.copy{color:green;&:hover{color:black}}', $copy->minify());
    }

    public function testNodesCannotBeMovedIntoThemselves(): void
    {
        $inner = PCSS::rule('.b');
        $outer = PCSS::rule('.a')->append($inner);

        $this->expectException(LogicException::class);
        $inner->append($outer);
    }

    public function testBlocksOnlyHoldWhatCssAllows(): void
    {
        $this->expectExceptionMessage('STYLESHEET cannot hold DECLARATION.');

        PCSS::stylesheet(PCSS::declaration('color', 'red'));
    }

    public function testStatementsHoldNothing(): void
    {
        $this->expectException(LogicException::class);

        PCSS::import('a.css')->append(PCSS::rule('.a'));
    }

    public function testSiblingsNeedAParent(): void
    {
        $this->expectException(LogicException::class);

        PCSS::rule('.a')->after(PCSS::rule('.b'));
    }

    public function testRemoveChildRefusesStrangers(): void
    {
        $this->expectException(LogicException::class);

        (new STYLESHEET())->removeChild(PCSS::rule('.a'));
    }

    public function testBuildingAStylesheet(): void
    {
        $stylesheet = PCSS::stylesheet(
            PCSS::comment('Generated'),
            PCSS::import('a "b".css', 'screen'),
            PCSS::fontFace(['font-family' => '"Inter"', 'src' => 'url(inter.woff2)']),
            PCSS::media('(min-width: 48em)', PCSS::rule('.a', ['display' => 'grid'])),
            PCSS::supports('(display: grid)', PCSS::rule('.a', ['gap' => '1rem'])),
            PCSS::keyframes('fade', ['from' => ['opacity' => 0], 'to' => ['opacity' => 1]]),
            PCSS::atRule('layer', 'base, components', false),
        );

        $this->assertSame(<<<'CSS'
            /* Generated */
            @import url("a \"b\".css") screen;

            @font-face {
                font-family: "Inter";
                src: url(inter.woff2);
            }

            @media (min-width: 48em) {
                .a {
                    display: grid;
                }
            }

            @supports (display: grid) {
                .a {
                    gap: 1rem;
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

            @layer base, components;
            CSS, (string) $stylesheet);
    }

    public function testKeyframeSteps(): void
    {
        $keyframes = PCSS::keyframes('my animation', ['from' => ['opacity' => 0]]);

        $keyframes->step('0%', ['color' => 'red']);
        $keyframes->rule('50%, to')->setAttribute('opacity', 1);

        $this->assertSame('my animation', $keyframes->getAnimationName());
        $this->assertSame('@keyframes "my animation"{from{opacity:0;color:red}50%,to{opacity:1}}', $keyframes->minify());
    }

    public function testKeyframeStepsHaveNoStates(): void
    {
        $this->expectException(LogicException::class);

        PCSS::keyframes('a')->step('from')->onHover();
    }

    public function testMediaQueryAndAnimationNameCanBeChanged(): void
    {
        $media = PCSS::media('print')->setQuery('screen');
        $keyframes = PCSS::keyframes('a')->setAnimationName('b');

        $this->assertSame('@media screen {}', (string) $media);
        $this->assertSame('@keyframes b {}', (string) $keyframes);
    }

    public function testComments(): void
    {
        $comment = PCSS::comment('a');
        $comment->setContent('! keep ');

        $this->assertSame('/*! keep */', (string) $comment);
        $this->assertSame('/*! keep */', PCSS::stylesheet($comment, PCSS::comment('drop'))->minify());
    }

    public function testASingleDeclaration(): void
    {
        $declaration = PCSS::declaration('color', 'red', important: true);

        $this->assertSame('color: red !important;', (string) $declaration);
        $this->assertSame('color:red!important', $declaration->minify());
    }

    public function testRuleRejectsAnEmptySelectorList(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new RULE([]);
    }

    public function testDeclarationsKeepTheirOwnValues(): void
    {
        $declaration = new DECLARATION('margin', '0');

        $this->assertSame('1px', (string) $declaration->setValue('1px')->getValue());
        $this->assertTrue($declaration->setImportant()->isImportant());
    }
}
