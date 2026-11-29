<?php

declare(strict_types=1);

// Usage: php provision.php <base-url> <site-dir>
//    or: php provision.php <base-url> --phpgedview
// With --phpgedview the site is the reference site, PhpGedView 4.3.0 itself (tests/reference): its administrator
// is made the way that release stored one, the sample tree is already in its index folder, and the DB_ variables
// must name its database.
// The site's database is the SQLite file that tests/serve.sh sets up, unless DB_TYPE is set in the environment:
// then it is the one named by DB_TYPE, DB_HOST, DB_PORT, DB_NAME, DB_USER and DB_PASSWORD, as for bin/yooper.
// Turns a freshly started test site (tests/serve.sh) into a usable one: creates the administrator and imports
// tests/fixtures/sample.ged through the program's own pages, the way a person would.
// Test credentials only: user "admin", password "test-admin-password". A second user, "legacy", has the same
// password stored the way PhpGedView 4.3.0 stored it (MD5-crypt), which must no longer be accepted.
// Two more users are not administrators and may see the tree: "member", and "relative", who is Erik Peterson
// (I8) in the tree and is shown living people only when they are close relatives. Their password is
// "test-member-password". tests/privacy.php asks the site what each of them is shown.

use YooperGEDView\Console\Yooper;
use YooperGEDView\Database\ConnectionFactory;

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/browser.php';

const ADMIN_USER = 'admin';
const ADMIN_PASSWORD = 'test-admin-password';
const LEGACY_USER = 'legacy';
const MEMBER_PASSWORD = 'test-member-password';
// What makes each further user what they are: settings of the user, and settings of the user for the tree.
const MEMBERS = [
    'member' => [['firstname' => 'Test', 'lastname' => 'Member', 'email' => 'member@example.com'], []],
    'relative' => [
        ['firstname' => 'Test', 'lastname' => 'Relative', 'email' => 'relative@example.com', 'relationship_privacy' => 'Y', 'max_relation_path' => '1'],
        ['gedcomid' => 'I8', 'rootid' => 'I8'],
    ],
];
const TREE_FILE = 'sample.ged';

function fail(string $message): never
{
    fwrite(STDERR, 'provision: ' . $message . "\n");
    exit(1);
}

/**
 * An account whose password is stored the way PhpGedView 4.3.0 stored it, which must no longer be accepted.
 *
 * @param array<string, string> $settings further settings of the user, by name
 */
function createLegacyUser(PDO $database, string $userName = LEGACY_USER, array $settings = [], string $password = ADMIN_PASSWORD): string
{
    $database->prepare('INSERT INTO pgv_user (user_name, password) VALUES (?, ?)')
        ->execute([$userName, crypt($password, '$1$padpadpa$')]);
    $userId = (string) $database->lastInsertId();
    $insert = $database->prepare('INSERT INTO pgv_user_setting (user_id, setting_name, setting_value) VALUES (?, ?, ?)');
    foreach ($settings + ['canadmin' => 'Y', 'verified' => 'yes', 'verified_by_admin' => 'yes'] as $name => $value) {
        $insert->execute([$userId, $name, $value]);
    }

    return $userId;
}

/**
 * The users who are not administrators and may see the tree. The old release takes the password as it is stored
 * here; this program does not, so there each is given one the way an administrator would: "bin/yooper set-password".
 *
 * @param array<string, string>|null $settings where the site's database is, as bin/yooper takes it; null on the old release
 */
function createMembers(PDO $database, ?array $settings): void
{
    $tree = $database->query('SELECT gedcom_id FROM pgv_gedcom ORDER BY gedcom_id');
    $treeId = $tree === false ? false : $tree->fetchColumn();
    // An unfinished question keeps SQLite's file locked against "bin/yooper", which opens it a second time.
    $tree = null;
    if ($treeId === false) {
        fail('there is no tree for the members to see');
    }
    $insert = $database->prepare('INSERT INTO pgv_user_gedcom_setting (user_id, gedcom_id, setting_name, setting_value) VALUES (?, ?, ?, ?)');
    foreach (MEMBERS as $userName => [$ofUser, $forTree]) {
        $userId = createLegacyUser($database, $userName, $ofUser + ['canadmin' => 'N', 'language' => 'english'], MEMBER_PASSWORD);
        foreach ($forTree + ['canedit' => 'access'] as $name => $value) {
            $insert->execute([$userId, $treeId, $name, $value]);
        }
        if ($settings !== null) {
            $password = fopen('php://memory', 'r+');
            if ($password === false) {
                fail('cannot hold the password in memory');
            }
            fwrite($password, MEMBER_PASSWORD . "\n");
            rewind($password);
            if ((new Yooper(time()))->run(['set-password', $userName], $settings, $password, STDERR, STDERR) !== Yooper::OK) {
                fail('bin/yooper set-password failed for ' . $userName);
            }
        }
    }
}

/**
 * The administrator is created the way a person setting up a site does it: with "bin/yooper install".
 *
 * @param array<string, string> $settings where the site's database is, as bin/yooper takes it
 */
