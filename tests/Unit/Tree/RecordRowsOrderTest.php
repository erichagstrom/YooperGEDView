<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Tree;

use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Tree\IndexedDate;
use YooperGEDView\Tree\RecordReading;
use YooperGEDView\Tree\RecordRows;

/**
 * All the rows of a record written in one go, and the order they are written in: PhpGedView's.
 */
#[CoversClass(RecordRows::class)]
final class RecordRowsOrderTest extends TestCase
{
    private const array TABLES = [
        'places (p_id INTEGER NOT NULL PRIMARY KEY, p_place TEXT, p_level INTEGER, p_parent_id INTEGER, p_file INTEGER, p_std_soundex TEXT, p_dm_soundex TEXT)',
        'placelinks (pl_p_id INTEGER NOT NULL, pl_gid TEXT NOT NULL, pl_file INTEGER NOT NULL)',
        'dates (d_day INTEGER NOT NULL, d_month TEXT, d_mon INTEGER NOT NULL, d_year INTEGER NOT NULL, d_julianday1 INTEGER NOT NULL, d_julianday2 INTEGER NOT NULL, d_fact TEXT NOT NULL, d_gid TEXT NOT NULL, d_file INTEGER NOT NULL, d_type TEXT NOT NULL)',
        'link (l_file INTEGER NOT NULL, l_from TEXT NOT NULL, l_type TEXT NOT NULL, l_to TEXT NOT NULL, PRIMARY KEY (l_from, l_file, l_type, l_to))',
        'remotelinks (r_gid TEXT NOT NULL, r_linkid TEXT NOT NULL, r_file INTEGER NOT NULL)',
        'name (n_file INTEGER NOT NULL, n_id TEXT NOT NULL, n_num INTEGER NOT NULL, n_type TEXT NOT NULL, n_sort TEXT, n_full TEXT, n_list TEXT, n_surname TEXT, n_surn TEXT, n_givn TEXT, n_soundex_givn_std TEXT, n_soundex_surn_std TEXT, n_soundex_givn_dm TEXT, n_soundex_surn_dm TEXT)',
        'individuals (i_id TEXT NOT NULL, i_file INTEGER NOT NULL, i_rin TEXT NOT NULL, i_isdead INTEGER NOT NULL, i_sex TEXT NOT NULL, i_gedcom TEXT, PRIMARY KEY (i_id, i_file))',
        'families (f_id TEXT NOT NULL, f_file INTEGER NOT NULL, f_husb TEXT, f_wife TEXT, f_chil TEXT, f_gedcom TEXT, f_numchil INTEGER, PRIMARY KEY (f_id, f_file))',
        'sources (s_id TEXT NOT NULL, s_file INTEGER NOT NULL, s_name TEXT, s_gedcom TEXT, s_dbid TEXT, PRIMARY KEY (s_id, s_file))',
        'media (m_id INTEGER NOT NULL PRIMARY KEY, m_media TEXT, m_ext TEXT, m_titl TEXT, m_file TEXT, m_gedfile INTEGER, m_gedrec TEXT)',
        'other (o_id TEXT NOT NULL, o_file INTEGER NOT NULL, o_type TEXT, o_gedcom TEXT, PRIMARY KEY (o_id, o_file))',
    ];

    private const string PERSON = "0 @I1@ INDI\n1 NAME Made /Up/\n1 SEX F\n1 BIRT\n2 DATE 3 MAR 1901\n2 PLAC Sometown, Somewhere\n1 FAMS @F1@\n1 RFN 9:I7";

    private PDO $database;

    private RecordRows $rows;

    protected function setUp(): void
    {
        // The columns and keys of app/includes/db_schema/db_schema_2_3.php that a write meets. Each table
        // notes in "written" when a row is put into it.
        $this->database = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->database->exec('CREATE TABLE written (number INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT)');
        foreach (self::TABLES as $table) {
            $name = substr($table, 0, (int) strpos($table, ' '));
            $this->database->exec('CREATE TABLE pgv_' . $table);
            $this->database->exec("CREATE TRIGGER noted_$name AFTER INSERT ON pgv_$name BEGIN INSERT INTO written (name) VALUES ('$name'); END");
        }
        $this->rows = new RecordRows($this->database, 'pgv_');
    }

    /**
     * What is read for a made-up record; $asked notes what was asked for a person only.
     *
     * @param array<int|string, array<string, string|null>> $names
     * @param list<string>                                  $asked
     */
    private function reading(array $names, array &$asked): RecordReading
    {
        return new class ($names, $asked) implements RecordReading {
            /**
             * @param array<int|string, array<string, string|null>> $names
             * @param list<string>                                  $asked
             */
            public function __construct(private array $names, private array &$asked) {}

            public function names(): array
            {
                return $this->names;
            }

            public function dates(string $text): array
            {
                return [new IndexedDate(3, 'MAR', 3, 1901, 2415447, 2415447, '@#DGREGORIAN@')];
            }

            public function isKnownFact(string $tag): bool
            {
                return $tag === 'BIRT' || $tag === 'MARR';
            }

            public function soundsLike(string $name): string
            {
                return substr($name, 0, 1);
            }

            public function soundsLikeDm(string $name): string
            {
                return strrev($name);
            }

            public function sex(): string
            {
                $this->asked[] = 'sex';

                return 'F';
            }

            public function dead(): int
            {
                $this->asked[] = 'dead';

                return -1;
            }

            public function otherNumber(): string
            {
                $this->asked[] = 'otherNumber';

                return '77';
            }
        };
    }

