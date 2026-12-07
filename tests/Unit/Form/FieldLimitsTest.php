<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Form;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Form\FieldLimits;

#[CoversClass(FieldLimits::class)]
final class FieldLimitsTest extends TestCase
{
    public function testFieldsThatFitAreNotRefused(): void
    {
        self::assertNull(FieldLimits::refusal([
            'The title' => [str_repeat('t', FieldLimits::TEXT), FieldLimits::TEXT],
            'The user name' => [str_repeat('u', FieldLimits::USER_NAME - 1), FieldLimits::USER_NAME],
            'The comment' => [null, FieldLimits::TEXT],
            'The note' => ['', FieldLimits::TEXT],
        ]));
    }

    public function testEachFieldOneTooLongIsNamedWithItsLimit(): void
    {
        self::assertSame(
            'Nothing was saved. The title is 256 characters long; it may be at most 255. The user name is 33 characters long; it may be at most 32.',
            FieldLimits::refusal([
                'The title' => [str_repeat('t', FieldLimits::TEXT + 1), FieldLimits::TEXT],
                'The address' => ['http://example.org/', FieldLimits::TEXT],
                'The user name' => [str_repeat('u', FieldLimits::USER_NAME + 1), FieldLimits::USER_NAME],
            ]),
        );
    }

    public function testTheLimitsCountCharacters(): void
    {
        self::assertNull(FieldLimits::refusal(['The title' => [str_repeat("\u{F6}", FieldLimits::TEXT), FieldLimits::TEXT]]));
        self::assertNotNull(FieldLimits::refusal(['The title' => [str_repeat("\u{F6}", FieldLimits::TEXT + 1), FieldLimits::TEXT]]));
    }
}
