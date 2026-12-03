<?php

declare(strict_types=1);

// Usage: php pending-changes.php <sqlite-file> [<record>]
// Prints how many edits wait to be accepted in the test site's database: all of them, or those to one record
// of the sample tree (I2, for example).

if ($argc !== 2 && $argc !== 3) {
    fwrite(STDERR, "usage: php pending-changes.php <sqlite-file> [<record>]\n");
    exit(1);
}
$database = new PDO('sqlite:' . $argv[1], null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if ($argc === 3) {
    $count = $database->prepare('SELECT COUNT(*) FROM pgv_pending_change WHERE record_key = ?');
    $count->execute([$argv[2] . '_sample.ged']);
} else {
    $count = $database->query('SELECT COUNT(*) FROM pgv_pending_change');
}
echo $count->fetchColumn(), "\n";
