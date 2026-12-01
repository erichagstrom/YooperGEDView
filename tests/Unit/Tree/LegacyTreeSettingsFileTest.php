<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Tree;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Tree\LegacyTreeSettingsFile;
use YooperGEDView\Tree\TreeSettings;
use YooperGEDView\Tree\UnreadableTreeSettings;

#[CoversClass(LegacyTreeSettingsFile::class)]
final class LegacyTreeSettingsFileTest extends TestCase
{
    private const string GUARD = "<?php\nif (!defined('PGV_PHPGEDVIEW')) {\n\theader('HTTP/1.0 403 Forbidden');\n\texit;\n}\n";

    private const string OLDER_GUARD = "<?php\nif (stristr(\$_SERVER[\"SCRIPT_NAME\"], \"/\".basename(__FILE__))!==false) {\n\tprint \"Naughty, Naughty, Naughty!\";\n\texit;\n}\n";

    /**
     * @return array<string, bool|int|string>
     */
    private function read(string $php): array
    {
        return (new LegacyTreeSettingsFile())->read($php);
    }

    private function shipped(): string
    {
        return (string) file_get_contents(__DIR__ . '/../../../app/config_gedcom.php');
    }

    public function testTheFileTheProgramShipsIsReadInFull(): void
    {
        $settings = $this->read($this->shipped());

        // As many settings as the file has lines that give one a value.
        self::assertCount((int) preg_match_all('/^\$\w+\s*=/m', $this->shipped()), $settings);
        self::assertSame('english', $settings['LANGUAGE']);
        self::assertFalse($settings['REQUIRE_AUTHENTICATION']);
        self::assertSame('themes/standard/', $settings['THEME_DIR']);
        // A level, written in the file as the variable $PRIV_USER.
        self::assertSame(1, $settings['SHOW_NO_WATERMARK']);
        // Every one is a text, on or off, or a whole number, which is all a tree's settings can be.
        self::assertSame($settings, TreeSettings::fromArray([], $settings)->toArray());
    }

    public function testTheLinesThatAreNotSettingsArePassedOverInEitherKindOfFile(): void
    {
        $lines = "global \$PRIV_HIDE, \$PRIV_PUBLIC, \$PRIV_USER, \$PRIV_NONE;\n\$THEME_DIR = \"themes/ocean/\";\n"
            . "if (!\$MEDIA_FIREWALL_ROOTDIR) \$MEDIA_FIREWALL_ROOTDIR = \$INDEX_DIRECTORY;\n"
            . "if (substr (\$THEME_DIR, -1) != \"/\") \$THEME_DIR = \$THEME_DIR . \"/\";\n@set_time_limit(\$TIME_LIMIT);\n?>\n";

        foreach ([self::GUARD, self::OLDER_GUARD] as $guard) {
            self::assertSame(['THEME_DIR' => 'themes/ocean/'], $this->read($guard . $lines));
            self::assertSame(['THEME_DIR' => 'themes/ocean/'], $this->read(str_replace("\n", "\r\n", $guard . $lines)));
        }
    }

    public function testValuesOfEveryKindAreRead(): void
    {
        $settings = $this->read(
            self::GUARD . "\$A = \"text\";\n\$B = 'single';\n\$C = true;\n\$D = FALSE;\n\$E = 25;\n\$F = \$PRIV_NONE;\n\$G = PGV_PRIV_PUBLIC;\n\$H = \$PRIV_HIDE;\n",
        );

        self::assertSame(['A' => 'text', 'B' => 'single', 'C' => true, 'D' => false, 'E' => 25, 'F' => 0, 'G' => 2, 'H' => -1], $settings);
    }

    public function testATextIsReadAsPhpWouldReadIt(): void
    {
        $settings = $this->read(self::GUARD . "\$A = \"say \\\"hi\\\" for \\\$5\\\\ a\\tb \\q\";\n\$B = 'it\\'s a \\\\ and \\n';\n\$C = \"costs \$5\";\n");

        self::assertSame("say \"hi\" for \$5\\ a\tb \\q", $settings['A']);
        self::assertSame("it's a \\ and \\n", $settings['B']);
        self::assertSame('costs $5', $settings['C']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function whatPhpGedViewDoesNotWrite(): array
    {
        return [
            'a function call as a value' => ["\$A = phpinfo();\n"],
            'a function call on its own' => ["system('id');\n"],
            'code after a value, as the old page let a form put it' => ["\$A = \"x\"; system('id');\n"],
            'a text PHP would put a variable into' => ["\$A = \"{\$_GET['x']}\";\n"],
            'a text with a variable by name' => ["\$A = \"\$B\";\n"],
            'a text with a numbered escape' => ["\$A = \"\\x73ystem\";\n"],
            'backticks' => ["\$A = `id`;\n"],
            'an include' => ["include 'http://example.com/x';\n"],
            'two texts joined' => ["\$A = \"a\" . \"b\";\n"],
            'a value taken from the request' => ["\$A = \$_SERVER[\"SCRIPT_NAME\"];\n"],
            'a value taken from another setting' => ["\$A = \$B;\n"],
            'a list' => ["\$A = array();\n"],
            'a setting of a part of something' => ["\$A['x'] = \"y\";\n"],
            'a condition of its own' => ["if (\$A) \$B = \"x\";\n"],
            'the time limit line with something else in it' => ["@set_time_limit(system('id'));\n"],
            'a statement that does not end' => ["\$A = \"x\""],
            'a second guard' => ["if (!defined('X')) {\n\theader('x');\n\texit;\n}\n"],
        ];
    }

    #[DataProvider('whatPhpGedViewDoesNotWrite')]
    public function testAnythingPhpGedViewDoesNotWriteIsRefused(string $addition): void
    {
        $this->expectException(UnreadableTreeSettings::class);

        $this->read(self::GUARD . "\$LANGUAGE = \"english\";\n" . $addition);
    }
}
