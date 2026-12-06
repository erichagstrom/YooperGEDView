<?php

declare(strict_types=1);

// Usage: php make-site-old.php <database> <index-folder>
// Makes the test site look as PhpGedView 4.3.0 would have left it, for trying "bin/yooper upgrade-from-pgv":
// every password stored as MD5-crypt (of "the-old-password"), every user set to German, the pending edits
// written as the PHP file PhpGedView kept them in, and the tree's settings in the PHP file it kept those in:
// the settings the program ships, with a word added to the title of every page to tell them by. On MariaDB the
// tables are made MyISAM, as PhpGedView made them.

require __DIR__ . '/database.php';

if ($argc !== 3 || !is_dir($argv[2])) {
    fwrite(STDERR, "usage: php make-site-old.php <database> <index-folder>\n");
    exit(1);
}
$database = testDatabase($argv[1]);
$database->prepare('UPDATE pgv_user SET password = ?')->execute([crypt('the-old-password', '$1$padpadpa$')]);
$database->exec("UPDATE pgv_user_setting SET setting_value = 'german' WHERE setting_name = 'language'");
$database->exec("UPDATE pgv_site_setting SET site_setting_value = '14' WHERE site_setting_name = 'PGV_SCHEMA_VERSION'");
if (testDatabaseIsMariaDb($database)) {
    foreach (testDatabaseTables($database) as $table) {
        $database->exec('ALTER TABLE `' . $table . '` ENGINE=MyISAM');
    }
}

$changes = <<<'PHP'
    <?php
    $pgv_changes = array();
    $pgv_changes["I3_sample.ged"] = array();
    // Start of change record.
    $change = array();
    $change["gid"] = 'I3';
    $change["gedcom"] = 'sample.ged';
    $change["type"] = 'replace';
    $change["status"] = 'submitted';
    $change["user"] = 'admin';
    $change["time"] = '1700000000';
    $change["undo"] = '0 @I3@ INDI
    1 NAME Carried /Over/
    1 SEX F';
    // End of change record.
    $pgv_changes["I3_sample.ged"][] = $change;
    ?>
    PHP;
if (file_put_contents($argv[2] . '/pgv_changes.php', $changes) === false) {
    fwrite(STDERR, "cannot write pgv_changes.php\n");
    exit(1);
}
$settings = file_get_contents(__DIR__ . '/../app/config_gedcom.php');
if ($settings === false || substr_count($settings, '$META_TITLE			= "";') !== 1) {
    fwrite(STDERR, "config_gedcom.php is not as expected\n");
    exit(1);
}
if (file_put_contents($argv[2] . '/sample.ged_conf.php', str_replace('$META_TITLE			= "";', '$META_TITLE			= "carried over from the old site";', $settings)) === false) {
    fwrite(STDERR, "cannot write sample.ged_conf.php\n");
    exit(1);
}
$database->exec('DELETE FROM pgv_tree_settings');
$database->exec("UPDATE pgv_gedcom_setting SET setting_value = '\${INDEX_DIRECTORY}sample.ged_conf.php' WHERE setting_name = 'config'");

// PhpGedView had no table for pending edits; whatever the test site holds there is not the old site's.
$database->exec('DELETE FROM pgv_pending_change');
foreach (['/pgv_changes.json', '/pgv_changes.json.carried-over'] as $file) {
    if (is_file($argv[2] . $file)) {
        unlink($argv[2] . $file);
    }
}
