<?php

declare(strict_types=1);

namespace YooperGEDView\Text;

/**
 * How a name sounds, as the index of names keeps it for the searches by sound: by the plain method (Soundex,
 * a letter and three digits) and by the Daitch-Mokotoff method (six digits, and more than one code where a
 * letter can be said more than one way). A name of several words gets the codes of each word and then of the
 * whole, joined by colons, each code once.
 *
 * Both give exactly what PhpGedView's soundex_std() and soundex_dm() give, because a search compares a name's
 * codes with the codes a tree already has (decision 250).
 */
final class SoundsLike
{
    /** As many plain codes as fit the column: 51 of four letters with their colons. */
    private const int MOST_PLAIN = 51;

    /** As many Daitch-Mokotoff codes as fit the column: 36 of six digits with their colons. */
    private const int MOST_DAITCH_MOKOTOFF = 36;

    public static function plain(string $name): string
    {
        $words = explode(' ', $name);
        $codes = [];
        foreach ($words as $word) {
            if ($word !== '' && $word !== '0') {
                $codes[] = soundex($word);
            }
        }
        if (count($words) > 1) {
            $codes[] = soundex($name);
        }

        return implode(':', array_unique(array_slice($codes, 0, self::MOST_PLAIN)));
    }

    public static function daitchMokotoff(string $name): string
    {
        $words = explode(' ', $name);
        $codes = [];
        foreach ($words as $word) {
            if ($word !== '' && $word !== '0') {
                $codes = [...$codes, ...self::codesOfWord($word)];
            }
        }
        if (count($words) > 1) {
            $codes = [...$codes, ...self::codesOfWord($name)];
        }

        return implode(':', array_unique(array_slice($codes, 0, self::MOST_DAITCH_MOKOTOFF)));
    }

    /**
     * Every Daitch-Mokotoff code of one word, each once, in order.
     *
     * @return list<string>
     */
    private static function codesOfWord(string $word): array
    {
        $word = IndexUpperCase::of($word);
        foreach (DaitchMokotoffSounds::REPLACED as [$from, $to]) {
            $word = str_replace($from, $to, $word);
        }
        // Hebrew and Arabic are written without vowels: a sound said twice running counts twice there.
        $twice = in_array(Alphabet::of($word), ['hebrew', 'arabic'], true);
        $length = strlen($word);
        $at = 0;
        // 1: at the start of the word, 2: before a vowel, 3: elsewhere.
        $state = 1;
        $done = [];
        // Codes still being made; "!" stands where no sound is, so that the next is not taken for a double.
        $open = [['!']];
        while ($open !== [] && $at < $length) {
            $run = self::runAt($word, $at);
            if ($run === '') {
                $at++;
                continue;
            }
            $sounds = DaitchMokotoffSounds::SOUNDS[$run];
            $before = $open;
            $open = [];
            $at += strlen($run);
            if ($state !== 1) {
                $next = $at < $length ? self::runAt($word, $at) : '';
                $state = $next !== '' && DaitchMokotoffSounds::SOUNDS[$next][0] !== '0' ? 2 : 3;
            }
            // A run that can be said more than one way has its sounds in threes; each way makes its own codes.
            for ($way = $state; $way < count($sounds); $way += 3) {
                foreach ($before as $code) {
                    if ($sounds[$way] === '') {
                        $code[count($code) - 1] .= '!';
                        $open[] = $code;
                        continue;
                    }
                    if ($twice || $sounds[$way] !== $code[count($code) - 1]) {
                        $code[] = $sounds[$way];
                    }
                    if (count($code) < 7) {
                        $open[] = $code;
                    } else {
                        $done[] = self::sixDigits($code);
                    }
                }
            }
            // Only the first run of a word is at its start.
            $state = 3;
        }
        foreach ($open as $code) {
            $done[] = self::sixDigits($code);
        }
        $done = array_values(array_unique($done));
        sort($done);

        return $done;
    }

    /** The longest run of letters at a place that the table knows; nothing where it knows none. */
    private static function runAt(string $word, int $at): string
    {
        $run = substr($word, $at, DaitchMokotoffSounds::LONGEST);
        while ($run !== '' && !isset(DaitchMokotoffSounds::SOUNDS[$run])) {
            $run = substr($run, 0, -1);
        }

        return $run;
    }

    /**
     * @param list<string> $code
     */
    private static function sixDigits(array $code): string
    {
        return substr(str_replace('!', '', implode('', $code)) . '000000', 0, 6);
    }
}
