<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Tree;

use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Tree\TreeSettings;
use YooperGEDView\Tree\TreeSettingsRepository;
use YooperGEDView\Tree\UnreadableTreeSettings;

#[CoversClass(TreeSettings::class)]
#[CoversClass(TreeSettingsRepository::class)]
#[CoversClass(UnreadableTreeSettings::class)]
final class TreeSettingsTest extends TestCase
{
    /** A few settings of each kind, as the program might ship them. */
    private const array DEFAULTS = [
        'LANGUAGE' => 'english',
        'META_TITLE' => '',
        'REQUIRE_AUTHENTICATION' => false,
        'SHOW_COUNTER' => true,
        'SHOW_NO_WATERMARK' => 1,
        'COMMON_NAMES_THRESHOLD' => '40',
    ];

    private PDO $database;

    private TreeSettingsRepository $repository;

    protected function setUp(): void
    {
        // The same columns as app/includes/db_schema/db_schema_17_18.php creates.
        $this->database = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->database->exec('CREATE TABLE pgv_tree_settings (gedcom_id INTEGER NOT NULL PRIMARY KEY, settings TEXT NOT NULL)');
        $this->repository = new TreeSettingsRepository($this->database, 'pgv_');
    }

    public function testWhatIsLeftOutHasItsDefaultAndTheRestIsKept(): void
    {
        $settings = TreeSettings::fromArray(['META_TITLE' => 'Our tree', 'REQUIRE_AUTHENTICATION' => true], self::DEFAULTS)->toArray();

        self::assertSame('Our tree', $settings['META_TITLE']);
        self::assertTrue($settings['REQUIRE_AUTHENTICATION']);
        self::assertSame('english', $settings['LANGUAGE']);
        self::assertSame(array_keys(self::DEFAULTS), array_keys($settings));
    }

    public function testANameThatIsNotASettingIsLeftOut(): void
    {
        $settings = TreeSettings::fromArray(['auto_prepend_file' => '/tmp/x', 'A_SETTING_OF_AN_OLDER_RELEASE' => 'yes'], self::DEFAULTS)->toArray();

        self::assertSame(self::DEFAULTS, $settings);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function valuesOfTheWrongKind(): array
    {
        return [
            'a text where on or off goes' => [['REQUIRE_AUTHENTICATION' => 'false']],
            'on where a text goes' => [['META_TITLE' => true]],
            'a text where a number goes' => [['SHOW_NO_WATERMARK' => '1; phpinfo()']],
            'a list where a text goes' => [['LANGUAGE' => ['english']]],
            'a text with a character no text has' => [['META_TITLE' => "a\0b"]],
            'a text far too long' => [['META_TITLE' => str_repeat('a', 60001)]],
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('valuesOfTheWrongKind')]
    public function testAValueOfTheWrongKindIsRefused(array $data): void
    {
        $this->expectException(InvalidArgumentException::class);

        TreeSettings::fromArray($data, self::DEFAULTS);
    }

    public function testAFileOfPhpGedViewMayWriteANumberAsTextOrTheOtherWayRound(): void
    {
        $settings = TreeSettings::fromLegacyFile(
            ['COMMON_NAMES_THRESHOLD' => 25, 'SHOW_NO_WATERMARK' => '2', 'SHOW_COUNTER' => '0', 'REQUIRE_AUTHENTICATION' => 1],
            self::DEFAULTS,
        )->toArray();

        self::assertSame('25', $settings['COMMON_NAMES_THRESHOLD']);
        self::assertSame(2, $settings['SHOW_NO_WATERMARK']);
        self::assertFalse($settings['SHOW_COUNTER']);
        self::assertTrue($settings['REQUIRE_AUTHENTICATION']);
    }

    public function testATextInTheOlderCharacterSetIsBroughtOver(): void
    {
        $settings = TreeSettings::fromLegacyFile(['META_TITLE' => "Bj\xF6rk"], self::DEFAULTS)->toArray();

        self::assertSame('Björk', $settings['META_TITLE']);
    }

    public function testAFileWithAValueThatCannotBeMadeToFitIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        TreeSettings::fromLegacyFile(['REQUIRE_AUTHENTICATION' => 'perhaps'], self::DEFAULTS);
    }

    public function testClosedSettingsAreTheDefaultsBehindASignIn(): void
    {
        self::assertSame(array_replace(self::DEFAULTS, ['REQUIRE_AUTHENTICATION' => true]), TreeSettings::closed(self::DEFAULTS)->toArray());
    }

    public function testATreeWithNothingSavedHasNoSettings(): void
    {
        self::assertNull($this->repository->find(1, self::DEFAULTS));
    }

    public function testSavedSettingsAreFoundAgainForThatTreeOnly(): void
    {
        $settings = TreeSettings::fromArray(['META_TITLE' => 'Björk & "söner" <b>', 'LANGUAGE' => "two\nlines \\ \$x"], self::DEFAULTS);
        $this->repository->save(1, $settings);

        self::assertSame($settings->toArray(), $this->repository->find(1, self::DEFAULTS)?->toArray());
        self::assertNull($this->repository->find(2, self::DEFAULTS));
    }

    public function testSavingAgainReplacesWhatWasThereAndDeletingRemovesIt(): void
    {
        $this->repository->save(1, TreeSettings::fromArray(['META_TITLE' => 'first'], self::DEFAULTS));
        $this->repository->save(1, TreeSettings::fromArray(['META_TITLE' => 'second'], self::DEFAULTS));

        self::assertSame('second', $this->repository->find(1, self::DEFAULTS)?->toArray()['META_TITLE']);
        self::assertSame(1, (int) $this->database->query('SELECT COUNT(*) FROM pgv_tree_settings')?->fetchColumn());

        $this->repository->delete(1);

        self::assertNull($this->repository->find(1, self::DEFAULTS));
    }

    public function testASettingTheProgramHasSinceAddedHasItsDefault(): void
    {
        $this->database->exec("INSERT INTO pgv_tree_settings VALUES (1, '{\"META_TITLE\":\"kept\"}')");

        $settings = $this->repository->find(1, self::DEFAULTS + ['A_NEW_SETTING' => 'its default'])?->toArray();

        self::assertSame('kept', $settings['META_TITLE'] ?? null);
        self::assertSame('its default', $settings['A_NEW_SETTING'] ?? null);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function whatMayNotBeInTheTable(): array
    {
        return [
            'not JSON' => ['<?php phpinfo();'],
            'JSON that is not a list of settings' => ['"all"'],
            'a setting of the wrong kind' => ['{"REQUIRE_AUTHENTICATION":"no"}'],
        ];
    }

    #[DataProvider('whatMayNotBeInTheTable')]
    public function testAStoredValueThatIsNotASetOfSettingsIsNotUsed(string $stored): void
    {
        $this->database->prepare('INSERT INTO pgv_tree_settings VALUES (1, ?)')->execute([$stored]);

        $this->expectException(UnreadableTreeSettings::class);

        $this->repository->find(1, self::DEFAULTS);
    }

    public function testATablePrefixWithAnythingElseInItIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new TreeSettingsRepository($this->database, 'pgv_; DROP TABLE x; --');
    }
}
