<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Checks;

use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Checks\ConsistencyChecks;
use YooperGEDView\Checks\Finding;

#[CoversClass(ConsistencyChecks::class)]
#[CoversClass(Finding::class)]
final class ConsistencyChecksTest extends TestCase
{
    private const int TREE = 1;

    private PDO $database;

    protected function setUp(): void
    {
        // The columns the checks read, as app/includes/db_schema/db_schema_2_3.php creates them.
        $this->database = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->database->exec('CREATE TABLE pgv_individuals (i_id TEXT NOT NULL, i_file INTEGER NOT NULL, i_sex TEXT NOT NULL, i_gedcom TEXT NOT NULL)');
        $this->database->exec('CREATE TABLE pgv_families (f_id TEXT NOT NULL, f_file INTEGER NOT NULL, f_husb TEXT NULL, f_wife TEXT NULL, f_chil TEXT NULL)');
        $this->database->exec('CREATE TABLE pgv_dates (d_year INTEGER NOT NULL, d_julianday1 INTEGER NOT NULL, d_julianday2 INTEGER NOT NULL, d_fact TEXT NOT NULL, d_gid TEXT NOT NULL, d_file INTEGER NOT NULL)');
        $this->database->exec('CREATE TABLE pgv_link (l_file INTEGER NOT NULL, l_from TEXT NOT NULL, l_type TEXT NOT NULL, l_to TEXT NOT NULL)');
        $this->database->exec('CREATE TABLE pgv_name (n_file INTEGER NOT NULL, n_id TEXT NOT NULL, n_num INTEGER NOT NULL, n_type TEXT NOT NULL, n_sort TEXT NOT NULL)');
    }

    public function testAnOrdinaryFamilyHasNoFindings(): void
    {
        $this->person('I1', 'M', 1850, 1920, 'MAKI,MATTI');
        $this->person('I2', 'F', 1855, 1930, 'MAKI,AINO');
        $this->person('I3', 'F', 1880, 1960, 'MAKI,HELMI');
        $this->family('F1', 'I1', 'I2', ['I3'], 1878);

        self::assertSame([], $this->found());
    }

    public function testDatesInAnImpossibleOrderAreFound(): void
    {
        $this->person('I1', 'M', 1900, 1890, 'A,A');
        $this->person('I2', 'F', 1700, 1830, 'B,B');
        $this->person('I3', 'M', 1850, null, 'C,C');
        $this->person('I4', 'F', 1990, null, 'D,D');
        $this->date('I4', 'GRAD', 2031);
        $this->family('F1', 'I1', 'I2', [], null);
        $this->family('F2', 'I3', 'I4', [], null);

        self::assertSame(
            [
                'died_before_birth I1  ' . (self::day(1900) - self::lastDay(1890)),
                'age_over_110 I2  130',
                'no_death_over_120 I3  175',
                'future_event I4 GRAD 0',
            ],
            $this->found(),
        );
    }

    public function testADeathWithoutADateStillCountsAsADeath(): void
    {
        $this->person('I1', 'M', 1850, null, 'A,A', "0 @I1@ INDI\n1 DEAT Y");
        $this->person('I2', 'F', 1850, null, 'B,B', "0 @I2@ INDI\n1 BURI\n2 PLAC Somewhere");
        $this->family('F1', 'I1', 'I2', [], null);

        self::assertSame([], $this->found());
    }

    public function testParentsTooYoungTooOldOrDeadAreFoundOnTheChild(): void
    {
        $this->person('I1', 'M', 1800, 1850, 'F,F');
        $this->person('I2', 'F', 1840, 1851, 'M,M');
        $this->person('I3', 'M', 1852, 1900, 'C,ONE');
        $this->person('I4', 'M', 1890, 1950, 'C,TWO');
        $this->family('F1', 'I1', 'I2', ['I3', 'I4'], null);

        self::assertSame(
            [
                'mother_too_young I3 I2 12',
                'father_too_old I4 I1 90',
                'born_after_mother_died I3 I2 ' . (self::day(1852) - self::lastDay(1851)),
                'born_after_mother_died I4 I2 ' . (self::day(1890) - self::lastDay(1851)),
                'born_after_father_died I3 I1 ' . (self::day(1852) - self::lastDay(1850)),
                'born_after_father_died I4 I1 ' . (self::day(1890) - self::lastDay(1850)),
            ],
            $this->found(),
        );
    }

    public function testAChildBornWithinAYearOfTheFathersDeathIsNotFound(): void
    {
        $this->person('I1', 'M', 1820, 1850, 'F,F');
        $this->person('I2', 'F', 1825, 1900, 'M,M');
        $this->person('I3', 'F', 1850, 1900, 'C,C');
        $this->database->exec('UPDATE pgv_dates SET d_julianday1 = d_julianday1 + 200, d_julianday2 = d_julianday2 + 200 WHERE d_gid = \'I3\' AND d_fact = \'BIRT\'');
        $this->family('F1', 'I1', 'I2', ['I3'], null);

        self::assertSame([], $this->found());
    }

    public function testMarriagesThatCannotBeAreFound(): void
    {
        $this->person('I1', 'F', 1850, 1900, 'A,A');
        $this->person('I2', 'M', 1870, 1880, 'B,B');
        $this->family('F1', 'I1', 'I2', [], 1881);

        self::assertSame(
            [
                'married_too_young I2 F1 11',
                'married_after_death I2 F1 ' . (self::day(1881) - self::lastDay(1880)),
                'husband_female I1 F1 0',
                'wife_male I2 F1 0',
            ],
            $this->found(),
        );
    }

