<?php

declare(strict_types=1);

namespace CN\PCSS\Exceptions;

use InvalidArgumentException;

final class InvalidSelectorException extends InvalidArgumentException
{
    public function __construct(string $selector)
    {
        parent::__construct("Invalid CSS selector: {$selector}");
    }
}
