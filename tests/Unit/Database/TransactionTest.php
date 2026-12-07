<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Database;

use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use YooperGEDView\Database\Transaction;

#[CoversClass(Transaction::class)]
final class TransactionTest extends TestCase
{
    private PDO $database;

    protected function setUp(): void
    {
        $this->database = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->database->exec('CREATE TABLE item (name TEXT)');
    }

    public function testWorkThatSucceedsIsKeptAndItsResultGivenBack(): void
    {
        $result = Transaction::run($this->database, fn(): string => $this->add('kept'));

        self::assertSame('kept', $result);
        self::assertFalse($this->database->inTransaction());
        self::assertSame(['kept'], $this->names());
    }

    public function testWorkThatFailsLeavesNothingAndTheErrorGoesOn(): void
    {
        try {
            Transaction::run($this->database, function (): void {
                $this->add('half');
                throw new RuntimeException('stopped halfway');
            });
            self::fail('The error was not passed on.');
        } catch (RuntimeException $problem) {
            self::assertSame('stopped halfway', $problem->getMessage());
        }

        self::assertFalse($this->database->inTransaction());
        self::assertSame([], $this->names());
    }

    public function testAnOpenTransactionIsJoinedAndLeftToWhoeverOpenedIt(): void
    {
        $this->database->beginTransaction();
        Transaction::run($this->database, fn(): string => $this->add('inner'));
        self::assertTrue($this->database->inTransaction());

        try {
            Transaction::run($this->database, function (): void {
                $this->add('failed');
                throw new RuntimeException('inner failure');
            });
        } catch (RuntimeException) {
        }
        self::assertTrue($this->database->inTransaction());

        $this->database->rollBack();
        self::assertSame([], $this->names());
    }

    public function testWorkThatReturnsFalseIsUndoneWhenAskedFor(): void
    {
        self::assertFalse(Transaction::runUnlessFalse($this->database, fn(): bool => $this->add('undone') === ''));
        self::assertFalse($this->database->inTransaction());
        self::assertSame([], $this->names());

        self::assertTrue(Transaction::runUnlessFalse($this->database, fn(): bool => $this->add('kept') === 'kept'));
        self::assertSame(['kept'], $this->names());
    }

    public function testWorkThatReturnsFalseInAnOpenTransactionIsLeftToWhoeverOpenedIt(): void
    {
        $this->database->beginTransaction();
        self::assertFalse(Transaction::runUnlessFalse($this->database, fn(): bool => $this->add('inner') === ''));
        self::assertTrue($this->database->inTransaction());
        $this->database->commit();

        self::assertSame(['inner'], $this->names());
    }

    public function testWorkThatFailsIsUndoneWhenFalseIsAskedForToo(): void
    {
        $this->expectException(RuntimeException::class);
        try {
            Transaction::runUnlessFalse($this->database, function (): void {
                $this->add('half');
                throw new RuntimeException('stopped halfway');
            });
        } finally {
            self::assertFalse($this->database->inTransaction());
            self::assertSame([], $this->names());
        }
    }

    private function add(string $name): string
    {
        $this->database->prepare('INSERT INTO item (name) VALUES (?)')->execute([$name]);

        return $name;
    }

    /** @return list<mixed> */
    private function names(): array
    {
        $rows = $this->database->query('SELECT name FROM item ORDER BY rowid');

        return $rows === false ? [] : $rows->fetchAll(PDO::FETCH_COLUMN);
    }
}
