<?php

declare(strict_types=1);

namespace YooperGEDView\Form;

/**
 * What a form sent that is too long for the column it is kept in: a news item's title, a favourite's address, a
 * user's name or e-mail address, a tree's title. Each is a thing of its own, which a cut would change into
 * another, so the form is refused with a sentence that says what is too long and how long it may be, and
 * nothing is saved. On MariaDB in strict mode the database refused it with a PHP error instead; SQLite kept it.
 *
 * The limits count characters, as MariaDB's VARCHAR does in utf8mb4.
 */
final readonly class FieldLimits
{
    /** A news item's title, a favourite's address and title, a user's or a tree's setting. */
    public const int TEXT = 255;

    /** A user name. */
    public const int USER_NAME = 32;

    /**
     * Null when every field fits; otherwise "Nothing was saved." and one sentence for each that does not.
     *
     * @param array<string, array{0: string|null, 1: int}> $fields what the page calls each field ("The title"),
     *                                                              with what was sent and its limit
     */
    public static function refusal(array $fields): ?string
    {
        $problems = [];
        foreach ($fields as $label => [$value, $limit]) {
            $length = mb_strlen((string) $value, 'UTF-8');
            if ($length > $limit) {
                $problems[] = sprintf('%s is %d characters long; it may be at most %d.', $label, $length, $limit);
            }
        }

        return $problems === [] ? null : 'Nothing was saved. ' . implode(' ', $problems);
    }
}
