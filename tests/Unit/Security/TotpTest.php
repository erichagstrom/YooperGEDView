<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Security;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Security\Totp;

#[CoversClass(Totp::class)]
final class TotpTest extends TestCase
{
    /** The key of RFC 6238's test vectors: the text "12345678901234567890", in base32. */
    private const string KEY = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
    private const int NOW = 1_700_000_010;

    /**
     * @return list<array{int, string}>
     */
    public static function vectors(): array
    {
        // RFC 6238, appendix B, SHA-1: the last six of its eight digits.
        return [[59, '287082'], [1111111109, '081804'], [1111111111, '050471'], [1234567890, '005924'], [2000000000, '279037'], [20000000000, '353130']];
    }

    #[DataProvider('vectors')]
    public function testTheCodesAreThoseOfTheStandard(int $time, string $code): void
    {
        self::assertSame($code, (new Totp())->codeAt(self::KEY, $time));
    }

    public function testANewKeyIsAKeyAndNoTwoAreAlike(): void
    {
        $totp = new Totp();
        $key = $totp->newKey();

        self::assertTrue($totp->isKey($key));
        self::assertNotSame($key, $totp->newKey());
        self::assertSame(6, strlen($totp->codeAt($key, self::NOW)));
    }

    public function testTheCodeOfNowIsAcceptedAndSaysWhichHalfMinuteItIsFor(): void
    {
        $totp = new Totp();

        self::assertSame(intdiv(self::NOW, 30), $totp->accept(self::KEY, $totp->codeAt(self::KEY, self::NOW), self::NOW));
    }

    public function testACodeMayBeTypedWithSpaces(): void
    {
        $totp = new Totp();
        $code = $totp->codeAt(self::KEY, self::NOW);

        self::assertNotNull($totp->accept(self::KEY, ' ' . substr($code, 0, 3) . ' ' . substr($code, 3) . ' ', self::NOW));
    }

    public function testTheHalfMinuteBeforeAndAfterAreAcceptedAndNoFurther(): void
    {
        $totp = new Totp();

        self::assertNotNull($totp->accept(self::KEY, $totp->codeAt(self::KEY, self::NOW - 30), self::NOW));
        self::assertNotNull($totp->accept(self::KEY, $totp->codeAt(self::KEY, self::NOW + 30), self::NOW));
        self::assertNull($totp->accept(self::KEY, $totp->codeAt(self::KEY, self::NOW - 60), self::NOW));
        self::assertNull($totp->accept(self::KEY, $totp->codeAt(self::KEY, self::NOW + 60), self::NOW));
    }

    public function testACodeIsGoodOnce(): void
    {
        $totp = new Totp();
        $code = $totp->codeAt(self::KEY, self::NOW);
        $used = $totp->accept(self::KEY, $code, self::NOW);
        self::assertNotNull($used);

        self::assertNull($totp->accept(self::KEY, $code, self::NOW + 5, $used));
        self::assertNull($totp->accept(self::KEY, $totp->codeAt(self::KEY, self::NOW - 30), self::NOW + 5, $used));
        self::assertNotNull($totp->accept(self::KEY, $totp->codeAt(self::KEY, self::NOW + 30), self::NOW + 30, $used));
    }

    public function testAnotherKeysCodeIsRefused(): void
    {
        $totp = new Totp();
        $other = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

        self::assertNull($totp->accept(self::KEY, $totp->codeAt($other, self::NOW), self::NOW));
    }

    /**
     * @return list<array{string}>
     */
    public static function notCodes(): array
    {
        return [[''], ['12345'], ['1234567'], ['abcdef'], ['12345a'], ['-12345'], ["123456\0"]];
    }

    #[DataProvider('notCodes')]
    public function testWhatIsNotSixDigitsIsRefused(string $typed): void
    {
        self::assertNull((new Totp())->accept(self::KEY, $typed, self::NOW));
    }

    public function testWhatIsNotAKeyIsRefused(): void
    {
        $totp = new Totp();
        self::assertFalse($totp->isKey('gezdgnbvgy3tqojqgezdgnbvgy3tqojq'));
        self::assertFalse($totp->isKey('GEZDGNBVGY3TQOJQ'));

        $this->expectException(InvalidArgumentException::class);
        $totp->codeAt('not a key', self::NOW);
    }

    public function testTheSetupAddressNamesTheSiteTheAccountAndTheKey(): void
    {
        $address = (new Totp())->setupAddress(self::KEY, 'Our family: the tree', 'anna maki');

        self::assertSame(
            'otpauth://totp/Our%20family%20%20the%20tree%3Aanna%20maki?secret=' . self::KEY
            . '&issuer=Our%20family%20%20the%20tree&algorithm=SHA1&digits=6&period=30',
            $address,
        );
    }
}
