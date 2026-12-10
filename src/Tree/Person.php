<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

/**
 * A person as the person's record says: read from the text and from nothing else. No database, no settings,
 * no language, and no question of who may see what; whoever holds the text has answered that already.
 *
 * It holds what the inherited Person class asks of a record's text: the names, the sex, the dates and places
 * of an event, and the families the person is a spouse or a child in (decisions 258 and 260). What a page
 * shows of them, and whether the families are there and may be seen, is still worked out there.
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
     * M, F, or U when the record says neither.
     */
    public function sex(): string
    {
        return preg_match('/\n1 SEX ([MF])/', $this->text, $match) === 1 ? $match[1] : 'U';
    }

    /**
     * The IDs of the families the person is a spouse in, in the record's order.
     *
     * @return list<string>
     */
    public function spouseFamilyIds(): array
    {
        preg_match_all('/\n1 FAMS @([A-Za-z0-9:_-]+)@/', $this->text, $found);

        return $found[1];
    }

    /**
     * The IDs of the families the person is a child in, in the record's order.
     *
     * @return list<string>
     */
    public function childFamilyIds(): array
    {
        preg_match_all('/\n1 FAMC @([A-Za-z0-9:_-]+)@/', $this->text, $found);

        return $found[1];
    }

    /**
     * Which of the families the person is a child in counts as the first: one marked "2 _PRIMARY Y", else
     * one by birth ("2 PEDI birth"), else one that says nothing of the kind, else the first.
     *
     * @param list<string> $ids the families to choose among, in the order to try them: those of
     *                          childFamilyIds() that are there and may be seen
     *
     * @return string|null null when there are none to choose among
     */
    public function primaryChildFamilyId(array $ids): ?string
    {
        if (count($ids) < 2) {
            return $ids[0] ?? null;
        }
        foreach (['(?:2 _PRIMARY Y)' => true, '(?:2 PEDI birth)' => true, '(?:2 PEDI)' => false] as $marked => $wanted) {
            foreach ($ids as $id) {
                $found = preg_match('/\n1 FAMC @' . preg_quote($id, '/') . '@\n(?:[2-9].*\n)*' . $marked . '/', $this->text) === 1;
                if ($found === $wanted) {
                    return $id;
                }
            }
        }

        return $ids[0];
    }

    /**
     * How the person is a child of a family, as "2 PEDI" under the line of that family says: "adopted",
     * "foster", "sealing" or whatever is written; an empty text for "birth". Null when nothing is said.
     */
    public function childFamilyPedigree(string $familyId): ?string
    {
        $pedigree = GedcomLines::value('PEDI', 2, GedcomLines::part(1, '1 FAMC @' . $familyId . '@', $this->text), false);

        return $pedigree === 'birth' ? '' : $pedigree;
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
        return array_map(self::dateOf(...), $this->facts($kind));
    }

    /**
     * The places, as written, of the facts of one kind, in the record's order: the place itself and its
     * other spellings ("3 ROMN", "3 FONE", "3 _HEB").
     *
     * @return list<string>
     */
    public function placeTexts(string $kind): array
    {
        $places = [];
        foreach ($this->facts($kind) as $fact) {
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
    private function facts(string $kind): array
    {
        $facts = [];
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
