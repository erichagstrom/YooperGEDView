<?php

declare(strict_types=1);

namespace YooperGEDView\Security;

use InvalidArgumentException;
use PDO;
use RuntimeException;

/**
 * When each message from a visitor who has not signed in was sent, and from which address. Not the messages
 * themselves: this is only what the limit on them counts.
 */
final readonly class VisitorMessageRepository
{
    private string $table;

    /**
     * @param string $tablePrefix the site's table prefix, from its settings; never from a request
     */
    public function __construct(private PDO $database, string $tablePrefix)
    {
        if (preg_match('/^[A-Za-z0-9_]*$/', $tablePrefix) !== 1) {
            throw new InvalidArgumentException('A table prefix may hold only letters, digits and underscores.');
        }
        $this->table = $tablePrefix . 'visitor_message';
    }

    public function add(string $address, int $time): void
    {
        $statement = $this->database->prepare('INSERT INTO ' . $this->table . ' (ip_address, sent_time) VALUES (?, ?)');
        $statement->execute([$address, $time]);
    }

    public function countFromAddress(string $address, int $since): int
    {
        return $this->count('SELECT COUNT(*) FROM ' . $this->table . ' WHERE ip_address = ? AND sent_time >= ?', [$address, $since]);
    }

    public function countFromAnyone(int $since): int
    {
        return $this->count('SELECT COUNT(*) FROM ' . $this->table . ' WHERE sent_time >= ?', [$since]);
    }

    public function deleteBefore(int $time): void
    {
        $statement = $this->database->prepare('DELETE FROM ' . $this->table . ' WHERE sent_time < ?');
        $statement->execute([$time]);
    }

    /**
     * @param list<int|string> $values
     */
    private function count(string $sql, array $values): int
    {
        $statement = $this->database->prepare($sql);
        $statement->execute($values);
        $count = $statement->fetchColumn();
        if (!is_numeric($count)) {
            throw new RuntimeException('The visitors\' messages could not be counted.');
        }

        return (int) $count;
    }
}