    public function testTwoPeopleOfOneNameAndBirthYearAreFoundOnce(): void
    {
        $this->person('I12', 'M', 1850, 1900, 'MAKI,MATTI');
        $this->person('I5', 'M', 1850, 1901, 'MAKI,MATTI');
        $this->person('I7', 'M', 1851, 1901, 'MAKI,MATTI');
        $this->family('F1', 'I12', '', [], null);
        $this->family('F2', 'I5', '', [], null);
        $this->family('F3', 'I7', '', [], null);

        self::assertSame(['possible_duplicate I5 I12 2'], $this->found());
    }

    public function testWhatIsMissingIsFound(): void
    {
        $this->person('I1', 'U', null, 1900, 'A,A');
        $this->family('F1', '', '', [], null);

        self::assertSame(['no_birth_date I1  0', 'no_sex I1  0', 'no_family I1  0', 'empty_family F1  0'], $this->found());
    }

    public function testAChristeningStandsInForABirthDate(): void
    {
        $this->person('I1', 'F', null, 1900, 'A,A');
        $this->date('I1', 'CHR', 1850);
        $this->family('F1', '', 'I1', [], null);

        self::assertSame([], $this->found());
    }

    public function testOnlyTheTreeAskedForIsRead(): void
    {
        $this->person('I1', 'M', 1900, 1890, 'A,A');
        $this->family('F1', 'I1', '', [], null);

        self::assertSame([], $this->found(2));
        self::assertCount(1, $this->found());
    }

    public function testFindingsComeInTheOrderOfTheChecksAndThenByRecord(): void
    {
        $this->person('I10', 'U', 1900, 1890, 'A,A');
        $this->person('I9', 'U', 1900, 1890, 'B,B');
        $this->family('F1', 'I10', 'I9', [], null);

        self::assertSame(['died_before_birth I9', 'died_before_birth I10', 'no_sex I9', 'no_sex I10'], array_map(static fn(string $line): string => implode(' ', array_slice(explode(' ', $line), 0, 2)), $this->found()));
    }

    public function testATablePrefixThatCouldHoldSqlIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ConsistencyChecks($this->database, 'pgv_; DROP TABLE x');
    }

    /**
     * The findings, each as "check record other number", on the first day of 2025.
     *
     * @return list<string>
     */
    private function found(int $tree = self::TREE): array
    {
        return array_map(
            static fn(Finding $finding): string => $finding->check . ' ' . $finding->record . ' ' . $finding->other . ' ' . $finding->number,
            (new ConsistencyChecks($this->database, 'pgv_'))->find($tree, self::day(2025)),
        );
    }

    /** The first day of a year as a Julian day number, near enough. */
    private static function day(int $year): int
    {
        return (int) round(1721059.5 + 365.25 * $year);
    }

    /** A date that names only a year runs to the year's last day. */
    private static function lastDay(int $year): int
    {
        return self::day($year) + 364;
    }

    private function person(string $id, string $sex, ?int $born, ?int $died, string $name, string $record = ''): void
    {
        $this->database->prepare('INSERT INTO pgv_individuals (i_id, i_file, i_sex, i_gedcom) VALUES (?, ?, ?, ?)')
            ->execute([$id, self::TREE, $sex, $record !== '' ? $record : "0 @{$id}@ INDI" . ($died !== null ? "\n1 DEAT\n2 DATE {$died}" : '')]);
        $this->database->prepare('INSERT INTO pgv_name (n_file, n_id, n_num, n_type, n_sort) VALUES (?, ?, 0, ?, ?)')->execute([self::TREE, $id, 'NAME', $name]);
        if ($born !== null) {
            $this->date($id, 'BIRT', $born);
        }
        if ($died !== null) {
            $this->date($id, 'DEAT', $died);
        }
    }

    /**
     * @param list<string> $children
     */
    private function family(string $id, string $husband, string $wife, array $children, ?int $married): void
    {
        $this->database->prepare('INSERT INTO pgv_families (f_id, f_file, f_husb, f_wife, f_chil) VALUES (?, ?, ?, ?, ?)')
            ->execute([$id, self::TREE, $husband, $wife, implode(';', $children)]);
        foreach (array_filter([$husband, $wife]) as $spouse) {
            $this->database->prepare('INSERT INTO pgv_link (l_file, l_from, l_type, l_to) VALUES (?, ?, ?, ?)')->execute([self::TREE, $spouse, 'FAMS', $id]);
        }
        foreach ($children as $child) {
            $this->database->prepare('INSERT INTO pgv_link (l_file, l_from, l_type, l_to) VALUES (?, ?, ?, ?)')->execute([self::TREE, $child, 'FAMC', $id]);
        }
        if ($married !== null) {
            $this->date($id, 'MARR', $married);
        }
    }

    private function date(string $id, string $fact, int $year): void
    {
        $this->database->prepare('INSERT INTO pgv_dates (d_year, d_julianday1, d_julianday2, d_fact, d_gid, d_file) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$year, self::day($year), self::lastDay($year), $fact, $id, self::TREE]);
    }
}
