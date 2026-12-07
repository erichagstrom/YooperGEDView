<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Privacy;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Privacy\FactPrivacy;
use YooperGEDView\Privacy\PrivacySettings;
use YooperGEDView\Privacy\RecordPrivacy;
use YooperGEDView\Privacy\Viewer;

/**
 * Every person here is made up. I1 is dead and I2 is alive; they are the parents of F1. F2 has I1 for a
 * husband and no wife. Levels: 2 everyone, 1 members, 0 administrators, -1 nobody.
 */
#[CoversClass(FactPrivacy::class)]
final class FactPrivacyTest extends TestCase
{
    private const array RECORDS = [
        'I1' => "0 @I1@ INDI\n1 NAME Old /Made-Up/\n1 DEAT Y\n1 FAMS @F1@",
        'I2' => "0 @I2@ INDI\n1 NAME Young /Made-Up/\n1 FAMS @F1@",
        'F1' => "0 @F1@ FAM\n1 HUSB @I1@\n1 WIFE @I2@",
        'F2' => "0 @F2@ FAM\n1 HUSB @I1@",
        'S1' => "0 @S1@ SOUR\n1 TITL A made-up register",
    ];

    private static function visitor(): Viewer
    {
        return new Viewer(1, '', 2, false, false, '');
    }

    private static function member(string $ownRecord = ''): Viewer
    {
        return new Viewer(1, 'member', 1, false, true, $ownRecord);
    }

    private static function administrator(): Viewer
    {
        return new Viewer(1, 'keeper', 0, true, true, '');
    }

    /**
     * @param array<string, mixed> $settings what differs from the settings PhpGedView ships
     */
    private function rules(Viewer $viewer, array $settings = []): FactPrivacy
    {
        $settings = PrivacySettings::fromArray($settings);
        $tree = new FakeTree(self::RECORDS);

        return new FactPrivacy($settings, $viewer, new RecordPrivacy($settings, true, $viewer, $tree, 2026), $tree);
    }

    public function testAFactIsShownWhereTheRecordIs(): void
    {
        $rules = $this->rules(self::visitor());

        self::assertTrue($rules->showsFact('BIRT', 'I1'));
        self::assertFalse($rules->showsFact('BIRT', 'I2'));
        self::assertTrue($rules->showsFactDetails('BIRT', 'I1'));
        self::assertFalse($rules->showsFactDetails('BIRT', 'I2'));
    }

    public function testTheRecordIsAskedAboutAsTheKindItIsSaidToBe(): void
    {
        self::assertFalse($this->rules(self::visitor())->showsFact('MARR', 'F1', 'FAM'), 'the wife is alive');
        self::assertTrue($this->rules(self::visitor())->showsFact('MARR', 'F2', 'FAM'));
    }

    /** PhpGedView asks about the record as a person here, whatever it is. */
    public function testTheDetailsOfAFactOfAFamilyNotAskedAboutBeforeAreNotShownToAVisitor(): void
    {
        self::assertFalse($this->rules(self::visitor())->showsFactDetails('MARR', 'F2'));

        $asked = $this->rules(self::visitor());
        self::assertTrue($asked->showsFact('MARR', 'F2', 'FAM'));
        self::assertTrue($asked->showsFactDetails('MARR', 'F2'), 'what the family was first asked as is remembered');
    }

    public function testANameIsShownWhereOnlyTheNameOfThePersonIs(): void
    {
        self::assertTrue($this->rules(self::visitor())->showsFact('NAME', 'I2'));
        self::assertFalse($this->rules(self::visitor(), ['SHOW_LIVING_NAMES' => 1])->showsFact('NAME', 'I2'));
        self::assertTrue($this->rules(self::visitor(), ['SHOW_LIVING_NAMES' => 1])->showsFact('NAME', 'I1'));
    }

    public function testSocialSecurityNumbersAreForAdministratorsAsShipped(): void
    {
        self::assertFalse($this->rules(self::visitor())->showsFact('SSN', 'I1'));
        self::assertFalse($this->rules(self::member())->showsFact('SSN', 'I1'));
        self::assertTrue($this->rules(self::administrator())->showsFact('SSN', 'I1'));
    }

    public function testARuleForAKindOfFactHidesItInEveryRecord(): void
    {
        $settings = ['global_facts' => ['OCCU' => ['show' => 1]]];

        self::assertFalse($this->rules(self::visitor(), $settings)->showsFact('OCCU', 'I1'));
        self::assertTrue($this->rules(self::member(), $settings)->showsFact('OCCU', 'I1'));
        self::assertTrue($this->rules(self::visitor(), $settings)->showsFact('BIRT', 'I1'));
    }

    public function testARuleForAKindOfFactInOneRecordHidesItThere(): void
    {
        $settings = ['person_facts' => ['I1' => ['OCCU' => ['show' => 1]]]];

        self::assertFalse($this->rules(self::visitor(), $settings)->showsFact('OCCU', 'I1'));
        self::assertTrue($this->rules(self::visitor(), $settings)->showsFact('OCCU', 'F2', 'FAM'));
    }

    public function testARuleCanOnlyHide(): void
    {
        $settings = ['global_facts' => ['BIRT' => ['show' => 2, 'details' => 2]], 'person_facts' => ['I2' => ['BIRT' => ['show' => 2, 'details' => 2]]]];

        self::assertFalse($this->rules(self::visitor(), $settings)->showsFact('BIRT', 'I2'));
        self::assertFalse($this->rules(self::visitor(), $settings)->showsFactDetails('BIRT', 'I2'));
    }

