<?php

declare(strict_types=1);

// Usage: php visitor-message.php <address of the site> <to> <from address> <subject> [<from user>]
// Writes a message on the message page the way a visitor who has not signed in does: opens the page for the
// recipient, then sends the form from that page. <from user> also sends the field PhpGedView took the sender's
// name from. Prints the page the site answers with.

require __DIR__ . '/browser.php';

function fail(string $message): never
{
    fwrite(STDERR, 'visitor-message: ' . $message . "\n");
    exit(2);
}

if ($argc < 5 || $argc > 6) {
    fail('usage: php visitor-message.php <address of the site> <to> <from address> <subject> [<from user>]');
}
$base = rtrim($argv[1], '/') . '/';
$jar = tempnam(sys_get_temp_dir(), 'message');
if ($jar === false) {
    fail('cannot create a cookie file');
}
$page = $base . 'message.php?to=' . rawurlencode($argv[2]);
$opened = request($page, $jar);
$fields = [
    'action' => 'send', 'to' => $argv[2], 'time' => '', 'method' => 'messaging2', 'url' => '',
    'from_name' => 'A Visitor', 'from_email' => $argv[3], 'subject' => $argv[4], 'body' => 'Text of the message.',
];
// The form's token. A page that refused to show the form has none: the session's token is then taken from
// another page, so that what is tried is the message page's own rule and not the check of the token.
if (preg_match('/name="csrf" value="([0-9a-f]+)"/', $opened . request($base . 'login.php', $jar), $match) !== 1) {
    fail('no page gave a token for the form');
}
$fields['csrf'] = $match[1];
if ($argc === 6) {
    $fields['from'] = $argv[5];
}
$curl = curl_init($base . 'message.php');
if ($curl === false) {
    fail('cannot start a request');
}
curl_setopt_array($curl, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_COOKIEJAR => $jar,
    CURLOPT_COOKIEFILE => $jar,
    CURLOPT_USERAGENT => USER_AGENT,
    CURLOPT_REFERER => $page,
    CURLOPT_TIMEOUT => 120,
    CURLOPT_POSTFIELDS => http_build_query($fields),
]);
$answer = curl_exec($curl);
if (!is_string($answer)) {
    fail('no answer: ' . curl_error($curl));
}
echo $answer;
unlink($jar);
