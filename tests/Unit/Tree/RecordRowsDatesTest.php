<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Tree;

use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Tree\DateIndexRow;
use YooperGEDView\Tree\IndexedDate;
use YooperGEDView\Tree\IndexText;
use YooperGEDView\Tree\RecordRows;

/**
 * The dates of a record's facts. What is expected is what PhpGedView 4.3.0 writes, but for what does not fit
 * the table (decisions 178 and 179).
 */
#[CoversClass(RecordRows::class)]
#[CoversClass(IndexedDate::class)]
#[CoversClass(DateIndexRow::class)]
#[CoversClass(IndexText::class)]
final class RecordRowsDatesTest extends TestCase
{
    private PDO $database;

    /** @var list<string> the texts the reader was asked to read */
    private array $asked = [];

    protected function setUp(): void
    {
        $this->database = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->database->exec(
            'CREATE TABLE pgv_dates (d_day INTEGER NOT NULL, d_month TEXT, d_mon INTEGER NOT NULL, d_year INTEGER NOT NULL, d_julianday1 INTEGER NOT NULL,'
            . ' d_julianday2 INTEGER NOT NULL, d_fact TEXT NOT NULL, d_gid TEXT NOT NULL, d_file INTEGER NOT NULL, d_type TEXT NOT NULL)',
        );
    }

    /**
     * Writes a record's dates with a reader that knows "<year>" and "FROM <year> TO <year>", each year a date
     * of the first of June with the year as its day numbers, and with BAPM and _MILI as the known facts.
     */
    private function write(string $text, int $tree = 1, string $id = 'I1'): void
    {
        $read = function (string $date): array {
            $this->asked[] = $date;
            preg_match_all('/-?\d+/', $date, $years);

            return array_map(static fn(string $year): IndexedDate => new IndexedDate(1, 'JUN', 6, (int) $year, abs((int) $year), abs((int) $year) + 1, '@#DGREGORIAN@'), $years[0]);
        };
        (new RecordRows($this->database, 'pgv_'))->writeDates($tree, $id, $text, $read, static fn(string $tag): bool => in_array($tag, ['BAPM', '_MILI'], true));
    }

    /**
     * @return list<list<mixed>>
     */
    private function dates(string $columns = 'd_fact, d_year'): array
    {
        $statement = $this->database->query("SELECT $columns FROM pgv_dates ORDER BY d_fact, d_year");
        $found = [];
        foreach ($statement === false ? [] : $statement->fetchAll(PDO::FETCH_NUM) as $row) {
            $found[] = is_array($row) ? array_values($row) : [];
        }

        return $found;
    }

    public function testEachDatedFactIsARowWithEveryPartOfItsDate(): void
    {
        $this->write("0 @I1@ INDI\n1 NAME Made /Up/\n1 BIRT\n2 DATE 1890\n2 PLAC Madeupville\n1 DEAT\n2 PLAC Madeupville\n2 DATE 1950", 3, 'I7');

        self::assertSame(
            [[1, 'JUN', 6, 1890, 1890, 1891, 'BIRT', 'I7', 3, '@#DGREGORIAN@'], [1, 'JUN', 6, 1950, 1950, 1951, 'DEAT', 'I7', 3, '@#DGREGORIAN@']],
            $this->dates('d_day, d_month, d_mon, d_year, d_julianday1, d_julianday2, d_fact, d_gid, d_file, d_type'),
        );
        self::assertSame(['1890', '1950'], $this->asked);
    }

    public function testADateOfTwoIsTwoRows(): void
    {
        $this->write("0 @F1@ FAM\n1 MARR\n2 DATE FROM 1875 TO 1876");

        self::assertSame([['MARR', 1875], ['MARR', 1876]], $this->dates());
    }

    public function testAFactWithoutADateAndARecordWithoutAnyHaveNoRow(): void
    {
        $this->write("0 @I1@ INDI\n1 BIRT\n2 PLAC Madeupville\n1 DEAT Y");
        $this->write("0 @I2@ INDI\n1 NAME Made /Up/");

        self::assertSame([], $this->dates());
        self::assertSame([], $this->asked);
    }

    public function testOfTwoDatesUnderOneFactTheLastCounts(): void
    {
        // As PhpGedView: GEDCOM allows a fact one date, and of two the pattern finds the last.
        $this->write("0 @I1@ INDI\n1 BIRT\n2 DATE 1890\n2 DATE 1891");

        self::assertSame([['BIRT', 1891]], $this->dates());
    }

    public function testADateDeeperThanTheSecondLevelIsNoDateOfTheFact(): void
    {
        $this->write("0 @I1@ INDI\n1 BIRT\n2 SOUR @S1@\n3 DATA\n4 DATE 1999\n1 CHAN\n2 DATE 2020\n3 TIME 12:00");

        self::assertSame([['CHAN', 2020]], $this->dates());
    }

    public function testAnEventOrFactOfAKnownTypeIsKeptUnderThatName(): void
    {
        $this->write("0 @I1@ INDI\n1 EVEN\n2 TYPE BAPM\n2 DATE 1891\n1 FACT\n2 TYPE _MILI\n2 DATE 1910\n1 EVEN\n2 TYPE Moved\n2 DATE 1920\n1 RESI\n2 TYPE BAPM\n2 DATE 1930");

        self::assertSame([['BAPM', 1891], ['EVEN', 1920], ['RESI', 1930], ['_MILI', 1910]], $this->dates());
    }

    public function testADateThatDoesNotFitTheTableIsLeftOutWhole(): void
    {
        $this->write("0 @I1@ INDI\n1 BIRT\n2 DATE 20250612\n1 RESI\n2 DATE FROM 1900 TO 40000\n1 DEAT\n2 DATE 1950");

        self::assertSame([['DEAT', 1950]], $this->dates());
    }

    public function testADateOfAFactWhoseTagIsTooLongIsLeftOut(): void
    {
        $this->write("0 @I1@ INDI\n1 _ABCDEFGHIJKLMNOP\n2 DATE 1900\n1 _ABCDEFGHIJKLMN\n2 DATE 1901");

        self::assertSame([['_ABCDEFGHIJKLMN', 1901]], $this->dates());
    }

    public function testADateTheReaderCannotReadIsNoRow(): void
    {
        $this->write("0 @I1@ INDI\n1 BIRT\n2 DATE sometime in spring");

        self::assertSame([], $this->dates());
        self::assertSame(['sometime in spring'], $this->asked);
    }
}
