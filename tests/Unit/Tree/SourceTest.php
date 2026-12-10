<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Unit\Tree;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Tree\GedcomLines;
use YooperGEDView\Tree\NameLines;
use YooperGEDView\Tree\Source;

/**
 * What is expected is what PhpGedView 4.3.0 read from the same texts (decision 262).
 */
#[CoversClass(Source::class)]
#[UsesClass(NameLines::class)]
#[UsesClass(GedcomLines::class)]
final class SourceTest extends TestCase
{
    public function testTheTitlesAreTheLinesAtTheFirstLevel(): void
    {
        $source = new Source("0 @S1@ SOUR\n1 TITL Census 1900, page 9\n2 ROMN Roman\n1 ABBR Short");

        self::assertSame(['Census 1900, page 9', 'Roman'], array_column($source->titles(), 'value'));
        self::assertSame([], (new Source("0 @S1@ SOUR\n1 ABBR Short\n2 TITL Under"))->titles());
    }

    public function testTheAuthorIsReadWithTheLinesThatGoOn(): void
    {
        $source = new Source("0 @S1@ SOUR\n1 AUTH Maki,\n2 CONC Toivo\n2 CONT and others\n1 TITL T");

        self::assertSame("Maki,Toivo\nand others", $source->author(false));
        self::assertSame("Maki, Toivo\nand others", $source->author(true));
    }

    public function testASourceWithoutAnAuthorHasNone(): void
    {
        self::assertNull((new Source("0 @S1@ SOUR\n1 TITL T"))->author(false));
        self::assertSame('', (new Source("0 @S1@ SOUR\n1 AUTH"))->author(false));
    }
}
