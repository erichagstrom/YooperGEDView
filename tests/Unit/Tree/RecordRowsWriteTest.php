<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Tree;

use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Tree\IndexText;
use YooperGEDView\Tree\RecordRows;

/**
 * The rows that are read from a record's text alone. What is expected is what PhpGedView 4.3.0 writes.
 */
#[CoversClass(RecordRows::class)]
#[CoversClass(IndexText::class)]
final class RecordRowsWriteTest extends TestCase
{
    private PDO $database;

    private RecordRows $rows;

    protected function setUp(): void
    {
        // The columns and keys of app/includes/db_schema/db_schema_2_3.php that a write meets.
        $this->database = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->database->exec('CREATE TABLE pgv_link (l_file INTEGER NOT NULL, l_from TEXT NOT NULL, l_type TEXT NOT NULL, l_to TEXT NOT NULL, PRIMARY KEY (l_from, l_file, l_type, l_to))');
        $this->database->exec('CREATE TABLE pgv_remotelinks (r_gid TEXT NOT NULL, r_linkid TEXT NOT NULL, r_file INTEGER NOT NULL)');
        $this->database->exec('CREATE TABLE pgv_families (f_id TEXT NOT NULL, f_file INTEGER NOT NULL, f_husb TEXT, f_wife TEXT, f_chil TEXT, f_gedcom TEXT, f_numchil INTEGER, PRIMARY KEY (f_id, f_file))');
        $this->database->exec('CREATE TABLE pgv_sources (s_id TEXT NOT NULL, s_file INTEGER NOT NULL, s_name TEXT, s_gedcom TEXT, s_dbid TEXT, PRIMARY KEY (s_id, s_file))');
        $this->database->exec('CREATE TABLE pgv_other (o_id TEXT NOT NULL, o_file INTEGER NOT NULL, o_type TEXT, o_gedcom TEXT, PRIMARY KEY (o_id, o_file))');
        $this->database->exec('CREATE TABLE pgv_individuals (i_id TEXT NOT NULL, i_file INTEGER NOT NULL, i_rin TEXT NOT NULL, i_isdead INTEGER NOT NULL, i_sex TEXT NOT NULL, i_gedcom TEXT, PRIMARY KEY (i_id, i_file))');
        $this->database->exec('CREATE TABLE pgv_media (m_id INTEGER NOT NULL PRIMARY KEY, m_media TEXT, m_ext TEXT, m_titl TEXT, m_file TEXT, m_gedfile INTEGER, m_gedrec TEXT)');
        $this->database->exec('CREATE TABLE pgv_media_mapping (mm_id INTEGER NOT NULL PRIMARY KEY, mm_media TEXT NOT NULL, mm_gid TEXT NOT NULL, mm_order INTEGER NOT NULL, mm_gedfile INTEGER, mm_gedrec TEXT)');
        $this->rows = new RecordRows($this->database, 'pgv_');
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

    public function testEveryLineThatPointsAtARecordIsALink(): void
    {
        $this->rows->writeLinks(3, 'I1', "0 @I1@ INDI\n1 NAME Made /Up/\n1 FAMS @F1@\n1 FAMC @F2@\n1 BIRT\n2 SOUR @S1@\n3 PAGE 4\n1 NOTE @N1@\n1 OBJE @M1@");

        self::assertSame(
            [['FAMC', 'F2', 3], ['FAMS', 'F1', 3], ['NOTE', 'N1', 3], ['OBJE', 'M1', 3], ['SOUR', 'S1', 3]],
            $this->found("SELECT l_type, l_to, l_file FROM pgv_link WHERE l_from = 'I1' ORDER BY l_type"),
        );
    }

    public function testALinkIsWrittenOnceForEachKindOfLine(): void
    {
        $this->rows->writeLinks(1, 'I1', "0 @I1@ INDI\n1 BIRT\n2 SOUR @S1@\n1 DEAT\n2 SOUR @S1@\n1 SOUR @S1@\n1 NOTE @S1@");

        self::assertSame([['NOTE', 'S1'], ['SOUR', 'S1']], $this->found('SELECT l_type, l_to FROM pgv_link ORDER BY l_type'));
    }

    public function testTheRecordsOwnFirstLineIsNoLink(): void
    {
        $this->rows->writeLinks(1, 'F1', "0 @F1@ FAM\n1 HUSB @I1@");

        self::assertSame([['HUSB', 'I1']], $this->found('SELECT l_type, l_to FROM pgv_link'));
    }

    public function testATagAndAnIdThatReadTheSamePutTogetherAreTakenForOneLink(): void
    {
        // As PhpGedView: "FAMS" + "1" and "FAM" + "S1" are both "FAMS1", so the second is left out.
        $this->rows->writeLinks(1, 'I1', "0 @I1@ INDI\n1 FAMS @1@\n1 FAM @S1@");

        self::assertSame([['FAMS', '1']], $this->found('SELECT l_type, l_to FROM pgv_link'));
    }

    public function testALinkTheTableRefusesIsLeftOutAndTheRestWritten(): void
    {
        $this->database->exec("INSERT INTO pgv_link VALUES (1, 'I1', 'FAMS', 'F1')");

        $this->rows->writeLinks(1, 'I1', "0 @I1@ INDI\n1 FAMS @F1@\n1 FAMC @F2@");

        self::assertSame([['FAMC', 'F2'], ['FAMS', 'F1']], $this->found('SELECT l_type, l_to FROM pgv_link ORDER BY l_type'));
    }

    public function testARecordThatPointsAtNothingHasNoLinks(): void
    {
        $this->rows->writeLinks(1, 'N1', "0 @N1@ NOTE A note of its own\n1 CONT with an address: someone@example.org");

        self::assertSame([], $this->found('SELECT * FROM pgv_link'));
    }

    public function testEachRfnLineIsALinkToAnotherSite(): void
    {
        $this->rows->writeRemoteLinks(2, 'I1', "0 @I1@ INDI\n1 RFN server1:I7\n1 NAME Made /Up/\n1 RFN server2:I9\n2 RFN notthis");

        self::assertSame([['I1', 'server1:I7', 2], ['I1', 'server2:I9', 2]], $this->found('SELECT r_gid, r_linkid, r_file FROM pgv_remotelinks ORDER BY r_linkid'));
    }

    public function testARecordWithoutAnRfnLineHasNone(): void
    {
        $this->rows->writeRemoteLinks(1, 'I1', "0 @I1@ INDI\n1 NAME Made /Up/");

        self::assertSame([], $this->found('SELECT * FROM pgv_remotelinks'));
    }

    public function testAFamilysRowNamesItsParentsAndChildren(): void
    {
        $text = "0 @F1@ FAM\n1 HUSB @I2@\n1 WIFE @I1@\n1 CHIL @I3@\n1 CHIL @I4@\n1 MARR\n2 DATE 6 JUN 1913";

        $this->rows->writeFamily(1, 'F1', $text);

        self::assertSame([['F1', 1, 'I2', 'I1', 'I3;I4;', $text, 2]], $this->found('SELECT f_id, f_file, f_husb, f_wife, f_chil, f_gedcom, f_numchil FROM pgv_families'));
    }

    public function testAFamilyOfNobodyHasEmptyNamesAndNoChildren(): void
    {
        $this->rows->writeFamily(1, 'F1', '0 @F1@ FAM');

        self::assertSame([['', '', '', 0]], $this->found('SELECT f_husb, f_wife, f_chil, f_numchil FROM pgv_families'));
    }

    public function testTheNumberOfChildrenIsTheLargerOfThoseListedAndTheOneWritten(): void
    {
        $this->rows->writeFamily(1, 'F1', "0 @F1@ FAM\n1 CHIL @I3@\n1 NCHI 5");
        $this->rows->writeFamily(1, 'F2', "0 @F2@ FAM\n1 CHIL @I3@\n1 CHIL @I4@\n1 NCHI 1");
        $this->rows->writeFamily(1, 'F3', "0 @F3@ FAM\n1 NCHI 007");
        $this->rows->writeFamily(1, 'F4', "0 @F4@ FAM\n1 CHIL @I3@\n1 NCHI several");

        self::assertSame([['F1', 5], ['F2', 2], ['F3', 7], ['F4', 1]], $this->found('SELECT f_id, f_numchil FROM pgv_families ORDER BY f_id'));
    }

    public function testOnlyLinesOfTheFirstLevelNameAFamilysPeople(): void
    {
        $this->rows->writeFamily(1, 'F1', "0 @F1@ FAM\n1 EVEN\n2 HUSB @I9@\n2 CHIL @I8@");

        self::assertSame([['', '', '', 0]], $this->found('SELECT f_husb, f_wife, f_chil, f_numchil FROM pgv_families'));
    }

    public function testAFamilyTheTableRefusesIsAnError(): void
    {
        $this->rows->writeFamily(1, 'F1', '0 @F1@ FAM');

        $this->expectException(PDOException::class);

        $this->rows->writeFamily(1, 'F1', '0 @F1@ FAM');
    }

    public function testASourceIsNamedByItsTitleThenItsShortTitleThenItsId(): void
    {
        $this->rows->writeSource(1, 'S1', "0 @S1@ SOUR\n1 ABBR Short\n1 TITL Parish register");
        $this->rows->writeSource(1, 'S2', "0 @S2@ SOUR\n1 ABBR Church book");
        $this->rows->writeSource(1, 'S3', "0 @S3@ SOUR\n1 AUTH Somebody\n2 TITL Not this");

        self::assertSame([['S1', 'Parish register'], ['S2', 'Church book'], ['S3', 'S3']], $this->found('SELECT s_id, s_name FROM pgv_sources ORDER BY s_id'));
    }

    public function testASourcesNameIsCutToWhatTheColumnHoldsAndItsTextIsNot(): void
    {
        $text = "0 @S1@ SOUR\n1 TITL " . str_repeat('t', 300);

        $this->rows->writeSource(1, 'S1', $text);

        self::assertSame([[str_repeat('t', 255), $text]], $this->found('SELECT s_name, s_gedcom FROM pgv_sources'));
    }

    public function testASourceMarkedAsADatabaseIsKeptAsOne(): void
    {
        $this->rows->writeSource(1, 'S1', "0 @S1@ SOUR\n1 TITL Census\n1 _DBID 1234");
        $this->rows->writeSource(1, 'S2', "0 @S2@ SOUR\n1 TITL Letters");

        self::assertSame([['S1', 'Y'], ['S2', null]], $this->found('SELECT s_id, s_dbid FROM pgv_sources ORDER BY s_id'));
    }

    public function testAnyOtherRecordIsKeptWithItsKindAndText(): void
    {
        $this->rows->writeOther(4, 'N1', 'NOTE', '0 @N1@ NOTE A note of its own');
        $this->rows->writeOther(4, 'HEAD', 'HEAD', "0 HEAD\n1 SOUR Made-up");

        self::assertSame(
            [['HEAD', 4, 'HEAD', "0 HEAD\n1 SOUR Made-up"], ['N1', 4, 'NOTE', '0 @N1@ NOTE A note of its own']],
            $this->found('SELECT o_id, o_file, o_type, o_gedcom FROM pgv_other ORDER BY o_id'),
        );
    }

    public function testARecordOfAProgramsOwnKindIsNotKept(): void
    {
        $this->rows->writeOther(1, 'X1', '_XYZ', '0 @X1@ _XYZ');

        self::assertSame([], $this->found('SELECT * FROM pgv_other'));
    }

    public function testAPersonIsKeptWithWhatTheCallerWorkedOut(): void
    {
        $text = "0 @I1@ INDI\n1 NAME Made /Up/\n1 SEX F";
        $this->rows->writePerson(2, 'I1', '77', -1, 'F', $text);

        self::assertSame([['I1', 2, '77', -1, 'F', $text]], $this->found('SELECT i_id, i_file, i_rin, i_isdead, i_sex, i_gedcom FROM pgv_individuals'));
    }

    public function testThePersonOfOneTreeMayHaveTheIdOfAPersonOfAnother(): void
    {
        $this->rows->writePerson(1, 'I1', 'I1', 0, 'M', '0 @I1@ INDI');
        $this->rows->writePerson(2, 'I1', 'I1', 1, 'U', '0 @I1@ INDI');

        self::assertSame([[1, 0, 'M'], [2, 1, 'U']], $this->found('SELECT i_file, i_isdead, i_sex FROM pgv_individuals ORDER BY i_file'));
    }

    public function testAPersonWrittenTwiceIsRefused(): void
    {
        $this->rows->writePerson(1, 'I1', 'I1', 0, 'M', '0 @I1@ INDI');

        $this->expectException(PDOException::class);
        $this->rows->writePerson(1, 'I1', 'I1', 0, 'M', '0 @I1@ INDI');
    }

    public function testAMediaObjectIsKeptWithItsFileTitleAndEnding(): void
    {
        $text = "0 @M1@ OBJE\n1 FILE made-up/house.jpg\n1 TITL The house";
        $this->rows->writeMedia(3, 12, 'M1', 'JPG', 'The house', 'made-up/house.jpg', $text);

        self::assertSame(
            [[12, 'M1', 'JPG', 'The house', 'made-up/house.jpg', 3, $text]],
            $this->found('SELECT m_id, m_media, m_ext, m_titl, m_file, m_gedfile, m_gedrec FROM pgv_media'),
        );
    }

    public function testAnEndingThatDoesNotFitIsLeftEmptyAndALongTitleIsCut(): void
    {
        $this->rows->writeMedia(1, 1, 'M1', 'TORRENT', str_repeat('é', 300), 'made-up/file.torrent', '0 @M1@ OBJE');
        $this->rows->writeMedia(1, 2, 'M2', 'SQLITE', 'Short', 'made-up/file.sqlite', '0 @M2@ OBJE');

        self::assertSame(
            [[null, str_repeat('é', 255)], ['SQLITE', 'Short']],
            $this->found('SELECT m_ext, m_titl FROM pgv_media ORDER BY m_id'),
        );
    }

    public function testThatARecordShowsAMediaObjectIsKeptWithItsPlaceInTheOrder(): void
    {
        $this->rows->writeMediaLink(3, 5, 'M1', 'I1', 1, "1 OBJE @M1@\n");
        $this->rows->writeMediaLink(3, 6, 'M2', 'I1', 2, "2 OBJE @M2@\n");

        self::assertSame(
            [[5, 'M1', 'I1', 1, 3, "1 OBJE @M1@\n"], [6, 'M2', 'I1', 2, 3, "2 OBJE @M2@\n"]],
            $this->found('SELECT mm_id, mm_media, mm_gid, mm_order, mm_gedfile, mm_gedrec FROM pgv_media_mapping ORDER BY mm_id'),
        );
    }

    public function testARowNumberThatIsTakenIsRefused(): void
    {
        $this->rows->writeMediaLink(1, 5, 'M1', 'I1', 1, '1 OBJE @M1@');

        $this->expectException(PDOException::class);
        $this->rows->writeMediaLink(1, 5, 'M2', 'I2', 1, '1 OBJE @M2@');
    }
}
