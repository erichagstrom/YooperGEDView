<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Unit\Site;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Site\InvalidSiteSettings;
use YooperGEDView\Site\SiteSettings;

#[CoversClass(SiteSettings::class)]
#[CoversClass(InvalidSiteSettings::class)]
final class SiteSettingsTest extends TestCase
{
    public function testAnEmptyEnvironmentIsASiteThatIsNotSetUp(): void
    {
        $variables = SiteSettings::fromEnvironment([])->variables();

        self::assertFalse($variables['CONFIGURED']);
        self::assertSame('mysql', $variables['DBTYPE']);
        self::assertSame('pgv_', $variables['TBLPREFIX']);
        self::assertSame('', $variables['PGV_SITE_URL']);
        self::assertFalse($variables['PGV_SMTP_ACTIVE']);
        self::assertSame('587', $variables['PGV_SMTP_PORT']);
        self::assertSame('tls', $variables['PGV_SMTP_SSL']);
        self::assertSame('20', $variables['MAX_VIEWS']);
        self::assertFalse($variables['USE_REGISTRATION_MODULE']);
    }

    public function testTheSettingsOfTheContainerImage(): void
    {
        $variables = SiteSettings::fromEnvironment([
            'DB_HOST' => 'db', 'DB_NAME' => 'tree', 'DB_USER' => 'tree', 'DB_PASSWORD' => ' kept as it is ',
            'SITE_URL' => 'https://tree.example.org/', 'SMTP_HOST' => 'mail.example.org', 'SMTP_PORT' => '465',
            'SMTP_SECURITY' => 'ssl', 'SMTP_USER' => 'tree@example.org', 'SMTP_PASSWORD' => 'p w', 'MAIL_FROM' => 'tree@example.org',
        ])->variables();

        self::assertTrue($variables['CONFIGURED']);
        self::assertSame(['mysql', 'db', '', 'tree', 'tree', ' kept as it is '], [
            $variables['DBTYPE'], $variables['DBHOST'], $variables['DBPORT'], $variables['DBNAME'], $variables['DBUSER'], $variables['DBPASS'],
        ]);
        self::assertSame('https://tree.example.org/', $variables['PGV_SITE_URL']);
        self::assertTrue($variables['PGV_SMTP_ACTIVE']);
        self::assertTrue($variables['PGV_SMTP_AUTH']);
        self::assertSame(['mail.example.org', '465', 'ssl', 'tree@example.org', 'p w', 'tree@example.org'], [
            $variables['PGV_SMTP_HOST'], $variables['PGV_SMTP_PORT'], $variables['PGV_SMTP_SSL'],
            $variables['PGV_SMTP_AUTH_USER'], $variables['PGV_SMTP_AUTH_PASS'], $variables['PGV_MAIL_FROM'],
        ]);
    }

    public function testAnSqliteDatabaseNeedsNoHost(): void
    {
        $variables = SiteSettings::fromEnvironment(['DB_TYPE' => 'sqlite', 'DB_NAME' => '/srv/tree/index/tree.sqlite', 'MAX_VIEWS' => '100000', 'DB_PREFIX' => 'tree_'])->variables();

        self::assertSame('tree_', $variables['TBLPREFIX']);

        self::assertTrue($variables['CONFIGURED']);
        self::assertSame('sqlite', $variables['DBTYPE']);
        self::assertSame('/srv/tree/index/tree.sqlite', $variables['DBNAME']);
        self::assertSame('100000', $variables['MAX_VIEWS']);
    }

    public function testAMailServerWithoutAUserIsUsedWithoutSigningIn(): void
    {
        $variables = SiteSettings::fromEnvironment(['SMTP_HOST' => '127.0.0.1', 'SMTP_SECURITY' => 'none'])->variables();

        self::assertTrue($variables['PGV_SMTP_ACTIVE']);
        self::assertFalse($variables['PGV_SMTP_AUTH']);
        self::assertSame('none', $variables['PGV_SMTP_SSL']);
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function refused(): iterable
    {
        yield 'an unknown kind of database' => [['DB_TYPE' => 'oracle', 'DB_NAME' => 'tree'], 'DB_TYPE'];
        yield 'a port that is not a number' => [['DB_NAME' => 'tree', 'DB_HOST' => 'db', 'DB_PORT' => '33o6'], 'DB_PORT'];
        yield 'a database with no host' => [['DB_NAME' => 'tree'], 'DB_HOST'];
        yield 'a name that starts another part of the connection text' => [['DB_NAME' => 'tree;unix_socket=/tmp/x', 'DB_HOST' => 'db'], 'DB_NAME'];
        yield 'a table prefix that would end the name of a table' => [['DB_PREFIX' => 'pgv_; DROP TABLE x'], 'DB_PREFIX'];
        yield 'an address that is not one' => [['SITE_URL' => 'family.example.net'], 'SITE_URL'];
        yield 'an address of another kind' => [['SITE_URL' => 'javascript://tree.example.org/'], 'SITE_URL'];
        yield 'an address with a question in it' => [['SITE_URL' => 'https://tree.example.org/?next=elsewhere'], 'SITE_URL'];
        yield 'an address with a name and password in it' => [['SITE_URL' => 'https://someone:secret@tree.example.org/'], 'SITE_URL'];
        yield 'an address with markup in it' => [['SITE_URL' => 'https://tree.example.org/"><script>'], 'SITE_URL'];
        yield 'a mail port that is not a number' => [['SMTP_PORT' => 'smtp'], 'SMTP_PORT'];
        yield 'an unknown kind of mail security' => [['SMTP_SECURITY' => 'starttls'], 'SMTP_SECURITY'];
        yield 'a sender that is not an address' => [['MAIL_FROM' => 'Tree <tree@example.org>, other@example.org'], 'MAIL_FROM'];
        yield 'a limit that is not a number' => [['MAX_VIEWS' => 'many'], 'MAX_VIEWS'];
    }

    /** @param array<string, string> $environment */
    #[DataProvider('refused')]
    public function testASettingTheSiteCannotRunWithIsRefusedByName(array $environment, string $names): void
    {
        try {
            SiteSettings::fromEnvironment($environment);
            self::fail('accepted');
        } catch (InvalidSiteSettings $refusal) {
            self::assertStringContainsString($names, $refusal->getMessage());
            foreach ($environment as $value) {
                self::assertStringNotContainsString($value, $refusal->getMessage(), 'the message does not repeat the value');
            }
        }
    }
}
