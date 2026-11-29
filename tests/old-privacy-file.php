<?php

declare(strict_types=1);

// Usage: php old-privacy-file.php <sqlite-file> <index-folder> <privacy file to put there, or --none>
// Leaves the test site's tree as a tree moved from PhpGedView is found: no privacy settings saved for it, and
// its privacy file in the index folder (<tree>_priv.php), which the program must read as text and never run.
// With --none the file is taken away again and the tree is back at the default settings.

const TREE = 'sample.ged';

if ($argc !== 4 || !is_dir($argv[2]) || ($argv[3] !== '--none' && !is_file($argv[3]))) {
    fwrite(STDERR, "usage: php old-privacy-file.php <sqlite-file> <index-folder> <privacy file, or --none>\n");
    exit(1);
}
$file = $argv[2] . '/' . TREE . '_priv.php';
if ($argv[3] === '--none') {
    if (is_file($file)) {
        unlink($file);
    }
} elseif (!copy($argv[3], $file)) {
    fwrite(STDERR, "cannot write {$file}\n");
    exit(1);
}
$database = new PDO('sqlite:' . $argv[1], null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$database->exec('DELETE FROM pgv_privacy_settings');
// Where PhpGedView noted the tree's privacy file, in its own way of writing the index folder.
$database->prepare("UPDATE pgv_gedcom_setting SET setting_value = ? WHERE setting_name = 'privacy'")
    ->execute([$argv[3] === '--none' ? 'privacy.php' : '${INDEX_DIRECTORY}' . TREE . '_priv.php']);
