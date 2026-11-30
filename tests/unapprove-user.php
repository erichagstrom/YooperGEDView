<?php

declare(strict_types=1);

// Usage: php unapprove-user.php <sqlite-file> <user-name>
// Marks a user of the test site as not yet approved by an administrator, as accounts carried over from an older
// site often are: such an account cannot sign in whatever its password.

if ($argc !== 3) {
    fwrite(STDERR, "usage: php unapprove-user.php <sqlite-file> <user-name>\n");
    exit(1);
}
$database = new PDO('sqlite:' . $argv[1], null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$statement = $database->prepare(
    "UPDATE pgv_user_setting SET setting_value = 'no' WHERE setting_name = 'verified_by_admin'"
    . ' AND user_id = (SELECT user_id FROM pgv_user WHERE user_name = ?)',
);
$statement->execute([$argv[2]]);
if ($statement->rowCount() !== 1) {
    fwrite(STDERR, "no user called {$argv[2]}, or nothing says whether they are approved\n");
    exit(1);
}
