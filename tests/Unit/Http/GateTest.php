<?php

declare(strict_types=1);

namespace YooperGEDView\Tests\Http;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YooperGEDView\Http\Access;
use YooperGEDView\Http\Asker;
use YooperGEDView\Http\Gate;
use YooperGEDView\Http\Need;
use YooperGEDView\Http\Routes;

#[CoversClass(Gate::class)]
#[CoversClass(Asker::class)]
#[CoversClass(Access::class)]
final class GateTest extends TestCase
{
    /**
     * @return array<string, Asker>
     */
    private static function askers(): array
    {
        return [
            'visitor' => new Asker(false, false, false, false, false),
            'member' => new Asker(true, false, false, false, false),
            'editor' => new Asker(true, true, false, false, false),
            'accepter' => new Asker(true, true, true, false, false),
            'tree administrator' => new Asker(true, true, true, true, false),
            'site administrator' => new Asker(true, true, true, true, true),
        ];
    }

    /**
     * @return iterable<string, array{string, Need, bool}>
     */
    public static function whoMeetsWhat(): iterable
    {
        $meets = [
            'visitor' => [Need::Anyone],
            'member' => [Need::Anyone, Need::SignedIn],
            'editor' => [Need::Anyone, Need::SignedIn, Need::Editor],
            'accepter' => [Need::Anyone, Need::SignedIn, Need::Editor, Need::Accepter],
            'tree administrator' => [Need::Anyone, Need::SignedIn, Need::Editor, Need::Accepter, Need::TreeAdministrator],
            'site administrator' => Need::cases(),
        ];
        foreach ($meets as $who => $needs) {
            foreach (Need::cases() as $need) {
                yield $who . ' and ' . $need->name => [$who, $need, in_array($need, $needs, true)];
            }
        }
    }

    #[DataProvider('whoMeetsWhat')]
    public function testEachKindOfUserMeetsTheirOwnNeedAndTheOnesBelow(string $who, Need $need, bool $meets): void
    {
        self::assertSame($meets, self::askers()[$who]->meets($need));
    }

    public function testWhatAUserMayDoCountsOnlyOnceTheyHaveSignedIn(): void
    {
        $notSignedIn = new Asker(false, true, true, true, true);

        self::assertTrue($notSignedIn->meets(Need::Anyone));
        self::assertFalse($notSignedIn->meets(Need::SignedIn));
        self::assertFalse($notSignedIn->meets(Need::SiteAdministrator));
    }

    public function testASiteAdministratorIsAnEditorWithoutBeingNamedOne(): void
    {
        $administrator = new Asker(true, false, false, false, true);

        self::assertTrue($administrator->meets(Need::Editor));
        self::assertTrue($administrator->meets(Need::TreeAdministrator));
    }

    public function testNobodyWhoHasWhatAPageNeedsIsSentAwayFromIt(): void
    {
        $gate = new Gate(new Access());
        $administrator = self::askers()['site administrator'];

        foreach (Routes::PAGES as $page) {
            self::assertNull($gate->sendsAway($page, $administrator, 'action=today'), $page);
        }
    }

    public function testAVisitorIsSentAwayFromNoPageThatIsOpenToAnyone(): void
    {
        $access = new Access();
        $gate = new Gate($access);

        foreach (Routes::PAGES as $page) {
            if ($access->need($page) === Need::Anyone) {
                self::assertNull($gate->sendsAway($page, self::askers()['visitor'], ''), $page);
            }
        }
    }

