<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Security;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Security\RecoveryCodes;

#[CoversClass(RecoveryCodes::class)]
final class RecoveryCodesTest extends TestCase
{
    public function testTenCodesOfTenDigitsAreMadeAndNoTwoAreTheSame(): void
    {
        $codes = (new RecoveryCodes())->newCodes();

        self::assertCount(10, $codes);
        self::assertCount(10, array_unique($codes));
        foreach ($codes as $code) {
            self::assertMatchesRegularExpression('/^[0-9]{5} [0-9]{5}$/', $code);
        }
        self::assertNotSame($codes, (new RecoveryCodes())->newCodes());
    }

    public function testWhatIsKeptHoldsNoCode(): void
    {
        $recovery = new RecoveryCodes();
        $codes = $recovery->newCodes();
        $kept = $recovery->toKeep($codes);

        self::assertSame(10, $recovery->left($kept));
        foreach ($codes as $code) {
            self::assertStringNotContainsString(str_replace(' ', '', $code), $kept);
            self::assertStringNotContainsString(substr($code, 0, 5), $kept);
        }
    }

    public function testACodeIsGoodOnceHoweverItIsSpaced(): void
    {
        $recovery = new RecoveryCodes();
        $codes = $recovery->newCodes();
        $kept = $recovery->toKeep($codes);

        $after = $recovery->spend($kept, ' ' . str_replace(' ', '', $codes[3]) . ' ');

        self::assertNotNull($after);
        self::assertSame(9, $recovery->left($after));
        self::assertNull($recovery->spend($after, $codes[3]));
        self::assertNotNull($recovery->spend($after, $codes[4]));
    }

    public function testAnythingElseIsRefused(): void
    {
        $recovery = new RecoveryCodes();
        $kept = $recovery->toKeep(['12345 67890']);

        self::assertNull($recovery->spend($kept, '12345 67891'));
        self::assertNull($recovery->spend($kept, '123456'));
        self::assertNull($recovery->spend($kept, ''));
        self::assertNull($recovery->spend($kept, '12345-67890'));
        self::assertNull($recovery->spend($kept, hash('sha256', '1234567890')));
    }

    public function testNothingKeptOrSomethingElseKeptMeansNoCodes(): void
    {
        $recovery = new RecoveryCodes();

        foreach (['', 'null', '{"a":1}', '[1,2]', 'not json', '[["' . hash('sha256', '1234567890') . '"]]'] as $kept) {
            self::assertSame(0, $recovery->left($kept));
            self::assertNull($recovery->spend($kept, '12345 67890'));
        }
    }
}
