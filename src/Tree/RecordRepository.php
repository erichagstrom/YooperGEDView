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

    /** The column that holds the record's text, by table. */
    private const array TEXT_COLUMNS = ['INDI' => 'i_gedcom', 'FAM' => 'f_gedcom', 'SOUR' => 's_gedcom', 'OBJE' => 'm_gedrec', 'other' => 'o_gedcom'];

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
        [$columns, $table, $idColumn, $treeColumn] = self::TABLES[$kind];
        $row = $this->first('row ' . $kind, "SELECT {$columns} FROM {$this->tablePrefix}{$table} WHERE {$idColumn}=? AND {$treeColumn}=?", [$id, $tree], PDO::FETCH_ASSOC);

        $named = [];
        foreach ($row as $column => $value) {
            $named[(string) $column] = $value;
        }

        return $named === [] ? null : $named;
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

    /**
     * The text of one record, from the table of its kind; null when that table has no such record.
     *
     * @param string $kind INDI, FAM, SOUR or OBJE; anything else asks the table of the other kinds
     */
    public function text(string $kind, string $id, int $tree): ?string
    {
        $kind = isset(self::TABLES[$kind]) ? $kind : 'other';
        [, $table, $idColumn, $treeColumn] = self::TABLES[$kind];
        $column = self::TEXT_COLUMNS[$kind];

        return self::asText($this->first('text ' . $kind, "SELECT {$column} FROM {$this->tablePrefix}{$table} WHERE {$idColumn}=? AND {$treeColumn}=?", [$id, $tree], PDO::FETCH_NUM));
    }

    /**
     * The text of a record whose kind is not known: the first that any table has, people first.
     *
     * As PhpGedView: when no record has exactly this ID, or the one that has is empty, the ID is tried again
     * the way the database compares with LIKE, which finds "I123" for "i123" where IDs are otherwise told
     * apart by case, and takes "_" and "%" in the ID for any character and any text.
     */
    public function textOfAnyKind(string $id, int $tree): ?string
    {
        $text = null;
        foreach (['=?', "LIKE ? ESCAPE '@'"] as $same) {
            $text = self::asText($this->first('any text ' . $same, $this->everyTable(self::TEXT_COLUMNS, $same), [$id, $tree, $id, $tree, $id, $tree, $id, $tree, $id, $tree], PDO::FETCH_NUM));
            if ($text !== null && $text !== '' && $text !== '0') {
                return $text;
            }
        }

        return $text;
    }

    /**
     * The kind of a record: INDI, FAM, SOUR, OBJE, or what the record's own line says for the other kinds;
     * null when no table has the record.
     */
    public function kind(string $id, int $tree): ?string
    {
        $kinds = ['INDI' => "'INDI'", 'FAM' => "'FAM'", 'SOUR' => "'SOUR'", 'OBJE' => "'OBJE'", 'other' => 'o_type'];

        return self::asText($this->first('kind', $this->everyTable($kinds, '=?'), [$id, $tree, $id, $tree, $id, $tree, $id, $tree, $id, $tree], PDO::FETCH_NUM));
    }

    /**
     * One query over the five tables, in their fixed order.
     *
     * @param array<string, string> $columns what to select from each table
     * @param string                $same    how the ID is compared
     */
    private function everyTable(array $columns, string $same): string
    {
        $parts = [];
        foreach (self::TABLES as $kind => [, $table, $idColumn, $treeColumn]) {
            $parts[] = "SELECT {$columns[$kind]} FROM {$this->tablePrefix}{$table} WHERE {$idColumn} {$same} AND {$treeColumn}=?";
        }

        return implode(' UNION ALL ', $parts);
    }

    /**
     * The first row a query gives, or an empty list when it gives none. The statement is prepared once.
     *
     * @param list<int|string> $values
     *
     * @return array<array-key, mixed>
     */
    private function first(string $name, string $query, array $values, int $how): array
    {
        $this->statements[$name] ??= $this->database->prepare($query);
        $statement = $this->statements[$name];
        $start = microtime(true);
        $statement->execute($values);
        $row = $statement->fetch($how);
        $statement->closeCursor();
        if ($this->asked !== null) {
            ($this->asked)($query, microtime(true) - $start);
        }

        return is_array($row) ? $row : [];
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private static function asText(array $row): ?string
    {
        $value = $row[0] ?? null;

        return is_scalar($value) ? (string) $value : null;
    }
}
