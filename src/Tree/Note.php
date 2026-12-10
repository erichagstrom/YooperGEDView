<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

/**
 * A shared note as its record says: read from the text and from nothing else (decision 262).
 */
final readonly class Note
{
    /**
     * @param string $text the note's record
     */
    public function __construct(private string $text) {}

    /**
     * What the note goes by: the text on the record's own line ("0 @N1@ NOTE ..."), which is where a shared
     * note begins, and any other spellings at level 1. How much of it a list shows is not decided here.
     *
     * @return list<array{type: string, value: string, lines: string}>
     */
    public function names(): array
    {
        return NameLines::at($this->text, 'NOTE', '0 @[A-Za-z0-9:_-]+@', 1);
    }
}
