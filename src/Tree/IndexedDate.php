<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

/**
 * One date of a record as the table of dates keeps it, for the calendar, the anniversaries and the searches:
 * the day, the month by its letters and by its number, the year, the first and the last day number the date
 * can mean, and the calendar it is written in. A date of two ("FROM 1875 TO 1876") is two of these.
 */
final readonly class IndexedDate
{
    /**
     * @param string $month    the month as the calendar's letters, "JUN"; empty when the date has none
     * @param int    $monthNumber the month's number in its calendar; 0 when the date has none
     * @param string $calendar the calendar as GEDCOM writes it, "@#DGREGORIAN@"
     */
    public function __construct(
        public int $day,
        public string $month,
        public int $monthNumber,
        public int $year,
        public int $firstDayNumber,
        public int $lastDayNumber,
        public string $calendar,
    ) {}

    /** Whether the table of dates can hold it (see DateIndexRow). */
    public function fits(): bool
    {
        return DateIndexRow::fits($this->year, $this->day, $this->firstDayNumber, $this->lastDayNumber);
    }
}
