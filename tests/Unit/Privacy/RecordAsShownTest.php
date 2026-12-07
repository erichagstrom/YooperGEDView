<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Privacy;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Privacy\FactPrivacy;
use YooperGEDView\Privacy\PrivacySettings;
use YooperGEDView\Privacy\RecordAsShown;
use YooperGEDView\Privacy\RecordPrivacy;
use YooperGEDView\Privacy\ShownRecord;
use YooperGEDView\Privacy\Viewer;

/**
 * Every person here is made up. I1 is dead; I2 and I3 are alive. F1 is the family of I1 and I2 with the
 * child I3; F2 is the family I1 was a child of, with no parents known. Levels: 2 everyone, 1 members,
 * 0 administrators, -1 nobody.
 */
#[CoversClass(RecordAsShown::class)]
#[CoversClass(ShownRecord::class)]
final class RecordAsShownTest extends TestCase
{
    private const string DEAD = "0 @I1@ INDI\n1 NAME Old /Made-Up/\n1 SEX M\n1 BIRT\n2 DATE 1 JAN 1850\n1 DEAT Y\n1 OCCU made-up trade\n1 FAMC @F2@\n1 FAMS @F1@";

    private const string ALIVE = "0 @I2@ INDI\n1 NAME Young /Made-Up/\n2 GIVN Young\n1 _HNM made up\n1 SEX F\n1 BIRT\n2 DATE 3 MAR 1980\n1 FAMS @F1@\n2 NOTE made up\n1 FAMC @F2@";

    private const array RECORDS = [
        'I1' => self::DEAD,
        'I2' => self::ALIVE,
        'I3' => "0 @I3@ INDI\n1 NAME Child /Made-Up/\n1 FAMC @F1@",
        'F1' => "0 @F1@ FAM\n1 HUSB @I1@\n1 WIFE @I2@\n1 CHIL @I3@\n2 NOTE made up\n1 MARR\n2 DATE 5 MAY 1999",
        'F2' => "0 @F2@ FAM\n1 CHIL @I1@",
    ];

    private const array WORDS = ['private' => 'Private', 'person' => 'This person is private.', 'family' => 'This family is private.', 'media' => 'This media item is private.'];

    /**
     * @param array<string, mixed> $settings what differs from the settings PhpGedView ships
     */
    private function asShown(array $settings = [], ?Viewer $viewer = null): RecordAsShown
    {
        $viewer ??= new Viewer(1, '', 2, false, false, '');
        $settings = PrivacySettings::fromArray($settings);
        $tree = new FakeTree(self::RECORDS);
        $records = new RecordPrivacy($settings, true, $viewer, $tree, 2026);

        return new RecordAsShown(
            $settings,
            $records,
            new FactPrivacy($settings, $viewer, $records, $tree),
            static fn(string $word): bool => in_array($word, ['OCCU', 'SSN'], true),
            self::WORDS,
        );
    }

    public function testWhatIsNoRecordIsHandedBackAsItIs(): void
    {
        $shown = $this->asShown()->of('1 NAME made up');

        self::assertSame('1 NAME made up', $shown->text);
        self::assertSame('', $shown->id);
        self::assertNull($shown->heldBack);
        self::assertSame('', $this->asShown()->of('')->text);
    }

    public function testARecordThatIsShownAndHasNothingPrivateIsHandedBackAsItIs(): void
    {
        $shown = $this->asShown()->of(self::DEAD);

        self::assertSame(self::DEAD, $shown->text);
        self::assertSame('I1', $shown->id);
        self::assertNull($shown->heldBack, 'its facts were not looked at one by one');
    }

    public function testAFactTheTreeHidesByItsKindIsLeftOutAndHeldBack(): void
    {
        $shown = $this->asShown()->of(self::DEAD . "\n1 SSN 000-00-0000\n2 NOTE made up\n1 NOTE the last line");

        self::assertSame(self::DEAD . "\n1 NOTE the last line", $shown->text);
        self::assertSame("\n1 SSN 000-00-0000\n2 NOTE made up", $shown->heldBack);
    }

    public function testAnAdministratorIsHandedTheFactAndNothingIsHeldBack(): void
    {
        $record = self::DEAD . "\n1 SSN 000-00-0000";
        $shown = $this->asShown([], new Viewer(1, 'keeper', 0, true, true, ''))->of($record);

        self::assertSame($record, $shown->text);
        self::assertSame('', $shown->heldBack);
    }

    public function testAFactOrEventThatNamesAKindTheProgramKnowsIsThatKindOfFact(): void
    {
        // The first word of the kind is what counts.
        $known = "\n1 EVEN\n2 TYPE SSN\n2 PLAC Made-up Town\n1 FACT\n2 TYPE SSN of a made-up country";
        $unknown = "\n1 FACT\n2 TYPE Number SSN\n1 EVEN\n2 TYPE Made up";
        $shown = $this->asShown()->of(self::DEAD . $known . $unknown);

        self::assertSame(self::DEAD . $unknown, $shown->text);
        self::assertSame($known, $shown->heldBack);
    }

