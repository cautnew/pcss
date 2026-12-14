<?php

declare(strict_types=1);

namespace CN\PCSS\Parser;

/**
 * A cursor over tokens.
 */
final class TokenStream
{
    private int $position = 0;

    /** @param list<Token> $tokens */
    public function __construct(private readonly array $tokens)
    {
    }

    /** The token $offset places ahead, without consuming it. */
    public function peek(int $offset = 0): ?Token
    {
        return $this->tokens[$this->position + $offset] ?? null;
    }

    public function next(): ?Token
    {
        return $this->tokens[$this->position++] ?? null;
    }
}
