<?php

declare(strict_types=1);

// Usage: php privacy.php <address of the site> <its administrator's password> [--answers-only | --show]
// Asks a site what it shows of every person and family in the sample tree to each kind of user: a visitor, a
// member, a member who is shown living people only when they are close relatives, and the administrator
// (tests/provision.php makes the users). The answers must be the ones written down in fixtures/privacy.txt.
// The same file is held against PhpGedView 4.3.0 itself (tests/reference/moved.sh), so what is written there is
// what that release decides, on PHP 5, and not what this program happens to do today.
//
// Then, unless --answers-only is given, each user who has something hidden from them asks for the smoke test's
// pages and for the page of every person and family, and no page may hold a date from a record that is private
// to them, or the name of a person whose name is hidden from them.
//
// All of that is asked once for each set of privacy settings in SETTINGS below, which the test makes on the
// site's own settings page as the administrator, and takes back afterwards. --show prints the answers in the form
// of fixtures/privacy.txt and compares nothing: run against PhpGedView 4.3.0, that is how the file is made.
//
// What this is for: PHP 8 changed the meaning of some comparisons without raising any error, and the rules for
// who is taken to be alive, and who may see whom, are made of such comparisons.

require __DIR__ . '/browser.php';

const TREE = __DIR__ . '/fixtures/sample.ged';
const ANSWERS = __DIR__ . '/fixtures/privacy.txt';
const MEMBER_PASSWORD = 'test-member-password';
// The privacy settings each round of questions is asked under: what to change on the settings page, starting
// from the settings as PhpGedView ships them. Each entry of a list is the form sent once.
const SETTINGS = [
    'default' => [],
    // Names of the living are for members only.
    'names for members' => [['v_SHOW_LIVING_NAMES' => 'PGV_PRIV_USER']],
    // Nothing of anyone without signing in: the dead are for members too.
    'the dead for members' => [['v_SHOW_DEAD_PEOPLE' => 'PGV_PRIV_USER', 'v_SHOW_LIVING_NAMES' => 'PGV_PRIV_USER']],
    // The dead stay private until long enough after a death, a marriage or a birth.
    'by year' => [['v_PRIVACY_BY_YEAR' => 'yes']],
    // Every member is shown the living only when related closely enough.
    'relatives only' => [['v_USE_RELATIONSHIP_PRIVACY' => 'yes', 'v_MAX_RELATION_PATH_LENGTH' => '2']],
    // Rules for single records: a living person shown to all, a dead one and a family to administrators only,
    // and one living person kept from one member.
    'rules for one record' => [
        ['v_new_person_privacy_access_ID' => 'I9', 'v_new_person_privacy_access_option' => 'PGV_PRIV_PUBLIC'],
        ['v_new_person_privacy_access_ID' => 'I2', 'v_new_person_privacy_access_option' => 'PGV_PRIV_NONE'],
        ['v_new_person_privacy_access_ID' => 'F5', 'v_new_person_privacy_access_option' => 'PGV_PRIV_NONE'],
        ['v_new_user_privacy_username' => 'member', 'v_new_user_privacy_access_ID' => 'I7', 'v_new_user_privacy_access_option' => 'PGV_PRIV_NONE'],
    ],
];
// A tree made in this program starts with the names of the living hidden from visitors, which PhpGedView's do
// not. The answers written down are PhpGedView's, so each set of settings starts from what PhpGedView ships.
const AS_PHPGEDVIEW_SHIPS = ['v_SHOW_LIVING_NAMES' => 'PGV_PRIV_PUBLIC'];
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
/**
 * The addresses that name a record of the same kind, asked about this record instead. Where an address names
 * two (a relationship, two lives side by side), the first is replaced.
 *
 * @param list<string> $addresses
 *
 * @return list<string>
 */
function askedAbout(array $addresses, string $id): array
{
    $about = [];
    foreach ($addresses as $address) {
        $asked = preg_replace('/(?<==)' . $id[0] . '\d+(?=&|$)/', $id, $address, 1);
        if (is_string($asked) && $asked !== $address) {
            $about[] = $asked;
        }
    }

    return $about;
}

/**
 * Whether a page holds a text that is looked for. A date written as digits alone (19750201) must stand by
 * itself: every page carries dozens of numbers made up on the spot, for its menus and tables, and eight
 * digits are found inside one of those by chance about once in ten runs.
 */
