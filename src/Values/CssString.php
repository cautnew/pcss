<?php

declare(strict_types=1);

namespace CN\PCSS\Values;

/**
 * Quoted strings of CSS, such as a font family or the value of "content".
 */
final class CssString
{
    public static function quote(string $text): string
    {
        return '"' . str_replace(['\\', '"', "\n"], ['\\\\', '\\"', '\\a '], $text) . '"';
    }

    /** The content of a quoted string, or the text itself if it is not one. */
    public static function unquote(string $css): string
    {
        if (preg_match('/^(["\'])((?:[^"\'\\\\]|\\\\[\s\S]|(?!\1)["\'])*+)\1$/', $css, $match) !== 1) {
            return $css;
        }

        return preg_replace_callback(
            '/\\\\(?:([0-9a-fA-F]{1,6})[ \t\n]?|\n|([\s\S]))/',
            static fn (array $escape): string => ($escape[1] ?? '') === ''
                ? $escape[2] ?? ''
                : html_entity_decode("&#x{$escape[1]};", ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            $match[2],
        ) ?? $match[2];
    }
}
