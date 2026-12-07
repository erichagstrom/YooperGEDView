<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Privacy;

use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Privacy\PrivacySettings;
use YooperGEDView\Privacy\PrivacySettingsRepository;
use YooperGEDView\Privacy\UnreadableSettings;

#[CoversClass(PrivacySettings::class)]
#[CoversClass(PrivacySettingsRepository::class)]
final class PrivacySettingsTest extends TestCase
{
    private const array CUSTOMISED = [
        'SHOW_LIVING_NAMES' => 1,
        'PRIVACY_BY_YEAR' => true,
        'MAX_ALIVE_AGE' => 110,
        'person_privacy' => ['I9' => 2, 'I2' => 0],
        'user_privacy' => ['member' => ['I7' => 0, 'all' => 1]],
        'global_facts' => ['OCCU' => ['show' => 1]],
        'person_facts' => ['I1' => ['BIRT' => ['details' => -1]]],
    ];

    private PDO $database;

    private PrivacySettingsRepository $repository;

    protected function setUp(): void
    {
        // The same columns as app/includes/db_schema/db_schema_16_17.php creates.
        $this->database = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->database->exec('CREATE TABLE pgv_privacy_settings (gedcom_id INTEGER NOT NULL PRIMARY KEY, settings TEXT NOT NULL)');
        $this->repository = new PrivacySettingsRepository($this->database, 'pgv_');
    }

    public function testTheDefaultsAreTheOnesPhpGedViewShips(): void
    {
        $defaults = PrivacySettings::defaults()->toArray();

        self::assertSame(2, $defaults['SHOW_DEAD_PEOPLE']);
        self::assertSame(2, $defaults['SHOW_LIVING_NAMES']);
        self::assertSame(1, $defaults['SHOW_RESEARCH_ASSISTANT']);
        self::assertSame(0, $defaults['SHOW_MULTISITE_SEARCH']);
        self::assertFalse($defaults['PRIVACY_BY_YEAR']);
        self::assertTrue($defaults['CHECK_MARRIAGE_RELATIONS']);
        self::assertSame(120, $defaults['MAX_ALIVE_AGE']);
        self::assertSame(3, $defaults['MAX_RELATION_PATH_LENGTH']);
        self::assertSame([], $defaults['person_privacy']);
        self::assertSame(['SSN' => ['show' => 0, 'details' => 0]], $defaults['global_facts']);
    }

    public function testANewTreeHidesTheNamesOfTheLivingFromVisitorsAndIsOtherwiseAsShipped(): void
    {
        $new = PrivacySettings::forNewTree()->toArray();

        self::assertSame(PrivacySettings::LEVELS['PGV_PRIV_USER'], $new['SHOW_LIVING_NAMES']);
        self::assertSame(PrivacySettings::defaults()->toArray(), array_replace($new, ['SHOW_LIVING_NAMES' => 2]));
    }

    public function testWhatIsLeftOutHasItsDefaultAndTheRestIsKept(): void
    {
        $settings = PrivacySettings::fromArray(self::CUSTOMISED)->toArray();

        self::assertSame(1, $settings['SHOW_LIVING_NAMES']);
        self::assertSame(2, $settings['SHOW_DEAD_PEOPLE']);
        self::assertTrue($settings['PRIVACY_BY_YEAR']);
        self::assertSame(110, $settings['MAX_ALIVE_AGE']);
        self::assertSame(['I9' => 2, 'I2' => 0], $settings['person_privacy']);
        self::assertSame(['member' => ['I7' => 0, 'all' => 1]], $settings['user_privacy']);
        // Rules for kinds of fact that are given replace the one PhpGedView ships.
        self::assertSame(['OCCU' => ['show' => 1]], $settings['global_facts']);
        self::assertSame(['I1' => ['BIRT' => ['details' => -1]]], $settings['person_facts']);
    }

    public function testSettingsComeBackFromTheirStoredFormUnchanged(): void
    {
        $stored = PrivacySettings::fromArray(self::CUSTOMISED)->toArray();

        self::assertSame($stored, PrivacySettings::fromArray($stored)->toArray());
    }

    public function testTheInheritedCodeGetsTheAgeAsText(): void
    {
        $globals = PrivacySettings::fromArray(self::CUSTOMISED)->forInheritedCode();

        self::assertSame('110', $globals['MAX_ALIVE_AGE']);
        self::assertSame(3, $globals['MAX_RELATION_PATH_LENGTH']);
        self::assertSame(['I9' => 2, 'I2' => 0], $globals['person_privacy']);
        self::assertSame(110, PrivacySettings::fromArray(self::CUSTOMISED)->maxAliveAge());
    }

    public function testASettingIsAskedForByName(): void
    {
        $settings = PrivacySettings::fromArray(self::CUSTOMISED);

        self::assertSame(1, $settings->levelOf('SHOW_LIVING_NAMES'));
        self::assertSame(2, $settings->levelOf('SHOW_DEAD_PEOPLE'));
        self::assertTrue($settings->isOn('PRIVACY_BY_YEAR'));
        self::assertFalse($settings->isOn('PRIVACY_BY_RESN'));
        self::assertSame(3, $settings->maxRelationPath());
    }

    public function testANameThatIsNotThatKindOfSettingIsRefused(): void
    {
        $settings = PrivacySettings::defaults();

        try {
            $settings->levelOf('PRIVACY_BY_YEAR');
            self::fail('A switch was taken for a level.');
        } catch (InvalidArgumentException) {
        }
        $this->expectException(InvalidArgumentException::class);
        $settings->isOn('SHOW_DEAD_PEOPLE');
    }

