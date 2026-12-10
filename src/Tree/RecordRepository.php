<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

use Closure;
use InvalidArgumentException;
use PDO;
use PDOStatement;

/**
 * Where a tree's records are kept: five tables, one for people, one for families, one for sources, one for
 * media objects and one for every other kind (repositories, shared notes, submitters). This class owns the
 * SQL that fetches one record by its ID (decision 263); PhpGedView 4.3.0 had it in a function for each table.
 *
 * It remembers no record: whoever asks twice gets what is there the second time. It keeps only its prepared
 * statements.
 */
final class RecordRepository
{
    /** What is selected from each table, with the columns named alike, and the table and its two key columns. */
    private const array TABLES = [
        'INDI' => ["'INDI' AS type, i_id AS xref, i_file AS ged_id, i_gedcom AS gedrec, i_isdead, i_sex", 'individuals', 'i_id', 'i_file'],
        'FAM' => ["'FAM' AS type, f_id AS xref, f_file AS ged_id, f_gedcom AS gedrec, f_husb, f_wife, f_chil, f_numchil", 'families', 'f_id', 'f_file'],
        'SOUR' => ["'SOUR' AS type, s_id AS xref, s_file AS ged_id, s_gedcom AS gedrec", 'sources', 's_id', 's_file'],
        'OBJE' => ["'OBJE' AS type, m_media AS xref, m_gedfile AS ged_id, m_gedrec AS gedrec, m_titl, m_file", 'media', 'm_media', 'm_gedfile'],
        'other' => ['o_type AS type, o_id AS xref, o_file AS ged_id, o_gedcom AS gedrec', 'other', 'o_id', 'o_file'],
    ];

    /** @var array<string, PDOStatement> */
    private array $statements = [];

    /**
     * @param string                              $tablePrefix the site's table prefix, from its settings; never from a request
     * @param (Closure(string, float): void)|null $asked       told each query this class ran and the seconds it took, for whoever
     *                                                         counts the queries of a page
     */
    public function __construct(private readonly PDO $database, private readonly string $tablePrefix, private readonly ?Closure $asked = null)
    {
        if (preg_match('/^[A-Za-z0-9_]*$/', $tablePrefix) !== 1) {
            throw new InvalidArgumentException('A table prefix may hold only letters, digits and underscores.');
        }
    }

    /**
     * The row of one record, from the table of its kind; null when that table has no such record.
     *
     * Every row has "type" (INDI, FAM, SOUR, OBJE, or what the record's own line says for the other kinds),
     * "xref" (the ID), "ged_id" (the tree) and "gedrec" (the record's text). A person's has "i_isdead" and
     * "i_sex" as well, a family's "f_husb", "f_wife", "f_chil" and "f_numchil", a media object's "m_titl" and
     * "m_file".
     *
     * @param string $kind INDI, FAM, SOUR or OBJE; anything else asks the table of the other kinds
     *
     * @return array<string, mixed>|null
     */
    public function row(string $kind, string $id, int $tree): ?array
    {
        $kind = isset(self::TABLES[$kind]) ? $kind : 'other';
        if (!isset($this->statements[$kind])) {
            [$columns, $table, $idColumn, $treeColumn] = self::TABLES[$kind];
            $this->statements[$kind] = $this->database->prepare("SELECT {$columns} FROM {$this->tablePrefix}{$table} WHERE {$idColumn}=? AND {$treeColumn}=?");
        }
        $statement = $this->statements[$kind];
        $start = microtime(true);
        $statement->execute([$id, $tree]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        $statement->closeCursor();
        if ($this->asked !== null) {
            ($this->asked)($statement->queryString, microtime(true) - $start);
        }

        return is_array($row) ? $row : null;
    }

    /**
     * The row of a record whose kind is not known: the tables are asked in turn, people first, then families,
     * sources, media objects and the others.
     *
     * @return array<string, mixed>|null
     */
    public function rowOfAnyKind(string $id, int $tree): ?array
    {
        foreach (array_keys(self::TABLES) as $kind) {
            $row = $this->row($kind, $id, $tree);
            if ($row !== null) {
                return $row;
            }
        }

        return null;
    }
}
