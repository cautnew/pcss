<?php

declare(strict_types=1);

namespace CN\PCSS\Parser;

use CN\PCSS\Core\AT_RULE;
use CN\PCSS\Core\BLOCK;
use CN\PCSS\Core\COMMENT;
use CN\PCSS\Core\KEYFRAMES;
use CN\PCSS\Core\NODE;
use CN\PCSS\Core\RULE;
use CN\PCSS\Core\STYLESHEET;
use CN\PCSS\Query\Selector;
use CN\PCSS\Values\Value;

/**
 * Builds the tree of a stylesheet from its tokens, as CSS Syntax Module Level 3
 * describes, nested rules included. Nothing is thrown and nothing is lost: what
 * is not understood is kept as RAW.
 */
final class StylesheetReader
{
    public function __construct(private readonly NodeFactory $factory)
    {
    }

    public function read(string $css): STYLESHEET
    {
        $stream = new TokenStream((new Tokenizer())->tokenize(Tokenizer::preprocess($css)));
        $stylesheet = $this->factory->createStylesheet();

        while (($token = $stream->peek()) !== null) {
            $node = match ($token->type) {
                TokenType::Whitespace, TokenType::Cdo, TokenType::Cdc => $this->skip($stream),
                TokenType::Comment => $this->readComment($stream),
                TokenType::AtKeyword => $this->readAtRule($stream, nested: false),
                default => $this->readTopLevelRule($stream),
            };

            if ($node !== null) {
                $stylesheet->appendParsed($node);
            }
        }

        return $stylesheet;
    }

    /** The content of a block whose "{" has been taken, up to its "}". */
    private function readBlock(TokenStream $stream, BLOCK $block): void
    {
        while (($token = $stream->peek()) !== null) {
            if ($token->type === TokenType::CloseBrace) {
                $stream->next();

                return;
            }

            $node = match ($token->type) {
                TokenType::Whitespace, TokenType::Semicolon => $this->skip($stream),
                TokenType::Comment => $this->readComment($stream),
                TokenType::AtKeyword => $this->readAtRule($stream, nested: true),
                default => $this->startsRule($stream)
                    ? $this->readNestedRule($stream, $block)
                    : $this->readDeclaration($stream),
            };

            if ($node !== null) {
                $block->appendParsed($node);
            }
        }
    }

    private function skip(TokenStream $stream): null
    {
        $stream->next();

        return null;
    }

    private function readComment(TokenStream $stream): COMMENT
    {
        return $this->factory->createComment(substr((string) $stream->next()?->text, 2, -2));
    }

    private function readAtRule(TokenStream $stream, bool $nested): AT_RULE
    {
        $name = Tokens::terminateEscape(substr((string) $stream->next()?->text, 1));
        $stops = [TokenType::OpenBrace, TokenType::Semicolon];

        if ($nested) {
            $stops[] = TokenType::CloseBrace;
        }

        $prelude = Tokens::toString(Tokens::clean($this->consumeUntil($stream, $stops)));
        $end = $stream->peek()?->type;

        if ($end === TokenType::OpenBrace || $end === TokenType::Semicolon) {
            $stream->next();
        }

        $atRule = $this->factory->createAtRule($name, $prelude, $end === TokenType::OpenBrace);

        if ($atRule->hasBlock()) {
            $this->readBlock($stream, $atRule);
        }

        return $atRule;
    }

    /** A rule at the top of the stylesheet, where ";" and "}" do not end anything. */
    private function readTopLevelRule(TokenStream $stream): NODE
    {
        $prelude = $this->consumeUntil($stream, [TokenType::OpenBrace]);
        $hasBlock = $stream->next() !== null;

        if ($this->isBroken($prelude)) {
            $content = $hasBlock ? $this->consumeUntil($stream, [TokenType::CloseBrace]) : [];
            $stream->next();

            return $this->factory->createRaw(trim(Tokens::toString($prelude) . '{' . Tokens::toString($content) . '}'));
        }

        $rule = $this->factory->createRule($this->selectors($prelude));

        if ($hasBlock) {
            $this->readBlock($stream, $rule);
        }

        return $rule;
    }

