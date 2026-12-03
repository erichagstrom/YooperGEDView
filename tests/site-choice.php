<?php

declare(strict_types=1);

// Usage: php site-choice.php <sqlite-file> <NAME> <value>
// Puts one of the site's choices into the test site's database as it is given, checked by nothing. For checks
// of what the site does with a stored choice it cannot use.

if ($argc !== 4) {
    fwrite(STDERR, "usage: php site-choice.php <sqlite-file> <NAME> <value>\n");
    exit(1);
}
$database = new PDO('sqlite:' . $argv[1], null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$database->prepare('DELETE FROM pgv_site_setting WHERE site_setting_name = ?')->execute([$argv[2]]);
$database->prepare('INSERT INTO pgv_site_setting (site_setting_name, site_setting_value) VALUES (?, ?)')->execute([$argv[2], $argv[3]]);
