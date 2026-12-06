<?php

declare(strict_types=1);

// The test site's database, for the helper scripts of the smoke test. It is named in one of two ways:
//   a path               the SQLite file of a site served by tests/serve.sh
//   mariadb:<name>       the MariaDB database of that name, on the server the DB_* settings in the environment
//                        name (DB_HOST, DB_PORT, DB_USER, DB_PASSWORD), as tests/serve.sh is given them
// Run by itself it prepares MariaDB databases for a run of the smoke test:
//   php database.php empty <database>          drops every table in it
//   php database.php copy <from> <to>          empties <to> and fills it with the tables and rows of <from>

require_once dirname(__DIR__) . '/vendor/autoload.php';

use YooperGEDView\Database\ConnectionFactory;

function testDatabase(string $where): PDO
{
    if (str_starts_with($where, 'mariadb:')) {
        $settings = array_filter(getenv(), static fn(string $name): bool => str_starts_with($name, 'DB_'), ARRAY_FILTER_USE_KEY);
        $settings['DB_TYPE'] = 'mysql';
        $settings['DB_NAME'] = substr($where, strlen('mariadb:'));

        return (new ConnectionFactory())->fromEnvironment($settings);
    }

    return (new ConnectionFactory())->fromEnvironment(['DB_TYPE' => 'sqlite', 'DB_NAME' => $where]);
}

function testDatabaseIsMariaDb(PDO $database): bool
{
    return $database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
}

/**
 * The names of the program's tables, in order.
 *
 * @return list<string>
 */
function testDatabaseTables(PDO $database): array
{
    $query = testDatabaseIsMariaDb($database)
        ? "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'pgv\\_%' ORDER BY TABLE_NAME"
        : "SELECT name FROM sqlite_master WHERE type = 'table' AND name LIKE 'pgv\\_%' ESCAPE '\\' ORDER BY name";
    $found = $database->query($query);
    $tables = [];
    foreach ($found === false ? [] : $found->fetchAll(PDO::FETCH_COLUMN) as $table) {
        if (is_string($table)) {
            $tables[] = $table;
        }
    }

    return $tables;
}

/**
 * Every table of a MariaDB database, the program's or not.
 *
 * @return list<string>
 */
function testDatabaseAllTables(PDO $database): array
{
    $found = $database->query('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME');

    return array_values(array_filter($found === false ? [] : $found->fetchAll(PDO::FETCH_COLUMN), 'is_string'));
}

function testDatabaseEmpty(PDO $database): void
{
    $database->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach (testDatabaseAllTables($database) as $table) {
        $database->exec('DROP TABLE `' . str_replace('`', '``', $table) . '`');
    }
    $database->exec('SET FOREIGN_KEY_CHECKS = 1');
    // A site's database holds utf8mb4 once upgrade-from-pgv has been run on it, and so does every live site. A
    // server's own default may be latin1, which a new database takes unless told otherwise.
    $database->exec('ALTER DATABASE CHARACTER SET utf8mb4 COLLATE utf8mb4_swedish_ci');
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $command = $argv[1] ?? '';
    if ($command === 'empty' && $argc === 3 && str_starts_with($argv[2], 'mariadb:')) {
        testDatabaseEmpty(testDatabase($argv[2]));
        exit(0);
    }
    if ($command === 'copy' && $argc === 4 && str_starts_with($argv[2], 'mariadb:') && str_starts_with($argv[3], 'mariadb:')) {
        $from = substr($argv[2], strlen('mariadb:'));
        $target = testDatabase($argv[3]);
        testDatabaseEmpty($target);
        $source = testDatabase($argv[2]);
        foreach (testDatabaseAllTables($source) as $table) {
            $name = '`' . str_replace('`', '``', $table) . '`';
            $origin = '`' . str_replace('`', '``', $from) . '`.' . $name;
            $target->exec('CREATE TABLE ' . $name . ' LIKE ' . $origin);
            $target->exec('INSERT INTO ' . $name . ' SELECT * FROM ' . $origin);
        }
        exit(0);
    }
    fwrite(STDERR, "usage: php database.php empty mariadb:<name> | copy mariadb:<from> mariadb:<to>\n");
    exit(1);
}