    public function testWhatAFactSaysMayBeHiddenWhereTheFactIsShown(): void
    {
        $everywhere = $this->rules(self::visitor(), ['global_facts' => ['OCCU' => ['details' => 1]]]);
        self::assertTrue($everywhere->showsFact('OCCU', 'I1'));
        self::assertFalse($everywhere->showsFactDetails('OCCU', 'I1'));

        $here = $this->rules(self::visitor(), ['person_facts' => ['I1' => ['OCCU' => ['details' => 1]]]]);
        self::assertTrue($here->showsFact('OCCU', 'I1'));
        self::assertFalse($here->showsFactDetails('OCCU', 'I1'));
        self::assertTrue($this->rules(self::member(), ['person_facts' => ['I1' => ['OCCU' => ['details' => 1]]]])->showsFactDetails('OCCU', 'I1'));
    }

    public function testWhatAFactSaysIsNotShownWhereTheFactIsNot(): void
    {
        self::assertFalse($this->rules(self::visitor(), ['global_facts' => ['OCCU' => ['show' => 1, 'details' => 2]]])->showsFactDetails('OCCU', 'I1'));
    }

    public function testSourcesAreShownByTheirLevel(): void
    {
        self::assertTrue($this->rules(self::visitor())->showsFact('SOUR', 'I1'));
        self::assertFalse($this->rules(self::visitor(), ['SHOW_SOURCES' => 1])->showsFact('SOUR', 'I1'));
        self::assertTrue($this->rules(self::member(), ['SHOW_SOURCES' => 1])->showsFact('SOUR', 'I1'));
        self::assertTrue($this->rules(self::visitor(), ['SHOW_SOURCES' => 1])->showsFact('NOTE', 'I1'));
    }

    /**
     * @return iterable<string, array{string, Viewer, string, bool, bool}> the restriction, who asks, the record,
     *                                                                     whether it is kept from viewing, and from changing
     */
    public static function restrictions(): iterable
    {
        yield 'none, a visitor' => ['none', self::visitor(), 'I1', false, false];
        yield 'no restriction at all' => ['', self::visitor(), 'I1', false, false];
        yield 'confidential, a visitor' => ['confidential', self::visitor(), 'I1', true, false];
        yield 'confidential, the person themselves' => ['confidential', self::member('I1'), 'I1', true, false];
        yield 'confidential, an administrator' => ['confidential', self::administrator(), 'I1', false, false];
        yield 'written in capitals' => ['Confidential', self::visitor(), 'I1', true, false];
        yield 'privacy, a visitor' => ['privacy', self::visitor(), 'I1', true, true];
        yield 'privacy, another member' => ['privacy', self::member('I2'), 'I1', true, true];
        yield 'privacy, a member who is nobody in the tree' => ['privacy', self::member(), 'I1', true, true];
        yield 'privacy, the person themselves' => ['privacy', self::member('I1'), 'I1', false, false];
        yield 'privacy, an administrator' => ['privacy', self::administrator(), 'I1', false, false];
        yield 'privacy in a family, the husband' => ['privacy', self::member('I1'), 'F1', false, false];
        yield 'privacy in a family, the wife' => ['privacy', self::member('I2'), 'F1', false, false];
        yield 'privacy in a family, somebody else' => ['privacy', self::member('I2'), 'F2', true, true];
        yield 'privacy in a family, a visitor' => ['privacy', self::visitor(), 'F1', true, true];
        yield 'privacy in a family without a wife, a visitor' => ['privacy', self::visitor(), 'F2', true, true];
        yield 'privacy in a family without a wife, a member who is nobody in the tree' => ['privacy', self::member(), 'F2', true, true];
        yield 'privacy in a source that names a husband' => ['privacy', self::member('I1'), 'S1', true, true];
        yield 'locked, a visitor' => ['locked', self::visitor(), 'I1', false, true];
        yield 'locked, the person themselves' => ['locked', self::member('I1'), 'I1', false, false];
        yield 'locked in a family without a wife, a member who is nobody in the tree' => ['locked', self::member(), 'F2', false, true];
        yield 'locked, an administrator' => ['locked', self::administrator(), 'I1', false, false];
    }

    #[DataProvider('restrictions')]
    public function testARestrictionWrittenInAFactKeepsItFromSome(string $restriction, Viewer $viewer, string $id, bool $fromViewing, bool $fromChanging): void
    {
        $fact = "1 OCCU made up\n" . ($restriction === '' ? '' : '2 RESN ' . $restriction . "\n") . '2 PLAC Made-up Town';
        $rules = $this->rules($viewer);

        self::assertSame($fromViewing, $rules->keptFromViewing($id, $fact));
        self::assertSame($fromChanging, $rules->keptFromChanging($id, $fact));
    }

    public function testTheFirstRestrictionInWhatIsHandedOverDecides(): void
    {
        $record = "0 @M1@ OBJE\n1 FILE made-up.jpg\n2 RESN none\n1 NOTE made up\n2 RESN confidential";

        self::assertFalse($this->rules(self::visitor())->keptFromViewing('M1', $record));
    }
}
