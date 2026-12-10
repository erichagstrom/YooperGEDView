<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

use PDO;

/**
 * Writes the rows of one record again: every row kept for it is taken away and written from the record's
 * text, as a save does, all or nothing. It is the repair for a record whose rows do not fit its text or are
 * partly gone (decision 173), and what `bin/yooper reimport-record` runs.
 *
 * The text is the one the tree has for the record, or one handed over, as from a GEDCOM file, when the tree
 * has lost it. A text handed over is taken as it is: what an import tidies in a line is not tidied here.
 *
 * A media object is written again like any other record. A picture written inside a record, which only a
 * text handed over can hold, is treated as a save treats it: it becomes the media object of the tree with the
 * same file and title, or is given a record of its own, with every row a media object has.
 */
final readonly class RecordReimport
{
    /** Where a record's text is kept, by its kind; any other kind is in "other". */
    private const array KEPT_IN = [
        ['individuals', 'i_id', 'i_file', 'i_gedcom'],
        ['families', 'f_id', 'f_file', 'f_gedcom'],
        ['sources', 's_id', 's_file', 's_gedcom'],
        ['other', 'o_id', 'o_file', 'o_gedcom'],
        ['media', 'm_media', 'm_gedfile', 'm_gedrec'],
    ];

    /** The tables that index what a record holds, with the columns for the record's ID and the tree. */
    private const array INDEXES = [
        'name' => ['n_id', 'n_file'],
        'dates' => ['d_gid', 'd_file'],
        'placelinks' => ['pl_gid', 'pl_file'],
        'link' => ['l_from', 'l_file'],
        'remotelinks' => ['r_gid', 'r_file'],
        'media_mapping' => ['mm_gid', 'mm_gedfile'],
    ];

    private string $prefix;

    /**
     * @param string $tablePrefix the site's table prefix, from its settings; never from a request
     */
    public function __construct(private PDO $database, string $tablePrefix)
    {
        // RecordRows checks the prefix.
        new RecordRows($database, $tablePrefix);
        $this->prefix = $tablePrefix;
    }

    /**
     * The record's text as the tree has it; null when the tree has no such record.
     */
    public function stored(int $tree, string $id): ?string
    {
        foreach (self::KEPT_IN as [$table, $idColumn, $treeColumn, $textColumn]) {
            $statement = $this->database->prepare("SELECT {$textColumn} FROM {$this->prefix}{$table} WHERE {$idColumn} = ? AND {$treeColumn} = ?");
            $statement->execute([$id, $tree]);
            $text = $statement->fetchColumn();
            $statement->closeCursor();
            if (is_string($text)) {
                return $text;
            }
        }

        return null;
    }

    /**
     * The record's text as a GEDCOM file has it; null when the file has no such record.
     *
     * @param string $contents the whole file, in UTF-8
     */
    public static function inFile(string $contents, string $id): ?string
    {
        $contents = str_replace(["\r\n", "\r"], "\n", $contents);
        if (preg_match('/^0 @' . preg_quote($id, '/') . '@ .*(?:\n[1-9].*)*/m', $contents, $match) !== 1) {
            return null;
        }

        return rtrim($match[0]);
    }

    /**
     * @param string $text        the record's text
     * @param bool   $apply       whether the rows are kept; if not, they are written, counted and undone
     * @param bool   $numberIsRin whether the tree goes by the numbers in "1 RIN"
     * @param int    $oldestAge   the age nobody is taken to live beyond, by the tree's privacy settings
     * @param int    $year        the year it is
     *
     * @return array{type: string, before: array<string, int>, after: array<string, int>, made: int} the record's
     *                                                         kind, how many rows each table had and has for it,
     *                                                         and how many media objects were made for pictures
     *                                                         written inside it
     *
     * @throws CannotReimport
     */
    public function run(int $tree, string $id, string $text, bool $apply, bool $numberIsRin, int $oldestAge, int $year, PictureReading $reading): array
    {
        if (preg_match('/^0 @([A-Za-z0-9:_-]+)@ ([_A-Z][_A-Z0-9]*)/', $text, $match) !== 1 || $match[1] !== $id) {
            throw new CannotReimport('The text is not that of record ' . $id . ': it does not start with 0, that ID between @ signs and a tag.');
        }
        $type = $match[2];

        $rows = new RecordRows($this->database, $this->prefix);
        $pictures = new RecordPictures($this->database, $this->prefix);
        $before = $this->counts($tree, $id, $type);
        $made = 0;
        $this->database->beginTransaction();
        try {
            $rows->save($tree, $text, function (string $id, string $type) use ($tree, $text, $rows, $pictures, $reading, $numberIsRin, $oldestAge, $year, &$made): void {
                $written = $pictures->write($tree, $id, $text, $reading, false);
                foreach ($written->made as $object) {
                    // A picture that was given a record of its own gets the rows any media object has (246).
                    if (preg_match('/^0 @([A-Za-z0-9:_-]+)@ OBJE/', $object, $match) === 1) {
                        $rows->write($tree, $match[1], 'OBJE', $object, new TextRecordReading($match[1], 'OBJE', $object, false, 0, $year));
                    }
                    $made++;
                }
                $rows->write($tree, $id, $type, $written->text, new TextRecordReading($id, $type, $written->text, $numberIsRin, $oldestAge, $year));
            });
            $after = $this->counts($tree, $id, $type);
        } catch (\Throwable $failure) {
            $this->database->rollBack();

            throw $failure;
        }
        if ($apply) {
            $this->database->commit();
        } else {
            $this->database->rollBack();
        }

        return ['type' => $type, 'before' => $before, 'after' => $after, 'made' => $made];
    }

    /**
     * @return array<string, int> the rows each table has for the record, by the table's name without the prefix
     */
    private function counts(int $tree, string $id, string $type): array
    {
        $main = match ($type) {
            'INDI' => self::KEPT_IN[0],
            'FAM' => self::KEPT_IN[1],
            'SOUR' => self::KEPT_IN[2],
            'OBJE' => self::KEPT_IN[4],
            default => self::KEPT_IN[3],
        };
        $counts = [];
        foreach ([$main[0] => [$main[1], $main[2]]] + self::INDEXES as $table => [$idColumn, $treeColumn]) {
            $statement = $this->database->prepare("SELECT COUNT(*) FROM {$this->prefix}{$table} WHERE {$idColumn} = ? AND {$treeColumn} = ?");
            $statement->execute([$id, $tree]);
            $counts[$table] = (int) $statement->fetchColumn();
            $statement->closeCursor();
        }

        return $counts;
    }
}
