<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Tree;

use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Tree\IndexText;
use YooperGEDView\Tree\PictureReading;
use YooperGEDView\Tree\PicturesWritten;
use YooperGEDView\Tree\RecordPictures;
use YooperGEDView\Tree\RecordRows;

/**
 * A record's picture lines. What is expected is what PhpGedView 4.3.0 keeps, where it is odd too: the old
 * and the new code were run side by side on made-up records and wrote the same rows (decision 241).
 */
#[CoversClass(RecordPictures::class)]
#[CoversClass(PicturesWritten::class)]
#[CoversClass(RecordRows::class)]
#[CoversClass(IndexText::class)]
final class RecordPicturesTest extends TestCase
{
    private PDO $database;

    private RecordPictures $pictures;

    private PictureReading $reading;

    protected function setUp(): void
    {
        // The columns of app/includes/db_schema/db_schema_2_3.php that a write meets.
        $this->database = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->database->exec('CREATE TABLE pgv_media (m_id INTEGER NOT NULL PRIMARY KEY, m_media TEXT, m_ext TEXT, m_titl TEXT, m_file TEXT, m_gedfile INTEGER, m_gedrec TEXT)');
        $this->database->exec('CREATE TABLE pgv_media_mapping (mm_id INTEGER NOT NULL PRIMARY KEY, mm_media TEXT NOT NULL, mm_gid TEXT NOT NULL, mm_order INTEGER NOT NULL, mm_gedfile INTEGER, mm_gedrec TEXT)');
        $this->pictures = new RecordPictures($this->database, 'pgv_');

        // Reads a file and a title from the first line that has one, gives out X1, X2, ... and keeps for a
        // record the line that points at the picture and the picture's notes.
        $this->reading = new class implements PictureReading {
            private int $given = 0;

            public function describe(string $text): array
            {
                $file = preg_match('/^\d FILE ?(.*)$/m', $text, $match) === 1 ? $match[1] : null;
                $title = preg_match('/^\d TITL (.*)$/m', $text, $match) === 1 ? $match[1] : (string) $file;

                return ['title' => $title, 'file' => $file, 'ending' => $file === null ? '' : strtoupper(pathinfo($file, PATHINFO_EXTENSION))];
            }

            public function newId(): string
            {
                return 'X' . ++$this->given;
            }

            public function linkLines(string $lines, int $level, string $id): string
            {
                $kept = $level . ' OBJE @' . $id . "@\n";
                foreach (explode("\n", $lines) as $line) {
                    if (str_starts_with($line, ($level + 1) . ' NOTE')) {
                        $kept .= $line . "\n";
                    }
                }

                return $kept;
            }
        };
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
     * @return list<list<mixed>> the media objects kept: ID, title, file
     */
    private function media(): array
    {
        return $this->found('SELECT m_media, m_titl, m_file FROM pgv_media ORDER BY m_id');
    }

    /**
     * @return list<list<mixed>> what each record shows: the media object, the record, the order, the lines
     */
    private function shown(): array
    {
        return $this->found('SELECT mm_media, mm_gid, mm_order, mm_gedrec FROM pgv_media_mapping ORDER BY mm_id');
    }

    public function testAMediaObjectIsKeptWithWhatItsTextSays(): void
    {
        $text = "0 @M1@ OBJE\n1 FILE made-up/house.jpg\n1 TITL The house";

        $written = $this->pictures->write(3, 'M1', $text, $this->reading);

        self::assertSame($text, $written->text);
        self::assertSame([], $written->made);
        self::assertSame(
            [[1, 'M1', 'JPG', 'The house', 'made-up/house.jpg', 3, $text]],
            $this->found('SELECT m_id, m_media, m_ext, m_titl, m_file, m_gedfile, m_gedrec FROM pgv_media'),
        );
        self::assertSame([], $this->shown());
    }

    public function testAMediaObjectWithTheFileAndTitleOfAnotherIsKeptAllTheSame(): void
    {
        // PhpGedView left the second out, and the records that showed it pointed at nothing (decision 243).
        $this->pictures->write(1, 'M1', "0 @M1@ OBJE\n1 FILE made-up/house.jpg\n1 TITL The house", $this->reading);
        $text = "0 @M2@ OBJE\n1 FILE made-up/house.jpg\n1 TITL The house";

        $written = $this->pictures->write(1, 'M2', $text, $this->reading);

        self::assertSame($text, $written->text);
        self::assertSame([['M1', 'The house', 'made-up/house.jpg'], ['M2', 'The house', 'made-up/house.jpg']], $this->media());
    }

    public function testAMediaObjectTheTreeHasAlreadyIsKeptAndItsRowIsNotWrittenTwice(): void
    {
        // As after an import that keeps the tree's media: the row is there before the record comes.
        $text = "0 @M1@ OBJE\n1 FILE made-up/house.jpg\n1 TITL The house";
        $this->pictures->write(1, 'M1', $text, $this->reading);

        $written = $this->pictures->write(1, 'M1', $text, $this->reading);

        self::assertSame($text, $written->text);
        self::assertCount(1, $this->media());
    }

    public function testTheSameFileAndTitleInAnotherTreeIsAnotherMediaObject(): void
    {
        $this->pictures->write(1, 'M1', "0 @M1@ OBJE\n1 FILE made-up/house.jpg", $this->reading);

        $written = $this->pictures->write(2, 'M1', "0 @M1@ OBJE\n1 FILE made-up/house.jpg", $this->reading);

        self::assertNotSame('', $written->text);
        self::assertCount(2, $this->media());
    }

    public function testTheSameFileWithAnotherTitleIsAnotherMediaObject(): void
    {
        $this->pictures->write(1, 'M1', "0 @M1@ OBJE\n1 FILE made-up/house.jpg\n1 TITL The house", $this->reading);
        $this->pictures->write(1, 'M2', "0 @M2@ OBJE\n1 FILE made-up/house.jpg\n1 TITL The barn", $this->reading);

        self::assertCount(2, $this->media());
    }

    public function testASignInATitleStandsForItself(): void
    {
        // PhpGedView compared titles as patterns: "%" was any text and "_" any letter (decision 246).
        $this->pictures->write(1, 'M1', "0 @M1@ OBJE\n1 FILE made-up/house.jpg\n1 TITL 100 percent madeXup", $this->reading);

        $written = $this->pictures->write(1, 'I1', "0 @I1@ INDI\n1 OBJE\n2 FILE made-up/house.jpg\n2 TITL 100% made_up", $this->reading);

        self::assertSame("0 @I1@ INDI\n1 OBJE @X1@", $written->text);
        self::assertCount(1, $written->made);

        $again = $this->pictures->write(1, 'I2', "0 @I2@ INDI\n1 OBJE\n2 FILE made-up/house.jpg\n2 TITL 100% made_up", $this->reading);
        self::assertSame("0 @I2@ INDI\n1 OBJE @X1@", $again->text);
    }

    public function testATitleWithTheSignThatGuardsTheOthersIsComparedAsItIs(): void
    {
        $this->pictures->write(1, 'M1', "0 @M1@ OBJE\n1 FILE made-up/house.jpg\n1 TITL Front|back", $this->reading);

        $written = $this->pictures->write(1, 'I1', "0 @I1@ INDI\n1 OBJE\n2 FILE made-up/house.jpg\n2 TITL Front|back", $this->reading);

        self::assertSame("0 @I1@ INDI\n1 OBJE @M1@", $written->text);
    }

    public function testCapitalsAndSmallLettersAreTheSameInATitle(): void
    {
        $this->pictures->write(1, 'M1', "0 @M1@ OBJE\n1 FILE made-up/house.jpg\n1 TITL The house", $this->reading);

        $written = $this->pictures->write(1, 'I1', "0 @I1@ INDI\n1 OBJE\n2 FILE made-up/house.jpg\n2 TITL the HOUSE", $this->reading);

        self::assertSame("0 @I1@ INDI\n1 OBJE @M1@", $written->text);
    }

    public function testAMediaObjectThatNamesNoFileIsKeptOnceForItsId(): void
    {
        $this->pictures->write(1, 'M1', '0 @M1@ OBJE', $this->reading);
        $this->pictures->write(1, 'M2', '0 @M2@ OBJE', $this->reading);
        $this->pictures->write(1, 'M2', '0 @M2@ OBJE', $this->reading);

        self::assertSame([['M1', '', ''], ['M2', '', '']], $this->media());
    }

    public function testAPictureInsideARecordThatNamesNoFileStaysAsItIs(): void
    {
        // PhpGedView made an empty media object of it (decision 246).
        $text = "0 @I1@ INDI\n1 OBJE\n2 TITL Nothing to show\n1 OBJE\n1 OBJE @M1@\n1 SEX F";

        $written = $this->pictures->write(1, 'I1', $text, $this->reading);

        self::assertSame($text, $written->text);
        self::assertSame([], $written->made);
        self::assertSame([], $this->media());
        // The one picture there is to show is the first.
        self::assertSame([['M1', 'I1', 1, "1 OBJE @M1@\n"]], $this->shown());
    }

    public function testARecordWithNoPictureIsKeptAsItIsButForSpaceAroundIt(): void
    {
        $written = $this->pictures->write(1, 'I1', "0 @I1@ INDI\n1 NAME Made /Up/\n", $this->reading);

        self::assertSame("0 @I1@ INDI\n1 NAME Made /Up/", $written->text);
        self::assertSame([], $this->shown());
    }

    public function testALineThatPointsAtAMediaObjectIsKeptAndNotedInItsOrder(): void
    {
        $text = "0 @I1@ INDI\n1 OBJE @M1@\n1 NAME Made /Up/\n1 BIRT\n2 OBJE @M2@\n3 _PRIM N\n2 DATE 3 MAR 1901";

        $written = $this->pictures->write(4, 'I1', $text, $this->reading);

        // The lines of a picture are put back where the picture ends.
        self::assertSame("0 @I1@ INDI\n1 OBJE @M1@\n1 NAME Made /Up/\n1 BIRT\n2 OBJE @M2@\n3 _PRIM N\n2 DATE 3 MAR 1901", $written->text);
        self::assertSame([['M1', 'I1', 1, "1 OBJE @M1@\n"], ['M2', 'I1', 2, "2 OBJE @M2@\n3 _PRIM N\n"]], $this->shown());
        self::assertSame([[4], [4]], $this->found('SELECT mm_gedfile FROM pgv_media_mapping'));
        self::assertSame([], $this->media());
    }

    public function testAPictureWrittenInsideARecordIsGivenARecordOfItsOwn(): void
    {
        $text = "0 @I1@ INDI\n1 NAME Made /Up/\n1 OBJE\n2 FILE made-up/house.jpg\n2 TITL The house\n2 NOTE In summer\n1 SEX F";

        $written = $this->pictures->write(1, 'I1', $text, $this->reading);

        self::assertSame("0 @I1@ INDI\n1 NAME Made /Up/\n1 OBJE @X1@\n2 NOTE In summer\n1 SEX F", $written->text);
        self::assertSame(["0 @X1@ OBJE\n1 FILE made-up/house.jpg\n1 TITL The house\n1 NOTE In summer\n"], $written->made);
        self::assertSame(
            [['X1', 'JPG', 'The house', 'made-up/house.jpg', $written->made[0]]],
            $this->found('SELECT m_media, m_ext, m_titl, m_file, m_gedrec FROM pgv_media'),
        );
        self::assertSame([['X1', 'I1', 1, "1 OBJE @X1@\n2 NOTE In summer\n"]], $this->shown());
    }

    public function testAPictureBelowAFactIsMovedUpToStartItsOwnRecord(): void
    {
        $text = "0 @I1@ INDI\n1 EVEN\n2 OBJE\n3 FILE made-up/house.jpg\n4 FORM jpeg\n2 DATE 3 MAR 1901";

        $written = $this->pictures->write(1, 'I1', $text, $this->reading);

        self::assertSame("0 @I1@ INDI\n1 EVEN\n2 OBJE @X1@\n2 DATE 3 MAR 1901", $written->text);
        self::assertSame(["0 @X1@ OBJE\n1 FILE made-up/house.jpg\n2 FORM jpeg\n"], $written->made);
    }

    public function testAPictureAtTheEndOfARecordIsHandledToo(): void
    {
        $written = $this->pictures->write(1, 'I1', "0 @I1@ INDI\n1 OBJE\n2 FILE made-up/house.jpg", $this->reading);

        self::assertSame("0 @I1@ INDI\n1 OBJE @X1@", $written->text);
        self::assertSame([['X1', 'made-up/house.jpg', 'made-up/house.jpg']], $this->media());
    }

    public function testAPictureTheTreeHasAlreadyIsShownAndNotKeptTwice(): void
    {
        $this->pictures->write(1, 'M1', "0 @M1@ OBJE\n1 FILE made-up/house.jpg\n1 TITL The house", $this->reading);

        $written = $this->pictures->write(1, 'I1', "0 @I1@ INDI\n1 OBJE\n2 FILE made-up/house.jpg\n2 TITL The house\n2 NOTE Again", $this->reading);

        self::assertSame("0 @I1@ INDI\n1 OBJE @M1@\n2 NOTE Again", $written->text);
        self::assertSame([], $written->made);
        self::assertCount(1, $this->media());
        self::assertSame([['M1', 'I1', 1, "1 OBJE @M1@\n2 NOTE Again\n"]], $this->shown());
    }

    public function testTwoPicturesInOneRecordThatAreTheSameShareOneRecord(): void
    {
        $written = $this->pictures->write(1, 'I1', "0 @I1@ INDI\n1 OBJE\n2 FILE made-up/house.jpg\n1 OBJE\n2 FILE made-up/house.jpg", $this->reading);

        // An ID is used up for the second all the same.
        self::assertSame("0 @I1@ INDI\n1 OBJE @X1@\n1 OBJE @X1@", $written->text);
        self::assertCount(1, $written->made);
        self::assertSame([['X1', 'I1', 1, "1 OBJE @X1@\n"], ['X1', 'I1', 2, "1 OBJE @X1@\n"]], $this->shown());
        $next = $this->pictures->write(1, 'I2', "0 @I2@ INDI\n1 OBJE\n2 FILE made-up/barn.jpg", $this->reading);
        self::assertSame("0 @I2@ INDI\n1 OBJE @X3@", $next->text);
    }

    public function testAPictureLineInsideAPictureIsOneOfItsLines(): void
    {
        // PhpGedView started a new picture there and lost the outer one's file (decision 246).
        $written = $this->pictures->write(1, 'I1', "0 @I1@ INDI\n1 OBJE\n2 FILE made-up/outer.jpg\n2 OBJE\n3 FILE made-up/inner.jpg\n1 SEX F", $this->reading);

        self::assertSame("0 @I1@ INDI\n1 OBJE @X1@\n1 SEX F", $written->text);
        self::assertSame(["0 @X1@ OBJE\n1 FILE made-up/outer.jpg\n1 OBJE\n2 FILE made-up/inner.jpg\n"], $written->made);
        self::assertSame([['X1', 'made-up/outer.jpg', 'made-up/outer.jpg']], $this->media());
    }

    public function testAPictureAfterAPictureOfTheSameLevelIsAnotherPicture(): void
    {
        $written = $this->pictures->write(1, 'I1', "0 @I1@ INDI\n1 OBJE\n2 FILE made-up/a.jpg\n1 OBJE\n2 FILE made-up/b.jpg", $this->reading);

        self::assertSame("0 @I1@ INDI\n1 OBJE @X1@\n1 OBJE @X2@", $written->text);
        self::assertSame([['X1', 'I1', 1, "1 OBJE @X1@\n"], ['X2', 'I1', 2, "1 OBJE @X2@\n"]], $this->shown());
    }

    public function testALineThatOnlyMentionsAPictureIsNoPicture(): void
    {
        // PhpGedView took a digit, a space and OBJE anywhere in a line for the start of a picture, and made a
        // media object of the note (decision 244).
        $text = "0 @I1@ INDI\n1 NOTE see 1 OBJE in the box\n2 CONT and 2 OBJE more\n1 SEX F";

        $written = $this->pictures->write(1, 'I1', $text, $this->reading);

        self::assertSame($text, $written->text);
        self::assertSame([], $written->made);
        self::assertSame([], $this->media());
        self::assertSame([], $this->shown());
    }

    public function testATagThatOnlyStartsLikeAPictureIsNoPicture(): void
    {
        $text = "0 @I1@ INDI\n1 OBJECT made-up\n1 _OBJE made-up";

        self::assertSame($text, $this->pictures->write(1, 'I1', $text, $this->reading)->text);
        self::assertSame([], $this->shown());
    }

    public function testARecordThatMentionsAMediaObjectsFirstLineIsNoMediaObject(): void
    {
        $text = "0 @I1@ INDI\n1 NOTE its record starts 0 @M1@ OBJE";

        $written = $this->pictures->write(1, 'I1', $text, $this->reading);

        self::assertSame($text, $written->text);
        self::assertSame([], $this->media());
    }

    public function testWhatAPictureSaysOfItselfMayMentionAPicture(): void
    {
        $text = "0 @I1@ INDI\n1 OBJE\n2 FILE made-up/house.jpg\n2 TITL My OBJE of the house\n2 NOTE like OBJE @M9@";

        $written = $this->pictures->write(1, 'I1', $text, $this->reading);

        // The picture gets a record of its own, is not taken to point at M9, and its title is left alone.
        self::assertSame(["0 @X1@ OBJE\n1 FILE made-up/house.jpg\n1 TITL My OBJE of the house\n1 NOTE like OBJE @M9@\n"], $written->made);
        self::assertSame([['X1', 'I1', 1, "1 OBJE @X1@\n2 NOTE like OBJE @M9@\n"]], $this->shown());
    }

    public function testALineInsideAPictureThatIsNoLineOfARecordStaysInTheRecord(): void
    {
        $written = $this->pictures->write(1, 'I1', "0 @I1@ INDI\n1 OBJE\n2 FILE made-up/house.jpg\n???\n1 SEX F", $this->reading);

        self::assertSame("0 @I1@ INDI\n???\n1 OBJE @X1@\n1 SEX F", $written->text);
    }

    public function testEmptyLinesAreLeftOutOfARecordWithAPicture(): void
    {
        $written = $this->pictures->write(1, 'I1', "0 @I1@ INDI\n\n1 OBJE @M1@\n\n1 SEX F\n", $this->reading);

        self::assertSame("0 @I1@ INDI\n1 OBJE @M1@\n1 SEX F", $written->text);
    }

    public function testWhatARecordShowedBeforeIsPutAtItsEndWhenTheTreesMediaAreKept(): void
    {
        $this->database->exec("INSERT INTO pgv_media_mapping VALUES (7, 'M5', 'I1', 1, 1, '1 OBJE @M5@\n')");
        $this->database->exec("INSERT INTO pgv_media_mapping VALUES (8, 'M6', 'I2', 1, 1, '1 OBJE @M6@\n')");
        $this->database->exec("INSERT INTO pgv_media_mapping VALUES (9, 'M7', 'I1', 1, 2, '1 OBJE @M7@\n')");

        $written = $this->pictures->write(1, 'I1', "0 @I1@ INDI\n1 OBJE @M1@", $this->reading, true);

        self::assertSame("0 @I1@ INDI\n1 OBJE @M1@\n1 OBJE @M5@", $written->text);
        self::assertSame([[10, 'M1']], $this->found("SELECT mm_id, mm_media FROM pgv_media_mapping WHERE mm_id > 9"));

        $plain = $this->pictures->write(1, 'I2', '0 @I2@ INDI', $this->reading);
        self::assertSame('0 @I2@ INDI', $plain->text);
    }

    public function testTheTablePrefixIsCheckedBeforeItIsPutIntoAStatement(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new RecordPictures($this->database, 'pgv_; DROP TABLE pgv_media');
    }
}
