<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

use InvalidArgumentException;
use PDO;

/**
 * The picture lines of a record, read before its other rows are written: the row of a media object, and for
 * any other record which media it shows and in what order.
 *
 * A picture written inside a record ("1 OBJE" with its file below it) is given a record of its own, and the
 * lines are replaced by a line that points at it; a picture that points at a record ("1 OBJE @M1@") is kept
 * as it is. A picture written inside a record with the file and title of a media object the tree has is not
 * given a record: it is that media object. A media object with an ID of its own is always kept.
 *
 * This is PhpGedView 4.3.0's update_media() and insert_media(), line for line in what they keep and where
 * they are odd (decision 241); tests/fixtures/rows.txt holds the program to it.
 */
final class RecordPictures
{
    /** The line a picture starts with: a level from 1 up, OBJE, and then nothing or a space and more. */
    private const string STARTS = '/^[1-9]\d* OBJE(?: |$)/';

    private readonly string $prefix;

    private readonly RecordRows $rows;

    /**
     * @param string $tablePrefix the site's table prefix, from its settings; never from a request
     */
    public function __construct(private readonly PDO $database, string $tablePrefix)
    {
        if (preg_match('/^[A-Za-z0-9_]*$/', $tablePrefix) !== 1) {
            throw new InvalidArgumentException('A table prefix may hold only letters, digits and underscores.');
        }
        $this->prefix = $tablePrefix;
        $this->rows = new RecordRows($database, $tablePrefix);
    }

    /**
     * @param int    $tree      the tree's number
     * @param string $id        the record's ID
     * @param string $text      the record's text
     * @param bool   $keepShown whether the media the record showed before are kept, as an import that keeps the
     *                          tree's media asks: their lines are put at the end of the record
     */
    public function write(int $tree, string $id, string $text, PictureReading $reading, bool $keepShown = false): PicturesWritten
    {
        if (preg_match('/^0 @([^@\n]+)@ OBJE/', $text, $match) === 1) {
            // A media object with an ID of its own is always kept (decision 243). Its row is not written a
            // second time when the tree has it already, as after an import that keeps the tree's media.
            $said = $reading->describe($text);
            if ($this->sameAs($tree, $said, $match[1]) === null) {
                $this->writeObject($tree, $match[1], $text, $said);
            }

            return new PicturesWritten($text, []);
        }

        $shown = $keepShown
            ? $this->strings('SELECT mm_gedrec FROM ' . $this->prefix . 'media_mapping WHERE mm_gid = ? AND mm_gedfile = ?', [$id, $tree])
            : [];

        $made = [];
        $kept = $text;
        if (preg_match(self::STARTS . 'm', $text) === 1) {
            $kept = $this->rewrite($tree, $id, $text, $reading, $made);
        }
        if ($keepShown) {
            $kept = trim($kept) . "\n";
            foreach ($shown as $lines) {
                $kept .= trim($lines) . "\n";
            }
        }

        return new PicturesWritten(trim($kept), $made);
    }

    /**
     * Goes through a record line by line. The lines of a picture are taken out, handed to link() when the
     * picture ends (at a line of the same level or a higher one, or the record's end), and what link() gives
     * back is put in their place.
     *
     * A picture starts at a line that is "level OBJE", with or without more after it; a line that only
     * mentions one does not (decision 244). As PhpGedView: the level is the line's first character, whatever
     * it is; and a line inside a picture that is no line of a record ("level tag ...") is kept in the record
     * and not in the picture. A picture line inside a picture is one of that picture's lines (decision 246).
     *
     * @param list<string> $made
     */
    private function rewrite(int $tree, string $id, string $text, PictureReading $reading, array &$made): string
    {
        $kept = '';
        $picture = '';
        $pictureLevel = '0';
        $inPicture = false;
        $order = 0;
        foreach (explode("\n", $text) as $line) {
            if ($line === '' || $line === '0') {
                continue;
            }
            $level = $line[0];
            if (self::above('0', $pictureLevel) && !self::above($pictureLevel, $level)) {
                $kept .= $this->link($tree, $id, $picture, (int) $pictureLevel, $order, $reading, $made);
                $pictureLevel = '0';
                $inPicture = false;
            }
            if (!$inPicture && preg_match(self::STARTS, $line) === 1) {
                $pictureLevel = $level;
                $inPicture = true;
                $picture = $line . "\n";
            } elseif ($inPicture && preg_match('/(\d+) (\w+)(.*)/', $line) === 1) {
                $picture .= $line . "\n";
            } else {
                $kept .= $line . "\n";
            }
        }
        if ($inPicture) {
            $kept .= $this->link($tree, $id, $picture, (int) $pictureLevel, $order, $reading, $made);
        }

        return $kept;
    }

