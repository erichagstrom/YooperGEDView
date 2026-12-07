<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Http;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Http\Access;
use YooperGEDView\Http\Need;
use YooperGEDView\Http\Routes;

#[CoversClass(Access::class)]
#[CoversClass(Need::class)]
final class AccessTest extends TestCase
{
    public function testEveryPageBehindTheDoorHasARuleAndNoRuleIsForAPageThatIsNotThere(): void
    {
        $listed = Routes::PAGES;
        sort($listed);

        self::assertSame($listed, (new Access())->pages());
    }

    public function testNoPageHasTwoRules(): void
    {
        $pages = (new Access())->pages();

        self::assertSame(array_values(array_unique($pages)), $pages);
    }

    public function testAPageWithNoRuleIsAnErrorAndNotAnOpenPage(): void
    {
        $this->expectException(\DomainException::class);

        (new Access())->need('functions.php');
    }

    public function testThePagesForTheWholeSiteNeedItsAdministrator(): void
    {
        $access = new Access();

        foreach (['auditlog.php', 'siteconfig.php', 'useradmin.php', 'media.php'] as $page) {
            self::assertSame(Need::SiteAdministrator, $access->need($page), $page);
        }
    }

    public function testSigningInIsOpenToSomeoneWhoMayDoNothingElse(): void
    {
        $access = new Access();

        foreach (['login.php', 'login_register.php', 'help_text.php'] as $page) {
            self::assertSame(Need::Anyone, $access->need($page), $page);
            self::assertFalse($access->decidesTheRest($page), $page);
        }
        self::assertSame(Need::SignedIn, $access->need('twofactor.php'));
    }

    public function testAPageThatLooksAtWhatIsAskedOfItSaysSo(): void
    {
        $access = new Access();

        self::assertTrue($access->decidesTheRest('edit_interface.php'));
        self::assertSame(Need::Editor, $access->need('edit_interface.php'));
        self::assertFalse($access->decidesTheRest('checks.php'));
        self::assertSame(Need::Editor, $access->need('checks.php'));
        self::assertFalse($access->decidesTheRest('functions.php'));
    }

    public function testEachNeedIncludesTheOnesBeforeIt(): void
    {
        self::assertTrue(Need::SiteAdministrator->covers(Need::TreeAdministrator));
        self::assertTrue(Need::TreeAdministrator->covers(Need::Accepter));
        self::assertTrue(Need::Accepter->covers(Need::Editor));
        self::assertTrue(Need::Editor->covers(Need::SignedIn));
        self::assertTrue(Need::SignedIn->covers(Need::Anyone));
        self::assertTrue(Need::Editor->covers(Need::Editor));
        self::assertFalse(Need::Editor->covers(Need::Accepter));
        self::assertFalse(Need::Anyone->covers(Need::SignedIn));
    }
}
