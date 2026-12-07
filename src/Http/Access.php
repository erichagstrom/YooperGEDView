<?php

declare(strict_types=1);

namespace YooperGEDView\Http;

/**
 * Who may ask for each page: for every page behind the one door (Routes), the least it needs of whoever asks.
 *
 * This is what each inherited page decides for itself in its first lines today, written down in one place.
 * It is the least any use of the page needs: a page that is marked as deciding the rest looks further at what
 * is asked of it (which action, whose record, which of the tree's settings) and may refuse more.
 */
final readonly class Access
{
    /** Pages whose need is the same whatever is asked of them. */
    private const array NEEDS = [
        'ajax_block.php' => Need::Anyone,
        'ancestry.php' => Need::Anyone,
        'auditlog.php' => Need::SiteAdministrator,
        'autocomplete.php' => Need::Anyone,
        'branches.php' => Need::Anyone,
        'calendar.php' => Need::Anyone,
        'changelog.php' => Need::TreeAdministrator,
        'checks.php' => Need::Editor,
        'compact.php' => Need::Anyone,
        'descendancy.php' => Need::Anyone,
        'edit_changes.php' => Need::Accepter,
        'edit_merge.php' => Need::Accepter,
        'edit_privacy.php' => Need::TreeAdministrator,
        'editconfig_gedcom.php' => Need::TreeAdministrator,
        'editconfig_help.php' => Need::Anyone,
        'editgedcoms.php' => Need::TreeAdministrator,
        'expand_view.php' => Need::Anyone,
        'family.php' => Need::Anyone,
        'familybook.php' => Need::Anyone,
        'famlist.php' => Need::Anyone,
        'fanchart.php' => Need::Anyone,
        'find.php' => Need::Anyone,
        'gedcheck.php' => Need::TreeAdministrator,
        'help_text.php' => Need::Anyone,
        'hourglass.php' => Need::Anyone,
        'hourglass_ajax.php' => Need::Anyone,
        'ical.php' => Need::SignedIn,
        'imageflush.php' => Need::Anyone,
        'imageview.php' => Need::Anyone,
        'indilist.php' => Need::Anyone,
        'individual.php' => Need::Anyone,
        'lifespan.php' => Need::Anyone,
        'login.php' => Need::Anyone,
        'login_register.php' => Need::Anyone,
        'manageservers.php' => Need::TreeAdministrator,
        'medialist.php' => Need::Anyone,
        'mediaviewer.php' => Need::Anyone,
        'note.php' => Need::Anyone,
        'notelist.php' => Need::Anyone,
        'pedigree.php' => Need::Anyone,
        'placelist.php' => Need::Anyone,
        'problem.php' => Need::SignedIn,
        'relationship.php' => Need::Anyone,
        'repo.php' => Need::Anyone,
        'repolist.php' => Need::Anyone,
        'rss.php' => Need::Anyone,
        'search.php' => Need::Anyone,
        'search_advanced.php' => Need::Anyone,
        'search_engine.php' => Need::Anyone,
        'searchhelp.php' => Need::Anyone,
        'siteconfig.php' => Need::SiteAdministrator,
        'source.php' => Need::Anyone,
        'sourcelist.php' => Need::Anyone,
        'statistics.php' => Need::Anyone,
        'statisticsplot.php' => Need::Anyone,
        'timeline.php' => Need::Anyone,
        'treenav.php' => Need::Anyone,
        'twofactor.php' => Need::SignedIn,
        'uploadgedcom.php' => Need::TreeAdministrator,
        'uploadmedia.php' => Need::Editor,
        'useradmin.php' => Need::SiteAdministrator,
    ];

    /**
     * Pages that look further at what is asked of them, with the least any use of them needs. Each keeps its
     * own checks for the rest.
     */
    private const array NEEDS_AT_LEAST = [
        // an editor, who may see the record, in a tree that can be edited
        'addmedia.php' => Need::Editor,
        'edit_interface.php' => Need::Editor,
        'inverselink.php' => Need::Editor,
        // a signed-in user, where the tree lets members change their own record
        'edit_quickupdate.php' => Need::SignedIn,
        // a signed-in user who may change their own account
        'edituser.php' => Need::SignedIn,
        'editnews.php' => Need::SignedIn,
        // a user's own home page, or a tree's for its administrators
        'index_edit.php' => Need::SignedIn,
        // a user who administers any tree, not only the one the request is for
        'export_gedcom.php' => Need::SignedIn,
        // a named file, or a named tree
        'downloadbackup.php' => Need::TreeAdministrator,
        'downloadgedcom.php' => Need::TreeAdministrator,
        'printlog.php' => Need::TreeAdministrator,
        // a site administrator, in a tree that can be edited
        'media.php' => Need::SiteAdministrator,
        // a tree administrator sees more of it, and a signed-in user is sent home
        'admin.php' => Need::TreeAdministrator,
        // by one of the tree's settings: who may use the cart, read a report, see a record's text
        'clippings.php' => Need::Anyone,
        'reportengine.php' => Need::Anyone,
        'gedrecord.php' => Need::Anyone,
        // reading is open; changing the questions is for the tree's administrators
        'faq.php' => Need::Anyone,
        // a user's own page needs a sign-in; the tree's does not
        'index.php' => Need::Anyone,
        // by whose record the picture belongs to
        'mediafirewall.php' => Need::Anyone,
        // a visitor may write to the tree's contacts only; to every user, an administrator
        'message.php' => Need::Anyone,
        // by the module, and whether it is turned on
        'module.php' => Need::Anyone,
        // a signed-in user's choice is kept only when a form sent it
        'themechange.php' => Need::Anyone,
    ];

    /**
     * Where someone who has not what the page needs is sent, for the pages where that is another address.
     * It is where each of these pages sent them itself. The pages that are not here answer in their own
     * words (a line that says access is denied, a status of 403), and go on doing so.
     */
    private const array SENT_TO = [
        'auditlog.php' => 'login.php?url=auditlog.php',
        'changelog.php' => 'login.php?url=admin.php',
        'checks.php' => 'login.php?url=checks.php',
        'edit_changes.php' => 'login.php?url=edit_changes.php',
        'edit_privacy.php' => 'editgedcoms.php',
        'editconfig_gedcom.php' => 'editgedcoms.php',
        'editgedcoms.php' => 'login.php?url=editgedcoms.php',
        'gedcheck.php' => 'login.php?url=gedcheck.php',
        'siteconfig.php' => 'login.php?url=siteconfig.php',
        'twofactor.php' => 'login.php?url=twofactor.php',
        'uploadgedcom.php' => 'login.php?url=uploadgedcom.php',
        'uploadmedia.php' => 'login.php?url=uploadmedia.php',
    ];

    /** Pages that send to the sign-in page and from there back to the very address that was asked for. */
    private const array SENT_TO_SIGN_IN_AND_BACK = ['ical.php'];

    /**
     * Pages that are served on a site with no tree yet: those for adding one, for signing in and for the
     * site's administration. Every other page sends to the list of trees. The page for two-step sign-in is
     * among them because an administrator who must set it up is sent there from every page, the list of trees
     * included: left out, the two sent that administrator back and forth.
     */
    private const array OPEN_WITHOUT_A_TREE = [
        'addmedia.php',
        'admin.php',
        'edit_changes.php',
        'edit_privacy.php',
        'editconfig_gedcom.php',
        'editconfig_help.php',
        'editgedcoms.php',
        'downloadgedcom.php',
        'export_gedcom.php',
        'gedcheck.php',
        'help_text.php',
        'login.php',
        'login_register.php',
        'printlog.php',
        'twofactor.php',
        'uploadgedcom.php',
        'useradmin.php',
    ];

    /** Pages a visitor is served where the tree lets nobody in without a sign-in: the way in, and a word to its contacts. */
    private const array OPEN_BEFORE_SIGN_IN = ['help_text.php', 'login.php', 'login_register.php', 'message.php'];

    /** Pages an administrator is served who must set up two-step sign-in and has not: the page for doing it. */
    private const array OPEN_BEFORE_TWO_STEP = ['twofactor.php'];

    /** Pages that are served when the site cannot reach its database or has no administrator yet. */
    private const array OPEN_WITHOUT_A_DATABASE = ['editconfig_help.php'];

    /**
     * @return Need the least the page needs of whoever asks for it
     *
     * @throws \DomainException when the page is not one of the listed ones: a page with no answer is not served
     */
    public function need(string $page): Need
    {
        return self::NEEDS[$page] ?? self::NEEDS_AT_LEAST[$page] ?? throw new \DomainException('No rule says who may ask for ' . $page);
    }

    /** Whether the page looks further at what is asked of it, and may refuse someone who meets its need. */
    public function decidesTheRest(string $page): bool
    {
        return isset(self::NEEDS_AT_LEAST[$page]);
    }

    /**
     * @param string $query what followed "?" in the address that was asked for
     *
     * @return string|null where someone who has not what the page needs is sent; null when the page tells
     *                     them itself, or looks further at what is asked of it and so decides itself
     */
    public function sentTo(string $page, string $query): ?string
    {
        if (in_array($page, self::SENT_TO_SIGN_IN_AND_BACK, true)) {
            return 'login.php?url=' . urlencode($page . ($query === '' ? '' : '?' . $query));
        }

        return self::SENT_TO[$page] ?? null;
    }

    /** Whether the page is served on a site with no tree yet. */
    public function opensWithoutATree(string $page): bool
    {
        return in_array($page, self::OPEN_WITHOUT_A_TREE, true);
    }

    /** Whether a visitor is served the page where the tree lets nobody in without a sign-in. */
    public function opensBeforeSignIn(string $page): bool
    {
        return in_array($page, self::OPEN_BEFORE_SIGN_IN, true);
    }

    /** Whether an administrator who has yet to set up the two-step sign-in the site asks of them is served the page. */
    public function opensBeforeTwoStep(string $page): bool
    {
        return in_array($page, self::OPEN_BEFORE_TWO_STEP, true);
    }

    /** Whether the page is served when the site cannot reach its database or has no administrator yet. */
    public function opensWithoutADatabase(string $page): bool
    {
        return in_array($page, self::OPEN_WITHOUT_A_DATABASE, true);
    }

    /**
     * @return list<string> every page one of the four lists above names
     */
    public function pagesNamedAsOpen(): array
    {
        $pages = array_unique(array_merge(self::OPEN_WITHOUT_A_TREE, self::OPEN_BEFORE_SIGN_IN, self::OPEN_BEFORE_TWO_STEP, self::OPEN_WITHOUT_A_DATABASE));
        sort($pages);

        return $pages;
    }

    /**
     * @return list<string> every page there is a rule for
     */
    public function pages(): array
    {
        $pages = array_merge(array_keys(self::NEEDS), array_keys(self::NEEDS_AT_LEAST));
        sort($pages);

        return $pages;
    }
}
