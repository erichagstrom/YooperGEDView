<?php

declare(strict_types=1);

// Usage: php access-users.php <database>
// Adds to a provisioned test site the kinds of user it lacks: "editor", who may change the tree; "accepter", who
// may also accept what was changed; and "treeadmin", who administers the tree. None administers the site.
// They have no password yet: "bin/yooper set-password" gives each one. The database is named as for database.php.

require __DIR__ . '/database.php';

const KINDS = ['editor' => 'edit', 'accepter' => 'accept', 'treeadmin' => 'admin'];

function addUsers(string $where): void
{
    $database = testDatabase($where);
    $tree = $database->query('SELECT gedcom_id FROM pgv_gedcom ORDER BY gedcom_id');
    $trees = $tree === false ? [] : $tree->fetchAll(PDO::FETCH_COLUMN);
    if ($trees === []) {
        fwrite(STDERR, "access-users: there is no tree\n");
        exit(1);
    }
    $user = $database->prepare('INSERT INTO pgv_user (user_name, password) VALUES (?, ?)');
    $ofUser = $database->prepare('INSERT INTO pgv_user_setting (user_id, setting_name, setting_value) VALUES (?, ?, ?)');
    $forTree = $database->prepare('INSERT INTO pgv_user_gedcom_setting (user_id, gedcom_id, setting_name, setting_value) VALUES (?, ?, ?, ?)');
    foreach (KINDS as $name => $mayDo) {
        $user->execute([$name, 'no password yet']);
        $id = (string) $database->lastInsertId();
        $settings = [
            'firstname' => 'Test', 'lastname' => ucfirst($name), 'email' => $name . '@example.com', 'canadmin' => 'N',
            'language' => 'english', 'verified' => 'yes', 'verified_by_admin' => 'yes',
        ];
        foreach ($settings as $setting => $value) {
            $ofUser->execute([$id, $setting, $value]);
        }
        $forTree->execute([$id, $trees[0], 'canedit', $mayDo]);
    }
}

if (!isset($argv[1])) {
    fwrite(STDERR, "Usage: php access-users.php <database>\n");
    exit(2);
}
addUsers($argv[1]);
