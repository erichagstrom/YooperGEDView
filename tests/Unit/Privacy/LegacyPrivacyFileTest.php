<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Privacy;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Privacy\LegacyPrivacyFile;
use YooperGEDView\Privacy\PrivacySettings;
use YooperGEDView\Privacy\UnreadableSettings;

#[CoversClass(LegacyPrivacyFile::class)]
final class LegacyPrivacyFileTest extends TestCase
{
    private const string GUARD = "<?php\nif (!defined('PGV_PHPGEDVIEW')) {\n\theader('HTTP/1.0 403 Forbidden');\n\texit;\n}\n";

    /** The guard of PhpGedView releases of about 2009, as it still stands in files kept through upgrades. */
    private const string OLDER_GUARD = "<?php\nif (stristr(\$_SERVER[\"SCRIPT_NAME\"], \"/\".basename(__FILE__))!==false) {\n\tprint \"Naughty, Naughty, Naughty!\";\n\texit;\n}\n\nglobal \$PRIV_HIDE, \$PRIV_PUBLIC, \$PRIV_USER, \$PRIV_NONE;\n";

    private const string SETTINGS = "\$PRIVACY_VERSION = \"3.2\";\n\$SHOW_LIVING_NAMES = \$PRIV_USER;\n\$MAX_ALIVE_AGE = \"100\";\n\$person_privacy = array();\n\$person_privacy['I7'] = \$PRIV_NONE;\n?>\n";

    private function read(string $php): PrivacySettings
    {
        return (new LegacyPrivacyFile())->read($php);
    }

    public function testTheFileTheProgramShipsGivesTheDefaults(): void
    {
        $shipped = (string) file_get_contents(__DIR__ . '/../../../app/privacy.php');

        self::assertSame(PrivacySettings::defaults()->toArray(), $this->read($shipped)->toArray());
    }

    /**
     * The fixture was written by the inherited settings page, before it stopped writing files: every kind of
     * setting changed, and a rule of each of the four kinds.
     */
    public function testAFileTheOldSettingsPageWroteIsReadInFull(): void
    {
        $settings = $this->read((string) file_get_contents(__DIR__ . '/../../fixtures/customised_priv.php.txt'))->toArray();

        self::assertSame(1, $settings['SHOW_LIVING_NAMES']);
        self::assertSame(1, $settings['SHOW_SOURCES']);
        self::assertSame(2, $settings['SHOW_DEAD_PEOPLE']);
        self::assertTrue($settings['PRIVACY_BY_YEAR']);
        self::assertFalse($settings['CHECK_MARRIAGE_RELATIONS']);
        self::assertSame(110, $settings['MAX_ALIVE_AGE']);
        self::assertSame(2, $settings['MAX_RELATION_PATH_LENGTH']);
        self::assertSame(['I9' => 2, 'I2' => 0], $settings['person_privacy']);
        self::assertSame(['member' => ['I7' => 0]], $settings['user_privacy']);
        self::assertSame(['SSN' => ['show' => 0, 'details' => 0], 'OCCU' => ['show' => 1]], $settings['global_facts']);
        self::assertSame(['I1' => ['BIRT' => ['details' => -1]]], $settings['person_facts']);
    }

    public function testLevelsNamedByTheOldVariablesAreUnderstood(): void
    {
        $settings = $this->read(self::GUARD . "global \$PRIV_HIDE, \$PRIV_PUBLIC, \$PRIV_USER, \$PRIV_NONE;\n\$SHOW_SOURCES = \$PRIV_USER;\n\$global_facts[\"SSN\"][\"show\"] = \$PRIV_HIDE;\n")->toArray();

        self::assertSame(1, $settings['SHOW_SOURCES']);
        self::assertSame(['SSN' => ['show' => -1]], $settings['global_facts']);
    }

    public function testAFileKeptSinceAnOlderReleaseIsReadPastItsOlderGuard(): void
    {
        $settings = $this->read(self::OLDER_GUARD . self::SETTINGS)->toArray();

        self::assertSame(1, $settings['SHOW_LIVING_NAMES']);
        self::assertSame(100, $settings['MAX_ALIVE_AGE']);
        self::assertSame(['I7' => 0], $settings['person_privacy']);
    }

    public function testLineEndingsOfEitherKindAreRead(): void
    {
        foreach ([self::GUARD, self::OLDER_GUARD] as $guard) {
            $settings = $this->read(str_replace("\n", "\r\n", $guard . self::SETTINGS))->toArray();

            self::assertSame(1, $settings['SHOW_LIVING_NAMES']);
            self::assertSame(['I7' => 0], $settings['person_privacy']);
        }
    }

    public function testTheOlderGuardGivesTheSameSettingsAsTheNewerOne(): void
    {
        self::assertSame($this->read(self::GUARD . self::SETTINGS)->toArray(), $this->read(self::OLDER_GUARD . self::SETTINGS)->toArray());
    }

    public function testAnEmptiedListOfRulesStaysEmpty(): void
    {
        $settings = $this->read(self::GUARD . "\$global_facts = array();\n")->toArray();

        self::assertSame([], $settings['global_facts']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function whatPhpGedViewDoesNotWrite(): array
    {
        return [
            'a function call as a value' => ["\$SHOW_SOURCES = phpinfo();\n"],
            'a function call on its own' => ["system('id');\n"],
            'code after a level, as the old page let a form put it' => ["\$SHOW_DEAD_PEOPLE = PGV_PRIV_PUBLIC; system('id');\n"],
            'a text PHP would work on' => ["\$MAX_ALIVE_AGE = \"{\${phpinfo()}}\";\n"],
            'backticks' => ["\$MAX_ALIVE_AGE = `id`;\n"],
            'an include' => ["include 'http://example.com/x';\n"],
            'a setting this program does not have' => ["\$auto_prepend_file = \"x\";\n"],
            'a level that is not one' => ["\$SHOW_SOURCES = 7;\n"],
            'a rule under a name with code in it' => ["\$person_privacy['I1\\'] = 2; //'] = PGV_PRIV_NONE;\n"],
            'a rule four deep' => ["\$person_facts['I1']['BIRT']['show']['x'] = PGV_PRIV_NONE;\n"],
            'a statement that does not end' => ["\$SHOW_SOURCES = PGV_PRIV_USER"],
            'a second guard' => ["if (!defined('X')) {\n\theader('x');\n\texit;\n}\n"],
            'the older guard after the newer one' => ["if (stristr(\$_SERVER[\"SCRIPT_NAME\"], \"/\".basename(__FILE__))!==false) {\n\tprint \"x\";\n\texit;\n}\n"],
            'the older guard with something else in it' => ["if (stristr(\$_SERVER[\"SCRIPT_NAME\"], \"/\".basename(__FILE__))!==false) {\n\tsystem('id');\n\texit;\n}\n"],
            'a use of what the older guard is made of' => ["\$MAX_ALIVE_AGE = __FILE__;\n"],
            'a print' => ["print \"x\";\n"],
            'the request where a value goes' => ["\$MAX_ALIVE_AGE = \$_SERVER[\"SCRIPT_NAME\"];\n"],
        ];
    }

    #[DataProvider('whatPhpGedViewDoesNotWrite')]
    public function testAnythingPhpGedViewDoesNotWriteIsRefused(string $addition): void
    {
        $this->expectException(UnreadableSettings::class);

        $this->read(self::GUARD . $addition);
    }
}
