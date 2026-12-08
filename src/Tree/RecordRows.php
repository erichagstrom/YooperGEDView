<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

use InvalidArgumentException;
use PDO;
use YooperGEDView\Database\Transaction;

/**
 * The rows the program keeps for one record of a tree, besides the row with its text: its names, its dates,
 * its places, its links to other records and to other sites, and the media it shows.
 *
 * A save takes all of them away and writes them again from the record's text. This class takes them away; the
 * writing is still done by the inherited import functions (decision 232).
 */
final class RecordRows
{
    /** The table that holds the row with a record's text, by the record's kind, and the columns for ID and tree. */
    private const array MAIN = [
        'INDI' => ['individuals', 'i_id', 'i_file'],
        'FAM' => ['families', 'f_id', 'f_file'],
        'SOUR' => ['sources', 's_id', 's_file'],
        'OBJE' => ['media', 'm_media', 'm_gedfile'],
    ];

    /** Any other kind of record (a note, a repository, a submitter, the file's head) is kept in one table. */
    private const array OTHER = ['other', 'o_id', 'o_file'];

    private readonly string $prefix;

    /**
     * @param string $tablePrefix the site's table prefix, from its settings; never from a request
     */
    public function __construct(private readonly PDO $database, string $tablePrefix)
    {
        if (preg_match('/^[A-Za-z0-9_]*$/', $tablePrefix) !== 1) {
            throw new InvalidArgumentException('A table prefix may hold only letters, digits and underscores.');
        }
        $this->prefix = $tablePrefix;
    }

    /**
     * Takes away every row kept for a record, and each place that no record of the tree is linked to any
     * more. All or nothing: it joins a transaction that is open, or is one of its own.
     *
     * @param int    $tree the tree's number
     * @param string $id   the record's ID
     * @param string $type the record's kind: INDI, FAM, SOUR, OBJE or any other
     */
    public function delete(int $tree, string $id, string $type): void
    {
        Transaction::run($this->database, function () use ($tree, $id, $type): void {
            $places = $this->column('SELECT pl_p_id FROM ' . $this->prefix . 'placelinks WHERE pl_gid = ? AND pl_file = ?', [$id, $tree]);

            $this->run('DELETE FROM ' . $this->prefix . 'placelinks WHERE pl_gid = ? AND pl_file = ?', [$id, $tree]);
            $this->run('DELETE FROM ' . $this->prefix . 'dates WHERE d_gid = ? AND d_file = ?', [$id, $tree]);

            foreach ($places as $place) {
                $linked = $this->column('SELECT COUNT(pl_p_id) FROM ' . $this->prefix . 'placelinks WHERE pl_p_id = ? AND pl_file = ?', [$place, $tree]);
                if ((int) ($linked[0] ?? 0) === 0) {
                    $this->run('DELETE FROM ' . $this->prefix . 'places WHERE p_id = ? AND p_file = ?', [$place, $tree]);
                }
            }

            $this->run('DELETE FROM ' . $this->prefix . 'media_mapping WHERE mm_gid = ? AND mm_gedfile = ?', [$id, $tree]);
            $this->run('DELETE FROM ' . $this->prefix . 'remotelinks WHERE r_gid = ? AND r_file = ?', [$id, $tree]);
            $this->run('DELETE FROM ' . $this->prefix . 'name WHERE n_id = ? AND n_file = ?', [$id, $tree]);
            $this->run('DELETE FROM ' . $this->prefix . 'link WHERE l_from = ? AND l_file = ?', [$id, $tree]);

            [$table, $idColumn, $treeColumn] = self::MAIN[$type] ?? self::OTHER;
            $this->run('DELETE FROM ' . $this->prefix . $table . ' WHERE ' . $idColumn . ' = ? AND ' . $treeColumn . ' = ?', [$id, $tree]);
        });
    }

    /**
     * @param list<int|string> $values
     */
    private function run(string $statement, array $values): void
    {
        $this->database->prepare($statement)->execute($values);
    }

    /**
     * The first column of every row a query finds.
     *
     * @param list<int|string> $values
     *
     * @return list<int|string>
     */
    private function column(string $query, array $values): array
    {
        $statement = $this->database->prepare($query);
        $statement->execute($values);
        $found = [];
        foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $value) {
            if (is_int($value) || is_string($value)) {
                $found[] = $value;
            }
        }

        return $found;
    }
}
