<?php

declare(strict_types=1);

namespace CN\PCSS\Query;

use CN\PCSS\Exceptions\InvalidSelectorException;
use CN\PCSS\Parser\Nesting;
use CN\PCSS\Parser\Token;
use CN\PCSS\Parser\Tokenizer;
use CN\PCSS\Parser\Tokens;
use CN\PCSS\Parser\TokenStream;
use CN\PCSS\Parser\TokenType;
use Stringable;

/**
 * A single CSS selector, such as "nav > a.active:hover", split into compounds and
 * combinators so that it can be compared, searched and changed.
 */
final readonly class Selector implements Stringable
{
    private const LEGACY_PSEUDO_ELEMENTS = [':after', ':before', ':first-letter', ':first-line'];

    private const FORBIDDEN_TOKENS = [
        TokenType::BadString,
        TokenType::BadUrl,
        TokenType::Cdc,
        TokenType::Cdo,
        TokenType::CloseBrace,
        TokenType::OpenBrace,
        TokenType::Semicolon,
    ];

    private const ATTRIBUTE = <<<'REGEX'
        /^\[\s*+([^\s~|^$*=\]]++(?:\|[^\s~|^$*=\]]++)?)\s*+(?:([~|^$*]?=)\s*+("(?:[^"\\]|\\.)*+"|'(?:[^'\\]|\\.)*+'|[^\s\]"']++)\s*+([is])?\s*+)?\]$/is
        REGEX;

    /**
     * @param non-empty-list<array{string, list<string>}> $compounds The combinator
     *        before each compound ('' for none) and its simple selectors.
     */
    private function __construct(private array $compounds)
    {
    }

    /** @throws InvalidSelectorException */
    public static function parse(string $selector): self
    {
        $stream = new TokenStream(self::tokenize($selector));
        $compounds = [];
        $simples = [];
        $combinator = '';
        $space = false;

        while (($token = $stream->next()) !== null) {
            if ($token->type === TokenType::Whitespace) {
                $space = true;
                continue;
            }

            if (self::isCombinator($token)) {
                if ($simples !== []) {
                    $compounds[] = [$combinator, $simples];
                    $simples = [];
                } elseif ($combinator !== '') {
                    throw new InvalidSelectorException($selector);
                }

                $combinator = $token->text;
                $space = false;
                continue;
            }

            if ($space && $simples !== []) {
                $compounds[] = [$combinator, $simples];
                $simples = [];
                $combinator = ' ';
            }

            $space = false;
            $simple = self::readSimple($token, $stream) ?? throw new InvalidSelectorException($selector);

            // A type selector can only start its compound.
            if ($simples !== [] && self::isType($simple)) {
                throw new InvalidSelectorException($selector);
            }

            $simples[] = $simple;
        }

        if ($simples === []) {
            throw new InvalidSelectorException($selector);
        }

        $compounds[] = [$combinator, $simples];

        return new self($compounds);
    }

    /** Like parse(), but null for what it cannot read. */
    public static function tryParse(string $selector): ?self
    {
        try {
            return self::parse($selector);
        } catch (InvalidSelectorException) {
            return null;
        }
    }

    /**
     * @return list<self>
     * @throws InvalidSelectorException
     */
    public static function parseList(string $selectors): array
    {
        return array_map(self::parse(...), self::split($selectors));
    }

    /**
     * The selectors of a comma separated list, written with consistent spacing.
     *
     * @return list<string>
     * @throws InvalidSelectorException
     */
    public static function split(string $selectors): array
    {
        $parts = array_map(self::normalize(...), Tokens::splitByComma(self::tokenize($selectors)));

        if (in_array('', $parts, true)) {
            throw new InvalidSelectorException($selectors);
        }

        return $parts;
    }

    /**
     * Write a selector with a single space around its combinators.
     *
     * @param list<Token> $tokens
     */
    public static function normalize(array $tokens): string
    {
        $nesting = new Nesting();
        $parts = [];
        $afterCombinator = false;

        foreach (Tokens::clean($tokens) as $token) {
            if ($afterCombinator && $token->type === TokenType::Whitespace) {
                continue;
            }

            $afterCombinator = $nesting->isTopLevel() && self::isCombinator($token);

            if ($afterCombinator) {
                if (end($parts) === ' ') {
                    array_pop($parts);
                }

                array_push($parts, $parts === [] ? '' : ' ', $token->text, ' ');
                continue;
            }

            $nesting->track($token);
            $parts[] = $token->text;
        }

        if ($afterCombinator) {
            array_pop($parts);
        }

        return implode('', $parts);
    }

    /**
     * The selector that a nested one stands for, given the selector of the rule
     * around it: inside ".btn", "&:hover" is ".btn:hover" and ".icon" is
     * ".btn .icon".
     */
    public static function nest(string $selector, string $parent): string
    {
        $nested = '';
        $hasAmpersand = false;
        $inCompound = false;

        foreach ((new Tokenizer())->tokenize($selector) as $token) {
            if ($token->isDelim('&')) {
                $nested .= self::needsGrouping($parent, $nested, $inCompound) ? ":is({$parent})" : $parent;
                $hasAmpersand = true;
                $inCompound = true;
                continue;
            }

            $inCompound = !$token->isSpace() && !self::isCombinator($token);
            $nested .= $token->text;
        }

        return $hasAmpersand ? $nested : "{$parent} {$selector}";
    }

    /** Whether it has no combinators, as "a.active" does. */
    public function isCompound(): bool
    {
        return count($this->compounds) === 1 && $this->compounds[0][0] === '';
    }

    /** A form that is equal for selectors written differently, such as [a=b] and [a="b"]. */
    public function key(): string
    {
        return (string) new self($this->canonicalCompounds());
    }

    /**
     * Whether it is the given selector with pseudo-classes or pseudo-elements
     * added to its last compound: ".btn:hover::after" is a state of ".btn::after".
     */
    public function isStateOf(self $base): bool
    {
        $compounds = $this->canonicalCompounds();
        $baseCompounds = $base->canonicalCompounds();
        [$combinator, $simples] = array_pop($compounds);
        [$baseCombinator, $baseSimples] = array_pop($baseCompounds);

        if ($compounds !== $baseCompounds || $combinator !== $baseCombinator || count($simples) <= count($baseSimples)) {
            return false;
        }

        $matched = 0;

        foreach ($simples as $simple) {
            if ($simple === ($baseSimples[$matched] ?? null)) {
                $matched++;
            } elseif (!str_starts_with($simple, ':')) {
                return false;
            }
        }

        return $matched === count($baseSimples);
    }

    /**
     * Whether one of its compounds has every simple selector of the given one,
     * directly or inside :is() and :where(): ".a > li.b:hover" uses ".b".
     */
    public function uses(self $compound): bool
    {
        $wanted = array_map(self::canonical(...), $compound->compounds[0][1]);

        foreach ($this->compounds as [, $simples]) {
            $found = array_map(self::canonical(...), $simples);

            if (array_diff($wanted, $found) === [] || self::isUsedInside($found, $compound)) {
                return true;
            }
        }

        return false;
    }

    /**
     * This selector with a pseudo-class or pseudo-element added to its last
     * compound, before the pseudo-element it already has, if any.
     *
     * @throws InvalidSelectorException
     */
    public function withPseudo(string $pseudo): self
    {
        $added = self::parse($pseudo);

        if (!str_starts_with($pseudo, ':') || !$added->isCompound() || count($added->compounds[0][1]) !== 1) {
            throw new InvalidSelectorException($pseudo);
        }

        $simple = $added->compounds[0][1][0];
        $compounds = $this->compounds;
        $last = count($compounds) - 1;
        [$combinator, $simples] = $compounds[$last];
        $position = count($simples);

        if (!self::isPseudoElement($simple)) {
            foreach ($simples as $index => $existing) {
                if (self::isPseudoElement($existing)) {
                    $position = $index;
                    break;
                }
            }
        }

        array_splice($simples, $position, 0, [$simple]);
        $compounds[$last] = [$combinator, $simples];

        return new self($compounds);
    }

    public function __toString(): string
    {
        $selector = '';

        foreach ($this->compounds as [$combinator, $simples]) {
            $selector .= match ($combinator) {
                '' => '',
                ' ' => ' ',
                default => $selector === '' ? "{$combinator} " : " {$combinator} ",
            };
            $selector .= implode('', $simples);
        }

        return $selector;
    }

    /** @return non-empty-list<array{string, list<string>}> */
    private function canonicalCompounds(): array
    {
        return array_map(
            static fn (array $compound) => [$compound[0], array_map(self::canonical(...), $compound[1])],
            $this->compounds,
        );
    }

    /**
     * @return list<Token>
     * @throws InvalidSelectorException
     */
    private static function tokenize(string $selector): array
    {
        $css = Tokenizer::preprocess($selector);
        $tokens = (new Tokenizer())->tokenize($css);

        foreach ($tokens as $token) {
            if (in_array($token->type, self::FORBIDDEN_TOKENS, true)) {
                throw new InvalidSelectorException($selector);
            }
        }

        // What was left open has been closed, so the text no longer matches.
        if (Tokens::toString($tokens) !== $css) {
            throw new InvalidSelectorException($selector);
        }

        return Tokens::clean($tokens);
    }

    private static function readSimple(Token $token, TokenStream $stream): ?string
    {
        return match (true) {
            $token->isDelim('&') => '&',
            $token->isDelim('.') => self::readClass($stream),
            $token->isDelim('*'), $token->isDelim('|'), $token->type === TokenType::Ident => self::readType($token, $stream),
            $token->type === TokenType::Hash => $token->text,
            $token->type === TokenType::OpenBracket => self::readAttribute($token, $stream),
            $token->type === TokenType::Colon => self::readPseudo($stream),
            default => null,
        };
    }

    private static function readClass(TokenStream $stream): ?string
    {
        $name = $stream->next();

        return $name?->type === TokenType::Ident ? ".{$name->text}" : null;
    }

    /** An element name or "*", maybe after a namespace: "svg|a". */
    private static function readType(Token $token, TokenStream $stream): ?string
    {
        $type = $token->text;

        if (!$token->isDelim('|')) {
            if ($stream->peek()?->isDelim('|') !== true) {
                return $type;
            }

            $stream->next();
            $type .= '|';
        }

        $name = $stream->next();

        return $name?->type === TokenType::Ident || $name?->isDelim('*') === true ? $type . $name->text : null;
    }

    private static function readAttribute(Token $open, TokenStream $stream): ?string
    {
        $content = self::readBlock($open, $stream);
        $attribute = $open->text . $content;

        return $content !== null && preg_match(self::ATTRIBUTE, $attribute) === 1 ? $attribute : null;
    }

    private static function readPseudo(TokenStream $stream): ?string
    {
        $colons = ':';
        $token = $stream->next();

        if ($token?->type === TokenType::Colon) {
            $colons = '::';
            $token = $stream->next();
        }

        if ($token?->type === TokenType::Ident) {
            return $colons . $token->text;
        }

        if ($token?->type !== TokenType::FunctionName) {
            return null;
        }

        $arguments = self::readBlock($token, $stream);

        return $arguments === null ? null : $colons . $token->text . $arguments;
    }

    /** The text up to the token that closes the one given, included; null if it is not closed. */
    private static function readBlock(Token $open, TokenStream $stream): ?string
    {
        $nesting = new Nesting();
        $nesting->track($open);
        $text = '';

        while (!$nesting->isTopLevel()) {
            $token = $stream->next();

            if ($token === null) {
                return null;
            }

            $nesting->track($token);
            $text .= $token->text;
        }

        return $text;
    }

    private static function isCombinator(Token $token): bool
    {
        return $token->isDelim('>') || $token->isDelim('+') || $token->isDelim('~');
    }

    private static function isType(string $simple): bool
    {
        return !str_contains('.#[:&', substr($simple, 0, 1));
    }

    private static function isPseudoElement(string $simple): bool
    {
        return str_starts_with(self::canonical($simple), '::');
    }

    /** Whether replacing "&" by a selector such as "a b" would change what is matched. */
    private static function needsGrouping(string $parent, string $before, bool $inCompound): bool
    {
        if ($before === '') {
            return false;
        }

        $selector = self::tryParse($parent);

        return $selector === null
            || !$selector->isCompound()
            || ($inCompound && self::isType($selector->compounds[0][1][0] ?? ''));
    }

    /** @param list<string> $simples */
    private static function isUsedInside(array $simples, self $compound): bool
    {
        foreach ($simples as $simple) {
            if (preg_match('/^:(?:is|where)\((.*)\)$/is', $simple, $match) !== 1) {
                continue;
            }

            foreach (explode(',', $match[1]) as $inner) {
                if (self::tryParse(trim($inner))?->uses($compound) === true) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function canonical(string $simple): string
    {
        if (in_array($simple, self::LEGACY_PSEUDO_ELEMENTS, true)) {
            return ":{$simple}";
        }

        if (preg_match(self::ATTRIBUTE, $simple, $match) !== 1) {
            return $simple;
        }

        if (!isset($match[2], $match[3])) {
            return "[{$match[1]}]";
        }

        $value = str_starts_with($match[3], '"') || str_starts_with($match[3], "'")
            ? substr($match[3], 1, -1)
            : $match[3];
        $value = preg_replace('/(?<!\\\\)((?:\\\\\\\\)*+)"/', '$1\\\\"', $value) ?? $value;
        $flag = isset($match[4]) ? ' ' . strtolower($match[4]) : '';

        return "[{$match[1]}{$match[2]}\"{$value}\"{$flag}]";
    }
}
