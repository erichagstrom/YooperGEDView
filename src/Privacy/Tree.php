<?php

declare(strict_types=1);

namespace YooperGEDView\Privacy;

/**
 * What the privacy rules ask of the tree they decide about. The rules know nothing of the database, the
 * session or the settings of a user: whatever they need from there, they ask for here.
 */
interface Tree
{
    /** A record of any kind by ID, as GEDCOM; empty if there is none. */
    public function record(string $id): string;

    /** A person's record by ID; empty if there is no such person. */
    public function person(string $id): string;

    /** A family's record by ID; empty if there is no such family. */
    public function family(string $id): string;

    /** The kind of record an ID is of (INDI, FAM, SOUR, OBJE or another); empty if there is none. */
    public function kindOf(string $id): string;

    /** A source's record by ID; empty if there is no such source. */
    public function source(string $id): string;

    /**
     * The IDs of a family's parents, each empty if not known; null if there is no such family.
     *
     * @return array{HUSB: string, WIFE: string}|null
     */
    public function parents(string $family): ?array;

    /**
     * The records a media item is attached to.
     *
     * @return array<array-key, string> ID => kind of record (INDI, FAM, SOUR)
     */
    public function recordsWithMedia(string $media): array;

    /**
     * The IDs of the records that point to a shared note.
     *
     * @return list<string>
     */
    public function recordsWithNote(string $note): array;

    /**
     * Whether a person is taken for dead.
     *
     * @param string $record the person's record
     * @param bool   $keep   whether the answer may be kept with the person; a sitemap asks without
     */
    public function isDead(string $record, bool $keep): bool;

    /** Whether two people are related within so many steps, counting marriages or not. */
    public function related(string $from, string $to, bool $byMarriage, int $steps): bool;

    /**
     * What the signed-in user chose for being shown relatives only: "relationship_privacy" ("Y" for yes) and
     * "max_relation_path" (a number of steps; none or 0 for the tree's own).
     */
    public function relationChoice(string $name): string;
}
