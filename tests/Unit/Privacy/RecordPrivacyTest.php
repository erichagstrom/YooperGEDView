<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Privacy;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Privacy\PrivacySettings;
use YooperGEDView\Privacy\RecordPrivacy;
use YooperGEDView\Privacy\Viewer;

/**
 * Every person here is made up. The year is 2026. I1 is dead and I2 is alive; they are the parents of F1
 * and I3, alive, is their child. Levels: 2 everyone, 1 members, 0 administrators, -1 nobody.
 */
#[CoversClass(RecordPrivacy::class)]
final class RecordPrivacyTest extends TestCase
{
    private const array RECORDS = [
        'I1' => "0 @I1@ INDI\n1 NAME Old /Made-Up/\n1 BIRT\n2 DATE 1 JAN 1850\n1 DEAT\n2 DATE 2 FEB 1920\n1 FAMS @F1@",
        'I2' => "0 @I2@ INDI\n1 NAME Young /Made-Up/\n1 BIRT\n2 DATE 3 MAR 1980\n1 FAMS @F1@",
        'I3' => "0 @I3@ INDI\n1 NAME Child /Made-Up/\n1 BIRT\n2 DATE 4 APR 2005\n1 FAMC @F1@",
        'F1' => "0 @F1@ FAM\n1 HUSB @I1@\n1 WIFE @I2@\n1 CHIL @I3@",
        'F2' => "0 @F2@ FAM\n1 HUSB @I1@",
        'S1' => "0 @S1@ SOUR\n1 TITL A made-up register\n1 REPO @R1@",
        'S2' => "0 @S2@ SOUR\n1 TITL A made-up letter",
        'R1' => "0 @R1@ REPO\n1 NAME A made-up archive",
    ];

    private static function visitor(): Viewer
    {
        return new Viewer(1, '', 2, false, false, '');
    }

    /** Signed in, but not given access to this tree. */
    private static function user(): Viewer
    {
        return new Viewer(1, 'user', 1, false, false, '');
    }

    private static function member(string $ownRecord = 'I3'): Viewer
    {
        return new Viewer(1, 'member', 1, false, true, $ownRecord);
    }

    private static function administrator(): Viewer
    {
        return new Viewer(1, 'keeper', 0, true, true, '');
    }

    /**
     * @param array<string, mixed>  $settings what differs from the settings PhpGedView ships
     * @param array<string, string> $records  records that differ from, or are added to, the ones above
     */
    private function rules(Viewer $viewer, array $settings = [], array $records = [], ?FakeTree $tree = null): RecordPrivacy
    {
        return new RecordPrivacy(PrivacySettings::fromArray($settings), true, $viewer, $tree ?? new FakeTree($records + self::RECORDS), 2026);
    }

    public function testATreeThatDoesNotHideTheLivingShowsEverything(): void
    {
        $rules = new RecordPrivacy(PrivacySettings::fromArray(['SHOW_DEAD_PEOPLE' => -1, 'person_privacy' => ['I2' => -1]]), false, self::visitor(), new FakeTree(self::RECORDS), 2026);

        self::assertTrue($rules->showsDetails('I1'));
        self::assertTrue($rules->showsDetails('I2'));
        self::assertTrue($rules->showsName('I2'));
    }

    public function testNoRecordAtAllIsShown(): void
    {
        self::assertTrue($this->rules(self::visitor())->showsDetails(''));
        self::assertTrue($this->rules(self::visitor())->showsDetails('0'));
    }

    public function testAVisitorIsShownTheDeadAndNotTheLiving(): void
    {
        $rules = $this->rules(self::visitor());

        self::assertTrue($rules->showsDetails('I1'));
        self::assertFalse($rules->showsDetails('I2'));
    }

    public function testTheDeadAreShownByTheirLevel(): void
    {
        self::assertFalse($this->rules(self::visitor(), ['SHOW_DEAD_PEOPLE' => 1])->showsDetails('I1'));
        self::assertTrue($this->rules(self::user(), ['SHOW_DEAD_PEOPLE' => 1])->showsDetails('I1'));
        self::assertFalse($this->rules(self::user(), ['SHOW_DEAD_PEOPLE' => 0])->showsDetails('I1'));
    }

    public function testAVisitorIsNotShownTheLivingWhateverTheLevelForTheirNames(): void
    {
        self::assertFalse($this->rules(self::visitor(), ['SHOW_LIVING_NAMES' => 2])->showsDetails('I2'));
    }

