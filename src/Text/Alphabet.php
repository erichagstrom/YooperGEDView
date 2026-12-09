<?php

declare(strict_types=1);

namespace YooperGEDView\Text;

/**
 * Which alphabet a text is written in, as PhpGedView tells it: "hebrew", "arabic", "greek", "russian",
 * "chinese", "thai", "vietnamese", or "other" for Latin letters, for a mix and for no letters at all.
 * Vietnamese letters among Latin ones are Vietnamese.
 *
 * A letter of three or four bytes is not given its true number: the old reading takes the second byte twice,
 * and this does the same, because the sounds-like codes a tree has were made that way (decision 250). Hebrew,
 * Arabic, Greek and Cyrillic letters are two bytes and are told rightly.
 */
final class Alphabet
{
    private const array RANGES = [
        ['other', 0x000041, 0x00005A],
        ['other', 0x000061, 0x00007A],
        ['other', 0x0000C0, 0x0000D6],
        ['other', 0x0000D8, 0x0000F6],
        ['other', 0x0000F8, 0x00024F],
        ['greek', 0x000370, 0x0003FF],
        ['russian', 0x000400, 0x00052F],
        ['hebrew', 0x000590, 0x0005FF],
        ['arabic', 0x000600, 0x0006FF],
        ['arabic', 0x000750, 0x0007FF],
        ['thai', 0x000E00, 0x000E7F],
        ['vietnamese', 0x001E00, 0x001EFF],
        ['greek', 0x001F00, 0x001FFF],
        ['chinese', 0x002E80, 0x002FDF],
        ['chinese', 0x003190, 0x00319F],
        ['chinese', 0x0031C0, 0x0031EF],
        ['chinese', 0x003400, 0x004DBF],
        ['chinese', 0x004E00, 0x009FBF],
        ['chinese', 0x00F900, 0x00FAFF],
        ['other', 0x00FB00, 0x00FB06],
        ['hebrew', 0x00FB1D, 0x00FB4F],
        ['arabic', 0x00FB50, 0x00FDFF],
        ['arabic', 0x00FE70, 0x00FEFF],
        ['chinese', 0x020000, 0x02A6DF],
        ['chinese', 0x02F800, 0x02FA1F],
    ];

    public static function of(string $text): string
    {
        // The marks for a part of a name that is not known are no letters.
        $text = (string) preg_replace(['/@N.N.?/', '/@P.N.?/'], '', $text);
        $found = [];
        $last = 'other';
        $skipTo = '';
        $at = 0;
        $length = strlen($text);
        while ($at < $length) {
            $letter = substr($text, $at, self::bytes($text[$at]));
            $at += self::bytes($text[$at]);
            if ($letter === $skipTo) {
                $skipTo = '';
                continue;
            }
            // What stands between "&" and ";" or between "<" and ">" is not text.
            if ($letter === '&') {
                $skipTo = ';';
            } elseif ($letter === '<') {
                $skipTo = '>';
            }
            if ($skipTo !== '') {
                continue;
            }
            $alphabet = self::ofLetter($letter);
            if ($alphabet !== null) {
                $found[$alphabet] = true;
                $last = $alphabet;
            }
        }
        if (isset($found['vietnamese']) && (count($found) === 1 || (count($found) === 2 && isset($found['other'])))) {
            return 'vietnamese';
        }

        return count($found) === 1 ? $last : 'other';
    }

    private static function bytes(string $first): int
    {
        $byte = ord($first);

        return match (true) {
            ($byte & 0xF8) === 0xF0 => 4,
            ($byte & 0xF0) === 0xE0 => 3,
            ($byte & 0xE0) === 0xC0 => 2,
            default => 1,
        };
    }

    private static function ofLetter(string $letter): ?string
    {
        $number = self::number($letter);
        foreach (self::RANGES as [$alphabet, $from, $to]) {
            if ($number < $from) {
                return null;
            }
            if ($number <= $to) {
                return $alphabet;
            }
        }

        return null;
    }

    /** The number PhpGedView gives a letter: the true one up to two bytes, the second byte taken twice above. */
    private static function number(string $letter): int
    {
        $first = ord($letter[0]);
        $second = strlen($letter) > 1 ? ord($letter[1]) & 0x3F : 0;

        return match (strlen($letter)) {
            1 => $first,
            2 => (($first & 0x1F) << 6) + $second,
            3 => (($first & 0x0F) << 12) + ($second << 6) + $second,
            4 => (($first & 0x07) << 18) + ($second << 12) + ($second << 6) + $second,
            default => 0,
        };
    }
}
