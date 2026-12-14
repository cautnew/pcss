<?php

declare(strict_types=1);

namespace CN\PCSS\Parser;

use RuntimeException;

/**
 * Splits CSS into tokens, following CSS Syntax Module Level 3. Comments are kept.
 *
 * The texts of the tokens, joined, give back the CSS, so what is not changed is
 * rendered as written. Strings, comments and url() left open at the end are
 * closed, as browsers do.
 */
final class Tokenizer
{
    private const BYTE_ORDER_MARK = "\u{FEFF}";

    private const PATTERN = <<<'REGEX'
        ~
        (?(DEFINE)
            (?<escape> \\ (?: [0-9a-fA-F]{1,6} [ \t\n]? | [^\n0-9a-fA-F] ) )
            (?<name>   (?: [a-zA-Z0-9_\x80-\xFF-]++ | (?&escape) ) )
            (?<ident>  (?: -- | -? (?: [a-zA-Z_\x80-\xFF] | (?&escape) ) ) (?&name)*+ )
            (?<number> [+-]? (?: \d*+ \. \d++ | \d++ ) (?: [eE] [+-]? \d++ )? )
        )
        (?:
            /\* [\s\S]*? \*/                                          (*MARK:Comment)
          | /\* [\s\S]*+                                              (*MARK:UnterminatedComment)
          | [ \t\n]++                                                 (*MARK:Whitespace)
          | " (?: [^"\\\n]++ | \\ [\s\S] )*+ "                        (*MARK:QuotedString)
          | ' (?: [^'\\\n]++ | \\ [\s\S] )*+ '                        (*MARK:QuotedString)
          | " (?: [^"\\\n]++ | \\ [\s\S] )*+ \\? \z                   (*MARK:UnterminatedString)
          | ' (?: [^'\\\n]++ | \\ [\s\S] )*+ \\? \z                   (*MARK:UnterminatedString)
          | ["'] (?: [^"'\\\n]++ | \\ [\s\S] | (?!\n) ["'] )*+        (*MARK:BadString)
          | (?i:url) \( [ \t\n]*+ (?! ["'] )
                (?: [^"'()\\ \t\n]++ | (?&escape) )*+ [ \t\n]*+ \)    (*MARK:Url)
          | (?i:url) \( [ \t\n]*+ (?! ["'] ) (?: [^)\\]++ | \\ [\s\S] )*+ \)     (*MARK:BadUrl)
          | (?i:url) \( [ \t\n]*+ (?! ["'] ) (?: [^)\\]++ | \\ [\s\S] )*+ \\?    (*MARK:UnterminatedUrl)
          | -->                                                       (*MARK:Cdc)
          | <!--                                                      (*MARK:Cdo)
          | (?&number) %                                              (*MARK:Percentage)
          | (?&number) (?&ident)                                      (*MARK:Dimension)
          | (?&number)                                                (*MARK:Number)
          | @ (?&ident)                                               (*MARK:AtKeyword)
          | (?&ident) \(                                              (*MARK:FunctionName)
          | (?&ident)                                                 (*MARK:Ident)
          | \# (?&name)++                                             (*MARK:Hash)
          | \(                                                        (*MARK:OpenParen)
          | \)                                                        (*MARK:CloseParen)
          | \[                                                        (*MARK:OpenBracket)
          | \]                                                        (*MARK:CloseBracket)
          | \{                                                        (*MARK:OpenBrace)
          | \}                                                        (*MARK:CloseBrace)
          | ,                                                         (*MARK:Comma)
          | :                                                         (*MARK:Colon)
          | ;                                                         (*MARK:Semicolon)
          | [\s\S]                                                    (*MARK:Delim)
        )
        ~xA
        REGEX;

    /** Normalize line breaks and remove the byte order mark, as the specification asks. */
    public static function preprocess(string $css): string
    {
        if (str_starts_with($css, self::BYTE_ORDER_MARK)) {
            $css = substr($css, strlen(self::BYTE_ORDER_MARK));
        }

        return str_replace(["\r\n", "\r", "\f", "\0"], ["\n", "\n", "\n", "\u{FFFD}"], $css);
    }

    /**
     * @param string $css Preprocessed CSS.
     * @return list<Token>
     */
    public function tokenize(string $css): array
    {
        $tokens = [];
        $length = strlen($css);

        for ($offset = 0; $offset < $length; $offset += strlen($text)) {
            if (preg_match(self::PATTERN, $css, $match, 0, $offset) !== 1) {
                throw new RuntimeException('Could not read the CSS: ' . preg_last_error_msg());
            }

            $text = $match[0];
            $tokens[] = $this->createToken($match['MARK'] ?? 'Delim', $text, $offset + strlen($text) === $length);
        }

        return $tokens;
    }

    private function createToken(string $mark, string $text, bool $isLast): Token
    {
        return match ($mark) {
            'UnterminatedComment' => new Token(TokenType::Comment, "{$text}*/"),
            'UnterminatedString' => new Token(TokenType::QuotedString, $this->withoutLoneBackslash($text) . $text[0]),
            'UnterminatedUrl' => new Token(TokenType::BadUrl, $this->withoutLoneBackslash($text) . ')'),
            // A backslash at the very end would escape whatever is rendered after it.
            'Delim' => new Token(TokenType::Delim, $text === '\\' && $isLast ? "\u{FFFD}" : $text),
            default => new Token(TokenType::from($mark), $text),
        };
    }

    private function withoutLoneBackslash(string $text): string
    {
        $backslashes = strlen($text) - strlen(rtrim($text, '\\'));

        return $backslashes % 2 === 0 ? $text : substr($text, 0, -1);
    }
}
