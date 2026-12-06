<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

/**
 * Whether a date of a record fits the table that indexes dates for the calendar, the anniversaries and the
 * searches: a year from -32768 to 32767, a day from 0 to 255 and day numbers from 0 to 16777215. A date
 * typed as one number ("20250612") is read as that year. Such a date stays in the record as typed; it is
 * only left out of the index, as a date the program cannot read is.
 */
final readonly class DateIndexRow
{
    private const int LOWEST_YEAR = -32768;
    private const int HIGHEST_YEAR = 32767;
    private const int HIGHEST_DAY = 255;
    private const int HIGHEST_DAY_NUMBER = 16777215;

    public static function fits(int $year, int $day, int $firstDayNumber, int $lastDayNumber): bool
    {
        return $year >= self::LOWEST_YEAR && $year <= self::HIGHEST_YEAR
            && $day >= 0 && $day <= self::HIGHEST_DAY
            && $firstDayNumber >= 0 && $firstDayNumber <= self::HIGHEST_DAY_NUMBER
            && $lastDayNumber >= 0 && $lastDayNumber <= self::HIGHEST_DAY_NUMBER;
    }
}
