<?php

declare(strict_types=1);

// Usage: php messages.php <sqlite-file> <subject> [<from>]
// Prints how many messages with that subject the test site keeps for its users, or how many of them say they
// are from that sender.

if ($argc < 3 || $argc > 4) {
    fwrite(STDERR, "usage: php messages.php <sqlite-file> <subject> [<from>]\n");
    exit(1);
}
$database = new PDO('sqlite:' . $argv[1], null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if ($argc === 4) {
    $count = $database->prepare('SELECT COUNT(*) FROM pgv_messages WHERE m_subject = ? AND m_from = ?');
    $count->execute([$argv[2], $argv[3]]);
} else {
    $count = $database->prepare('SELECT COUNT(*) FROM pgv_messages WHERE m_subject = ?');
    $count->execute([$argv[2]]);
}
echo $count->fetchColumn(), "\n";
