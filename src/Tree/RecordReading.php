<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

/**
 * What RecordRows cannot tell from a record's text by itself and is told by whoever reads names and dates: the
 * inherited classes for now, until that reading moves (roadmap, Phase 3, step 5).
 */
interface RecordReading
{
    /**
     * The forms of each name of the record, in the order they are to be kept; none for a record with no ID.
     *
     * @return array<int|string, array<string, string|null>> as RecordRows::writeNames() takes them
     */
    public function names(): array;

    /**
     * Reads the text of a date.
     *
     * @return list<IndexedDate> one for a plain date, two for a date of two, none for what is no date
     */
    public function dates(string $text): array;

    /** Whether a tag is a fact the program knows. */
    public function isKnownFact(string $tag): bool;

    /** How a name sounds, by the plain method. */
    public function soundsLike(string $name): string;

    /** How a name sounds, by Daitch and Mokotoff's method. */
    public function soundsLikeDm(string $name): string;

    /** A person's sex: M, F or U. */
    public function sex(): string;

    /** Whether a person is taken to be dead: 1, 0, or -1 for not asked yet. */
    public function dead(): int;

    /** The number another program gave a person's record, or the record's ID. */
    public function otherNumber(): string;
}
