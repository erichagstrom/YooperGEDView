<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

/**
 * Text for the tables that index what a record holds: its names, places, dates by fact, the title of a source or
 * a picture. The record keeps the text as typed; an index column has a size, and on MariaDB in strict mode a
 * longer value stops the save. So the index gets what fits, cut at a character and never inside one, and a
 * search finds the record by the part that was kept.
 *
 * A tag (a fact's or a name's kind) is not cut: a cut tag would be another tag. One that does not fit is left
 * out of the index, as a date the program cannot read is.
 *
 * The sizes count characters, as MariaDB's VARCHAR does in utf8mb4.
 */
final readonly class IndexText
{
    /** A fact's or a record's tag: `dates.d_fact`, `link.l_type`, `other.o_type`, `name.n_type`. */
    public const int TAG = 15;

    /** Each column of `name`: the forms of a name and the lists of their soundex codes. */
    public const int NAME = 255;

    /** One part of a place, between commas: `places.p_place`. */
    public const int PLACE = 150;

    /** A source's or a picture's title: `sources.s_name`, `media.m_titl`. */
    public const int TITLE = 255;

    /** A picture's file name extension: `media.m_ext`. */
    public const int EXTENSION = 6;

    /**
     * The text, or as much of it as fits in that many characters. Null stays null: the columns that take it
     * mean "none" by it.
     */
    public static function cut(?string $text, int $characters): ?string
    {
        if ($text === null || mb_strlen($text, 'UTF-8') <= $characters) {
            return $text;
        }

        return mb_substr($text, 0, $characters, 'UTF-8');
    }

    public static function fits(string $text, int $characters): bool
    {
        return mb_strlen($text, 'UTF-8') <= $characters;
    }
}
