<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

/**
 * The facts of a record of any kind, as its text says them, and the dates and places written under them.
 * Read as PhpGedView 4.3.0's list of a record's facts reads them (decision 258): a fact is a line of level 1
 * and the lines under it; an event of the file's own kind ("1 EVEN" or "1 FACT" with "2 TYPE BIRT") is one of
 * that kind when the program knows the kind.
 */
final class Facts
{
    /**
     * The date, as written, of every fact of one kind, in the record's order; an empty text for a fact that
     * has none. Of several "2 DATE" lines under one fact the last counts. Whether a date can be read is not
     * asked here.
     *
     * @param string $kind the fact's tag: BIRT, DEAT, MARR, ...
     *
     * @return list<string>
     */
    public static function dateTexts(string $text, string $kind): array
    {
        return array_map(self::dateOf(...), self::ofKind($text, $kind));
    }

    /**
     * The places, as written, of the facts of one kind, in the record's order: the place itself and its
     * other spellings ("3 ROMN", "3 FONE", "3 _HEB").
     *
     * @return list<string>
     */
    public static function placeTexts(string $text, string $kind): array
    {
        $places = [];
        foreach (self::ofKind($text, $kind) as $fact) {
            if (preg_match_all('/\n(?:2 PLAC|3 (?:ROMN|FONE|_HEB)) +(.+)/', $fact, $found) > 0) {
                $places = [...$places, ...$found[1]];
            }
        }

        return $places;
    }

    /**
     * The facts of one kind, each the line of level 1 and the lines under it.
     *
     * @return list<string>
     */
    public static function ofKind(string $text, string $kind): array
    {
        $facts = [];
        $lines = explode("\n", trim($text));
        $count = count($lines);
        $fact = '';
        for ($number = 1; $number <= $count; $number++) {
            $line = $number < $count ? $lines[$number] : ' ';
            if ($line === '' || $line === '0') {
                $line = ' ';
            }
            if ($number < $count && !self::startsAFact($line)) {
                $fact .= "\n" . $line;

                continue;
            }
            if ($number > 1 && self::kindOf($fact) === $kind) {
                $facts[] = $fact;
            }
            $fact = $line;
        }

        return $facts;
    }

    /**
     * PhpGedView asks whether the line's first character is 1 as a number, so "1" alone is.
     */
    private static function startsAFact(string $line): bool
    {
        return $line[0] === '1';
    }

    private static function kindOf(string $fact): ?string
    {
        if (preg_match('/^1 ([_A-Z][_A-Z0-9]*) *(.*)/', $fact, $match) !== 1) {
            return null;
        }
        if (($match[1] === 'EVEN' || $match[1] === 'FACT') && preg_match('/2 TYPE (\w+)/', $fact, $type) === 1 && KnownFacts::has($type[1])) {
            return $type[1];
        }

        return $match[1];
    }

    private static function dateOf(string $fact): string
    {
        if (preg_match_all('/\n2 DATE (.+)/', $fact, $found) < 1) {
            return '';
        }
        $date = $found[1][count($found[1]) - 1];

        // What looks like a pointer to a record loses its "@".
        return preg_match('/^@[A-Za-z0-9:_-]+@$/', $date) === 1 ? trim($date, '@') : $date;
    }
}