    /** PhpGedView compares with "more than" here, where every other rule compares with "at least". */
    public function testAUserWithoutAccessIsShownTheLivingOnlyByALevelAboveTheUsers(): void
    {
        self::assertTrue($this->rules(self::user(), ['SHOW_LIVING_NAMES' => 2])->showsDetails('I2'));
        self::assertFalse($this->rules(self::user(), ['SHOW_LIVING_NAMES' => 1])->showsDetails('I2'));
    }

    public function testAMemberIsShownTheLivingByTheLevelForTheirNames(): void
    {
        self::assertTrue($this->rules(self::member(), ['SHOW_LIVING_NAMES' => 1])->showsDetails('I2'));
        self::assertFalse($this->rules(self::member(), ['SHOW_LIVING_NAMES' => 0])->showsDetails('I2'));
    }

    public function testAMemberIsShownTheDeadByTheirLevel(): void
    {
        self::assertTrue($this->rules(self::member(), ['SHOW_DEAD_PEOPLE' => 1])->showsDetails('I1'));
        self::assertFalse($this->rules(self::member(), ['SHOW_DEAD_PEOPLE' => 0])->showsDetails('I1'));
    }

    public function testARuleForARecordDecidesForAVisitor(): void
    {
        $rules = $this->rules(self::visitor(), ['person_privacy' => ['I1' => 1, 'I2' => 2]]);

        self::assertFalse($rules->showsDetails('I1'));
        self::assertTrue($rules->showsDetails('I2'));
    }

    public function testARuleForARecordDecidesForAMember(): void
    {
        $rules = $this->rules(self::member(), ['person_privacy' => ['I1' => 0, 'I2' => 1], 'SHOW_LIVING_NAMES' => 0]);

        self::assertFalse($rules->showsDetails('I1'));
        self::assertTrue($rules->showsDetails('I2'));
    }

    public function testARuleForAUserAndARecordComesBeforeTheRuleForTheRecord(): void
    {
        $rules = $this->rules(self::member(), ['user_privacy' => ['member' => ['I1' => 0, 'I2' => 1]], 'person_privacy' => ['I1' => 2, 'I2' => -1]]);

        self::assertFalse($rules->showsDetails('I1'));
        self::assertTrue($rules->showsDetails('I2'));
    }

    public function testARuleForAUserAndEveryRecordComesFirst(): void
    {
        $settings = ['user_privacy' => ['member' => ['all' => 0, 'I1' => 2]], 'person_privacy' => ['I1' => 2]];

        self::assertFalse($this->rules(self::member(), $settings)->showsDetails('I1'));
        self::assertFalse($this->rules(self::member(), $settings)->showsDetails('S2', 'SOUR'));
        self::assertTrue($this->rules(self::member(), ['user_privacy' => ['member' => ['all' => 1]]])->showsDetails('I2'));
    }

    public function testARuleForAnotherUserIsNotAsked(): void
    {
        self::assertTrue($this->rules(self::member(), ['user_privacy' => ['other' => ['all' => 0]]])->showsDetails('I1'));
    }

    public function testAnAdministratorIsShownTheLivingAndWhatIsRestricted(): void
    {
        $rules = $this->rules(self::administrator(), ['PRIVACY_BY_RESN' => true, 'SHOW_DEAD_PEOPLE' => -1], ['I2' => self::RECORDS['I2'] . "\n1 RESN confidential"]);

        self::assertTrue($rules->showsDetails('I1'));
        self::assertTrue($rules->showsDetails('I2'));
    }

    public function testARuleForARecordHidesItFromAnAdministratorToo(): void
    {
        self::assertFalse($this->rules(self::administrator(), ['person_privacy' => ['I1' => -1]])->showsDetails('I1'));
    }

