<?php

declare(strict_types=1);

namespace CN\PCSS\Values;

use Closure;
use CN\PCSS\Exceptions\InvalidValueException;
use CN\PCSS\Parser\Nesting;
use CN\PCSS\Parser\Token;
use CN\PCSS\Parser\Tokenizer;
use CN\PCSS\Parser\Tokens;
use CN\PCSS\Parser\TokenType;
use Stringable;

/**
 * The value of a declaration, such as "1px solid #ccc". It is immutable, and
 * changing a color or a measure inside it leaves the rest as it was.
 */
final readonly class Value implements Stringable
{
    private const CONVERTIBLE_COLOR_FUNCTIONS = ['rgb', 'rgba', 'hsl', 'hsla', 'hwb'];

    /** The numbers of these are color channels, not measures. */
    private const COLOR_FUNCTIONS = ['rgb', 'rgba', 'hsl', 'hsla', 'hwb', 'color', 'lab', 'lch', 'oklab', 'oklch'];

    /** @param list<Token> $tokens Without comments, trimmed. */
    private function __construct(private array $tokens)
    {
    }

    /**
     * @internal
     *
     * @param list<Token> $tokens Cleaned tokens read by the parser, taken as they are.
     */
    public static function fromTokens(array $tokens): self
    {
        return new self($tokens);
    }

    /**
     * Read a value written by hand or coming from a user. What would end the
     * declaration it is written in, such as "red; } body {", is refused.
     *
     * @throws InvalidValueException
     */
    public static function parse(string $css, bool $allowEmpty = false): self
    {
        $css = Tokenizer::preprocess($css);
        $tokens = (new Tokenizer())->tokenize($css);

        // What was left open has been closed, so the text no longer matches.
        if (Tokens::toString($tokens) !== $css || !self::isSelfContained($tokens)) {
            throw new InvalidValueException("Invalid or unsafe CSS value: {$css}");
        }

        $tokens = Tokens::clean($tokens);

        if ($tokens === [] && !$allowEmpty) {
            throw new InvalidValueException('A CSS value cannot be empty.');
        }

        return new self($tokens);
    }

    /**
     * @param string|int|float|Stringable|array<string|int|float|Stringable> $value
     *        An array holds parts to be separated by spaces.
     * @throws InvalidValueException
     */
    public static function from(string|int|float|Stringable|array $value, bool $allowEmpty = false): self
    {
        return $value instanceof self ? $value : self::parse(self::stringify($value), $allowEmpty);
    }

    /**
     * The colors in the value, in order.
     *
     * @param bool $namedColors Whether words such as "tan" are colors here.
     * @return list<Color>
     */
    public function colors(bool $namedColors = true): array
    {
        return array_column($this->findColors($namedColors), 2);
    }

    /** @return list<Dimension> The numbers with a unit and the percentages, in order. */
    public function dimensions(): array
    {
        return array_column($this->findDimensions(), 1);
    }

    /**
     * @param Closure(Color): (Color|string) $callback Return the color itself to keep it, or
     *        another color or any value, such as "var(--primary)".
     */
    public function mapColors(Closure $callback, bool $namedColors = true): self
    {
        $replacements = [];

        foreach ($this->findColors($namedColors) as [$start, $end, $color]) {
            $new = (string) $callback($color);

            if ($new !== (string) $color) {
                $replacements[] = [$start, $end, $new];
            }
        }

        return $this->replace($replacements);
    }

    /** @param Closure(Dimension): (Dimension|string) $callback */
    public function mapDimensions(Closure $callback): self
    {
        $replacements = [];

        foreach ($this->findDimensions() as [$position, $dimension]) {
            $new = (string) $callback($dimension);

            if ($new !== (string) $dimension) {
                $replacements[] = [$position, $position, $new];
            }
        }

        return $this->replace($replacements);
    }

    public function __toString(): string
    {
        return Tokens::toString($this->tokens);
    }

    /** @param list<Token> $tokens */
    private static function isSelfContained(array $tokens): bool
    {
        $nesting = new Nesting();

        foreach ($tokens as $token) {
            $forbidden = match ($token->type) {
                TokenType::BadString, TokenType::BadUrl, TokenType::OpenBrace,
                TokenType::CloseBrace, TokenType::Cdo, TokenType::Cdc => true,
                TokenType::Semicolon, TokenType::CloseParen, TokenType::CloseBracket => $nesting->isTopLevel(),
                TokenType::Delim => $token->text === '\\' || ($token->text === '!' && $nesting->isTopLevel()),
                default => false,
            };

            if ($forbidden) {
                return false;
            }

            $nesting->track($token);
        }

        return $nesting->isTopLevel();
    }

    /** @param string|int|float|Stringable|array<string|int|float|Stringable> $value */
    private static function stringify(string|int|float|Stringable|array $value): string
    {
        return match (true) {
            is_array($value) => implode(' ', array_map(self::stringify(...), $value)),
            is_float($value) => Number::format($value),
            default => (string) $value,
        };
    }

    private static function functionName(Token $token): string
    {
        return strtolower(substr($token->text, 0, -1));
    }

    /** @return list<array{int, int, Color}> The first and last token of each color, and the color. */
    private function findColors(bool $namedColors): array
    {
        $found = [];

        for ($start = 0; $start < count($this->tokens); $start++) {
            $token = $this->tokens[$start];
            $end = $start;
            $color = null;

            if ($token->type === TokenType::Hash) {
                $color = Color::tryParse($token->text);
            } elseif ($token->type === TokenType::Ident && $namedColors && NamedColors::hex($token->text) !== null) {
                $color = Color::tryParse($token->text)?->writtenAs($token->text);
            } elseif (
                $token->type === TokenType::FunctionName
                && in_array(self::functionName($token), self::CONVERTIBLE_COLOR_FUNCTIONS, true)
            ) {
                $end = $this->closingPosition($start);
                $color = Color::tryParse(Tokens::toString(array_slice($this->tokens, $start, $end - $start + 1)));
            }

            // A function that is not a color, such as rgb(var(--x)), is searched inside.
            if ($color !== null) {
                $found[] = [$start, $end, $color];
                $start = $end;
            }
        }

        return $found;
    }

    /** @return list<array{int, Dimension}> The position of each measure, and the measure. */
    private function findDimensions(): array
    {
        $found = [];

        for ($position = 0; $position < count($this->tokens); $position++) {
            $token = $this->tokens[$position];

            if ($token->type === TokenType::FunctionName && in_array(self::functionName($token), self::COLOR_FUNCTIONS, true)) {
                $position = $this->closingPosition($position);
            } elseif ($token->type === TokenType::Dimension || $token->type === TokenType::Percentage) {
                $dimension = Dimension::tryParse($token->text);

                if ($dimension !== null) {
                    $found[] = [$position, $dimension];
                }
            }
        }

        return $found;
    }

    /** The position of the token that closes the block opened at the given one. */
    private function closingPosition(int $opening): int
    {
        $nesting = new Nesting();

        for ($position = $opening; $position < count($this->tokens); $position++) {
            $nesting->track($this->tokens[$position]);

            if ($nesting->isTopLevel()) {
                return $position;
            }
        }

        return count($this->tokens) - 1;
    }

    /** @param list<array{int, int, string}> $replacements The first and last token to replace, and the CSS to put there. */
    private function replace(array $replacements): self
    {
        if ($replacements === []) {
            return $this;
        }

        $tokens = $this->tokens;

        // From the end, so that the positions before stay right.
        foreach (array_reverse($replacements) as [$start, $end, $css]) {
            array_splice($tokens, $start, $end - $start + 1, self::parse($css)->tokens);
        }

        return new self($tokens);
    }
}
