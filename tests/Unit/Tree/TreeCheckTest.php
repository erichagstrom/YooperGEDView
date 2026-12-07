<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Tree;

use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Tree\TreeCheck;
use YooperGEDView\Tree\TreeProblem;

#[CoversClass(TreeCheck::class)]
#[CoversClass(TreeProblem::class)]
final class TreeCheckTest extends TestCase
{
    private const int TREE = 1;

    private PDO $database;

    protected function setUp(): void
    {
        // The columns the check reads, as app/includes/db_schema/ creates them.
        $this->database = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        foreach ([
            'CREATE TABLE pgv_gedcom (gedcom_id INTEGER NOT NULL, gedcom_name TEXT NOT NULL)',
            'CREATE TABLE pgv_individuals (i_id TEXT NOT NULL, i_file INTEGER NOT NULL, i_gedcom TEXT NOT NULL)',
            'CREATE TABLE pgv_families (f_id TEXT NOT NULL, f_file INTEGER NOT NULL, f_husb TEXT NULL, f_wife TEXT NULL, f_chil TEXT NULL, f_gedcom TEXT NOT NULL)',
            'CREATE TABLE pgv_sources (s_id TEXT NOT NULL, s_file INTEGER NOT NULL, s_gedcom TEXT NOT NULL)',
            'CREATE TABLE pgv_other (o_id TEXT NOT NULL, o_file INTEGER NOT NULL, o_type TEXT NOT NULL, o_gedcom TEXT NOT NULL)',
            'CREATE TABLE pgv_media (m_media TEXT NOT NULL, m_gedfile INTEGER NOT NULL)',
            'CREATE TABLE pgv_media_mapping (mm_media TEXT NOT NULL, mm_gid TEXT NOT NULL, mm_gedfile INTEGER NOT NULL)',
            'CREATE TABLE pgv_link (l_file INTEGER NOT NULL, l_from TEXT NOT NULL, l_type TEXT NOT NULL, l_to TEXT NOT NULL)',
            'CREATE TABLE pgv_name (n_file INTEGER NOT NULL, n_id TEXT NOT NULL)',
            'CREATE TABLE pgv_dates (d_file INTEGER NOT NULL, d_gid TEXT NOT NULL)',
            'CREATE TABLE pgv_placelinks (pl_p_id INTEGER NOT NULL, pl_gid TEXT NOT NULL, pl_file INTEGER NOT NULL)',
            'CREATE TABLE pgv_pending_change (change_id INTEGER NOT NULL, record_key TEXT NOT NULL, change_data TEXT NOT NULL)',
        ] as $statement) {
            $this->database->exec($statement);
        }
        $this->insert('gedcom', [self::TREE, 'made-up.ged']);
        // A small whole family, with every kind of index row, linked both ways.
        $this->person('I1', ['FAMS' => 'F1']);
        $this->person('I2', ['FAMS' => 'F1']);
        $this->person('I3', ['FAMC' => 'F1', 'SOUR' => 'S1', 'OBJE' => 'M1', 'NOTE' => 'N1']);
        $this->insert('families', ['F1', self::TREE, 'I1', 'I2', 'I3;', "0 @F1@ FAM\n1 HUSB @I1@\n1 WIFE @I2@\n1 CHIL @I3@"]);
        $this->links('F1', ['HUSB' => 'I1', 'WIFE' => 'I2', 'CHIL' => 'I3']);
        $this->insert('sources', ['S1', self::TREE, "0 @S1@ SOUR\n1 TITL Made up"]);
        $this->insert('other', ['N1', self::TREE, 'NOTE', '0 @N1@ NOTE Made up']);
        $this->insert('media', ['M1', self::TREE]);
        $this->insert('media_mapping', ['M1', 'I3', self::TREE]);
        $this->insert('dates', [self::TREE, 'F1']);
        $this->insert('placelinks', [1, 'I3', self::TREE]);
    }

    public function testAWholeTreeHasNoProblems(): void
    {
        self::assertSame([], $this->found());
    }

    public function testAPersonWithNoRowIsFoundEverywhereTheyAreNamed(): void
    {
        // As after decision 173: the person's row is gone, the rest is left.
        $this->database->exec("DELETE FROM pgv_individuals WHERE i_id = 'I3'");

        self::assertSame(
            [
                'link_to_nothing 1 F1 I3',
                'child_missing 1 F1 I3',
                'link_from_nothing 1 I3 F1',
                'link_from_nothing 1 I3 M1',
                'link_from_nothing 1 I3 N1',
                'link_from_nothing 1 I3 S1',
                'name_without_record 1 I3 ',
                'place_without_record 1 I3 ',
                'media_link_without_record 1 I3 ',
            ],
            $this->found(),
        );
    }

