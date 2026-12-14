<?php

declare(strict_types=1);

namespace CN\PCSS\Tests;

use CN\PCSS\Exceptions\InvalidValueException;
use CN\PCSS\PCSS;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What comes from users must not be able to write other rules or declarations. */
final class SecurityTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function unsafeValueProvider(): iterable
    {
        yield 'ends the rule' => ['red; } body { display: none'];
        yield 'another declaration' => ['red; display: none'];
        yield 'closing brace' => ['red }'];
        yield 'opening brace' => ['red {'];
        yield 'braces in a function' => ['a({)'];
        yield 'open string' => ['"abc'];
        yield 'open comment' => ['red /*'];
        yield 'open parenthesis' => ['calc(1px'];
        yield 'open url' => ['url(a'];
        yield 'bad url' => ['url(a b)'];
        yield 'bad string' => ["'a\nb"];
        yield 'stray parenthesis' => ['a)'];
        yield 'mismatched' => ['(]'];
        yield 'backslash' => ['red\\'];
        yield 'important elsewhere' => ['red !important blue'];
        yield 'html comment' => ['<!--'];
        yield 'empty' => [''];
        yield 'only a comment' => ['/**/'];
    }

    #[DataProvider('unsafeValueProvider')]
    public function testUnsafeValuesAreRefused(string $value): void
    {
        $this->expectException(InvalidValueException::class);

        PCSS::rule('.a')->setAttribute('color', $value);
    }

    /** @return iterable<string, array{string}> */
    public static function safeValueProvider(): iterable
    {
        yield 'semicolon in a string' => ['"a;}{"'];
        yield 'semicolon in a url' => ['url(data:x;base64,eyJ9)'];
        yield 'functions' => ['calc(100% - (2px + var(--a, 1px)))'];
        yield 'attribute block' => ['[full-start] minmax(1em, 1fr) [full-end]'];
    }

    #[DataProvider('safeValueProvider')]
    public function testSafeValuesAreAccepted(string $value): void
    {
        $this->assertSame($value, PCSS::rule('.a', ['content' => $value])->getAttribute('content'));
    }

    /** @return iterable<string, array{callable(): mixed}> */
    public static function unsafeNameProvider(): iterable
    {
        yield 'property' => [static fn () => PCSS::declaration('a: b; c', 'd')];
        yield 'empty property' => [static fn () => PCSS::declaration('', 'd')];
        yield 'at-rule name' => [static fn () => PCSS::atRule('a b')];
        yield 'at-rule prelude' => [static fn () => PCSS::media('print { } body')];
        yield 'selector' => [static fn () => PCSS::rule('a{} body')];
        yield 'keyframe step' => [static fn () => PCSS::keyframes('a', ['from{}' => []])];
        yield 'empty animation name' => [static fn () => PCSS::keyframes('')];
        yield 'comment' => [static fn () => PCSS::comment('*/ body {}')];
        yield 'import media' => [static fn () => PCSS::import('a.css', '; body {}')];
    }

    #[DataProvider('unsafeNameProvider')]
    public function testUnsafeNamesAreRefused(callable $create): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $create();
    }

    public function testQuotedAnimationNamesAndUrlsStayQuoted(): void
    {
        $this->assertSame('@keyframes "a{}"{}', PCSS::keyframes('a{}')->minify());
        $this->assertSame('@import url("a\\") }.css");', PCSS::import('a") }.css')->minify());
    }

    public function testTheStyleElementCannotBeClosed(): void
    {
        $css = PCSS::rule('.a', ['content' => '"</STYLE><script>"']);

        $this->assertStringNotContainsStringIgnoringCase('</style', (string) $css);
        $this->assertStringNotContainsStringIgnoringCase('</style', $css->minify());
    }
}
