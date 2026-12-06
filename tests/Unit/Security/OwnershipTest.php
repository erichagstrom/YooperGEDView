<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Security;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Security\Ownership;

#[CoversClass(Ownership::class)]
final class OwnershipTest extends TestCase
{
    public function testAUserMayChangeTheirOwnThings(): void
    {
        self::assertTrue($this->ownership('anna', [])->mayChange('anna'));
    }

    public function testAUserMayNotChangeAnotherUsersThings(): void
    {
        self::assertFalse($this->ownership('anna', [])->mayChange('bert'));
    }

    public function testATreesThingsAreForItsAdministrators(): void
    {
        self::assertTrue($this->ownership('anna', ['sample.ged' => true])->mayChange('sample.ged'));
        self::assertFalse($this->ownership('bert', ['sample.ged' => false])->mayChange('sample.ged'));
    }

    public function testAUserNamedLikeATreeGainsNothing(): void
    {
        self::assertFalse($this->ownership('sample.ged', ['sample.ged' => false])->mayChange('sample.ged'));
    }

    public function testAVisitorMayChangeNothing(): void
    {
        self::assertFalse($this->ownership('', ['sample.ged' => true])->mayChange('sample.ged'));
        self::assertFalse($this->ownership('', [])->mayChange(''));
    }

    public function testNothingBelongsToNobody(): void
    {
        self::assertFalse($this->ownership('anna', [])->mayChange(''));
    }

    /**
     * @param array<string, bool> $trees whether the user administers each tree there is
     */
    private function ownership(string $user, array $trees): Ownership
    {
        return new Ownership($user, static fn(string $tree): ?bool => $trees[$tree] ?? null);
    }
}
