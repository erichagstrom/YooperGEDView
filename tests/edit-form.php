<?php

declare(strict_types=1);

// Usage: php edit-form.php <address of the site> <administrator password> <address of the form> [<field>=<value> ...]
// Fills in one of the editing forms the way an editor does: signs in, loads the form, takes every field it
// holds, in its order and as often as it holds it, changes the ones named and sends it all back. Prints the
// page the site answers with.
//
// <field>=<value> sets the first field of that name; <field>#<n>=<value> sets its n-th (from 1), for the
// forms' parallel lists ("text[]#3=..."). A name the form does not hold is an error, as a browser cannot send
// it either. file:<field>=<path> chooses the file a file field sends. move:<field>=<other field> puts the first
// just before the second, as dragging an item of a list does on the pages that reorder.

require __DIR__ . '/browser.php';

function fail(string $message): never
{
    fwrite(STDERR, 'edit-form: ' . $message . "\n");
    exit(2);
}

if ($argc < 4) {
    fail('usage: php edit-form.php <address of the site> <administrator password> <address of the form> [<field>=<value> ...]');
}
$base = rtrim($argv[1], '/') . '/';
$jar = tempnam(sys_get_temp_dir(), 'edit-form');
if ($jar === false) {
    fail('cannot create a cookie file');
}
$login = formDefaults(request($base . 'login.php?url=index.php', $jar), 'loginform');
$login['fields']['username'] = 'admin';
$login['fields']['password'] = $argv[2];
if (!str_contains(request($base . 'login.php', $jar, $login['fields']), 'logout=1')) {
    fail('could not sign in as the administrator');
}

$address = $base . ltrim($argv[3], '/');
$page = request($address, $jar);
// A form that shows a PHP message is a failure even when it saves: a person would see the message.
if (preg_match('/(Fatal error|Parse error|Warning|Deprecated|Notice)(<\/b>)?: .{0,160}/', $page, $message) === 1) {
    fail('the form shows a PHP message: ' . strip_tags($message[0]));
}
$form = formFields($page);
$files = array_fill_keys($form['files'], null);
foreach (array_slice($argv, 4) as $setting) {
    if (preg_match('/^move:([^=]+)=(.+)$/s', $setting, $match) === 1) {
        $from = array_search($match[1], array_column($form['fields'], 0), true);
        if ($from === false || !in_array($match[2], array_column($form['fields'], 0), true)) {
            fail('the form has no field ' . ($from === false ? $match[1] : $match[2]));
        }
        $moved = array_splice($form['fields'], $from, 1);
        $to = array_search($match[2], array_column($form['fields'], 0), true);
        array_splice($form['fields'], (int) $to, 0, $moved);
        continue;
    }
    if (preg_match('/^file:([^=]+)=(.+)$/s', $setting, $match) === 1) {
        if (!array_key_exists($match[1], $files)) {
            fail('the form has no file field ' . $match[1]);
        }
        $files[$match[1]] = $match[2];
        continue;
    }
    if (preg_match('/^([^=#]+)(?:#(\d+))?=(.*)$/s', $setting, $match) !== 1) {
        fail('not <field>=<value>: ' . $setting);
    }
    [, $name, $nth, $value] = $match;
    $wanted = $nth === '' ? 1 : (int) $nth;
    $seen = 0;
    foreach ($form['fields'] as $index => [$field]) {
        if ($field === $name && ++$seen === $wanted) {
            $form['fields'][$index][1] = $value;
            continue 2;
        }
    }
    fail('the form has no field ' . $name . ($nth === '' ? '' : ' #' . $nth));
}
// A form without an address of its own is sent back to the address it came from, as a browser does.
$target = $form['action'] === '' ? $address : $base . ltrim($form['action'], '/');
echo post($target, $jar, $form['fields'], $form['multipart'] ? $files : null);
unlink($jar);