    /**
     * @return list<string> the tables rows were put into, in that order, each named once
     */
    private function written(): array
    {
        $statement = $this->database->query('SELECT name FROM written ORDER BY number');
        $order = [];
        foreach ($statement === false ? [] : $statement->fetchAll(PDO::FETCH_COLUMN) as $name) {
            if (is_string($name) && !in_array($name, $order, true)) {
                $order[] = $name;
            }
        }

        return $order;
    }

    /**
     * @return list<mixed>
     */
    private function row(string $query): array
    {
        $statement = $this->database->query($query);
        $row = $statement === false ? false : $statement->fetch(PDO::FETCH_NUM);

        return is_array($row) ? array_values($row) : [];
    }

    public function testAPersonsRowsAreWrittenInPhpGedViewsOrderAndTheRowWithTheTextLast(): void
    {
        $asked = [];
        $names = [['type' => 'NAME', 'sort' => 'UP,MADE', 'fullNN' => 'Made Up', 'listNN' => 'Up, Made', 'surname' => 'Up', 'surn' => 'UP', 'givn' => 'Made']];

        $this->rows->write(2, 'I1', 'INDI', self::PERSON, $this->reading($names, $asked));

        self::assertSame(['places', 'placelinks', 'dates', 'link', 'remotelinks', 'name', 'individuals'], $this->written());
        self::assertSame(['I1', 2, '77', -1, 'F', self::PERSON], $this->row('SELECT i_id, i_file, i_rin, i_isdead, i_sex, i_gedcom FROM pgv_individuals'));
        self::assertSame(['BIRT', 1901, 'I1', 2], $this->row('SELECT d_fact, d_year, d_gid, d_file FROM pgv_dates'));
        self::assertSame(['FAMS', 'F1'], $this->row('SELECT l_type, l_to FROM pgv_link'));
        self::assertSame(['I1', '9:I7'], $this->row('SELECT r_gid, r_linkid FROM pgv_remotelinks'));
        self::assertSame(['Made Up', "'M'", "'pU'"], $this->row('SELECT n_full, n_soundex_givn_std, n_soundex_surn_dm FROM pgv_name'));
        self::assertSame(['Somewhere', 'S'], $this->row('SELECT p_place, p_std_soundex FROM pgv_places WHERE p_level = 0'));
    }

    public function testOnlyAPersonIsAskedForSexDeathAndTheOtherNumber(): void
    {
        $asked = [];
        $this->rows->write(1, 'I1', 'INDI', self::PERSON, $this->reading([], $asked));
        sort($asked);
        self::assertSame(['dead', 'otherNumber', 'sex'], $asked);

        $asked = [];
        $this->rows->write(1, 'F1', 'FAM', "0 @F1@ FAM\n1 HUSB @I1@", $this->reading([], $asked));
        $this->rows->write(1, 'S1', 'SOUR', "0 @S1@ SOUR\n1 TITL Letters", $this->reading([], $asked));
        $this->rows->write(1, 'N1', 'NOTE', '0 @N1@ NOTE A note', $this->reading([], $asked));
        self::assertSame([], $asked);
    }

    public function testAFamilyASourceAndAnyOtherRecordGetTheRowOfTheirKind(): void
    {
        $asked = [];
        $this->rows->write(1, 'F1', 'FAM', "0 @F1@ FAM\n1 HUSB @I1@\n1 MARR\n2 DATE 3 MAR 1901", $this->reading([], $asked));
        $this->rows->write(1, 'S1', 'SOUR', "0 @S1@ SOUR\n1 TITL Letters", $this->reading([['type' => 'TITL', 'sort' => 'LETTERS', 'full' => 'Letters', 'list' => 'Letters']], $asked));
        $this->rows->write(1, 'HEAD', 'HEAD', "0 HEAD\n1 SOUR Made-up", $this->reading([], $asked));

        self::assertSame(['F1', 'I1'], $this->row('SELECT f_id, f_husb FROM pgv_families'));
        self::assertSame(['MARR', 'F1'], $this->row('SELECT d_fact, d_gid FROM pgv_dates'));
        self::assertSame(['S1', 'Letters'], $this->row('SELECT s_id, s_name FROM pgv_sources'));
        self::assertSame(['S1', 'Letters'], $this->row('SELECT n_id, n_full FROM pgv_name'));
        self::assertSame(['HEAD', 'HEAD'], $this->row('SELECT o_id, o_type FROM pgv_other'));
    }

    public function testAMediaObjectGetsItsNamesAndLinksButNotItsOwnRowHere(): void
    {
        $asked = [];
        $names = [['type' => 'TITL', 'sort' => 'THE HOUSE', 'full' => 'The house', 'list' => 'The house']];

        $this->rows->write(1, 'M1', 'OBJE', "0 @M1@ OBJE\n1 FILE made-up/house.jpg\n1 TITL The house\n1 NOTE @N1@", $this->reading($names, $asked));

        self::assertSame(['link', 'name'], $this->written());
        self::assertSame([], $this->row('SELECT * FROM pgv_media'));
    }
}
