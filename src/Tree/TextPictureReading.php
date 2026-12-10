<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

/**
 * What the picture lines of a record say, read from the text alone: the title and file of a media object,
 * and the lines a record keeps for a picture that was written inside it. New IDs come from NewMediaIds.
 *
 * This is what PhpGedView 4.3.0's Media class, get_gedcom_value() and subrecord_createobjectref() make of a
 * text, odd places and all (decision 254): they were compared on made-up texts before the old code was let go.
 * One fault is mended since: quotes and backslashes in the lines a record keeps (decision 256).
 */
final readonly class TextPictureReading implements PictureReading
{
    /**
     * @param bool $wordWrapped the tree's setting for lines that go on (CONC): whether a space is put between
     *                          the pieces
     */
    public function __construct(private NewMediaIds $ids, private bool $wordWrapped) {}

    /**
     * The title is the one at level 1, else the one at level 2, else the file. The ending is always empty:
     * PhpGedView worked it out only when a page asked for the file's size, never when a row was written.
     */
    public function describe(string $text): array
    {
        $title = GedcomLines::value('TITL', 1, $text, $this->wordWrapped);
        if (GedcomLines::none($title)) {
            $title = GedcomLines::value('TITL', 2, $text, $this->wordWrapped);
        }
        $file = GedcomLines::value('FILE', 1, $text, $this->wordWrapped);
        if (GedcomLines::none($title)) {
            $title = $file;
        }

        return ['title' => $title ?? '', 'file' => $file, 'ending' => ''];
    }

    public function newId(): string
    {
        return $this->ids->next();
    }

    /**
     * The line that points at the media object, and below it the picture's notes, then its "_PRIM" lines,
     * then its "_THUM" lines, as they are written. PhpGedView put a backslash before every quote and
     * backslash, from the days a text went into a query as it was; that spoiled the note (decision 256).
     */
    public function linkLines(string $lines, int $level, string $id): string
    {
        $kept = '';
        foreach (['NOTE', '_PRIM', '_THUM'] as $tag) {
            for ($number = 1; ; $number++) {
                $part = GedcomLines::part($level + 1, ($level + 1) . ' ' . $tag, $lines, $number);
                if ($part === '') {
                    break;
                }
                $kept .= trim($part) . "\n";
            }
        }

        return $level . ' OBJE @' . $id . "@\n" . $kept;
    }
}