    public function testTheRulesForRecordsAndUsersAreAskedForOneAtATime(): void
    {
        $settings = PrivacySettings::fromArray(self::CUSTOMISED + ['MAX_RELATION_PATH_LENGTH' => 4]);

        self::assertSame(2, $settings->ruleForRecord('I9'));
        self::assertSame(0, $settings->ruleForRecord('I2'));
        self::assertNull($settings->ruleForRecord('I1'));
        self::assertSame(0, $settings->ruleForUser('member', 'I7'));
        self::assertSame(1, $settings->ruleForUser('member', 'all'));
        self::assertNull($settings->ruleForUser('member', 'I9'));
        self::assertNull($settings->ruleForUser('nobody', 'all'));
        self::assertSame(1, $settings->ruleForFact('OCCU', 'show'));
        self::assertNull($settings->ruleForFact('OCCU', 'details'));
        self::assertSame(-1, $settings->ruleForFactOf('I1', 'BIRT', 'details'));
        self::assertNull($settings->ruleForFactOf('I1', 'BIRT', 'show'));
        self::assertNull($settings->ruleForFactOf('I2', 'BIRT', 'details'));
        self::assertSame(['OCCU'], $settings->factsWithRules());
        self::assertSame(['SSN'], PrivacySettings::defaults()->factsWithRules());
        self::assertTrue($settings->hasFactRulesFor('I1'));
        self::assertFalse($settings->hasFactRulesFor('I2'));
        self::assertSame(4, $settings->maxRelationPath());
    }

    public function testClosedSettingsShowOnlyAdministratorsAnything(): void
    {
        $closed = PrivacySettings::closed()->toArray();

        foreach (['SHOW_DEAD_PEOPLE', 'SHOW_LIVING_NAMES', 'SHOW_SOURCES', 'ENABLE_CLIPPINGS_CART'] as $name) {
            self::assertSame(PrivacySettings::LEVELS['PGV_PRIV_NONE'], $closed[$name]);
        }
    }

    /**
     * @return array<string, array{array<array-key, mixed>}>
     */
    public static function whatIsNotASetOfSettings(): array
    {
        return [
            'a level that is not one' => [['SHOW_SOURCES' => 3]],
            'a level as text' => [['SHOW_SOURCES' => '2']],
            'code where a level goes' => [['SHOW_DEAD_PEOPLE' => 'PGV_PRIV_PUBLIC; phpinfo()']],
            'a switch that is not on or off' => [['PRIVACY_BY_YEAR' => 'yes']],
            'an age of nothing' => [['MAX_ALIVE_AGE' => 0]],
            'an age as text' => [['MAX_ALIVE_AGE' => '120']],
            'a name that is not a setting' => [['SHOW_EVERYTHING' => 2]],
            'rules that are not a list' => [['person_privacy' => 'I1']],
            'a rule with no level' => [['person_privacy' => ['I1' => 'everyone']]],
            'a record id with a quote in it' => [['person_privacy' => ["I1'] = 2; //" => 2]]],
            'a user name with markup in it' => [['user_privacy' => ['<b>' => ['I1' => 2]]]],
            'a kind of fact with code in it' => [['global_facts' => ['SSN;x' => ['show' => 0]]]],
            'a part of a fact that is neither' => [['global_facts' => ['SSN' => ['hide' => 0]]]],
            'a rule for a fact that is too shallow' => [['person_facts' => ['I1' => ['BIRT' => 0]]]],
        ];
    }

    /**
     * @param array<array-key, mixed> $data
     */
    #[DataProvider('whatIsNotASetOfSettings')]
    public function testWhatIsNotASetOfSettingsIsRefused(array $data): void
    {
        $this->expectException(InvalidArgumentException::class);

        PrivacySettings::fromArray($data);
    }

    public function testATreeWithNothingSavedHasNoSettings(): void
    {
        self::assertNull($this->repository->find(1));
    }

    public function testSavedSettingsAreFoundAgainForThatTreeOnly(): void
    {
        $settings = PrivacySettings::fromArray(self::CUSTOMISED);
        $this->repository->save(1, $settings);

        self::assertSame($settings->toArray(), $this->repository->find(1)?->toArray());
        self::assertNull($this->repository->find(2));
    }

    public function testSavingAgainReplacesWhatWasThere(): void
    {
        $this->repository->save(1, PrivacySettings::fromArray(self::CUSTOMISED));
        $this->repository->save(1, PrivacySettings::defaults());

        self::assertSame(PrivacySettings::defaults()->toArray(), $this->repository->find(1)?->toArray());
        self::assertSame(1, (int) $this->database->query('SELECT COUNT(*) FROM pgv_privacy_settings')?->fetchColumn());
    }

    public function testDeletedSettingsAreGone(): void
    {
        $this->repository->save(1, PrivacySettings::defaults());
        $this->repository->delete(1);

        self::assertNull($this->repository->find(1));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function whatMayNotBeInTheTable(): array
    {
        return [
            'not JSON' => ['<?php phpinfo();'],
            'JSON that is not a list of settings' => ['"all"'],
            'a setting that is not one' => ['{"SHOW_SOURCES":9}'],
            'a name that is not a setting' => ['{"auto_prepend_file":"x"}'],
        ];
    }

    #[DataProvider('whatMayNotBeInTheTable')]
    public function testAStoredValueThatIsNotASetOfSettingsIsNotUsed(string $stored): void
    {
        $this->database->prepare('INSERT INTO pgv_privacy_settings VALUES (1, ?)')->execute([$stored]);

        $this->expectException(UnreadableSettings::class);

        $this->repository->find(1);
    }

    public function testATablePrefixWithAnythingElseInItIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new PrivacySettingsRepository($this->database, 'pgv_; DROP TABLE x; --');
    }
}
