<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Unit\Tree;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Tree\GedcomLines;
use YooperGEDView\Tree\MediaObject;
use YooperGEDView\Tree\NameLines;

/**
 * What is expected is what PhpGedView 4.3.0 read from the same texts (decision 262).
 */
#[CoversClass(MediaObject::class)]
#[UsesClass(NameLines::class)]
#[UsesClass(GedcomLines::class)]
final class MediaObjectTest extends TestCase
{
    public function testOlderFilesHaveTheTitleAtTheFirstLevel(): void
    {
        $object = new MediaObject("0 @M1@ OBJE\n1 FILE pictures/farm.jpg\n2 TITL Under the file\n1 TITL The farm\n2 ROMN Farm");

        self::assertSame(['The farm', 'Farm'], array_column($object->titles(), 'value'));
        self::assertSame('The farm', $object->title(false));
    }

    public function testLaterOnesHaveItUnderTheFile(): void
    {
        $object = new MediaObject("0 @M1@ OBJE\n1 FILE pictures/farm.jpg\n2 FORM jpg\n2 TITL Under the file\n3 ROMN Deep");

        self::assertSame(['Under the file', 'Deep'], array_column($object->titles(), 'value'));
        self::assertSame('Under the file', $object->title(false));
        self::assertSame('pictures/farm.jpg', $object->file(false));
    }

    public function testAnObjectWithoutATitleGoesByItsFile(): void
    {
        $object = new MediaObject("0 @M1@ OBJE\n1 FILE pictures/farm.jpg\n1 TITL");

        self::assertSame([], $object->titles());
        self::assertSame('pictures/farm.jpg', $object->title(false));
    }

    public function testAnObjectWithoutAFileHasNone(): void
    {
        $object = new MediaObject("0 @M1@ OBJE\n1 NOTE n");

        self::assertNull($object->file(false));
        self::assertNull($object->title(false));
    }
}
