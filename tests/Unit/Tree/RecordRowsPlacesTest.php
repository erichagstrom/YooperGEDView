<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Tree;

use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Tree\IndexText;
use YooperGEDView\Tree\RecordRows;

/**
 * The places of a record. What is expected is what PhpGedView 4.3.0 writes, but for what does not fit the table
 * (decision 179).
 */
#[CoversClass(RecordRows::class)]
#[CoversClass(IndexText::class)]
final class RecordRowsPlacesTest extends TestCase
{
    private PDO $database;

    protected function setUp(): void
    {
        $this->database = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->database->exec(
            'CREATE TABLE pgv_places (p_id INTEGER NOT NULL PRIMARY KEY, p_place TEXT, p_level INTEGER, p_parent_id INTEGER, p_file INTEGER, p_std_soundex TEXT, p_dm_soundex TEXT)',
        );
        $this->database->exec('CREATE TABLE pgv_placelinks (pl_p_id INTEGER NOT NULL, pl_gid TEXT NOT NULL, pl_file INTEGER NOT NULL)');
    }

    /** Writes a record's places with two made-up ways to tell how a name sounds: its first letter, and its length. */
    private function write(string $text, string $id = 'I1', int $tree = 1): void
    {
        (new RecordRows($this->database, 'pgv_'))->writePlaces(
            $tree,
            $id,
            $text,
            static fn(string $name): string => substr($name, 0, 1),
            static fn(string $name): string => (string) strlen($name),
        );
    }

    /**
     * @return list<list<mixed>>
     */
    private function found(string $query): array
    {
        $statement = $this->database->query($query);
        $found = [];
        foreach ($statement === false ? [] : $statement->fetchAll(PDO::FETCH_NUM) as $row) {
            $found[] = is_array($row) ? array_values($row) : [];
        }

        return $found;
    }

    /**
     * @return list<list<mixed>>
     */
    private function places(): array
    {
        return $this->found('SELECT p_id, p_place, p_level, p_parent_id, p_file FROM pgv_places ORDER BY p_id');
    }

    /**
     * @return list<list<mixed>>
     */
    private function links(): array
    {
        return $this->found('SELECT pl_gid, pl_p_id, pl_file FROM pgv_placelinks ORDER BY pl_gid, pl_p_id');
    }

    public function testAPlaceIsItsPartsFromTheLargestEachUnderTheOneBefore(): void
    {
        $this->write("0 @I1@ INDI\n1 BIRT\n2 PLAC Calumet, Houghton, Michigan", 'I1', 3);

        self::assertSame([[1, 'Michigan', 0, 0, 3], [2, 'Houghton', 1, 1, 3], [3, 'Calumet', 2, 2, 3]], $this->places());
        self::assertSame([['I1', 1, 3], ['I1', 2, 3], ['I1', 3, 3]], $this->links());
    }

    public function testEachPartIsKeptWithHowItSounds(): void
    {
        $this->write("0 @I1@ INDI\n1 BIRT\n2 PLAC Calumet, Michigan");

        self::assertSame([['Michigan', 'M', '8'], ['Calumet', 'C', '7']], $this->found('SELECT p_place, p_std_soundex, p_dm_soundex FROM pgv_places ORDER BY p_id'));
    }

    public function testAPlaceNamedTwiceInARecordIsLinkedOnce(): void
    {
        $this->write("0 @I1@ INDI\n1 BIRT\n2 PLAC Calumet, Michigan\n1 DEAT\n2 PLAC Calumet, Michigan\n1 RESI\n2 PLAC Marquette, Michigan");

        self::assertSame([[1, 'Michigan', 0, 0, 1], [2, 'Calumet', 1, 1, 1], [3, 'Marquette', 1, 1, 1]], $this->places());
        self::assertSame([['I1', 1, 1], ['I1', 2, 1], ['I1', 3, 1]], $this->links());
    }

    public function testAnotherRecordSharesThePartsTheTreeHas(): void
    {
        $this->write("0 @I1@ INDI\n1 BIRT\n2 PLAC Calumet, Michigan");
        $this->write("0 @I2@ INDI\n1 BIRT\n2 PLAC Marquette, MICHIGAN", 'I2');

        self::assertSame([[1, 'Michigan', 0, 0, 1], [2, 'Calumet', 1, 1, 1], [3, 'Marquette', 1, 1, 1]], $this->places());
        self::assertSame([['I1', 1, 1], ['I1', 2, 1], ['I2', 1, 1], ['I2', 3, 1]], $this->links());
    }

