<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

/**
 * What RecordPictures cannot tell from a record's text by itself and is told by whoever reads media objects and
 * gives out IDs: the inherited code for now (roadmap, Phase 3, step 5).
 */
interface PictureReading
{
    /**
     * What a media object's text says of itself.
     *
     * @return array{title: string, file: string|null, ending: string} the file is null when the text names none;
     *                                                                 the ending is the file's, in capitals, or empty
     */
    public function describe(string $text): array;

    /** An ID no record of the tree has, for a media object that is given a record of its own. */
    public function newId(): string;

    /**
     * The lines a record keeps where a picture was written inside it, once the picture has a record of its own:
     * a line that points at that record, and what of the picture belongs to this use of it.
     *
     * @param string $lines the picture's lines as they stand in the record
     * @param int    $level the level of the first of them
     * @param string $id    the ID the picture's record was given
     */
    public function linkLines(string $lines, int $level, string $id): string;
}
