<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

/**
 * Whether the program reads a date as typed: the forms GEDCOM 5.5.1 has, and no more. GedcomDate in app/ takes
 * any text and does the best it can, so `20250612` is read as the year 20250612 and `6/12/2025` as nothing, and
 * nobody is told. A date that is not read is still kept as typed (people record what a document says); the page
 * that follows the save says so (decision 189).
 *
 * Read as GedcomDate reads it: letters in any case, and `.`, `,`, `-`, `:` and `;` taken as spaces.
 */
final readonly class DateText
{
    /** Two dates the program reads, shown with a date it does not. */
    public const array EXAMPLES = ['12 JUN 2025', 'ABT 1890'];

    /** The months of each calendar, by the calendar escape that names it. */
    private const array MONTHS = [
        '@#dgregorian@' => 'jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec',
        '@#djulian@' => 'jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec',
        '@#droman@' => 'jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec',
        '@#dhebrew@' => 'tsh|csh|ksl|tvt|shv|adr|ads|nsn|iyr|svn|tmz|aav|ell',
        '@#dfrench r@' => 'vend|brum|frim|nivo|pluv|vent|germ|flor|prai|mess|ther|fruc|comp',
        '@#dhijri@' => 'muhar|safar|rabia|rabit|jumaa|jumat|rajab|shaab|ramad|shaww|dhuaq|dhuah',
    ];

    /**
     * True when the whole text is a date in a form GEDCOM 5.5.1 has; false for anything else, blank included.
     */
    public static function isRead(string $date): bool
    {
        $date = trim($date);
        // Text in brackets: alone, it is a date phrase; after a date, it says more about it.
        if (preg_match('/^([^()]*)\([^()]*\)$/', $date, $match) === 1) {
            $date = trim($match[1]);
            if ($date === '') {
                return true;
            }
        }
        $date = (string) preg_replace(
            ['/(\d+|@#[^@]+@)/', '/[\s;:.,-]+/', '/^ /', '/ $/'],
            [' $1 ', ' ', '', ''],
            strtolower($date),
        );

        if (preg_match('/^(?:from (.+) to|bet (.+) and) (.+)$/', $date, $match) === 1) {
            return self::isOneDate($match[1] !== '' ? $match[1] : $match[2]) && self::isOneDate($match[3]);
        }
        if (preg_match('/^(?:from|to|bef|aft|abt|cal|est|int) (.+)$/', $date, $match) === 1) {
            return self::isOneDate($match[1]);
        }

        return self::isOneDate($date);
    }

    /**
     * One sentence for each date that was kept but not read, and two that would be; '' when there are none.
     *
     * @param list<string> $dates as typed
     */
    public static function notice(array $dates): string
    {
        if ($dates === []) {
            return '';
        }
        $sentences = [];
        foreach ($dates as $date) {
            $sentences[] = sprintf('The date "%s" was saved as typed, but it was not understood.', $date);
        }
        $sentences[] = sprintf('Dates are understood when written like "%s" or "%s".', ...self::EXAMPLES);

        return implode(' ', $sentences);
    }

    /**
     * A single date, with or without a calendar escape: day month year, month year, or year.
     */
    private static function isOneDate(string $date): bool
    {
        // With no calendar escape, a month names its calendar, as GedcomDate takes it.
        $months = implode('|', array_unique(self::MONTHS));
        if (preg_match('/^(@#[^@]+@) (.+)$/', $date, $match) === 1) {
            if (!isset(self::MONTHS[$match[1]])) {
                return false;
            }
            $months = self::MONTHS[$match[1]];
            $date = $match[2];
        }
        $year = '(\d{1,4})(?: b c| \/ \d{1,2})?';
        if (preg_match('/^' . $year . '$/', $date) === 1) {
            return true;
        }
        if (preg_match('/^(?:(\d{1,2}) )?(?:' . $months . ') ' . $year . '$/', $date, $match) !== 1) {
            return false;
        }

        return $match[1] === '' || ((int) $match[1] >= 1 && (int) $match[1] <= 31);
    }
}