    public function testAnotherTreeHasPlacesOfItsOwn(): void
    {
        $this->write("0 @I1@ INDI\n1 BIRT\n2 PLAC Michigan");
        $this->write("0 @I1@ INDI\n1 BIRT\n2 PLAC Michigan", 'I1', 2);

        self::assertSame([[1, 'Michigan', 0, 0, 1], [2, 'Michigan', 0, 0, 2]], $this->places());
    }

    public function testTheSameNameUnderAnotherParentIsAnotherPlace(): void
    {
        $this->write("0 @I1@ INDI\n1 BIRT\n2 PLAC Marquette, Michigan\n1 DEAT\n2 PLAC Marquette, Marquette, Michigan\n1 RESI\n2 PLAC Marquette");

        self::assertSame(
            [[1, 'Michigan', 0, 0, 1], [2, 'Marquette', 1, 1, 1], [3, 'Marquette', 2, 2, 1], [4, 'Marquette', 0, 0, 1]],
            $this->places(),
        );
    }

    public function testOnceAPartIsNewEverythingBelowItIsWrittenWithoutLooking(): void
    {
        // As PhpGedView: a row that stands under another parent by mistake is not found below a new part.
        $this->database->exec("INSERT INTO pgv_places VALUES (7, 'Calumet', 1, 8, 1, 'C', '7')");

        $this->write("0 @I1@ INDI\n1 BIRT\n2 PLAC Calumet, Michigan");

        self::assertSame([[7, 'Calumet', 1, 8, 1], [8, 'Michigan', 0, 0, 1], [9, 'Calumet', 1, 8, 1]], $this->places());
    }

    public function testANewPlaceTakesTheNumberAfterTheHighestOfAnyTree(): void
    {
        $this->database->exec("INSERT INTO pgv_places VALUES (41, 'Elsewhere', 0, 0, 2, 'E', '9')");

        $this->write("0 @I1@ INDI\n1 BIRT\n2 PLAC Michigan");

        self::assertSame([[41, 'Elsewhere', 0, 0, 2], [42, 'Michigan', 0, 0, 1]], $this->places());
    }

    public function testAPlaceOfTheFirstLevelIsNotAPlaceOfTheRecord(): void
    {
        $this->write("0 HEAD\n1 PLAC\n2 FORM City, County, State", 'HEAD');
        $this->write("0 @I1@ INDI\n1 PLAC Nowhere", 'I1');

        self::assertSame([], $this->places());
        self::assertSame([], $this->links());
    }

    public function testAPlaceBelowTheSecondLevelCounts(): void
    {
        $this->write("0 @I1@ INDI\n1 BIRT\n2 SOUR @S1@\n3 PLAC Michigan");

        self::assertSame([[1, 'Michigan', 0, 0, 1]], $this->places());
    }

    public function testSpacesAroundAPartAndSomeSignsInItAreNotKept(): void
    {
        $this->write("0 @I1@ INDI\n1 BIRT\n2 PLAC   <Calumet> ,  Mich\\\"igan  ");

        self::assertSame([[1, 'Michigan', 0, 0, 1], [2, 'Calumet', 1, 1, 1]], $this->places());
    }

    public function testAnEmptyPartIsAPlaceWithoutAName(): void
    {
        $this->write("0 @I1@ INDI\n1 BIRT\n2 PLAC Calumet,, Michigan");

        self::assertSame([[1, 'Michigan', 0, 0, 1], [2, '', 1, 1, 1], [3, 'Calumet', 2, 2, 1]], $this->places());
    }

    public function testAPartIsCutToWhatItsColumnHoldsAndFoundAgainByWhatWasKept(): void
    {
        $long = str_repeat('é', 160);

        $this->write("0 @I1@ INDI\n1 BIRT\n2 PLAC $long");
        $this->write("0 @I2@ INDI\n1 BIRT\n2 PLAC $long", 'I2');

        self::assertSame([[1, str_repeat('é', 150), 0, 0, 1]], $this->places());
        self::assertSame([['I1', 1, 1], ['I2', 1, 1]], $this->links());
    }

    public function testAPartIsLookedForAsAPatternSoAPercentSignFindsAnyName(): void
    {
        // As PhpGedView: the name is handed to LIKE as it is, and "%" in a place's name matches any.
        $this->write("0 @I1@ INDI\n1 BIRT\n2 PLAC Michigan");
        $this->write("0 @I2@ INDI\n1 BIRT\n2 PLAC Mich%", 'I2');

        self::assertSame([[1, 'Michigan', 0, 0, 1]], $this->places());
        self::assertSame([['I1', 1, 1], ['I2', 1, 1]], $this->links());
    }

    public function testARecordWithoutPlacesHasNoRow(): void
    {
        $this->write("0 @I1@ INDI\n1 NAME Made /Up/");

        self::assertSame([], $this->links());
    }
}