    /**
     * @return iterable<string, array{string, Viewer, bool}>
     */
    public static function restrictions(): iterable
    {
        yield 'none, to a visitor' => ['none', self::visitor(), true];
        yield 'none, to a user without access' => ['none', self::user(), true];
        yield 'privacy, to a visitor' => ['privacy', self::visitor(), false];
        yield 'confidential, to a visitor' => ['confidential', self::visitor(), false];
        yield 'locked, to a visitor' => ['locked', self::visitor(), false];
        yield 'confidential, to a member' => ['confidential', self::member(), false];
        yield 'privacy, to a member' => ['privacy', self::member(), false];
        yield 'privacy, to the member whose record it is' => ['privacy', self::member('I2'), true];
        yield 'none, to a member, leaves it to the level for the living' => ['none', self::member(), true];
        yield 'locked, to a member, leaves it to the level for the living' => ['locked', self::member(), true];
        yield 'privacy, to a user without access whose record it is' => ['privacy', new Viewer(1, 'user', 1, false, false, 'I2'), false];
    }

    #[DataProvider('restrictions')]
    public function testARestrictionInTheRecordDecidesWhereTheTreeAsksForIt(string $restriction, Viewer $viewer, bool $shown): void
    {
        $records = ['I2' => self::RECORDS['I2'] . "\n1 RESN " . $restriction . "\n1 NOTE made up"];

        self::assertSame($shown, $this->rules($viewer, ['PRIVACY_BY_RESN' => true], $records)->showsDetails('I2'));
    }

    public function testARestrictionInTheRecordIsNotReadUnlessTheTreeAsksForIt(): void
    {
        $records = ['I1' => self::RECORDS['I1'] . "\n1 RESN confidential", 'I2' => self::RECORDS['I2'] . "\n1 RESN none"];
        $rules = $this->rules(self::visitor(), [], $records);

        self::assertTrue($rules->showsDetails('I1'));
        self::assertFalse($rules->showsDetails('I2'));
    }

    public function testARestrictionOnAFactIsNotARestrictionOnTheRecord(): void
    {
        $records = ['I1' => self::RECORDS['I1'] . "\n1 OCCU made up\n2 RESN confidential"];

        self::assertTrue($this->rules(self::visitor(), ['PRIVACY_BY_RESN' => true], $records)->showsDetails('I1'));
    }

    public function testWhereMembersAreShownOnlyRelativesTheLivingAreShownIfRelated(): void
    {
        $tree = new FakeTree(self::RECORDS + ['I4' => "0 @I4@ INDI\n1 NAME Stranger /Made-Up/"], related: ['I2']);
        $rules = $this->rules(self::member(), ['USE_RELATIONSHIP_PRIVACY' => true, 'SHOW_LIVING_NAMES' => -1], tree: $tree);

        self::assertTrue($rules->showsDetails('I2'));
        self::assertFalse($rules->showsDetails('I4'));
        self::assertTrue($rules->showsDetails('I3'), 'the member is shown their own record');
        self::assertSame([['I3', 'I2', true, 3], ['I3', 'I4', true, 3]], $tree->askedIfRelated);
    }

    public function testAMemberWhoIsNobodyInTheTreeIsShownNoneOfTheLivingThen(): void
    {
        $tree = new FakeTree(self::RECORDS, related: ['I2']);

        self::assertFalse($this->rules(self::member(''), ['USE_RELATIONSHIP_PRIVACY' => true], tree: $tree)->showsDetails('I2'));
        self::assertSame([], $tree->askedIfRelated);
    }

    public function testTheDeadAreShownByTheirLevelWhereMembersAreShownOnlyRelatives(): void
    {
        self::assertTrue($this->rules(self::member(), ['USE_RELATIONSHIP_PRIVACY' => true])->showsDetails('I1'));
        self::assertFalse($this->rules(self::member(), ['USE_RELATIONSHIP_PRIVACY' => true, 'SHOW_DEAD_PEOPLE' => 0])->showsDetails('I1'));
    }

    public function testAMemberMayChooseToBeShownOnlyRelativesAndHowFar(): void
    {
        $tree = new FakeTree(self::RECORDS, choices: ['relationship_privacy' => 'Y', 'max_relation_path' => '5']);
        $rules = $this->rules(self::member(), ['CHECK_MARRIAGE_RELATIONS' => false], tree: $tree);

        self::assertFalse($rules->showsDetails('I2'));
        self::assertSame([['I3', 'I2', false, 5]], $tree->askedIfRelated);
    }

