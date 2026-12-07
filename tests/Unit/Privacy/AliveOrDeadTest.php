<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Privacy;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Privacy\AliveOrDead;

/**
 * Every person here is made up. The year is 2026 and nobody is taken to live beyond 120, so a date in 1906
 * or before is old enough to say that somebody is dead.
 */
#[CoversClass(AliveOrDead::class)]
final class AliveOrDeadTest extends TestCase
{
    private const int YEAR = 2026;

    private const int OLDEST = 120;

    /**
     * The rule over a made-up tree. A date is read by its last four digits; "unknown" is a date nobody can read.
     *
     * @param array<string, string> $people   ID => record
     * @param array<string, string> $families ID => record
     */
    private function rule(array $people = [], array $families = []): AliveOrDead
    {
        return new AliveOrDead(
            static fn(string $id): string => $people[$id] ?? '',
            static fn(string $id): string => $families[$id] ?? '',
            static function (string $id) use ($families): ?array {
                if (!isset($families[$id])) {
                    return null;
                }

                return [
                    'HUSB' => preg_match('/1 HUSB @(\w+)@/', $families[$id], $match) === 1 ? $match[1] : '',
                    'WIFE' => preg_match('/1 WIFE @(\w+)@/', $families[$id], $match) === 1 ? $match[1] : '',
                ];
            },
            static fn(string $date): ?int => preg_match('/(\d{4})$/', $date, $match) === 1 ? (int) $match[1] : null,
        );
    }

    /** A person's record: the first line, then the lines given. */
    private static function person(string $id, string ...$lines): string
    {
        return implode("\n", ['0 @' . $id . '@ INDI', ...$lines]);
    }

    private static function family(string $id, string ...$lines): string
    {
        return implode("\n", ['0 @' . $id . '@ FAM', ...$lines]);
    }

