<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Text;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Text\Alphabet;

/**
 * What is expected here is what PhpGedView's own whatLanguage() gave for the same texts (decision 250).
 */
#[CoversClass(Alphabet::class)]
final class AlphabetTest extends TestCase
{
    #[DataProvider('texts')]
    public function testATextIsToldAsItWasBefore(string $text, string $alphabet): void
    {
        self::assertSame($alphabet, Alphabet::of($text));
    }

    /**
     * @return list<array{string, string}>
     */
    public static function texts(): array
    {
        return [
            ['Kivela', 'other'],
            ['לוי', 'hebrew'],
            ['محمد', 'arabic'],
            ['Παπαδόπουλος', 'greek'],
            ['Петров', 'russian'],
            ['李', 'chinese'],
            ['ก', 'thai'],
            ['Nguyễn', 'vietnamese'],
            ['Иван Kivela', 'other'],
            ['@N.N.', 'other'],
            ['123', 'other'],
            ['A&amp;ב', 'other'],
            ['A<b>ב', 'other'],
            ['ﭐ', 'arabic'],
            ['', 'other'],
        ];
    }
}
