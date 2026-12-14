<?php

declare(strict_types=1);

namespace CN\PCSS\Core;

/**
 * CSS that the parser does not understand, such as the "*zoom" hack, kept as
 * written so that nothing is lost. It is rendered without any check.
 */
final class RAW extends NODE
{
    public function __construct(private readonly string $css)
    {
    }

    public function getCss(): string
    {
        return $this->css;
    }
}
