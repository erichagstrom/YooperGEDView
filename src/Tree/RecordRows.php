<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

use InvalidArgumentException;
use PDO;
use PDOException;
use YooperGEDView\Database\Transaction;

/**
 * The rows the program keeps for one record of a tree, besides the row with its text: its names, its dates,
 * its places, its links to other records and to other sites, and the media it shows.
 *
 * A save takes all of them away and writes them again from the record's text. This class takes them away
 * (decision 232) and writes the ones that are read from the text alone: the links, and the row with the text
 * of a family, a source and any record that is not a person or a media object (decision 233). It writes the
 * dates too, handed a way to read one (decision 234), and the names, handed the forms of each and a way to
 * tell how one sounds (decision 235), and the places (decision 236), and a person's row and the media rows,
 * handed what the inherited classes work out (decision 237). save() and remove() are the one way in for a
 * record that changes: the taking away and the writing are one piece of work, all or nothing (decision 238).
 *
 * What is written is what PhpGedView 4.3.0 writes, row for row; tests/fixtures/rows.txt holds the program to it.
 */
final class RecordRows
{
    /** The table that holds the row with a record's text, by the record's kind, and the columns for ID and tree. */
    private const array MAIN = [
        'INDI' => ['individuals', 'i_id', 'i_file'],
        'FAM' => ['families', 'f_id', 'f_file'],
        'SOUR' => ['sources', 's_id', 's_file'],
        'OBJE' => ['media', 'm_media', 'm_gedfile'],
    ];

    /** Any other kind of record (a note, a repository, a submitter, the file's head) is kept in one table. */
    private const array OTHER = ['other', 'o_id', 'o_file'];

    /** A record's ID and a tag, as the inherited code reads them (PGV_REGEX_XREF, PGV_REGEX_TAG). */
    private const string ID = '[A-Za-z0-9:_-]+';

    private const string TAG = '[_A-Z][_A-Z0-9]*';

    private readonly string $prefix;

    /**
     * @param string $tablePrefix the site's table prefix, from its settings; never from a request
     */
    public function __construct(private readonly PDO $database, string $tablePrefix)
    {
        if (preg_match('/^[A-Za-z0-9_]*$/', $tablePrefix) !== 1) {
            throw new InvalidArgumentException('A table prefix may hold only letters, digits and underscores.');
        }
        $this->prefix = $tablePrefix;
    }

    /**
     * Saves a record that is new or has changed: every row kept for it is taken away and the rows are written
     * again, all or nothing. It joins a transaction that is open, or is one of its own.
     *
     * @param int                              $tree  the tree's number
     * @param string                           $text  the record's text
     * @param callable(string, string): mixed  $write writes the rows, handed the record's ID and kind; what it
     *                                                throws undoes the taking away as well
     *
     * @throws NotARecord when the text does not start as a record; nothing is taken away
     */
    public function save(int $tree, string $text, callable $write): void
    {
        [$id, $type] = self::idAndType($text);
        Transaction::run($this->database, function () use ($tree, $id, $type, $write): void {
            $this->delete($tree, $id, $type);
            $write($id, $type);
        });
    }

    /**
     * Takes a record out of the tree: every row kept for it, by the ID and kind its text starts with.
     *
     * @throws NotARecord when the text does not start as a record; nothing is taken away
     */
    public function remove(int $tree, string $text): void
    {
        [$id, $type] = self::idAndType($text);
        $this->delete($tree, $id, $type);
    }

    /**
     * Writes every row of a record but a media object's own, in the order PhpGedView writes them: places,
     * dates, links to other records and other sites, names, and then the row with the text by the record's
     * kind. A media object's row is written where its file is read, before this.
     *
     * @param string $type the record's kind: INDI, FAM, SOUR, OBJE or any other
     */
    public function write(int $tree, string $id, string $type, string $text, RecordReading $reading): void
    {
        $this->writePlaces($tree, $id, $text, $reading->soundsLike(...), $reading->soundsLikeDm(...));
        $this->writeDates($tree, $id, $text, $reading->dates(...), $reading->isKnownFact(...));
        $this->writeLinks($tree, $id, $text);
        $this->writeRemoteLinks($tree, $id, $text);
        $this->writeNames($tree, $id, $type, $reading->names(), $reading->soundsLike(...), $reading->soundsLikeDm(...));

        match ($type) {
            'INDI' => $this->writePerson($tree, $id, $reading->otherNumber(), $reading->dead(), $reading->sex(), $text),
            'FAM' => $this->writeFamily($tree, $id, $text),
            'SOUR' => $this->writeSource($tree, $id, $text),
            'OBJE' => null,
            default => $this->writeOther($tree, $id, $type, $text),
        };
    }

