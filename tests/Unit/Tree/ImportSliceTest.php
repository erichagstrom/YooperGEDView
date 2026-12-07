<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Tree;

use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Tree\ImportSlice;

#[CoversClass(ImportSlice::class)]
final class ImportSliceTest extends TestCase
{
    private PDO $database;

    protected function setUp(): void
    {
        $this->database = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->database->exec('CREATE TABLE person (id TEXT)');
        $this->database->exec('CREATE TABLE name (id TEXT, name TEXT NOT NULL)');
    }

    public function testARecordTheDatabaseRefusesLeavesNoneOfItsRowsAndTheOthersAreKept(): void
    {
        $slice = new ImportSlice($this->database);
        $slice->begin();
        self::assertSame('I1', $slice->record(fn(): string => $this->import('I1', 'Aino')));
        try {
            $slice->record(fn(): string => $this->import('I2', null));
            self::fail('The refusal was not passed on.');
        } catch (PDOException) {
        }
        $slice->record(fn(): string => $this->import('I3', 'Eino'));
        $slice->commit();

        self::assertFalse($this->database->inTransaction());
        self::assertSame(['I1', 'I3'], $this->ids('person'));
        self::assertSame(['I1', 'I3'], $this->ids('name'));
    }

    public function testASliceThatIsNotCommittedLeavesNothing(): void
    {
        $slice = new ImportSlice($this->database);
        $slice->record(fn(): string => $this->import('I1', 'Aino'));
        self::assertTrue($this->database->inTransaction());

        $this->database->rollBack();
        self::assertSame([], $this->ids('person'));
    }

    public function testCommittingWithNothingOpenDoesNothing(): void
    {
        (new ImportSlice($this->database))->commit();

        self::assertFalse($this->database->inTransaction());
    }

    private function import(string $id, ?string $name): string
    {
        $this->database->prepare('INSERT INTO person (id) VALUES (?)')->execute([$id]);
        $this->database->prepare('INSERT INTO name (id, name) VALUES (?, ?)')->execute([$id, $name]);

        return $id;
    }

    /** @return list<mixed> */
    private function ids(string $table): array
    {
        $rows = $this->database->query('SELECT id FROM ' . $table . ' ORDER BY id');

        return $rows === false ? [] : $rows->fetchAll(PDO::FETCH_COLUMN);
    }
}
