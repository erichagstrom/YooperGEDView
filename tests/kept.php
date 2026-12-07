<?php

declare(strict_types=1);

// Usage: php kept.php <database> <what> [<value>]
// Prints one fact about what the test site's database keeps, for the checks of who may change what:
//   news [<owner>]      how many news items there are, or how many are kept under that user's or tree's name
//   news-id <title>     the number of the news item with that title, or nothing
//   faq                 how many rows the questions and answers take
//   message-id <user>   the number of the newest message written to that user, or nothing
//   messages <user>     how many messages are kept for that user
//   blocks <owner>      how many blocks the home page kept under that name has
//   theme <user>        the theme that user has chosen, or nothing
//   reset-links         how many password links wait to be used
//   people              how many people the trees hold
//   person <id>         how many rows of people have that ID: 1, or 0 when the person is missing
//   names <id>          how many names are kept for the person with that ID
//   record <id>         the text of the person's record with that ID
//   named <given names> the ID of the person with those given names, or nothing
//   families            how many families the trees hold
//   family <id>         the text of the family's record with that ID
//   family-of <id>      the ID of the newest family with that person as husband or wife, or nothing
//   dates <id>          how many dates are indexed for the record with that ID
//   sources             how many sources the trees hold
//   source-titled <title> the ID of the newest source with that title, or nothing
//   source <id>         the text of the source's record with that ID
//   links-to <id>       how many links of the index point at the record with that ID
//   others <type>       how many records of that kind (NOTE, REPO) are kept with the other records
//   other-with <text>   the ID of the newest of the other records whose text holds that text, or nothing
//   other <id>          the text of the other record with that ID
//   dates-too-large     how many indexed dates hold a year or a day number their columns cannot on MariaDB
//   media               how many media objects the trees hold
//   media-titled <title> the ID of the newest media object with that title, or nothing
//   trees               how many trees there are
//   tree-title          the title of the first tree
//   addresses           how many addresses are banned or listed as search engines
//   not-innodb          on MariaDB, how many of the site's tables are not InnoDB; on SQLite, which has no engine
//                       per table, "sqlite"

require __DIR__ . '/database.php';

if ($argc < 3 || $argc > 4) {
    fwrite(STDERR, "usage: php kept.php <database> <what> [<value>]\n");
    exit(1);
}
$database = testDatabase($argv[1]);
$value = $argv[3] ?? null;
$queries = [
    'news' => $value === null ? 'SELECT COUNT(*) FROM pgv_news' : 'SELECT COUNT(*) FROM pgv_news WHERE n_username = ?',
    'news-id' => 'SELECT n_id FROM pgv_news WHERE n_title = ? ORDER BY n_id DESC',
    'faq' => "SELECT COUNT(*) FROM pgv_blocks WHERE b_name = 'faq'",
    'message-id' => 'SELECT m_id FROM pgv_messages WHERE m_to = ? ORDER BY m_id DESC',
    'messages' => 'SELECT COUNT(*) FROM pgv_messages WHERE m_to = ?',
    'blocks' => 'SELECT COUNT(*) FROM pgv_blocks WHERE b_username = ?',
    'reset-links' => 'SELECT COUNT(*) FROM pgv_password_reset',
    'media' => 'SELECT COUNT(*) FROM pgv_media',
    'media-titled' => 'SELECT m_media FROM pgv_media WHERE m_titl = ? ORDER BY LENGTH(m_media) DESC, m_media DESC',
    'people' => 'SELECT COUNT(*) FROM pgv_individuals',
    'person' => 'SELECT COUNT(*) FROM pgv_individuals WHERE i_id = ?',
    'names' => 'SELECT COUNT(*) FROM pgv_name WHERE n_id = ?',
    'record' => 'SELECT i_gedcom FROM pgv_individuals WHERE i_id = ?',
    'named' => 'SELECT n_id FROM pgv_name WHERE n_givn = ? ORDER BY n_id',
    'families' => 'SELECT COUNT(*) FROM pgv_families',
    'family' => 'SELECT f_gedcom FROM pgv_families WHERE f_id = ?',
    'family-of' => 'SELECT f_id FROM pgv_families WHERE ? IN (f_husb, f_wife) ORDER BY LENGTH(f_id) DESC, f_id DESC',
    'dates' => 'SELECT COUNT(*) FROM pgv_dates WHERE d_gid = ?',
    'sources' => 'SELECT COUNT(*) FROM pgv_sources',
    'source-titled' => 'SELECT s_id FROM pgv_sources WHERE s_name = ? ORDER BY LENGTH(s_id) DESC, s_id DESC',
    'source' => 'SELECT s_gedcom FROM pgv_sources WHERE s_id = ?',
    'links-to' => 'SELECT COUNT(*) FROM pgv_link WHERE l_to = ?',
    'others' => 'SELECT COUNT(*) FROM pgv_other WHERE o_type = ?',
    'other-with' => 'SELECT o_id FROM pgv_other WHERE INSTR(o_gedcom, ?) > 0 ORDER BY LENGTH(o_id) DESC, o_id DESC',
    'other' => 'SELECT o_gedcom FROM pgv_other WHERE o_id = ?',
    'dates-too-large' => 'SELECT COUNT(*) FROM pgv_dates WHERE d_year > 32767 OR d_year < -32768 OR d_julianday1 > 16777215 OR d_julianday2 > 16777215',
    'trees' => 'SELECT COUNT(*) FROM pgv_gedcom',
    'tree-title' => "SELECT setting_value FROM pgv_gedcom_setting WHERE setting_name = 'title' ORDER BY gedcom_id",
    'addresses' => 'SELECT COUNT(*) FROM pgv_ip_address',
    'theme' => "SELECT setting_value FROM pgv_user_setting JOIN pgv_user USING (user_id) WHERE setting_name = 'theme' AND user_name = ?",
];
if ($argv[2] === 'not-innodb') {
    echo testDatabaseIsMariaDb($database) ? count((new YooperGEDView\Database\TableEngines($database, 'pgv_'))->notInnoDb()) : 'sqlite', "\n";
    exit(0);
}
if (!isset($queries[$argv[2]])) {
    fwrite(STDERR, "unknown: {$argv[2]}\n");
    exit(1);
}
$query = $database->prepare($queries[$argv[2]]);
$query->execute(str_contains($queries[$argv[2]], '?') ? [$value] : []);
$found = $query->fetchColumn();
echo $found === false ? '' : $found, "\n";
