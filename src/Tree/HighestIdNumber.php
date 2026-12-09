<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

/**
 * The highest number among the IDs of one kind of record in a tree's file, read before the file is imported.
 *
 * An import gives a picture written inside a record an ID of its own while the file is still being read. The
 * ID must not be one that a media object further down the file has (decision 245), so the import starts
 * counting after the highest the file holds.
 */
final class HighestIdNumber
{
    private const int PIECE = 1048576;

    /**
     * @param string $path a file in GEDCOM form, with lines ended in any of the three ways
     * @param string $type the kind of record: OBJE, INDI, ...
     *
     * @return int the highest number, read from each ID as the import reads it (its first run of digits); 0
     *             when the file has no record of the kind with a number in its ID, or cannot be read
     */
    public static function inFile(string $path, string $type): int
    {
        if (preg_match('/^[_A-Z][_A-Z0-9]*$/', $type) !== 1 || !is_file($path) || !is_readable($path)) {
            return 0;
        }
        $file = fopen($path, 'rb');
        if ($file === false) {
            return 0;
        }

        $highest = 0;
        $rest = '';
        while (!feof($file)) {
            $piece = fread($file, self::PIECE);
            if ($piece === false) {
                break;
            }
            // The last line of a piece may go on in the next one.
            $text = $rest . $piece;
            $end = max(strrpos($text, "\n"), strrpos($text, "\r"));
            $rest = $end === false ? $text : substr($text, $end);
            $highest = max($highest, self::inText($end === false ? '' : substr($text, 0, $end), $type));
        }
        fclose($file);

        return max($highest, self::inText($rest, $type));
    }

    private static function inText(string $text, string $type): int
    {
        $highest = 0;
        if (preg_match_all('/(?:^|[\r\n])[ \t]*0 @([^@\r\n]+)@ ' . $type . '(?![_A-Z0-9])/', $text, $found) > 0) {
            foreach ($found[1] as $id) {
                if (preg_match('/(\d+)/', $id, $number) === 1) {
                    $highest = max($highest, (int) $number[1]);
                }
            }
        }

        return $highest;
    }
}
