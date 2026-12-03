<?php

declare(strict_types=1);

// Usage: php stored-block.php <sqlite-file> show         prints what is stored for each FAQ entry, a line each
//        php stored-block.php <sqlite-file> old-format   rewrites those values as PhpGedView kept them
//        php stored-block.php <sqlite-file> object       stores, as every entry's text, the old format's
//                                                        description of an object
// For the smoke test: the FAQ entries are the values a site keeps in the "blocks" table that an administrator
// can write from a page. The old format is written out here by hand; nothing in this file reads it.

if ($argc !== 3 || !in_array($argv[2], ['show', 'old-format', 'object'], true)) {
    fwrite(STDERR, "usage: php stored-block.php <sqlite-file> show|old-format|object\n");
    exit(1);
}
$database = new PDO('sqlite:' . $argv[1], null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$rows = $database->query("SELECT b_id, b_config FROM pgv_blocks WHERE b_name = 'faq' ORDER BY b_id")->fetchAll(PDO::FETCH_ASSOC);
if ($argv[2] === 'show') {
    foreach ($rows as $row) {
        echo $row['b_config'], "\n";
    }
    exit(0);
}
$change = $database->prepare('UPDATE pgv_blocks SET b_config = ? WHERE b_id = ?');
foreach ($rows as $row) {
    if ($argv[2] === 'object') {
        $change->execute(['O:8:"stdClass":1:{s:4:"text";s:16:"made from a text";}', $row['b_id']]);
        continue;
    }
    $text = json_decode((string) $row['b_config'], true, 8, JSON_THROW_ON_ERROR);
    if (!is_string($text)) {
        fwrite(STDERR, "entry {$row['b_id']} is not stored as a JSON text\n");
        exit(1);
    }
    $change->execute(['s:' . strlen($text) . ':"' . $text . '";', $row['b_id']]);
}
