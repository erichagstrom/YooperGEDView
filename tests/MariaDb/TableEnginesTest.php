<?php

declare(strict_types=1);

namespace YooperGEDView\MariaDbTests;

use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Database\ConnectionFactory;
use YooperGEDView\Database\TableEngines;

/**
 * Converts made-up tables to InnoDB on a real MariaDB server. It needs an empty database it may do anything in,
 * named by DB_HOST, DB_PORT, DB_NAME, DB_USER and DB_PASSWORD, and fails without one. Every table it makes starts
 * with "te".
 */
#[CoversClass(TableEngines::class)]
final class TableEnginesTest extends TestCase
{
    private PDO $database;

    protected function setUp(): void
    {
        $settings = array_filter(getenv(), static fn(string $name): bool => str_starts_with($name, 'DB_'), ARRAY_FILTER_USE_KEY);
        if (($settings['DB_NAME'] ?? '') === '') {
            self::fail('These tests need a MariaDB database: set DB_HOST, DB_PORT, DB_NAME, DB_USER and DB_PASSWORD. See tests/README.md.');
        }
        $settings['DB_TYPE'] = 'mysql';
        $this->database = (new ConnectionFactory())->fromEnvironment($settings);
        $this->dropTables();
    }

    protected function tearDown(): void
    {
        $this->dropTables();
    }

    public function testOnlyThisSitesTablesThatAreNotInnoDbAreNamed(): void
    {
        $this->database->exec('CREATE TABLE te_people (id INT NOT NULL PRIMARY KEY) ENGINE=MyISAM');
        $this->database->exec('CREATE TABLE te_places (id INT NOT NULL PRIMARY KEY) ENGINE=InnoDB');
        $this->database->exec('CREATE TABLE te_names (id INT NOT NULL PRIMARY KEY) ENGINE=Aria');
        // Another program's tables: one whose name differs only where the prefix has an underscore.
        $this->database->exec('CREATE TABLE teXother (id INT NOT NULL PRIMARY KEY) ENGINE=MyISAM');
        $this->database->exec('CREATE TABLE tex_other (id INT NOT NULL PRIMARY KEY) ENGINE=MyISAM');
        $this->database->exec('CREATE VIEW te_view AS SELECT id FROM te_people');

        self::assertTrue((new TableEngines($this->database, 'te_'))->applies());
        self::assertSame(['te_names', 'te_people'], (new TableEngines($this->database, 'te_'))->notInnoDb());
    }

    public function testEveryTableNamedIsConvertedAndKeepsWhatItHeld(): void
    {
        $this->database->exec("CREATE TABLE te_people (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(255) NOT NULL, record LONGTEXT NULL, KEY (name)) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
        $this->database->exec("INSERT INTO te_people (name, record) VALUES ('Björk', '0 @I1@ INDI'), ('Åsa', NULL)");
        $this->database->exec('CREATE TABLE tex_other (id INT NOT NULL PRIMARY KEY) ENGINE=MyISAM');
        $engines = new TableEngines($this->database, 'te_');

        self::assertSame(['te_people'], $engines->convertAll());
        self::assertSame([], $engines->notInnoDb());
        self::assertSame([], $engines->convertAll());
        self::assertSame('InnoDB', $this->engine('te_people'));
        self::assertSame('MyISAM', $this->engine('tex_other'));
        self::assertSame([['name' => 'Björk', 'record' => '0 @I1@ INDI'], ['name' => 'Åsa', 'record' => null]], $this->database->query('SELECT name, record FROM te_people ORDER BY id')?->fetchAll(PDO::FETCH_ASSOC));
    }

    public function testAConvertedTableUndoesWhatWasNotCommitted(): void
    {
        $this->database->exec('CREATE TABLE te_people (id INT NOT NULL PRIMARY KEY) ENGINE=MyISAM');
        (new TableEngines($this->database, 'te_'))->convertAll();

        $this->database->beginTransaction();
        $this->database->exec('INSERT INTO te_people VALUES (1)');
        $this->database->rollBack();

        self::assertSame(0, (int) $this->database->query('SELECT COUNT(*) FROM te_people')?->fetchColumn());
    }

    private function engine(string $table): string
    {
        $query = $this->database->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
        $query->execute([$table]);

        return (string) $query->fetchColumn();
    }

    private function dropTables(): void
    {
        $this->database->exec('DROP VIEW IF EXISTS te_view');
        $statement = $this->database->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'te%'");
        foreach ($statement === false ? [] : $statement->fetchAll(PDO::FETCH_COLUMN) as $table) {
            if (is_string($table) && preg_match('/^te\w+$/', $table) === 1) {
                $this->database->exec('DROP TABLE `' . $table . '`');
            }
        }
    }
}
