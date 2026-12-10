<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

use YooperGEDView\Text\IndexUpperCase;

/**
 * The names of a person as the index of names keeps them, read from the person's record and from nothing
 * else: no settings, no language, no question of who may see them. Every "1 NAME" line is a name, and so is
 * every other spelling under it ("2 ROMN", "2 FONE", "2 _MARNM" and any other tag of the file's own). A name
 * with several surnames in "SURN" ("García, López") is kept once for each, so that it is found under both.
 *
 * This reads a name exactly as PhpGedView's Person::_addName() does, odd cases included, because the rows a
 * tree already has were written by it (decision 249). What a page shows of a name is still worked out there.
 *
 * The forms: "type" is the tag; "fullNN" the name as written, given names first; "listNN" the same, surname
 * first; "surname" the surname with what goes before it ("van Gogh"); "surn" the surname to sort by, in upper
 * case and without that ("GOGH"); "givn" the given names; "sort" is "surn", a comma and the given names in
 * upper case. A part that is not known is "@N.N." (surname) or "@P.N." (given names).
 */
final class PersonNames
{
    private const string NOBODY = '@P.N. /@N.N./';

    private const string TITLES = '/^(?:(?:(?:ADM|AMB|BRIG|CAN|CAPT|CHAN|CHAPLN|CMDR|COL|CPL|CPT|DR|GEN|GOV|HON|LADY|LORD|LT|MR|MRS|MS|MSGR|PFC'
        . '|PRES|PROF|PVT|RABBI|REP|REV|SEN|SGT|SIR|SR|SRA|SRTA|VEN)\.? +)+)(.+)/i';

    private const string ENDINGS = '/(.+)(?:(?: +(?:ESQ|ESQUIRE|JR|JUNIOR|SR|SENIOR|[IVX]+)\.?)+)$/i';

    private const string BEFORE_SURNAME = '/^((?:(?:A|AAN|AB|AF|AL|AP|AS|AUF|AV|BAT|BIJ|BIN|BINT|DA|DE|DEL|DELLA|DEM|DEN|DER|DI|DU|EL|FITZ|HET'
        . '|IBN|LA|LAS|LE|LES|LOS|ONDER|OP|OVER|\'S|ST|\'T|TE|TEN|TER|TILL|TOT|UIT|UIJT|VAN|VANDEN|VON|VOOR|VOR) )+(?:[DL]\')?)(.+)$/i';

    /**
     * @return list<array{type: string, sort: string, fullNN: string, listNN: string, surname: string, surn: string, givn: string}>
     */
    public static function inRecord(string $text): array
    {
        if (preg_match_all('/^1 (NAME) (.+)((\n[2-9].+)*)/m', $text, $found, PREG_SET_ORDER) < 1) {
            return self::ofName('INDI', self::NOBODY, '');
        }
        $names = [];
        foreach ($found as $name) {
            $names[] = self::ofName($name[1], self::said($name[2]) ? $name[2] : self::NOBODY, $name[0]);
            preg_match_all('/^2 (ROMN|FONE|_\w+) (.+)((\n[3-9].+)*)/m', $name[3], $spellings, PREG_SET_ORDER);
            foreach ($spellings as $spelling) {
                $names[] = self::ofName($spelling[1], self::said($spelling[2]) ? $spelling[2] : self::NOBODY, $spelling[0]);
            }
        }

        return array_merge(...$names);
    }

