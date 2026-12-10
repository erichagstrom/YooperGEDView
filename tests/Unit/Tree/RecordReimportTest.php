<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Tree;

use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Tree\CannotReimport;
use YooperGEDView\Tree\NewMediaIds;
use YooperGEDView\Tree\RecordReimport;
use YooperGEDView\Tree\TextPictureReading;

#[CoversClass(RecordReimport::class)]
#[CoversClass(CannotReimport::class)]
final class RecordReimportTest extends TestCase
{
    /** The tables a save writes, with the columns of app/includes/db_schema/db_schema_2_3.php that it meets. */
    public const array TABLES = [
        'families (f_id TEXT NOT NULL, f_file INTEGER NOT NULL, f_husb TEXT, f_wife TEXT, f_chil TEXT, f_gedcom TEXT, f_numchil INTEGER, PRIMARY KEY (f_id, f_file))',
        'individuals (i_id TEXT NOT NULL, i_file INTEGER NOT NULL, i_rin TEXT NOT NULL, i_isdead INTEGER NOT NULL, i_sex TEXT NOT NULL, i_gedcom TEXT, PRIMARY KEY (i_id, i_file))',
        'link (l_file INTEGER NOT NULL, l_from TEXT NOT NULL, l_type TEXT NOT NULL, l_to TEXT NOT NULL, PRIMARY KEY (l_from, l_file, l_type, l_to))',
        'media (m_id INTEGER NOT NULL PRIMARY KEY, m_media TEXT, m_ext TEXT, m_titl TEXT, m_file TEXT, m_gedfile INTEGER, m_gedrec TEXT)',
        'media_mapping (mm_id INTEGER NOT NULL PRIMARY KEY, mm_media TEXT NOT NULL, mm_gid TEXT NOT NULL, mm_order INTEGER NOT NULL, mm_gedfile INTEGER, mm_gedrec TEXT)',
        'other (o_id TEXT NOT NULL, o_file INTEGER NOT NULL, o_type TEXT, o_gedcom TEXT, PRIMARY KEY (o_id, o_file))',
        'placelinks (pl_p_id INTEGER NOT NULL, pl_gid TEXT NOT NULL, pl_file INTEGER NOT NULL)',
        'places (p_id INTEGER NOT NULL PRIMARY KEY, p_place TEXT, p_level INTEGER, p_parent_id INTEGER, p_file INTEGER, p_std_soundex TEXT, p_dm_soundex TEXT)',
        'remotelinks (r_gid TEXT NOT NULL, r_linkid TEXT NOT NULL, r_file INTEGER NOT NULL)',
        'sources (s_id TEXT NOT NULL, s_file INTEGER NOT NULL, s_name TEXT, s_gedcom TEXT, s_dbid TEXT, PRIMARY KEY (s_id, s_file))',
        'name (n_file INTEGER NOT NULL, n_id TEXT NOT NULL, n_num INTEGER NOT NULL, n_type TEXT NOT NULL, n_sort TEXT, n_full TEXT, n_list TEXT,'
        . ' n_surname TEXT, n_surn TEXT, n_givn TEXT, n_soundex_givn_std TEXT, n_soundex_surn_std TEXT, n_soundex_givn_dm TEXT, n_soundex_surn_dm TEXT)',
        'dates (d_day INTEGER NOT NULL, d_month TEXT, d_mon INTEGER NOT NULL, d_year INTEGER NOT NULL, d_julianday1 INTEGER NOT NULL,'
        . ' d_julianday2 INTEGER NOT NULL, d_fact TEXT NOT NULL, d_gid TEXT NOT NULL, d_file INTEGER NOT NULL, d_type TEXT NOT NULL)',
        'nextid (ni_id INTEGER NOT NULL, ni_type TEXT NOT NULL, ni_gedfile INTEGER NOT NULL)',
    ];

    private const string PERSON = "0 @I1@ INDI\n1 NAME Aino /Kivela/\n1 SEX F\n1 BIRT\n2 DATE 12 MAR 1890\n2 PLAC Calumet, Michigan\n1 FAMS @F1@\n1 OBJE @M1@";

    private PDO $database;

    private RecordReimport $reimport;

