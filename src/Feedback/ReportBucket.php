<?php

declare(strict_types=1);

namespace YooperGEDView\Feedback;

/**
 * Every problem that has been reported on the site, kept in one place until someone has dealt with it.
 *
 * A report is also a message to the site's contact, and a message is gone when its reader deletes it. The
 * bucket is a file in the site's index folder, beside its log, that only ever grows: a line for each report,
 * and a line for each report that has been dealt with. bin/yooper reads it and marks reports as done.
 *
 * The file holds what users wrote, which may name people. It stays on the site; what leaves it for whoever
 * mends the program is the technical view, which has no words of the user's and no address.
 */
final readonly class ReportBucket
{
    public const string FILE = 'problem-reports.jsonl';

    private const int LONGEST_NOTE = 300;

    public function __construct(private string $indexFolder) {}

    /**
     * Adds a report and returns its number, or null when it could not be written. The report has been
     * passed on as a message all the same.
     *
     * @param list<string> $log what the site's log says about the minutes before, see LogExcerpt
     */
    public function add(int $now, string $userName, ProblemReport $report, array $log = []): ?int
    {
        return $this->append(static fn(int $next): array => [
            'report' => $next,
            'time' => $now,
            'user' => $userName,
            'page' => $report->page,
            'browser' => $report->browser,
            'text' => $report->text,
            'log' => $log,
        ]);
    }

    /**
     * Marks a report as dealt with, with a note on how. False when there is no open report of that number,
     * or the file could not be written.
     */
    public function done(int $number, string $note, int $now): bool
    {
        $open = false;
        foreach ($this->reports() as $report) {
            if ($report['number'] === $number && $report['done'] === null) {
                $open = true;
            }
        }
        if (!$open) {
            return false;
        }
        $note = trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $note));

        return $this->append(static fn(int $next): array => [
            'done' => $number,
            'time' => $now,
            'note' => mb_substr($note, 0, self::LONGEST_NOTE, 'UTF-8'),
        ]) !== null;
    }

    /**
     * The reports, oldest first. A line that is not one of the bucket's is passed over.
     *
     * @return list<array{number: int, time: int, user: string, page: string, browser: string, text: string, log: list<string>, done: array{time: int, note: string}|null}>
     */
    public function reports(): array
    {
        $reports = [];
        foreach ($this->lines() as $line) {
            $number = $line['report'] ?? null;
            if (is_int($number)) {
                $reports[$number] = [
                    'number' => $number,
                    'time' => self::whole($line['time'] ?? null),
                    'user' => self::text($line['user'] ?? null),
                    'page' => self::text($line['page'] ?? null),
                    'browser' => self::text($line['browser'] ?? null),
                    'text' => self::text($line['text'] ?? null),
                    'log' => self::texts($line['log'] ?? null),
                    'done' => null,
                ];
                continue;
            }
            $number = $line['done'] ?? null;
            if (is_int($number) && isset($reports[$number])) {
                $reports[$number]['done'] = ['time' => self::whole($line['time'] ?? null), 'note' => self::text($line['note'] ?? null)];
            }
        }

        return array_values($reports);
    }

    /**
     * A report as it may leave the site: when, which page of the program without what was asked of it, the
     * browser, how much was written, what the program logged about itself just before, and whether it is
     * done. No user, no words of theirs, no record's id.
     *
     * @param array{number: int, time: int, user: string, page: string, browser: string, text: string, log: list<string>, done: array{time: int, note: string}|null} $report
     *
     * @return array{number: int, time: int, page: string, browser: string, characters: int, log: list<string>, done: array{time: int, note: string}|null}
     */
    public static function technical(array $report): array
    {
        return [
            'number' => $report['number'],
            'time' => $report['time'],
            'page' => explode('?', $report['page'], 2)[0],
            'browser' => $report['browser'],
            'characters' => mb_strlen($report['text'], 'UTF-8'),
            'log' => LogExcerpt::technical($report['log']),
            'done' => $report['done'],
        ];
    }

    /**
     * @param callable(int): array<string, int|list<string>|string> $line the line to add, given the number the next report gets
     */
    private function append(callable $line): ?int
    {
        if (!is_dir($this->indexFolder) || !is_writable($this->indexFolder)) {
            return null;
        }
        $file = rtrim($this->indexFolder, '/') . '/' . self::FILE;
        $isNew = !file_exists($file);
        $handle = @fopen($file, 'c+');
        if ($handle === false) {
            return null;
        }
        if ($isNew) {
            // What users wrote is for the site alone.
            @chmod($file, 0o600);
        }
        if (!flock($handle, LOCK_EX)) {
            fclose($handle);

            return null;
        }
        $next = 1;
        while (($existing = fgets($handle)) !== false) {
            $decoded = json_decode($existing, true);
            if (is_array($decoded) && is_int($decoded['report'] ?? null) && $decoded['report'] >= $next) {
                $next = $decoded['report'] + 1;
            }
        }
        $encoded = json_encode($line($next), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        $written = $encoded !== false && fseek($handle, 0, SEEK_END) === 0 && fwrite($handle, $encoded . "\n") !== false;
        fflush($handle);
        flock($handle, LOCK_UN);
        fclose($handle);

        return $written ? $next : null;
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    private function lines(): array
    {
        $file = rtrim($this->indexFolder, '/') . '/' . self::FILE;
        if (!is_file($file) || !is_readable($file)) {
            return [];
        }
        $written = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($written === false) {
            return [];
        }
        $lines = [];
        foreach ($written as $line) {
            $decoded = json_decode($line, true);
            if (is_array($decoded)) {
                $lines[] = $decoded;
            }
        }

        return $lines;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /**
     * @return list<string>
     */
    private static function texts(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
    }

    private static function whole(mixed $value): int
    {
        return is_int($value) ? $value : 0;
    }
}