    private function readNestedRule(TokenStream $stream, BLOCK $parent): RULE
    {
        $selectors = $this->selectors($this->consumeUntil($stream, [TokenType::OpenBrace]));
        $stream->next();

        $rule = $parent instanceof KEYFRAMES
            ? $this->factory->createKeyframe($selectors)
            : $this->factory->createRule($selectors);
        $this->readBlock($stream, $rule);

        return $rule;
    }

    /** A declaration, or RAW when it has no name followed by ":". */
    private function readDeclaration(TokenStream $stream): NODE
    {
        $tokens = $this->consumeUntil($stream, [TokenType::Semicolon, TokenType::CloseBrace]);
        $colon = 1;

        while (($tokens[$colon] ?? null)?->isSpace() === true) {
            $colon++;
        }

        $name = $tokens[0] ?? null;

        if ($name?->type !== TokenType::Ident || ($tokens[$colon] ?? null)?->type !== TokenType::Colon) {
            return $this->factory->createRaw(Tokens::toString(Tokens::trim($tokens)));
        }

        [$value, $important] = Tokens::extractImportant(Tokens::clean(array_slice($tokens, $colon + 1)));

        return $this->factory->createDeclaration($name->text, Value::fromTokens($value), $important);
    }

    /**
     * Take tokens up to one of the stops found outside parentheses, brackets and
     * braces, without taking the stop. What is left open at the end is closed.
     *
     * @param list<TokenType> $stops
     * @return list<Token>
     */
    private function consumeUntil(TokenStream $stream, array $stops): array
    {
        $nesting = new Nesting();
        $tokens = [];

        while (($token = $stream->peek()) !== null) {
            if ($nesting->isTopLevel() && in_array($token->type, $stops, true)) {
                return $tokens;
            }

            $stream->next();
            $nesting->track($token);
            $tokens[] = $token;
        }

        return [...$tokens, ...$nesting->closingTokens()];
    }

    /** Whether a "{" comes before the item ends. Custom properties may hold braces. */
    private function startsRule(TokenStream $stream): bool
    {
        if ($this->startsCustomProperty($stream)) {
            return false;
        }

        $nesting = new Nesting();

        for ($offset = 0; ($token = $stream->peek($offset)) !== null; $offset++) {
            if ($nesting->isTopLevel()) {
                if ($token->type === TokenType::OpenBrace) {
                    return true;
                }

                if ($token->type === TokenType::Semicolon || $token->type === TokenType::CloseBrace) {
                    return false;
                }
            }

            $nesting->track($token);
        }

        return false;
    }

    private function startsCustomProperty(TokenStream $stream): bool
    {
        $name = $stream->peek();

        if ($name?->type !== TokenType::Ident || !str_starts_with($name->text, '--')) {
            return false;
        }

        $offset = 1;

        while ($stream->peek($offset)?->isSpace() === true) {
            $offset++;
        }

        return $stream->peek($offset)?->type === TokenType::Colon;
    }

    /**
     * Whether the text before a "{" cannot be a list of selectors.
     *
     * @param list<Token> $prelude
     */
    private function isBroken(array $prelude): bool
    {
        $nesting = new Nesting();

        foreach ($prelude as $token) {
            if ($nesting->isTopLevel() && ($token->type === TokenType::Semicolon || $token->type === TokenType::CloseBrace)) {
                return true;
            }

            $nesting->track($token);
        }

        return Tokens::clean($prelude) === [];
    }

    /**
     * @param list<Token> $prelude
     * @return list<string>
     */
    private function selectors(array $prelude): array
    {
        $selectors = array_map(Selector::normalize(...), Tokens::splitByComma($prelude));

        // A list with an empty item is invalid as a whole: keep it as written.
        return in_array('', $selectors, true) ? [Selector::normalize($prelude)] : $selectors;
    }
}