    private TextPictureReading $reading;

    protected function setUp(): void
    {
        $this->database = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        foreach (self::TABLES as $table) {
            $this->database->exec('CREATE TABLE pgv_' . $table);
        }
        $this->database->exec("INSERT INTO pgv_media (m_media, m_gedfile, m_gedrec) VALUES ('M1', 1, '0 @M1@ OBJE')");
        $this->reimport = new RecordReimport($this->database, 'pgv_');
        $this->reading = new TextPictureReading(new NewMediaIds($this->database, 'pgv_', 1, 'M', null, static fn(string $id): bool => false), false);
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

    public function testEveryRowOfARecordIsWrittenFromItsText(): void
    {
        $done = $this->reimport->run(1, 'I1', self::PERSON, true, false, 120, 2026, $this->reading);

        self::assertSame('INDI', $done['type']);
        self::assertSame(['individuals' => 0, 'name' => 0, 'dates' => 0, 'placelinks' => 0, 'link' => 0, 'remotelinks' => 0, 'media_mapping' => 0], $done['before']);
        self::assertSame(['individuals' => 1, 'name' => 1, 'dates' => 1, 'placelinks' => 2, 'link' => 2, 'remotelinks' => 0, 'media_mapping' => 1], $done['after']);
        self::assertSame([['I1', 1, 'F', 1, self::PERSON]], $this->found('SELECT i_id, i_file, i_sex, i_isdead, i_gedcom FROM pgv_individuals'));
        self::assertSame([['KIVELA,AINO', "'K140'"]], $this->found('SELECT n_sort, n_soundex_surn_std FROM pgv_name'));
        self::assertSame([[12, 'MAR', 1890, 'BIRT']], $this->found('SELECT d_day, d_month, d_year, d_fact FROM pgv_dates'));
        self::assertSame([['M1', 'I1']], $this->found('SELECT mm_media, mm_gid FROM pgv_media_mapping'));
    }

    public function testRowsThatDoNotFitTheTextAreReplaced(): void
    {
        $this->reimport->run(1, 'I1', self::PERSON, true, false, 120, 2026, $this->reading);
        $this->database->exec("DELETE FROM pgv_name; INSERT INTO pgv_name (n_file, n_id, n_num, n_type, n_sort) VALUES (1, 'I1', 0, 'NAME', 'WRONG'), (1, 'I1', 1, 'NAME', 'ALSO WRONG')");
        $this->database->exec('DELETE FROM pgv_dates');

        $done = $this->reimport->run(1, 'I1', self::PERSON, true, false, 120, 2026, $this->reading);

        self::assertSame(2, $done['before']['name']);
        self::assertSame(1, $done['after']['name']);
        self::assertSame([['KIVELA,AINO']], $this->found('SELECT n_sort FROM pgv_name'));
        self::assertCount(1, $this->found('SELECT 1 FROM pgv_dates'));
        self::assertCount(1, $this->found('SELECT 1 FROM pgv_individuals'));
    }

    public function testWithoutApplyTheRowsAreCountedAndNothingIsChanged(): void
    {
        $done = $this->reimport->run(1, 'I1', self::PERSON, false, false, 120, 2026, $this->reading);

        self::assertSame(1, $done['after']['individuals']);
        self::assertSame(2, $done['after']['link']);
        self::assertSame([], $this->found('SELECT 1 FROM pgv_individuals'));
        self::assertSame([], $this->found('SELECT 1 FROM pgv_name'));
        self::assertSame([], $this->found('SELECT 1 FROM pgv_places'));
        self::assertFalse($this->database->inTransaction());
    }

    public function testTheRecordsOfAnotherTreeAreLeftAlone(): void
    {
        $this->reimport->run(2, 'I1', "0 @I1@ INDI\n1 NAME Other /Tree/", true, false, 120, 2026, $this->reading);

        $this->reimport->run(1, 'I1', self::PERSON, true, false, 120, 2026, $this->reading);

        self::assertSame([[1, 'KIVELA,AINO'], [2, 'TREE,OTHER']], $this->found('SELECT n_file, n_sort FROM pgv_name ORDER BY n_file'));
    }

    public function testAFamilyASourceAndAnyOtherRecordAreWrittenToo(): void
    {
        self::assertSame(1, $this->reimport->run(1, 'F1', "0 @F1@ FAM\n1 HUSB @I1@\n1 CHIL @I2@", true, false, 120, 2026, $this->reading)['after']['families']);
        self::assertSame(1, $this->reimport->run(1, 'S1', "0 @S1@ SOUR\n1 TITL Census 1900", true, false, 120, 2026, $this->reading)['after']['sources']);
        self::assertSame(1, $this->reimport->run(1, 'N1', "0 @N1@ NOTE A shared note", true, false, 120, 2026, $this->reading)['after']['other']);
        self::assertSame([['S1', 'TITL'], ['N1', 'NOTE']], $this->found('SELECT n_id, n_type FROM pgv_name ORDER BY n_type DESC'));
    }

    public function testTheTreesTextOfARecordIsFoundWhateverItsKind(): void
    {
        $this->reimport->run(1, 'I1', self::PERSON, true, false, 120, 2026, $this->reading);
        $this->reimport->run(1, 'S1', "0 @S1@ SOUR\n1 TITL Census 1900", true, false, 120, 2026, $this->reading);
        $this->reimport->run(1, 'N1', "0 @N1@ NOTE A shared note", true, false, 120, 2026, $this->reading);

        self::assertSame(self::PERSON, $this->reimport->stored(1, 'I1'));
        self::assertSame("0 @S1@ SOUR\n1 TITL Census 1900", $this->reimport->stored(1, 'S1'));
        self::assertSame("0 @N1@ NOTE A shared note", $this->reimport->stored(1, 'N1'));
        self::assertNull($this->reimport->stored(2, 'I1'));
        self::assertNull($this->reimport->stored(1, 'I2'));
    }

    public function testARecordIsFoundInAFile(): void
    {
        $file = "0 HEAD\r\n1 CHAR UTF-8\r\n0 @I10@ INDI\r\n1 NAME Lumi /Peterson/\r\n0 @I1@ INDI\r\n1 NAME Aino /Kivela/\r\n2 GIVN Aino\r\n1 SEX F\r\n0 @F1@ FAM\r\n1 WIFE @I1@\r\n0 TRLR\r\n";

        self::assertSame("0 @I1@ INDI\n1 NAME Aino /Kivela/\n2 GIVN Aino\n1 SEX F", RecordReimport::inFile($file, 'I1'));
        self::assertSame("0 @F1@ FAM\n1 WIFE @I1@", RecordReimport::inFile($file, 'F1'));
        self::assertNull(RecordReimport::inFile($file, 'I2'));
        self::assertNull(RecordReimport::inFile($file, 'I.'));
    }

    public function testATextThatIsNotTheRecordsIsRefused(): void
    {
        $this->expectException(CannotReimport::class);
        $this->expectExceptionMessage('record I2');

        $this->reimport->run(1, 'I2', self::PERSON, true, false, 120, 2026, $this->reading);
    }

    public function testAMediaObjectIsWrittenAgain(): void
    {
        $this->database->exec("UPDATE pgv_media SET m_titl = 'Old', m_file = 'media/old.jpg', m_gedrec = '0 @M1@ OBJE' || char(10) || '1 FILE media/old.jpg' WHERE m_media = 'M1'");
        $this->database->exec("INSERT INTO pgv_media_mapping (mm_media, mm_gid, mm_order, mm_gedfile, mm_gedrec) VALUES ('M1', 'I1', 1, 1, '1 OBJE @M1@')");
        self::assertSame("0 @M1@ OBJE\n1 FILE media/old.jpg", $this->reimport->stored(1, 'M1'));

        $done = $this->reimport->run(1, 'M1', "0 @M1@ OBJE\n1 FILE media/one.jpg\n1 TITL The barn\n1 SOUR @S1@", true, false, 120, 2026, $this->reading);

        self::assertSame('OBJE', $done['type']);
        self::assertSame(0, $done['made']);
        self::assertSame(['media' => 1, 'name' => 0, 'dates' => 0, 'placelinks' => 0, 'link' => 0, 'remotelinks' => 0, 'media_mapping' => 0], $done['before']);
        self::assertSame(['media' => 1, 'name' => 1, 'dates' => 0, 'placelinks' => 0, 'link' => 1, 'remotelinks' => 0, 'media_mapping' => 0], $done['after']);
        self::assertSame([['M1', '', 'The barn', 'media/one.jpg', 1]], $this->found('SELECT m_media, m_ext, m_titl, m_file, m_gedfile FROM pgv_media'));
        self::assertSame([['M1', 'The barn']], $this->found('SELECT n_id, n_full FROM pgv_name'));
        // Which records show the media object is theirs to say.
        self::assertSame([['M1', 'I1']], $this->found('SELECT mm_media, mm_gid FROM pgv_media_mapping'));
    }

    public function testAPictureWrittenInsideARecordIsGivenARecordOfItsOwn(): void
    {
        $done = $this->reimport->run(1, 'I1', "0 @I1@ INDI\n1 NAME Aino /Kivela/\n1 OBJE\n2 FILE media/two.jpg\n2 TITL The well\n2 NOTE By the road", true, false, 120, 2026, $this->reading);

        self::assertSame(1, $done['made']);
        self::assertSame(1, $done['after']['media_mapping']);
        self::assertSame("0 @I1@ INDI\n1 NAME Aino /Kivela/\n1 OBJE @M2@\n2 NOTE By the road", $this->reimport->stored(1, 'I1'));
        self::assertSame("0 @M2@ OBJE\n1 FILE media/two.jpg\n1 TITL The well\n1 NOTE By the road", rtrim((string) $this->reimport->stored(1, 'M2')));
        self::assertSame([['I1', 'Aino Kivela'], ['M2', 'The well']], $this->found('SELECT n_id, n_full FROM pgv_name ORDER BY n_id'));
        self::assertSame([[3, 'OBJE', 1]], $this->found('SELECT ni_id, ni_type, ni_gedfile FROM pgv_nextid'));
    }

    public function testAPictureTheTreeHasIsNotMadeASecondTime(): void
    {
        $this->reimport->run(1, 'M1', "0 @M1@ OBJE\n1 FILE media/one.jpg\n1 TITL The barn", true, false, 120, 2026, $this->reading);

        $done = $this->reimport->run(1, 'I1', "0 @I1@ INDI\n1 NAME Aino /Kivela/\n1 OBJE\n2 FILE media/one.jpg\n2 TITL The barn", true, false, 120, 2026, $this->reading);

        self::assertSame(0, $done['made']);
        self::assertSame("0 @I1@ INDI\n1 NAME Aino /Kivela/\n1 OBJE @M1@", $this->reimport->stored(1, 'I1'));
        self::assertCount(1, $this->found('SELECT 1 FROM pgv_media'));
    }

    public function testWithoutApplyNoMediaObjectIsMadeAndNoIdIsUsedUp(): void
    {
        $this->reimport->run(1, 'I1', self::PERSON, true, false, 120, 2026, $this->reading);

        $done = $this->reimport->run(1, 'I1', "0 @I1@ INDI\n1 NAME Aino /Kivela/\n1 OBJE\n2 FILE media/two.jpg", false, false, 120, 2026, $this->reading);

        self::assertSame(1, $done['made']);
        self::assertSame(self::PERSON, $this->reimport->stored(1, 'I1'));
        self::assertCount(1, $this->found('SELECT 1 FROM pgv_media'));
        self::assertSame([], $this->found('SELECT 1 FROM pgv_nextid'));
    }

    public function testWhatFailsHalfwayIsUndone(): void
    {
        $this->reimport->run(1, 'I1', self::PERSON, true, false, 120, 2026, $this->reading);
        $this->database->exec('DROP TABLE pgv_dates');

        try {
            $this->reimport->run(1, 'I1', self::PERSON, true, false, 120, 2026, $this->reading);
            self::fail('The save did not fail.');
        } catch (\PDOException) {
            self::assertFalse($this->database->inTransaction());
        }

        self::assertCount(1, $this->found('SELECT 1 FROM pgv_individuals'));
        self::assertCount(1, $this->found('SELECT 1 FROM pgv_name'));
    }
}
