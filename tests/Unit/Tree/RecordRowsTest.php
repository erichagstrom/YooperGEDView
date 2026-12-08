<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Tree;

use InvalidArgumentException;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Database\Transaction;
use YooperGEDView\Tree\RecordRows;

#[CoversClass(RecordRows::class)]
#[CoversClass(Transaction::class)]
final class RecordRowsTest extends TestCase
{
    /** Every table a record has rows in, with the column that holds the record's ID. */
    private const array TABLES = [
        'individuals' => 'i_id', 'families' => 'f_id', 'sources' => 's_id', 'media' => 'm_media', 'other' => 'o_id',
        'name' => 'n_id', 'dates' => 'd_gid', 'placelinks' => 'pl_gid', 'link' => 'l_from', 'remotelinks' => 'r_gid',
        'media_mapping' => 'mm_gid',
    ];

    private PDO $database;

    protected function setUp(): void
    {
        // The columns a delete asks about, named as app/includes/db_schema/db_schema_2_3.php names them.
        $this->database = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        foreach ([
            'individuals (i_id TEXT, i_file INTEGER)', 'families (f_id TEXT, f_file INTEGER)', 'sources (s_id TEXT, s_file INTEGER)',
            'media (m_media TEXT, m_gedfile INTEGER)', 'other (o_id TEXT, o_file INTEGER)', 'name (n_id TEXT, n_file INTEGER)',
            'dates (d_gid TEXT, d_file INTEGER)', 'places (p_id INTEGER, p_file INTEGER, p_place TEXT)',
            'placelinks (pl_p_id INTEGER, pl_gid TEXT, pl_file INTEGER)', 'link (l_from TEXT, l_to TEXT, l_file INTEGER)',
            'remotelinks (r_gid TEXT, r_file INTEGER)', 'media_mapping (mm_gid TEXT, mm_media TEXT, mm_gedfile INTEGER)',
        ] as $table) {
            $this->database->exec('CREATE TABLE pgv_' . $table);
        }
    }

    /** A record with a row of every kind, in a place of its own (1) and a place it shares (2). */
    private function record(string $id, int $tree, string $mainTable): void
    {
        $this->database->exec("INSERT INTO pgv_$mainTable VALUES ('$id', $tree)");
        foreach (['name', 'dates', 'remotelinks'] as $table) {
            $this->database->exec("INSERT INTO pgv_$table VALUES ('$id', $tree)");
        }
        $this->database->exec("INSERT INTO pgv_link VALUES ('$id', 'F9', $tree)");
        $this->database->exec("INSERT INTO pgv_media_mapping VALUES ('$id', 'M9', $tree)");
    }

    private function rows(string $table, string $where = '1 = 1'): int
    {
        $found = $this->database->query("SELECT COUNT(*) FROM pgv_$table WHERE $where");

        return $found === false ? -1 : (int) $found->fetchColumn();
    }