    private function dead(AliveOrDead $rule, string $record, bool $askRelatives = true): ?bool
    {
        return $rule->isDead($record, 'I1', self::YEAR, self::OLDEST, true, false, $askRelatives);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function ownRecords(): iterable
    {
        yield 'nothing is known' => [self::person('I1', '1 NAME Aino /Koski/'), false];
        yield 'born 50 years ago' => [self::person('I1', '1 BIRT', '2 DATE 3 MAY 1976'), false];
        yield 'a death that is only said to have happened' => [self::person('I1', '1 BIRT', '2 DATE 3 MAY 1976', '1 DEAT Y'), true];
        yield 'a death with a place and no date' => [self::person('I1', '1 DEAT', '2 PLAC Hancock, Michigan'), true];
        yield 'a burial with a place' => [self::person('I1', '1 BURI', '2 PLAC Hancock, Michigan'), true];
        yield 'a cremation that is said to have happened' => [self::person('I1', '1 CREM Y'), true];
        yield 'a death with nothing under it says nothing' => [self::person('I1', '1 BIRT', '2 DATE 3 MAY 1976', '1 DEAT'), false];
        yield 'a death with only a source says nothing' => [self::person('I1', '1 DEAT', '2 SOUR @S1@'), false];
        yield 'died last year' => [self::person('I1', '1 BIRT', '2 DATE 3 MAY 1976', '1 DEAT', '2 DATE 1 JAN 2025'), true];
        yield 'died this year' => [self::person('I1', '1 DEAT', '2 DATE 1 JAN 2026'), true];
        yield 'a death dated next year has not happened' => [self::person('I1', '1 DEAT', '2 DATE 1 JAN 2027'), false];
        yield 'a death dated next year decides, whatever else is old' => [self::person('I1', '1 BIRT', '2 DATE 1 JAN 1800', '1 DEAT', '2 DATE 1 JAN 2027'), false];
        yield 'a burial dated last year' => [self::person('I1', '1 BURI', '2 DATE 4 JAN 2025'), true];
        yield 'a death date nobody can read is passed over for the next' => [self::person('I1', '1 DEAT', '2 DATE unknown', '1 BURI', '2 DATE 1 JAN 2027'), false];
        yield 'the date of a death is found below its other lines' => [self::person('I1', '1 DEAT', '2 SOUR @S1@', '3 PAGE 4', '2 DATE 1 JAN 2027'), false];
        yield 'born exactly the oldest age ago' => [self::person('I1', '1 BIRT', '2 DATE 3 MAY 1906'), true];
        yield 'born a year less than the oldest age ago' => [self::person('I1', '1 BIRT', '2 DATE 3 MAY 1907'), false];
        yield 'any event the oldest age ago' => [self::person('I1', '1 OCCU Miner', '2 DATE 1900'), true];
        yield 'a date nobody can read says nothing' => [self::person('I1', '1 BIRT', '2 DATE unknown'), false];
    }

    #[DataProvider('ownRecords')]
    public function testWhatThePersonsOwnRecordSays(string $record, bool $dead): void
    {
        self::assertSame($dead, $this->dead($this->rule(), $record));
    }

    public function testADeathWithoutADateIsNotEnoughWhenTheYearIsSetByTheCaller(): void
    {
        $record = self::person('I1', '1 BIRT', '2 DATE 3 MAY 1976', '1 DEAT Y');

        self::assertFalse($this->rule()->isDead($record, 'I1', self::YEAR, self::OLDEST, false, false, true));
    }

    public function testAnImportIsToldWhenThePersonsOwnRecordDoesNotSay(): void
    {
        $rule = $this->rule(['I2' => self::person('I2', '1 BIRT', '2 DATE 1 JAN 1800')], ['F1' => self::family('F1', '1 HUSB @I2@', '1 CHIL @I1@')]);

        self::assertNull($rule->isDead(self::person('I1', '1 FAMC @F1@'), 'I1', self::YEAR, self::OLDEST, true, true, true));
        self::assertTrue($rule->isDead(self::person('I1', '1 DEAT Y', '1 FAMC @F1@'), 'I1', self::YEAR, self::OLDEST, true, true, true));
        self::assertTrue($rule->isDead(self::person('I1', '1 BIRT', '2 DATE 1900'), 'I1', self::YEAR, self::OLDEST, true, true, true));
        self::assertFalse($rule->isDead(self::person('I1', '1 DEAT', '2 DATE 2027'), 'I1', self::YEAR, self::OLDEST, true, true, true));
    }

    /**
     * @return iterable<string, array{string, array<string, string>, array<string, string>, bool}>
     */
    public static function relatives(): iterable
    {
        $child = self::person('I1', '1 FAMC @F1@');
        $parents = ['F1' => self::family('F1', '1 HUSB @I2@', '1 WIFE @I3@', '1 CHIL @I1@')];
        yield 'a father with a date 160 years ago' => [$child, ['I2' => self::person('I2', '1 BIRT', '2 DATE 1866')], $parents, true];
        yield 'a father with a date 159 years ago' => [$child, ['I2' => self::person('I2', '1 BIRT', '2 DATE 1867')], $parents, false];
        yield 'a mother with a date 160 years ago' => [$child, ['I3' => self::person('I3', '1 DEAT', '2 DATE 1866')], $parents, true];
        yield 'a mother with a date 159 years ago' => [$child, ['I3' => self::person('I3', '1 BIRT', '2 DATE 1867')], $parents, false];
        yield 'a family of birth that is not there' => [$child, [], [], false];
        yield 'a family of birth with no parents in it' => [$child, [], ['F1' => self::family('F1', '1 CHIL @I1@')], false];
        yield 'a second family, by adoption, is asked too' => [
            self::person('I1', '1 FAMC @F9@', '1 FAMC @F1@'),
            ['I2' => self::person('I2', '1 BIRT', '2 DATE 1866')],
            $parents + ['F9' => self::family('F9', '1 CHIL @I1@')],
            true,
        ];

        $husband = self::person('I1', '1 FAMS @F1@');
        $marriage = ['F1' => self::family('F1', '1 HUSB @I1@', '1 WIFE @I3@', '1 CHIL @I4@')];
        yield 'a wife with a date 160 years ago' => [$husband, ['I3' => self::person('I3', '1 BIRT', '2 DATE 1866')], $marriage, true];
        yield 'a wife with a date 159 years ago' => [$husband, ['I3' => self::person('I3', '1 BIRT', '2 DATE 1867')], $marriage, false];
        yield 'a husband with a date 160 years ago, for the wife' => [
            self::person('I1', '1 FAMS @F1@'),
            ['I2' => self::person('I2', '1 BIRT', '2 DATE 1866')],
            ['F1' => self::family('F1', '1 HUSB @I2@', '1 WIFE @I1@')],
            true,
        ];
        yield 'the person is not their own spouse' => [
            self::person('I1', '1 BIRT', '2 DATE 1950', '1 FAMS @F1@'),
            ['I1' => self::person('I1', '1 BIRT', '2 DATE 1800')],
            ['F1' => self::family('F1', '1 HUSB @I1@')],
            false,
        ];
        yield 'a marriage of the family, 110 years ago, is not looked at' => [
            $husband,
            [],
            ['F1' => self::family('F1', '1 HUSB @I1@', '1 WIFE @I3@', '1 MARR', '2 DATE 1 JUN 1916')],
            false,
        ];
        yield 'a marriage in the person\'s own record, 110 years ago' => [self::person('I1', '1 MARR', '2 DATE 1 JUN 1916', '1 FAMS @F1@'), [], $marriage, true];
        yield 'a marriage in the person\'s own record, 109 years ago' => [self::person('I1', '1 MARR', '2 DATE 1 JUN 1917', '1 FAMS @F1@'), [], $marriage, false];
        yield 'banns in the person\'s own record, 110 years ago' => [self::person('I1', '1 MARB', '2 DATE 1916', '1 FAMS @F1@'), [], $marriage, true];
        yield 'a marriage in the person\'s own record and no family: not asked' => [self::person('I1', '1 MARR', '2 DATE 1 JUN 1916'), [], [], false];
        yield 'a child with a date 105 years ago' => [$husband, ['I4' => self::person('I4', '1 BIRT', '2 DATE 1921')], $marriage, true];
        yield 'a child with a date 104 years ago' => [$husband, ['I4' => self::person('I4', '1 BIRT', '2 DATE 1922')], $marriage, false];

        $grandchildren = $marriage + ['F2' => self::family('F2', '1 HUSB @I4@', '1 CHIL @I5@')];
        yield 'a grandchild with a date 90 years ago' => [
            $husband,
            ['I4' => self::person('I4', '1 FAMS @F2@'), 'I5' => self::person('I5', '1 BIRT', '2 DATE 1936')],
            $grandchildren,
            true,
        ];
        yield 'a grandchild with a date 89 years ago' => [
            $husband,
            ['I4' => self::person('I4', '1 FAMS @F2@'), 'I5' => self::person('I5', '1 BIRT', '2 DATE 1937')],
            $grandchildren,
            false,
        ];
        yield 'a family the person is a spouse in that is not there' => [$husband, [], [], false];
    }

    /**
     * @param array<string, string> $people
     * @param array<string, string> $families
     */
    #[DataProvider('relatives')]
    public function testWhatTheRelativesSay(string $record, array $people, array $families, bool $dead): void
    {
        self::assertSame($dead, $this->dead($this->rule($people, $families), $record));
    }

    public function testTheRelativesAreNotAskedWhereTheTreeSaysNotTo(): void
    {
        $rule = $this->rule(['I2' => self::person('I2', '1 BIRT', '2 DATE 1800')], ['F1' => self::family('F1', '1 HUSB @I2@', '1 CHIL @I1@')]);

        self::assertTrue($this->dead($rule, self::person('I1', '1 FAMC @F1@')));
        self::assertFalse($this->dead($rule, self::person('I1', '1 FAMC @F1@'), false));
    }
}
