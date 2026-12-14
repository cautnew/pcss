<?php

declare(strict_types=1);

namespace CN\PCSS\Parser;

/**
 * Operations on a list of tokens, such as those of a value or of a selector.
 */
final class Tokens
{
    /** @param list<Token> $tokens */
    public static function toString(array $tokens): string
    {
        return implode('', array_map(fn (Token $token) => $token->text, $tokens));
    }

    /** Whether the text is a single identifier, such as a property or at-rule name. */
    public static function isIdentifier(string $text): bool
    {
        $tokens = (new Tokenizer())->tokenize($text);

        return count($tokens) === 1 && $tokens[0]->type === TokenType::Ident && $tokens[0]->text === $text;
    }

    /**
     * A hexadecimal escape takes the space that follows it, so one at the end of
     * a name gets a space of its own before anything else is written after it.
     */
    public static function terminateEscape(string $text): string
    {
        return preg_match('/(?<!\\\\)(?:\\\\\\\\)*+\\\\[0-9a-f]{1,6}\z/i', $text) === 1 ? "{$text} " : $text;
    }

    /**
     * Turn comments into spaces, collapse the spaces into one and trim the ends.
     *
     * @param list<Token> $tokens
     * @return list<Token>
     */
    public static function clean(array $tokens): array
    {
        $clean = [];
        $pendingSpace = false;

        foreach ($tokens as $token) {
            if ($token->isSpace()) {
                $pendingSpace = true;
                continue;
            }

            if ($pendingSpace && $clean !== []) {
                $clean[] = self::space($clean[array_key_last($clean)]);
            }

            $text = self::terminateEscape($token->text);
            $clean[] = $text === $token->text ? $token : new Token($token->type, $text);
            $pendingSpace = false;
        }

        $last = $clean === [] ? null : $clean[array_key_last($clean)];

        if ($last !== null && self::needsLineBreak($last)) {
            $clean[] = self::space($last);
        }

        return $clean;
    }

    /**
     * Remove the spaces at the ends, keeping everything else as written.
     *
     * @param list<Token> $tokens
     * @return list<Token>
     */
    public static function trim(array $tokens): array
    {
        $first = 0;
        $end = count($tokens);

        while ($first < $end && $tokens[$first]->type === TokenType::Whitespace) {
            $first++;
        }

        while ($end > $first && $tokens[$end - 1]->type === TokenType::Whitespace) {
            $end--;
        }

        $trimmed = array_slice($tokens, $first, $end - $first);
        $last = $trimmed === [] ? null : $trimmed[array_key_last($trimmed)];

        if ($last !== null && self::needsLineBreak($last)) {
            $trimmed[] = self::space($last);
        }

        return $trimmed;
    }

    /**
     * Split at the commas outside parentheses and brackets.
     *
     * @param list<Token> $tokens
     * @return list<list<Token>> Each part cleaned.
     */
    public static function splitByComma(array $tokens): array
    {
        $nesting = new Nesting();
        $parts = [];
        $part = [];

        foreach ($tokens as $token) {
            if ($token->type === TokenType::Comma && $nesting->isTopLevel()) {
                $parts[] = self::clean($part);
                $part = [];
                continue;
            }

            $nesting->track($token);
            $part[] = $token;
        }

        $parts[] = self::clean($part);

        return $parts;
    }

    /**
     * @param list<Token> $tokens The cleaned tokens of a value.
     * @return array{list<Token>, bool} The value without "!important", and whether it had it.
     */
    public static function extractImportant(array $tokens): array
    {
        $index = count($tokens) - 1;

        if ($index < 1 || strcasecmp($tokens[$index]->text, 'important') !== 0) {
            return [$tokens, false];
        }

        if ($tokens[--$index]->type === TokenType::Whitespace) {
            --$index;
        }

        if ($index < 0 || !$tokens[$index]->isDelim('!')) {
            return [$tokens, false];
        }

        return [self::clean(array_slice($tokens, 0, $index)), true];
    }

    private static function space(Token $previous): Token
    {
        return new Token(TokenType::Whitespace, self::needsLineBreak($previous) ? "\n" : ' ');
    }

    /**
     * A line break ends a broken string, and after a "\" it does not escape
     * anything. Turning it into a space, or removing it, would change both.
     */
    private static function needsLineBreak(Token $token): bool
    {
        return $token->type === TokenType::BadString || $token->isDelim('\\');
    }
}
