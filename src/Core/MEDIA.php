<?php

declare(strict_types=1);

namespace CN\PCSS\Core;

/**
 * "@media", rules that apply when the query matches.
 */
class MEDIA extends AT_RULE
{
    /** @param string $query Such as "(min-width: 768px)" or "print". */
    public function __construct(string $query)
    {
        parent::__construct('media', $query);
    }

    public function getQuery(): string
    {
        return $this->getPrelude();
    }

    public function setQuery(string $query): static
    {
        return $this->setPrelude($query);
    }
}
