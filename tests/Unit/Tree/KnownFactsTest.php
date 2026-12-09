<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Tree;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Tree\KnownFacts;

#[CoversClass(KnownFacts::class)]
final class KnownFactsTest extends TestCase
{
    public function testAFactTheProgramHasANameForIsKnown(): void
    {
        self::assertTrue(KnownFacts::has('BIRT'));
        self::assertTrue(KnownFacts::has('_MARNM'));
        self::assertTrue(KnownFacts::has('BIRT:PLAC'));
    }

    public function testAnyOtherTagIsNot(): void
    {
        self::assertFalse(KnownFacts::has('Reunion'));
        self::assertFalse(KnownFacts::has('birt'));
        self::assertFalse(KnownFacts::has(''));
    }
}
