<?php

declare(strict_types=1);

namespace CN\PCSS\Exceptions;

use InvalidArgumentException;

/**
 * A value, property name, color or measure that is not valid CSS, or that would
 * break out of the place it is written in.
 */
final class InvalidValueException extends InvalidArgumentException
{
}
