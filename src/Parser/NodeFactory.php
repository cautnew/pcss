<?php

declare(strict_types=1);

namespace CN\PCSS\Parser;

use CN\PCSS\Core\AT_RULE;
use CN\PCSS\Core\COMMENT;
use CN\PCSS\Core\DECLARATION;
use CN\PCSS\Core\FONT_FACE;
use CN\PCSS\Core\KEYFRAME;
use CN\PCSS\Core\KEYFRAMES;
use CN\PCSS\Core\MEDIA;
use CN\PCSS\Core\RAW;
use CN\PCSS\Core\RULE;
use CN\PCSS\Core\STYLESHEET;
use CN\PCSS\Values\Value;
use InvalidArgumentException;
use ReflectionClass;

/**
 * Creates the empty objects of what CSSParser finds. At-rules can be given
 * classes of their own.
 */
final class NodeFactory
{
    /** @var array<string, class-string<AT_RULE>> Classes of the at-rules, by name. */
    private const AT_RULES = [
        'font-face' => FONT_FACE::class,
        'keyframes' => KEYFRAMES::class,
        '-webkit-keyframes' => KEYFRAMES::class,
        '-moz-keyframes' => KEYFRAMES::class,
        '-o-keyframes' => KEYFRAMES::class,
        'media' => MEDIA::class,
    ];

    /** @var array<string, class-string<AT_RULE>> */
    private array $atRules;

    /**
     * @param array<string, string> $customAtRules Extra or replacement classes by
     *        at-rule name, such as ['theme' => ThemeRule::class]. They must extend
     *        AT_RULE, and their constructors are not called.
     * @throws InvalidArgumentException If a class is not an AT_RULE.
     */
    public function __construct(array $customAtRules = [])
    {
        $atRules = self::AT_RULES;

        foreach ($customAtRules as $name => $class) {
            if (!is_a($class, AT_RULE::class, true)) {
                throw new InvalidArgumentException("The class of @{$name} must extend " . AT_RULE::class . '.');
            }

            $atRules[strtolower(ltrim($name, '@'))] = $class;
        }

        $this->atRules = $atRules;
    }

    public function createStylesheet(): STYLESHEET
    {
        return new STYLESHEET();
    }

    /** @param list<string> $selectors */
    public function createRule(array $selectors): RULE
    {
        // Parsed selectors are kept even when the constructor would refuse them.
        return (new ReflectionClass(RULE::class))->newInstanceWithoutConstructor()->initialize($selectors);
    }

    /** @param list<string> $selectors */
    public function createKeyframe(array $selectors): KEYFRAME
    {
        return (new ReflectionClass(KEYFRAME::class))->newInstanceWithoutConstructor()->initialize($selectors);
    }

    public function createAtRule(string $name, string $prelude, bool $hasBlock): AT_RULE
    {
        $class = $this->atRules[strtolower($name)] ?? AT_RULE::class;

        return (new ReflectionClass($class))->newInstanceWithoutConstructor()->initialize($name, $prelude, $hasBlock);
    }

    public function createDeclaration(string $property, Value $value, bool $important): DECLARATION
    {
        return new DECLARATION($property, $value, $important);
    }

    public function createComment(string $content): COMMENT
    {
        return new COMMENT($content);
    }

    public function createRaw(string $css): RAW
    {
        return new RAW($css);
    }
}
