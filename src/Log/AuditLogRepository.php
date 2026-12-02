<?php

declare(strict_types=1);

namespace YooperGEDView\Log;

use InvalidArgumentException;
use PDO;

/**
 * The record of what administrators did to the site: accounts made, approved and deleted, passwords set,
 * settings changed, trees deleted, addresses banned. Kept in the database, where the web server's own
 * files cannot be used to change it, and read on a page of its own.
 */
final readonly class AuditLogRepository
{
    /** No entry is longer than this: what happened, not what was sent. */
    private const int LONGEST_ENTRY = 500;

    private string $table;

    /**
     * @param string $tablePrefix the site's table prefix, from its settings; never from a request
     */
    public function __construct(private PDO $database, string $tablePrefix)
    {
        if (preg_match('/^[A-Za-z0-9_]*$/', $tablePrefix) !== 1) {
            throw new InvalidArgumentException('A table prefix may hold only letters, digits and underscores.');
        }
        $this->table = $tablePrefix . 'audit_log';
    }

    /**
     * @param string $who the user name of whoever did it, or the name of the program that did
     * @param string $address where from: an IP address, or "cli" for the command line
     * @param string $what what was done, in a sentence; never a password or a link
     */
    public function add(int $time, string $who, string $address, string $what): void
    {
        $this->database
            ->prepare('INSERT INTO ' . $this->table . ' (log_time, user_name, ip_address, action) VALUES (?, ?, ?, ?)')
            ->execute([$time, mb_substr($who, 0, 64), mb_substr($address, 0, 45), mb_substr($this->oneLine($what), 0, self::LONGEST_ENTRY)]);
    }

    /**
     * The newest entries, newest first.
     *
     * @return list<array{time: int, who: string, address: string, what: string}>
     */
    public function newest(int $limit): array
    {
        $statement = $this->database->prepare(
            'SELECT log_time, user_name, ip_address, action FROM ' . $this->table . ' ORDER BY audit_id DESC LIMIT ' . max(1, min($limit, 1000)),
        );
        $statement->execute();
        $entries = [];
        foreach ($statement->fetchAll(PDO::FETCH_NUM) as $row) {
            if (is_array($row) && is_numeric($row[0]) && is_string($row[1]) && is_string($row[2]) && is_string($row[3])) {
                $entries[] = ['time' => (int) $row[0], 'who' => $row[1], 'address' => $row[2], 'what' => $row[3]];
            }
        }

        return $entries;
    }

    private function oneLine(string $text): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $text));
    }
}
