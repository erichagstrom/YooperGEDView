<?php

declare(strict_types=1);

// Usage: php rows.php <database>
// Prints every row the program keeps for the records of the test site's first tree, one row a line, in a fixed
// order: the tables a save of one record takes its rows out of and writes again (people, families, sources,
// media, other records, names, dates, places and their links, links between records, links to other sites, and
// what media a record shows). It is what tests/fixtures/rows.txt was made with, and what the smoke test holds
// the site to after the import and after every record has been saved again.
//
// Left out, because they are counters and not what a record says: the number of a media row, of a place and of
// a media link. A place is printed by its names up to the top instead, and a link to a place by those names.
// A record's last-change lines (1 CHAN and what is under it) are left out of its text, and a date indexed for
// that line with them: a save adds them with the day's date and the name of whoever saved. Whether a person is
// dead is left out too: the import leaves it open, and the first page that asks works it out and keeps it.
// And the date in the head of the file ("0 HEAD", "1 DATE"): the import gives a head that has none the day's date.

require __DIR__ . '/database.php';

if ($argc !== 2) {
    fwrite(STDERR, "usage: php rows.php <database>\n");
    exit(1);
}

/**
 * @param list<int|string> $values
 *
 * @return list<list<string>>
 */
function rowsOf(PDO $database, string $query, array $values = []): array
{
    $statement = $database->prepare($query);
    $statement->execute($values);
    $rows = [];
    foreach ($statement->fetchAll(PDO::FETCH_NUM) as $row) {
        $rows[] = array_map(static fn(mixed $value): string => $value === null ? '(null)' : (is_scalar($value) ? (string) $value : '?'), array_values($row));
    }

    return $rows;
}

/** A record's text without its last-change lines, on one line. */
function textOf(string $record): string
{
    $record = str_replace("\r", '', $record);
    $record = (string) preg_replace('/\n1 CHAN(\n[2-9] [^\n]*)*/', '', "\n" . trim($record));
    if (str_starts_with($record, "\n0 HEAD")) {
        $record = (string) preg_replace('/\n1 DATE [^\n]*(\n[2-9] [^\n]*)*/', '', $record);
    }

    return str_replace("\n", ' | ', trim($record));
}

/**
 * @param list<list<string>> $rows
 * @param list<int>          $texts the columns that hold a record's text
 */
function printRows(string $table, array $rows, array $texts = []): void
{
    $lines = [];
    foreach ($rows as $row) {
        foreach ($texts as $column) {
            $row[$column] = textOf($row[$column]);
        }
        $lines[] = $table . "\t" . implode("\t", $row);
    }
    sort($lines, SORT_STRING);
    foreach ($lines as $line) {
        echo $line, "\n";
    }
}

$database = testDatabase($argv[1]);
$tree = rowsOf($database, 'SELECT MIN(gedcom_id) FROM pgv_gedcom')[0][0];

printRows('individuals', rowsOf($database, 'SELECT i_id, i_rin, i_sex, i_gedcom FROM pgv_individuals WHERE i_file = ?', [$tree]), [3]);
printRows('families', rowsOf($database, 'SELECT f_id, f_husb, f_wife, f_chil, f_numchil, f_gedcom FROM pgv_families WHERE f_file = ?', [$tree]), [5]);
printRows('sources', rowsOf($database, 'SELECT s_id, s_name, s_dbid, s_gedcom FROM pgv_sources WHERE s_file = ?', [$tree]), [3]);
printRows('other', rowsOf($database, 'SELECT o_id, o_type, o_gedcom FROM pgv_other WHERE o_file = ?', [$tree]), [2]);
printRows('media', rowsOf($database, 'SELECT m_media, m_ext, m_titl, m_file, m_gedrec FROM pgv_media WHERE m_gedfile = ?', [$tree]), [4]);
printRows('media_mapping', rowsOf($database, 'SELECT mm_media, mm_gid, mm_order, mm_gedrec FROM pgv_media_mapping WHERE mm_gedfile = ?', [$tree]), [3]);
printRows('name', rowsOf($database, 'SELECT n_id, n_num, n_type, n_sort, n_full, n_list, n_surname, n_surn, n_givn, n_soundex_givn_std, n_soundex_surn_std, n_soundex_givn_dm, n_soundex_surn_dm FROM pgv_name WHERE n_file = ?', [$tree]));
printRows('dates', rowsOf($database, "SELECT d_gid, d_fact, d_day, d_month, d_mon, d_year, d_julianday1, d_julianday2, d_type FROM pgv_dates WHERE d_file = ? AND d_fact <> 'CHAN'", [$tree]));
printRows('link', rowsOf($database, 'SELECT l_from, l_type, l_to FROM pgv_link WHERE l_file = ?', [$tree]));
printRows('remotelinks', rowsOf($database, 'SELECT r_gid, r_linkid FROM pgv_remotelinks WHERE r_file = ?', [$tree]));

// A place by its names, the smallest first, up to the top.
$places = [];
foreach (rowsOf($database, 'SELECT p_id, p_place, p_level, p_parent_id, p_std_soundex, p_dm_soundex FROM pgv_places WHERE p_file = ?', [$tree]) as $place) {
    $places[$place[0]] = $place;
}
$named = [];
foreach ($places as $id => $place) {
    $names = [];
    $at = $id;
    while (isset($places[$at]) && count($names) < 20) {
        $names[] = $places[$at][1];
        $at = $places[$at][3];
    }
    $named[$id] = implode(', ', $names);
}
$rows = [];
foreach ($places as $id => $place) {
    $rows[] = [$named[$id], $place[2], $place[4], $place[5]];
}
printRows('places', $rows);
$rows = [];
foreach (rowsOf($database, 'SELECT pl_gid, pl_p_id FROM pgv_placelinks WHERE pl_file = ?', [$tree]) as $link) {
    $rows[] = [$link[0], $named[$link[1]] ?? '(no such place)'];
}
printRows('placelinks', $rows);
