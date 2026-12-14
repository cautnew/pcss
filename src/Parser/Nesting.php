<?php

declare(strict_types=1);

namespace CN\PCSS\Parser;

/**
 * Follows the parentheses, brackets and braces opened in a sequence of tokens.
 */
final class Nesting
{
    /** @var list<TokenType> What closes each block still open, the outermost first. */
    private array $closers = [];

    public function isTopLevel(): bool
    {
        return $this->closers === [];
    }

    public function track(Token $token): void
    {
        if ($token->type === end($this->closers)) {
            array_pop($this->closers);
        } elseif (($closer = $token->closedBy()) !== null) {
            $this->closers[] = $closer;
        }
    }

    /** @return list<Token> The tokens that close everything still open. */
    public function closingTokens(): array
    {
        return array_map(
            fn (TokenType $type) => new Token($type, match ($type) {
                TokenType::CloseBrace => '}',
                TokenType::CloseBracket => ']',
                default => ')',
            }),
            array_reverse($this->closers),
        );
    }
}
