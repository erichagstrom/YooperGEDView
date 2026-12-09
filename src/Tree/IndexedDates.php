<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

/**
 * Reads the text of a date into what the table of dates keeps: one IndexedDate for a plain date, two for a
 * date of two ("FROM 1875 TO 1876", "BET 1 MAY 1900 AND 3 MAY 1900"), none where a calendar is named that
 * the program does not know. The words before a date (ABT, BEF, FROM ...) and a remark in brackets are not
 * kept in the index.
 *
 * The calendars are the six PhpGedView reads: Gregorian, Julian (also for a year "B.C." and a double year,
 * "1750/51"), Hebrew, French republican, Hijri and Roman, which is named and no more: its day numbers are
 * nothing. A month's letters say the calendar where they can belong to one only; a year from 3000 to 5999
 * with no month is taken as Hebrew.
 *
 * This reads a date exactly as PhpGedView's GedcomDate does, text it can make little of included: it takes
 * a year of three or four digits and a month's letters from anywhere in it. What a page shows of a date is
 * still worked out there (decision 251).
 */
final class IndexedDates
{
    private const string GREGORIAN = '@#dgregorian@';
    private const string JULIAN = '@#djulian@';
    private const string HEBREW = '@#dhebrew@';
    private const string FRENCH = '@#dfrench r@';
    private const string HIJRI = '@#dhijri@';
    private const string ROMAN = '@#droman@';

    private const array PLAIN_MONTHS = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'];
    private const array HEBREW_MONTHS = ['tsh', 'csh', 'ksl', 'tvt', 'shv', 'adr', 'ads', 'nsn', 'iyr', 'svn', 'tmz', 'aav', 'ell'];
    private const array FRENCH_MONTHS = ['vend', 'brum', 'frim', 'nivo', 'pluv', 'vent', 'germ', 'flor', 'prai', 'mess', 'ther', 'fruc', 'comp'];
    private const array HIJRI_MONTHS = ['muhar', 'safar', 'rabia', 'rabit', 'jumaa', 'jumat', 'rajab', 'shaab', 'ramad', 'shaww', 'dhuaq', 'dhuah'];

    /** The months of each calendar, in their order. */
    private const array MONTHS = [
        self::GREGORIAN => self::PLAIN_MONTHS,
        self::JULIAN => self::PLAIN_MONTHS,
        self::ROMAN => self::PLAIN_MONTHS,
        self::HEBREW => self::HEBREW_MONTHS,
        self::FRENCH => self::FRENCH_MONTHS,
        self::HIJRI => self::HIJRI_MONTHS,
    ];

    private const string ANY_MONTH = 'jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec|tsh|csh|ksl|tvt|shv|adr|ads|nsn|iyr|svn|tmz|aav|ell'
        . '|vend|brum|frim|nivo|pluv|vent|germ|flor|prai|mess|ther|fruc|comp|muhar|safar|rabi[at]|juma[at]|rajab|shaab|ramad|shaww|dhuaq|dhuah';

    /**
     * @return list<IndexedDate>
     */
    public static function inText(string $text): array
    {
        return array_values(array_filter(self::both($text)));
    }

    /**
     * The year of a date in the Gregorian calendar, whatever calendar it is written in: of a date of two and
     * of a month or a year alone, the year of the day in the middle. Nothing for a date with no year, and
     * for one whose first half cannot be read.
     */
    public static function gregorianYear(string $text): ?int
    {
        [$first, $second] = self::both($text);
        $from = $first->firstDayNumber ?? 0;
        $to = ($second ?? $first)->lastDayNumber ?? 0;
        if ($from === 0 || $to === 0) {
            return null;
        }
        // The day number back to a year of the Gregorian calendar; the year before year 1 is -1.
        $day = (int) floor(($from + $to) / 2) + 32044;
        $centuries = (int) floor((4 * $day + 3) / 146097);
        $inCentury = $day - (int) floor($centuries * 146097 / 4);
        $years = (int) floor((4 * $inCentury + 3) / 1461);
        $inYear = $inCentury - (int) floor(1461 * $years / 4);
        $month = (int) floor((5 * $inYear + 2) / 153);
        $year = $centuries * 100 + $years - 4800 + (int) floor($month / 10);

        return $year < 1 ? $year - 1 : $year;
    }

