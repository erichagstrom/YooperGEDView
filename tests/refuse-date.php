<?php

declare(strict_types=1);

// Usage: php refuse-date.php <sqlite-file> on <year> | off
// Makes the test site's database refuse to index a date of that year, as MariaDB refuses one its column cannot
// hold, so that a save can be made to fail halfway; "off" takes that away again.

if ($argc < 3 || !in_array($argv[2], ['on', 'off'], true) || ($argv[2] === 'on') !== ($argc === 4)) {
    fwrite(STDERR, "usage: php refuse-date.php <sqlite-file> on <year> | off\n");
    exit(1);
}
$database = new PDO('sqlite:' . $argv[1], null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if ($argv[2] === 'on') {
    $database->exec('CREATE TRIGGER refuse_one_date BEFORE INSERT ON pgv_dates WHEN NEW.d_year = ' . (int) $argv[3]
        . " BEGIN SELECT RAISE(ABORT, 'refused by the test'); END");
} else {
    $database->exec('DROP TRIGGER IF EXISTS refuse_one_date');
}
