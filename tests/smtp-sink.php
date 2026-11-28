<?php

declare(strict_types=1);

// Usage: php smtp-sink.php <port> <file>
// A mail server for tests: takes any message handed to it on 127.0.0.1:<port> and adds what it was told, and
// the message, to <file>. It delivers nothing. Used by the image job in CI to see what the program sends.

$port = (int) ($argv[1] ?? 0);
$file = $argv[2] ?? '';
$server = $port > 0 && $file !== '' ? stream_socket_server('tcp://127.0.0.1:' . $port, $errorCode, $errorText) : false;
if ($server === false) {
    fwrite(STDERR, "usage: php smtp-sink.php <port> <file>\n");
    exit(1);
}
while (true) {
    $client = stream_socket_accept($server, -1);
    if ($client === false) {
        continue;
    }
    fwrite($client, "220 sink ready\r\n");
    $inMessage = false;
    while (($line = fgets($client)) !== false) {
        file_put_contents($file, $line, FILE_APPEND);
        $command = strtoupper(substr($line, 0, 4));
        if ($inMessage) {
            if (rtrim($line, "\r\n") === '.') {
                $inMessage = false;
                fwrite($client, "250 taken\r\n");
            }
        } elseif ($command === 'DATA') {
            $inMessage = true;
            fwrite($client, "354 go on\r\n");
        } elseif ($command === 'QUIT') {
            fwrite($client, "221 bye\r\n");
            break;
        } else {
            fwrite($client, "250 ok\r\n");
        }
    }
    fclose($client);
}