    /**
     * @return array{IndexedDate|null, IndexedDate|null} the first or only date and the second, each nothing where
     *                                                   it is not there or its calendar is not known
     */
    private static function both(string $text): array
    {
        // A remark in brackets after the date is not part of it.
        if (preg_match('/^(.*)( ?\(.*)$/', $text, $match) === 1) {
            $text = $match[1];
        }
        // Letters in any case; ".", ",", "-", ":" and ";" count as spaces; a number stands by itself.
        $text = (string) preg_replace(['/(\d+|@#[^@]+@)/', '/[\s;:.,-]+/', '/^ /', '/ $/'], [' $1 ', ' ', '', ''], strtolower($text));
        if (preg_match('/^(from|bet) (.+) (and|to) (.+)/', $text, $match) === 1) {
            return [self::one($match[2]), self::one($match[4])];
        }
        if (preg_match('/^(from|bet|to|and|bef|aft|cal|est|int|abt) (.+)/', $text, $match) === 1) {
            return [self::one($match[2]), null];
        }

        return [self::one($text), null];
    }

    private static function one(string $text): ?IndexedDate
    {
        $calendar = '';
        if (preg_match('/^(@#[^@]+@) ?(.*)/', $text, $match) === 1) {
            $calendar = $match[1];
            $text = $match[2];
        }
        [$day, $month, $year] = self::parts($text);
        $calendar = self::calendar($calendar, $month, $year);
        if (!isset(self::MONTHS[$calendar])) {
            return null;
        }

        $dayNumber = (int) $day;
        $monthNumber = 0;
        if ($month !== '') {
            $place = array_search($month, self::MONTHS[$calendar], true);
            // A month of another calendar than the one named: the date keeps its year only.
            if ($place === false) {
                $dayNumber = 0;
                $month = '';
            } else {
                $monthNumber = $place + 1;
            }
        }
        $yearNumber = $calendar === self::JULIAN ? self::julianYear($year) : (int) $year;
        [$first, $last] = self::dayNumbers($calendar, $yearNumber, $monthNumber, $dayNumber);

        return new IndexedDate($dayNumber, strtoupper($month), $monthNumber, $yearNumber, $first, $last, strtoupper($calendar));
    }

    /**
     * The day, the month's letters and the year as written; each empty where the text has none.
     *
     * @return array{string, string, string}
     */
    private static function parts(string $text): array
    {
        if (preg_match('/^(\d?\d?) ?(' . self::ANY_MONTH . ') ?((?:\d+(?: b ?c)?|\d\d\d\d \/ \d{1,4})?)$/', $text, $match) === 1) {
            return [$match[1], $match[2], $match[3]];
        }
        if (preg_match('/^(\d+(?: b ?c)?|\d\d\d\d \/ \d{1,4})$/', $text, $match) === 1) {
            return ['', '', $match[1]];
        }
        // No date as GEDCOM has them: a year of three or four digits, a month and a day from anywhere in it.
        $year = preg_match('/\b(\d{3,4})\b/', $text, $match) === 1 ? $match[1] : '';
        if (preg_match('/(' . self::ANY_MONTH . ')/', $text, $match) !== 1) {
            return ['', '', $year];
        }
        $month = $match[1];

        return [preg_match('/\b(\d\d?)\b/', $text, $match) === 1 ? $match[1] : '', $month, $year];
    }

