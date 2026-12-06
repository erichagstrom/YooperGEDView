<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Feedback;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Feedback\LogExcerpt;

#[CoversClass(LogExcerpt::class)]
final class LogExcerptTest extends TestCase
{
    private const int NOW = 1767261600;

    private string $folder = '';

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/log-' . bin2hex(random_bytes(6));
        mkdir($this->folder);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->folder . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->folder);
    }

    private static function line(int $secondsAgo, string $what, string $user = 'member'): string
    {
        return date('d.m.Y H:i:s', self::NOW - $secondsAgo) . ' - 192.0.2.7 - ' . $user . ' - ' . $what;
    }

    public function testTheLinesOfTheMinutesBeforeAreKeptOldestFirst(): void
    {
        file_put_contents($this->folder . '/pgv-202601.log', implode("\r\n", [
            self::line(3600, 'Login Successful'),
            self::line(LogExcerpt::MINUTES * 60 + 1, 'just too old'),
            self::line(LogExcerpt::MINUTES * 60, 'just in time'),
            'a line that is not the log\'s',
            self::line(30, 'ERROR 2: something; 0 Error occurred on line 5 of file example.php'),
            self::line(0, 'at the very moment'),
            self::line(-5, 'after the report'),
        ]) . "\r\n");

        self::assertSame(
            [
                self::line(LogExcerpt::MINUTES * 60, 'just in time'),
                self::line(30, 'ERROR 2: something; 0 Error occurred on line 5 of file example.php'),
                self::line(0, 'at the very moment'),
            ],
            LogExcerpt::before($this->folder, self::NOW),
        );
    }

    public function testTheLogBeforeTheCurrentOneIsReadTooAndOtherFilesAreNot(): void
    {
        file_put_contents($this->folder . '/pgv-202512.log', self::line(120, 'in last month\'s file') . "\n");
        touch($this->folder . '/pgv-202512.log', self::NOW - 100);
        file_put_contents($this->folder . '/pgv-202601.log', self::line(10, 'in this month\'s file') . "\n");
        file_put_contents($this->folder . '/other.log', self::line(5, 'not the site\'s log') . "\n");

        self::assertSame(
            [self::line(120, 'in last month\'s file'), self::line(10, 'in this month\'s file')],
            LogExcerpt::before($this->folder, self::NOW),
        );
    }

    public function testOnlyTheNewestLinesAreKeptAndALongOneIsCut(): void
    {
        $lines = [];
        for ($i = 100; $i >= 1; $i--) {
            $lines[] = self::line($i, 'line ' . $i . ' ' . str_repeat('x', 1000));
        }
        file_put_contents($this->folder . '/pgv-202601.log', implode("\n", $lines) . "\n");

        $kept = LogExcerpt::before($this->folder, self::NOW);

        self::assertCount(60, $kept);
        self::assertStringContainsString(' - line 60 x', $kept[0]);
        self::assertStringContainsString(' - line 1 x', $kept[59]);
        self::assertSame(600, strlen($kept[0]));
    }

    public function testNoLogGivesNoLines(): void
    {
        self::assertSame([], LogExcerpt::before($this->folder, self::NOW));
        self::assertSame([], LogExcerpt::before($this->folder . '/missing', self::NOW));
    }

    public function testTheTechnicalViewKeepsWhatTheProgramSaidAboutItselfWithoutWhoOrFromWhere(): void
    {
        $technical = LogExcerpt::technical([
            '01.01.2026 10:00:01 - 192.0.2.7 - member - Login Successful',
            '01.01.2026 10:00:02 - 192.0.2.7 - member - Pending changes updated',
            '01.01.2026 10:00:09 - 192.0.2.7 - member - ERROR 2: Trying to access array offset on null; 0 Error occurred on line 5 of file example.php',
            '01.01.2026 10:00:12 - 192.0.2.7 - member - The "another site" notice was shown for individual.php: Sec-Fetch-Site=cross-site',
            '01.01.2026 10:00:15 - 192.0.2.7 - member - A report about ERROR 2: quoted by someone',
            'not a line of the log',
        ]);

        self::assertSame(
            [
                '10:00:09 ERROR 2: Trying to access array offset on null; 0 Error occurred on line 5 of file example.php',
                '10:00:12 The "another site" notice was shown for individual.php: Sec-Fetch-Site=cross-site',
            ],
            $technical,
        );
    }
}
