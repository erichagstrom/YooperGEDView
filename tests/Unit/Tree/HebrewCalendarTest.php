<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Tree;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Tree\HebrewCalendar;

/**
 * The day numbers expected here are what PHP's calendar extension gives (jewishtojd); every date from year 1 to
 * year 10000 was compared when this was written (decision 251).
 */
#[CoversClass(HebrewCalendar::class)]
final class HebrewCalendarTest extends TestCase
{
    #[DataProvider('dates')]
    public function testADateHasItsDayNumber(int $year, int $month, int $day, int $dayNumber): void
    {
        self::assertSame($dayNumber, HebrewCalendar::dayNumber($year, $month, $day));
    }

    /**
     * @return iterable<string, array{int, int, int, int}>
     */
    public static function dates(): iterable
    {
        yield 'the first day of the calendar' => [1, 1, 1, 347998];
        yield 'a day in Tishri' => [5660, 1, 5, 2414907];
        yield 'Heshvan' => [5785, 2, 1, 2460617];
        yield 'Kislev after a Heshvan of 29 days' => [5784, 3, 1, 2460263];
        yield 'Kislev after a Heshvan of 30 days' => [5785, 3, 1, 2460647];
        yield 'Tevet' => [5785, 4, 10, 2460686];
        yield 'Adar in a year of twelve months' => [5785, 6, 14, 2460749];
        yield 'Adar I in a year of thirteen months' => [5784, 6, 14, 2460364];
        yield 'Adar II in a year of thirteen months' => [5784, 7, 14, 2460394];
        yield 'Nisan' => [5785, 8, 15, 2460779];
        yield 'the last day of a year' => [5785, 13, 29, 2460941];
        yield 'no year' => [0, 1, 1, 0];
        yield 'no day' => [5785, 1, 0, 0];
        yield 'a day past thirty' => [5785, 1, 31, 0];
        yield 'no such month' => [5785, 14, 1, 0];
    }

    public function testSevenYearsInNineteenHaveThirteenMonths(): void
    {
        $leap = array_values(array_filter(range(5777, 5795), HebrewCalendar::isLeap(...)));

        self::assertSame([5779, 5782, 5784, 5787, 5790, 5793, 5795], $leap);
    }
}