    /** The calendar a date is in: the one its month can only belong to, else the one named, else Gregorian. */
    private static function calendar(string $named, string $month, string $year): string
    {
        if (in_array($month, self::HEBREW_MONTHS, true)) {
            return self::HEBREW;
        }
        if (in_array($month, self::FRENCH_MONTHS, true)) {
            return self::FRENCH;
        }
        if (in_array($month, self::HIJRI_MONTHS, true)) {
            return self::HIJRI;
        }
        if (preg_match('/^\d+( b ?c)|\d\d\d\d \/ \d{1,4}$/', $year) === 1) {
            return self::JULIAN;
        }
        if ($named !== '') {
            return $named;
        }

        return $month === '' && preg_match('/^[345]\d\d\d$/', $year) === 1 ? self::HEBREW : self::GREGORIAN;
    }

    /** A year before Christ is below nothing; of a double year ("1750 / 51") the second counts. */
    private static function julianYear(string $year): int
    {
        if (preg_match('/^(\d\d\d\d) \/ \d{1,4}$/', $year, $match) === 1) {
            return (int) $match[1] + 1;
        }
        if (preg_match('/^(\d+) b ?c$/', $year, $match) === 1) {
            return -(int) $match[1];
        }

        return (int) $year;
    }

    /**
     * The first and the last day a date can mean: the same for a full date, a month's first and last for a
     * month and a year, a year's for a year alone, nothing for a date with no year.
     *
     * @return array{int, int}
     */
    private static function dayNumbers(string $calendar, int $year, int $month, int $day): array
    {
        if ($year === 0) {
            return [0, 0];
        }
        if ($month === 0) {
            $next = $calendar === self::JULIAN && $year === -1 ? 1 : $year + 1;

            return [self::dayNumber($calendar, $year, 1, 1), self::dayNumber($calendar, $next, 1, 1) - 1];
        }
        if ($day === 0) {
            [$nextYear, $nextMonth] = self::nextMonth($calendar, $year, $month);

            return [self::dayNumber($calendar, $year, $month, 1), self::dayNumber($calendar, $nextYear, $nextMonth, 1) - 1];
        }
        $exact = self::dayNumber($calendar, $year, $month, $day);

        return [$exact, $exact];
    }

    /**
     * @return array{int, int} the year and the month that follow a month
     */
    private static function nextMonth(string $calendar, int $year, int $month): array
    {
        if ($calendar === self::HEBREW) {
            // Adar is followed by Nisan in a year of twelve months, by Adar II in one of thirteen.
            if ($month === 6 && !HebrewCalendar::isLeap($year)) {
                return [$year, 8];
            }

            return [$year + ($month === 13 ? 1 : 0), $month % 13 + 1];
        }
        $months = count(self::MONTHS[$calendar]);
        if ($month !== $months) {
            return [$year, $month % $months + 1];
        }

        return [$calendar === self::JULIAN && $year === -1 ? 1 : $year + 1, 1];
    }

    private static function dayNumber(string $calendar, int $year, int $month, int $day): int
    {
        return match ($calendar) {
            self::GREGORIAN => self::plainDayNumber($year, $month, $day, true),
            self::JULIAN => self::plainDayNumber($year, $month, $day, false),
            self::HEBREW => HebrewCalendar::dayNumber($year, $month, $day),
            self::FRENCH => 2375444 + $day + $month * 30 + $year * 365 + (int) floor($year / 4),
            self::HIJRI => $day + 29 * ($month - 1) + (int) floor((6 * $month - 1) / 11) + $year * 354 + (int) floor((3 + 11 * $year) / 30) + 1948085,
            default => 0,
        };
    }

    /** A day of the Gregorian or the Julian calendar; the year before year 1 is -1, there is no year 0. */
    private static function plainDayNumber(int $year, int $month, int $day, bool $gregorian): int
    {
        if ($year < 0) {
            $year++;
        }
        $early = (int) floor((14 - $month) / 12);
        $year = $year + 4800 - $early;
        $month = $month + 12 * $early - 3;
        $days = $day + (int) floor((153 * $month + 2) / 5) + 365 * $year + (int) floor($year / 4);

        return $gregorian ? $days - (int) floor($year / 100) + (int) floor($year / 400) - 32045 : $days - 32083;
    }
}
