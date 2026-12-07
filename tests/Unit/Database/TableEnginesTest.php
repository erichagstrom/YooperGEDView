<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Database;

use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Database\TableEngines;

#[CoversClass(TableEngines::class)]
final class TableEnginesTest extends TestCase
{
    public function testSqliteHasNoEnginesAndNothingIsDone(): void
    {
        $database = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $database->exec('CREATE TABLE pgv_people (id INTEGER PRIMARY KEY)');
        $engines = new TableEngines($database, 'pgv_');

        self::assertFalse($engines->applies());
        self::assertSame([], $engines->notInnoDb());
        self::assertSame([], $engines->convertAll());
    }

    public function testAPrefixWithAnythingButLettersDigitsAndUnderscoresIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new TableEngines(new PDO('sqlite::memory:'), "pgv_'; DROP TABLE x; --");
    }
}
