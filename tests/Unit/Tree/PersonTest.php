<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Unit\Tree;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Text\IndexUpperCase;
use YooperGEDView\Tree\Facts;
use YooperGEDView\Tree\GedcomLines;
use YooperGEDView\Tree\KnownFacts;
use YooperGEDView\Tree\Person;
use YooperGEDView\Tree\PersonNames;

/**
 * What is expected of the dates is what PhpGedView 4.3.0's list of a record's facts gave for the same texts
 * (decision 258).
 */
#[CoversClass(Person::class)]
#[CoversClass(Facts::class)]
#[UsesClass(PersonNames::class)]
#[UsesClass(KnownFacts::class)]
#[UsesClass(IndexUpperCase::class)]
#[UsesClass(GedcomLines::class)]
final class PersonTest extends TestCase
{
    public function testTheNamesAreThoseOfTheIndex(): void
    {
        $record = "0 @I1@ INDI\n1 NAME Aino /Kivela/\n2 _MARNM Aino /Salo/";

        self::assertSame(PersonNames::inRecord($record), (new Person($record))->names());
        self::assertSame(['Aino Kivela', 'Aino Salo'], array_column((new Person($record))->names(), 'fullNN'));
    }

    /**
     * @param list<string> $dates
     */
    #[DataProvider('records')]
    public function testTheDatesOfTheFactsOfOneKindAreGivenAsWritten(string $record, string $kind, array $dates): void
    {
        self::assertSame($dates, (new Person($record))->dateTexts($kind));
    }

    /**
     * @return array<string, array{string, string, list<string>}>
     */
    public static function records(): array
    {
        return [
            'one birth' => ["0 @I1@ INDI\n1 NAME Aino /Kivela/\n1 BIRT\n2 DATE 12 MAR 1890\n2 PLAC Calumet", 'BIRT', ['12 MAR 1890']],
            'two of a kind, in the order of the record' => ["0 @I1@ INDI\n1 BIRT\n2 DATE ABT 1890\n1 DEAT\n2 DATE 1950\n1 BIRT\n2 DATE 12 MAR 1890", 'BIRT', ['ABT 1890', '12 MAR 1890']],
            'another kind is not given' => ["0 @I1@ INDI\n1 BIRT\n2 DATE 1890\n1 CHR\n2 DATE 1891", 'CHR', ['1891']],
            'none of the kind' => ["0 @I1@ INDI\n1 BIRT\n2 DATE 1890", 'DEAT', []],
            'a fact with no date' => ["0 @I1@ INDI\n1 DEAT Y", 'DEAT', ['']],
            'a date line with nothing on it' => ["0 @I1@ INDI\n1 DEAT\n2 DATE", 'DEAT', ['']],
            'the last of two dates under one fact' => ["0 @I1@ INDI\n1 BIRT\n2 DATE 1890\n2 DATE 1891", 'BIRT', ['1891']],
            'a date deeper down is not the fact\'s' => ["0 @I1@ INDI\n1 BIRT\n2 SOUR @S1@\n3 DATE 1999", 'BIRT', ['']],
            'an event of the file\'s own kind that is a birth' => ["0 @I1@ INDI\n1 EVEN\n2 TYPE BIRT\n2 DATE 1890", 'BIRT', ['1890']],
            'and is then no plain event' => ["0 @I1@ INDI\n1 EVEN\n2 TYPE BIRT\n2 DATE 1890", 'EVEN', []],
            'an event of a kind the program does not know' => ["0 @I1@ INDI\n1 EVEN\n2 TYPE Moved house\n2 DATE 1890", 'EVEN', ['1890']],
            'a tag that only starts the same' => ["0 @I1@ INDI\n1 BIRTH\n2 DATE 1890", 'BIRT', []],
            'a date that looks like a pointer' => ["0 @I1@ INDI\n1 BIRT\n2 DATE @I5@", 'BIRT', ['I5']],
            'a date in another calendar keeps its mark' => ["0 @I1@ INDI\n1 BIRT\n2 DATE @#DHEBREW@ 5 NSN 5660", 'BIRT', ['@#DHEBREW@ 5 NSN 5660']],
            'the last fact of the record' => ["0 @I1@ INDI\n1 SEX F\n1 DEAT\n2 DATE 1950\n", 'DEAT', ['1950']],
            'a record of one line' => ['0 @I1@ INDI', 'BIRT', []],
            'no record at all' => ['', 'BIRT', []],
            'empty lines between' => ["0 @I1@ INDI\n1 BIRT\n\n2 DATE 1890", 'BIRT', ['1890']],
        ];
    }