    /** How many rows are kept for a record of a tree, in all tables. */
    private function rowsOf(string $id, int $tree): int
    {
        $treeColumns = ['individuals' => 'i_file', 'families' => 'f_file', 'sources' => 's_file', 'media' => 'm_gedfile', 'other' => 'o_file',
            'name' => 'n_file', 'dates' => 'd_file', 'placelinks' => 'pl_file', 'link' => 'l_file', 'remotelinks' => 'r_file', 'media_mapping' => 'mm_gedfile'];
        $rows = 0;
        foreach (self::TABLES as $table => $column) {
            $rows += $this->rows($table, "$column = '$id' AND {$treeColumns[$table]} = $tree");
        }

        return $rows;
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function kinds(): array
    {
        return [
            'a person' => ['INDI', 'individuals'],
            'a family' => ['FAM', 'families'],
            'a source' => ['SOUR', 'sources'],
            'a media object' => ['OBJE', 'media'],
            'a note' => ['NOTE', 'other'],
            'a repository' => ['REPO', 'other'],
            'a kind of its own' => ['_XYZ', 'other'],
        ];
    }

    #[DataProvider('kinds')]
    public function testEveryRowOfTheRecordGoes(string $type, string $mainTable): void
    {
        $this->record('X1', 1, $mainTable);
        self::assertSame(6, $this->rowsOf('X1', 1));

        (new RecordRows($this->database, 'pgv_'))->delete(1, 'X1', $type);

        self::assertSame(0, $this->rowsOf('X1', 1));
    }

    public function testOtherRecordsAndOtherTreesKeepTheirRows(): void
    {
        $this->record('I1', 1, 'individuals');
        $this->record('I2', 1, 'individuals');
        $this->record('I1', 2, 'individuals');

        (new RecordRows($this->database, 'pgv_'))->delete(1, 'I1', 'INDI');

        self::assertSame(0, $this->rowsOf('I1', 1));
        self::assertSame(6, $this->rowsOf('I2', 1));
        self::assertSame(6, $this->rowsOf('I1', 2));
    }

    public function testLinksThatPointAtTheRecordStay(): void
    {
        $this->record('I1', 1, 'individuals');
        $this->database->exec("INSERT INTO pgv_link VALUES ('F1', 'I1', 1)");
        $this->database->exec("INSERT INTO pgv_media_mapping VALUES ('I2', 'I1', 1)");

        (new RecordRows($this->database, 'pgv_'))->delete(1, 'I1', 'INDI');

        self::assertSame(1, $this->rows('link', "l_to = 'I1'"));
        self::assertSame(1, $this->rows('media_mapping', "mm_media = 'I1'"));
    }

    public function testARecordOfAnotherKindKeepsItsMainRow(): void
    {
        // What the kind says decides which table is asked: the rows that go by ID alone go all the same.
        $this->record('S1', 1, 'sources');

        (new RecordRows($this->database, 'pgv_'))->delete(1, 'S1', 'INDI');

        self::assertSame(1, $this->rows('sources'));
        self::assertSame(1, $this->rowsOf('S1', 1));
    }

    public function testAPlaceGoesWhenNoRecordIsLinkedToItAnyMore(): void
    {
        $this->database->exec("INSERT INTO pgv_places VALUES (1, 1, 'Madeupville'), (2, 1, 'Sharedtown'), (1, 2, 'Madeupville')");
        $this->database->exec("INSERT INTO pgv_placelinks VALUES (1, 'I1', 1), (2, 'I1', 1), (2, 'I2', 1), (1, 'I1', 2)");

        (new RecordRows($this->database, 'pgv_'))->delete(1, 'I1', 'INDI');

        self::assertSame(0, $this->rows('places', 'p_id = 1 AND p_file = 1'));
        self::assertSame(1, $this->rows('places', 'p_id = 2 AND p_file = 1'));
        self::assertSame(1, $this->rows('places', 'p_id = 1 AND p_file = 2'));
        self::assertSame(1, $this->rows('placelinks', "pl_gid = 'I2'"));
        self::assertSame(1, $this->rows('placelinks', "pl_gid = 'I1' AND pl_file = 2"));
    }

    public function testARecordLinkedTwiceToAPlaceTakesItAwayOnce(): void
    {
        $this->database->exec("INSERT INTO pgv_places VALUES (1, 1, 'Madeupville')");
        $this->database->exec("INSERT INTO pgv_placelinks VALUES (1, 'I1', 1), (1, 'I1', 1)");

        (new RecordRows($this->database, 'pgv_'))->delete(1, 'I1', 'INDI');

        self::assertSame(0, $this->rows('places'));
        self::assertSame(0, $this->rows('placelinks'));
    }

    public function testARecordWithNoRowsIsNoError(): void
    {
        (new RecordRows($this->database, 'pgv_'))->delete(1, 'I404', 'INDI');

        self::assertSame(0, $this->rowsOf('I404', 1));
    }

    public function testADeleteThatFailsLeavesEveryRow(): void
    {
        $this->record('I1', 1, 'individuals');
        $this->database->exec("CREATE TRIGGER refuse BEFORE DELETE ON pgv_individuals BEGIN SELECT RAISE(ABORT, 'refused'); END");

        try {
            (new RecordRows($this->database, 'pgv_'))->delete(1, 'I1', 'INDI');
            self::fail('The delete went through.');
        } catch (PDOException $problem) {
            self::assertStringContainsString('refused', $problem->getMessage());
        }

        self::assertSame(6, $this->rowsOf('I1', 1));
        self::assertFalse($this->database->inTransaction());
    }

    public function testInsideAnOpenTransactionTheCallerDecides(): void
    {
        $this->record('I1', 1, 'individuals');
        $this->database->beginTransaction();

        (new RecordRows($this->database, 'pgv_'))->delete(1, 'I1', 'INDI');

        self::assertTrue($this->database->inTransaction());
        $this->database->rollBack();
        self::assertSame(6, $this->rowsOf('I1', 1));
    }

    public function testATablePrefixThatIsNotANameIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new RecordRows($this->database, 'pgv_; DROP TABLE x');
    }
}
