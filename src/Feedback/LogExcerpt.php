<?php

declare(strict_types=1);

namespace YooperGEDView\Feedback;

use DateTimeImmutable;

/**
 * What the site's own log (the files pgv-*.log in its index folder) says about the minutes before a problem
 * was reported: the errors the program met and what was done on the site, for whoever looks into the report.
 *
 * The lines are the log's own, so they name users and the addresses they came from. They are kept with the
 * report on the site; what may leave it is the technical view, which keeps only what the program said about
 * itself.
 */
final readonly class LogExcerpt
{
    public const int MINUTES = 15;

    private const int MOST_LINES = 60;

    private const int LONGEST_LINE = 600;

    /** No more than this is read from the end of a log file. */
    private const int TAIL = 262144;

    private const string LINE = '/^(\d{2}\.\d{2}\.\d{4} \d{2}:\d{2}:\d{2}) - /';

    private function __construct() {}

    /**
     * The log's lines from the minutes up to now, oldest first, the newest when there are too many. Times are
     * read as the log wrote them, so this is asked where the log is written: on the site, at the report.
     *
     * @return list<string>
     */
    public static function before(string $indexFolder, int $now): array
    {
        $files = glob(rtrim($indexFolder, '/') . '/pgv-*.log');
        if ($files === false || $files === []) {
            return [];
        }
        // The file being written to, and the one before it for a report made just after a new one was begun.
        usort($files, static fn(string $a, string $b): int => (int) filemtime($a) <=> (int) filemtime($b));
        $lines = [];
        foreach (array_slice($files, -2) as $file) {
            $size = filesize($file);
            $text = $size === false ? false : file_get_contents($file, false, null, max(0, $size - self::TAIL));
            if ($text === false) {
                continue;
            }
            foreach (explode("\n", str_replace(["\r\n", "\r"], "\n", $text)) as $line) {
                if (preg_match(self::LINE, $line, $found) !== 1) {
                    continue;
                }
                $written = DateTimeImmutable::createFromFormat('d.m.Y H:i:s', $found[1]);
                if ($written === false) {
                    continue;
                }
                $age = $now - $written->getTimestamp();
                if ($age >= 0 && $age <= self::MINUTES * 60) {
                    $lines[] = mb_strcut($line, 0, self::LONGEST_LINE, 'UTF-8');
                }
            }
        }

        return array_slice($lines, -self::MOST_LINES);
    }

    /**
     * Of those lines, what the program said about itself, without who or from where: its errors, with the
     * file and the line, and the notices it logs about a request. The time of day stays.
     *
     * @param list<string> $lines
     *
     * @return list<string>
     */
    public static function technical(array $lines): array
    {
        $kept = [];
        foreach ($lines as $line) {
            $parts = explode(' - ', $line, 4);
            if (count($parts) !== 4) {
                continue;
            }
            if (preg_match('/^(ERROR \d+: |The "another site" notice was shown for )/', $parts[3]) === 1) {
                $kept[] = substr($parts[0], 11) . ' ' . $parts[3];
            }
        }

        return $kept;
    }
}
