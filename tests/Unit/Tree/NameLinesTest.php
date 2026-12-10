<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Unit\Tree;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Tree\NameLines;

/**
 * What is expected is what PhpGedView 4.3.0 read from the same texts (decision 262).
 */
#[CoversClass(NameLines::class)]
final class NameLinesTest extends TestCase
{
    public function testEachLineOfTheTagIsANameFollowedByItsOtherSpellings(): void
    {
        $text = "0 @S1@ SOUR\n1 TITL Census 1900\n2 ROMN Roman\n3 NOTE under\n2 _HEB Other\n2 NOTE not a spelling\n1 AUTH Maki\n1 TITL Second";

        self::assertSame([
            ['type' => 'TITL', 'value' => 'Census 1900', 'lines' => "1 TITL Census 1900\n2 ROMN Roman\n3 NOTE under\n2 _HEB Other\n2 NOTE not a spelling"],
            ['type' => 'ROMN', 'value' => 'Roman', 'lines' => "2 ROMN Roman\n3 NOTE under"],
            ['type' => '_HEB', 'value' => 'Other', 'lines' => '2 _HEB Other'],
            ['type' => 'TITL', 'value' => 'Second', 'lines' => '1 TITL Second'],
        ], NameLines::at($text, 'TITL', '1', 2));
    }

    public function testALineWithoutAValueIsNoName(): void
    {
        self::assertSame([], NameLines::at("0 @S1@ SOUR\n1 TITL\n2 ROMN Roman\n2 TITL Deeper", 'TITL', '1', 2));
    }

    public function testASpellingWithoutAValueIsLeftOut(): void
    {
        self::assertSame(['TITL', 'FONE'], array_column(NameLines::at("0 @S1@ SOUR\n1 TITL A\n2 ROMN\n2 FONE B", 'TITL', '1', 2), 'type'));
    }

    public function testTheValueIsKeptAsWritten(): void
    {
        self::assertSame([' spaced', '0'], array_column(NameLines::at("0 @S1@ SOUR\n1 TITL  spaced\n1 TITL 0", 'TITL', '1', 2), 'value'));
    }
}
