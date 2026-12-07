<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Tree;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Tree\RecordLimits;

#[CoversClass(RecordLimits::class)]
final class RecordLimitsTest extends TestCase
{
    public function testARecordThatFitsHasNothingTooLong(): void
    {
        $record = "0 @I" . str_repeat('1', RecordLimits::ID - 1) . "@ INDI\n1 NAME Aino /Kivela/\n1 OBJE\n2 FILE " . str_repeat('f', RecordLimits::FILE);

        self::assertSame([], (new RecordLimits())->tooLong($record));
        self::assertSame([], (new RecordLimits())->tooLong('0 @X1@ _' . str_repeat('A', RecordLimits::KIND - 1)));
    }

    public function testAnIdOneTooLongIsNamedWithItsLimit(): void
    {
        self::assertSame(
            ['The record\'s ID is 21 characters long; it may be at most 20.'],
            (new RecordLimits())->tooLong('0 @I' . str_repeat('1', RecordLimits::ID) . "@ INDI\n1 NAME Aino /Kivela/"),
        );
    }

    public function testAKindOneTooLongIsNamedWithItsLimit(): void
    {
        self::assertSame(
            ['The kind of record ("_ABCDEFGHIJKLMNO") is 16 characters long; it may be at most 15.'],
            (new RecordLimits())->tooLong("0 @X1@ _ABCDEFGHIJKLMNO\n1 NOTE x"),
        );
    }

    public function testEveryFileOneTooLongIsNamed(): void
    {
        $record = "0 @M1@ OBJE\n1 FILE " . str_repeat('f', RecordLimits::FILE + 1) . "\n1 TITL t\n0 @X@ X\n2 FILE " . str_repeat('ö', RecordLimits::FILE + 5);

        self::assertSame(
            ['A file name is 256 characters long; it may be at most 255.', 'A file name is 260 characters long; it may be at most 255.'],
            (new RecordLimits())->tooLong($record),
        );
    }

    public function testAFileNameWrittenOverSeveralLinesIsMeasuredWhole(): void
    {
        $record = "0 @M1@ OBJE\n1 FILE media/" . str_repeat('f', 200) . "\n2 CONC " . str_repeat('g', 50) . "\n2 CONC .jpg\n1 TITL t";

        self::assertSame(['A file name is 260 characters long; it may be at most 255.'], (new RecordLimits())->tooLong($record));
        self::assertSame([], (new RecordLimits())->tooLong("0 @M1@ OBJE\n1 FILE media/a\n2 CONC b.jpg\n1 NOTE x\n2 CONC " . str_repeat('n', 300)));
    }

    public function testTheLimitsCountCharacters(): void
    {
        self::assertSame([], (new RecordLimits())->tooLong('0 @' . str_repeat('ö', RecordLimits::ID) . "@ INDI\n1 FILE " . str_repeat('ö', RecordLimits::FILE)));
    }
}