    /**
     * One name, or one for each surname of several. The pages ask this for each name they show, and work out
     * from it what a visitor sees (decision 257).
     *
     * @param string $type  the tag the name stands under: NAME, ROMN, _MARNM, ...
     * @param string $full  the name as its line has it
     * @param string $lines the name's line and the lines under it; none for a person with no name
     *
     * @return list<array{type: string, sort: string, fullNN: string, listNN: string, surname: string, surn: string, givn: string}>
     */
    public static function ofName(string $type, string $full, string $lines): array
    {
        $under = 1 + (int) substr($lines, 0, 1);
        // "John/Smith" is taken as "John/Smith/".
        if (substr_count($full, '/') % 2 === 1) {
            $full .= '/';
        }
        $given = preg_match("/\n{$under} GIVN (.+)/", $lines, $match) === 1 ? $match[1] : '';
        $surname = preg_match("/\n{$under} SURN (.+)/", $lines, $match) === 1 ? $match[1] : '';
        $before = preg_match("/\n{$under} SPFX (.+)/", $lines, $match) === 1 ? $match[1] : '';
        if (self::said($given) || self::said($surname)) {
            // The name's own lines say which part is which. An empty surname has no SURN line.
            if ((int) strpos($full, '//') > 0) {
                $surname = '@N.N.';
            }
            $surnames = self::split('/ *, */', $surname);
            $given = str_replace([', ', ','], ' ', $given);
            $surname = (self::said($before) ? $before . ' ' : '') . $surname;
        } else {
            [$given, $surname, $surnames] = self::parts($full, $surname);
        }

        $full = self::replace('/  +/', ' ', trim($full));
        $full = self::replace(':/ */:', '/@N.N./', $full);
        if (!self::said($given)) {
            $given = '@P.N.';
            $slash = (int) strpos($full, '/');
            $full = substr($full, 0, $slash) . '@P.N. ' . substr($full, $slash);
        }
        // A title some programs leave out of the name itself.
        $title = preg_match('/^' . $under . ' NPFX (.+)/m', $lines, $match) === 1 ? $match[1] : '';
        if (self::said($title) && stristr($full, $title) === false) {
            $full = $title . ' ' . $full;
        }
        if (preg_match('/^' . $under . ' NICK (.+)/m', $lines, $match) === 1) {
            $slash = strpos($full, '/');
            $full = $slash === false ? $full . ' "' . $match[1] . '"' : substr($full, 0, $slash) . '"' . $match[1] . '" ' . substr($full, $slash);
        }

        // What people type for a part they do not know: "__", "??", "--".
        $full = self::replace('/\/(_+|\?+|-+)\//', '/@N.N./', $full);
        $full = self::replace('/(?<= |^)(_+|\?+|-+)(?= |$)/', '@P.N.', $full);
        $surname = self::replace('/^(_+|\?+|-+)$/', '@N.N.', $surname);
        $given = self::replace('/(?<= |^)(_+|\?+|-+)(?= |$)/', '@P.N.', $given);
        $surnames = array_map(static fn(string $one): string => self::replace('/^(_+|\?+|-+)$/', '@N.N.', $one), $surnames);

        // No slashes at all is a name with no surname, not one whose surname is not known.
        $first = strpos($full, '/');
        if ($first === false) {
            $list = $full;
        } else {
            $last = (int) strrpos($full, '/');
            $list = trim(substr($full, $first + 1, $last - $first - 1)) . ', ' . substr($full, 0, $first) . substr($full, $last + 1);
            $list = trim(str_replace(['/', ' ,', '  '], ['', ',', ' '], $list));
            $full = trim(str_replace(['/', ' ,', '  '], ['', ',', ' '], $full));
        }

        // A nickname typed among the given names would break the sorting.
        $givenToSort = self::replace('/["\'()]/', '', IndexUpperCase::of($given));
        $names = [];
        foreach ($surnames as $one) {
            $toSort = IndexUpperCase::of($one);
            // "Mc" and "Mac " sort under "Mac".
            if (str_starts_with($toSort, 'MC')) {
                $toSort = 'MAC' . substr($toSort, 2);
            }
            if (str_starts_with($toSort, 'MAC ')) {
                $toSort = 'MAC' . substr($toSort, 4);
            }
            $names[] = [
                'type' => $type,
                'sort' => $toSort . ',' . $givenToSort,
                'fullNN' => $full,
                'listNN' => $list,
                'surname' => $surname,
                'surn' => $toSort,
                'givn' => $given,
            ];
        }

        return $names;
    }

    /**
     * The given names and the surnames of a name whose own lines do not say: the surnames are what stands
     * between slashes, the given names what stands before the first slash and after the last.
     *
     * @return array{string, string, list<string>} the given names, the surname as kept, the surnames to sort by
     */
    private static function parts(string $full, string $surname): array
    {
        $name = $full;
        if (preg_match(self::TITLES, $name, $match) === 1) {
            $name = $match[1];
        }
        if (preg_match(self::ENDINGS, $name, $match) === 1) {
            $name = $match[1];
        }
        if (!str_contains($full, '/')) {
            return [trim($name), $surname, ['']];
        }
        $before = '';
        $surnames = [];
        foreach (self::split(': */ *:', $name) as $place => $part) {
            if ($place % 2 === 0) {
                continue;
            }
            if (self::said($part) && preg_match(self::BEFORE_SURNAME, $part, $match) === 1) {
                $before = trim($match[1]);
                $part = $match[2];
            }
            $surnames[] = self::said($part) ? $part : '@N.N.';
        }
        $surname = (self::said($before) ? $before . ' ' : '') . implode(' ', $surnames);
        $first = strpos($name, '/');
        if ($first === false) {
            return [$name, $surname, $surnames];
        }

        return [trim(substr($name, 0, $first) . ' ' . substr($name, (int) strrpos($name, '/') + 1)), $surname, $surnames];
    }

    /** Whether a text says something, as PHP's own test of a text has it: "" and "0" do not. */
    private static function said(string $text): bool
    {
        return $text !== '' && $text !== '0';
    }

    private static function replace(string $pattern, string $with, string $text): string
    {
        return (string) preg_replace($pattern, $with, $text);
    }

    /**
     * @return list<string>
     */
    private static function split(string $pattern, string $text): array
    {
        $parts = preg_split($pattern, $text);

        return $parts === false ? [$text] : $parts;
    }
}
