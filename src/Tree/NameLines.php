<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

/**
 * The lines of a record that name it, for the kinds of record whose name is one text: a source's titles, a
 * repository's names, a media object's titles, a shared note's first line. Found as PhpGedView 4.3.0 finds
 * them (decision 262): each line of the tag at its level that has a value, and under each its other spellings
 * ("ROMN", "FONE" and tags of the file's own that start with "_") one level down.
 */
final class NameLines
{
    /**
     * @param string $tag   the tag of the naming line: TITL, NAME, NOTE
     * @param string $level how the naming line starts before the tag: its level, or for a shared note, whose
     *                      text stands on the record's own line, a pattern for "0 @ID@"
     * @param int    $under the level of the lines under it
     *
     * @return list<array{type: string, value: string, lines: string}> in the record's order, each name
     *                                                                followed by its other spellings; "lines"
     *                                                                is the line with all that stands under it
     */
    public static function at(string $text, string $tag, string $level, int $under): array
    {
        $below = $under + 1;
        if (preg_match_all("/^{$level} ({$tag}) (.+)((\n[{$under}-9].+)*)/m", $text, $found, PREG_SET_ORDER) < 1) {
            return [];
        }
        $names = [];
        foreach ($found as $name) {
            $names[] = ['type' => $name[1], 'value' => $name[2], 'lines' => $name[0]];
            preg_match_all("/^{$under} (ROMN|FONE|_\w+) (.+)((\n[{$below}-9].+)*)/m", $name[3], $spellings, PREG_SET_ORDER);
            foreach ($spellings as $spelling) {
                $names[] = ['type' => $spelling[1], 'value' => $spelling[2], 'lines' => $spelling[0]];
            }
        }

        return $names;
    }
}
