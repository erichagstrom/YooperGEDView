<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Unit\Tree;

use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Tree\RecordRepository;

#[CoversClass(RecordRepository::class)]
final class RecordRepositoryTest extends TestCase
{
    private const array TABLES = [
        'individuals (i_id TEXT NOT NULL, i_file INTEGER NOT NULL, i_rin TEXT, i_isdead INTEGER, i_sex TEXT, i_gedcom TEXT)',
        'families (f_id TEXT NOT NULL, f_file INTEGER NOT NULL, f_husb TEXT, f_wife TEXT, f_chil TEXT, f_gedcom TEXT, f_numchil INTEGER)',
        'sources (s_id TEXT NOT NULL, s_file INTEGER NOT NULL, s_name TEXT, s_gedcom TEXT)',
        'media (m_id INTEGER NOT NULL PRIMARY KEY, m_media TEXT, m_ext TEXT, m_titl TEXT, m_file TEXT, m_gedfile INTEGER, m_gedrec TEXT)',
        'other (o_id TEXT NOT NULL, o_file INTEGER NOT NULL, o_type TEXT, o_gedcom TEXT)',
    ];

    private PDO $database;

    /** @var list<string> */
    private array $asked = [];

    protected function setUp(): void
    {
        $this->database = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        foreach (self::TABLES as $table) {
            $this->database->exec('CREATE TABLE pgv_' . $table);
        }
        $this->database->exec("INSERT INTO pgv_individuals VALUES ('I1', 1, 'I1', 1, 'F', '0 @I1@ INDI\n1 NAME Aino /Kivela/\n1 SEX F')");
        $this->database->exec("INSERT INTO pgv_individuals VALUES ('I1', 2, 'I1', 0, 'M', '0 @I1@ INDI\n1 NAME Toivo /Maki/')");
        $this->database->exec("INSERT INTO pgv_families VALUES ('F1', 1, 'I2', 'I1', 'I3;I4;', '0 @F1@ FAM\n1 WIFE @I1@', 2)");
        $this->database->exec("INSERT INTO pgv_sources VALUES ('S1', 1, 'Census 1900', '0 @S1@ SOUR\n1 TITL Census 1900')");
        $this->database->exec("INSERT INTO pgv_media VALUES (7, 'M1', 'jpg', 'The farm', 'pictures/farm.jpg', 1, '0 @M1@ OBJE\n1 FILE pictures/farm.jpg')");
        $this->database->exec("INSERT INTO pgv_other VALUES ('R1', 1, 'REPO', '0 @R1@ REPO\n1 NAME County Archive')");
        $this->database->exec("INSERT INTO pgv_other VALUES ('N1', 1, 'NOTE', '0 @N1@ NOTE A note')");
        $this->database->exec("INSERT INTO pgv_other VALUES ('X1', 1, 'SUBM', '0 @X1@ SUBM')");
        // An ID that two tables have: the tables are asked in a fixed order.
        $this->database->exec("INSERT INTO pgv_sources VALUES ('X1', 1, 'Twice', '0 @X1@ SOUR\n1 TITL Twice')");
    }

    private function records(): RecordRepository
    {
        return new RecordRepository($this->database, 'pgv_', function (string $query, float $seconds): void {
            $this->asked[] = $query;
        });
    }

    /**
     * @param array<string, mixed>|null $row
     *
     * @return array<string, string>|null
     */
    private static function shown(?array $row): ?array
    {
        return $row === null ? null : array_map(static fn(mixed $value): string => is_scalar($value) ? (string) $value : '?', $row);
    }

    public function testAPersonsRowHasThePersonsOwnColumns(): void
    {
        self::assertSame(
            ['type' => 'INDI', 'xref' => 'I1', 'ged_id' => '1', 'gedrec' => "0 @I1@ INDI\n1 NAME Aino /Kivela/\n1 SEX F", 'i_isdead' => '1', 'i_sex' => 'F'],
            self::shown($this->records()->row('INDI', 'I1', 1)),
        );
    }

    public function testARecordIsThatOfItsTree(): void
    {
        $row = $this->records()->row('INDI', 'I1', 2);

        self::assertNotNull($row);
        self::assertSame('M', $row['i_sex']);
        self::assertNull($this->records()->row('INDI', 'I1', 3));
    }

