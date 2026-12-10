<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

/**
 * A value and a part of a record's text, found as PhpGedView 4.3.0's get_gedcom_value() and get_sub_record()
 * find them, odd places and all (decision 254). The readings in this folder that have to answer as the
 * inherited code did ask here; they were compared with it on made-up texts.
 */
final class GedcomLines
{
    /**
     * The value of the first line with a tag at a level, with the lines that go on below it. Null when the
     * text has no such line.
     *
     * As PhpGedView: a title that is not there is looked for as "ABBR"; a tag that is not there at its level
     * is looked for on the record's own line; and of a value with two "@" only what is between the first and
     * the last is kept, without the lines that go on below it.
     *
     * @param bool $wordWrapped the tree's setting for lines that go on (CONC): whether a space is put between
     *                          the pieces
     */
    public static function value(string $tag, int $level, string $text, bool $wordWrapped): ?string
    {
        if (self::none($text)) {
            return '';
        }
        $part = self::part($level, $level . ' ' . $tag, $text);
        if (self::none($part) && $tag === 'TITL') {
            $part = self::part($level, $level . ' ABBR', $text);
            if (!self::none($part)) {
                $tag = 'ABBR';
            }
        }
        if (self::none($part)) {
            $level--;
            $part = self::part($level, '@ ' . $tag, $text);
            if (self::none($part)) {
                return null;
            }
        }

        if (
            preg_match('/' . $level . ' ' . $tag . '(.*)/', $part, $match) !== 1
            && preg_match('/' . $level . ' @.+@ (.+)/', $part, $match) !== 1
            && preg_match('/@ ' . $tag . ' (.+)/', $part, $match) !== 1
        ) {
            return '';
        }
        $value = trim($match[1]);
        if (preg_match('/@(.*)@/', $value, $match) === 1) {
            $value = $match[1];
        } else {
            $value .= self::goesOn($level + 1, $part, $wordWrapped);
        }

        return trim(str_replace('<br />', "\n", str_replace("\n", '', $value)));
    }

    /**
     * What the lines that go on at a level add to a value: a new line for each "CONT", written "<br />" as
     * PhpGedView does until the value is whole, and the text of each "CONT" and "CONC".
     */
    private static function goesOn(int $level, string $part, bool $wordWrapped): string
    {
        $more = '';
        foreach (explode("\n", $part) as $line) {
            if (substr($line, 0, 2) !== $level . ' ') {
                continue;
            }
            $tag = substr($line, 2, 4);
            if ($tag === 'CONT') {
                $more .= '<br />';
            }
            if ($tag === 'CONC' && $wordWrapped) {
                $more .= ' ';
            }
            if ($tag === 'CONT' || $tag === 'CONC') {
                $more .= rtrim(substr($line, 7));
            }
        }

        return rtrim($more, ' ');
    }

    /**
     * A part of a text: from the line that starts with $start, the $number-th such line, to the next line of
     * the same level; or to the next line of level 1 when there is none; or to the end. PhpGedView's
     * get_sub_record(): the level of the next line is told by how it starts, so that level 1 ends at a line
     * of level 10 as well.
     */
    public static function part(int $level, string $start, string $text, int $number = 1): string
    {
        if (self::none($text)) {
            return '';
        }
        $text = "\n" . $text . "\n";
        $found = preg_match_all('~[\r\n]' . preg_quote($start, '~') . '\s~', $text, $match, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        if ($found === false || $found < $number) {
            return '';
        }
        $from = $match[$number - 1][0][1];
        foreach (["\n" . $level, "\n1", "\nPGV_"] as $next) {
            $to = strpos($text, $next, $from + 1);
            if ($to !== false) {
                return ltrim(substr($text, $from, $to - $from));
            }
        }

        return ltrim(substr($text, $from));
    }

    /**
     * Whether PHP's empty() says so: no text, or the text "0".
     */
    public static function none(?string $text): bool
    {
        return $text === null || $text === '' || $text === '0';
    }
}
