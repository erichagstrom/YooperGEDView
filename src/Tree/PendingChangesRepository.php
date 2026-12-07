<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

use InvalidArgumentException;
use JsonException;
use PDO;
use YooperGEDView\Database\Transaction;

/**
 * Keeps the edits that wait to be accepted in the database, one row for each. They were one file in the index
 * folder that every save rewrote whole, so that two editors saving at the same time could lose each other's
 * edits.
 *
 * The inherited pages keep all pending edits in one array, change it and hand it back. This class remembers
 * the rows it gave out and, when the array comes back, removes only the rows that left it and adds only what
 * is new: what another editor saved in the meantime is not touched.
 */
final class PendingChangesRepository
{
    private readonly string $table;

    /** @var array<string, list<array{int, string}>> the rows this object read or wrote, by record: id and JSON */
    private array $known = [];

    /**
     * @param string $tablePrefix the site's table prefix, from its settings; never from a request
     */
    public function __construct(private readonly PDO $database, string $tablePrefix)
    {
        if (preg_match('/^[A-Za-z0-9_]*$/', $tablePrefix) !== 1) {
            throw new InvalidArgumentException('A table prefix may hold only letters, digits and underscores.');
        }
        $this->table = $tablePrefix . 'pending_change';
    }

    /**
     * Every pending edit, by record ("I1_tree.ged"), oldest first. A row that does not hold an edit is left
     * where it is and not given out.
     *
     * @return array<string, list<array<mixed>>>
     */
    public function load(): array
    {
        $this->known = [];
        $changes = [];
        $rows = $this->database->query('SELECT change_id, record_key, change_data FROM ' . $this->table . ' ORDER BY change_id');
        foreach ($rows === false ? [] : $rows->fetchAll(PDO::FETCH_NUM) as $row) {
            if (!is_array($row) || !is_numeric($row[0] ?? null) || !is_string($row[1] ?? null) || !is_string($row[2] ?? null)) {
                continue;
            }
            try {
                $change = json_decode($row[2], true, 16, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                continue;
            }
            if (!is_array($change)) {
                continue;
            }
            $this->known[$row[1]][] = [(int) $row[0], $row[2]];
            $changes[$row[1]][] = $change;
        }

        return $changes;
    }

    /**
     * Makes the table hold these edits, as far as this object knows the table: for each record, the edits it
     * read that are still at the front of the list stay, those after them are removed, and the rest of the
     * list is added in order. Rows it never read are another editor's and stay. All of it happens, or none: in a
     * transaction of its own, or in the one already open, which may still roll it back; load() again after that.
     *
     * @param array<array-key, mixed> $changes edits by record, as load() gives them; a record with none may be left out
     *
     * @throws JsonException when an edit cannot be written as JSON
     */
    public function store(array $changes): void
    {
        $wanted = [];
        foreach ($changes as $record => $edits) {
            if (!is_array($edits)) {
                continue;
            }
            foreach ($edits as $edit) {
                if (is_array($edit)) {
                    $wanted[(string) $record][] = json_encode($edit, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
                }
            }
        }

        $known = [];
        Transaction::run($this->database, function () use ($wanted, &$known): void {
            $delete = $this->database->prepare('DELETE FROM ' . $this->table . ' WHERE change_id = ?');
            $insert = $this->database->prepare('INSERT INTO ' . $this->table . ' (record_key, change_data) VALUES (?, ?)');
            foreach ($this->known as $record => $rows) {
                $kept = 0;
                $list = $wanted[$record] ?? [];
                while (isset($rows[$kept], $list[$kept]) && $rows[$kept][1] === $list[$kept]) {
                    $known[$record][] = $rows[$kept];
                    ++$kept;
                }
                foreach (array_slice($rows, $kept) as [$id]) {
                    $delete->execute([$id]);
                }
            }
            foreach ($wanted as $record => $list) {
                foreach (array_slice($list, count($known[$record] ?? [])) as $json) {
                    $insert->execute([$record, $json]);
                    $known[$record][] = [(int) $this->database->lastInsertId(), $json];
                }
            }
        });
        $this->known = $known;
    }
}
