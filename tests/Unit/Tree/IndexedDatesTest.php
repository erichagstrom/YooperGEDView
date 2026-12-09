<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Tree;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Tree\IndexedDate;
use YooperGEDView\Tree\IndexedDates;

/**
 * What is expected here is what PhpGedView's own GedcomDate read from the same texts (decision 251); sixty
 * thousand more were compared when this was written.
 */
#[CoversClass(IndexedDates::class)]
final class IndexedDatesTest extends TestCase
{
    /**
     * @param list<array{int, string, int, int, int, int, string}> $expected each date as its day, its month's
     *                                                                       letters and number, its year, its
     *                                                                       first and last day number and its
     *                                                                       calendar
     */
    #[DataProvider('texts')]
    public function testADateIsReadAsItWasBefore(string $text, array $expected): void
    {
        $read = array_map(
            static fn(IndexedDate $date): array => [$date->day, $date->month, $date->monthNumber, $date->year, $date->firstDayNumber, $date->lastDayNumber, $date->calendar],
            IndexedDates::inText($text),
        );

        self::assertSame($expected, $read);
    }

    /**
     * @return list<array{string, list<array{int, string, int, int, int, int, string}>}>
     */
    public static function texts(): array
    {
        return [
            ['12 MAR 1890', [[12, 'MAR', 3, 1890, 2411439, 2411439, '@#DGREGORIAN@']]],
            ['MAR 1890', [[0, 'MAR', 3, 1890, 2411428, 2411458, '@#DGREGORIAN@']]],
            ['1890', [[0, '', 0, 1890, 2411369, 2411733, '@#DGREGORIAN@']]],
            ['ABT 1850', [[0, '', 0, 1850, 2396759, 2397123, '@#DGREGORIAN@']]],
            ['BEF 1930', [[0, '', 0, 1930, 2425978, 2426342, '@#DGREGORIAN@']]],
            ['FROM 1875 TO 1876', [[0, '', 0, 1875, 2405890, 2406254, '@#DGREGORIAN@'], [0, '', 0, 1876, 2406255, 2406620, '@#DGREGORIAN@']]],
            ['BET 1 MAY 1900 AND 3 MAY 1900', [[1, 'MAY', 5, 1900, 2415141, 2415141, '@#DGREGORIAN@'], [3, 'MAY', 5, 1900, 2415143, 2415143, '@#DGREGORIAN@']]],
            ['12 jun. 2025', [[12, 'JUN', 6, 2025, 2460839, 2460839, '@#DGREGORIAN@']]],
            ['29 FEB 1900', [[29, 'FEB', 2, 1900, 2415080, 2415080, '@#DGREGORIAN@']]],
            ['FEB 1900', [[0, 'FEB', 2, 1900, 2415052, 2415079, '@#DGREGORIAN@']]],
            ['FEB 2000', [[0, 'FEB', 2, 2000, 2451576, 2451604, '@#DGREGORIAN@']]],
            ['12 JUN 2025 (as the book says)', [[12, 'JUN', 6, 2025, 2460839, 2460839, '@#DGREGORIAN@']]],
            ['(lost)', [[0, '', 0, 0, 0, 0, '@#DGREGORIAN@']]],
            ['', [[0, '', 0, 0, 0, 0, '@#DGREGORIAN@']]],
            ['unknown', [[0, '', 0, 0, 0, 0, '@#DGREGORIAN@']]],
            ['3 MAY', [[3, 'MAY', 5, 0, 0, 0, '@#DGREGORIAN@']]],
            ['summer of 1885', [[0, '', 0, 1885, 2409543, 2409907, '@#DGREGORIAN@']]],
            ['in mar 12 of 1881', [[12, 'MAR', 3, 1881, 2408152, 2408152, '@#DGREGORIAN@']]],
            ['6/12/2025', [[0, '', 0, 2025, 2460677, 2461041, '@#DGREGORIAN@']]],
            ['20250612', [[0, '', 0, 20250612, 7398105213, 7398105578, '@#DGREGORIAN@']]],
            ['44 B.C.', [[0, '', 0, -44, 1705353, 1705717, '@#DJULIAN@']]],
            ['15 MAR 44 BC', [[15, 'MAR', 3, -44, 1705426, 1705426, '@#DJULIAN@']]],
            ['@#DJULIAN@ 1 B.C.', [[0, '', 0, -1, 1721058, 1721423, '@#DJULIAN@']]],
            ['@#DJULIAN@ DEC 1 B.C.', [[0, 'DEC', 12, -1, 1721393, 1721423, '@#DJULIAN@']]],
            ['11 FEB 1731/32', [[11, 'FEB', 2, 1732, 2353712, 2353712, '@#DJULIAN@']]],
            ['@#DJULIAN@ 4 OCT 1582', [[4, 'OCT', 10, 1582, 2299160, 2299160, '@#DJULIAN@']]],
            ['15 OCT 1582', [[15, 'OCT', 10, 1582, 2299161, 2299161, '@#DGREGORIAN@']]],
            ['@#DHEBREW@ 5 TSH 5660', [[5, 'TSH', 1, 5660, 2414907, 2414907, '@#DHEBREW@']]],
            ['ADR 5755', [[0, 'ADR', 6, 5755, 2449750, 2449779, '@#DHEBREW@']]],
            ['ADR 5757', [[0, 'ADR', 6, 5757, 2450488, 2450517, '@#DHEBREW@']]],
            ['ADS 5757', [[0, 'ADS', 7, 5757, 2450518, 2450546, '@#DHEBREW@']]],
            ['ELL 5760', [[0, 'ELL', 13, 5760, 2451789, 2451817, '@#DHEBREW@']]],
            ['5700', [[0, '', 0, 5700, 2429521, 2429905, '@#DHEBREW@']]],
            ['2999', [[0, '', 0, 2999, 2816423, 2816787, '@#DGREGORIAN@']]],
            ['@#DFRENCH R@ 1 VEND 1', [[1, 'VEND', 1, 1, 2375840, 2375840, '@#DFRENCH R@']]],
            ['@#DFRENCH R@ COMP 3', [[0, 'COMP', 13, 3, 2376930, 2376935, '@#DFRENCH R@']]],
            ['18 BRUM 8', [[18, 'BRUM', 2, 8, 2378444, 2378444, '@#DFRENCH R@']]],
            ['@#DHIJRI@ 1 MUHAR 1', [[1, 'MUHAR', 1, 1, 1948440, 1948440, '@#DHIJRI@']]],
            ['DHUAH 1400', [[0, 'DHUAH', 12, 1400, 2444524, 2444552, '@#DHIJRI@']]],
            ['@#DROMAN@ 5 JAN 700', [[5, 'JAN', 1, 700, 0, 0, '@#DROMAN@']]],
            ['@#DROMAN@ 700', [[0, '', 0, 700, 0, -1, '@#DROMAN@']]],
            ['@#DUNKNOWN@ 5 JAN 1900', []],
            ['@#DUNKNOWN@ 5 TSH 5660', [[5, 'TSH', 1, 5660, 2414907, 2414907, '@#DHEBREW@']]],
            ['@#DHEBREW@ 5 JAN 5000', [[0, '', 0, 5000, 2173846, 2174228, '@#DHEBREW@']]],
            ['@#DGREGORIAN@ 5 TSH 5660', [[5, 'TSH', 1, 5660, 2414907, 2414907, '@#DHEBREW@']]],
        ];
    }

    #[DataProvider('years')]
    public function testADateHasTheGregorianYearItHadBefore(string $text, ?int $year): void
    {
        self::assertSame($year, IndexedDates::gregorianYear($text));
    }

    /**
     * @return list<array{string, int|null}>
     */
    public static function years(): array
    {
        return [
            ['12 MAR 1890', 1890],
            ['ABT 1850', 1850],
            ['BET 1900 AND 1910', 1905],
            ['FROM DEC 1899 TO JAN 1900', 1899],
            ['@#DHEBREW@ 5 TSH 5760', 1999],
            ['@#DJULIAN@ 44 B.C.', -44],
            ['@#DJULIAN@ 25 DEC 1700', 1701],
            ['3 MAY', null],
            ['', null],
            ['unknown', null],
            ['@#DUNKNOWN@ 5 JAN 1900', null],
            ['@#DROMAN@ 700', null],
            ['BET @#DUNKNOWN@ 1 JAN 1900 AND 1910', null],
            ['BET 1900 AND @#DUNKNOWN@ 1 JAN 1910', 1900],
            ['18 BRUM 8', 1799],
        ];
    }
}
