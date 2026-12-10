<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

/**
 * A source as its record says: read from the text and from nothing else (decision 262).
 */
final readonly class Source
{
    /**
     * @param string $text the source's record
     */
    public function __construct(private string $text) {}

    /**
     * The titles ("1 TITL"), each followed by its other spellings: see NameLines.
     *
     * @return list<array{type: string, value: string, lines: string}>
     */
    public function titles(): array
    {
        return NameLines::at($this->text, 'TITL', '1', 2);
    }

    /**
     * The author ("1 AUTH") with the lines that go on below it; null when the record names none.
     *
     * @param bool $wordWrapped the tree's setting for lines that go on (CONC): see GedcomLines
     */
    public function author(bool $wordWrapped): ?string
    {
        return GedcomLines::value('AUTH', 1, $this->text, $wordWrapped);
    }
}
