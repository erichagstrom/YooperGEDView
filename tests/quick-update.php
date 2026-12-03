<?php

declare(strict_types=1);

// Usage: php quick-update.php <address of the site> <administrator password> <record> <field> <value>
// Changes one field of a person on the quick update form the way an editor does: signs in, loads the form for
// the record, puts the value in the field and sends everything the form holds. Prints the page the site
// answers with.

require __DIR__ . '/browser.php';

function fail(string $message): never
{
    fwrite(STDERR, 'quick-update: ' . $message . "\n");
    exit(2);
}

if ($argc !== 6) {
    fail('usage: php quick-update.php <address of the site> <administrator password> <record> <field> <value>');
}
$base = rtrim($argv[1], '/') . '/';
$jar = tempnam(sys_get_temp_dir(), 'quick');
if ($jar === false) {
    fail('cannot create a cookie file');
}
$form = formDefaults(request($base . 'login.php?url=index.php', $jar), 'loginform');
$form['fields']['username'] = 'admin';
$form['fields']['password'] = $argv[2];
if (!str_contains(request($base . 'login.php', $jar, $form['fields']), 'logout=1')) {
    fail('could not sign in as the administrator');
}
$form = formDefaults(request($base . 'edit_quickupdate.php?pid=' . rawurlencode($argv[3]), $jar), 'quickupdate');
if (!array_key_exists($argv[4], $form['fields'])) {
    fail('the form has no field called ' . $argv[4]);
}
$form['fields'][$argv[4]] = $argv[5];
echo request($base . 'edit_quickupdate.php?pid=' . rawurlencode($argv[3]), $jar, $form['fields']);
unlink($jar);
