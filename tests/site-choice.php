<?php

declare(strict_types=1);

// Usage: php site-choice.php <database> <NAME> <value>
// Puts one of the site's choices into the test site's database as it is given, checked by nothing. For checks
// of what the site does with a stored choice it cannot use.

require __DIR__ . '/database.php';

if ($argc !== 4) {
    fwrite(STDERR, "usage: php site-choice.php <database> <NAME> <value>\n");
    exit(1);
}
$database = testDatabase($argv[1]);
$database->prepare('DELETE FROM pgv_site_setting WHERE site_setting_name = ?')->execute([$argv[2]]);
$database->prepare('INSERT INTO pgv_site_setting (site_setting_name, site_setting_value) VALUES (?, ?)')->execute([$argv[2], $argv[3]]);
