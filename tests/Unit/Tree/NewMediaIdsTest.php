<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Unit\Tree;

use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Tree\NewMediaIds;

#[CoversClass(NewMediaIds::class)]
final class NewMediaIdsTest extends TestCase
{
    public const array TABLES = [
        'families (f_id TEXT NOT NULL, f_file INTEGER NOT NULL, f_gedcom TEXT)',
        'individuals (i_id TEXT NOT NULL, i_file INTEGER NOT NULL, i_gedcom TEXT)',
        'media (m_id INTEGER NOT NULL PRIMARY KEY, m_media TEXT, m_gedfile INTEGER, m_gedrec TEXT)',
        'other (o_id TEXT NOT NULL, o_file INTEGER NOT NULL, o_gedcom TEXT)',
        'sources (s_id TEXT NOT NULL, s_file INTEGER NOT NULL, s_gedcom TEXT)',
        'nextid (ni_id INTEGER NOT NULL, ni_type TEXT NOT NULL, ni_gedfile INTEGER NOT NULL)',
    ];

    private PDO $database;

    protected function setUp(): void
    {
        $this->database = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        foreach (self::TABLES as $table) {
            $this->database->exec('CREATE TABLE pgv_' . $table);
        }
    }

    /**
     * @param list<string> $waiting
     */
    private function ids(?int $running, array $waiting = [], string $prefix = 'M'): NewMediaIds
    {
        return new NewMediaIds($this->database, 'pgv_', 1, $prefix, $running, static fn(string $id): bool => in_array($id, $waiting, true));
    }

    /**
     * @return list<string>
     */
    private function kept(): array
    {
        $statement = $this->database->query('SELECT ni_id, ni_type, ni_gedfile FROM pgv_nextid ORDER BY ni_gedfile, ni_type');
        self::assertNotFalse($statement);
        $kept = [];
        foreach ($statement->fetchAll(PDO::FETCH_NUM) as $row) {
            self::assertIsArray($row);
            $kept[] = implode(' ', array_map(static fn(mixed $value): string => is_scalar($value) ? (string) $value : '?', $row));
        }

        return $kept;
    }

    public function testAnImportCountsOnItsOwn(): void
    {
        $this->database->exec("INSERT INTO pgv_nextid VALUES (40, 'OBJE', 1)");
        $ids = $this->ids(5);

        self::assertSame('M5', $ids->next());
        self::assertSame('M6', $ids->next());
        self::assertSame(7, $ids->running());
        self::assertSame(['40 OBJE 1'], $this->kept());
    }

    public function testAnIdThatARecordOfTheTreeHasIsPassedOver(): void
    {
        $this->database->exec("INSERT INTO pgv_individuals VALUES ('M5', 1, '0 @M5@ INDI')");
        $this->database->exec("INSERT INTO pgv_families VALUES ('M6', 1, '0 @M6@ FAM')");
        $this->database->exec("INSERT INTO pgv_sources VALUES ('M7', 1, '0 @M7@ SOUR')");
        $this->database->exec("INSERT INTO pgv_media (m_media, m_gedfile, m_gedrec) VALUES ('M8', 1, '0 @M8@ OBJE')");
        $this->database->exec("INSERT INTO pgv_other VALUES ('M9', 1, '0 @M9@ NOTE')");
        $ids = $this->ids(5);

        self::assertSame('M10', $ids->next());
        // As PhpGedView: the count goes on by one, not past what was passed over; the next one looks again.
        self::assertSame(6, $ids->running());
        self::assertSame('M11', $this->ids(6, ['M10'])->next());
    }

    public function testARecordOfAnotherTreeOrOneWithoutTextIsNoRecord(): void
    {
        $this->database->exec("INSERT INTO pgv_media (m_media, m_gedfile, m_gedrec) VALUES ('M5', 2, '0 @M5@ OBJE')");
        $this->database->exec("INSERT INTO pgv_other VALUES ('M5', 1, '')");

        self::assertSame('M5', $this->ids(5)->next());
    }

    public function testAnIdIsTakenWhateverItsCapitals(): void
    {
        $this->database->exec("INSERT INTO pgv_media (m_media, m_gedfile, m_gedrec) VALUES ('m5', 1, '0 @m5@ OBJE')");

        self::assertSame('M6', $this->ids(5)->next());
    }

    public function testAnIdThatWaitsToBeAcceptedIsPassedOver(): void
    {
        self::assertSame('M7', $this->ids(5, ['M5', 'M6'])->next());
    }

    public function testTheTreeKeepsTheCountOtherwise(): void
    {
        $this->database->exec("INSERT INTO pgv_nextid VALUES (7, 'OBJE', 1)");
        $this->database->exec("INSERT INTO pgv_nextid VALUES (90, 'INDI', 1)");
        $this->database->exec("INSERT INTO pgv_nextid VALUES (30, 'OBJE', 2)");
        $this->database->exec("INSERT INTO pgv_media (m_media, m_gedfile, m_gedrec) VALUES ('M8', 1, '0 @M8@ OBJE')");
        $ids = $this->ids(null);

        self::assertSame('M7', $ids->next());
        self::assertSame(['90 INDI 1', '8 OBJE 1', '30 OBJE 2'], $this->kept());
        self::assertSame('M9', $ids->next());
        self::assertSame(['90 INDI 1', '10 OBJE 1', '30 OBJE 2'], $this->kept());
        self::assertNull($ids->running());
    }

    public function testATreeThatKeepsNoCountStartsOne(): void
    {
        $this->database->exec("INSERT INTO pgv_media (m_media, m_gedfile, m_gedrec) VALUES ('M1', 1, '0 @M1@ OBJE')");
        $ids = $this->ids(null);

        self::assertSame('M2', $ids->next());
        self::assertSame(['3 OBJE 1'], $this->kept());
        self::assertSame('M3', $ids->next());
    }

    public function testACountOutOfRangeStartsAgainAtOne(): void
    {
        self::assertSame('M1', $this->ids(2147483647)->next());
        self::assertSame('M2147483646', $this->ids(2147483646)->next());
        self::assertSame('M1', $this->ids(0)->next());
        self::assertSame('M1', $this->ids(-3)->next());

        $this->database->exec("INSERT INTO pgv_nextid VALUES (0, 'OBJE', 1)");
        self::assertSame('M1', $this->ids(null)->next());
        self::assertSame(['2 OBJE 1'], $this->kept());
    }

    public function testTheIdStartsAsTheTreeSays(): void
    {
        self::assertSame('PIC5', $this->ids(5, [], 'PIC')->next());
        self::assertSame('5', $this->ids(5, [], '')->next());
    }

    public function testATablePrefixIsOnlyLettersDigitsAndUnderscores(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new NewMediaIds($this->database, 'pgv_; DROP TABLE x', 1, 'M', null, static fn(string $id): bool => false);
    }
}
