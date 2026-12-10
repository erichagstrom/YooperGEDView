<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Console;

use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Console\CommandFailed;
use YooperGEDView\Console\Yooper;
use YooperGEDView\Database\ConnectionFactory;
use YooperGEDView\Log\AuditLogRepository;
use YooperGEDView\Log\SiteLog;
use YooperGEDView\Security\PasswordHasher;
use YooperGEDView\Security\PasswordPolicy;
use YooperGEDView\Security\PasswordReset;
use YooperGEDView\Security\PasswordResetRepository;
use YooperGEDView\Tests\Tree\RecordReimportTest;
use YooperGEDView\Tree\TreeCheck;
use YooperGEDView\Tree\TreeProblem;
use YooperGEDView\User\Administrator;
use YooperGEDView\User\AdministratorRepository;
use YooperGEDView\User\UserRepository;

#[CoversClass(Yooper::class)]
#[CoversClass(ConnectionFactory::class)]
#[CoversClass(Administrator::class)]
#[CoversClass(AdministratorRepository::class)]
#[CoversClass(UserRepository::class)]
#[CoversClass(PasswordPolicy::class)]
#[CoversClass(CommandFailed::class)]
#[CoversClass(SiteLog::class)]
#[CoversClass(AuditLogRepository::class)]
#[CoversClass(TreeCheck::class)]
#[CoversClass(TreeProblem::class)]
#[CoversClass(\YooperGEDView\Console\ProblemsFound::class)]
final class YooperTest extends TestCase
{
    private const string PASSWORD = 'a long enough password';
    private const int NOW = 1_700_000_000;

    private string $file;

    private string $output = '';

    /** The site's index folder, where its log is; null for a run that is not to be logged. */
    private ?string $indexFolder = null;

    private string $errors = '';

