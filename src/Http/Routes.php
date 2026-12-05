<?php

declare(strict_types=1);

namespace YooperGEDView\Http;

/**
 * Which page an address leads to. Every request for a page comes in by one door (app/front.php), and this is
 * the list of what is behind it: a page that is not listed here cannot be asked for, whatever files lie in
 * the program's folder.
 *
 * Today each page is still a script of the inherited code, named as its address is. The list is where they
 * are replaced one at a time.
 */
final readonly class Routes
{
    /** The front controller itself, as the web server names it once it has sent a request there. */
    public const string FRONT = 'front.php';

    /** The scripts that are pages. Files of the program that are only ever included are not among them. */
    public const array PAGES = [
        'addmedia.php',
        'admin.php',
        'ajax_block.php',
        'ancestry.php',
        'auditlog.php',
        'autocomplete.php',
        'branches.php',
        'calendar.php',
        'changelog.php',
        'checklang.php',
        'checks.php',
        'clippings.php',
        'compact.php',
        'descendancy.php',
        'downloadbackup.php',
        'downloadgedcom.php',
        'edit_changes.php',
        'edit_interface.php',
        'edit_merge.php',
        'edit_privacy.php',
        'edit_quickupdate.php',
        'editconfig_gedcom.php',
        'editconfig_help.php',
        'editgedcoms.php',
        'editnews.php',
        'edituser.php',
        'expand_view.php',
        'export_gedcom.php',
        'family.php',
        'familybook.php',
        'famlist.php',
        'fanchart.php',
        'faq.php',
        'find.php',
        'gedcheck.php',
        'gedrecord.php',
        'help_text.php',
        'hourglass.php',
        'hourglass_ajax.php',
        'ical.php',
        'imageflush.php',
        'imageview.php',
        'index.php',
        'index_edit.php',
        'indilist.php',
        'individual.php',
        'inverselink.php',
        'lifespan.php',
        'login.php',
        'login_register.php',
        'manageservers.php',
        'media.php',
        'mediafirewall.php',
        'medialist.php',
        'mediaviewer.php',
        'message.php',
        'module.php',
        'note.php',
        'notelist.php',
        'pedigree.php',
        'placelist.php',
        'printlog.php',
        'problem.php',
        'relationship.php',
        'repo.php',
        'repolist.php',
        'reportengine.php',
        'rss.php',
        'search.php',
        'search_advanced.php',
        'search_engine.php',
        'searchhelp.php',
        'siteconfig.php',
        'source.php',
        'sourcelist.php',
        'statistics.php',
        'statisticsplot.php',
        'themechange.php',
        'timeline.php',
        'treenav.php',
        'twofactor.php',
        'uploadgedcom.php',
        'uploadmedia.php',
        'useradmin.php',
    ];

    private const string MEDIA = 'mediafirewall.php';

    /**
     * @param string $requestUri what was asked for, as the web server passes it on: a path, and perhaps "?" and more
     * @param string $scriptName  the running script as the web server names it; when that is the front
     *                            controller, the folder it is in is where the site lives
     *
     * @return array{page: string, scriptName: string}|null the script to run and the name the inherited code
     *                                                      is to know it by; null when there is no such page
     */
    public function resolve(string $requestUri, string $scriptName): ?array
    {
        $path = parse_url($requestUri, PHP_URL_PATH);
        if (!is_string($path) || !str_starts_with($path, '/')) {
            return null;
        }
        $folder = basename($scriptName) === self::FRONT ? rtrim(str_replace('\\', '/', dirname($scriptName)), '/') : '';
        if ($folder !== '' && !str_starts_with($path, $folder . '/')) {
            return null;
        }
        $asked = substr($path, strlen($folder) + 1);
        if ($asked === '') {
            return ['page' => 'index.php', 'scriptName' => $folder . '/index.php'];
        }
        // Nothing under media/ is a file to hand out: the program checks who is asking. It is told the
        // address that was asked for, and finds the file from that.
        if (str_starts_with($asked, 'media/')) {
            return ['page' => self::MEDIA, 'scriptName' => $path];
        }
        if (in_array($asked, self::PAGES, true)) {
            return ['page' => $asked, 'scriptName' => $path];
        }

        return null;
    }
}
