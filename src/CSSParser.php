<?php

declare(strict_types=1);

namespace CN\PCSS;

use CN\PCSS\Core\STYLESHEET;
use CN\PCSS\Parser\NodeFactory;
use CN\PCSS\Parser\StylesheetReader;

/**
 * Converts CSS into PCSS objects, the counterpart of CSSRenderer.
 *
 *     $css = (new CSSParser())->parse('.btn { color: red }');
 *     $css->findOne('.btn')->setAttribute('color', 'blue');
 *
 * Invalid CSS does not throw: it is read as browsers read it, and what is not
 * understood is kept. The output is equivalent to the source, but formatted.
 */
final class CSSParser
{
    private readonly StylesheetReader $reader;

    public function __construct(NodeFactory $factory = new NodeFactory())
    {
        $this->reader = new StylesheetReader($factory);
    }

    /** @param string $css A stylesheet or a part of one, encoded in UTF-8. */
    public function parse(string $css): STYLESHEET
    {
        return $this->reader->read($css);
    }
}