    public function testAFamilysRowHasItsPartnersAndChildren(): void
    {
        self::assertSame(
            ['type' => 'FAM', 'xref' => 'F1', 'ged_id' => '1', 'gedrec' => "0 @F1@ FAM\n1 WIFE @I1@", 'f_husb' => 'I2', 'f_wife' => 'I1', 'f_chil' => 'I3;I4;', 'f_numchil' => '2'],
            self::shown($this->records()->row('FAM', 'F1', 1)),
        );
    }

    public function testASourcesRow(): void
    {
        self::assertSame(
            ['type' => 'SOUR', 'xref' => 'S1', 'ged_id' => '1', 'gedrec' => "0 @S1@ SOUR\n1 TITL Census 1900"],
            self::shown($this->records()->row('SOUR', 'S1', 1)),
        );
    }

    public function testAMediaObjectsRowHasItsTitleAndFile(): void
    {
        self::assertSame(
            ['type' => 'OBJE', 'xref' => 'M1', 'ged_id' => '1', 'gedrec' => "0 @M1@ OBJE\n1 FILE pictures/farm.jpg", 'm_titl' => 'The farm', 'm_file' => 'pictures/farm.jpg'],
            self::shown($this->records()->row('OBJE', 'M1', 1)),
        );
    }

    public function testEveryOtherKindIsInOneTableAndSaysItsKindItself(): void
    {
        self::assertSame(
            ['type' => 'REPO', 'xref' => 'R1', 'ged_id' => '1', 'gedrec' => "0 @R1@ REPO\n1 NAME County Archive"],
            self::shown($this->records()->row('REPO', 'R1', 1)),
        );
        $note = $this->records()->row('NOTE', 'N1', 1);
        self::assertNotNull($note);
        self::assertSame('NOTE', $note['type']);
        // The kind asked for only chooses the table.
        $other = $this->records()->row('other', 'N1', 1);
        self::assertNotNull($other);
        self::assertSame('NOTE', $other['type']);
    }

    public function testARecordIsLookedForOnlyInTheTableOfItsKind(): void
    {
        self::assertNull($this->records()->row('FAM', 'I1', 1));
        self::assertNull($this->records()->row('INDI', 'F1', 1));
        self::assertNull($this->records()->row('INDI', 'i1', 1));
        self::assertNull($this->records()->row('INDI', '', 1));
    }

    public function testARecordOfAnUnknownKindIsLookedForInEveryTableInTurn(): void
    {
        $records = $this->records();

        self::assertSame(['INDI', 'FAM', 'SOUR', 'OBJE', 'REPO'], array_map(
            static fn(string $id): mixed => ($records->rowOfAnyKind($id, 1) ?? [])['type'] ?? null,
            ['I1', 'F1', 'S1', 'M1', 'R1'],
        ));
        self::assertNull($records->rowOfAnyKind('Z9', 1));
        // Sources come before the others.
        self::assertSame('SOUR', ($records->rowOfAnyKind('X1', 1) ?? [])['type'] ?? null);
    }

    public function testNothingIsRemembered(): void
    {
        $records = $this->records();
        self::assertNotNull($records->row('SOUR', 'S1', 1));
        $this->database->exec("UPDATE pgv_sources SET s_gedcom = '0 @S1@ SOUR\n1 TITL Changed' WHERE s_id = 'S1'");

        self::assertSame("0 @S1@ SOUR\n1 TITL Changed", ($records->row('SOUR', 'S1', 1) ?? [])['gedrec'] ?? null);
        $this->database->exec("DELETE FROM pgv_sources WHERE s_id = 'S1'");
        self::assertNull($records->row('SOUR', 'S1', 1));
    }

    public function testTheTextOfARecordIsThatOfItsKindsTable(): void
    {
        $records = $this->records();

        self::assertSame("0 @I1@ INDI\n1 NAME Toivo /Maki/", $records->text('INDI', 'I1', 2));
        self::assertSame("0 @F1@ FAM\n1 WIFE @I1@", $records->text('FAM', 'F1', 1));
        self::assertSame("0 @S1@ SOUR\n1 TITL Census 1900", $records->text('SOUR', 'S1', 1));
        self::assertSame("0 @M1@ OBJE\n1 FILE pictures/farm.jpg", $records->text('OBJE', 'M1', 1));
        self::assertSame("0 @R1@ REPO\n1 NAME County Archive", $records->text('REPO', 'R1', 1));
        self::assertSame('0 @N1@ NOTE A note', $records->text('other', 'N1', 1));
    }