    public function testAKindNamedByAnotherFactThanAFactOrEventIsNotLookedAt(): void
    {
        $record = self::DEAD . "\n1 RESI\n2 TYPE SSN";

        self::assertSame($record, $this->asShown()->of($record)->text);
    }

    public function testAFactWhoseDetailsTheTreeHidesIsLeftOut(): void
    {
        $shown = $this->asShown(['global_facts' => ['OCCU' => ['details' => 1]]])->of(self::DEAD);

        self::assertStringNotContainsString('made-up trade', $shown->text);
        self::assertSame("\n1 OCCU made-up trade", $shown->heldBack);
    }

    public function testAFactTheTreeHidesInThisRecordIsLeftOut(): void
    {
        $settings = ['person_facts' => ['I1' => ['BIRT' => ['show' => 0]]]];

        self::assertStringNotContainsString('1850', $this->asShown($settings)->of(self::DEAD)->text);
        self::assertSame("\n1 BIRT\n2 DATE 1 JAN 1850", $this->asShown($settings)->of(self::DEAD)->heldBack);
    }

    public function testAFactWithARestrictionWrittenInItIsLeftOut(): void
    {
        $shown = $this->asShown()->of(self::DEAD . "\n1 RESI\n2 RESN confidential\n2 PLAC Made-up Town\n1 EDUC\n2 RESN locked");

        self::assertSame(self::DEAD . "\n1 EDUC\n2 RESN locked", $shown->text);
        self::assertSame("\n1 RESI\n2 RESN confidential\n2 PLAC Made-up Town", $shown->heldBack);
    }

    public function testWhatFollowsTheIdOnTheFirstLineIsKept(): void
    {
        $record = "0 @N1@ NOTE A made-up note\n1 CONT goes on\n1 SSN 000-00-0000";

        self::assertSame("0 @N1@ NOTE A made-up note\n1 CONT goes on", $this->asShown()->of($record)->text);
    }

    public function testAPrivatePersonIsCutDownToNameFamiliesAndSex(): void
    {
        $shown = $this->asShown()->of(self::ALIVE);

        self::assertSame(
            "0 @I2@ INDI\n1 NAME Young /Made-Up/\n2 GIVN Young\n1 _HNM made up\n1 FAMC @F2@\n1 SEX F\n1 NOTE This person is private.",
            $shown->text,
            'the family she is a wife in is private with her, and what hangs under a family line is never shown',
        );
        self::assertSame('I2', $shown->id);
        self::assertNull($shown->heldBack);
    }

    public function testAPrivatePersonWhoseNameMayNotBeShownIsCalledPrivate(): void
    {
        self::assertSame(
            "0 @I2@ INDI\n1 NAME Private\n1 FAMC @F2@\n1 SEX F\n1 NOTE This person is private.",
            $this->asShown(['SHOW_LIVING_NAMES' => 1])->of(self::ALIVE)->text,
        );
    }

    public function testATreeMayShowHowPrivatePeopleAreRelated(): void
    {
        $settings = ['SHOW_PRIVATE_RELATIONSHIPS' => true];

        self::assertSame(
            "0 @I2@ INDI\n1 NAME Young /Made-Up/\n2 GIVN Young\n1 _HNM made up\n1 FAMS @F1@\n1 FAMC @F2@\n1 SEX F\n1 NOTE This person is private.",
            $this->asShown($settings)->of(self::ALIVE)->text,
        );
        self::assertSame(
            "0 @F1@ FAM\n1 HUSB @I1@\n1 WIFE @I2@\n1 CHIL @I3@\n1 NOTE This family is private.",
            $this->asShown($settings)->of(self::RECORDS['F1'])->text,
        );
    }

    public function testAPrivateFamilyIsCutDownToItsMembersWhoAreShown(): void
    {
        self::assertSame(
            "0 @F1@ FAM\n1 HUSB @I1@\n1 NOTE This family is private.",
            $this->asShown()->of(self::RECORDS['F1'])->text,
        );
    }

    public function testAPrivateSourceMediaItemAndAnyOtherRecordSayOnlyThatTheyArePrivate(): void
    {
        $settings = ['person_privacy' => ['S1' => 0, 'M1' => 0, 'R1' => 0]];

        self::assertSame("0 @S1@ SOUR\n1 TITL Private", $this->asShown($settings)->of("0 @S1@ SOUR\n1 TITL A made-up register\n1 AUTH made up")->text);
        self::assertSame("0 @M1@ OBJE\n1 NOTE This media item is private.", $this->asShown($settings)->of("0 @M1@ OBJE\n1 FILE made-up.jpg")->text);
        self::assertSame("0 @R1@ REPO\n1 NOTE Private", $this->asShown($settings)->of("0 @R1@ REPO\n1 NAME A made-up archive")->text);
    }
}
