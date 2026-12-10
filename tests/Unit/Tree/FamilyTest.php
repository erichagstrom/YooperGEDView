<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Unit\Tree;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Tree\Facts;
use YooperGEDView\Tree\Family;
use YooperGEDView\Tree\GedcomLines;
use YooperGEDView\Tree\KnownFacts;

/**
 * What is expected is what PhpGedView 4.3.0's Family class read from the same texts (decision 261).
 */
#[CoversClass(Family::class)]
#[UsesClass(Facts::class)]
#[UsesClass(GedcomLines::class)]
#[UsesClass(KnownFacts::class)]
final class FamilyTest extends TestCase
{
    public function testThePartnersAreGivenById(): void
    {
        $family = new Family("0 @F1@ FAM\n1 HUSB @I1@\n1 WIFE @I2@\n1 HUSB @I3@");

        self::assertSame('I1', $family->husbandId());
        self::assertSame('I2', $family->wifeId());
    }

    public function testAFamilyWithoutAPartnerHasNone(): void
    {
        $family = new Family("0 @F1@ FAM\n1 HUSB I1\n2 WIFE @I2@");

        self::assertNull($family->husbandId());
        self::assertNull($family->wifeId());
    }

    public function testAPartnersIdIsWhatStandsBetweenTheFirstAndTheLastAt(): void
    {
        self::assertSame('I3@ @x', (new Family("0 @F1@ FAM\n1 HUSB @I3@ @x@"))->husbandId());
    }

    public function testTheChildrenAreGivenByIdInTheRecordsOrder(): void
    {
        $family = new Family("0 @F1@ FAM\n1 CHIL @I5@\n1 HUSB @I1@\n1 CHIL @I4@\n1 CHIL I8\n2 CHIL @I9@");

        self::assertSame(['I5', 'I4'], $family->childIds());
        self::assertSame([], (new Family('0 @F1@ FAM'))->childIds());
    }

    public function testAChildsLineIsFoundHoweverItIsSpacedAndWhereverItStands(): void
    {
        $family = new Family("0 @F1@ FAM\n1  CHIL  @ I7 @\n1 CHIL @@\n1 NOTE see 1 CHIL @I9@ there");

        self::assertSame(['I7', '', 'I9'], $family->childIds());
    }

    public function testTheNumberOfChildrenIsTheOneTheRecordGives(): void
    {
        self::assertSame('3', (new Family("0 @F1@ FAM\n1 CHIL @I5@\n1 NCHI 3"))->numberOfChildren());
        self::assertSame('03', (new Family("0 @F1@ FAM\n1 NCHI 03\n1 NCHI 4"))->numberOfChildren());
    }

    public function testElseItIsTheNumberOfLinesThatNameAChild(): void
    {
        self::assertSame('2', (new Family("0 @F1@ FAM\n1 CHIL @I5@\n1 NCHI three\n1 CHIL @I6@\n1  CHIL  @I7@"))->numberOfChildren());
        self::assertSame('0', (new Family('0 @F1@ FAM'))->numberOfChildren());
    }

    public function testADivorceAnAnnulmentOrASeparationEndsTheMarriage(): void
    {
        self::assertTrue((new Family("0 @F1@ FAM\n1 DIV\n2 DATE 1900"))->divorced());
        self::assertTrue((new Family("0 @F1@ FAM\n1 ANUL Y"))->divorced());
        self::assertTrue((new Family("0 @F1@ FAM\n1 _SEPR Y\n"))->divorced());
        // As PhpGedView: the line alone has to be followed by another.
        self::assertFalse((new Family("0 @F1@ FAM\n1 DIV"))->divorced());
        self::assertFalse((new Family("0 @F1@ FAM\n1 DIV N\n"))->divorced());
        self::assertFalse((new Family("0 @F1@ FAM\n1 MARR\n2 DIV Y\n"))->divorced());
    }

    public function testTheRecordCanSayTheTwoNeverMarried(): void
    {
        self::assertTrue((new Family("0 @F1@ FAM\n1 _NMR Y"))->notMarried());
        self::assertTrue((new Family("0 @F1@ FAM\n1 _NMR\n1 HUSB @I1@"))->notMarried());
        self::assertFalse((new Family("0 @F1@ FAM\n1 _NMR N"))->notMarried());
        self::assertFalse((new Family("0 @F1@ FAM\n1 MARR Y"))->notMarried());
    }

    public function testTheMarriageIsTheFirstWithTheLinesUnderIt(): void
    {
        $family = new Family("0 @F1@ FAM\n1 HUSB @I1@\n1 MARR\n2 DATE 12 JUN 1890\n2 PLAC Hancock, Michigan\n1 MARR\n2 DATE 1891\n");

        self::assertSame("1 MARR\n2 DATE 12 JUN 1890\n2 PLAC Hancock, Michigan", $family->marriageText());
        self::assertSame('', (new Family("0 @F1@ FAM\n1 MARB\n2 DATE 1890"))->marriageText());
    }

    public function testTheDatesAndPlacesOfItsEventsAreGivenAsWritten(): void
    {
        $family = new Family("0 @F1@ FAM\n1 MARR\n2 DATE 12 JUN 1890\n2 PLAC Hancock, Michigan\n3 ROMN Hankok\n1 EVEN\n2 TYPE MARR\n2 DATE 1891\n1 MARB\n2 PLAC Calumet");

        self::assertSame(['12 JUN 1890', '1891'], $family->dateTexts('MARR'));
        self::assertSame(['Hancock, Michigan', 'Hankok'], $family->placeTexts('MARR'));
        self::assertSame([''], $family->dateTexts('MARB'));
        self::assertSame(['Calumet'], $family->placeTexts('MARB'));
        self::assertSame([], $family->dateTexts('DIV'));
    }
}
