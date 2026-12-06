<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Feedback;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Feedback\LogExcerpt;
use YooperGEDView\Feedback\ProblemReport;
use YooperGEDView\Feedback\ReportBucket;

#[CoversClass(ReportBucket::class)]
#[UsesClass(ProblemReport::class)]
#[UsesClass(LogExcerpt::class)]
final class ReportBucketTest extends TestCase
{
    private const string SITE = 'https://tree.example.org/';

    private string $folder = '';

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/bucket-' . bin2hex(random_bytes(6));
        mkdir($this->folder);
    }

    protected function tearDown(): void
    {
        @unlink($this->folder . '/' . ReportBucket::FILE);
        @rmdir($this->folder);
    }

    private static function report(string $text, string $page = 'individual.php?pid=I7&tab=0'): ProblemReport
    {
        return ProblemReport::fromSent($text, self::SITE . $page, self::SITE, 'Mozilla/5.0 (Example) Browser/1.0');
    }

    public function testReportsAreNumberedInTheOrderTheyCome(): void
    {
        $bucket = new ReportBucket($this->folder);

        self::assertSame(1, $bucket->add(1000, 'member', self::report("The save button does nothing.\nI tried twice.")));
        self::assertSame(2, $bucket->add(2000, 'relative', self::report('Größe & “quotes”', 'family.php?famid=F1')));

        self::assertSame(
            [
                ['number' => 1, 'time' => 1000, 'user' => 'member', 'page' => 'individual.php?pid=I7&tab=0', 'browser' => 'Mozilla/5.0 (Example) Browser/1.0', 'text' => "The save button does nothing.\nI tried twice.", 'log' => [], 'done' => null],
                ['number' => 2, 'time' => 2000, 'user' => 'relative', 'page' => 'family.php?famid=F1', 'browser' => 'Mozilla/5.0 (Example) Browser/1.0', 'text' => 'Größe & “quotes”', 'log' => [], 'done' => null],
            ],
            $bucket->reports(),
        );
    }

    public function testAReportIsOneLineOfTheFileWhichOnlyItsOwnerMayRead(): void
    {
        (new ReportBucket($this->folder))->add(1000, 'member', self::report("one\ntwo"));
        $file = $this->folder . '/' . ReportBucket::FILE;

        self::assertSame(1, substr_count((string) file_get_contents($file), "\n"));
        self::assertSame(0o600, fileperms($file) & 0o777);
    }

    public function testAReportThatIsDealtWithSaysWhenAndHow(): void
    {
        $bucket = new ReportBucket($this->folder);
        $bucket->add(1000, 'member', self::report('first'));
        $bucket->add(2000, 'member', self::report('second'));

        self::assertTrue($bucket->done(1, "  mended in\n5.0.0-alpha.2 ", 3000));

        $reports = $bucket->reports();
        self::assertSame(['time' => 3000, 'note' => 'mended in 5.0.0-alpha.2'], $reports[0]['done']);
        self::assertNull($reports[1]['done']);
        // The next report still gets the next number.
        self::assertSame(3, $bucket->add(4000, 'member', self::report('third')));
    }

    public function testOnlyAWaitingReportCanBeMarked(): void
    {
        $bucket = new ReportBucket($this->folder);
        $bucket->add(1000, 'member', self::report('first'));

        self::assertFalse($bucket->done(2, 'no such report', 2000));
        self::assertTrue($bucket->done(1, 'done', 2000));
        self::assertFalse($bucket->done(1, 'done twice', 3000));
        self::assertSame('done', $bucket->reports()[0]['done']['note'] ?? null);
    }

    public function testTheTechnicalViewHasNoUserNoWordsAndNoRecord(): void
    {
        $bucket = new ReportBucket($this->folder);
        $bucket->add(1000, 'member', self::report('Åsa Example is shown twice'), [
            '01.01.2026 10:00:01 - 192.0.2.7 - member - Login Successful',
            '01.01.2026 10:00:09 - 192.0.2.7 - member - ERROR 2: Trying to access array offset on null; 0 Error occurred on line 5 of file example.php',
        ]);
        self::assertCount(2, $bucket->reports()[0]['log']);
        $bucket->done(1, 'mended', 2000);

        self::assertSame(
            ['number' => 1, 'time' => 1000, 'page' => 'individual.php', 'browser' => 'Mozilla/5.0 (Example) Browser/1.0', 'characters' => 26, 'log' => ['10:00:09 ERROR 2: Trying to access array offset on null; 0 Error occurred on line 5 of file example.php'], 'done' => ['time' => 2000, 'note' => 'mended']],
            ReportBucket::technical($bucket->reports()[0]),
        );
    }

    public function testAFolderThatIsNotThereKeepsNothingAndBreaksNothing(): void
    {
        $bucket = new ReportBucket($this->folder . '/missing');

        self::assertNull($bucket->add(1000, 'member', self::report('first')));
        self::assertFalse($bucket->done(1, 'done', 2000));
        self::assertSame([], $bucket->reports());
    }

    public function testLinesThatAreNotTheBucketsArePassedOver(): void
    {
        file_put_contents($this->folder . '/' . ReportBucket::FILE, "not json\n[1,2]\n{\"report\":\"7\"}\n{\"done\":9,\"time\":1,\"note\":\"x\"}\n{\"report\":4,\"time\":\"soon\",\"text\":5}\n");
        $bucket = new ReportBucket($this->folder);

        self::assertSame(
            [['number' => 4, 'time' => 0, 'user' => '', 'page' => '', 'browser' => '', 'text' => '', 'log' => [], 'done' => null]],
            $bucket->reports(),
        );
        self::assertSame(5, $bucket->add(1000, 'member', self::report('next')));
    }
}
