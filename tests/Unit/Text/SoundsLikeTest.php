<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Text;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Text\SoundsLike;

/**
 * What is expected here is what PhpGedView's own soundex_std() and soundex_dm() gave for the same made-up names
 * (decision 250); twenty thousand more were compared when this was written.
 */
#[CoversClass(SoundsLike::class)]
final class SoundsLikeTest extends TestCase
{
    #[DataProvider('names')]
    public function testANameSoundsAsItDidBefore(string $name, string $plain, string $daitchMokotoff): void
    {
        self::assertSame($plain, SoundsLike::plain($name));
        self::assertSame($daitchMokotoff, SoundsLike::daitchMokotoff($name));
    }

    /**
     * @return list<array{string, string, string}>
     */
    public static function names(): array
    {
        return [
            ['Kivela', 'K140', '578000'],
            ['Mary Ann', 'M600:A500:M650', '690000:060000:696000'],
            ['John Paul', 'J500:P400:J514', '156000:160000:456000:460000:556000:560000:780000:156780:167800:456780:467800:556780:567800'],
            ['van Gogh', 'V500:G200:V522', '760000:344000:344500:345000:540000:545000:550000:764400:764450:764500:765400:765450:765500'],
            ['Åkerström', 'K623', '054396:059439'],
            ['Schwarzenegger', 'S625', '474645:474649:474654:474659:479464:479465'],
            ['Tschaikowsky', 'T222', '457450'],
            ['Jackson', 'J250', '145460:154600:445460:454600:545460:554600'],
            ['Peters', 'P362', '734000:739400'],
            ['Петров', '0000', '739700'],
            ['Παπαδόπουλος', '0000', '773784'],
            ['לוי', '0000', '800000:870000'],
            ['אינו', '0000', '060000:067000'],
            ['ממן', '0000', '660000:666000'],
            ['Šťastný', 'A235', '443600'],
            ['Groß', 'G600', '349400:594000'],
            ['李', '0000', '000000'],
            ['O\'Brien', 'O165', '079600'],
            ['Smith-Jones', 'S532', '463464:463564:463640'],
            ['', '', ''],
            ['0', '', ''],
            ['Aino  Kivela', 'A500:K140:A521', '060000:578000:065780'],
            [str_repeat('Chrzanowski Tschaikowsky ', 6), 'C625:T222', '344674:349467:546745:594674:457450'],
        ];
    }

    public function testNoMoreCodesAreKeptThanFitTheColumn(): void
    {
        $words = [];
        foreach (str_split('BCDFGHJKLMNPQRSTVWXZ') as $first) {
            foreach (['l', 'r', 'n'] as $second) {
                $words[] = $first . 'a' . $second;
            }
        }
        $many = implode(' ', $words);

        self::assertCount(51, explode(':', SoundsLike::plain($many)));
        self::assertLessThanOrEqual(36, count(explode(':', SoundsLike::daitchMokotoff($many))));
        self::assertGreaterThan(1, count(explode(':', SoundsLike::daitchMokotoff($many))));
    }
}