    protected function setUp(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'yooper');
        self::assertIsString($file);
        $this->file = $file;
    }

    protected function tearDown(): void
    {
        unlink($this->file);
        if ($this->indexFolder !== null && is_dir($this->indexFolder)) {
            array_map(unlink(...), glob($this->indexFolder . '/*') ?: []);
            rmdir($this->indexFolder);
        }
    }

    /**
     * Gives the run an index folder of its own, and so a log.
     */
    private function withLog(): void
    {
        $this->indexFolder = $this->file . '-index';
        mkdir($this->indexFolder);
    }

    private function log(): string
    {
        return (string) file_get_contents($this->indexFolder . '/pgv-' . date('Ym', self::NOW) . '.log');
    }

    /**
     * The user tables as app/includes/db_schema/db_schema_11_12.php creates them.
     */
    private function database(bool $withTables = true): PDO
    {
        $database = new PDO('sqlite:' . $this->file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        if ($withTables) {
            $database->exec(
                'CREATE TABLE IF NOT EXISTS pgv_user (user_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,'
                . ' user_name VARCHAR(32) NOT NULL, password VARCHAR(255) NOT NULL, UNIQUE (user_name))',
            );
            $database->exec(
                'CREATE TABLE IF NOT EXISTS pgv_user_setting (user_id INTEGER NOT NULL, setting_name VARCHAR(32) NOT NULL,'
                . ' setting_value VARCHAR(255) NOT NULL, PRIMARY KEY (user_id, setting_name))',
            );
        }

        return $database;
    }

    /**
     * @param list<string> $arguments
     * @param array<string, string>|null $environment
     */
    private function yooper(array $arguments, string $input = self::PASSWORD . "\n", ?array $environment = null): int
    {
        $in = fopen('php://memory', 'r+');
        $out = fopen('php://memory', 'r+');
        $err = fopen('php://memory', 'r+');
        self::assertIsResource($in);
        self::assertIsResource($out);
        self::assertIsResource($err);
        fwrite($in, $input);
        rewind($in);

        $code = (new Yooper(self::NOW, $this->indexFolder))->run(
            $arguments,
            $environment ?? ['DB_TYPE' => 'sqlite', 'DB_NAME' => $this->file],
            $in,
            $out,
            $err,
        );
        $this->output = (string) stream_get_contents($out, null, 0);
        $this->errors = (string) stream_get_contents($err, null, 0);

        return $code;
    }

    /**
     * @return array<string, string>
     */
    private function settings(PDO $database): array
    {
        $rows = $database->query('SELECT setting_name, setting_value FROM pgv_user_setting ORDER BY setting_name');
        self::assertNotFalse($rows);
        /** @var array<string, string> $settings */
        $settings = $rows->fetchAll(PDO::FETCH_KEY_PAIR);

        return $settings;
    }

    public function testInstallCreatesAVerifiedAdministratorWhoseHashMatchesThePassword(): void
    {
        $database = $this->database();

        $code = $this->yooper(['install', 'anna', '--email=anna@example.org', '--first-name=Anna', '--last-name=Maki']);

        self::assertSame(Yooper::OK, $code, $this->errors);
        self::assertStringContainsString('Administrator "anna" created', $this->output);
        $hash = $database->query("SELECT password FROM pgv_user WHERE user_name = 'anna'");
        self::assertNotFalse($hash);
        self::assertTrue((new PasswordHasher())->verify(self::PASSWORD, (string) $hash->fetchColumn()));
        $settings = $this->settings($database);
        self::assertSame('Y', $settings['canadmin']);
        self::assertSame('yes', $settings['verified']);
        self::assertSame('yes', $settings['verified_by_admin']);
        self::assertSame('anna@example.org', $settings['email']);
        self::assertSame('Anna', $settings['firstname']);
        self::assertSame('Maki', $settings['lastname']);
        self::assertSame((string) self::NOW, $settings['reg_timestamp']);
        self::assertCount(18, $settings);
    }

    public function testThePasswordIsNotShown(): void
    {
        $this->database();

        $this->yooper(['install', 'anna', '--email=anna@example.org']);

        self::assertStringNotContainsString(self::PASSWORD, $this->output . $this->errors);
    }

    public function testASecondAdministratorIsNotCreatedThisWay(): void
    {
        $database = $this->database();
        self::assertSame(Yooper::OK, $this->yooper(['install', 'anna', '--email=anna@example.org']));

        $code = $this->yooper(['install', 'bertil', '--email=bertil@example.org']);

        self::assertSame(Yooper::FAILED, $code);
        self::assertStringContainsString('already has an administrator', $this->errors);
        $count = $database->query('SELECT COUNT(*) FROM pgv_user');
        self::assertNotFalse($count);
        self::assertSame(1, (int) $count->fetchColumn());
    }

    public function testAUserNameAlreadyInUseIsRefused(): void
    {
        $this->database()->exec("INSERT INTO pgv_user (user_name, password) VALUES ('anna', 'x')");

        self::assertSame(Yooper::FAILED, $this->yooper(['install', 'anna', '--email=anna@example.org']));
        self::assertStringContainsString('already a user called "anna"', $this->errors);
    }

    public function testAShortOrMissingPasswordIsRefusedAndNothingIsCreated(): void
    {
        $database = $this->database();

        self::assertSame(Yooper::FAILED, $this->yooper(['install', 'anna', '--email=anna@example.org'], "short\n"));
        self::assertSame(Yooper::FAILED, $this->yooper(['install', 'anna', '--email=anna@example.org'], ''));

        self::assertStringContainsString('at least 12 characters', $this->errors);
        self::assertStringContainsString('standard input', $this->errors);
        $count = $database->query('SELECT COUNT(*) FROM pgv_user');
        self::assertNotFalse($count);
        self::assertSame(0, (int) $count->fetchColumn());
    }

    public function testADatabaseWithoutTablesGetsAPlainAnswer(): void
    {
        $this->database(false);

        self::assertSame(Yooper::FAILED, $this->yooper(['install', 'anna', '--email=anna@example.org']));
        self::assertStringContainsString('Open the site in a browser once', $this->errors);
    }

    /**
     * @return array<string, array{list<string>, string}>
     */
    public static function wrongUse(): array
    {
        return [
            'no user name' => [['install', '--email=a@example.org'], 'No user name given'],
            'no mail address' => [['install', 'anna'], 'No mail address given'],
            'not a mail address' => [['install', 'anna', '--email=anna'], 'is not a mail address'],
            'two user names' => [['install', 'anna', 'bertil', '--email=a@example.org'], 'Only one user name'],
            'an unknown option' => [['install', 'anna', '--email=a@example.org', '--admin=yes'], 'Unknown option --admin'],
            'an option without a value' => [['install', 'anna', '--email'], 'Options are written --name=value'],
            'a user name with markup' => [['install', '<b>anna', '--email=a@example.org'], 'A user name is 1 to 32 characters'],
            'a user name that is too long' => [['install', str_repeat('a', 33), '--email=a@example.org'], 'A user name is'],
            'a name with markup' => [['install', 'anna', '--email=a@example.org', '--first-name=<i>'], 'A name is 1 to 100'],
            'an unknown command' => [['upgrade'], 'Unknown command "upgrade"'],
        ];
    }

    /**
     * @param list<string> $arguments
     */
    #[DataProvider('wrongUse')]
    public function testWrongUseIsExplainedAndNothingIsTouched(array $arguments, string $message): void
    {
        self::assertSame(Yooper::WRONG_USE, $this->yooper($arguments, self::PASSWORD . "\n", []));
        self::assertStringContainsString($message, $this->errors);
        self::assertStringContainsString('Usage: bin/yooper install', $this->errors);
    }

    public function testWithoutArgumentsTheUsageIsShown(): void
    {
        self::assertSame(Yooper::WRONG_USE, $this->yooper([]));
        self::assertStringContainsString('Usage: bin/yooper install', $this->output);
        self::assertSame(Yooper::OK, $this->yooper(['--help']));
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function unusableSettings(): array
    {
        return [
            'no database name' => [[], 'DB_NAME is not set'],
            'an unknown kind of database' => [['DB_TYPE' => 'oracle', 'DB_NAME' => 'x'], 'DB_TYPE must be'],
            'no host' => [['DB_NAME' => 'x'], 'DB_HOST is not set'],
            'a port that is not a number' => [['DB_NAME' => 'x', 'DB_HOST' => 'db', 'DB_PORT' => 'abc'], 'DB_PORT must be a number'],
            'a host that adds settings' => [['DB_NAME' => 'x', 'DB_HOST' => 'db;unix_socket=/tmp/x'], 'may not hold a semicolon'],
            'no SQLite file' => [['DB_TYPE' => 'sqlite', 'DB_NAME' => '/nonexistent/site.sqlite'], 'There is no SQLite database'],
            'a table prefix with other characters' => [['DB_TYPE' => 'sqlite', 'DB_NAME' => __FILE__, 'DB_PREFIX' => 'a b'], 'A table prefix may hold only'],
        ];
    }

    /**
     * @param array<string, string> $environment
     */
    #[DataProvider('unusableSettings')]
    public function testUnusableDatabaseSettingsAreExplained(array $environment, string $message): void
    {
        self::assertSame(Yooper::FAILED, $this->yooper(['install', 'anna', '--email=anna@example.org'], self::PASSWORD . "\n", $environment));
        self::assertStringContainsString($message, $this->errors);
    }

    public function testAnotherTablePrefixMeansOtherTables(): void
    {
        $environment = ['DB_TYPE' => 'sqlite', 'DB_NAME' => $this->file, 'DB_PREFIX' => 'other_'];
        $this->database();

        self::assertSame(Yooper::FAILED, $this->yooper(['install', 'anna', '--email=anna@example.org'], self::PASSWORD . "\n", $environment));
        self::assertStringContainsString('no tables yet', $this->errors);
    }

    private function storedHash(PDO $database, string $userName): string
    {
        $hash = $database->prepare('SELECT password FROM pgv_user WHERE user_name = ?');
        $hash->execute([$userName]);

        return (string) $hash->fetchColumn();
    }

    /**
     * A site with the user "anna", who has an old password, and the table of one-time links as
     * app/includes/db_schema/db_schema_15_16.php creates it.
     */
    private function siteWithAnna(): PDO
    {
        $database = $this->database();
        $database->exec("INSERT INTO pgv_user (user_name, password) VALUES ('anna', 'as-it-was')");
        $database->exec(
            'CREATE TABLE pgv_password_reset (token_hash VARCHAR(64) NOT NULL PRIMARY KEY, user_id INTEGER NOT NULL,'
            . ' created_time INTEGER NOT NULL)',
        );

        return $database;
    }

    /**
     * @return array<string, string>
     */
    private function withSite(string $address = 'https://tree.example.org/'): array
    {
        return ['DB_TYPE' => 'sqlite', 'DB_NAME' => $this->file, 'SITE_URL' => $address];
    }

    public function testPasswordLinkPrintsALinkOnTheSitesOwnAddressThatLeadsToTheUser(): void
    {
        $database = $this->siteWithAnna();
        $database->exec("INSERT INTO pgv_user_setting VALUES (1, 'verified', 'yes'), (1, 'verified_by_admin', 'yes')");

        $code = $this->yooper(['password-link', 'anna'], '', $this->withSite());

        self::assertSame(Yooper::OK, $code, $this->errors);
        self::assertSame(1, preg_match('~^  https://tree\.example\.org/login_register\.php\?action=resetpw&token=([0-9a-f]{64})$~m', $this->output, $match));
        $reset = new PasswordReset(new PasswordResetRepository($database, 'pgv_'));
        self::assertSame(1, $reset->userFor($match[1], self::NOW + 24 * 3600));
        self::assertNull($reset->userFor($match[1], self::NOW + 24 * 3600 + 1));
        self::assertStringContainsString('until ' . gmdate('j F Y, H:i', self::NOW + 24 * 3600) . ' UTC', $this->output);
        // Nothing about the account changes until the link is used, and the link itself is not kept.
        self::assertSame('as-it-was', $this->storedHash($database, 'anna'));
        self::assertSame(0, (int) $database->query("SELECT COUNT(*) FROM pgv_password_reset WHERE token_hash = '" . $match[1] . "'")?->fetchColumn());
    }

    public function testPasswordLinkWarnsWhenTheAccountIsNotApprovedAndStillMakesTheLink(): void
    {
        $database = $this->siteWithAnna();
        $database->exec("INSERT INTO pgv_user_setting VALUES (1, 'verified', 'yes'), (1, 'verified_by_admin', 'no')");

        self::assertSame(Yooper::OK, $this->yooper(['password-link', 'anna'], '', $this->withSite()), $this->errors);

        self::assertStringContainsString('! The account of "anna" is not approved yet', $this->output);
        self::assertStringContainsString('--approve', $this->output);
        self::assertMatchesRegularExpression('~resetpw&token=[0-9a-f]{64}$~m', $this->output);
        self::assertSame('no', $this->settings($database)['verified_by_admin']);
    }

    public function testPasswordLinkWithApproveApprovesTheAccount(): void
    {
        $database = $this->siteWithAnna();

        self::assertSame(Yooper::OK, $this->yooper(['password-link', 'anna', '--approve'], '', $this->withSite()), $this->errors);

        self::assertStringContainsString('It is now, so they can sign in once they have chosen a password.', $this->output);
        self::assertStringNotContainsString('!', $this->output);
        self::assertSame('yes', $this->settings($database)['verified']);
        self::assertSame('yes', $this->settings($database)['verified_by_admin']);
        self::assertTrue((new UserRepository($database, 'pgv_'))->maySignIn(1));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function accountsThatMaySignIn(): array
    {
        return [
            'confirmed and approved' => ["(1, 'verified', 'yes'), (1, 'verified_by_admin', 'yes')"],
            'an administrator, approved or not' => ["(1, 'canadmin', 'Y')"],
        ];
    }

    #[DataProvider('accountsThatMaySignIn')]
    public function testPasswordLinkSaysNothingOfApprovalForAnAccountThatMaySignIn(string $settings): void
    {
        $database = $this->siteWithAnna();
        $database->exec('INSERT INTO pgv_user_setting VALUES ' . $settings);
        $before = $this->settings($database);

        self::assertSame(Yooper::OK, $this->yooper(['password-link', 'anna', '--approve'], '', $this->withSite()), $this->errors);

        self::assertStringNotContainsString('approved', $this->output);
        self::assertSame($before, $this->settings($database));
    }

    public function testWhatIsDoneOnTheCommandLineIsNotedInTheSitesLog(): void
    {
        $this->siteWithAnna();
        $this->withLog();

        self::assertSame(Yooper::OK, $this->yooper(['password-link', 'anna', '--approve', '--hours=48'], '', $this->withSite()), $this->errors);
        self::assertSame(Yooper::OK, $this->yooper(['set-password', 'anna']), $this->errors);

        $log = $this->log();
        self::assertStringContainsString(date('d.m.Y H:i:s', self::NOW) . ' - cli - bin/yooper - User anna was approved on the command line (password-link --approve)', $log);
        self::assertStringContainsString(' - A link for choosing a new password was made for user anna on the command line (password-link), good for 48 hours', $log);
        self::assertStringContainsString(' - Password of user anna was set on the command line (set-password)', $log);
        self::assertSame(3, substr_count($log, "\n"));
        // Neither the link nor the password is in the log.
        self::assertDoesNotMatchRegularExpression('/[0-9a-f]{64}/', $log);
        self::assertStringNotContainsString(self::PASSWORD, $log);
        self::assertStringNotContainsString('could not be noted', $this->output);
    }

    public function testTwoFactorOffRemovesTheKeyEndsTheUsersSessionsAndIsNoted(): void
    {
        $database = $this->siteWithAnna();
        $this->withLog();
        $database->exec("INSERT INTO pgv_user_setting (user_id, setting_name, setting_value) VALUES (1, 'totp_key', 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ')");
        $database->exec("INSERT INTO pgv_user_setting (user_id, setting_name, setting_value) VALUES (1, 'totp_step', '56666667')");
        $database->exec("INSERT INTO pgv_user_setting (user_id, setting_name, setting_value) VALUES (1, 'totp_recovery', '[]')");
        $database->exec("INSERT INTO pgv_user_setting (user_id, setting_name, setting_value) VALUES (1, 'session_mark', 'before')");

        self::assertSame(Yooper::OK, $this->yooper(['two-factor-off', 'anna']), $this->errors);

        $settings = $this->settings($database);
        self::assertArrayNotHasKey('totp_key', $settings);
        self::assertArrayNotHasKey('totp_step', $settings);
        self::assertArrayNotHasKey('totp_recovery', $settings);
        self::assertNotSame('before', $settings['session_mark']);
        self::assertStringContainsString('Two-step sign-in is off for "anna"', $this->output);
        self::assertStringContainsString(' - Two-step sign-in of user anna was turned off on the command line (two-factor-off)', $this->log());
    }

    public function testTwoFactorOffChangesNothingForAUserWhoDoesNotUseIt(): void
    {
        $database = $this->siteWithAnna();
        $database->exec("INSERT INTO pgv_user_setting (user_id, setting_name, setting_value) VALUES (1, 'session_mark', 'before')");

        self::assertSame(Yooper::OK, $this->yooper(['two-factor-off', 'anna']), $this->errors);

        self::assertSame(['session_mark' => 'before'], $this->settings($database));
        self::assertStringContainsString('is not on for "anna"', $this->output);
    }

    public function testTwoFactorOffForAUserWhoIsNotThereFails(): void
    {
        $this->siteWithAnna();

        self::assertSame(Yooper::FAILED, $this->yooper(['two-factor-off', 'nobody']));
        self::assertStringContainsString('There is no user called "nobody"', $this->errors);
    }

    public function testWhatIsDoneOnTheCommandLineIsAlsoInTheTableTheAuditPageReads(): void
    {
        $database = $this->siteWithAnna();
        $database->exec(
            'CREATE TABLE pgv_audit_log (audit_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, log_time INTEGER NOT NULL,'
            . ' user_name VARCHAR(64) NOT NULL, ip_address VARCHAR(45) NOT NULL, action VARCHAR(500) NOT NULL)',
        );

        self::assertSame(Yooper::OK, $this->yooper(['password-link', 'anna', '--approve'], '', $this->withSite()), $this->errors);
        self::assertSame(Yooper::OK, $this->yooper(['set-password', 'anna']), $this->errors);

        $entries = (new AuditLogRepository($database, 'pgv_'))->newest(10);
        self::assertSame(
            [
                'Password of user anna was set on the command line (set-password)',
                'A link for choosing a new password was made for user anna on the command line (password-link), good for 24 hours',
                'User anna was approved on the command line (password-link --approve)',
            ],
            array_column($entries, 'what'),
        );
        self::assertSame(['bin/yooper'], array_values(array_unique(array_column($entries, 'who'))));
        self::assertSame(['cli'], array_values(array_unique(array_column($entries, 'address'))));
        self::assertSame(self::NOW, $entries[0]['time']);
    }

    public function testAnApprovalThatWasNotNeededIsNotLoggedAsOne(): void
    {
        $database = $this->siteWithAnna();
        $database->exec("INSERT INTO pgv_user_setting VALUES (1, 'verified', 'yes'), (1, 'verified_by_admin', 'yes')");
        $this->withLog();

        self::assertSame(Yooper::OK, $this->yooper(['password-link', 'anna', '--approve'], '', $this->withSite()), $this->errors);

        self::assertStringNotContainsString('approved', $this->log());
    }

    public function testWithNoLogToWriteToTheCommandStillWorksAndSaysSo(): void
    {
        $this->siteWithAnna();
        $this->indexFolder = $this->file . '-not-there';

        self::assertSame(Yooper::OK, $this->yooper(['password-link', 'anna'], '', $this->withSite()), $this->errors);

        self::assertMatchesRegularExpression('~resetpw&token=[0-9a-f]{64}$~m', $this->output);
        self::assertStringContainsString("(This could not be noted in the site's log.)", $this->output);
    }

    public function testPasswordLinkWorksForAsManyHoursAsAsked(): void
    {
        $database = $this->siteWithAnna();

        self::assertSame(Yooper::OK, $this->yooper(['password-link', '--hours=72', 'anna'], '', $this->withSite('http://127.0.0.1:8081/tree')), $this->errors);

        self::assertSame(1, preg_match('~^  http://127\.0\.0\.1:8081/tree/login_register\.php\?action=resetpw&token=([0-9a-f]{64})$~m', $this->output, $match));
        $reset = new PasswordReset(new PasswordResetRepository($database, 'pgv_'));
        self::assertSame(1, $reset->userFor($match[1], self::NOW + 72 * 3600));
        self::assertNull($reset->userFor($match[1], self::NOW + 72 * 3600 + 1));
    }

    public function testPasswordLinkNeedsTheSitesOwnAddress(): void
    {
        $database = $this->siteWithAnna();

        self::assertSame(Yooper::FAILED, $this->yooper(['password-link', 'anna'], ''));
        self::assertStringContainsString('SITE_URL is not set', $this->errors);
        self::assertSame(Yooper::FAILED, $this->yooper(['password-link', 'anna'], '', $this->withSite('tree.example.org')));
        self::assertSame(Yooper::FAILED, $this->yooper(['password-link', 'anna'], '', $this->withSite('https://tree.example.org/?next=https://elsewhere.example')));
        self::assertSame(0, (int) $database->query('SELECT COUNT(*) FROM pgv_password_reset')?->fetchColumn());
    }

    public function testPasswordLinkForAUserWhoIsNotThere(): void
    {
        $this->siteWithAnna();

        self::assertSame(Yooper::FAILED, $this->yooper(['password-link', 'nobody'], '', $this->withSite()));
        self::assertStringContainsString('There is no user called "nobody".', $this->errors);
    }

    /**
     * @return array<string, array{list<string>}>
     */
    public static function wrongWaysToAskForALink(): array
    {
        return [
            'no user name' => [['password-link']],
            'two user names' => [['password-link', 'anna', 'bertil']],
            'no hours' => [['password-link', 'anna', '--hours=0']],
            'more than a week' => [['password-link', 'anna', '--hours=169']],
            'hours that are not a number' => [['password-link', 'anna', '--hours=soon']],
            'another option' => [['password-link', 'anna', '--forever']],
            'approve with a value' => [['password-link', 'anna', '--approve=yes']],
        ];
    }

    /**
     * @param list<string> $arguments
     */
    #[DataProvider('wrongWaysToAskForALink')]
    public function testPasswordLinkAskedForWronglyMakesNoLink(array $arguments): void
    {
        $database = $this->siteWithAnna();

        self::assertSame(Yooper::WRONG_USE, $this->yooper($arguments, '', $this->withSite()));
        self::assertSame(0, (int) $database->query('SELECT COUNT(*) FROM pgv_password_reset')?->fetchColumn());
    }

    public function testSetPasswordReplacesAPasswordStoredTheOldWay(): void
    {
        $database = $this->database();
        $database->exec("INSERT INTO pgv_user (user_name, password) VALUES ('anna', '\$1\$padpadpa\$oldmd5hash')");
        $database->exec("INSERT INTO pgv_user (user_name, password) VALUES ('bertil', 'untouched')");

        $code = $this->yooper(['set-password', 'anna']);

        self::assertSame(Yooper::OK, $code, $this->errors);
        self::assertStringContainsString('The password of "anna" has been changed', $this->output);
        self::assertTrue((new PasswordHasher())->verify(self::PASSWORD, $this->storedHash($database, 'anna')));
        self::assertSame('untouched', $this->storedHash($database, 'bertil'));
        self::assertStringNotContainsString(self::PASSWORD, $this->output . $this->errors);
    }

    public function testSetPasswordGivesTheUserANewSessionMarkEachTime(): void
    {
        $database = $this->database();
        $database->exec("INSERT INTO pgv_user (user_name, password) VALUES ('anna', 'x')");
        $database->exec("INSERT INTO pgv_user_setting (user_id, setting_name, setting_value) VALUES (1, 'session_mark', 'before')");
        $database->exec("INSERT INTO pgv_user_setting (user_id, setting_name, setting_value) VALUES (1, 'email', 'anna@example.org')");

        self::assertSame(Yooper::OK, $this->yooper(['set-password', 'anna']));
        $first = $this->settings($database)['session_mark'];
        self::assertSame(Yooper::OK, $this->yooper(['set-password', 'anna']));
        $second = $this->settings($database);

        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $first);
        self::assertNotSame('before', $first);
        self::assertNotSame($first, $second['session_mark']);
        self::assertSame('anna@example.org', $second['email']);
        self::assertCount(2, $second);
    }

    public function testSetPasswordForAUserWhoIsNotThere(): void
    {
        $this->database();

        self::assertSame(Yooper::FAILED, $this->yooper(['set-password', 'nobody']));
        self::assertStringContainsString('There is no user called "nobody"', $this->errors);
    }

    public function testSetPasswordRefusesAShortPasswordAndChangesNothing(): void
    {
        $database = $this->database();
        $database->exec("INSERT INTO pgv_user (user_name, password) VALUES ('anna', 'as-it-was')");

        self::assertSame(Yooper::FAILED, $this->yooper(['set-password', 'anna'], "too short\n"));

        self::assertStringContainsString('at least 12 characters', $this->errors);
        self::assertSame('as-it-was', $this->storedHash($database, 'anna'));
        self::assertArrayNotHasKey('session_mark', $this->settings($database));
    }

    public function testSetPasswordTakesOneUserNameOnly(): void
    {
        self::assertSame(Yooper::WRONG_USE, $this->yooper(['set-password'], self::PASSWORD . "\n", []));
        self::assertSame(Yooper::WRONG_USE, $this->yooper(['set-password', 'anna', 'bertil'], self::PASSWORD . "\n", []));
        self::assertSame(Yooper::WRONG_USE, $this->yooper(['set-password', '--email=a@example.org'], self::PASSWORD . "\n", []));
        self::assertStringContainsString('one user name and nothing else', $this->errors);
    }

    public function testAPasswordLongerThanAThousandCharactersIsRefused(): void
    {
        $this->database();

        self::assertSame(Yooper::FAILED, $this->yooper(['install', 'anna', '--email=anna@example.org'], str_repeat('a', 1001) . "\n"));
        self::assertStringContainsString('at most 1000 characters', $this->errors);
    }

    public function testPasswordLengthIsCountedInCharactersNotBytes(): void
    {
        $policy = new PasswordPolicy();

        self::assertNotNull($policy->refusal('ääääääääööö'));
        self::assertNull($policy->refusal('ääääääääöööö'));
        self::assertNull($policy->refusal(str_repeat('a', 1000)));
    }
    /**
     * One tree called after a family, as a tree's file may be, with a family of three, linked both ways.
     */
    private function tree(): PDO
    {
        $database = $this->database();
        foreach ([
            'CREATE TABLE pgv_gedcom (gedcom_id INTEGER NOT NULL, gedcom_name TEXT NOT NULL)',
            'CREATE TABLE pgv_individuals (i_id TEXT NOT NULL, i_file INTEGER NOT NULL, i_gedcom TEXT NOT NULL)',
            'CREATE TABLE pgv_families (f_id TEXT NOT NULL, f_file INTEGER NOT NULL, f_husb TEXT NULL, f_wife TEXT NULL, f_chil TEXT NULL, f_gedcom TEXT NOT NULL)',
            'CREATE TABLE pgv_sources (s_id TEXT NOT NULL, s_file INTEGER NOT NULL, s_gedcom TEXT NOT NULL)',
            'CREATE TABLE pgv_other (o_id TEXT NOT NULL, o_file INTEGER NOT NULL, o_type TEXT NOT NULL, o_gedcom TEXT NOT NULL)',
            'CREATE TABLE pgv_media (m_media TEXT NOT NULL, m_gedfile INTEGER NOT NULL)',
            'CREATE TABLE pgv_media_mapping (mm_media TEXT NOT NULL, mm_gid TEXT NOT NULL, mm_gedfile INTEGER NOT NULL)',
            'CREATE TABLE pgv_link (l_file INTEGER NOT NULL, l_from TEXT NOT NULL, l_type TEXT NOT NULL, l_to TEXT NOT NULL)',
            'CREATE TABLE pgv_name (n_file INTEGER NOT NULL, n_id TEXT NOT NULL)',
            'CREATE TABLE pgv_dates (d_file INTEGER NOT NULL, d_gid TEXT NOT NULL)',
            'CREATE TABLE pgv_placelinks (pl_p_id INTEGER NOT NULL, pl_gid TEXT NOT NULL, pl_file INTEGER NOT NULL)',
            'CREATE TABLE pgv_pending_change (change_id INTEGER NOT NULL, record_key TEXT NOT NULL, change_data TEXT NOT NULL)',
            "INSERT INTO pgv_gedcom VALUES (1, 'kivela-family.ged')",
            "INSERT INTO pgv_individuals VALUES ('I1', 1, '0 @I1@ INDI\n1 NAME Aino /Kivela/\n1 FAMS @F1@'), ('I2', 1, '0 @I2@ INDI\n1 FAMS @F1@'), ('I3', 1, '0 @I3@ INDI\n1 FAMC @F1@')",
            "INSERT INTO pgv_families VALUES ('F1', 1, 'I1', 'I2', 'I3;', '0 @F1@ FAM')",
            "INSERT INTO pgv_link VALUES (1, 'I1', 'FAMS', 'F1'), (1, 'I2', 'FAMS', 'F1'), (1, 'I3', 'FAMC', 'F1'), (1, 'F1', 'HUSB', 'I1'), (1, 'F1', 'WIFE', 'I2'), (1, 'F1', 'CHIL', 'I3')",
            "INSERT INTO pgv_name VALUES (1, 'I1'), (1, 'I2'), (1, 'I3')",
        ] as $statement) {
            $database->exec($statement);
        }

        return $database;
    }

    public function testCheckTreeSaysWhenNothingIsFound(): void
    {
        $this->tree();

        self::assertSame(Yooper::OK, $this->yooper(['check-tree']));
        self::assertSame("Tree 1: nothing found.\n", $this->output);
    }

    public function testCheckTreeListsWhatItFindsWithIdsOnlyAndEndsWithStatusOne(): void
    {
        // As after decision 173: a person's row is gone, the families still name them.
        $this->tree()->exec("DELETE FROM pgv_individuals WHERE i_id = 'I1'");

        self::assertSame(Yooper::FAILED, $this->yooper(['check-tree', '1']));
        self::assertSame(
            "Tree 1: 4 problems.\n\nA link to a record that has no row: 1\n  tree 1 F1 -> I1\n\nA family whose husband has no row: 1\n"
            . "  tree 1 F1 -> I1\n\nA link from a record that has no row: 1\n  tree 1 I1 -> F1\n\nA name whose record has no row: 1\n  tree 1 I1\n",
            $this->output,
        );
        // Neither the tree's name nor any name from the records: the output may be passed on.
        self::assertStringNotContainsStringIgnoringCase('kivela', $this->output);
        self::assertSame('', $this->errors);
    }

    public function testCheckTreeCountsWhatIsTooMuchToList(): void
    {
        $database = $this->tree();
        for ($n = 1; $n <= 25; ++$n) {
            $database->exec("INSERT INTO pgv_dates VALUES (1, 'X{$n}')");
        }

        self::assertSame(Yooper::FAILED, $this->yooper(['check-tree']));
        self::assertStringContainsString("A date whose record has no row: 25\n", $this->output);
        self::assertStringContainsString("  and 5 more\n", $this->output);
        self::assertSame(20, substr_count($this->output, '  tree 1 X'));
    }

    public function testCheckTreeForATreeThatIsNotThere(): void
    {
        $this->tree();

        self::assertSame(Yooper::FAILED, $this->yooper(['check-tree', '5']));
        self::assertSame("There is no tree 5. The trees are 1.\n", $this->errors);
    }

    public function testCheckTreeTakesATreesNumberOnly(): void
    {
        $this->tree();

        self::assertSame(Yooper::WRONG_USE, $this->yooper(['check-tree', 'kivela-family.ged']));
        self::assertSame(Yooper::WRONG_USE, $this->yooper(['check-tree', '1', '2']));
        self::assertStringContainsString('check-tree takes the number of one tree', $this->errors);
    }

    public function testCheckTreeOnASiteWithNoTrees(): void
    {
        $this->tree()->exec('DELETE FROM pgv_gedcom');

        self::assertSame(Yooper::FAILED, $this->yooper(['check-tree']));
        self::assertSame("The site has no trees.\n", $this->errors);
    }

    /** A tree with every table a save writes, and one person whose index rows are gone. */
    private function treeToMend(): PDO
    {
        $database = $this->database();
        foreach (RecordReimportTest::TABLES as $table) {
            $database->exec('CREATE TABLE pgv_' . $table);
        }
        $database->exec('CREATE TABLE pgv_gedcom (gedcom_id INTEGER NOT NULL, gedcom_name TEXT NOT NULL)');
        $database->exec('CREATE TABLE pgv_tree_settings (gedcom_id INTEGER NOT NULL, settings TEXT NOT NULL)');
        $database->exec('CREATE TABLE pgv_privacy_settings (gedcom_id INTEGER NOT NULL, settings TEXT NOT NULL)');
        $database->exec("INSERT INTO pgv_gedcom VALUES (1, 'kivela-family.ged')");
        $database->exec("INSERT INTO pgv_individuals VALUES ('I1', 1, 'I1', -1, 'U', '0 @I1@ INDI
1 NAME Aino /Kivela/
1 SEX F
1 RIN 77
1 BIRT
2 DATE 12 MAR 1990
1 FAMS @F1@')");

        return $database;
    }

    public function testReimportRecordSaysWhatItWouldWriteAndChangesNothing(): void
    {
        $database = $this->treeToMend();

        self::assertSame(Yooper::OK, $this->yooper(['reimport-record', '1', 'I1']), $this->errors);
        self::assertSame(
            "Tree 1, record I1 (INDI): nothing was changed. With --apply its rows would be:\n  individuals: 1\n  name: 1 (was 0)\n  dates: 1 (was 0)\n"
            . "  placelinks: 0\n  link: 1 (was 0)\n  remotelinks: 0\n  media_mapping: 0\n",
            $this->output,
        );
        self::assertStringNotContainsString('Kivela', $this->output . $this->errors);
        self::assertSame(0, (int) $database->query('SELECT COUNT(*) FROM pgv_name')->fetchColumn());
    }

    public function testReimportRecordWithApplyWritesTheRowsAndNotesIt(): void
    {
        $database = $this->treeToMend();
        $this->indexFolder = sys_get_temp_dir() . '/yooper-index-' . bin2hex(random_bytes(4));
        mkdir($this->indexFolder);

        self::assertSame(Yooper::OK, $this->yooper(['reimport-record', '1', 'I1', '--apply']), $this->errors);
        self::assertStringStartsWith("Tree 1, record I1 (INDI): its rows were written again.\n  individuals: 1\n  name: 1 (was 0)\n", $this->output);
        self::assertSame('KIVELA,AINO', $database->query('SELECT n_sort FROM pgv_name')->fetchColumn());
        self::assertSame(['I1', 'F'], $database->query('SELECT i_rin, i_sex FROM pgv_individuals')->fetch(PDO::FETCH_NUM));
        $log = (string) file_get_contents((glob($this->indexFolder . '/pgv-*.log') ?: [''])[0]);
        self::assertStringContainsString('The rows of record I1 of tree 1 were written again on the command line (reimport-record)', $log);
        self::assertStringNotContainsString('Kivela', $log);
    }

    public function testReimportRecordGoesByTheTreesOwnSettings(): void
    {
        $database = $this->treeToMend();
        $database->exec("INSERT INTO pgv_tree_settings VALUES (1, '{\"USE_RIN\":true}')");
        $database->exec("INSERT INTO pgv_privacy_settings VALUES (1, '{\"MAX_ALIVE_AGE\":30}')");

        self::assertSame(Yooper::OK, $this->yooper(['reimport-record', '1', 'I1', '--apply']), $this->errors);
        // The number another program gave the person, and dead: born more than 30 years before the test's year.
        self::assertSame(['77', 1], $database->query('SELECT i_rin, i_isdead FROM pgv_individuals')->fetch(PDO::FETCH_NUM));
    }

    public function testReimportRecordTakesTheTextFromAFileWhenTheTreeHasLostIt(): void
    {
        $database = $this->treeToMend();
        $database->exec('DELETE FROM pgv_individuals');
        $file = $this->file . '.ged';
        file_put_contents($file, "0 HEAD\r\n0 @I1@ INDI\r\n1 NAME Aino /Kivela/\r\n1 SEX F\r\n0 TRLR\r\n");

        try {
            self::assertSame(Yooper::FAILED, $this->yooper(['reimport-record', '1', 'I1', '--apply']));
            self::assertSame("Tree 1 has no text for record I1. Name a GEDCOM file that has the record with --from=<file>.\n", $this->errors);
            self::assertSame(Yooper::FAILED, $this->yooper(['reimport-record', '1', 'I9', '--from=' . $file]));
            self::assertSame("The file named with --from has no record I9.\n", $this->errors);
            self::assertSame(Yooper::OK, $this->yooper(['reimport-record', '1', 'I1', '--from=' . $file, '--apply']), $this->errors);
        } finally {
            unlink($file);
        }

        self::assertSame("0 @I1@ INDI\n1 NAME Aino /Kivela/\n1 SEX F", $database->query('SELECT i_gedcom FROM pgv_individuals')->fetchColumn());
    }

    public function testReimportRecordWritesAMediaObjectAgain(): void
    {
        $database = $this->treeToMend();
        $database->exec("INSERT INTO pgv_media (m_media, m_gedfile, m_gedrec) VALUES ('M1', 1, '0 @M1@ OBJE' || char(10) || '1 FILE media/barn.jpg' || char(10) || '1 TITL The barn')");

        self::assertSame(Yooper::OK, $this->yooper(['reimport-record', '1', 'M1', '--apply']), $this->errors);
        self::assertStringContainsString("Tree 1, record M1 (OBJE): its rows were written again.\n  media: 1\n  name: 1 (was 0)\n", $this->output);
        self::assertSame('The barn|media/barn.jpg', $database->query("SELECT m_titl || '|' || m_file FROM pgv_media")->fetchColumn());
    }

    public function testReimportRecordGivesAPictureFromAFileARecordOfItsOwn(): void
    {
        $database = $this->treeToMend();
        $database->exec('CREATE TABLE pgv_pending_change (change_id INTEGER NOT NULL PRIMARY KEY, record_key TEXT NOT NULL, change_data TEXT NOT NULL)');
        $database->exec("INSERT INTO pgv_pending_change VALUES (1, 'P1_kivela-family.ged', '{\"undo\":\"0 @P1@ OBJE\"}')");
        $database->exec("INSERT INTO pgv_pending_change VALUES (2, 'P2_another.ged', '{\"undo\":\"0 @P2@ OBJE\"}')");
        $database->exec("INSERT INTO pgv_tree_settings VALUES (1, '{\"MEDIA_ID_PREFIX\":\"P\"}')");
        $file = $this->file . '.ged';
        file_put_contents($file, "0 HEAD\n0 @I1@ INDI\n1 NAME Aino /Kivela/\n1 OBJE\n2 FILE media/well.jpg\n2 TITL The well\n0 TRLR\n");

        try {
            self::assertSame(Yooper::OK, $this->yooper(['reimport-record', '1', 'I1', '--from=' . $file]), $this->errors);
            self::assertStringEndsWith("  media_mapping: 1 (was 0)\n  media objects that would be made for pictures written inside it: 1\n", $this->output);
            self::assertSame(0, (int) $database->query('SELECT COUNT(*) FROM pgv_media')->fetchColumn());
            self::assertSame(Yooper::OK, $this->yooper(['reimport-record', '1', 'I1', '--from=' . $file, '--apply']), $this->errors);
            self::assertStringContainsString("  media objects made for pictures written inside it: 1\n", $this->output);
        } finally {
            unlink($file);
        }

        // P1 waits to be accepted in this tree; P2 waits in another.
        self::assertSame('P2', $database->query('SELECT m_media FROM pgv_media')->fetchColumn());
        self::assertSame("0 @I1@ INDI\n1 NAME Aino /Kivela/\n1 OBJE @P2@", $database->query('SELECT i_gedcom FROM pgv_individuals')->fetchColumn());
    }

    public function testReimportRecordRefusesWhatItCannotDo(): void
    {
        $database = $this->treeToMend();
        $database->exec("INSERT INTO pgv_other VALUES ('X1', 1, 'SUBM', '0 @I1@ INDI')");

        self::assertSame(Yooper::FAILED, $this->yooper(['reimport-record', '2', 'I1']));
        self::assertSame("There is no tree 2. The trees are 1.\n", $this->errors);
        self::assertSame(Yooper::FAILED, $this->yooper(['reimport-record', '1', 'X1']));
        self::assertStringContainsString('The text is not that of record X1', $this->errors);
        self::assertSame(Yooper::FAILED, $this->yooper(['reimport-record', '1', 'I1', '--from=' . $this->file . '.missing']));
        self::assertSame("The file named with --from cannot be read.\n", $this->errors);
        foreach ([[], ['1'], ['kivela-family.ged', 'I1'], ['1', 'I 1'], ['1', 'I1', 'I2'], ['1', 'I1', '--from=']] as $arguments) {
            self::assertSame(Yooper::WRONG_USE, $this->yooper(['reimport-record', ...$arguments]));
        }
    }
}