    public function testASpouseWithNoRowIsFound(): void
    {
        $this->database->exec("DELETE FROM pgv_individuals WHERE i_id IN ('I1', 'I2')");

        $found = $this->found();

        self::assertContains('husband_missing 1 F1 I1', $found);
        self::assertContains('wife_missing 1 F1 I2', $found);
    }

    public function testALinkToANoteSourceOrMediaObjectWithNoRowIsFound(): void
    {
        $this->database->exec('DELETE FROM pgv_other');
        $this->database->exec('DELETE FROM pgv_sources');
        $this->database->exec('DELETE FROM pgv_media');

        self::assertSame(
            ['link_to_nothing 1 I3 M1', 'link_to_nothing 1 I3 N1', 'link_to_nothing 1 I3 S1', 'media_link_to_nothing 1 I3 M1'],
            $this->found(),
        );
    }

    public function testAFamilysDatesWithNoFamilyRowAreFound(): void
    {
        $this->database->exec("DELETE FROM pgv_families WHERE f_id = 'F1'");

        self::assertContains('date_without_record 1 F1 ', $this->found());
    }

    public function testARecordWhoseTextIsAnothersIsFound(): void
    {
        $this->database->exec("UPDATE pgv_individuals SET i_gedcom = '0 @I1@ INDI' WHERE i_id = 'I2'");
        $this->database->exec("UPDATE pgv_sources SET s_gedcom = '' WHERE s_id = 'S1'");
        // The same ID in other letters is the record's own, as MariaDB compares it.
        $this->database->exec("UPDATE pgv_families SET f_gedcom = '0 @f1@ FAM' WHERE f_id = 'F1'");

        self::assertSame(['text_not_its_own 1 I2 ', 'text_not_its_own 1 S1 '], $this->found());
    }

    public function testIdsInOtherLettersAreTheSameRecord(): void
    {
        $this->database->exec("UPDATE pgv_link SET l_to = 's1' WHERE l_to = 'S1'");

        self::assertSame([], $this->found());
    }

    public function testPendingEditsForATreeThatIsGoneAreFound(): void
    {
        $this->insert('pending_change', [1, 'I1_made-up.ged', (string) json_encode(['gid' => 'I1', 'gedcom' => 'made-up.ged'])]);
        $this->insert('pending_change', [2, 'I7_gone.ged', (string) json_encode(['gid' => 'I7', 'gedcom' => 'gone.ged'])]);
        $this->insert('pending_change', [3, 'x', 'not JSON']);

        self::assertSame(['pending_for_no_tree 0 #3 ', 'pending_for_no_tree 0 I7 '], $this->found());
    }

    public function testOnlyTheTreesAskedForAreLookedThrough(): void
    {
        $this->insert('gedcom', [2, 'other.ged']);
        $this->insert('link', [2, 'F9', 'CHIL', 'I9']);

        self::assertSame([], $this->found([self::TREE]));
        self::assertSame(['link_to_nothing 2 F9 I9', 'link_from_nothing 2 F9 I9'], $this->found([self::TREE, 2]));
        self::assertSame([self::TREE => 'made-up.ged', 2 => 'other.ged'], (new TreeCheck($this->database, 'pgv_'))->trees());
    }

    public function testATablePrefixThatIsNotPlainIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new TreeCheck($this->database, 'pgv_; DROP TABLE x');
    }

    /**
     * @param list<int> $trees
     *
     * @return list<string>
     */
    private function found(array $trees = [self::TREE]): array
    {
        return array_map(
            static fn(TreeProblem $problem): string => "{$problem->kind} {$problem->tree} {$problem->record} {$problem->other}",
            (new TreeCheck($this->database, 'pgv_'))->find($trees),
        );
    }

    /**
     * @param array<string, string> $links tag => the ID it points at
     */
    private function person(string $id, array $links): void
    {
        $text = "0 @{$id}@ INDI";
        foreach ($links as $tag => $to) {
            $text .= "\n1 {$tag} @{$to}@";
        }
        $this->insert('individuals', [$id, self::TREE, $text]);
        $this->insert('name', [self::TREE, $id]);
        $this->links($id, $links);
    }

    /**
     * @param array<string, string> $links
     */
    private function links(string $from, array $links): void
    {
        foreach ($links as $tag => $to) {
            $this->insert('link', [self::TREE, $from, $tag, $to]);
        }
    }

    /**
     * @param list<int|string> $values
     */
    private function insert(string $table, array $values): void
    {
        $this->database->prepare('INSERT INTO pgv_' . $table . ' VALUES (' . implode(', ', array_fill(0, count($values), '?')) . ')')->execute($values);
    }
}
