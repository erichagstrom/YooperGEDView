<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Site;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Site\InvalidSiteChoices;
use YooperGEDView\Site\SiteChoices;

#[CoversClass(SiteChoices::class)]
final class SiteChoicesTest extends TestCase
{
    public function testASiteThatHasChosenNothingHasWhatPhpGedViewShipped(): void
    {
        self::assertSame(
            [
                'ALLOW_USER_THEMES' => true,
                'ALLOW_CHANGE_GEDCOM' => true,
                'PGV_SESSION_TIME' => 7200,
                'LOGFILE_CREATE' => 'monthly',
                'PGV_STORE_MESSAGES' => true,
                'PGV_SIMPLE_MAIL' => true,
                'PGV_SMTP_FROM_NAME' => '',
                'REQUIRE_ADMIN_TWO_STEP' => false,
                'PROBLEM_REPORTS' => false,
                'PROBLEM_REPORT_NAME' => '',
                'PROBLEM_REPORT_PICTURE' => '',
            ],
            SiteChoices::defaults()->variables(),
        );
    }

    public function testStoredChoicesReplaceTheDefaultsAndOtherRowsAreIgnored(): void
    {
        $choices = SiteChoices::fromStored([
            'ALLOW_USER_THEMES' => '0',
            'PGV_SESSION_TIME' => '900',
            'LOGFILE_CREATE' => 'none',
            'PGV_SMTP_FROM_NAME' => 'Mäkinen Family Tree',
            'PGV_SCHEMA_VERSION' => '19',
        ]);

        self::assertFalse($choices->membersChooseTheme);
        self::assertTrue($choices->visitorsSwitchTree);
        self::assertSame(900, $choices->sessionSeconds);
        self::assertSame('none', $choices->logRhythm);
        self::assertSame('Mäkinen Family Tree', $choices->senderName);
        self::assertArrayNotHasKey('PGV_SCHEMA_VERSION', $choices->variables());
    }

    public function testASiteCanAskTwoStepSignInOfItsAdministrators(): void
    {
        $choices = SiteChoices::fromStored(['REQUIRE_ADMIN_TWO_STEP' => '1']);

        self::assertTrue($choices->administratorsNeedTwoStep);
        self::assertSame('1', $choices->toStored()['REQUIRE_ADMIN_TWO_STEP']);
        self::assertTrue($choices->variables()['REQUIRE_ADMIN_TWO_STEP']);
        self::assertFalse(SiteChoices::defaults()->administratorsNeedTwoStep);
    }

