<?php

declare(strict_types=1);

// The differences between what PhpGedView 4.3.0 shows and what this program shows on the same data that are
// meant, each with its reason. tests/reference/compare.php fails on any difference not listed here, and on any
// entry here that no longer matches anything.
//
// side: "old" for a line only PhpGedView shows, "new" for one only this program shows.
// line: a pattern the line must match. page (optional): a pattern the page's address must match.

return [
    // Meant changes of this program.
    ['side' => 'new', 'page' => '~^login\.php~', 'line' => '~^(Account Information|Lost your password\?|Request new password)$~',
        'why' => 'The lost-password link is shown also when visitors may not ask for an account; on a moved site it is how users set a password.'],
    ['side' => 'old', 'page' => '~^login\.php~', 'line' => '~you can apply for one by clicking on the appropriate link below\.$|^After verifying your application, the site administrator will activate your account\.~',
        'why' => 'The test sites do not let visitors ask for an account, and PhpGedView tells them all the same to apply with a link that is not there.'],
    ['side' => 'new', 'page' => '~^login\.php~', 'line' => '~you can ask for a new one with the link below\.$|^If you don\'t have a user account, please ask the site administrator for one\.$~',
        'why' => 'The other half of the same: what this program says there instead.'],
    ['side' => 'old', 'page' => '~^admin\.php~', 'line' => '~^(PHP information|Configuration help|Configuration|Cleanup Index directory|User Information Migration tool|Backup)$~',
        'why' => 'Pages that showed the server\'s settings, or changed and copied files on the server from the browser, were removed.'],
    ['side' => 'old', 'page' => '~^admin\.php~', 'line' => '~^(Configure supported languages|You have not configured the languages your site will support\.|PhpGedView will use its default actions\.|Add files and settings for a new language|Translator tools)$~',
        'why' => 'English is the only language; the pages for managing languages were removed.'],
    ['side' => 'old', 'page' => '~^useradmin\.php~', 'line' => '~^Delete$~',
        'why' => 'In the list of users, deleting one was a link. It is a form sent by POST now, and its button reads the same.'],
    ['side' => 'new', 'page' => '~^useradmin\.php~', 'line' => '~^\[Delete\]$~',
        'why' => 'The same: the button of that form.'],
    ['side' => 'old', 'page' => '~^edit_changes\.php~', 'line' => '~^(Accept|Undo|sample\.ged - (Accept|Undo) all changes)$~',
        'why' => 'In the list of pending edits, accepting one or all and taking one or all back were links. Each is a form sent by POST now, and its button reads the same.'],
    ['side' => 'new', 'page' => '~^edit_changes\.php~', 'line' => '~^\[(Accept|Undo|sample\.ged - (Accept|Undo) all changes)\]$~',
        'why' => 'The same: the buttons of those forms.'],
    ['side' => 'old', 'page' => '~^useradmin\.php~', 'line' => '~^(German|1|3)$~',
        'why' => 'The reference site has one user who chose German, and three with English. The move sets that user to English, so the list shows no German and one count fewer.'],
    ['side' => 'new', 'page' => '~^useradmin\.php~', 'line' => '~^(English|4)$~',
        'why' => 'The other half of the same: all four users now have English.'],
    ['side' => 'old', 'page' => '~^statistics\.php~', 'line' => '~^(Individual distribution chart|Highest population|Lowest population|Nobody at all)$~',
        'why' => 'The map of where people lived was drawn by sending the tree\'s numbers to Google; that was removed.'],

    ['side' => 'old', 'page' => '~^(editgedcoms|edit_privacy)\.php~', 'line' => '~^(Privacy file|\(?\x{200E}?\./index/sample\.ged_(priv|conf)\.php\)?)$~u',
        'why' => 'A tree\'s settings and privacy settings are no longer PHP files in the index folder that the settings pages write and every page runs.'],
    ['side' => 'new', 'page' => '~^editgedcoms\.php~', 'line' => '~^(Privacy settings|Kept in the database)$~',
        'why' => 'The other half of the same: the list of trees says where the settings are now.'],

    ['side' => 'old', 'page' => '~^manageservers\.php~', 'line' => '~^(Remote Servers|Add new site|Title:|Site URL/IP|Example: http://www\.remotesite\.com/phpGedView/genservice\.php\?wsdl|Database ID:|Username|Password|\[Add\])$~',
        'why' => 'Linking to people on other PhpGedView sites was removed, and with it the form for adding such a site.'],

    ['side' => 'old', 'page' => '~^editconfig_gedcom\.php~', 'line' => '~^(Yes|No|Use Media Firewall|Protect Thumbnails of Protected Images)$~',
        'why' => 'Whether media goes through the access check, and whether uploads and their thumbnails are kept in the protected folder, are no longer choices: both always are. The two rows, each with a Yes and a No, are gone from the form.'],
    ['side' => 'new', 'page' => '~^media\.php~', 'line' => '~^\[Move to (standard|protected)\]$~',
        'why' => 'The other half of the same: with the protected folder always in use, the media page offers to move a folder\'s files into it or out of it. PhpGedView shows these links when its media firewall is switched on.'],

    ['side' => 'new', 'page' => '~^checks\.php~', 'line' => '~~',
        'why' => 'The page that lists what in the tree looks like a mistake is new.'],
    ['side' => 'old', 'page' => '~^checks\.php~', 'line' => '~~',
        'why' => 'The same: PhpGedView has no such page, and its web server says so.'],
    ['side' => 'new', 'line' => '~^Check the tree$~',
        'why' => 'The menu of a signed-in user who can edit leads to that page.'],
    ['side' => 'new', 'page' => '~^twofactor\.php~', 'line' => '~~',
        'why' => 'The page on which a user turns one-time codes at sign-in on and off is new.'],
    ['side' => 'old', 'page' => '~^twofactor\.php~', 'line' => '~~',
        'why' => 'The same: PhpGedView has no such page, and its web server says so.'],
    ['side' => 'new', 'page' => '~^edituser\.php~', 'line' => '~^Two-step sign-in( is off for your account\. Two-step sign-in)?$~',
        'why' => 'The account page says whether the user signs in with one-time codes, and leads to the page for it.'],
    ['side' => 'new', 'page' => '~^auditlog\.php~', 'line' => '~~',
        'why' => 'The page on which administrators read what was done to the site, and who signed in, is new.'],
    ['side' => 'old', 'page' => '~^auditlog\.php~', 'line' => '~~',
        'why' => 'The same: PhpGedView has no such page, and its web server says so.'],
    ['side' => 'new', 'page' => '~^admin\.php~', 'line' => '~^What administrators did, and who signed in$~',
        'why' => 'The same: the link to that page in the administration menu.'],

    ['side' => 'new', 'page' => '~^siteconfig\.php~', 'line' => '~~',
        'why' => 'The page on which administrators set the choices for the whole site is new. PhpGedView set them on editconfig.php, which rewrote config.php; that page is gone.'],
    ['side' => 'old', 'page' => '~^siteconfig\.php~', 'line' => '~~',
        'why' => 'The same: PhpGedView has no such page, and its web server says so.'],
    ['side' => 'new', 'page' => '~^admin\.php~', 'line' => '~^Choices for the whole site$~',
        'why' => 'The same: the link to that page in the administration menu.'],

    // The old release fails on these pages and shows its own error text; this program does not.
    ['side' => 'old', 'page' => '~^medialist\.php\?action=filter$~', 'line' => '~usort\(\)|^\d Error occurred on|^\d called from line~',
        'why' => 'PhpGedView sorts a list it never made when no media matches.'],
    ['side' => 'old', 'page' => '~^individual\.php\?action=ajax&pid=I1&tab=(10)?$~', 'line' => '~Undefined offset|^\d Error occurred on|^\d called from line|Call to undefined method~',
        'why' => 'PhpGedView fails when asked for a tab that does not exist.'],
    ['side' => 'new', 'page' => '~^individual\.php\?action=ajax&pid=I1&tab=10$~', 'line' => '~^No tab found$~',
        'why' => 'What this program says instead of failing.'],

    ['side' => 'old', 'page' => '~^individual\.php\?action=ajax&pid=I\d+&tab=0$~', 'line' => '~Undefined offset|^\d Error occurred on|^\d called from line~',
        'why' => 'PhpGedView counts tabs from one and looks for the one before the first; the rest of the page is the same.'],
    ['side' => 'old', 'page' => '~^medialist\.php\?action=filter&search=yes&folder=ALL&max=all~', 'line' => '~Division by zero|^\d Error occurred on|^Page 1 of 0$~',
        'why' => 'PhpGedView divides by a page size that is not a number, and then lists nothing.'],
    ['side' => 'new', 'page' => '~^medialist\.php\?action=filter&search=yes&folder=ALL&max=all~', 'line' => '~^(Page 1 of 1|A photograph whose file is missing \(M1\)|media/not-there\.jpg|File not found\. media/not-there\.jpg|View Person -- Björn Åkerström \(I11\))$~',
        'why' => 'The same: this program takes "all" to mean every object on one page, and lists the one there is.'],
    ['side' => 'old', 'page' => '~^individual\.php\?action=ajax&pid=I\d+&tab=5$~', 'line' => '~^Link remote person$~',
        'why' => 'Linking to people on other PhpGedView sites was removed.'],

    // The two test sites, not the two programs.
    ['side' => 'new', 'line' => '~^Circle Diagram$~',
        'why' => 'The reference site\'s picture library has no FreeType, which cannot be added to that old image; PhpGedView then leaves the circle diagram out of its menus.'],
    ['side' => 'old', 'page' => '~^fanchart\.php~', 'line' => '~^PHP server misconfiguration: FreeType library required~',
        'why' => 'The same: PhpGedView says so on the page itself, and shows nothing else.'],
    ['side' => 'new', 'page' => '~^fanchart\.php~', 'line' => '~~',
        'why' => 'The same: this program shows the diagram, with its menus and the people in it.'],
    ['side' => 'new', 'page' => '~^admin\.php~', 'line' => '~^Your config\.php file is still writable\.~',
        'why' => 'The moved site runs from a throw-away copy that the test may write to; the reference site\'s files belong to root.'],
    // From its first release the program goes by its own name, number and address (decision 156).
    ['side' => 'old', 'page' => '~^search_engine\.php~', 'line' => '~^PhpGedView automatically provides search engines with smaller data files~',
        'why' => 'The page a search engine is sent to names the program, and the program has another name.'],
    ['side' => 'new', 'page' => '~^search_engine\.php~', 'line' => '~^YooperGEDView automatically provides search engines with smaller data files~',
        'why' => 'The other half of the same.'],
    ['side' => 'old', 'page' => '~^admin\.php~', 'line' => '~^(PhpGedView 4\.3\.0|Version 4\.3\.0 changes)$~',
        'why' => 'The name and the number the administration page gives the program.'],
    ['side' => 'new', 'page' => '~^admin\.php~', 'line' => '~^(YooperGEDView 5\.0\.0 alpha\.\d+|Changes up to PhpGedView 4\.3\.0)$~',
        'why' => 'The other half of the same: this program\'s name and number, and a link to PhpGedView\'s list of changes that says whose list it is.'],
    ['side' => 'old', 'page' => '~^rss\.php~', 'line' => '~^FeedCreator 1\.8\.0-dev \(http://www\.phpgedview\.net\)$~',
        'why' => 'The news feed names the address of the program that made it.'],
    ['side' => 'new', 'page' => '~^rss\.php~', 'line' => '~^FeedCreator 1\.8\.0-dev \(https://github\.com/erichagstrom/YooperGEDView\)$~',
        'why' => 'The other half of the same: this program\'s address.'],
    ['side' => 'old', 'page' => '~^ical\.php~', 'line' => '~^(PRODID:-//PhpGedView//4\.3\.0//EN|X-WR-CALNAME:PhpGedView|CATEGORIES:PhpGedView Events)$~',
        'why' => 'A calendar entry names the program that made it, three times.'],
    ['side' => 'new', 'page' => '~^ical\.php~', 'line' => '~^(PRODID:-//YooperGEDView//5\.0\.0//EN|X-WR-CALNAME:YooperGEDView|CATEGORIES:YooperGEDView Events)$~',
        'why' => 'The other half of the same: this program\'s name and number.'],
    // The English texts name the program as YooperGEDView (decision 158).
    ['side' => 'old', 'page' => '~^index\.php~', 'line' => '~^Your MyGedView page allows you .* collaborate with other PhpGedView users\.$~',
        'why' => 'The welcome text names the program.'],
    ['side' => 'new', 'page' => '~^index\.php~', 'line' => '~^Your MyGedView page allows you .* collaborate with other YooperGEDView users\.$~',
        'why' => 'The other half of the same: this program\'s name.'],
    ['side' => 'old', 'page' => '~^(edituser|useradmin|editconfig_gedcom)\.php~', 'line' => '~^PhpGedView (internal messaging|reply address|will use its default actions\.)$~',
        'why' => 'The choices of how messages are sent, and the tree settings, name the program.'],
    ['side' => 'new', 'page' => '~^(edituser|useradmin|editconfig_gedcom)\.php~', 'line' => '~^YooperGEDView (internal messaging|reply address|will use its default actions\.)$~',
        'why' => 'The other half of the same: this program\'s name.'],
    ['side' => 'old', 'page' => '~^rss\.php~', 'line' => '~^<!\[CDATA\[The genealogy information on this website is powered by PhpGedView\. ~',
        'why' => 'The default news text, which the feed carries, names the program.'],
    ['side' => 'new', 'page' => '~^rss\.php~', 'line' => '~^<!\[CDATA\[The genealogy information on this website is powered by YooperGEDView\. ~',
        'why' => 'The other half of the same: this program\'s name.'],
    // Place names from an outside service: the setting says what it does, and has a field more (decision 164).
    ['side' => 'old', 'page' => '~^editconfig_gedcom\.php~', 'line' => '~^(Use Geocode database|Geocode Server API key)$~',
        'why' => 'PhpGedView\'s names for the two settings of the place-name lookup.'],
    ['side' => 'new', 'page' => '~^editconfig_gedcom\.php~', 'line' => '~^(Suggest place names from an outside service|GeoNames account name|Google Geocoding API key)$~',
        'why' => 'The other half of the same: the names say what is asked of whom, and GeoNames is asked under an account name of the owner\'s, which is a field of its own.'],
];
