<?php

declare(strict_types=1);

// Usage: php privacy.php <address of the site> <its administrator's password> [--answers-only]
// Asks a site what it shows of every person and family in the sample tree to each kind of user: a visitor, a
// member, a member who is shown living people only when they are close relatives, and the administrator
// (tests/provision.php makes the users). The answers must be the ones written down in fixtures/privacy.txt.
// The same file is held against PhpGedView 4.3.0 itself (tests/reference/moved.sh), so what is written there is
// what that release decides, on PHP 5, and not what this program happens to do today.
//
// Then, unless --answers-only is given, each user who has something hidden from them asks for the smoke test's
// pages and for the page of every person and family, and no page may hold a date from a hidden record.
//
// What this is for: PHP 8 changed the meaning of some comparisons without raising any error, and the rules for
// who is taken to be alive, and who may see whom, are made of such comparisons.

require __DIR__ . '/browser.php';

const TREE = __DIR__ . '/fixtures/sample.ged';
const ANSWERS = __DIR__ . '/fixtures/privacy.txt';
const MEMBER_PASSWORD = 'test-member-password';
const MONTHS = [
    'JAN' => 'January', 'FEB' => 'February', 'MAR' => 'March', 'APR' => 'April', 'MAY' => 'May', 'JUN' => 'June',
    'JUL' => 'July', 'AUG' => 'August', 'SEP' => 'September', 'OCT' => 'October', 'NOV' => 'November', 'DEC' => 'December',
];

function fail(string $message): never
{
    fwrite(STDERR, 'privacy: ' . $message . "\n");
    exit(2);
}

/**
 * The people and families of the sample tree, as they are in the file.
 *
 * @return array<string, string> record id => record
 */
function records(): array
{
    $tree = file_get_contents(TREE);
    if ($tree === false || preg_match_all('/^0 @([IF]\d+)@ (?:INDI|FAM)\R.*?(?=^0 )/ms', $tree, $matches, PREG_SET_ORDER) < 1) {
        fail('cannot read the people and families of ' . TREE);
    }
    $records = [];
    foreach ($matches as $match) {
        $records[$match[1]] = $match[0];
    }
    uksort($records, strnatcmp(...));
    // People first, then families.
    uksort($records, static fn(string $a, string $b): int => [$b[0], 0] <=> [$a[0], 0]);

    return $records;
}

/**
 * A cookie file for the user, signed in unless it is the visitor.
 */
function sessionOf(string $base, string $user, string $adminPassword): string
{
    $jar = tempnam(sys_get_temp_dir(), 'privacy');
    if ($jar === false) {
        fail('cannot create a cookie file');
    }
    if ($user !== 'visitor') {
        $form = formDefaults(request($base . 'login.php?url=index.php', $jar), 'loginform');
        $form['fields']['username'] = $user;
        $form['fields']['password'] = $user === 'admin' ? $adminPassword : MEMBER_PASSWORD;
        if (!str_contains(request($base . 'login.php', $jar, $form['fields']), 'logout=1')) {
            fail('could not sign in to ' . $base . ' as ' . $user);
        }
    }

    return $jar;
}

/**
 * What the site shows this user of one record: the kinds of fact in it, in the order of the record, or that it
 * is private. For a private person, whether the name is shown all the same.
 */
function shown(string $base, string $jar, string $id, string $record): string
{
    $page = html_entity_decode(strip_tags(request($base . 'gedrecord.php?pid=' . $id, $jar)));
    if (preg_match('/^\s*0 @' . $id . '@ (?:INDI|FAM)\s*$/m', $page) === 1) {
        preg_match_all('/^1 (\w+)/m', $page, $facts);

        return implode(' ', $facts[1]);
    }
    if (!str_contains($page, 'This information is private')) {
        fail('gedrecord.php?pid=' . $id . ' shows neither the record nor that it is private');
    }
    if ($id[0] !== 'I') {
        return 'private';
    }
    if (preg_match('~^1 NAME .*/(.+)/~m', $record, $name) !== 1) {
        fail('no surname for ' . $id . ' in the sample tree');
    }
    preg_match('~<title>(.*?)</title>~s', request($base . 'individual.php?pid=' . $id, $jar), $title);

    return str_contains(html_entity_decode($title[1] ?? ''), $name[1]) ? 'private, name shown' : 'private, name hidden';
}

