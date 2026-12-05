<?php

declare(strict_types=1);

namespace YooperGEDView\Feedback;

use RuntimeException;

/**
 * A report of a problem that cannot be taken. The reason is one of the constants, for the page to answer in
 * the reader's own words.
 */
final class InvalidProblemReport extends RuntimeException
{
    public const string EMPTY = 'empty';

    public const string TOO_LONG = 'too_long';

    public const string NOT_TEXT = 'not_text';

    private function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }

    public static function empty(): self
    {
        return new self(self::EMPTY, 'The report says nothing.');
    }

    public static function tooLong(int $longest): self
    {
        return new self(self::TOO_LONG, 'The report is longer than ' . $longest . ' characters.');
    }

    public static function notText(): self
    {
        return new self(self::NOT_TEXT, 'The report is not text in UTF-8.');
    }
}