    /**
     * Takes away every row kept for a record, and each place that no record of the tree is linked to any
     * more. All or nothing: it joins a transaction that is open, or is one of its own.
     *
     * @param int    $tree the tree's number
     * @param string $id   the record's ID
     * @param string $type the record's kind: INDI, FAM, SOUR, OBJE or any other
     */
    public function delete(int $tree, string $id, string $type): void
    {
        Transaction::run($this->database, function () use ($tree, $id, $type): void {
            $places = $this->column('SELECT pl_p_id FROM ' . $this->prefix . 'placelinks WHERE pl_gid = ? AND pl_file = ?', [$id, $tree]);

            $this->run('DELETE FROM ' . $this->prefix . 'placelinks WHERE pl_gid = ? AND pl_file = ?', [$id, $tree]);
            $this->run('DELETE FROM ' . $this->prefix . 'dates WHERE d_gid = ? AND d_file = ?', [$id, $tree]);

            foreach ($places as $place) {
                $linked = $this->column('SELECT COUNT(pl_p_id) FROM ' . $this->prefix . 'placelinks WHERE pl_p_id = ? AND pl_file = ?', [$place, $tree]);
                if ((int) ($linked[0] ?? 0) === 0) {
                    $this->run('DELETE FROM ' . $this->prefix . 'places WHERE p_id = ? AND p_file = ?', [$place, $tree]);
                }
            }

            $this->run('DELETE FROM ' . $this->prefix . 'media_mapping WHERE mm_gid = ? AND mm_gedfile = ?', [$id, $tree]);
            $this->run('DELETE FROM ' . $this->prefix . 'remotelinks WHERE r_gid = ? AND r_file = ?', [$id, $tree]);
            $this->run('DELETE FROM ' . $this->prefix . 'name WHERE n_id = ? AND n_file = ?', [$id, $tree]);
            $this->run('DELETE FROM ' . $this->prefix . 'link WHERE l_from = ? AND l_file = ?', [$id, $tree]);

            [$table, $idColumn, $treeColumn] = self::MAIN[$type] ?? self::OTHER;
            $this->run('DELETE FROM ' . $this->prefix . $table . ' WHERE ' . $idColumn . ' = ? AND ' . $treeColumn . ' = ?', [$id, $tree]);
        });
    }

    /**
     * Writes a row for each other record this one points to, once for each kind of line and record.
     *
     * Whether a link was written already is told by the tag and the ID put together, as PhpGedView does, so
     * "FAM @S1@" after "FAMS @1@" is taken for the same and left out. A link the table refuses, because it
     * has one that differs only in upper and lower case, is left out too.
     */
    public function writeLinks(int $tree, string $id, string $text): void
    {
        if (preg_match_all('/^\d+ (' . self::TAG . ') @(' . self::ID . ')@/m', $text, $lines, PREG_SET_ORDER) < 1) {
            return;
        }
        $written = [];
        foreach ($lines as $line) {
            if (in_array($line[1] . $line[2], $written, true)) {
                continue;
            }
            $written[] = $line[1] . $line[2];
            $this->runUnlessRefused('INSERT INTO ' . $this->prefix . 'link (l_from, l_to, l_type, l_file) VALUES (?, ?, ?, ?)', [$id, $line[2], $line[1], $tree]);
        }
    }

    /** Writes a row for each record on another site that this one says it is the same as ("1 RFN"). */
    public function writeRemoteLinks(int $tree, string $id, string $text): void
    {
        if (preg_match_all('/\n1 RFN (' . self::ID . ')/', $text, $lines, PREG_SET_ORDER) < 1) {
            return;
        }
        foreach ($lines as $line) {
            $this->runUnlessRefused('INSERT INTO ' . $this->prefix . 'remotelinks (r_gid, r_linkid, r_file) VALUES (?, ?, ?)', [$id, $line[1], $tree]);
        }
    }

