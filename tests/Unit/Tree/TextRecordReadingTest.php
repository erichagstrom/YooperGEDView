<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Tree;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Tree\MediaObject;
use YooperGEDView\Tree\NameLines;
use YooperGEDView\Tree\Repository;
use YooperGEDView\Tree\Source;
use YooperGEDView\Tree\TextRecordReading;

/**
 * What is expected here is what PhpGedView's own record classes gave when a made-up file of every kind of
 * record was imported on a test site (decision 252).
 */
#[CoversClass(TextRecordReading::class)]
#[UsesClass(NameLines::class)]
#[UsesClass(Repository::class)]
#[UsesClass(Source::class)]
#[UsesClass(MediaObject::class)]
final class TextRecordReadingTest extends TestCase
{
    /**
     * @param list<array{string, string, string}> $expected each name as its tag, what it sorts by and the name
     */
    #[DataProvider('records')]
    public function testARecordGoesByTheNamesItHadBefore(string $text, array $expected): void
    {
        $names = array_map(
            static fn(array $name): array => [$name['type'] ?? '', $name['sort'] ?? '', $name['full'] ?? ''],
            array_values(self::reading($text)->names()),
        );

        self::assertSame($expected, $names);
    }

    /**
     * @return iterable<string, array{string, list<array{string, string, string}>}>
     */
    public static function records(): iterable
    {
        yield 'a source by its title and the other spellings under it' => [
            "0 @S1@ SOUR\n1 TITL Census 1900, page 9\n2 ROMN Census nineteen hundred\n2 _HEB מפקד\n1 ABBR Census",
            [['TITL', 'Census 0000001900, page 0000000009', 'Census 1900, page 9'], ['ROMN', 'Census nineteen hundred', 'Census nineteen hundred'], ['_HEB', 'מפקד', 'מפקד']],
        ];
        yield 'a source with no title by its ID' => ["0 @S2@ SOUR\n1 AUTH Nobody", [['SOUR', 'S0000000002', 'S2']]];
        yield 'a title of "0" is no title' => ["0 @S3@ SOUR\n1 TITL 0", [['TITL', 'S0000000003', 'S3']]];
        yield 'two titles' => [
            "0 @S4@ SOUR\n1 TITL First title\n1 TITL Second title 12 of 345",
            [['TITL', 'First title', 'First title'], ['TITL', 'Second title 0000000012 of 0000000345', 'Second title 12 of 345']],
        ];
        yield 'a repository by its name' => ["0 @R1@ REPO\n1 NAME County Archive 7\n1 ADDR Somewhere", [['NAME', 'County Archive 0000000007', 'County Archive 7']]];
        yield 'a repository with no name by its ID' => ["0 @R2@ REPO\n1 ADDR Nowhere", [['REPO', 'R0000000002', 'R2']]];
        yield 'a media object by the title under its file' => ["0 @M1@ OBJE\n1 FILE media/one.jpg\n2 FORM jpg\n2 TITL Under the file", [['TITL', 'Under the file', 'Under the file']]];
        yield 'a media object by a title at the first level' => ["0 @M2@ OBJE\n1 FILE media/two.jpg\n1 TITL At the first level", [['TITL', 'At the first level', 'At the first level']]];
        yield 'a media object with no title by the name of its file' => ["0 @M3@ OBJE\n1 FILE media/three.jpg", [['OBJE', 'THREE.JPG', 'THREE.JPG']]];
        yield 'a note by its ID' => ["0 @N1@ NOTE A shared note\n1 CONT with a second line", [['NOTE', 'N0000000001', 'N1']]];
        yield 'a record of another kind by its ID, whatever name it has' => ["0 @X1@ SUBM\n1 NAME Some Body", [['SUBM', 'X0000000001', 'X1']]];
        yield 'a family has no name here' => ["0 @F1@ FAM\n1 HUSB @I1@\n1 WIFE @I2@", []];
        yield 'the head of a file has none' => ["0 HEAD\n1 SOUR made-up", []];
    }

