<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

/**
 * For writing the picture lines of a record that only points at media objects, which asks nothing of a
 * PictureReading. A record with a picture written inside it, or a media object itself, would ask; whoever
 * uses this has made sure the record is neither.
 */
final readonly class NoPictureReading implements PictureReading
{
    public function describe(string $text): array
    {
        throw new CannotReimport('The record is a media object or has a picture written inside it.');
    }

    public function newId(): string
    {
        throw new CannotReimport('The record has a picture written inside it.');
    }

    public function linkLines(string $lines, int $level, string $id): string
    {
        throw new CannotReimport('The record has a picture written inside it.');
    }
}
