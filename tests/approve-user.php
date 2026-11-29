<?php

declare(strict_types=1);

// Usage: php approve-user.php <address of the site> <administrator password> <sqlite-file> <user-name>
// Marks the user of the test site as not yet approved, then approves them the way an administrator does: on the
// user's page in user administration. Prints the page the site answers with, which is where PhpGedView showed an
// error; the site also sends the user a message to say so.

require __DIR__ . '/browser.php';

function fail(string $message): never
{
    fwrite(STDERR, 'approve-user: ' . $message . "\n");
    exit(2);
}

if ($argc !== 5) {
    fail('usage: php approve-user.php <address of the site> <administrator password> <sqlite-file> <user-name>');
}
$base = rtrim($argv[1], '/') . '/';
$database = new PDO('sqlite:' . $argv[3], null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$unapprove = $database->prepare(
    "UPDATE pgv_user_setting SET setting_value = 'no' WHERE setting_name = 'verified_by_admin'"
    . ' AND user_id = (SELECT user_id FROM pgv_user WHERE user_name = ?)',
);
$unapprove->execute([$argv[4]]);
if ($unapprove->rowCount() !== 1) {
    fail('no user called ' . $argv[4] . ', or nothing says whether they are approved');
}
$unapprove = null;
$database = null;

$jar = tempnam(sys_get_temp_dir(), 'approve');
if ($jar === false) {
    fail('cannot create a cookie file');
}
$form = formDefaults(request($base . 'login.php?url=index.php', $jar), 'loginform');
$form['fields']['username'] = 'admin';
$form['fields']['password'] = $argv[2];
if (!str_contains(request($base . 'login.php', $jar, $form['fields']), 'logout=1')) {
    fail('could not sign in as the administrator');
}
$form = formDefaults(request($base . 'useradmin.php?action=edituser&username=' . rawurlencode($argv[4]), $jar), 'editform');
if (isset($form['fields']['verified_by_admin'])) {
    fail('the user is shown as approved already');
}
$form['fields']['verified_by_admin'] = 'yes';
echo request($base . 'useradmin.php', $jar, $form['fields']);
unlink($jar);
