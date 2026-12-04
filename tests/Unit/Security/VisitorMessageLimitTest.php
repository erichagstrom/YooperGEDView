<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Security;

use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Security\VisitorMessageLimit;
use YooperGEDView\Security\VisitorMessageRepository;

#[CoversClass(VisitorMessageLimit::class)]
#[CoversClass(VisitorMessageRepository::class)]
final class VisitorMessageLimitTest extends TestCase
{
    private const int NOW = 1_700_000_000;
    private const int HOUR = 3600;
    private const int DAY = 86400;
    private const string ADDRESS = '192.0.2.1';

    private PDO $database;

    protected function setUp(): void
    {
        // The same columns as app/includes/db_schema/db_schema_20_21.php creates.
        $this->database = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->database->exec(
            'CREATE TABLE pgv_visitor_message (message_id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,'
            . ' ip_address VARCHAR(45) NOT NULL, sent_time INTEGER NOT NULL)',
        );
    }

    private function limit(int $perAddress = 2, int $fromAnyone = 4): VisitorMessageLimit
    {
        return new VisitorMessageLimit(new VisitorMessageRepository($this->database, 'pgv_'), $perAddress, $fromAnyone);
    }

    private function rows(): int
    {
        $statement = $this->database->query('SELECT COUNT(*) FROM pgv_visitor_message');
        self::assertNotFalse($statement);

        return (int) $statement->fetchColumn();
    }

    public function testNothingIsRefusedBeforeAnyMessage(): void
    {
        self::assertFalse($this->limit()->isReached(self::ADDRESS, self::NOW));
    }

    public function testAnAddressIsRefusedOnceItHasSentItsNumberWithinTheHour(): void
    {
        $limit = $this->limit();
        $limit->record(self::ADDRESS, self::NOW);
        self::assertFalse($limit->isReached(self::ADDRESS, self::NOW + 1));
        $limit->record(self::ADDRESS, self::NOW + 1);

        self::assertTrue($limit->isReached(self::ADDRESS, self::NOW + 2));
        self::assertFalse($limit->isReached('192.0.2.2', self::NOW + 2));
    }

    public function testAnAddressMaySendAgainWhenTheHourHasPassed(): void
    {
        $limit = $this->limit();
        $limit->record(self::ADDRESS, self::NOW);
        $limit->record(self::ADDRESS, self::NOW + 10);

        self::assertTrue($limit->isReached(self::ADDRESS, self::NOW + self::HOUR - 1));
        self::assertFalse($limit->isReached(self::ADDRESS, self::NOW + self::HOUR));
    }

    public function testManyAddressesTogetherAreRefusedOnceTheDaysNumberIsSent(): void
    {
        $limit = $this->limit();
        foreach (['192.0.2.2', '192.0.2.3', '192.0.2.4', '192.0.2.5'] as $offset => $address) {
            self::assertFalse($limit->isReached($address, self::NOW + $offset));
            $limit->record($address, self::NOW + $offset);
        }

        self::assertTrue($limit->isReached(self::ADDRESS, self::NOW + 2 * self::HOUR));
        self::assertTrue($limit->isReached(self::ADDRESS, self::NOW + self::DAY - 1));
        self::assertFalse($limit->isReached(self::ADDRESS, self::NOW + self::DAY));
    }

    public function testMessagesTooOldToCountAreForgotten(): void
    {
        $limit = $this->limit();
        $limit->record(self::ADDRESS, self::NOW);
        $limit->record(self::ADDRESS, self::NOW + self::DAY - 1);
        self::assertSame(2, $this->rows());

        $limit->record(self::ADDRESS, self::NOW + self::DAY);

        self::assertSame(2, $this->rows());
    }

    public function testALimitBelowOneIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->limit(0);
    }

    public function testATablePrefixThatIsNotANameIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new VisitorMessageRepository($this->database, 'pgv_; DROP TABLE x; --');
    }
}
