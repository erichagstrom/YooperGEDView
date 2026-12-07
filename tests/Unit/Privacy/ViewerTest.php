<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Privacy;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Privacy\Viewer;

#[CoversClass(Viewer::class)]
final class ViewerTest extends TestCase
{
    public function testTheSameViewerHasTheSameKey(): void
    {
        self::assertSame(
            (new Viewer(1, 'member', 1, false, true, 'I8'))->key,
            (new Viewer(1, 'member', 1, false, true, 'I8'))->key,
        );
    }

    /**
     * @return iterable<string, array{Viewer}>
     */
    public static function otherViewers(): iterable
    {
        yield 'another tree' => [new Viewer(2, 'member', 1, false, true, 'I8')];
        yield 'another user' => [new Viewer(1, 'relative', 1, false, true, 'I8')];
        yield 'a visitor' => [new Viewer(1, '', 2, false, false, '')];
        yield 'another level' => [new Viewer(1, 'member', 0, false, true, 'I8')];
        yield 'an administrator of the tree' => [new Viewer(1, 'member', 1, true, true, 'I8')];
        yield 'no access to the tree' => [new Viewer(1, 'member', 1, false, false, 'I8')];
        yield 'another person in the tree' => [new Viewer(1, 'member', 1, false, true, 'I9')];
        yield 'no person in the tree' => [new Viewer(1, 'member', 1, false, true, '')];
    }

    #[DataProvider('otherViewers')]
    public function testAViewerWhoDiffersInAnythingHasAnotherKey(Viewer $other): void
    {
        self::assertNotSame((new Viewer(1, 'member', 1, false, true, 'I8'))->key, $other->key);
    }

    public function testWhatIsInANameCannotPassForAnotherViewer(): void
    {
        // The made-up user of a download and a member whose name ends in a digit must not share answers.
        self::assertNotSame(
            (new Viewer(1, 'member1', 1, false, true, 'I8'))->key,
            (new Viewer(1, 'member', 11, false, true, 'I8'))->key,
        );
    }
}
