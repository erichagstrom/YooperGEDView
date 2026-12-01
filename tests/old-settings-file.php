<?php

declare(strict_types=1);

// Usage: php old-settings-file.php <sqlite-file> <index-folder> <settings file to put there, or --none>
// Leaves the test site's tree as a tree moved from PhpGedView is found: no settings saved for it, and its
// settings file in the index folder (<tree>_conf.php), which the program must read as text and never run.
// With --none the file is taken away again and the tree is back at the program's defaults.

const TREE = 'sample.ged';

if ($argc !== 4 || !is_dir($argv[2]) || ($argv[3] !== '--none' && !is_file($argv[3]))) {
    fwrite(STDERR, "usage: php old-settings-file.php <sqlite-file> <index-folder> <settings file, or --none>\n");
    exit(1);
}
$file = $argv[2] . '/' . TREE . '_conf.php';
if ($argv[3] === '--none') {
    if (is_file($file)) {
        unlink($file);
    }
} elseif (!copy($argv[3], $file)) {
    fwrite(STDERR, "cannot write {$file}\n");
    exit(1);
}
$database = new PDO('sqlite:' . $argv[1], null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$database->exec('DELETE FROM pgv_tree_settings');
// Where PhpGedView noted the tree's settings file, in its own way of writing the index folder.
$database->prepare("UPDATE pgv_gedcom_setting SET setting_value = ? WHERE setting_name = 'config'")
    ->execute([$argv[3] === '--none' ? 'config_gedcom.php' : '${INDEX_DIRECTORY}' . TREE . '_conf.php']);
