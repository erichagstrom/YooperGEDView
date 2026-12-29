<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Checks;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class PlantedFailureTest extends TestCase
{
    public function testTheGateMustRefuseThis(): void
    {
        self::fail('Planted failure: this pull request must not merge.');
    }
}