    public function testTheRecentlyDeadAreKeptFromMembersOnlyWhereTheLevelForTheDeadIsTheirOwn(): void
    {
        $records = ['I1' => "0 @I1@ INDI\n1 BIRT\n2 DATE 1900\n1 DEAT\n2 DATE 1990"];
        $settings = ['USE_RELATIONSHIP_PRIVACY' => true, 'PRIVACY_BY_YEAR' => true];

        self::assertFalse($this->rules(self::member(), $settings + ['SHOW_DEAD_PEOPLE' => 1], $records)->showsDetails('I1'));
        self::assertTrue($this->rules(self::member(), $settings + ['SHOW_DEAD_PEOPLE' => 2], $records)->showsDetails('I1'));
    }

    /**
     * Nobody is taken to live beyond 120, so in 2026: a death up to 1931, a marriage up to 1921 and a birth
     * up to 1906 are too recent.
     *
     * @return iterable<string, array{string, bool}>
     */
    public static function howLongAgo(): iterable
    {
        yield 'died in 1930' => ["1 DEAT\n2 DATE 5 MAY 1930", true];
        yield 'died in 1931' => ["1 DEAT\n2 DATE 5 MAY 1931", false];
        yield 'died, nobody knows when' => ['1 DEAT Y', true];
        yield 'died between two years: the later one' => ["1 DEAT\n2 DATE BET 1925 AND 1935", false];
        yield 'a second death is not read' => ["1 DEAT\n2 PLAC Made-up Town\n1 DEAT\n2 DATE 1990", true];
        yield 'born in 1905' => ["1 BIRT\n2 DATE 1905\n1 DEAT Y", true];
        yield 'born in 1906' => ["1 BIRT\n2 DATE 1906\n1 DEAT Y", false];
        yield 'married in 1920' => ["1 DEAT Y\n1 MARR\n2 DATE 1920\n1 FAMS @F9@", true];
        yield 'married in 1921' => ["1 DEAT Y\n1 MARR\n2 DATE 1921\n1 FAMS @F9@", false];
        yield 'a marriage of somebody in no family is not read' => ["1 DEAT Y\n1 MARR\n2 DATE 1921", true];
        yield 'the date of another event is not read' => ["1 DEAT Y\n1 OCCU made up\n2 DATE 2000", true];
    }

    #[DataProvider('howLongAgo')]
    public function testATreeMayKeepTheRecentlyDeadFromVisitors(string $facts, bool $shown): void
    {
        $records = ['I1' => "0 @I1@ INDI\n1 NAME Old /Made-Up/\n" . $facts];

        self::assertSame($shown, $this->rules(self::visitor(), ['PRIVACY_BY_YEAR' => true], $records)->showsDetails('I1'));
        self::assertTrue($this->rules(self::visitor(), [], $records)->showsDetails('I1'), 'not unless the tree asks for it');
    }

    public function testAFamilyIsShownIfBothParentsAre(): void
    {
        $rules = $this->rules(self::visitor());

        self::assertFalse($rules->showsDetails('F1', 'FAM'), 'the wife is alive');
        self::assertTrue($rules->showsDetails('F2', 'FAM'), 'a parent who is not known hides nothing');
        self::assertTrue($rules->showsDetails('F9', 'FAM'), 'nor does a family that is not there');
        self::assertTrue($this->rules(self::member())->showsDetails('F1', 'FAM'));
    }

    public function testASourceIsShownByTheLevelForSources(): void
    {
        self::assertTrue($this->rules(self::visitor())->showsDetails('S2', 'SOUR'));
        self::assertFalse($this->rules(self::visitor(), ['SHOW_SOURCES' => 1])->showsDetails('S2', 'SOUR'));
        self::assertTrue($this->rules(self::user(), ['SHOW_SOURCES' => 1])->showsDetails('S2', 'SOUR'));
        self::assertTrue($this->rules(self::visitor())->showsDetails('S9', 'SOUR'), 'a source that is not there');
    }

    public function testASourceIsHiddenWithItsRepository(): void
    {
        self::assertTrue($this->rules(self::visitor())->showsDetails('S1', 'SOUR'));
        self::assertFalse($this->rules(self::visitor(), ['person_privacy' => ['R1' => 1]])->showsDetails('S1', 'SOUR'));
    }

    public function testARepositoryIsShownByTheLevelForSources(): void
    {
        self::assertTrue($this->rules(self::visitor())->showsDetails('R1', 'REPO'));
        self::assertFalse($this->rules(self::visitor(), ['SHOW_SOURCES' => 1])->showsDetails('R1', 'REPO'));
    }