function holds(string $page, string $text): bool
{
    if (!ctype_digit($text)) {
        return str_contains($page, $text);
    }

    return preg_match('/(?<![0-9])' . $text . '(?![0-9])/', $page) === 1;
}

function datesOf(string $record): array
{
    preg_match_all('/^2 DATE (\d+) ([A-Z]{3}) (\d{4})$/m', $record, $matches, PREG_SET_ORDER);
    $dates = [];
    foreach ($matches as [, $day, $month, $year]) {
        if (isset(MONTHS[$month])) {
            // As the pages write it, and as a calendar file and a GRAMPS file do.
            $number = (int) array_search($month, array_keys(MONTHS), true) + 1;
            array_push(
                $dates,
                $month . ' ' . $year,
                MONTHS[$month] . ' ' . $year,
                sprintf('%04d%02d%02d', $year, $number, $day),
                sprintf('%04d-%02d-%02d', $year, $number, $day),
            );
        }
    }

    return $dates;
}

/**
 * A person's name, the two ways a page writes it: "Erik Peterson" and "Peterson, Erik". Nothing for a person
 * with only one of the two parts, which would be found in other people's names.
 *
 * @return list<string>
 */
function namesOf(string $record): array
{
    if (preg_match('~^1 NAME (\S.*?) */(.+)/~m', $record, $name) !== 1) {
        return [];
    }

    return [$name[1] . ' ' . $name[2], $name[2] . ', ' . $name[1]];
}

/**
 * @return list<string>
 */