    /**
     * Writes a row for each date of a fact of the record: the "2 DATE" under each line of the first level,
     * the last one where a fact has two. A date of two, "FROM 1875 TO 1876", is two rows. A fact written as "1 EVEN" or "1 FACT" with a
     * "2 TYPE" that is a fact the program knows is kept under that name.
     *
     * Left out, the record's text keeping it as typed: a date of which either part does not fit the table,
     * and a date of a fact whose tag is too long for its column, since a cut tag is another tag.
     *
     * @param callable(string): list<IndexedDate> $read        reads the text of a date: one for a plain date, two for a date of two
     * @param callable(string): bool              $isKnownFact whether a tag is a fact the program knows
     */
    public function writeDates(int $tree, string $id, string $text, callable $read, callable $isKnownFact): void
    {
        if (!str_contains($text, '2 DATE ') || preg_match_all('/\n1 (\w+).*(?:\n[2-9].*)*(?:\n2 DATE (.+))(?:\n[2-9].*)*/', $text, $facts, PREG_SET_ORDER) < 1) {
            return;
        }
        foreach ($facts as $found) {
            $fact = $found[1];
            if (($fact === 'FACT' || $fact === 'EVEN') && preg_match('/\n2 TYPE (\w+)/', $found[0], $type) === 1 && $isKnownFact($type[1])) {
                $fact = $type[1];
            }
            $dates = $read($found[2]);
            if (!IndexText::fits($fact, IndexText::TAG) || array_filter($dates, static fn(IndexedDate $date): bool => !$date->fits()) !== []) {
                continue;
            }
            foreach ($dates as $date) {
                $this->run(
                    'INSERT INTO ' . $this->prefix . 'dates (d_day, d_month, d_mon, d_year, d_julianday1, d_julianday2, d_fact, d_gid, d_file, d_type) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$date->day, $date->month, $date->monthNumber, $date->year, $date->firstDayNumber, $date->lastDayNumber, $fact, $id, $tree, $date->calendar],
                );
            }
        }
    }

    /**
     * Writes a row for each name of a record, in the order given: a person's names, and for any other record
     * what it is called in the lists (a source's title, a note's first line). A family has none: it is found
     * by the names of its people.
     *
     * Each form of a name is cut to what its column holds; a name whose kind ("NAME", "_MARNM") is too long
     * for its column is left out, since a cut kind is another kind.
     *
     * For a person, how the given names and the surname sound is kept in two ways, each between single
     * quotes as PhpGedView keeps it; not for given names that are unknown ("@P.N.") nor for a surname that
     * is ("@N.N.").
     *
     * @param array<int|string, array<string, string|null>> $names        the forms of each name: type, sort, and for a person fullNN,
     *                                                                    listNN, surname, surn and givn, for any other record full and list
     * @param callable(string): string                      $soundsLike   how a name sounds, by the plain method
     * @param callable(string): string                      $soundsLikeDm how a name sounds, by Daitch and Mokotoff's
     */
    public function writeNames(int $tree, string $id, string $type, array $names, callable $soundsLike, callable $soundsLikeDm): void
    {
        if ($type === 'FAM') {
            return;
        }
        foreach ($names as $number => $name) {
            $kind = $name['type'] ?? '';
            if (!IndexText::fits($kind, IndexText::TAG)) {
                continue;
            }
            $form = static fn(string $which): ?string => IndexText::cut($name[$which] ?? null, IndexText::NAME);
            if ($type !== 'INDI') {
                $this->run(
                    'INSERT INTO ' . $this->prefix . 'name (n_file, n_id, n_num, n_type, n_sort, n_full, n_list) VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [$tree, $id, $number, $kind, $form('sort'), $form('full'), $form('list')],
                );
                continue;
            }
            $given = $form('givn');
            $surname = $form('surname');
            $sounds = [null, null, null, null];
            if ($given !== '@P.N.') {
                $sounds[0] = "'" . $soundsLike((string) $given) . "'";
                $sounds[2] = "'" . $soundsLikeDm((string) $given) . "'";
            }
            if ($form('surn') !== '@N.N.') {
                $sounds[1] = "'" . $soundsLike((string) $surname) . "'";
                $sounds[3] = "'" . $soundsLikeDm((string) $surname) . "'";
            }
            $sounds = array_map(static fn(?string $sound): ?string => IndexText::cut($sound, IndexText::NAME), $sounds);
            $this->run(
                'INSERT INTO ' . $this->prefix . 'name (n_file, n_id, n_num, n_type, n_sort, n_full, n_list, n_surname, n_surn, n_givn,'
                . ' n_soundex_givn_std, n_soundex_surn_std, n_soundex_givn_dm, n_soundex_surn_dm) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$tree, $id, $number, $kind, $form('sort'), $form('fullNN'), $form('listNN'), $surname, $form('surn'), $given, ...$sounds],
            );
        }
    }