    public function testWhatIsStoredReadsBackTheSame(): void
    {
        $stored = [
            'ALLOW_USER_THEMES' => '0',
            'ALLOW_CHANGE_GEDCOM' => '0',
            'PGV_SESSION_TIME' => '86400',
            'LOGFILE_CREATE' => 'yearly',
            'PGV_STORE_MESSAGES' => '0',
            'PGV_SIMPLE_MAIL' => '0',
            'PGV_SMTP_FROM_NAME' => "O'Brien & Sons",
            'REQUIRE_ADMIN_TWO_STEP' => '1',
            'PROBLEM_REPORTS' => '1',
            'PROBLEM_REPORT_NAME' => 'Aunt Example',
            'PROBLEM_REPORT_PICTURE' => 'images/helper.jpg',
        ];

        self::assertSame($stored, SiteChoices::fromStored($stored)->toStored());
        self::assertSame(array_keys($stored), SiteChoices::names());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refused(): iterable
    {
        yield 'a session shorter than five minutes' => ['PGV_SESSION_TIME', '299'];
        yield 'a session longer than a day' => ['PGV_SESSION_TIME', '86401'];
        yield 'a session length that is not a number' => ['PGV_SESSION_TIME', '2 hours'];
        yield 'a negative session length' => ['PGV_SESSION_TIME', '-7200'];
        yield 'a session length too long to be a number of seconds' => ['PGV_SESSION_TIME', '00000007200'];
        yield 'a log rhythm the program does not know' => ['LOGFILE_CREATE', 'hourly'];
        yield 'an empty log rhythm' => ['LOGFILE_CREATE', ''];
        yield 'yes spelled out' => ['ALLOW_USER_THEMES', 'yes'];
        yield 'an empty yes or no' => ['PGV_STORE_MESSAGES', ''];
        yield 'true spelled out' => ['PGV_SIMPLE_MAIL', 'true'];
        yield 'two for yes' => ['ALLOW_CHANGE_GEDCOM', '2'];
        yield 'a sender name with a line break' => ['PGV_SMTP_FROM_NAME', "Tree\r\nBcc: someone@example.org"];
        yield 'a sender name with an address in it' => ['PGV_SMTP_FROM_NAME', 'Tree <tree@example.org>'];
        yield 'a sender name with a quote' => ['PGV_SMTP_FROM_NAME', 'The "Tree"'];
        yield 'a sender name with a space before it' => ['PGV_SMTP_FROM_NAME', ' Tree'];
        yield 'a sender name that is too long' => ['PGV_SMTP_FROM_NAME', str_repeat('n', 101)];
        yield 'a sender name that is not UTF-8' => ['PGV_SMTP_FROM_NAME', "Tr\xE4d"];
        yield 'maybe for the button that reports a problem' => ['PROBLEM_REPORTS', 'maybe'];
        yield 'a name for the reports with markup' => ['PROBLEM_REPORT_NAME', 'Aunt <b>Example</b>'];
        yield 'a name for the reports with a line break' => ['PROBLEM_REPORT_NAME', "Aunt\nExample"];
        yield 'a name for the reports that is too long' => ['PROBLEM_REPORT_NAME', str_repeat('n', 41)];
        yield 'a picture on another site' => ['PROBLEM_REPORT_PICTURE', 'https://elsewhere.example.com/helper.jpg'];
        yield 'a picture from the start of the site' => ['PROBLEM_REPORT_PICTURE', '/images/helper.jpg'];
        yield 'a picture up and out of the site' => ['PROBLEM_REPORT_PICTURE', '../helper.jpg'];
        yield 'a picture in a hidden folder' => ['PROBLEM_REPORT_PICTURE', 'images/.hidden/helper.jpg'];
        yield 'a picture with something asked of it' => ['PROBLEM_REPORT_PICTURE', 'images/helper.jpg?x=1'];
        yield 'a picture with a quote in its name' => ['PROBLEM_REPORT_PICTURE', 'images/help"er.jpg'];
        yield 'a picture that is a page' => ['PROBLEM_REPORT_PICTURE', 'index.php'];
        yield 'a picture with a path too long' => ['PROBLEM_REPORT_PICTURE', str_repeat('a/', 100) . 'a.png'];
    }

    #[DataProvider('refused')]
    public function testAChoiceTheProgramCannotUseIsRefusedByName(string $name, string $value): void
    {
        try {
            SiteChoices::fromStored([$name => $value]);
            self::fail('The value was accepted.');
        } catch (InvalidSiteChoices $problem) {
            self::assertStringStartsWith($name . ' must be ', $problem->getMessage());
        }
    }

    public function testTheLimitsThemselvesAreAccepted(): void
    {
        self::assertSame(300, SiteChoices::fromStored(['PGV_SESSION_TIME' => '300'])->sessionSeconds);
        self::assertSame(86400, SiteChoices::fromStored(['PGV_SESSION_TIME' => '86400'])->sessionSeconds);
        self::assertSame(str_repeat('ä', 100), SiteChoices::fromStored(['PGV_SMTP_FROM_NAME' => str_repeat('ä', 100)])->senderName);
        self::assertSame(str_repeat('ä', 40), SiteChoices::fromStored(['PROBLEM_REPORT_NAME' => str_repeat('ä', 40)])->problemReportName);
    }

    public function testASiteCanOfferAButtonForReportingAProblemWithANameAndAPicture(): void
    {
        self::assertFalse(SiteChoices::defaults()->problemsAreReported);

        $choices = SiteChoices::fromStored(['PROBLEM_REPORTS' => '1', 'PROBLEM_REPORT_NAME' => 'Aunt Example', 'PROBLEM_REPORT_PICTURE' => 'media/people/helper-2.JPEG.webp']);

        self::assertTrue($choices->problemsAreReported);
        self::assertSame('Aunt Example', $choices->problemReportName);
        self::assertSame('media/people/helper-2.JPEG.webp', $choices->problemReportPicture);
        self::assertSame('Aunt Example', $choices->variables()['PROBLEM_REPORT_NAME']);
    }
}
