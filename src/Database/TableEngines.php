<?php

declare(strict_types=1);

namespace YooperGEDView\Database;

use InvalidArgumentException;
use PDO;

/**
 * Brings the tables of a MySQL or MariaDB site to InnoDB. PhpGedView made them MyISAM, which ignores transactions:
 * a save that stopped halfway stayed half done, whatever the program asked for. InnoDB undoes it.
 *
 * Only the site's own tables are touched (those whose names start with its prefix); another program's tables in
 * the same database are left as they are. Converting a table rewrites it and locks it while that lasts, which for
 * a family tree is seconds.
 */
final readonly class TableEngines
{
    /**
     * @param string $prefix the site's table prefix, from its settings; never from a request
     */
    public function __construct(private PDO $database, private string $prefix)
    {
        if (preg_match('/^[A-Za-z0-9_]*$/', $prefix) !== 1) {
            throw new InvalidArgumentException('A table prefix may hold only letters, digits and underscores.');
        }
    }

    /**
     * False for databases that have no engine per table (SQLite, PostgreSQL).
     */
    public function applies(): bool
    {
        return $this->database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    }

    /**
     * The site's tables that are not InnoDB, by name.
     *
     * @return list<string>
     */
    public function notInnoDb(): array
    {
        if (!$this->applies()) {
            return [];
        }
        $query = $this->database->prepare(
            "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'"
            . " AND ENGINE <> 'InnoDB' AND TABLE_NAME LIKE ? ORDER BY TABLE_NAME",
        );
        $query->execute([str_replace('_', '\_', $this->prefix) . '%']);

        return array_values(array_filter($query->fetchAll(PDO::FETCH_COLUMN), 'is_string'));
    }

    /**
     * Converts every table notInnoDb() names, one at a time; a table done stays done if a later one fails.
     *
     * @return list<string> the tables converted
     *
     * @throws \PDOException when the server refuses a table
     */
    public function convertAll(): array
    {
        $converted = [];
        foreach ($this->notInnoDb() as $table) {
            $this->database->exec('ALTER TABLE `' . str_replace('`', '``', $table) . '` ENGINE=InnoDB');
            $converted[] = $table;
        }

        return $converted;
    }
}
