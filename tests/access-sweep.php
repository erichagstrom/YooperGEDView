<?php

declare(strict_types=1);

// Usage: php access-sweep.php <base-url> <folder of cookie files>
// Asks every page of the program once as each kind of user and holds the answer to the table of who may ask
// for what (YooperGEDView\Http\Access): whoever has what a page needs is not turned away, and whoever has
// not is turned away the way that page does it. The folder holds a cookie file for each kind, signed in
// already: member, editor, accepter, treeadmin, admin; "visitor" is nobody.
// Prints one line for each kind of user: "ok <what holds>", or "other <what holds>: <what did not>".
// With --show as a third argument it prints every answer instead.

use YooperGEDView\Http\Access;
use YooperGEDView\Http\Asker;
use YooperGEDView\Http\Gate;
use YooperGEDView\Http\Need;
use YooperGEDView\Http\Routes;

require __DIR__ . '/../vendor/autoload.php';

const AGENT = 'Mozilla/5.0 (X11; Linux x86_64) Gecko/20100101 Firefox/100.0';

/** How a page that answers for itself turns someone away: these words, a status, or an address it sends to. */
const DENIED = 'Access Denied';

/**
 * Inherited pages that end in a PHP error when asked with nothing, for someone they let in ("Found on the way" in
 * docs/DECISIONS.md). The list only gets shorter: a page that is on it and no longer fails must be taken off, and
 * a page that is not on it and fails is a failure here.
 */
const FAILS_ASKED_WITH_NOTHING = ['edit_quickupdate.php', 'expand_view.php', 'ical.php'];

/** Pages that turn nobody away and do nothing for someone who has not what they need: what they say then. */
const DOES_NOTHING = ['inverselink.php' => 'nothing to do'];

/**
 * @return array{status: int, to: string, body: string}
 */
function ask(string $url, ?string $cookieFile): array
{
    $curl = curl_init($url);
    if ($curl === false) {
        fwrite(STDERR, "access-sweep: cannot start a request\n");
        exit(1);
    }
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_USERAGENT => AGENT, CURLOPT_TIMEOUT => 120]);
    if ($cookieFile !== null) {
        curl_setopt($curl, CURLOPT_COOKIEFILE, $cookieFile);
    }
    $body = curl_exec($curl);
    $to = curl_getinfo($curl, CURLINFO_REDIRECT_URL);

    return ['status' => (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), 'to' => is_string($to) ? $to : '', 'body' => is_string($body) ? $body : ''];
}

/**
 * @param array{status: int, to: string, body: string} $answer
 */
function turnedAway(string $page, array $answer): bool
{
    // 404: a page the site has not turned on (the problem reports) is not there for a visitor
    return $answer['status'] === 403 || $answer['status'] === 404
        || ($answer['status'] >= 300 && $answer['status'] < 400)
        || str_contains($answer['body'], DENIED)
        || (isset(DOES_NOTHING[$page]) && str_contains($answer['body'], DOES_NOTHING[$page]));
}

/**
 * What is wrong with the answer a page gave, or null when it is what the table says.
 *
 * @param array{status: int, to: string, body: string} $answer
 */
function wrong(string $page, Asker $asker, array $answer, string $base, Access $access): ?string
{
    $sentTo = (new Gate($access))->sendsAway($page, $asker, '');
    if ($sentTo !== null) {
        return $answer['to'] === $base . '/' . $sentTo ? null : 'should be sent to ' . $sentTo . ', got ' . $answer['status'] . ' ' . $answer['to'];
    }
    if (!$asker->meets($access->need($page))) {
        // The page tells them itself
        return turnedAway($page, $answer) ? null : 'should be turned away, got ' . $answer['status'];
    }
    if ($access->decidesTheRest($page)) {
        // It may still turn them away for what was asked, or not asked, of it
        return $answer['status'] >= 500 ? 'answered ' . $answer['status'] : null;
    }
    // The sign-in page sends a bare request to itself, with where to go afterwards
    $toSignIn = $page !== 'login.php' && str_starts_with($answer['to'], $base . '/login.php');
    // Where the page sends someone who has not what it needs: nobody who has it is to end there
    $ownWay = $access->sentTo($page, '');
    if ($answer['status'] === 403 || str_contains($answer['body'], DENIED) || $toSignIn || ($ownWay !== null && $answer['to'] === $base . '/' . $ownWay)) {
        return 'has what the page needs and was turned away: ' . $answer['status'] . ' ' . $answer['to'];
    }

    return $answer['status'] >= 500 ? 'answered ' . $answer['status'] : null;
}

if (!isset($argv[1], $argv[2])) {
    fwrite(STDERR, "Usage: php access-sweep.php <base-url> <folder of cookie files> [--show]\n");
    exit(2);
}
$base = rtrim($argv[1], '/');
$show = ($argv[3] ?? '') === '--show';
$kinds = [
    'visitor' => new Asker(false, false, false, false, false),
    'member' => new Asker(true, false, false, false, false),
    'editor' => new Asker(true, true, false, false, false),
    'accepter' => new Asker(true, true, true, false, false),
    'treeadmin' => new Asker(true, true, true, true, false),
    'admin' => new Asker(true, true, true, true, true),
];
$access = new Access();
$failed = [];
foreach ($kinds as $kind => $asker) {
    $failures = [];
    $turnedAway = 0;
    foreach (Routes::PAGES as $page) {
        $answer = ask($base . '/' . $page, $kind === 'visitor' ? null : $argv[2] . '/' . $kind);
        $wrong = wrong($page, $asker, $answer, $base, $access);
        // As PHP 8 writes it, with the class of what was not caught. The change log page shows the old release's
        // notes, which quote such a line from PHP 5: "Fatal error: Uncaught exception '...".
        if (preg_match('/Fatal error(<\/b>)?:\s+Uncaught [\w\\\\]+:/', $answer['body']) === 1) {
            $failed[$page] = true;
            $wrong ??= in_array($page, FAILS_ASKED_WITH_NOTHING, true) ? null : 'ended in a PHP error';
        }
        if ($show) {
            printf("%-10s %-24s %-18s %d %s%s\n", $kind, $page, $access->need($page)->name . ($access->decidesTheRest($page) ? '+' : ''), $answer['status'], str_replace($base . '/', '', $answer['to']), str_contains($answer['body'], DENIED) ? ' [denied]' : '');
        }
        if ($wrong !== null) {
            $failures[] = $page . ' ' . $wrong;
        }
        if (!$asker->meets($access->need($page))) {
            ++$turnedAway;
        }
    }
    $holds = 'every page answers ' . $kind . ' as the table of who may ask says (' . $turnedAway . ' of ' . count(Routes::PAGES) . ' turn them away)';
    if (!$show) {
        echo $failures === [] ? 'ok ' . $holds : 'other ' . $holds . ': ' . implode('; ', $failures), "\n";
    }
}
$mended = array_diff(FAILS_ASKED_WITH_NOTHING, array_keys($failed));
$holds = 'no page asked with nothing ends in a PHP error, but the ' . count(FAILS_ASKED_WITH_NOTHING) . ' known to';
if (!$show) {
    echo $mended === [] ? 'ok ' . $holds : 'other ' . $holds . ': no longer failing, take off the list: ' . implode(', ', $mended), "\n";
}
