<?php

declare(strict_types=1);

// Usage: php refuse.php <database> date <year> | pending-removal | off
// Makes the test site's database refuse one step of a save, so that the save can be made to fail halfway:
//   date <year>      indexing a date of that year, as MariaDB refuses one its column cannot hold;
//   pending-removal  taking an accepted edit out of the pending edits.
// "off" takes every such refusal away again.

require __DIR__ . '/database.php';

$what = $argv[2] ?? '';
if (!in_array($what, ['date', 'pending-removal', 'off'], true) || $argc !== ($what === 'date' ? 4 : 3)) {
    fwrite(STDERR, "usage: php refuse.php <database> date <year> | pending-removal | off\n");
    exit(1);
}
$database = testDatabase($argv[1]);
$mariaDb = testDatabaseIsMariaDb($database);

/** A trigger that refuses an INSERT or DELETE on a table, when the condition holds for the row. */
function refuse(PDO $database, bool $mariaDb, string $name, string $event, string $table, string $condition): void
{
    $database->exec($mariaDb
        ? "CREATE TRIGGER {$name} BEFORE {$event} ON {$table} FOR EACH ROW BEGIN IF {$condition}"
            . " THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'refused by the test'; END IF; END"
        : "CREATE TRIGGER {$name} BEFORE {$event} ON {$table} WHEN {$condition}"
            . " BEGIN SELECT RAISE(ABORT, 'refused by the test'); END");
}

if ($what === 'date') {
    refuse($database, $mariaDb, 'refuse_one_date', 'INSERT', 'pgv_dates', 'NEW.d_year = ' . (int) $argv[3]);
} elseif ($what === 'pending-removal') {
    refuse($database, $mariaDb, 'refuse_pending_removal', 'DELETE', 'pgv_pending_change', '1 = 1');
} else {
    $database->exec('DROP TRIGGER IF EXISTS refuse_one_date');
    $database->exec('DROP TRIGGER IF EXISTS refuse_pending_removal');
}
