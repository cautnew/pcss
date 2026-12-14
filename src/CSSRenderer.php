<?php

declare(strict_types=1);

namespace CN\PCSS;

use CN\PCSS\Core\AT_RULE;
use CN\PCSS\Core\BLOCK;
use CN\PCSS\Core\COMMENT;
use CN\PCSS\Core\DECLARATION;
use CN\PCSS\Core\NODE;
use CN\PCSS\Core\RAW;
use CN\PCSS\Core\RULE;
use CN\PCSS\Core\STYLESHEET;
use CN\PCSS\Parser\Token;
use CN\PCSS\Parser\Tokenizer;
use CN\PCSS\Parser\TokenType;
use LogicException;

/**
 * Writes nodes as CSS, formatted to be read or minified to be downloaded.
 *
 * Minifying only removes what CSS does not need: spaces, comments (except those
 * starting with "!") and the last semicolon of each block. Nothing else is
 * rewritten.
 */
final class CSSRenderer
{
    public function __construct(
        private readonly bool $minify = false,
        private readonly string $indentation = '    ',
    ) {
    }

    public function render(NODE $node): string
    {
        $css = $this->minify ? $this->compact($node) : $this->format($node, '');

        // Mid-file, U+FEFF is part of a name, but at the start the parser takes it
        // for a byte order mark and drops it: give it one to drop.
        if (str_starts_with($css, "\u{FEFF}")) {
            $css = "\u{FEFF}{$css}";
        }

        // Keeps the CSS from closing the <style> element it may be written in.
        return str_ireplace('</style', '<\/style', $css);
    }

    private function format(NODE $node, string $margin): string
    {
        return match (true) {
            $node instanceof STYLESHEET => $this->formatList($node->childNodes(), $margin),
            $node instanceof RULE => $this->formatBlock(implode(",\n{$margin}", $node->getSelectors()), $node, $margin),
            $node instanceof AT_RULE => $node->hasBlock()
                ? $this->formatBlock($this->atRule($node, $node->getPrelude()), $node, $margin)
                : $this->atRule($node, $node->getPrelude()) . ';',
            $node instanceof DECLARATION => $node->getProperty() . ': ' . $node->getValue()
                . ($node->isImportant() ? ' !important;' : ';'),
            $node instanceof COMMENT => "/*{$node->getContent()}*/",
            $node instanceof RAW => $this->terminated($node->getCss()),
            default => throw new LogicException('Unknown node: ' . $node::class),
        };
    }

    /** @param list<NODE> $nodes */
    private function formatList(array $nodes, string $margin): string
    {
        $css = '';
        $previous = null;

        foreach ($nodes as $node) {
            if ($previous !== null) {
                $css .= $this->needsBlankLine($previous, $node) ? "\n\n" : "\n";
            }

            $css .= $margin . $this->format($node, $margin);
            $previous = $node;
        }

        return $css;
    }

    private function formatBlock(string $header, BLOCK $block, string $margin): string
    {
        $nodes = $block->childNodes();

        if ($nodes === []) {
            return "{$header} {}";
        }

        return "{$header} {\n" . $this->formatList($nodes, $margin . $this->indentation) . "\n{$margin}}";
    }

    /** Blocks are set apart, but a comment stays with what follows it. */
    private function needsBlankLine(NODE $previous, NODE $next): bool
    {
        return !$previous instanceof COMMENT && ($this->isBlock($previous) || $this->isBlock($next));
    }

    private function isBlock(NODE $node): bool
    {
        return $node instanceof RULE
            || ($node instanceof AT_RULE && $node->hasBlock())
            || ($node instanceof RAW && str_ends_with($node->getCss(), '}'));
    }

    private function compact(NODE $node): string
    {
        return match (true) {
            $node instanceof STYLESHEET => $this->compactList($node->childNodes()),
            $node instanceof RULE => $this->compactBlock($this->squeeze(implode(',', $node->getSelectors()), ',>+~'), $node),
            $node instanceof AT_RULE => $node->hasBlock()
                ? $this->compactBlock($this->atRule($node, $this->squeeze($node->getPrelude(), ',', ':')), $node)
                : $this->atRule($node, $this->squeeze($node->getPrelude(), ',', ':')) . ';',
            $node instanceof DECLARATION => $node->getProperty() . ':' . $this->squeeze((string) $node->getValue(), ',')
                . ($node->isImportant() ? '!important' : ''),
            $node instanceof COMMENT => str_starts_with($node->getContent(), '!') ? "/*{$node->getContent()}*/" : '',
            $node instanceof RAW => $this->terminated($node->getCss()),
            default => throw new LogicException('Unknown node: ' . $node::class),
        };
    }

    /** @param list<NODE> $nodes */
    private function compactList(array $nodes): string
    {
        $css = '';

        foreach ($nodes as $node) {
            $css .= $this->compact($node) . ($node instanceof DECLARATION ? ';' : '');
        }

        return $css;
    }

    private function compactBlock(string $header, BLOCK $block): string
    {
        $content = $this->compactList($block->childNodes());

        // The last semicolon is not needed, unless it was escaped: an even number
        // of backslashes before it escape each other.
        return $header . '{' . (preg_replace('/(?<!\\\\)((?:\\\\\\\\)*+);\z/', '$1', $content) ?? $content) . '}';
    }

    private function atRule(AT_RULE $rule, string $prelude): string
    {
        return "@{$rule->getName()}" . ($prelude === '' ? '' : " {$prelude}");
    }

    /** End raw CSS so that it does not run into what comes after it. */
    private function terminated(string $css): string
    {
        return preg_match('/(?<!\\\\)(?:\\\\\\\\)*+\}\z/', $css) === 1 ? $css : "{$css};";
    }

    /**
     * Remove the spaces that are not needed: next to the $around characters,
     * inside parentheses and after the $after characters.
     */
    private function squeeze(string $css, string $around, string $after = ''): string
    {
        if (!str_contains($css, ' ')) {
            return $css;
        }

        $tokens = (new Tokenizer())->tokenize($css);
        $squeezed = '';

        foreach ($tokens as $position => $token) {
            $previous = $tokens[$position - 1] ?? null;
            $next = $tokens[$position + 1] ?? null;
            $needless = $token->text === ' ' && (
                $previous?->type === TokenType::OpenParen
                || $previous?->type === TokenType::FunctionName
                || $next?->type === TokenType::CloseParen
                || $this->isOneOf($previous, $around . $after)
                || $this->isOneOf($next, $around)
            );

            if (!$needless) {
                $squeezed .= $token->text;
            }
        }

        return $squeezed;
    }

    private function isOneOf(?Token $token, string $characters): bool
    {
        return $token !== null && strlen($token->text) === 1 && str_contains($characters, $token->text);
    }
}
