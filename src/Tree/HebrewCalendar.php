<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

/**
 * The day number (the count of days astronomers use, the "Julian day") of a date in the Hebrew calendar, worked
 * out here and not by PHP's calendar extension, which a host may not have. It gives what that extension's
 * jewishtojd() gives, for every year, month and day from 1 to 9999 (decision 251), and 0 for what is no date.
 *
 * The months are numbered as GEDCOM has them: 1 Tishri, 2 Heshvan, 3 Kislev, 4 Tevet, 5 Shevat, 6 Adar (Adar I
 * in a leap year), 7 Adar II, 8 Nisan, 9 Iyar, 10 Sivan, 11 Tammuz, 12 Av, 13 Elul.
 */
final class HebrewCalendar
{
    /** Days from each month's first day back from the next new year, for the months after Adar. */
    private const array BEFORE_NEXT_YEAR = [7 => 207, 8 => 178, 9 => 148, 10 => 119, 11 => 89, 12 => 60, 13 => 30];

    public static function dayNumber(int $year, int $month, int $day): int
    {
        if ($year <= 0 || $day <= 0 || $day > 30 || $month < 1 || $month > 13) {
            return 0;
        }
        $newYear = self::newYear($year);
        $next = self::newYear($year + 1);
        if ($month === 1) {
            return $newYear + $day - 1;
        }
        if ($month === 2) {
            return $newYear + $day + 29;
        }
        if ($month === 3) {
            // Heshvan has a thirtieth day in a year of 355 or 385 days.
            return $newYear + $day + (in_array($next - $newYear, [355, 385], true) ? 59 : 58);
        }
        if ($month <= 6) {
            $adar = self::isLeap($year) ? 59 : 29;

            return $next + $day - $adar - [4 => 237, 5 => 208, 6 => 178][$month];
        }

        return $next + $day - self::BEFORE_NEXT_YEAR[$month];
    }

    /** A year of thirteen months: seven in every nineteen. */
    public static function isLeap(int $year): bool
    {
        return (7 * $year + 1) % 19 < 7;
    }

    /** The day number of 1 Tishri. */
    private static function newYear(int $year): int
    {
        $months = intdiv(235 * $year - 234, 19);
        $parts = 12084 + 13753 * $months;
        $day = $months * 29 + intdiv($parts, 25920);
        if ((3 * ($day + 1)) % 7 < 3) {
            $day++;
        }

        return $day + 347998 + self::putOff($year, $day);
    }

    /** A new year is put off so that no year is 356 or 382 days long. */
    private static function putOff(int $year, int $day): int
    {
        $before = self::rawNewYear($year - 1);
        $after = self::rawNewYear($year + 1);
        if ($after - $day === 356) {
            return 2;
        }

        return $day - $before === 382 ? 1 : 0;
    }

    private static function rawNewYear(int $year): int
    {
        $months = intdiv(235 * $year - 234, 19);
        $parts = 12084 + 13753 * $months;
        $day = $months * 29 + intdiv($parts, 25920);

        return (3 * ($day + 1)) % 7 < 3 ? $day + 1 : $day;
    }
}