    /**
     * Whether a line's first character says it is deeper in the record than another's: by number for two
     * digits, and by the order of the characters for anything else, as PHP compares them.
     */
    private static function above(string $outer, string $inner): bool
    {
        return ctype_digit($outer) && ctype_digit($inner) ? (int) $inner > (int) $outer : strcmp($inner, $outer) > 0;
    }

    /**
     * Notes that a record shows a media object, and gives back the lines the record keeps for it.
     *
     * A picture that names no record is given one: an ID, its lines moved up to start at level 0, and a row,
     * unless the tree has a media object with the same file and title, which is then the one shown. A
     * picture that names neither a record nor a file is nothing to show: its lines stay as they are.
     *
     * @param int          $order the place among the record's media of the last one noted; counted up here
     * @param list<string> $made
     */
    private function link(int $tree, string $id, string $picture, int $level, int &$order, PictureReading $reading, array &$made): string
    {
        if (preg_match('/^\d+ OBJE @([^@\n]+)@/', $picture, $match) === 1) {
            $media = $match[1];
            $lines = $picture;
        } else {
            $media = $reading->newId();
            $lines = $reading->linkLines($picture, $level, $media);
            $object = (string) preg_replace_callback(
                '/^(\d+) /m',
                static fn(array $found): string => ((int) $found[1] - $level) . ' ',
                (string) preg_replace('/^(\d+) OBJE/', '$1 @' . $media . '@ OBJE', $picture, 1),
            );
            $said = $reading->describe($object);
            if ($said['file'] === null) {
                return $picture;
            }
            $same = $this->sameAs($tree, $said);
            if ($same === null) {
                $this->writeObject($tree, $media, $object, $said);
                $made[] = $object;
            } else {
                $lines = str_replace('@' . $media . '@', '@' . $same . '@', $lines);
                $media = $same;
            }
        }
        $this->rows->writeMediaLink($tree, $this->nextNumber('media_mapping', 'mm_id'), $media, $id, ++$order, $lines);

        return $lines;
    }

    /**
     * @param array{title: string, file: string|null, ending: string} $said
     */
    private function writeObject(int $tree, string $id, string $text, array $said): void
    {
        $this->rows->writeMedia($tree, $this->nextNumber('media', 'm_id'), $id, $said['ending'], $said['title'], $said['file'] ?? '', $text);
    }

    /**
     * The ID of a media object of the tree with this file and title, if there is one. Capitals and small
     * letters are the same in a title, as the database has it; "%" and "_" stand for themselves (decision
     * 246). A picture that names no file is the same as none.
     *
     * @param array{title: string, file: string|null, ending: string} $said
     * @param string|null                                             $id   to ask only whether the media object
     *                                                                      with this ID is such a one; one that
     *                                                                      names no file is then one with none
     */
    private function sameAs(int $tree, array $said, ?string $id = null): ?string
    {
        if ($said['file'] === null && $id === null) {
            return null;
        }
        $title = strtr($said['title'], ['|' => '||', '%' => '|%', '_' => '|_']);
        $found = $this->strings(
            'SELECT m_media FROM ' . $this->prefix . "media WHERE m_file = ? AND m_titl LIKE ? ESCAPE '|' AND m_gedfile = ?" . ($id === null ? '' : ' AND m_media = ?'),
            $id === null ? [$said['file'] ?? '', $title, $tree] : [$said['file'] ?? '', $title, $tree, $id],
        )[0] ?? '';

        return $found === '' || $found === '0' ? null : $found;
    }

    /** The number after the highest in a table. */
    private function nextNumber(string $table, string $column): int
    {
        $statement = $this->database->query('SELECT MAX(' . $column . ') FROM ' . $this->prefix . $table);
        $highest = $statement === false ? null : $statement->fetchColumn();

        return (is_numeric($highest) ? (int) $highest : 0) + 1;
    }

    /**
     * @param list<int|string> $values
     *
     * @return list<string> the first column of each row found
     */
    private function strings(string $query, array $values): array
    {
        $statement = $this->database->prepare($query);
        $statement->execute($values);
        $found = [];
        foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $value) {
            $found[] = is_scalar($value) ? (string) $value : '';
        }

        return $found;
    }
}
