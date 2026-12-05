<?php

declare(strict_types=1);

// Usage: php two-factor.php <address of the site> <user name> <password> on|password-alone
// "on": turns two-step sign-in on for the user on the site's own page, then signs in the way the user would,
// with wrong, used and right codes. "password-alone": signs in with the password and expects no second step.
// Prints one line for each thing checked, starting with "ok" or "FAIL".

use YooperGEDView\Security\Totp;

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/browser.php';

function fail(string $message): never
{
    echo 'FAIL ', $message, "\n";
    exit(0);
}

function check(bool $passed, string $what): void
{
    echo $passed ? 'ok ' : 'FAIL ', $what, "\n";
}

/**
 * @param array<string, string> $fields
 */
function send(string $base, string $jar, string $page, string $form, array $fields): string
{
    $defaults = formDefaults(request($base . $page, $jar), $form);

    return request($base . basename($page), $jar, $fields + $defaults['fields']);
}

function jar(): string
{
    $jar = tempnam(sys_get_temp_dir(), 'twofactor');
    if ($jar === false) {
        fail('cannot create a cookie file');
    }

    return $jar;
}

/** The page the password leads to. */
function password(string $base, string $jar, string $user, string $password): string
{
    return send($base, $jar, 'login.php?url=twofactor.php', 'loginform', ['username' => $user, 'password' => $password]);
}

function signedIn(string $base, string $jar): bool
{
    // The page is for signed-in users of any kind; a visitor is sent to the sign-in page.
    return str_contains(request($base . 'twofactor.php', $jar), 'name="twofactor');
}

if ($argc !== 5 || !in_array($argv[4], ['on', 'password-alone'], true)) {
    fail('usage: php two-factor.php <address of the site> <user name> <password> on|password-alone');
}
$base = rtrim($argv[1], '/') . '/';
[$user, $password] = [$argv[2], $argv[3]];
$jars = [jar(), jar(), jar()];

if ($argv[4] === 'password-alone') {
    $page = password($base, $jars[0], $user, $password);
    check(!str_contains($page, 'name="codeform"') && signedIn($base, $jars[0]), 'the password alone signs the user in');
    array_map(unlink(...), $jars);
    exit(0);
}

// Away from the end of a half minute, so that "the half minute before" means the same here and on the site.
if (time() % 30 > 18) {
    sleep(31 - time() % 30);
}
$totp = new Totp();
$step = intdiv(time(), 30);
$wrong = static fn(string $key): string => $totp->codeAt($key, ($step + 500) * 30);

// Turning it on, signed in with the password.
password($base, $jars[0], $user, $password);
password($base, $jars[2], $user, $password);
$page = send($base, $jars[0], 'twofactor.php', 'twofactorstart', []);
if (preg_match('/Key: <b[^>]*>([A-Z2-7 ]+)<\/b>/', $page, $match) !== 1) {
    fail('the page for setting it up shows no key');
}
$key = str_replace(' ', '', $match[1]);
// Drawn by the site: nothing on the page is fetched from anywhere else, by either scheme. A link a reader may
// follow (the program's own address in the footer) fetches nothing, and the site's own address is not elsewhere.
$elsewhere = str_replace(rtrim($base, '/') . '/', '/', $page);
$fetched = preg_match('~<(?:img|script|iframe|embed|object|source|image|use|link)\b[^>]*\b(?:src|href|data|xlink:href)\s*=\s*["\']?\s*(?:https?:)?//~i', $elsewhere) === 1
    || preg_match('~url\(\s*["\']?\s*(?:https?:)?//~i', $elsewhere) === 1;
check($totp->isKey($key) && str_contains($page, '<svg') && !$fetched, 'setting up shows a key and a picture of it drawn by the site');
$page = send($base, $jars[0], 'twofactor.php', 'twofactorconfirm', ['code' => $wrong($key)]);
check(str_contains($page, 'That code is not right') && str_contains($page, 'name="twofactorconfirm"'), 'a wrong code does not turn it on');
$page = send($base, $jars[0], 'twofactor.php', 'twofactorconfirm', ['code' => $totp->codeAt($key, ($step - 1) * 30)]);
check(str_contains($page, 'Two-step sign-in is now on') && str_contains($page, 'name="twofactoroff"') && !str_contains($page, $key), 'the right code turns it on, and the key is not shown again');
$paper = preg_match('/id="papercodes"[^>]*>([0-9 ]+(?:<br \/>[0-9 ]+){9})<\/p>/', $page, $match) === 1 ? explode('<br />', $match[1]) : [];
check(count($paper) === 10 && !str_contains(request($base . 'twofactor.php', $jars[0]), $paper[0]), 'ten codes to keep on paper are shown with it, once');
check(signedIn($base, $jars[0]) && !signedIn($base, $jars[2]), 'the session that turned it on stays, and another that was open as the same user is ended');

// Signing in.
$page = password($base, $jars[1], $user, $password);
check(str_contains($page, 'name="codeform"') && !str_contains($page, 'name="loginform"') && !signedIn($base, $jars[1]), 'the password alone no longer signs the user in: a code is asked for');
$page = send($base, $jars[1], 'login.php?url=twofactor.php', 'codeform', ['code' => $wrong($key)]);
check(str_contains($page, 'That code is not right') && !signedIn($base, $jars[1]), 'a wrong code is refused');
$page = send($base, $jars[1], 'login.php?url=twofactor.php', 'codeform', ['code' => $totp->codeAt($key, ($step - 1) * 30)]);
check(str_contains($page, 'That code is not right') && !signedIn($base, $jars[1]), 'the code that turned it on is not taken a second time');
$page = send($base, $jars[1], 'login.php?url=twofactor.php', 'codeform', ['code' => $totp->codeAt($key, $step * 30)]);
check(str_contains($page, 'name="twofactoroff"') && signedIn($base, $jars[1]), 'the right code signs the user in, and leads to the page they asked for');

// Somebody who saw that code typed, and knows the password.
password($base, $jars[2], $user, $password);
send($base, $jars[2], 'login.php?url=twofactor.php', 'codeform', ['code' => $totp->codeAt($key, $step * 30)]);
check(!signedIn($base, $jars[2]), 'a code that signed the user in does not do so again');

// The phone is lost: a paper code does what a code from the app does, once.
$lost = jar();
password($base, $lost, $user, $password);
$page = send($base, $lost, 'login.php?url=twofactor.php', 'codeform', ['code' => $paper[0] ?? '']);
check(signedIn($base, $lost) && str_contains($page, 'Paper codes not yet used: 9.'), 'a paper code signs the user in, and the page says how many are left');
$again = jar();
password($base, $again, $user, $password);
send($base, $again, 'login.php?url=twofactor.php', 'codeform', ['code' => $paper[0] ?? '']);
check(!signedIn($base, $again), 'the same paper code does not do so again');
array_map(unlink(...), [$lost, $again]);

// Turning it off on the page takes the password and a code.
$page = send($base, $jars[1], 'twofactor.php', 'twofactoroff', ['password' => $password, 'code' => $wrong($key)]);
check(str_contains($page, 'Nothing was changed') && str_contains($page, 'name="twofactoroff"'), 'turning it off with a wrong code changes nothing');
$page = send($base, $jars[1], 'twofactor.php', 'twofactoroff', ['password' => 'not the password', 'code' => $totp->codeAt($key, ($step + 1) * 30)]);
check(str_contains($page, 'Nothing was changed') && str_contains($page, 'name="twofactoroff"'), 'nor with a wrong password');
array_map(unlink(...), $jars);
