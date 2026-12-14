<?php

declare(strict_types=1);

namespace CN\PCSS\Parser;

/**
 * A piece of CSS, with its text exactly as written.
 */
final readonly class Token
{
    public function __construct(
        public TokenType $type,
        public string $text,
    ) {
    }

    public function isDelim(string $character): bool
    {
        return $this->type === TokenType::Delim && $this->text === $character;
    }

    /** Whether it only separates other tokens. */
    public function isSpace(): bool
    {
        return $this->type === TokenType::Whitespace || $this->type === TokenType::Comment;
    }

    /** The type of the token that closes what this one opens, or null if it opens nothing. */
    public function closedBy(): ?TokenType
    {
        return match ($this->type) {
            TokenType::OpenBrace => TokenType::CloseBrace,
            TokenType::OpenBracket => TokenType::CloseBracket,
            TokenType::OpenParen, TokenType::FunctionName => TokenType::CloseParen,
            default => null,
        };
    }
}