    public function testAMediaItemIsShownIfEveryRecordItIsAttachedToIs(): void
    {
        $tree = new FakeTree(self::RECORDS, media: ['M1' => ['I1' => 'INDI', 'S2' => 'SOUR'], 'M2' => ['I1' => 'INDI', 'F1' => 'FAM'], 'M3' => []]);
        $rules = $this->rules(self::visitor(), tree: $tree);

        self::assertTrue($rules->showsDetails('M1', 'OBJE'));
        self::assertFalse($rules->showsDetails('M2', 'OBJE'));
        self::assertTrue($rules->showsDetails('M3', 'OBJE'));
    }

    public function testASharedNoteIsShownIfEveryRecordThatPointsToItIs(): void
    {
        $tree = new FakeTree(self::RECORDS, notes: ['N1' => ['I1'], 'N2' => ['I1', 'I2']]);
        $rules = $this->rules(self::visitor(), tree: $tree);

        self::assertTrue($rules->showsDetails('N1', 'NOTE'));
        self::assertFalse($rules->showsDetails('N2', 'NOTE'));
        self::assertTrue($rules->showsDetails('N3', 'NOTE'));
    }

    public function testARecordOfAnotherKindIsShown(): void
    {
        self::assertTrue($this->rules(self::visitor())->showsDetails('X1', 'SUBM'));
    }

    public function testAnAnswerIsRememberedByTheRecord(): void
    {
        $tree = new FakeTree(self::RECORDS);
        $rules = $this->rules(self::visitor(), tree: $tree);

        self::assertFalse($rules->showsDetails('I2'));
        self::assertFalse($rules->showsDetails('I2'));
        self::assertFalse($rules->showsDetails('I2', 'SUBM'), 'what it was first asked as decides');
        self::assertCount(1, $tree->askedIfDead);
        self::assertSame(1, $rules->decided());

        self::assertFalse($rules->showsDetails('F1', 'FAM'));
        self::assertSame(3, $rules->decided(), 'the family and its husband; the wife was remembered');
    }

    public function testWhoIsDeadIsKeptWithThePersonUnlessASitemapAsks(): void
    {
        $tree = new FakeTree(self::RECORDS);
        $rules = $this->rules(self::visitor(), tree: $tree);
        $rules->showsDetails('I1');
        $rules->showsDetails('I2', 'INDI', true);

        self::assertSame([[self::RECORDS['I1'], true], [self::RECORDS['I2'], false]], $tree->askedIfDead);
    }

    public function testTheNameOfSomebodyWhoIsShownIsShown(): void
    {
        self::assertTrue($this->rules(self::visitor(), ['SHOW_LIVING_NAMES' => -1])->showsName('I1'));
    }

    public function testTheNameOfTheLivingIsShownByItsLevel(): void
    {
        self::assertTrue($this->rules(self::visitor())->showsName('I2'));
        self::assertFalse($this->rules(self::visitor(), ['SHOW_LIVING_NAMES' => 1])->showsName('I2'));
        self::assertTrue($this->rules(self::user(), ['SHOW_LIVING_NAMES' => 1])->showsName('I2'));
    }

    public function testARuleForARecordDecidesAboutTheNameToo(): void
    {
        self::assertFalse($this->rules(self::visitor(), ['person_privacy' => ['I2' => 1]])->showsName('I2'));
        self::assertTrue($this->rules(self::visitor(), ['person_privacy' => ['I2' => 2], 'SHOW_LIVING_NAMES' => 1])->showsName('I2'));
    }

    public function testARuleForAUserDecidesAboutTheNameFirst(): void
    {
        $settings = ['person_privacy' => ['I2' => 1], 'SHOW_LIVING_NAMES' => 1];

        self::assertFalse($this->rules(self::member(), $settings + ['user_privacy' => ['member' => ['I2' => 0]]])->showsName('I2'));
        self::assertFalse($this->rules(self::member(), $settings + ['user_privacy' => ['member' => ['all' => 0, 'I2' => 1]]])->showsName('I2'));
    }

    public function testItKnowsTheSettingsItWasMadeFor(): void
    {
        $settings = PrivacySettings::defaults();
        $rules = new RecordPrivacy($settings, true, self::visitor(), new FakeTree(), 2026);

        self::assertTrue($rules->isFor($settings, true));
        self::assertFalse($rules->isFor($settings, false));
        self::assertFalse($rules->isFor(PrivacySettings::defaults(), true));
    }
}
