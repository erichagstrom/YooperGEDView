<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Privacy;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Privacy\ExportRights;

#[CoversClass(ExportRights::class)]
final class ExportRightsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function cases(): iterable
    {
        yield 'a visitor asking for the site administrator' => ['visitor', 'admin', 'visitor'];
        yield 'a visitor asking for a tree administrator' => ['visitor', 'gedadmin', 'visitor'];
        yield 'a visitor asking for a member' => ['visitor', 'user', 'visitor'];
        yield 'a visitor asking for no privacy' => ['visitor', 'none', 'visitor'];
        yield 'a limited member asking for a member' => ['limited', 'user', 'visitor'];
        yield 'a limited member asking for no privacy' => ['limited', 'none', 'visitor'];
        yield 'a member asking for the site administrator' => ['member', 'admin', 'visitor'];
        yield 'a member asking for a tree administrator' => ['member', 'gedadmin', 'visitor'];
        yield 'a member asking for a member' => ['member', 'user', 'user'];
        yield 'a member asking for a visitor' => ['member', 'visitor', 'visitor'];
        yield 'a member asking for no privacy' => ['member', 'none', 'user'];
        yield 'a tree administrator asking for the site administrator' => ['tree', 'admin', 'visitor'];
        yield 'a tree administrator asking for their own' => ['tree', 'gedadmin', 'gedadmin'];
        yield 'a tree administrator asking for a member' => ['tree', 'user', 'user'];
        yield 'a tree administrator asking for no privacy' => ['tree', 'none', 'gedadmin'];
        yield 'the site administrator asking for their own' => ['site', 'admin', 'admin'];
        yield 'the site administrator asking for a tree administrator' => ['site', 'gedadmin', 'gedadmin'];
        yield 'the site administrator asking for no privacy' => ['site', 'none', 'none'];
        yield 'something unknown' => ['site', 'root', 'visitor'];
        yield 'nothing' => ['member', '', 'visitor'];
    }

    #[DataProvider('cases')]
    public function testNobodyBorrowsMoreThanTheirOwn(string $who, string $asked, string $used): void
    {
        $rights = new ExportRights($who === 'member', $who === 'tree', $who === 'site');

        self::assertSame($used, $rights->allowed($asked));
    }
}
