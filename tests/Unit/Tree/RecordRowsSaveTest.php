<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Tree;

use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use YooperGEDView\Tree\NotARecord;
use YooperGEDView\Tree\RecordRows;

/**
 * Saving a record and taking one out of a tree: the one way in for a record that changes.
 */
#[CoversClass(RecordRows::class)]
#[CoversClass(NotARecord::class)]
final class RecordRowsSaveTest extends TestCase
{
    private PDO $database;

    private RecordRows $rows;

    protected function setUp(): void
    {
        // The columns a save asks about, named as app/includes/db_schema/db_schema_2_3.php names them.
        $this->database = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        foreach ([
            'individuals (i_id TEXT, i_file INTEGER)', 'families (f_id TEXT, f_file INTEGER)', 'sources (s_id TEXT, s_file INTEGER)',
            'media (m_media TEXT, m_gedfile INTEGER)', 'other (o_id TEXT, o_file INTEGER, o_type TEXT, o_gedcom TEXT)', 'name (n_id TEXT, n_file INTEGER)',
            'dates (d_gid TEXT, d_file INTEGER)', 'places (p_id INTEGER, p_file INTEGER, p_place TEXT)',
            'placelinks (pl_p_id INTEGER, pl_gid TEXT, pl_file INTEGER)', 'link (l_from TEXT, l_to TEXT, l_file INTEGER)',
            'remotelinks (r_gid TEXT, r_file INTEGER)', 'media_mapping (mm_gid TEXT, mm_media TEXT, mm_gedfile INTEGER)',
        ] as $table) {
            $this->database->exec('CREATE TABLE pgv_' . $table);
        }
        $this->rows = new RecordRows($this->database, 'pgv_');
    }

    /** A person with a name row, in a tree. */
    private function person(string $id, int $tree): void
    {
        $this->database->exec("INSERT INTO pgv_individuals VALUES ('$id', $tree)");
        $this->database->exec("INSERT INTO pgv_name VALUES ('$id', $tree)");
    }

    private function rowsIn(string $table): int
    {
        $found = $this->database->query("SELECT COUNT(*) FROM pgv_$table");

        return $found === false ? -1 : (int) $found->fetchColumn();
    }

    public function testASaveTakesTheOldRowsAwayAndThenHasTheNewOnesWritten(): void
    {
        $this->person('I1', 1);
        $seen = [];

        $this->rows->save(1, "0 @I1@ INDI\n1 NAME Made /Up/", function (string $id, string $type) use (&$seen): void {
            $seen = [$id, $type, $this->rowsIn('individuals'), $this->rowsIn('name')];
            $this->database->exec("INSERT INTO pgv_individuals VALUES ('I1', 1)");
        });

        self::assertSame(['I1', 'INDI', 0, 0], $seen);
        self::assertSame(1, $this->rowsIn('individuals'));
    }

    public function testASaveLeavesTheRecordsOfAnotherTreeAlone(): void
    {
        $this->person('I1', 1);
        $this->person('I1', 2);

        $this->rows->save(1, '0 @I1@ INDI', static function (): void {});

        self::assertSame(1, $this->rowsIn('individuals'));
        self::assertSame(1, $this->rowsIn('name'));
    }

    public function testWhenTheWritingFailsTheOldRowsAreStillThere(): void
    {
        $this->person('I1', 1);

        try {
            $this->rows->save(1, '0 @I1@ INDI', function (): void {
                $this->database->exec("INSERT INTO pgv_dates VALUES ('I1', 1)");

                throw new RuntimeException('made to fail');
            });
            self::fail('The failure was not passed on.');
        } catch (RuntimeException $problem) {
            self::assertSame('made to fail', $problem->getMessage());
        }

        self::assertSame(1, $this->rowsIn('individuals'));
        self::assertSame(1, $this->rowsIn('name'));
        self::assertSame(0, $this->rowsIn('dates'));
        self::assertFalse($this->database->inTransaction());
    }

    public function testASaveInsideALargerPieceOfWorkIsUndoneWithIt(): void
    {
        $this->person('I1', 1);

        $this->database->beginTransaction();
        $this->rows->save(1, '0 @I1@ INDI', static function (): void {});
        self::assertTrue($this->database->inTransaction());
        $this->database->rollBack();

        self::assertSame(1, $this->rowsIn('individuals'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function textsThatAreNoRecord(): array
    {
        return [
            'nothing' => [''],
            'a line of a record' => ['1 NAME Made /Up/'],
            'the head of a file, which has no ID' => ["0 HEAD\n1 SOUR Made-up"],
            'an ID with no tag' => ['0 @I1@'],
            'a tag in small letters' => ['0 @I1@ indi'],
            'a record after an empty line' => ["\n0 @I1@ INDI"],
        ];
    }

    #[DataProvider('textsThatAreNoRecord')]
    public function testATextThatIsNoRecordIsRefusedBeforeAnythingIsTakenAway(string $text): void
    {
        $this->person('I1', 1);
        $written = false;

        try {
            $this->rows->save(1, $text, static function () use (&$written): void {
                $written = true;
            });
            self::fail('The text was taken for a record.');
        } catch (NotARecord) {
            self::assertFalse($written);
            self::assertSame(1, $this->rowsIn('individuals'));
        }
    }

    public function testTakingARecordOutTakesItsRowsByTheKindItsTextSays(): void
    {
        $this->person('I1', 1);
        $this->database->exec("INSERT INTO pgv_other VALUES ('N1', 1, 'NOTE', '0 @N1@ NOTE')");

        $this->rows->remove(1, '0 @N1@ NOTE A note of its own');

        self::assertSame(0, $this->rowsIn('other'));
        self::assertSame(1, $this->rowsIn('individuals'));
    }

    public function testTakingOutATextThatIsNoRecordIsRefused(): void
    {
        $this->person('I1', 1);

        $this->expectException(NotARecord::class);
        $this->rows->remove(1, 'I1');
    }
}
