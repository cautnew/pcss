<?php

declare(strict_types=1);

namespace CN\PCSS\Core;

use CN\PCSS\Values\CssString;
use Stringable;

/**
 * "@font-face", a font to be downloaded.
 */
class FONT_FACE extends AT_RULE
{
    /**
     * @param array<string, string|int|float|Stringable|array<string|int|float|Stringable>> $declarations By property.
     */
    public function __construct(array $declarations = [])
    {
        parent::__construct('font-face');

        foreach ($declarations as $property => $value) {
            $this->setAttribute($property, $value);
        }
    }

    /** The value of font-family, without quotes. */
    public function getFamily(): ?string
    {
        $family = $this->getAttribute('font-family');

        return $family === null ? null : CssString::unquote($family);
    }
}
