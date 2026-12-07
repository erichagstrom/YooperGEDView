<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Tree;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Tree\DateText;

#[CoversClass(DateText::class)]
final class DateTextTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function read(): array
    {
        return [
            'day month year' => ['12 JUN 2025'],
            'one-digit day' => ['1 JAN 1900'],
            'month year' => ['JUN 2025'],
            'year' => ['1890'],
            'a three-digit year' => ['890'],
            'small letters' => ['12 jun 2025'],
            'punctuation taken as spaces' => ['12-JUN-2025'],
            'about' => ['ABT 1890'],
            'calculated' => ['CAL 12 JUN 1890'],
            'estimated' => ['EST JUN 1890'],
            'before' => ['BEF 1900'],
            'after' => ['AFT 1 JAN 1900'],
            'between' => ['BET 1890 AND 1895'],
            'from to' => ['FROM 12 JUN 1890 TO 1 JAN 1900'],
            'from' => ['FROM 1890'],
            'to' => ['TO 1890'],
            'interpreted, with text' => ['INT 1890 (about thirty in the census)'],
            'text alone' => ['(in the spring, after the flood)'],
            'a date and text' => ['12 JUN 2025 (as the letter has it)'],
            'before Christ' => ['44 B.C.'],
            'a dual year' => ['11 FEB 1731/32'],
            'Gregorian escape' => ['@#DGREGORIAN@ 12 JUN 2025'],
            'Julian escape' => ['@#DJULIAN@ 1 MAR 1700'],
            'Hebrew escape' => ['@#DHEBREW@ 1 TSH 5785'],
            'Hebrew month alone' => ['1 TSH 5785'],
            'French escape' => ['@#DFRENCH R@ 1 VEND 0002'],
            'Hijri escape' => ['@#DHIJRI@ 1 MUHAR 1400'],
            'Roman escape' => ['@#DROMAN@ 753'],
            'an escape inside a range' => ['BET @#DJULIAN@ 1700 AND @#DJULIAN@ 1710'],
            'spaces around' => ['  12 JUN 2025  '],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function notRead(): array
    {
        return [
            'blank' => [''],
            'digits run together' => ['20250612'],
            'a five-digit year' => ['12025'],
            'slashes' => ['6/12/2025'],
            'dots and numbers only' => ['12.06.2025'],
            'month first, in words' => ['June 12, 2025'],
            'a month spelled out' => ['12 JUNE 2025'],
            'a day and month with no year' => ['12 JUN'],
            'a month alone' => ['JUN'],
            'day 0' => ['0 JUN 2025'],
            'day 32' => ['32 JUN 2025'],
            'a three-digit day' => ['112 JUN 2025'],
            'between with no and' => ['BET 1890'],
            'and alone' => ['AND 1890'],
            'between with to' => ['BET 1890 TO 1895'],
            'from with and' => ['FROM 1890 AND 1895'],
            'a range with a bad end' => ['BET 1890 AND 20250612'],
            'a qualifier alone' => ['ABT'],
            'words' => ['sometime in the spring'],
            'an unknown escape' => ['@#DUNKNOWN@ 1890'],
            'a month of another calendar' => ['@#DGREGORIAN@ 1 TSH 5785'],
            'text not closed' => ['1890 (about'],
            'text in the middle' => ['ABT (thirty) 1890'],
        ];
    }

    #[DataProvider('read')]
    public function testADateInAGedcomFormIsRead(string $date): void
    {
        self::assertTrue(DateText::isRead($date));
    }

    #[DataProvider('notRead')]
    public function testADateInNoGedcomFormIsNotRead(string $date): void
    {
        self::assertFalse(DateText::isRead($date));
    }

    public function testTheExamplesAreRead(): void
    {
        foreach (DateText::EXAMPLES as $example) {
            self::assertTrue(DateText::isRead($example));
        }
    }

    public function testTheNoticeNamesEachDateAndGivesTwoExamples(): void
    {
        self::assertSame('', DateText::notice([]));
        self::assertSame(
            'The date "20250612" was saved as typed, but it was not understood. The date "6/12/2025" was saved as typed, '
            . 'but it was not understood. Dates are understood when written like "12 JUN 2025" or "ABT 1890".',
            DateText::notice(['20250612', '6/12/2025']),
        );
    }
}
