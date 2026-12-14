<?php

declare(strict_types=1);

namespace CN\PCSS\Values;

/**
 * The notation a color is written in.
 */
enum ColorFormat
{
    case Hex;
    case Rgb;
    case Hsl;
    case Hwb;
    case Named;
}
