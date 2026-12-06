<?php

declare(strict_types=1);

// Usage: php messages.php <database> <subject> [<from>]
// Prints how many messages with that subject the test site keeps for its users, or how many of them say they
// are from that sender.

require __DIR__ . '/database.php';

if ($argc < 3 || $argc > 4) {
    fwrite(STDERR, "usage: php messages.php <database> <subject> [<from>]\n");
    exit(1);
}
$database = testDatabase($argv[1]);
if ($argc === 4) {
    $count = $database->prepare('SELECT COUNT(*) FROM pgv_messages WHERE m_subject = ? AND m_from = ?');
    $count->execute([$argv[2], $argv[3]]);
} else {
    $count = $database->prepare('SELECT COUNT(*) FROM pgv_messages WHERE m_subject = ?');
    $count->execute([$argv[2]]);
}
echo $count->fetchColumn(), "\n";
