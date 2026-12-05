<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Site;

use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Site\InvalidSiteChoices;
use YooperGEDView\Site\SiteChoices;
use YooperGEDView\Site\SiteChoicesRepository;

#[CoversClass(SiteChoicesRepository::class)]
#[UsesClass(SiteChoices::class)]
final class SiteChoicesRepositoryTest extends TestCase
{
    private PDO $database;

    private SiteChoicesRepository $repository;

    protected function setUp(): void
    {
        // The same columns as app/includes/db_schema/db_schema_0_1.php creates.
        $this->database = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->database->exec(
            'CREATE TABLE pgv_site_setting (site_setting_name VARCHAR(32) NOT NULL, site_setting_value VARCHAR(255) NOT NULL,'
            . ' PRIMARY KEY (site_setting_name))',
        );
        $this->database->exec("INSERT INTO pgv_site_setting VALUES ('PGV_SCHEMA_VERSION', '19')");
        $this->repository = new SiteChoicesRepository($this->database, 'pgv_');
    }

    public function testASiteThatHasSavedNothingGetsTheDefaults(): void
    {
        self::assertSame(SiteChoices::defaults()->toStored(), $this->repository->find()->toStored());
    }

    public function testSavedChoicesComeBackAndOtherRowsAreLeftAlone(): void
    {
        $choices = SiteChoices::fromStored(['ALLOW_USER_THEMES' => '0', 'PGV_SESSION_TIME' => '1800', 'PGV_SMTP_FROM_NAME' => 'Laine Family Tree']);

        $this->repository->save($choices);
        $this->repository->save($choices);

        self::assertSame($choices->toStored(), $this->repository->find()->toStored());
        self::assertSame('19', $this->database->query("SELECT site_setting_value FROM pgv_site_setting WHERE site_setting_name = 'PGV_SCHEMA_VERSION'")->fetchColumn());
        self::assertSame(12, (int) $this->database->query('SELECT COUNT(*) FROM pgv_site_setting')->fetchColumn());
    }

    public function testAStoredChoiceTheProgramCannotUseIsReported(): void
    {
        $this->database->exec("INSERT INTO pgv_site_setting VALUES ('LOGFILE_CREATE', 'whenever')");

        $this->expectException(InvalidSiteChoices::class);
        $this->expectExceptionMessage('LOGFILE_CREATE must be one of');
        $this->repository->find();
    }

    public function testNothingIsSavedWhenOneRowCannotBe(): void
    {
        $this->repository->save(SiteChoices::fromStored(['PGV_SESSION_TIME' => '1800']));
        $this->database->exec(
            "CREATE TRIGGER refuse_sender BEFORE INSERT ON pgv_site_setting WHEN NEW.site_setting_name = 'PGV_SMTP_FROM_NAME'"
            . " BEGIN SELECT RAISE(ABORT, 'refused for the test'); END",
        );

        try {
            $this->repository->save(SiteChoices::fromStored(['PGV_SESSION_TIME' => '600']));
            self::fail('The save went through.');
        } catch (\PDOException) {
            self::assertSame('1800', $this->database->query("SELECT site_setting_value FROM pgv_site_setting WHERE site_setting_name = 'PGV_SESSION_TIME'")->fetchColumn());
        }
    }

    public function testATablePrefixThatIsNotANameIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new SiteChoicesRepository($this->database, 'pgv_; DROP TABLE x');
    }
}