    /**
     * Writes the places of a record's facts ("2 PLAC" and deeper; not the first level, which is the file's
     * own form of a place). A place is its parts from the largest to the smallest, "Calumet, Houghton,
     * Michigan, USA" being four, each a row under the one before it and shared by every record of the tree
     * that names it. The record is linked to every part, once.
     *
     * A part is looked for among those the tree has, under the same parent, without regard to upper and
     * lower case; once a part is new, everything below it is. A part is kept without `\"`, `<` and `>`, and
     * cut to what its column holds.
     *
     * @param callable(string): string $soundsLike   how a name sounds, by the plain method
     * @param callable(string): string $soundsLikeDm how a name sounds, by Daitch and Mokotoff's
     */
    public function writePlaces(int $tree, string $id, string $text, callable $soundsLike, callable $soundsLikeDm): void
    {
        if (preg_match_all('/^[2-9] PLAC (.+)/m', $text, $lines, PREG_SET_ORDER) < 1) {
            return;
        }
        /** @var array<string, int> $linked the parts this record is linked to already, by name, level and parent */
        $linked = [];
        foreach ($lines as $line) {
            $parent = 0;
            $known = true;
            foreach (array_reverse(explode(',', trim($line[1]))) as $level => $part) {
                $part = (string) IndexText::cut(str_replace(['\\"', '<', '>'], '', trim($part)), IndexText::PLACE);
                $key = strtolower($part . '_' . $level . '_' . $parent);
                if (isset($linked[$key])) {
                    $parent = $linked[$key];
                    continue;
                }
                $place = 0;
                if ($known) {
                    $found = $this->column(
                        'SELECT p_id FROM ' . $this->prefix . 'places WHERE p_level = ? AND p_file = ? AND p_parent_id = ? AND p_place LIKE ?',
                        [$level, $tree, $parent, $part],
                    );
                    $place = (int) ($found[0] ?? 0);
                    $known = $place !== 0;
                }
                if (!$known) {
                    $highest = $this->column('SELECT MAX(p_id) FROM ' . $this->prefix . 'places', []);
                    $place = (int) ($highest[0] ?? 0) + 1;
                    $this->run(
                        'INSERT INTO ' . $this->prefix . 'places (p_id, p_place, p_level, p_parent_id, p_file, p_std_soundex, p_dm_soundex) VALUES (?, ?, ?, ?, ?, ?, ?)',
                        [$place, $part, $level, $parent, $tree, $soundsLike($part), $soundsLikeDm($part)],
                    );
                }
                $this->run('INSERT INTO ' . $this->prefix . 'placelinks (pl_p_id, pl_gid, pl_file) VALUES (?, ?, ?)', [$place, $id, $tree]);
                $linked[$key] = $place;
                $parent = $place;
            }
        }
    }

    /**
     * The row of a person. Whether the person is taken to be dead (-1 for not asked yet) and the number another
     * program gave the record are worked out by the caller, who has the tree's settings.
     */
    public function writePerson(int $tree, string $id, string $otherNumber, int $dead, string $sex, string $text): void
    {
        $this->run(
            'INSERT INTO ' . $this->prefix . 'individuals (i_id, i_file, i_rin, i_isdead, i_sex, i_gedcom) VALUES (?, ?, ?, ?, ?, ?)',
            [$id, $tree, $otherNumber, $dead, $sex, $text],
        );
    }

    /**
     * The row of a media object. An ending that does not fit the column is left empty and a title is cut, as
     * decision 30 has it. The row's own number is counted by the caller.
     */
    public function writeMedia(int $tree, int $number, string $id, string $ending, string $title, string $file, string $text): void
    {
        $this->run(
            'INSERT INTO ' . $this->prefix . 'media (m_id, m_media, m_ext, m_titl, m_file, m_gedfile, m_gedrec) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$number, $id, IndexText::fits($ending, IndexText::EXTENSION) ? $ending : null, IndexText::cut($title, IndexText::TITLE), $file, $tree, $text],
        );
    }

