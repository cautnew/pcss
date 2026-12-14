<?php

declare(strict_types=1);

namespace CN\PCSS\Tests;

use CN\PCSS\Parser\Token;
use CN\PCSS\Parser\Tokenizer;
use CN\PCSS\Parser\Tokens;
use CN\PCSS\Parser\TokenType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TokenizerTest extends TestCase
{
    /** @return list<Token> */
    private function tokenize(string $css): array
    {
        return (new Tokenizer())->tokenize($css);
    }

    /** @return iterable<string, array{string}> */
    public static function losslessProvider(): iterable
    {
        yield 'selectors and numbers' => ['a.b#c > d { e: -1.5em 50% +2 .5e3px !important; }'];
        yield 'custom properties' => ['--x:{a:b;c}; --1: 2'];
        yield 'urls' => ['url( data:image/svg+xml;utf8,%3Csvg%3E ) url("a b.png") URL(x) url(a b)'];
        yield 'strings and comments' => ['"a \" b" \'c\' /* ; { } */ <!-- -->'];
        yield 'escapes' => ['.w-1\/2 .hover\:x:hover .\32 xl @media U+0000-00FF'];
        yield 'bad string' => ["content:'broken\nnext"];
        yield 'non ascii' => ['ação { grid-area: cabeçalho }'];
    }

    #[DataProvider('losslessProvider')]
    public function testTheTextsOfTheTokensGiveBackTheCss(string $css): void
    {
        $this->assertSame($css, Tokens::toString($this->tokenize($css)));
    }

    /** @return iterable<string, array{string, string}> */
    public static function unterminatedProvider(): iterable
    {
        yield 'string' => ['a: "b', 'a: "b"'];
        yield 'single quoted string' => ["a: 'b", "a: 'b'"];
        yield 'string ending in a backslash' => ['a: "b\\', 'a: "b"'];
        yield 'comment' => ['a /* b', 'a /* b*/'];
        yield 'url' => ['url(a', 'url(a)'];
        yield 'url ending in a backslash' => ['url(a\\', 'url(a)'];
        yield 'escaped parenthesis' => ['url(a\)', 'url(a\))'];
        yield 'lone backslash' => ['a\\', "a\u{FFFD}"];
    }

    #[DataProvider('unterminatedProvider')]
    public function testWhatIsLeftOpenIsClosed(string $css, string $expected): void
    {
        $this->assertSame($expected, Tokens::toString($this->tokenize($css)));
    }

    public function testTokenTypes(): void
    {
        $types = array_map(
            static fn (Token $token) => $token->type,
            $this->tokenize('@media rgb( #a .5px 2% 3 "s" url(x)'),
        );

        $this->assertSame([
            TokenType::AtKeyword, TokenType::Whitespace,
            TokenType::FunctionName, TokenType::Whitespace,
            TokenType::Hash, TokenType::Whitespace,
            TokenType::Dimension, TokenType::Whitespace,
            TokenType::Percentage, TokenType::Whitespace,
            TokenType::Number, TokenType::Whitespace,
            TokenType::QuotedString, TokenType::Whitespace,
            TokenType::Url,
        ], $types);
    }

    public function testLineBreaksAndByteOrderMarkAreNormalized(): void
    {
        $this->assertSame("a\nb\nc\nd", Tokenizer::preprocess("\u{FEFF}a\r\nb\rc\fd"));
    }

    public function testLargeInputIsRead(): void
    {
        $css = '"' . str_repeat('ab\\"', 100000) . '" url(data:x,' . str_repeat('A', 200000) . ') /*' . str_repeat('* /', 100000) . '*/';

        $this->assertSame($css, Tokens::toString($this->tokenize($css)));
    }
}