function pages(string $file): array
{
    $lines = file(__DIR__ . '/' . $file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

    return $lines === false ? fail('cannot read ' . $file) : array_values(array_filter($lines, static fn(string $line): bool => !str_starts_with($line, '#')));
}

/**
 * The tree's privacy settings as the settings page shows them: the fields its form would send.
 *
 * @return array<string, string>
 */
function settingsForm(string $base, string $adminJar): array
{
    return formDefaults(request($base . 'edit_privacy.php?ged=sample.ged', $adminJar), 'editprivacyform')['fields'];
}

/**
 * Changes the tree's privacy settings the way an administrator does, on the settings page. Each step is the form
 * sent once: the page takes one new rule for a person, and one for a user, at a time.
 *
 * @param list<array<string, string>> $steps the fields to change in each sending of the form
 */
function changeSettings(string $base, string $adminJar, array $steps): void
{
    foreach ($steps as $step) {
        $answer = request($base . 'edit_privacy.php', $adminJar, $step + settingsForm($base, $adminJar));
        if (preg_match('/class="error"|Warning<\/b>|Notice<\/b>/', $answer) === 1) {
            fail('the settings page did not take ' . json_encode($step));
        }
    }
}

/**
 * Puts the settings back as they were found, and takes away every rule for one person or one user.
 *
 * @param array<string, string> $found the fields of the settings form before anything was changed
 */
function restoreSettings(string $base, string $adminJar, array $found): void
{
    $fields = $found;
    foreach (array_keys(settingsForm($base, $adminJar)) as $name) {
        if (preg_match('/^v_(person|user)_privacy(\[.+\])$/', $name, $rule) === 1) {
            $fields['v_' . $rule[1] . '_privacy_del' . $rule[2]] = '1';
        }
    }
    unset($fields['csrf']);
    request($base . 'edit_privacy.php', $adminJar, $fields + settingsForm($base, $adminJar));
    $now = settingsForm($base, $adminJar);
    unset($now['csrf'], $found['csrf']);
    if ($now !== $found) {
        fail('the privacy settings of ' . $base . ' could not be put back as they were found');
    }
}

if ($argc < 3 || $argc > 4 || ($argc === 4 && !in_array($argv[3], ['--answers-only', '--show'], true))) {
    fail('usage: php privacy.php <address of the site> <administrator password> [--answers-only | --show]');
}
$show = ($argv[3] ?? '') === '--show';
$base = rtrim($argv[1], '/') . '/';
$records = records();

$expected = [];
foreach (pages('fixtures/privacy.txt') as $line) {
    [$settings, $user, $id, $answer] = array_map(trim(...), explode('|', $line) + ['', '', '', '']);
    $expected[$settings][$user][$id] = $answer;
}

$jars = [];
foreach (['visitor', 'member', 'relative', 'admin'] as $user) {
    $jars[$user] = sessionOf($base, $user, $argv[2]);
}
$found = settingsForm($base, $jars['admin']);
// Whatever happens, the site is left with the settings it had: other tests use it after this one.
$changed = false;
register_shutdown_function(static function () use ($base, &$jars, $found, &$changed): void {
    if ($changed && $jars !== []) {
        $changed = false;
        restoreSettings($base, $jars['admin'], $found);
    }
});

$addresses = array_merge(pages('pages-visitor.txt'), pages('pages-admin.txt'));
foreach (array_keys($records) as $id) {
    $addresses[] = ($id[0] === 'I' ? 'individual.php?pid=' : 'family.php?famid=') . $id;
}
$addresses = array_values(array_unique($addresses));

$failures = 0;
$answers = 0;
$looked = 0;
foreach (SETTINGS as $settings => $steps) {
    $changed = true;
    $steps = $steps === [] ? [[]] : $steps;
    $steps[0] += AS_PHPGEDVIEW_SHIPS;
    changeSettings($base, $jars['admin'], $steps);
    /** @var array<string, list<string>> $private user => the records that are private to them */
    $private = [];
    /** @var array<string, list<string>> $nameless user => the people whose names are hidden from them */
    $nameless = [];
    foreach (array_keys($jars) as $user) {
        foreach ($records as $id => $record) {
            $answer = shown($base, $jars[$user], $id, $record);
            $answers++;
            if (str_starts_with($answer, 'private')) {
                $private[$user][] = $id;
            }
            if ($answer === 'private, name hidden') {
                $nameless[$user][] = $id;
            }
            if ($show) {
                printf("%-20s | %-8s | %-3s | %s\n", $settings, $user, $id, $answer);
            } elseif ($answer !== ($expected[$settings][$user][$id] ?? null)) {
                $failures++;
                echo 'DIFF  with settings "', $settings, '", ', $user, ' is shown of ', $id, ': ', $answer, "\n      and ", ANSWERS, ' says: ', $expected[$settings][$user][$id] ?? '(nothing)', "\n";
            }
        }
    }

    foreach ($argc === 3 ? $private : [] as $user => $ids) {
        // A date that a record this user may see has too says nothing when it is found.
        $open = [];
        foreach (array_diff_key($records, array_flip($ids)) as $record) {
            $open = array_merge($open, datesOf($record));
        }
        $hidden = [];
        foreach ($ids as $id) {
            foreach (array_diff(datesOf($records[$id]), $open) as $date) {
                $hidden[$date] = 'a date of ' . $id . ', which is private to them';
            }
        }
        foreach ($nameless[$user] ?? [] as $id) {
            foreach (namesOf($records[$id]) as $name) {
                $hidden[$name] = 'the name of ' . $id . ', which is hidden from them';
            }
        }
        // The pages that are asked about a record in the lists are asked about each record that is private to
        // this user as well: the lists ask about people anyone may see, and a page asked about one it must
        // not show is where it matters.
        $about = [];
        foreach ($hidden === [] ? [] : $ids as $id) {
            $about = array_merge($about, askedAbout($addresses, $id));
        }
        foreach ($hidden === [] ? [] : array_values(array_unique(array_merge($addresses, $about))) as $address) {
            $page = request($base . $address, $jars[$user]);
            $looked++;
            foreach ($hidden as $text => $what) {
                if (holds($page, (string) $text)) {
                    $failures++;
                    echo 'SHOWN with settings "', $settings, '", ', $user, ' reads "', $text, '" on ', $address, ': ', $what, "\n";
                }
            }
        }
    }
    restoreSettings($base, $jars['admin'], $found);
    $changed = false;
}
if ($argc === 3 && $looked === 0) {
    fail('nothing to look for: no private record has a date');
}
array_map(unlink(...), $jars);
$jars = [];
if ($show) {
    exit(0);
}

echo $answers, ' answers to who is shown what under ', count(SETTINGS), ' sets of settings', $looked > 0 ? ', ' . $looked . ' pages read for private dates and hidden names' : '', ': ', $failures, " not as they should be\n";
exit($failures === 0 ? 0 : 1);
