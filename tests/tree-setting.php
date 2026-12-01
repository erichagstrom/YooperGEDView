<?php

declare(strict_types=1);

// Usage: php tree-setting.php <sqlite-file> <NAME> <value>
// Changes one setting of the test site's tree where the program keeps them, in the database. "true" and "false"
// are on and off; anything else is a text. For checks that need a tree set up another way than the test site is.

if ($argc !== 4) {
    fwrite(STDERR, "usage: php tree-setting.php <sqlite-file> <NAME> <value>\n");
    exit(1);
}
$database = new PDO('sqlite:' . $argv[1], null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$tree = $database->query('SELECT gedcom_id FROM pgv_gedcom ORDER BY gedcom_id')->fetchColumn();
$find = $database->prepare('SELECT settings FROM pgv_tree_settings WHERE gedcom_id = ?');
$find->execute([$tree]);
$stored = $find->fetchColumn();
$find = null;
// A tree with nothing saved has the defaults for everything that is not named here.
$settings = is_string($stored) ? json_decode($stored, true, 8, JSON_THROW_ON_ERROR) : [];
$settings[$argv[2]] = match ($argv[3]) {
    'true' => true,
    'false' => false,
    default => $argv[3],
};
$database->prepare('DELETE FROM pgv_tree_settings WHERE gedcom_id = ?')->execute([$tree]);
$database->prepare('INSERT INTO pgv_tree_settings (gedcom_id, settings) VALUES (?, ?)')
    ->execute([$tree, json_encode($settings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
