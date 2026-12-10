<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

/**
 * A repository (an archive, a library) as its record says: read from the text and from nothing else
 * (decision 262).
 */
final readonly class Repository
{
    /**
     * @param string $text the repository's record
     */
    public function __construct(private string $text) {}

    /**
     * The names ("1 NAME"), each followed by its other spellings: see NameLines.
     *
     * @return list<array{type: string, value: string, lines: string}>
     */
    public function names(): array
    {
        return NameLines::at($this->text, 'NAME', '1', 2);
    }
}
