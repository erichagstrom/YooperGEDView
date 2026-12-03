<?php

declare(strict_types=1);

// Usage: php save-tree-settings.php <address of the site> <administrator password> <tree> <field> <value>
// Changes one field of a tree's settings page the way an administrator does: signs in, loads the page for the
// tree, puts the value in the field and sends everything the form holds. Then loads the page again and prints
// what that field holds now.

require __DIR__ . '/browser.php';

function fail(string $message): never
{
    fwrite(STDERR, 'save-tree-settings: ' . $message . "\n");
    exit(2);
}

if ($argc !== 6) {
    fail('usage: php save-tree-settings.php <address of the site> <administrator password> <tree> <field> <value>');
}
$base = rtrim($argv[1], '/') . '/';
$jar = tempnam(sys_get_temp_dir(), 'tree');
if ($jar === false) {
    fail('cannot create a cookie file');
}
$form = formDefaults(request($base . 'login.php?url=index.php', $jar), 'loginform');
$form['fields']['username'] = 'admin';
$form['fields']['password'] = $argv[2];
if (!str_contains(request($base . 'login.php', $jar, $form['fields']), 'logout=1')) {
    fail('could not sign in as the administrator');
}
$page = $base . 'editconfig_gedcom.php?ged=' . rawurlencode($argv[3]);
$form = formDefaults(request($page, $jar), 'configform');
if (!array_key_exists($argv[4], $form['fields'])) {
    fail('the form has no field called ' . $argv[4]);
}
$form['fields'][$argv[4]] = $argv[5];
$answer = request($base . 'editconfig_gedcom.php', $jar, $form['fields']);
if (preg_match('/Fatal error|Warning|Deprecated|ERROR [0-9]+:/', $answer) === 1) {
    fail('the page that answered the save shows an error');
}
$form = formDefaults(request($page, $jar), 'configform');
echo $form['fields'][$argv[4]] ?? '';
unlink($jar);