    /**
     * @return iterable<string, array{string, string, string, string|null}>
     */
    public static function whoIsSentWhere(): iterable
    {
        yield 'the audit page, a tree administrator' => ['auditlog.php', 'tree administrator', '', 'login.php?url=auditlog.php'];
        yield 'the site choices, a member' => ['siteconfig.php', 'member', '', 'login.php?url=siteconfig.php'];
        yield 'the change log names the administration page' => ['changelog.php', 'accepter', '', 'login.php?url=admin.php'];
        yield 'the checks, a visitor' => ['checks.php', 'visitor', '', 'login.php?url=checks.php'];
        yield 'the checks, a member' => ['checks.php', 'member', 'ged=sample.ged', 'login.php?url=checks.php'];
        yield 'the checks, an editor' => ['checks.php', 'editor', '', null];
        yield 'the pending edits, an editor' => ['edit_changes.php', 'editor', '', 'login.php?url=edit_changes.php'];
        yield 'the pending edits, an accepter' => ['edit_changes.php', 'accepter', '', null];
        yield 'the privacy settings, an accepter' => ['edit_privacy.php', 'accepter', '', 'editgedcoms.php'];
        yield 'the tree settings, a member' => ['editconfig_gedcom.php', 'member', '', 'editgedcoms.php'];
        yield 'the trees, an accepter' => ['editgedcoms.php', 'accepter', '', 'login.php?url=editgedcoms.php'];
        yield 'the trees, a tree administrator' => ['editgedcoms.php', 'tree administrator', '', null];
        yield 'the tree check, an editor' => ['gedcheck.php', 'editor', '', 'login.php?url=gedcheck.php'];
        yield 'the two-step page, a visitor' => ['twofactor.php', 'visitor', '', 'login.php?url=twofactor.php'];
        yield 'the two-step page, a member' => ['twofactor.php', 'member', '', null];
        yield 'a tree upload, an editor' => ['uploadgedcom.php', 'editor', '', 'login.php?url=uploadgedcom.php'];
        yield 'a picture upload, a member' => ['uploadmedia.php', 'member', '', 'login.php?url=uploadmedia.php'];
        yield 'the calendar file, a visitor, comes back to what was asked' => ['ical.php', 'visitor', 'action=today&ged=sample.ged', 'login.php?url=ical.php%3Faction%3Dtoday%26ged%3Dsample.ged'];
        yield 'the calendar file with nothing asked' => ['ical.php', 'visitor', '', 'login.php?url=ical.php'];
        yield 'the calendar file, a member' => ['ical.php', 'member', 'action=today', null];
    }

    #[DataProvider('whoIsSentWhere')]
    public function testSomeoneWithoutWhatAPageNeedsIsSentWhereThePageSentThem(string $page, string $who, string $query, ?string $to): void
    {
        self::assertSame($to, (new Gate(new Access()))->sendsAway($page, self::askers()[$who], $query));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pagesThatAnswerThemselves(): iterable
    {
        foreach (['edit_merge.php', 'manageservers.php', 'problem.php', 'useradmin.php', 'edit_interface.php', 'media.php', 'admin.php', 'downloadbackup.php', 'edituser.php'] as $page) {
            yield $page => [$page];
        }
    }

    #[DataProvider('pagesThatAnswerThemselves')]
    public function testAPageThatTellsThemItselfOrDecidesTheRestIsLeftToAnswer(string $page): void
    {
        self::assertNull((new Gate(new Access()))->sendsAway($page, self::askers()['visitor'], ''));
    }

    public function testAPageWithNoRuleIsAnErrorForAVisitorAndAnAdministratorAlike(): void
    {
        $gate = new Gate(new Access());

        foreach (self::askers() as $asker) {
            try {
                $gate->sendsAway('functions.php', $asker, '');
                self::fail('A page with no rule was let through');
            } catch (\DomainException $noRule) {
                self::assertStringContainsString('functions.php', $noRule->getMessage());
            }
        }
    }

    public function testOnlyAPageWithOneNeedWhateverIsAskedOfItSendsAway(): void
    {
        $access = new Access();

        foreach (Routes::PAGES as $page) {
            if ($access->decidesTheRest($page) || $access->need($page) === Need::Anyone) {
                self::assertNull($access->sentTo($page, ''), $page);
            }
        }
    }
}
