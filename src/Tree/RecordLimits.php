<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

/**
 * What in a record names the record itself or a thing of its own, and is too long for the column that holds it:
 * the record's ID (20 characters), its kind (15) and the file of a picture (255). Unlike the index of what a
 * record holds (IndexText), these cannot be cut: a cut ID is another record and a cut file name another file.
 * So such a record is refused on the form, with a message that says what is too long and how long it may be,
 * and nothing is saved.
 *
 * The sizes count characters, as MariaDB's VARCHAR does in utf8mb4.
 */
final readonly class RecordLimits
{
    public const int ID = 20;
    public const int KIND = 15;
    public const int FILE = 255;

    /**
     * One sentence for each thing that is too long; none when the record fits.
     *
     * @return list<string>
     */
    public function tooLong(string $record): array
    {
        $problems = [];
        if (preg_match('/^0 @([^@]*)@ *(\S*)/', $record, $match) === 1) {
            $length = mb_strlen($match[1], 'UTF-8');
            if ($length > self::ID) {
                $problems[] = sprintf('The record\'s ID is %d characters long; it may be at most %d.', $length, self::ID);
            }
            $length = mb_strlen($match[2], 'UTF-8');
            if ($length > self::KIND) {
                $problems[] = sprintf('The kind of record ("%s") is %d characters long; it may be at most %d.', mb_substr($match[2], 0, 40, 'UTF-8'), $length, self::KIND);
            }
        }
        if (preg_match_all('/^[1-9] FILE (.*)$/m', $record, $matches) !== false) {
            foreach ($matches[1] as $file) {
                $length = mb_strlen(trim($file), 'UTF-8');
                if ($length > self::FILE) {
                    $problems[] = sprintf('A file name is %d characters long; it may be at most %d.', $length, self::FILE);
                }
            }
        }

        return $problems;
    }
}
