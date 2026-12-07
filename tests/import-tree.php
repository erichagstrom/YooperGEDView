<?php

declare(strict_types=1);

// Usage: php import-tree.php <base-url> <page file> [<time limit>]
// Imports the sample tree of a test site again, as its administrator does from the list of trees: the import
// pages, one form after another, answering yes to replacing the tree's data, until the import statistics are shown. With a time limit in seconds, it stops
// after the first slice, as a browser that is closed while the import goes on. The last page is written to the
// page file.

require __DIR__ . '/browser.php';

function fail(string $message): never
{
    fwrite(STDERR, 'import-tree: ' . $message . "\n");
    exit(1);
}

if ($argc < 3 || $argc > 4) {
    fail('usage: php import-tree.php <base-url> <page file> [<time limit>]');
}
$baseUrl = rtrim($argv[1], '/') . '/';
$timeLimit = $argv[3] ?? null;
$cookieJar = tempnam(sys_get_temp_dir(), 'import-tree');
if ($cookieJar === false) {
    fail('cannot create a cookie file');
}

$form = formDefaults(request($baseUrl . 'login.php?url=editgedcoms.php', $cookieJar), 'loginform');
$form['fields']['username'] = 'admin';
$form['fields']['password'] = 'test-admin-password';
request($baseUrl . 'login.php', $cookieJar, $form['fields']);

$page = request($baseUrl . 'uploadgedcom.php?GEDFILENAME=sample.ged&verify=verify_gedcom&action=add_form&import_existing=1', $cookieJar);
for ($step = 0; $step < 15 && !str_contains($page, 'Import Statistics'); $step++) {
    if ($timeLimit !== null && str_contains($page, 'The execution time limit was reached')) {
        break;
    }
    $form = formDefaults($page, 'configform');
    $form['fields']['continue'] = 'Continue';
    if (isset($form['fields']['override'])) {
        $form['fields']['override'] = 'yes';
    }
    if ($timeLimit !== null) {
        $form['fields']['timelimit'] = $timeLimit;
    }
    $page = request($baseUrl . $form['action'], $cookieJar, $form['fields']);
}
unlink($cookieJar);
file_put_contents($argv[2], $page);
