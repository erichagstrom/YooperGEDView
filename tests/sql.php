<?php

declare(strict_types=1);

// Usage: php sql.php <database> <statement> [<value> ...]
// Runs one statement on the test site's database (a path or mariadb:<name>, see database.php), with each value
// put in place of a question mark in turn. Prints what a query finds, one row a line, its columns separated by
// tabs. For what a check sets up that no helper of its own covers.

require __DIR__ . '/database.php';

if ($argc < 3) {
    fwrite(STDERR, "usage: php sql.php <database> <statement> [<value> ...]\n");
    exit(1);
}
$database = testDatabase($argv[1]);
$statement = $database->prepare($argv[2]);
$statement->execute(array_slice($argv, 3));
if ($statement->columnCount() > 0) {
    foreach ($statement->fetchAll(PDO::FETCH_NUM) as $row) {
        echo implode("\t", array_map(static fn($value): string => (string) $value, $row)), "\n";
    }
}
