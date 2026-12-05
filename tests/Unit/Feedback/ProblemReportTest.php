<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Feedback;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Feedback\InvalidProblemReport;
use YooperGEDView\Feedback\ProblemReport;

#[CoversClass(ProblemReport::class)]
#[CoversClass(InvalidProblemReport::class)]
final class ProblemReportTest extends TestCase
{
    private const string SITE = 'https://tree.example.org/';

    private const string BROWSER = 'Mozilla/5.0 (X11; Linux x86_64) Example/1.0';

    public function testAReportKeepsTheWordsThePageAndTheBrowser(): void
    {
        $report = ProblemReport::fromSent(
            "  The save button does nothing.\r\nI tried twice.\n",
            self::SITE . 'individual.php?pid=I8&ged=sample.ged#facts',
            self::SITE,
            self::BROWSER,
        );

        self::assertSame("The save button does nothing.\nI tried twice.", $report->text);
        self::assertSame('individual.php?pid=I8&ged=sample.ged', $report->page);
        self::assertSame(self::BROWSER, $report->browser);
        self::assertSame('Problem report: The save button does nothing.', $report->subject('Problem report'));
        self::assertSame(
            "The save button does nothing.\r\nI tried twice.\r\n\r\nPage: " . self::SITE . "individual.php?pid=I8&ged=sample.ged\r\nBrowser: " . self::BROWSER,
            $report->body('Page:', self::SITE, 'Browser:'),
        );
    }

    public function testALongFirstLineIsCutForTheSubjectOnly(): void
    {
        $words = 'Mäkinen  ' . str_repeat('ö', 80);
        $report = ProblemReport::fromSent($words, '', self::SITE, '');

        self::assertSame('Report: Mäkinen ' . str_repeat('ö', 51) . '…', $report->subject('Report'));
        self::assertSame($words, $report->body('Page:', self::SITE, 'Browser:'));
    }

    public function testTheSubjectHasNothingThatMeansSomethingToAPageOrAScript(): void
    {
        $words = "It doesn't <b>save</b> \"Anna & Erik\" `x` \\ ');alert(1);//";
        $report = ProblemReport::fromSent($words, '', self::SITE, '');

        self::assertSame('Report: It doesn’t b save /b Anna Erik x ’);alert(1);//', $report->subject('Report'));
        self::assertSame($words, $report->body('Page:', self::SITE, 'Browser:'));
    }

    public function testAFirstLineOfMarkupOnlyLeavesTheLabel(): void
    {
        self::assertSame('Report: ', ProblemReport::fromSent('<>&', '', self::SITE, '')->subject('Report'));
    }

    public function testWhatIsNotForReadingIsTakenOutOfTheWords(): void
    {
        $report = ProblemReport::fromSent("One\x00\x07 two\tthree\u{202E}", '', self::SITE, '');

        self::assertSame("One two\tthree", $report->text);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refused(): iterable
    {
        yield 'nothing' => ['', InvalidProblemReport::EMPTY];
        yield 'only spaces and line breaks' => [" \r\n\t ", InvalidProblemReport::EMPTY];
        yield 'only what is not for reading' => ["\x00\x01", InvalidProblemReport::EMPTY];
        yield 'more than the longest report' => [str_repeat('ä', ProblemReport::LONGEST_TEXT + 1), InvalidProblemReport::TOO_LONG];
        yield 'bytes that are not UTF-8' => ["Tr\xE4d", InvalidProblemReport::NOT_TEXT];
    }

    #[DataProvider('refused')]
    public function testAReportThatCannotBeTakenSaysWhy(string $text, string $reason): void
    {
        try {
            ProblemReport::fromSent($text, '', self::SITE, '');
            self::fail('The report was taken.');
        } catch (InvalidProblemReport $problem) {
            self::assertSame($reason, $problem->reason);
        }
    }

    public function testTheLongestReportIsTaken(): void
    {
        $text = str_repeat('ä', ProblemReport::LONGEST_TEXT);

        self::assertSame($text, ProblemReport::fromSent($text, '', self::SITE, '')->text);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pagesLeftOut(): iterable
    {
        yield 'a page of another site' => ['https://elsewhere.example.com/individual.php?pid=I8'];
        yield 'a site whose name only starts the same' => ['https://tree.example.org.elsewhere.example.com/index.php'];
        yield 'markup in the address' => [self::SITE . 'index.php?a="><b>'];
        yield 'a space in the address' => [self::SITE . 'index.php?a=b c'];
        yield 'a line break in the address' => [self::SITE . "index.php?a=b\r\nBcc: someone@example.org"];
        yield 'a way up out of the site' => [self::SITE . '../index.php'];
        yield 'a second slash, which starts another host' => [self::SITE . '/elsewhere.example.com/'];
        yield 'an address too long to be one' => [self::SITE . 'index.php?a=' . str_repeat('a', 500)];
        yield 'no address' => [''];
    }

    #[DataProvider('pagesLeftOut')]
    public function testAPageThatIsNotAPlainAddressOfThisSiteIsLeftOut(string $pageAddress): void
    {
        self::assertSame('', ProblemReport::fromSent('Words', $pageAddress, self::SITE, '')->page);
    }

    public function testNoPageIsTakenWhenTheSiteDoesNotKnowItsOwnAddress(): void
    {
        self::assertSame('', ProblemReport::fromSent('Words', 'index.php', '', '')->page);
        self::assertSame('', ProblemReport::fromSent('Words', 'https://tree.example.org/index.php', 'https://tree.example.org', '')->page);
    }

    public function testTheSitesOwnFrontPageIsAPage(): void
    {
        self::assertSame('', ProblemReport::fromSent('Words', self::SITE, self::SITE, '')->page);
        self::assertSame('index.php', ProblemReport::fromSent('Words', self::SITE . 'index.php', self::SITE, '')->page);
    }

    public function testTheBrowsersNameIsKeptToPlainCharactersAndALength(): void
    {
        $report = ProblemReport::fromSent('Words', '', self::SITE, " Exam\r\nple <b>\"x\" \xC3\xA4" . str_repeat('a', 300));

        self::assertSame(200, strlen($report->browser));
        self::assertStringStartsWith('Example bx a', $report->browser);
        self::assertSame('Words', ProblemReport::fromSent('Words', '', self::SITE, '')->body('Page:', self::SITE, 'Browser:'));
        self::assertSame("Words\r\n\r\nPage: " . self::SITE . 'index.php', ProblemReport::fromSent('Words', self::SITE . 'index.php', self::SITE, '')->body('Page:', self::SITE, 'Browser:'));
    }
}
