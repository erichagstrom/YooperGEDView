<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

/**
 * A person as the person's record says: read from the text and from nothing else. No database, no settings,
 * no language, and no question of who may see what; whoever holds the text has answered that already.
 *
 * It holds what the inherited Person class asks of a record's text so far: the names and the dates of an
 * event (decision 258). What a page shows of them is still worked out there.
 */
final readonly class Person
{
    /**
     * @param string $text the person's record
     */
    public function __construct(private string $text) {}

    /**
     * The names as the index of names keeps them: see PersonNames.
     *
     * @return list<array{type: string, sort: string, fullNN: string, listNN: string, surname: string, surn: string, givn: string}>
     */
    public function names(): array
    {
        return PersonNames::inRecord($this->text);
    }

    /**
     * The date, as written, of every fact of one kind, in the record's order; an empty text for a fact that
     * has none. Whether a date can be read is not asked here.
     *
     * As PhpGedView reads a record's facts: a fact is a line of level 1 and the lines under it; an event of
     * the file's own kind ("1 EVEN" or "1 FACT" with "2 TYPE BIRT") is one of that kind when the program
     * knows the kind; and of several "2 DATE" lines under one fact the last counts.
     *
     * @param string $kind the fact's tag: BIRT, DEAT, ...
     *
     * @return list<string>
     */
    public function dateTexts(string $kind): array
    {
        $dates = [];
        $lines = explode("\n", trim($this->text));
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
                $dates[] = self::dateOf($fact);
            }
            $fact = $line;
        }

        return $dates;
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
