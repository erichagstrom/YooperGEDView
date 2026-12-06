<?php

declare(strict_types=1);

// Usage: php refuse-date.php <database> on <year> | off
// Makes the test site's database refuse to index a date of that year, as MariaDB refuses one its column cannot
// hold, so that a save can be made to fail halfway; "off" takes that away again.

require __DIR__ . '/database.php';

if ($argc < 3 || !in_array($argv[2], ['on', 'off'], true) || ($argv[2] === 'on') !== ($argc === 4)) {
    fwrite(STDERR, "usage: php refuse-date.php <database> on <year> | off\n");
    exit(1);
}
$database = testDatabase($argv[1]);
if ($argv[2] === 'on') {
    $year = (int) $argv[3];
    $database->exec(testDatabaseIsMariaDb($database)
        ? 'CREATE TRIGGER refuse_one_date BEFORE INSERT ON pgv_dates FOR EACH ROW BEGIN IF NEW.d_year = ' . $year
            . " THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'refused by the test'; END IF; END"
        : 'CREATE TRIGGER refuse_one_date BEFORE INSERT ON pgv_dates WHEN NEW.d_year = ' . $year
            . " BEGIN SELECT RAISE(ABORT, 'refused by the test'); END");
} else {
    $database->exec('DROP TRIGGER IF EXISTS refuse_one_date');
}
