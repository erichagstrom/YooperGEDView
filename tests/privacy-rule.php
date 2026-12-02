<?php

declare(strict_types=1);

// Usage: php privacy-rule.php <sqlite-file> <record id> <level: -1 to 2, or --none>
// Sets, or takes away, the privacy rule for one record of the test site's tree, where the program keeps the
// tree's privacy settings: in the database. Level 0 is "administrators only", 2 is "everyone".

if ($argc !== 4 || ($argv[3] !== '--none' && preg_match('/^(-1|[012])$/', $argv[3]) !== 1)) {
    fwrite(STDERR, "usage: php privacy-rule.php <sqlite-file> <record id> <level: -1 to 2, or --none>\n");
    exit(1);
}
$database = new PDO('sqlite:' . $argv[1], null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$tree = $database->query('SELECT gedcom_id FROM pgv_gedcom ORDER BY gedcom_id')->fetchColumn();
$find = $database->prepare('SELECT settings FROM pgv_privacy_settings WHERE gedcom_id = ?');
$find->execute([$tree]);
$stored = $find->fetchColumn();
$find = null;
// A tree with nothing saved has the defaults for everything that is not named here.
$settings = is_string($stored) ? json_decode($stored, true, 16, JSON_THROW_ON_ERROR) : [];
$rules = is_array($settings['person_privacy'] ?? null) ? $settings['person_privacy'] : [];
if ($argv[3] === '--none') {
    unset($rules[$argv[2]]);
} else {
    $rules[$argv[2]] = (int) $argv[3];
}
$settings['person_privacy'] = $rules;
$database->prepare('DELETE FROM pgv_privacy_settings WHERE gedcom_id = ?')->execute([$tree]);
$database->prepare('INSERT INTO pgv_privacy_settings (gedcom_id, settings) VALUES (?, ?)')
    ->execute([$tree, json_encode($settings, JSON_THROW_ON_ERROR)]);
