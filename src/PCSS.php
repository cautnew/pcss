<?php

declare(strict_types=1);

namespace CN\PCSS;

use CN\PCSS\Core\AT_RULE;
use CN\PCSS\Core\COMMENT;
use CN\PCSS\Core\DECLARATION;
use CN\PCSS\Core\FONT_FACE;
use CN\PCSS\Core\KEYFRAMES;
use CN\PCSS\Core\MEDIA;
use CN\PCSS\Core\NODE;
use CN\PCSS\Core\RULE;
use CN\PCSS\Core\STYLESHEET;
use CN\PCSS\Values\CssString;
use Stringable;

/**
 * Shortcuts to parse CSS and to create every node, without "new" and imports.
 *
 *     echo PCSS::rule('.card', ['padding' => '1rem']);
 */
final class PCSS
{
    public static function parse(string $css): STYLESHEET
    {
        return (new CSSParser())->parse($css);
    }

    public static function stylesheet(NODE ...$nodes): STYLESHEET
    {
        return new STYLESHEET(...$nodes);
    }

    /**
     * @param string|array<string> $selectors A selector, a comma separated list, or several of them.
     * @param array<string, string|int|float|Stringable|array<string|int|float|Stringable>> $declarations By property.
     */
    public static function rule(string|array $selectors, array $declarations = []): RULE
    {
        return new RULE($selectors, $declarations);
    }

    /** @param string|int|float|Stringable|array<string|int|float|Stringable> $value */
    public static function declaration(
        string $property,
        string|int|float|Stringable|array $value,
        ?bool $important = null,
    ): DECLARATION {
        return new DECLARATION($property, $value, $important);
    }

    /** Any at-rule: atRule('layer', 'base, components', false) is a statement. */
    public static function atRule(string $name, string $prelude = '', bool $hasBlock = true): AT_RULE
    {
        return new AT_RULE($name, $prelude, $hasBlock);
    }

    public static function media(string $query, NODE ...$nodes): MEDIA
    {
        return (new MEDIA($query))->append(...$nodes);
    }

    public static function supports(string $condition, NODE ...$nodes): AT_RULE
    {
        return (new AT_RULE('supports', $condition))->append(...$nodes);
    }

    /**
     * @param array<string, array<string, string|int|float|Stringable|array<string|int|float|Stringable>>> $steps
     *        Declarations by step, such as ['from' => ['opacity' => 0], 'to' => ['opacity' => 1]].
     */
    public static function keyframes(string $animationName, array $steps = []): KEYFRAMES
    {
        $keyframes = new KEYFRAMES($animationName);

        foreach ($steps as $selector => $declarations) {
            $keyframes->step($selector, $declarations);
        }

        return $keyframes;
    }

    /** @param array<string, string|int|float|Stringable|array<string|int|float|Stringable>> $declarations By property. */
    public static function fontFace(array $declarations = []): FONT_FACE
    {
        return new FONT_FACE($declarations);
    }

    /** "@import" of a stylesheet, optionally for a media query. */
    public static function import(string $url, string $media = ''): AT_RULE
    {
        return new AT_RULE('import', trim('url(' . CssString::quote($url) . ") {$media}"), false);
    }

    public static function comment(string $text): COMMENT
    {
        return new COMMENT(" {$text} ");
    }
}
