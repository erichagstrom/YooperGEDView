<?php

declare(strict_types=1);

// Usage: php pending-changes.php <sqlite-file> [<record> [<text>]]
// Prints how many edits wait to be accepted in the test site's database: all of them, those to one record of
// the sample tree (I2, for example), or those to that record that hold a text.

if ($argc < 2 || $argc > 4) {
    fwrite(STDERR, "usage: php pending-changes.php <sqlite-file> [<record> [<text>]]\n");
    exit(1);
}
$database = new PDO('sqlite:' . $argv[1], null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if ($argc === 4) {
    $count = $database->prepare('SELECT COUNT(*) FROM pgv_pending_change WHERE record_key = ? AND INSTR(change_data, ?) > 0');
    $count->execute([$argv[2] . '_sample.ged', $argv[3]]);
} elseif ($argc === 3) {
    $count = $database->prepare('SELECT COUNT(*) FROM pgv_pending_change WHERE record_key = ?');
    $count->execute([$argv[2] . '_sample.ged']);
} else {
    $count = $database->query('SELECT COUNT(*) FROM pgv_pending_change');
}
echo $count->fetchColumn(), "\n";
