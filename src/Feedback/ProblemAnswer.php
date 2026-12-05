<?php

declare(strict_types=1);

namespace YooperGEDView\Feedback;

/**
 * What the site's contact wrote back to a user about a problem they reported: a message of the program,
 * recognised by its subject and its sender, for the reporting button to show where the report was written.
 */
final readonly class ProblemAnswer
{
    /** No more than this many are shown at once: the newest. */
    public const int MOST = 5;

    private const string LINE = '--------------------------------------';

    private function __construct(
        public int $id,
        public string $about,
        public string $text,
    ) {}

    /**
     * The answers among a user's messages that they have not yet said they have read, oldest first.
     *
     * A message is an answer when its subject is the subject of a report with "RE:" before it, and it is from
     * someone who may answer: any user can write a message with any subject, and only the contact's words
     * are to appear under the contact's name.
     *
     * @param iterable<mixed> $messages each an array with the keys id, from, subject and body
     * @param string          $label    what the subject of a report begins with
     * @param list<string>    $answerers the user names whose replies are answers
     * @param int             $seen     the id of the last answer the user has read
     *
     * @return list<self>
     */
    public static function among(iterable $messages, string $label, array $answerers, int $seen): array
    {
        $answers = [];
        foreach ($messages as $message) {
            if (!is_array($message)) {
                continue;
            }
            $id = $message['id'] ?? null;
            $from = $message['from'] ?? null;
            $subject = $message['subject'] ?? null;
            $body = $message['body'] ?? null;
            if (!is_numeric($id) || !is_string($from) || !is_string($subject) || !is_string($body)) {
                continue;
            }
            $id = (int) $id;
            if ($id <= $seen || !in_array($from, $answerers, true)) {
                continue;
            }
            $about = self::about($subject, $label);
            $text = self::words($body);
            if ($about === null || $text === '') {
                continue;
            }
            $answers[$id] = new self($id, $about, $text);
        }
        ksort($answers);

        return array_slice(array_values($answers), -self::MOST);
    }

    /** What the report was about, when the subject is that of a reply to a report; otherwise null. */
    private static function about(string $subject, string $label): ?string
    {
        if ($label === '' || !mb_check_encoding($subject, 'UTF-8')) {
            return null;
        }
        $pattern = '/^(?:\s*RE\s*:\s*)+' . preg_quote($label, '/') . '(?::\s*(.*))?$/iu';
        if (preg_match($pattern, trim($subject), $found) !== 1) {
            return null;
        }

        return trim($found[1] ?? '');
    }

    /**
     * The words of the message, without what the program adds below them when the sender is not an
     * administrator: the page the message was written from and the sender's network address.
     */
    private static function words(string $body): string
    {
        if (!mb_check_encoding($body, 'UTF-8')) {
            return '';
        }
        $body = str_replace(["\r\n", "\r"], "\n", $body);
        foreach (["\n\n" . self::LINE . "\n", "\n=" . self::LINE . "=\n"] as $rule) {
            $at = strpos($body, $rule);
            if ($at !== false) {
                $body = substr($body, 0, $at);
            }
        }

        return trim((string) preg_replace('/[^\P{C}\n\t]/u', '', $body));
    }
}
