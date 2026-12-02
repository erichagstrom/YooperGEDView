<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Log;

use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Log\AuditLogRepository;

#[CoversClass(AuditLogRepository::class)]
final class AuditLogRepositoryTest extends TestCase
{
    private const int NOW = 1_700_000_000;

    private PDO $database;

    private AuditLogRepository $log;

    protected function setUp(): void
    {
        // The same columns as app/includes/db_schema/db_schema_18_19.php creates.
        $this->database = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->database->exec(
            'CREATE TABLE pgv_audit_log (audit_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, log_time INTEGER NOT NULL,'
            . ' user_name VARCHAR(64) NOT NULL, ip_address VARCHAR(45) NOT NULL, action VARCHAR(500) NOT NULL)',
        );
        $this->log = new AuditLogRepository($this->database, 'pgv_');
    }

    public function testNothingRecordedIsAnEmptyList(): void
    {
        self::assertSame([], $this->log->newest(10));
    }

    public function testEntriesComeBackNewestFirstWithAllTheirParts(): void
    {
        $this->log->add(self::NOW, 'anna', '192.0.2.7', 'User ->bertil<- approved');
        $this->log->add(self::NOW + 5, 'bin/yooper', 'cli', 'Password of user bertil was set on the command line (set-password)');

        self::assertSame(
            [
                ['time' => self::NOW + 5, 'who' => 'bin/yooper', 'address' => 'cli', 'what' => 'Password of user bertil was set on the command line (set-password)'],
                ['time' => self::NOW, 'who' => 'anna', 'address' => '192.0.2.7', 'what' => 'User ->bertil<- approved'],
            ],
            $this->log->newest(10),
        );
    }

    public function testOnlyAsManyAsAskedForAreReturned(): void
    {
        for ($number = 1; $number <= 5; $number++) {
            $this->log->add(self::NOW + $number, 'anna', '192.0.2.7', 'action ' . $number);
        }

        self::assertSame(['action 5', 'action 4'], array_column($this->log->newest(2), 'what'));
        self::assertCount(1, $this->log->newest(0));
    }

    public function testAnEntryIsOneLineAndNoLongerThanTheColumn(): void
    {
        $this->log->add(self::NOW, str_repeat('n', 100), str_repeat('a', 100), "first\r\n  second\tthird " . str_repeat('x', 600));

        $entry = $this->log->newest(1)[0];
        self::assertStringStartsWith('first second third x', $entry['what']);
        self::assertSame(500, mb_strlen($entry['what']));
        self::assertSame(64, mb_strlen($entry['who']));
        self::assertSame(45, mb_strlen($entry['address']));
    }

    public function testWhatIsRecordedIsKeptAsTextWhateverIsInIt(): void
    {
        $this->log->add(self::NOW, "o'brien", '2001:db8::1', "User ->x'); DROP TABLE pgv_audit_log; --<- created <script>");

        self::assertSame("User ->x'); DROP TABLE pgv_audit_log; --<- created <script>", $this->log->newest(1)[0]['what']);
        self::assertSame("o'brien", $this->log->newest(1)[0]['who']);
    }

    public function testATablePrefixWithAnythingElseInItIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new AuditLogRepository($this->database, 'pgv_; DROP TABLE x; --');
    }
}
