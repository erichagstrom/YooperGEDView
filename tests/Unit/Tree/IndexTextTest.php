<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Tree;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Tree\IndexText;

#[CoversClass(IndexText::class)]
final class IndexTextTest extends TestCase
{
    public function testTextThatFitsIsKeptWhole(): void
    {
        $text = str_repeat('a', IndexText::PLACE);

        self::assertSame($text, IndexText::cut($text, IndexText::PLACE));
        self::assertSame(str_repeat('a', IndexText::PLACE - 1), IndexText::cut(str_repeat('a', IndexText::PLACE - 1), IndexText::PLACE));
        self::assertSame('', IndexText::cut('', IndexText::PLACE));
        self::assertTrue(IndexText::fits($text, IndexText::PLACE));
    }

    public function testLongerTextIsCutToTheLimit(): void
    {
        $cut = IndexText::cut(str_repeat('a', IndexText::PLACE + 1), IndexText::PLACE);

        self::assertSame(str_repeat('a', IndexText::PLACE), $cut);
        self::assertFalse(IndexText::fits(str_repeat('a', IndexText::PLACE + 1), IndexText::PLACE));
    }

    public function testTheLimitCountsCharactersAndACutNeverSplitsOne(): void
    {
        // "ö" is two bytes and "𐐷" four: 255 of either fit a column of 255 characters.
        foreach (["\u{F6}", "\u{10437}"] as $letter) {
            self::assertTrue(IndexText::fits(str_repeat($letter, IndexText::NAME), IndexText::NAME));
            $cut = IndexText::cut('x' . str_repeat($letter, IndexText::NAME), IndexText::NAME);
            self::assertNotNull($cut);
            self::assertTrue(mb_check_encoding($cut, 'UTF-8'));
            self::assertSame(IndexText::NAME, mb_strlen($cut, 'UTF-8'));
            self::assertSame('x' . str_repeat($letter, IndexText::NAME - 1), $cut);
        }
    }

    public function testNoneStaysNone(): void
    {
        self::assertNull(IndexText::cut(null, IndexText::NAME));
    }

    public function testATagIsMeasuredAndNotCut(): void
    {
        self::assertTrue(IndexText::fits('_ABCDEFGHIJKLMN', IndexText::TAG));
        self::assertFalse(IndexText::fits('_ABCDEFGHIJKLMNO', IndexText::TAG));
    }
}
