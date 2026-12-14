<?php

declare(strict_types=1);

namespace CN\PCSS\Core;

use CN\PCSS\Exceptions\InvalidValueException;

/**
 * A comment between rules or declarations.
 */
final class COMMENT extends NODE
{
    private string $content = '';

    /** @param string $content Exactly what goes between the delimiters of the comment. */
    public function __construct(string $content)
    {
        $this->setContent($content);
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function setContent(string $content): static
    {
        if (str_contains($content, '*/')) {
            throw new InvalidValueException('A comment cannot hold its closing delimiter.');
        }

        $this->content = $content;

        return $this;
    }
}