/**
 * Every full date of a record, the two ways a page writes it: "FEB 1975" and "February 1975".
 *
 * @return list<string>
 */
function datesOf(string $record): array
{
    preg_match_all('/^2 DATE \d+ ([A-Z]{3}) (\d{4})$/m', $record, $matches, PREG_SET_ORDER);
    $dates = [];
    foreach ($matches as [, $month, $year]) {
        if (isset(MONTHS[$month])) {
            array_push($dates, $month . ' ' . $year, MONTHS[$month] . ' ' . $year);
        }
    }

    return $dates;
}

/**
 * @return list<string>
 */
function pages(string $file): array
{
    $lines = file(__DIR__ . '/' . $file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

    return $lines === false ? fail('cannot read ' . $file) : array_values(array_filter($lines, static fn(string $line): bool => !str_starts_with($line, '#')));
}

if ($argc < 3 || $argc > 4 || ($argc === 4 && $argv[3] !== '--answers-only')) {
    fail('usage: php privacy.php <address of the site> <administrator password> [--answers-only]');
}
$base = rtrim($argv[1], '/') . '/';
$records = records();

$expected = [];
foreach (pages('fixtures/privacy.txt') as $line) {
    [$user, $id, $answer] = array_map(trim(...), explode('|', $line) + ['', '', '']);
    $expected[$user][$id] = $answer;
}

$failures = 0;
$answers = 0;
$jars = [];
/** @var array<string, list<string>> $private user => the records that are private to them */
$private = [];
foreach (['visitor', 'member', 'relative', 'admin'] as $user) {
    $jars[$user] = sessionOf($base, $user, $argv[2]);
    foreach ($records as $id => $record) {
        $answer = shown($base, $jars[$user], $id, $record);
        $answers++;
        if (str_starts_with($answer, 'private')) {
            $private[$user][] = $id;
        }
        if ($answer !== ($expected[$user][$id] ?? null)) {
            $failures++;
            echo 'DIFF  ', $user, ' is shown of ', $id, ': ', $answer, "\n      and ", ANSWERS, ' says: ', $expected[$user][$id] ?? '(nothing)', "\n";
        }
    }
}

$looked = 0;
if ($argc === 3) {
    $addresses = array_merge(pages('pages-visitor.txt'), pages('pages-admin.txt'));
    foreach (array_keys($records) as $id) {
        $addresses[] = ($id[0] === 'I' ? 'individual.php?pid=' : 'family.php?famid=') . $id;
    }
    $addresses = array_values(array_unique($addresses));
    foreach ($private as $user => $ids) {
        // A date that a record this user may see has too says nothing when it is found.
        $open = [];
        foreach (array_diff_key($records, array_flip($ids)) as $record) {
            $open = array_merge($open, datesOf($record));
        }
        $hidden = [];
        foreach ($ids as $id) {
            foreach (array_diff(datesOf($records[$id]), $open) as $date) {
                $hidden[$date] = $id;
            }
        }
        if ($hidden === []) {
            fail('nothing to look for: no private record has a date for ' . $user);
        }
        foreach ($addresses as $address) {
            $page = request($base . $address, $jars[$user]);
            $looked++;
            foreach ($hidden as $date => $id) {
                if (str_contains($page, $date)) {
                    $failures++;
                    echo 'SHOWN ', $user, ' reads "', $date, '" on ', $address, ': a date of ', $id, ", which is private to them\n";
                }
            }
        }
    }
}
array_map(unlink(...), $jars);

echo $answers, ' answers to who is shown what', $looked > 0 ? ', ' . $looked . ' pages read for dates of private records' : '', ': ', $failures, " not as they should be\n";
exit($failures === 0 ? 0 : 1);
