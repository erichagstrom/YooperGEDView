<?php

declare(strict_types=1);

// Usage: php refuse.php <database> date <year> | pending-removal | pending <record> | removal <table> <column> <id>
//        | insertion <table> <column> <id> | off
// Makes the test site's database refuse one step of a save, so that the save can be made to fail halfway:
//   date <year>                     indexing a date of that year, as MariaDB refuses one its column cannot hold;
//   pending-removal                 taking an accepted edit out of the pending edits;
//   pending <record>                adding a pending edit to that record ("I8_sample.ged");
//   removal <table> <column> <id>   deleting the row of that table whose column holds the id ("pgv_sources s_id S1");
//   insertion <table> <column> <id> adding a row to that table whose column holds the id ("pgv_dates d_gid F6").
// "off" takes every such refusal away again.

require __DIR__ . '/database.php';

$what = $argv[2] ?? '';
$arguments = ['date' => 4, 'pending-removal' => 3, 'pending' => 4, 'removal' => 6, 'insertion' => 6, 'off' => 3];
if (!isset($arguments[$what]) || $argc !== $arguments[$what]
    || (($what === 'removal' || $what === 'insertion') && preg_match('/^[a-z_]+$/', $argv[3] . $argv[4]) !== 1)) {
    fwrite(STDERR, "usage: php refuse.php <database> date <year> | pending-removal | pending <record> | removal|insertion <table> <column> <id> | off\n");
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
} elseif ($what === 'pending') {
    refuse($database, $mariaDb, 'refuse_pending', 'INSERT', 'pgv_pending_change', 'NEW.record_key = ' . $database->quote($argv[3]));
} elseif ($what === 'removal') {
    refuse($database, $mariaDb, 'refuse_removal', 'DELETE', $argv[3], 'OLD.' . $argv[4] . ' = ' . $database->quote($argv[5]));
} elseif ($what === 'insertion') {
    refuse($database, $mariaDb, 'refuse_insertion', 'INSERT', $argv[3], 'NEW.' . $argv[4] . ' = ' . $database->quote($argv[5]));
} else {
    foreach (['refuse_one_date', 'refuse_pending_removal', 'refuse_pending', 'refuse_removal', 'refuse_insertion'] as $trigger) {
        $database->exec('DROP TRIGGER IF EXISTS ' . $trigger);
    }
}