    /**
     * That a record shows a media object: which one, where in the record's order, and the lines that say so.
     */
    public function writeMediaLink(int $tree, int $number, string $media, string $record, int $order, string $lines): void
    {
        $this->run(
            'INSERT INTO ' . $this->prefix . 'media_mapping (mm_id, mm_media, mm_gid, mm_order, mm_gedfile, mm_gedrec) VALUES (?, ?, ?, ?, ?, ?)',
            [$number, $media, $record, $order, $tree, $lines],
        );
    }

    /**
     * Writes the row with a family's text: its husband, its wife, its children in their order, each followed
     * by a semicolon, and how many children it has, which is the larger of those listed and "1 NCHI".
     */
    public function writeFamily(int $tree, string $id, string $text): void
    {
        $husband = preg_match('/\n1 HUSB @(' . self::ID . ')@/', $text, $match) === 1 ? $match[1] : '';
        $wife = preg_match('/\n1 WIFE @(' . self::ID . ')@/', $text, $match) === 1 ? $match[1] : '';
        $listed = (int) preg_match_all('/\n1 CHIL @(' . self::ID . ')@/', $text, $match);
        $children = $listed > 0 ? implode(';', $match[1]) . ';' : '';
        // The number as it is written in the record, where that is the larger: "007" stays "007".
        $count = preg_match('/\n1 NCHI (\d+)/', $text, $match) === 1 && (int) $match[1] > $listed ? $match[1] : $listed;

        $this->run(
            'INSERT INTO ' . $this->prefix . 'families (f_id, f_file, f_husb, f_wife, f_chil, f_gedcom, f_numchil) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$id, $tree, $husband, $wife, $children, $text, $count],
        );
    }

    /**
     * Writes the row with a source's text. Its name in the lists is its title, or else its short title, or
     * else its ID, cut to what the column holds; "1 _DBID" marks it as a database.
     */
    public function writeSource(int $tree, string $id, string $text): void
    {
        $name = $id;
        if (preg_match('/\n1 TITL (.+)/', $text, $match) === 1 || preg_match('/\n1 ABBR (.+)/', $text, $match) === 1) {
            $name = $match[1];
        }
        $statement = $this->database->prepare('INSERT INTO ' . $this->prefix . 'sources (s_id, s_file, s_name, s_gedcom, s_dbid) VALUES (?, ?, ?, ?, ?)');
        $statement->execute([$id, $tree, IndexText::cut($name, IndexText::TITLE), $text, str_contains($text, "\n1 _DBID") ? 'Y' : null]);
    }

    /**
     * Writes the row with the text of a record of any other kind: a note, a repository, a submitter, the
     * head and the end of the file. A kind of a program's own (its tag starts with "_") is not kept.
     */
    public function writeOther(int $tree, string $id, string $type, string $text): void
    {
        if (str_starts_with($type, '_')) {
            return;
        }
        $this->run('INSERT INTO ' . $this->prefix . 'other (o_id, o_file, o_type, o_gedcom) VALUES (?, ?, ?, ?)', [$id, $tree, $type, $text]);
    }

    /**
     * @return array{string, string} the ID and the kind a record's text starts with
     *
     * @throws NotARecord
     */
    private static function idAndType(string $text): array
    {
        if (preg_match('/^0 @(' . self::ID . ')@ (' . self::TAG . ')/', $text, $match) !== 1) {
            throw new NotARecord('The text does not start as a record: with 0, an ID between @ signs and a tag.');
        }

        return [$match[1], $match[2]];
    }

    /**
     * @param list<int|string> $values
     */
    private function runUnlessRefused(string $statement, array $values): void
    {
        try {
            $this->run($statement, $values);
        } catch (PDOException) {
            // Left out, as PhpGedView leaves it out: a second row that differs only in upper and lower case.
        }
    }

    /**
     * @param list<int|string|null> $values
     */
    private function run(string $statement, array $values): void
    {
        $this->database->prepare($statement)->execute($values);
    }

    /**
     * The first column of every row a query finds.
     *
     * @param list<int|string> $values
     *
     * @return list<int|string>
     */
    private function column(string $query, array $values): array
    {
        $statement = $this->database->prepare($query);
        $statement->execute($values);
        $found = [];
        foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $value) {
            if (is_int($value) || is_string($value)) {
                $found[] = $value;
            }
        }

        return $found;
    }
}