function createAdministrator(array $settings): void
{
    $password = fopen('php://memory', 'r+');
    if ($password === false) {
        fail('cannot hold the password in memory');
    }
    fwrite($password, ADMIN_PASSWORD . "\n");
    rewind($password);
    $code = (new Yooper(time()))->run(
        ['install', ADMIN_USER, '--email=admin@example.com', '--first-name=Test', '--last-name=Admin'],
        $settings,
        $password,
        STDERR,
        STDERR,
    );
    if ($code !== Yooper::OK) {
        fail('bin/yooper install failed');
    }
}

/**
 * A record of the sample tree, as it is in the file.
 */
function recordOf(string $id): string
{
    $tree = (string) file_get_contents(__DIR__ . '/fixtures/' . TREE_FILE);
    if (preg_match('/^0 @' . preg_quote($id, '/') . '@ .*?(?=^0 )/ms', $tree, $match) !== 1) {
        fail('no record ' . $id . ' in the sample tree');
    }

    return rtrim($match[0]);
}

function treeIsImported(PDO $database): bool
{
    $statement = $database->query("SELECT setting_value FROM pgv_gedcom_setting WHERE setting_name = 'imported'");
    $imported = $statement !== false && (bool) $statement->fetchColumn();
    $statement = null;

    return $imported;
}

if ($argc !== 3) {
    fail('usage: php provision.php <base-url> <site-dir>');
}
$baseUrl = rtrim($argv[1], '/') . '/';
$oldRelease = $argv[2] === '--phpgedview';
$siteDir = rtrim($argv[2], '/');
$cookieJar = tempnam(sys_get_temp_dir(), 'provision');
if ($cookieJar === false) {
    fail('cannot create a cookie file');
}

// The first request makes the program create its tables.
request($baseUrl . 'index.php', $cookieJar);
$settings = ['DB_TYPE' => 'sqlite', 'DB_NAME' => $siteDir . '/index/test.sqlite'];
if ($oldRelease && getenv('DB_TYPE') === false) {
    fail('with --phpgedview, the DB_ variables must name the reference site\'s database');
}
if (getenv('DB_TYPE') !== false) {
    $settings = array_filter(getenv(), static fn(string $name): bool => str_starts_with($name, 'DB_'), ARRAY_FILTER_USE_KEY);
}
$database = (new ConnectionFactory())->fromEnvironment($settings);
if ($oldRelease) {
    // PhpGedView's own way to make the first administrator is its installer, which is a page to click through.
    // The rows are the ones it writes (install.php of that release, where it makes the first user). A second
    // user chose a language this program no longer has.
    createLegacyUser($database, ADMIN_USER, [
        'firstname' => 'Test', 'lastname' => 'Admin', 'email' => 'admin@example.com', 'language' => 'english',
        'reg_timestamp' => '1262304000', 'loggedin' => 'N', 'sessiontime' => '0', 'contactmethod' => 'messaging2',
        'visibleonline' => 'Y', 'editaccount' => 'Y', 'defaulttab' => '0', 'sync_gedcom' => 'N',
        'relationship_privacy' => 'N', 'max_relation_path' => '2', 'auto_accept' => 'N',
    ]);
    createLegacyUser($database, LEGACY_USER, ['canadmin' => 'N', 'email' => 'legacy@example.com', 'language' => 'german']);
} else {
    createAdministrator($settings);
    createLegacyUser($database);
    if (!copy(__DIR__ . '/fixtures/' . TREE_FILE, $siteDir . '/index/' . TREE_FILE)) {
        fail('cannot copy the sample tree');
    }
}

// Sign in through the form, as a browser would: the form carries the token that the program asks for.
$form = formDefaults(request($baseUrl . 'login.php?url=editgedcoms.php', $cookieJar), 'loginform');
$form['fields']['username'] = ADMIN_USER;
$form['fields']['password'] = ADMIN_PASSWORD;
request($baseUrl . 'login.php', $cookieJar, $form['fields']);

// "Add GEDCOM": the tree's settings form, then the import pages until the program reports the tree as imported.
$form = formDefaults(request($baseUrl . 'editconfig_gedcom.php?source=add_form', $cookieJar), 'configform');
$form['fields']['GEDCOMPATH'] = TREE_FILE;
$form['fields']['gedcom_title'] = 'Sample tree';
$page = request($baseUrl . $form['action'], $cookieJar, $form['fields']);
for ($step = 0; $step < 10 && !treeIsImported($database); $step++) {
    $form = formDefaults($page, 'configform');
    $page = request($baseUrl . $form['action'], $cookieJar, $form['fields']);
}
if (!treeIsImported($database)) {
    fail('the sample tree was not imported');
}

createMembers($database, $oldRelease ? null : $settings);

if ($oldRelease) {
    // An edit that waits for an administrator to accept it, made on PhpGedView itself: the pending changes file
    // that the upgrade has to read is then one that release wrote, quotes and letters outside ASCII included.
    $record = recordOf('I2') . "\n1 NOTE It's \"Eino\", say the Bj\xC3\xB6rks; added on the old site";
    $answer = request($baseUrl . 'edit_interface.php', $cookieJar, ['action' => 'updateraw', 'pid' => 'I2', 'newgedrec' => $record]);
    if (!str_contains($answer, 'Update successful')) {
        fail('the old site did not take the edit');
    }
}
unlink($cookieJar);
$people = $database->query('SELECT COUNT(*) FROM pgv_individuals');
echo 'provisioned: ' . ($people === false ? '?' : (string) $people->fetchColumn()) . " people imported\n";
