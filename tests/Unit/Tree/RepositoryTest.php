<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Unit\Tree;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Tree\NameLines;
use YooperGEDView\Tree\Repository;

/**
 * What is expected is what PhpGedView 4.3.0 read from the same texts (decision 262).
 */
#[CoversClass(Repository::class)]
#[UsesClass(NameLines::class)]
final class RepositoryTest extends TestCase
{
    public function testTheNamesAreTheLinesAtTheFirstLevel(): void
    {
        $repository = new Repository("0 @R1@ REPO\n1 NAME County Archive\n2 FONE Kaunti\n1 ADDR 1 Main Street\n2 NAME Not this");

        self::assertSame(['County Archive', 'Kaunti'], array_column($repository->names(), 'value'));
        self::assertSame(['NAME', 'FONE'], array_column($repository->names(), 'type'));
        self::assertSame([], (new Repository("0 @R1@ REPO\n1 ADDR 1 Main Street"))->names());
    }
}
