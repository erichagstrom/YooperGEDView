<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Tree;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Tree\DateIndexRow;

#[CoversClass(DateIndexRow::class)]
final class DateIndexRowTest extends TestCase
{
    /**
     * @return iterable<string, array{int, int, int, int}>
     */
    public static function datesThatFit(): iterable
    {
        yield 'a day in 1890' => [1890, 14, 2411442, 2411442];
        yield 'a year alone' => [1975, 0, 2442414, 2442778];
        yield 'a date the program could not read' => [0, 0, 0, 0];
        yield 'a year before Christ' => [-44, 15, 1705426, 1705426];
        yield 'the highest year the column holds' => [32767, 0, 0, 0];
    }

    /**
     * @return iterable<string, array{int, int, int, int}>
     */
    public static function datesThatDoNot(): iterable
    {
        yield 'a date typed as one number' => [20250612, 0, 9117000, 9117365];
        yield 'one year too many' => [32768, 0, 0, 0];
        yield 'a year below the column' => [-32769, 0, 0, 0];
        yield 'a day number too high' => [30000, 1, 16777216, 16777216];
        yield 'a day number below zero' => [-5000, 1, -100, -100];
        yield 'a day too high for its column' => [1990, 256, 2447893, 2447893];
    }

    #[DataProvider('datesThatFit')]
    public function testADateThatFitsIsIndexed(int $year, int $day, int $first, int $last): void
    {
        self::assertTrue(DateIndexRow::fits($year, $day, $first, $last));
    }

    #[DataProvider('datesThatDoNot')]
    public function testADateThatDoesNotFitIsLeftOut(int $year, int $day, int $first, int $last): void
    {
        self::assertFalse(DateIndexRow::fits($year, $day, $first, $last));
    }
}
