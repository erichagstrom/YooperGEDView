<?php

declare(strict_types=1);

// Usage: php failed-sign-ins.php <database> <user-name> [--forget]
// Prints how many failed sign-ins the test site has recorded for a user name. With --forget, deletes them
// afterwards, which lifts the limit on attempts for that name.

require __DIR__ . '/database.php';

if ($argc !== 3 && !($argc === 4 && $argv[3] === '--forget')) {
    fwrite(STDERR, "usage: php failed-sign-ins.php <database> <user-name> [--forget]\n");
    exit(1);
}
$database = testDatabase($argv[1]);
$statement = $database->prepare('SELECT COUNT(*) FROM pgv_sign_in_attempt WHERE user_name = ? AND success = 0');
$statement->execute([$argv[2]]);
echo $statement->fetchColumn(), "\n";
if ($argc === 4) {
    $database->prepare('DELETE FROM pgv_sign_in_attempt WHERE user_name = ? AND success = 0')->execute([$argv[2]]);
}
