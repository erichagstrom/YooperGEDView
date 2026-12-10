<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

use Closure;
use InvalidArgumentException;
use PDO;

/**
 * IDs for the media objects a tree is given: the tree's prefix for them and the next number that no record of
 * the tree has, and no record that waits to be accepted.
 *
 * The number comes from one of two counts. An import keeps a running count while it reads its file, and
 * writes it down when the file is done; anything else takes the count the tree keeps in the database, and
 * moves it on. This is PhpGedView 4.3.0's get_new_xref() for a media object (decision 254).
 */
final class NewMediaIds
{
    /** The highest number an ID is given: the count's column had 32 bits in PhpGedView's databases. */
    private const int HIGHEST = 2147483646;

    private readonly string $prefix;

    /**
     * @param string                $tablePrefix the site's table prefix, from its settings; never from a request
     * @param string                $idPrefix    what the tree's media IDs start with, from its settings
     * @param int|null              $running     the running count of an import: the next number to use; null to
     *                                           use the count the tree keeps
     * @param Closure(string): bool $waiting     whether a record with this ID waits to be accepted
     */
    public function __construct(
        private readonly PDO $database,
        string $tablePrefix,
        private readonly int $tree,
        private readonly string $idPrefix,
        private ?int $running,
        private readonly Closure $waiting,
    ) {
        if (preg_match('/^[A-Za-z0-9_]*$/', $tablePrefix) !== 1) {
            throw new InvalidArgumentException('A table prefix may hold only letters, digits and underscores.');
        }
        $this->prefix = $tablePrefix;
    }

    /**
     * The running count as it is now, for the import to keep: one more than the number the last ID started
     * looking from. Null when the tree's own count is used.
     */
    public function running(): ?int
    {
        return $this->running;
    }

    public function next(): string
    {
        $counted = $this->running === null;
        if ($counted) {
            $number = $this->kept();
        } else {
            $number = $this->running;
            $this->running = $number + 1;
        }

        $number = self::within($number);
        while ($this->has($this->idPrefix . $number) || ($this->waiting)($this->idPrefix . $number)) {
            $number = self::within($number + 1);
        }

        if ($counted) {
            $this->run('UPDATE ' . $this->prefix . 'nextid SET ni_id = ? WHERE ni_type = ? AND ni_gedfile = ?', [$number + 1, 'OBJE', $this->tree]);
        }

        return $this->idPrefix . $number;
    }

    /**
     * The count the tree keeps. A tree that keeps none starts one at 1.
     */
    private function kept(): int
    {
        $kept = $this->first('SELECT ni_id FROM ' . $this->prefix . 'nextid WHERE ni_type = ? AND ni_gedfile = ?', ['OBJE', $this->tree]);
        if ($kept === null) {
            $this->run('INSERT INTO ' . $this->prefix . 'nextid (ni_id, ni_type, ni_gedfile) VALUES (?, ?, ?)', [2, 'OBJE', $this->tree]);

            return 1;
        }

        return (int) $kept;
    }

    private static function within(int $number): int
    {
        return $number > self::HIGHEST || $number <= 0 ? 1 : $number;
    }

    /**
     * Whether the tree has a record with this ID, of any kind: first letter for letter, then as the database
     * compares text, which finds M1 for m1 where "=" does not.
     */
    private function has(string $id): bool
    {
        foreach (['= ?', "LIKE ? ESCAPE '@'"] as $same) {
            $text = $this->first(
                'SELECT i_gedcom FROM ' . $this->prefix . 'individuals WHERE i_id ' . $same . ' AND i_file = ? UNION ALL '
                . 'SELECT f_gedcom FROM ' . $this->prefix . 'families WHERE f_id ' . $same . ' AND f_file = ? UNION ALL '
                . 'SELECT s_gedcom FROM ' . $this->prefix . 'sources WHERE s_id ' . $same . ' AND s_file = ? UNION ALL '
                . 'SELECT m_gedrec FROM ' . $this->prefix . 'media WHERE m_media ' . $same . ' AND m_gedfile = ? UNION ALL '
                . 'SELECT o_gedcom FROM ' . $this->prefix . 'other WHERE o_id ' . $same . ' AND o_file = ?',
                [$id, $this->tree, $id, $this->tree, $id, $this->tree, $id, $this->tree, $id, $this->tree],
            );
            // A record without text is none, as PhpGedView has it.
            if ($text !== null && $text !== '' && $text !== '0') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<int|string> $values
     */
    private function first(string $query, array $values): ?string
    {
        $statement = $this->database->prepare($query);
        $statement->execute($values);
        $found = $statement->fetchColumn();

        return $found === false || $found === null ? null : (string) $found;
    }

    /**
     * @param list<int|string> $values
     */
    private function run(string $query, array $values): void
    {
        $this->database->prepare($query)->execute($values);
    }
}