    public function testAPersonGoesByTheNamesOfThePerson(): void
    {
        $names = self::reading("0 @I1@ INDI\n1 NAME Aino /Kivela/")->names();

        self::assertSame('KIVELA,AINO', $names[0]['sort'] ?? null);
        self::assertSame('Aino Kivela', $names[0]['fullNN'] ?? null);
    }

    public function testTheSexIsWhatTheRecordSaysOrNotKnown(): void
    {
        self::assertSame('F', self::reading("0 @I1@ INDI\n1 SEX F")->sex());
        self::assertSame('M', self::reading("0 @I1@ INDI\n1 SEX M")->sex());
        self::assertSame('U', self::reading("0 @I1@ INDI\n1 SEX X")->sex());
        self::assertSame('U', self::reading("0 @I1@ INDI\n1 NAME Aino /Kivela/")->sex());
    }

    #[DataProvider('people')]
    public function testDeadOrAliveIsWhatThePersonsOwnRecordSays(string $text, int $dead): void
    {
        self::assertSame($dead, self::reading($text)->dead());
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function people(): iterable
    {
        yield 'born longer ago than anybody lives' => ["0 @I1@ INDI\n1 BIRT\n2 DATE 4 JUL 1840", 1];
        yield 'a death with no date' => ["0 @I1@ INDI\n1 DEAT Y", 1];
        yield 'a burial with a place' => ["0 @I1@ INDI\n1 BURI\n2 PLAC Calumet, Michigan", 1];
        yield 'a death dated in another calendar' => ["0 @I1@ INDI\n1 BIRT\n2 DATE ABT 1950\n1 DEAT\n2 DATE @#DHEBREW@ 5 TSH 5760", 1];
        yield 'born within a range long ago' => ["0 @I1@ INDI\n1 BIRT\n2 DATE BET 1900 AND 1910", 1];
        yield 'a christening before Christ' => ["0 @I1@ INDI\n1 CHR\n2 DATE @#DJULIAN@ 44 B.C.", 1];
        yield 'born not long ago: the record does not say' => ["0 @I1@ INDI\n1 BIRT\n2 DATE 3 MAY 2001", -1];
        yield 'nothing dated: the record does not say' => ["0 @I1@ INDI\n1 NAME Aino /Kivela/", -1];
        yield 'a death that is yet to come' => ["0 @I1@ INDI\n1 DEAT\n2 DATE 1 JAN 2030", 0];
        yield 'not a person' => ["0 @F1@ FAM\n1 MARR\n2 DATE 1 JUN 1865", 0];
    }

    public function testThePersonsOtherNumberIsTheIdUnlessTheTreeGoesByRin(): void
    {
        $text = "0 @I1@ INDI\n1 NAME Aino /Kivela/\n1 RIN 77";

        self::assertSame('I1', self::reading($text)->otherNumber());
        self::assertSame('77', (new TextRecordReading('I1', 'INDI', $text, true, 120, 2026))->otherNumber());
        self::assertSame('I1', (new TextRecordReading('I1', 'INDI', "0 @I1@ INDI\n1 NAME Aino /Kivela/", true, 120, 2026))->otherNumber());
    }

    public function testDatesFactsAndSoundsAreReadByTheirOwnClasses(): void
    {
        $reading = self::reading("0 @I1@ INDI");

        self::assertCount(2, $reading->dates('FROM 1875 TO 1876'));
        self::assertTrue($reading->isKnownFact('BIRT'));
        self::assertFalse($reading->isKnownFact('Reunion'));
        self::assertSame('K140', $reading->soundsLike('Kivela'));
        self::assertSame('578000', $reading->soundsLikeDm('Kivela'));
    }

    private static function reading(string $text): TextRecordReading
    {
        preg_match('/^0 (?:@([^@]+)@ )?(\w+)/', $text, $match);

        return new TextRecordReading($match[1] !== '' ? $match[1] : $match[2], $match[2], $text, false, 120, 2026);
    }
}
