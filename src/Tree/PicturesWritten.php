<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

/**
 * What RecordPictures did with a record's picture lines.
 */
final readonly class PicturesWritten
{
    /**
     * @param string       $text the record's text as it is to be kept; empty for a media object that was left
     *                           out because the tree has one with the same file and title
     * @param list<string> $made the text of each media object that was given a record of its own, in order
     */
    public function __construct(public string $text, public array $made) {}
}