    public function testTheSexIsWhatTheRecordSays(): void
    {
        self::assertSame('F', (new Person("0 @I1@ INDI\n1 SEX F"))->sex());
        self::assertSame('M', (new Person("0 @I1@ INDI\n1 NAME A /B/\n1 SEX M\n1 SEX F"))->sex());
        self::assertSame('U', (new Person("0 @I1@ INDI\n1 SEX U"))->sex());
        self::assertSame('U', (new Person("0 @I1@ INDI\n1 NAME A /B/"))->sex());
        // As PhpGedView: only the first letter is looked at.
        self::assertSame('M', (new Person("0 @I1@ INDI\n1 SEX Male"))->sex());
        self::assertSame('U', (new Person('1 SEX M'))->sex());
    }

    public function testTheFamiliesAreGivenByIdInTheRecordsOrder(): void
    {
        $person = new Person("0 @I1@ INDI\n1 FAMS @F2@\n1 FAMC @F7@\n2 PEDI adopted\n1 FAMS @F:1@\n1 FAMC @F3@\n1 FAMS F9\n2 FAMS @F8@");

        self::assertSame(['F2', 'F:1'], $person->spouseFamilyIds());
        self::assertSame(['F7', 'F3'], $person->childFamilyIds());
        self::assertSame([], (new Person('0 @I1@ INDI'))->spouseFamilyIds());
    }

    /**
     * @param list<string> $ids
     */
    #[DataProvider('parents')]
    public function testOneFamilyOfTheParentsCountsAsTheFirst(string $record, array $ids, ?string $first): void
    {
        self::assertSame($first, (new Person($record))->primaryChildFamilyId($ids));
    }

    /**
     * @return array<string, array{string, list<string>, string|null}>
     */
    public static function parents(): array
    {
        $both = "0 @I1@ INDI\n1 FAMC @F1@\n2 PEDI adopted\n1 FAMC @F2@\n2 PEDI birth\n1 FAMC @F3@\n2 NOTE n\n2 _PRIMARY Y\n1 FAMC @F4@\n";

        return [
            'none to choose among' => [$both, [], null],
            'one is the one, whatever it says' => [$both, ['F1'], 'F1'],
            'the one marked as primary' => [$both, ['F1', 'F2', 'F3', 'F4'], 'F3'],
            'else the one by birth' => [$both, ['F1', 'F2', 'F4'], 'F2'],
            'else one that says nothing' => [$both, ['F1', 'F4'], 'F4'],
            'else the first' => ["0 @I1@ INDI\n1 FAMC @F1@\n2 PEDI adopted\n1 FAMC @F5@\n2 PEDI foster\n", ['F5', 'F1'], 'F5'],
            'a family the record does not name says nothing' => [$both, ['F1', 'F9'], 'F9'],
        ];
    }

    public function testHowThePersonIsAChildOfAFamily(): void
    {
        $person = new Person("0 @I1@ INDI\n1 FAMC @F1@\n2 PEDI adopted\n1 FAMC @F2@\n2 PEDI birth\n1 FAMC @F3@\n1 FAMC @F4@\n2 PEDI  foster ");

        self::assertSame('adopted', $person->childFamilyPedigree('F1'));
        self::assertSame('', $person->childFamilyPedigree('F2'));
        self::assertNull($person->childFamilyPedigree('F3'));
        self::assertSame('foster', $person->childFamilyPedigree('F4'));
        // A family the record does not name: an empty text, as PhpGedView gives.
        self::assertSame('', $person->childFamilyPedigree('F9'));
    }

    public function testThePlacesOfTheFactsOfOneKindAreGivenAsWritten(): void
    {
        $person = new Person("0 @I1@ INDI\n1 BIRT\n2 DATE 1890\n2 PLAC Oulu, Finland\n3 ROMN Uleaborg\n3 NOTE n\n1 DEAT\n2 PLAC  Hancock, Michigan\n1 BIRT\n2 PLAC\n1 BIRT\n2 PLAC Calumet");

        self::assertSame(['Oulu, Finland', 'Uleaborg', 'Calumet'], $person->placeTexts('BIRT'));
        self::assertSame(['Hancock, Michigan'], $person->placeTexts('DEAT'));
        self::assertSame([], $person->placeTexts('BURI'));
    }
}
