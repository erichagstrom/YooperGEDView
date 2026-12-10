<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

/**
 * A media object (a picture, a document) as its record says: read from the text and from nothing else
 * (decisions 254 and 262). Whether the file is there, how large it is and what kind it is are questions for
 * the disk, not for the record.
 */
final readonly class MediaObject
{
    /**
     * @param string $text the media object's record, or the lines of a picture written inside another record
     */
    public function __construct(private string $text) {}

    /**
     * The titles, each followed by its other spellings: see NameLines. Older files have a media object's
     * title at the first level, later ones under its file.
     *
     * @return list<array{type: string, value: string, lines: string}>
     */
    public function titles(): array
    {
        // As PhpGedView asks: a title at level 1 anywhere but at the very start of the text.
        $level = (int) strpos($this->text, "\n1 TITL ") > 0 ? 1 : 2;

        return NameLines::at($this->text, 'TITL', (string) $level, $level + 1);
    }

    /**
     * The one title a row is written with: the one at level 1, else the one at level 2, else the file.
     *
     * @param bool $wordWrapped the tree's setting for lines that go on (CONC): see GedcomLines
     */
    public function title(bool $wordWrapped): ?string
    {
        $title = GedcomLines::value('TITL', 1, $this->text, $wordWrapped);
        if (GedcomLines::none($title)) {
            $title = GedcomLines::value('TITL', 2, $this->text, $wordWrapped);
        }

        return GedcomLines::none($title) ? $this->file($wordWrapped) : $title;
    }

    /**
     * The file's name as written ("1 FILE"); null when the record names none.
     */
    public function file(bool $wordWrapped): ?string
    {
        return GedcomLines::value('FILE', 1, $this->text, $wordWrapped);
    }
}
