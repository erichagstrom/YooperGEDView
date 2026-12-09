<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Text;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Text\IndexUpperCase;

#[CoversClass(IndexUpperCase::class)]
final class IndexUpperCaseTest extends TestCase
{
    public function testLettersTheTableKnowsBecomeCapitals(): void
    {
        self::assertSame('ÅKERSTRÖM, BJÖRN', IndexUpperCase::of('Åkerström, Björn'));
        self::assertSame('ПЕТРОВ', IndexUpperCase::of('Петров'));
        self::assertSame('ΠΑΠΑΔΌΠΟΥΛΟΣ', IndexUpperCase::of('Παπαδόπουλος'));
    }

    public function testLettersTheTableDoesNotKnowStayAsTheyAre(): void
    {
        self::assertSame('ŠťASTNÝ', IndexUpperCase::of('Šťastný'));
        self::assertSame('GROß', IndexUpperCase::of('Groß'));
        self::assertSame('לוי 李', IndexUpperCase::of('לוי 李'));
    }

    public function testADotlessIBecomesADottedCapital(): void
    {
        self::assertSame('YİLDİZ', IndexUpperCase::of('Yıldız'));
    }

    public function testNothingStaysNothing(): void
    {
        self::assertSame('', IndexUpperCase::of(''));
    }
}
