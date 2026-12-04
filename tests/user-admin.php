<?php

declare(strict_types=1);

// Usage: php user-admin.php <address of the site> <administrator password>
// An administrator adds a user on the site's own page, the user signs in, and the administrator deletes them:
// what user administration is for, done the way a person does it. The user is made up and gone at the end.
// Prints one line for each thing checked, starting with "ok" or "FAIL".

require __DIR__ . '/browser.php';

const NEW_USER = 'newcomer';
const NEW_PASSWORD = 'test-newcomer-password';

function fail(string $message): never
{
    echo 'FAIL ', $message, "\n";
    exit(0);
}

function check(bool $passed, string $what): void
{
    echo $passed ? 'ok ' : 'FAIL ', $what, "\n";
}

function jar(): string
{
    $jar = tempnam(sys_get_temp_dir(), 'useradmin');
    if ($jar === false) {
        fail('cannot create a cookie file');
    }

    return $jar;
}

/** Whether the name and password sign someone in. */
function signsIn(string $base, string $user, string $password): bool
{
    $jar = jar();
    $form = formDefaults(request($base . 'login.php?url=index.php', $jar), 'loginform');
    $page = request($base . 'login.php', $jar, ['username' => $user, 'password' => $password] + $form['fields']);
    unlink($jar);

    return str_contains($page, 'logout=1');
}

/** The rows of the list of users that name the new user. */
function listed(string $base, string $jar): int
{
    return substr_count(request($base . 'useradmin.php?action=listusers', $jar), 'action=edituser&amp;username=' . NEW_USER . '&amp;');
}

if ($argc !== 3) {
    fail('usage: php user-admin.php <address of the site> <administrator password>');
}
$base = rtrim($argv[1], '/') . '/';
$admin = jar();
$form = formDefaults(request($base . 'login.php?url=index.php', $admin), 'loginform');
if (!str_contains(request($base . 'login.php', $admin, ['username' => 'admin', 'password' => $argv[2]] + $form['fields']), 'logout=1')) {
    fail('could not sign in as the administrator');
}
if (listed($base, $admin) !== 0) {
    fail('there is a user called ' . NEW_USER . ' already');
}

$form = formDefaults(request($base . 'useradmin.php?action=createform', $admin), 'newform');
$wanted = [
    'username' => NEW_USER,
    'firstname' => 'New',
    'lastname' => 'Comer',
    'pass1' => NEW_PASSWORD,
    'pass2' => NEW_PASSWORD,
    'emailaddress' => 'newcomer@example.org',
    'verified' => 'yes',
    'verified_by_admin' => 'yes',
];
$page = request($base . 'useradmin.php', $admin, $wanted + $form['fields']);
check(listed($base, $admin) === 1 && !str_contains($page, 'class="error"'), 'an administrator adds a user on the page for it');
check(signsIn($base, NEW_USER, NEW_PASSWORD), 'the new user signs in with the password they were given');
check(!signsIn($base, NEW_USER, NEW_PASSWORD . 'x'), 'and not with another');

$page = request($base . 'useradmin.php', $admin, ['pass2' => NEW_PASSWORD . 'x'] + $wanted + $form['fields']);
check(str_contains($page, 'class="error"') && listed($base, $admin) === 1, 'a second user of the same name is refused');

// Deleting is a form with the session's token, not a link: an address that says "delete" does nothing.
$page = request($base . 'useradmin.php?action=deleteuser&username=' . NEW_USER, $admin);
check(listed($base, $admin) === 1 && str_contains($page, 'name="action" value="deleteuser"'), 'an address that asks for the user to be deleted deletes nobody');
request($base . 'useradmin.php?action=createuser&username=another&pass1=' . NEW_PASSWORD . '&pass2=' . NEW_PASSWORD, $admin);
check(!str_contains(request($base . 'useradmin.php?action=listusers', $admin), 'username=another&amp;'), 'nor does one that asks for a user to be added add one');
request($base . 'useradmin.php', $admin, ['action' => 'deleteuser', 'username' => NEW_USER, 'csrf' => $form['fields']['csrf'] ?? '']);
check(listed($base, $admin) === 0, 'the administrator deletes the user with the form for it');
check(!signsIn($base, NEW_USER, NEW_PASSWORD), 'who can then no longer sign in');
unlink($admin);