    public function testARecordThatIsNotThereHasNoText(): void
    {
        $records = $this->records();

        self::assertNull($records->text('INDI', 'F1', 1));
        self::assertNull($records->text('INDI', 'I1', 3));
        self::assertNull($records->text('INDI', 'i1', 1));
        self::assertNull($records->textOfAnyKind('Z9', 1));
        self::assertNull($records->textOfAnyKind('I1', 3));
    }

    public function testTheTextOfARecordOfAnUnknownKindIsTheFirstATableHas(): void
    {
        $records = $this->records();

        self::assertSame("0 @I1@ INDI\n1 NAME Aino /Kivela/\n1 SEX F", $records->textOfAnyKind('I1', 1));
        self::assertSame("0 @F1@ FAM\n1 WIFE @I1@", $records->textOfAnyKind('F1', 1));
        self::assertSame('0 @N1@ NOTE A note', $records->textOfAnyKind('N1', 1));
        // Sources come before the others.
        self::assertSame("0 @X1@ SOUR\n1 TITL Twice", $records->textOfAnyKind('X1', 1));
    }

    public function testAnIdInTheOtherCaseIsFoundTheSecondTime(): void
    {
        $records = $this->records();

        self::assertSame("0 @F1@ FAM\n1 WIFE @I1@", $records->textOfAnyKind('f1', 1));
        self::assertCount(2, $this->asked);
        self::assertStringContainsString("LIKE ? ESCAPE '@'", $this->asked[1]);
    }

    public function testAnIdFoundAtOnceIsNotLookedForTwice(): void
    {
        $this->records()->textOfAnyKind('F1', 1);

        self::assertCount(1, $this->asked);
        self::assertStringContainsString('UNION ALL', $this->asked[0]);
    }

    public function testAsPhpGedViewTheSecondTryTakesAnUnderscoreForAnyCharacter(): void
    {
        self::assertSame("0 @S1@ SOUR\n1 TITL Census 1900", $this->records()->textOfAnyKind('S_', 1));
    }

    public function testAnEmptyRecordIsLookedForAgain(): void
    {
        $this->database->exec("INSERT INTO pgv_other VALUES ('E1', 1, 'NOTE', '')");
        $records = $this->records();

        self::assertSame('', $records->textOfAnyKind('E1', 1));
        self::assertCount(2, $this->asked);
        self::assertSame('', $records->text('other', 'E1', 1));
    }

    public function testTheKindOfARecord(): void
    {
        $records = $this->records();

        self::assertSame(['INDI', 'FAM', 'SOUR', 'OBJE', 'REPO', 'NOTE', 'SOUR', null, null], array_map(
            static fn(string $id): ?string => $records->kind($id, 1),
            ['I1', 'F1', 'S1', 'M1', 'R1', 'N1', 'X1', 'Z9', 'i1'],
        ));
        self::assertNull($records->kind('F1', 2));
    }

    public function testEveryQueryIsToldToWhoeverCounts(): void
    {
        $records = $this->records();
        $records->row('INDI', 'I1', 1);
        $records->row('INDI', 'I1', 2);
        $records->rowOfAnyKind('R1', 1);

        self::assertCount(7, $this->asked);
        self::assertStringContainsString('FROM pgv_individuals WHERE i_id=? AND i_file=?', $this->asked[0]);
        self::assertStringContainsString('FROM pgv_other WHERE o_id=? AND o_file=?', $this->asked[6]);
    }

    public function testNobodyHasToCount(): void
    {
        self::assertNotNull((new RecordRepository($this->database, 'pgv_'))->row('INDI', 'I1', 1));
    }

    public function testATablePrefixHoldsOnlyLettersDigitsAndUnderscores(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new RecordRepository($this->database, 'pgv_; DROP TABLE x');
    }
}
