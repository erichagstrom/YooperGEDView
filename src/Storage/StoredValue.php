<?php

declare(strict_types=1);

namespace YooperGEDView\Storage;

use JsonException;
use UnexpectedValueException;

/**
 * How the program keeps an array, a text or a number in one column or one file: as JSON.
 *
 * PhpGedView kept such values with PHP's serialize() and read them back with unserialize(). That format can
 * describe objects, and reading it makes them: whoever can write the stored text can have code of the
 * program's classes run when it is read. JSON describes only arrays, texts, numbers, true, false and nothing.
 *
 * Sites that were moved here still hold values in the old format. They are read once more, by a reader of this
 * program's own that knows no objects and gives the value up if it describes one. What is saved again is JSON.
 */
final class StoredValue
{
    /**
     * The text to store for a value. Text that is not UTF-8 has the wrong bytes replaced, as it would be shown.
     *
     * @throws JsonException when the value cannot be written as JSON: it holds an object, a resource or a
     *                       number that is not finite
     */
    public static function encode(mixed $value): string
    {
        if (self::holdsObject($value)) {
            throw new JsonException('An object is not stored: only arrays, texts, numbers, true, false and null.');
        }

        return json_encode($value, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * The value that a stored text stands for. Null when there is none: nothing was stored, or the text is
     * neither JSON nor the old format, or it describes an object.
     */
    public static function decode(?string $stored): mixed
    {
        if ($stored === null || $stored === '') {
            return null;
        }
        try {
            return json_decode($stored, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return self::fromOldFormat($stored);
        }
    }

    /**
     * Reads a value kept by PhpGedView with serialize(). PHP's own reader of that format is not used: it is the
     * one that makes objects. This one knows arrays, texts, numbers, true, false and nothing, and gives the whole
     * value up at anything else, an object above all.
     */
    private static function fromOldFormat(string $stored): mixed
    {
        $at = 0;
        try {
            $value = self::oldValue($stored, $at, 0);
        } catch (UnexpectedValueException) {
            return null;
        }

        // The value must be all there is.
        return $at === strlen($stored) ? $value : null;
    }

    /**
     * One value of the old format, starting at $at, which is moved past it.
     *
     * @throws UnexpectedValueException at anything this reader does not know
     */
    private static function oldValue(string $stored, int &$at, int $depth): mixed
    {
        if ($depth > 64) {
            throw new UnexpectedValueException('nested too deep');
        }
        $kind = substr($stored, $at, 2);
        if ($kind === 'N;') {
            $at += 2;

            return null;
        }
        if ($kind === 'b:' || $kind === 'i:' || $kind === 'd:') {
            $end = strpos($stored, ';', $at);
            if ($end === false) {
                throw new UnexpectedValueException('no end');
            }
            $text = substr($stored, $at + 2, $end - $at - 2);
            $at = $end + 1;
            if ($kind === 'b:' && ($text === '0' || $text === '1')) {
                return $text === '1';
            }
            if ($kind === 'i:' && preg_match('/^-?\d{1,18}$/', $text) === 1) {
                return (int) $text;
            }
            if ($kind === 'd:' && preg_match('/^-?\d+(?:\.\d+)?(?:E[+-]?\d+)?$/', $text) === 1) {
                return (float) $text;
            }

            throw new UnexpectedValueException('not a number');
        }
        if ($kind === 's:') {
            $length = self::oldLength($stored, $at);
            // After the length: a quote, that many bytes, a quote and a semicolon.
            if (substr($stored, $at, 1) !== '"' || substr($stored, $at + 1 + $length, 2) !== '";') {
                throw new UnexpectedValueException('not a text');
            }
            $text = substr($stored, $at + 1, $length);
            $at += $length + 3;

            return $text;
        }
        if ($kind === 'a:') {
            $count = self::oldLength($stored, $at);
            if (substr($stored, $at, 1) !== '{') {
                throw new UnexpectedValueException('not an array');
            }
            ++$at;
            $array = [];
            for ($n = 0; $n < $count; ++$n) {
                $key = self::oldValue($stored, $at, $depth + 1);
                if (!is_int($key) && !is_string($key)) {
                    throw new UnexpectedValueException('not a key');
                }
                $array[$key] = self::oldValue($stored, $at, $depth + 1);
            }
            if (substr($stored, $at, 1) !== '}') {
                throw new UnexpectedValueException('array not closed');
            }
            ++$at;

            return $array;
        }

        throw new UnexpectedValueException('a kind of value that is not read');
    }

    /**
     * The number between "s:" or "a:" and the next colon: how many bytes, or how many entries. $at is moved
     * past that colon.
     *
     * @throws UnexpectedValueException when there is no such number, or it is more than the text could hold
     */
    private static function oldLength(string $stored, int &$at): int
    {
        $end = strpos($stored, ':', $at + 2);
        $text = $end === false ? '' : substr($stored, $at + 2, $end - $at - 2);
        if ($end === false || preg_match('/^\d{1,9}$/', $text) !== 1 || (int) $text > strlen($stored)) {
            throw new UnexpectedValueException('no length');
        }
        $at = $end + 1;

        return (int) $text;
    }

    private static function holdsObject(mixed $value): bool
    {
        if (is_object($value) || is_resource($value)) {
            return true;
        }
        if (is_array($value)) {
            foreach ($value as $inner) {
                if (self::holdsObject($inner)) {
                    return true;
                }
            }
        }

        return false;
    }
}
