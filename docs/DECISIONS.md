# Decisions log

Choices made while working, newest phase last, so they can be reviewed and reversed. Each entry: what was decided,
why, and what the alternative was.

## Phase 1: run on PHP 8.3

1. **Tests run on SQLite with PHP's built-in server.** Why: no Docker or database server needed, so the same test
   runs on a laptop and in CI in seconds. Alternative: MariaDB in a container, closer to real sites; still wanted
   for the reference site.
2. **The test site is set up through the program's own pages** (`tests/provision.php` fills in the "Add GEDCOM"
   forms). Why: it exercises the real import code. The administrator is inserted straight into the database
   because the web installer is due to be removed.
3. **SQLite and PostgreSQL table creation fixed.** Upstream added MySQL's `ENGINE=MyISAM` to every `CREATE TABLE`
   for these two databases, so neither could install. Alternative: declare both unsupported.
4. **`null` passed to string functions is fixed with a cast at the call** (`strlen((string)$x)`). Why: it keeps
   the PHP 5 behaviour exactly and keeps the change to one line. Only places reached by the tests are fixed so
   far; more will appear as test coverage grows.
5. **Old classes are marked `#[AllowDynamicProperties]`** (20 base classes; subclasses inherit it). Why: the old
   code creates properties on the fly in many places; declaring each one is work that disappears when the class
   is rewritten. Alternative: declare every property now.
6. **Optional parameters before required ones lose their default** (57 signatures, mostly the home-page blocks).
   PHP already treated them as required, so behaviour is unchanged.
7. **Session cookie lifetime is `0`.** Upstream passed a formatted date string, which PHP 5 read as 0 (cookie ends
   with the browser session) and PHP 8 rejects. Proper cookie settings come in Phase 2.
8. **Visitor check in the privacy code compares user ids, not `'' == 0`.** PHP 8 changed that comparison from true
   to false, which sent every signed-out visitor down the "export in progress" path with empty access levels.
   Fixed in the five places it occurs; the smoke test now checks what a visitor can and cannot see.

9. **Dead PHP 5 start-up code removed** (magic quotes, the `register_globals` guard). It sat inside an
   "if PHP is older than 6" block and never ran. The minimum PHP version is now 8.3.
10. **`utf8_encode` / `utf8_decode` replaced by `mb_convert_encoding`** with the same two character sets; they are
    deprecated since PHP 8.2.
11. **SOAP web service, PEAR and the Drupal / Mambo / PostNuke bridges removed** (about 14,000 lines). The SOAP
    library does not parse on PHP 8 and has no maintained successor with the same interface.
12. **Remote-site links removed with it, in two stages.** They fetched records from other PhpGedView sites over
    SOAP. Now: the pages for creating links are gone and `ServiceClient::getInstance()` always answers "no such
    site", which every caller already handled. Later: the callers themselves go when records are rewritten in
    Phase 3. The `pgv_remotelinks` table and existing `RFN` data are left untouched. Alternative: cut out all
    callers now, which touches the core record-loading code before there are tests around it.
13. **"Manage sites" page keeps only IP banning and search-engine lists.**

14. **PclZip replaced by PHP's `ZipArchive`** in the four places that made or read zip files. PclZip fails on
    PHP 8. Zipped exports are checked by the smoke test; the admin backup and zipped GEDCOM upload are converted
    but not yet covered by a test.
15. **TCPDF 6 and PHPMailer 6 come from Composer.** The bundled TCPDF 4.8 does not parse on PHP 8. The program
    loads `vendor/autoload.php` (one folder above `app/`, outside the web root) only where mail or PDF is needed,
    and says so plainly if it is missing. PDF output is tested for the individual report only; sending mail is
    not tested at all.
16. **PHP 4 style constructors renamed to `__construct`** (33 classes, mostly the report engine and feeds). PHP 8
    no longer runs them when an object is created.
17. **The program's error handler honours `@` again.** In PHP 8 a suppressed error no longer shows up as
    `error_reporting() == 0`, so suppressed warnings were being printed into pages and PDFs.
18. **Error reporting is `E_ALL`, and the program no longer forces errors onto the page.** Upstream tried to
    switch reporting off entirely and display on; on PHP 8 the first half silently did nothing. Now the server's
    `display_errors` / `log_errors` settings decide. The container image logs and does not display.
19. **A report condition that is not valid PHP counts as false.** These conditions are run with `eval`; PHP 7+
    throws where PHP 5 returned false. The `eval` itself is removed in Phase 2.
20. **Container image:** official `php:8.3-apache`, libraries installed by a Composer build stage, code owned by
    root, `index/` and `includes/` not served, uploads not executable, web installer and bulk account import
    blocked, database settings from the environment. Not yet pinned by digest.
21. **Test data and tools are public-safe:** an invented family, a throw-away administrator, nothing from any
    real site.

## Phase 2: security core

22. **New code lives in `src/` and is loaded by Composer's autoloader on every request.** `includes/session.php`
    loads `vendor/autoload.php` and stops with a plain message if it is missing, so `composer install` is now
    needed to run the program at all, not only for mail and PDF. Unit tests use PHPUnit (`composer test`).
23. **Passwords are Argon2id hashes; nothing else is accepted** (`YooperGEDView\Security\PasswordHasher`). A hash
    in any other format (PhpGedView's MD5-crypt, bcrypt, plain text) never matches, so every account carried over
    from PhpGedView needs a new password. Why not convert on next sign-in: that keeps the weak hashes usable for
    as long as their owners stay away. Alternative: accept old hashes once and upgrade them.
24. **A sign-in attempt costs the same whether or not the user exists.** A password is hashed even when there is
    no such account, so answer times do not reveal which user names are real.
25. **The salt taken from the session id is gone** (`PGV_SALT`). Each hash has its own random salt. The
    registration code that was derived from that salt, and the password made up for "lost password", now come
    from the system's random source instead of `rand()`.
26. **Session cookie: HttpOnly, SameSite=Lax, and Secure when the site is reached over HTTPS**
    (`YooperGEDView\Security\SessionPolicy`). Lax rather than Strict so that links in mail still arrive signed in.
27. **Only session ids the site issued are accepted, and only from the cookie** (strict mode on, ids in the
    address off). The path that let a caller name its own session id is removed. Search engines keep one fixed
    session id each, as before, so they do not create a session per request; such a session can no longer carry
    a signed-in user. Upstream meant to prevent that but did it before the session was loaded, so it had no
    effect.
28. **Signing in gives a new session id and deletes the old session; signing out empties it.**
29. **A signed-in session unused for the session time (`$PGV_SESSION_TIME`, 2 hours by default) is signed out.**
    Upstream only marked such users as "not logged in" in a list; the session itself carried on.

30. **Failed sign-ins are limited per user name and per address** (`YooperGEDView\Security\SignInThrottle`): 10
    failures for one user name, or 50 from one address, within 15 minutes, and further attempts are refused
    without looking at the password. A successful sign-in clears that user name's count. Why per user name as
    well as per address: an attacker with many addresses is otherwise unlimited. The cost: anyone can lock a
    known user name out by guessing. So the lock is short, and refused attempts are not counted, which means
    it ends 15 minutes after the tenth failure however long the guessing goes on. Alternative: lock until an
    administrator steps in, which turns guessing into a way to shut people out for good.
31. **Every sign-in attempt is recorded in a new table, `pgv_sign_in_attempt`** (schema version 15): the user
    name as typed, the address, the time and the result. It is the audit log of sign-ins and what the limit
    counts. Records older than 90 days are deleted. The user name is stored even when no such user exists, so
    the table can hold whatever people type into that field, including a password typed there by mistake.
32. **The address is the one the web server reports.** Behind a reverse proxy that is the proxy's address for
    everyone, and the per-address limit would then lock all users out together. A deployment behind a proxy
    must have the web server restore the real client address (Apache `mod_remoteip`). The container image does so since
    decision 56.
33. **`PGV_DB::getPDO()` added** so that new code can be handed the database connection. New classes take what
    they need as arguments and do not reach for globals.

34. **Every request other than GET, HEAD and OPTIONS must send back the session's token**
    (`YooperGEDView\Security\CsrfProtection`), checked in `includes/session.php` before any page code runs.
    A request without it gets "403" and a short explanation. The token is 32 random bytes, kept in the
    session, sent as the form field `csrf` or the header `X-CSRF-Token`, and replaced at sign-in.
35. **The token is added to forms by an output filter, not by editing each form.** The whole page passes
    through a handler that puts the hidden field after every `<form method="post">` tag. Why: 77 forms in
    inherited code, printed in a dozen different ways; a form added later, or one in a module, is covered
    without anyone remembering. The smoke test fails if any page has a POST form without the field.
    Alternative: a call in each form, as webtrees does. That becomes the way when templates arrive in Phase 4,
    and the filter goes.
36. **This is the one place new code builds HTML by joining strings**, against the coding standards, because
    there is no template layer yet. The field is made only from a token checked to be hexadecimal.
37. **Pages are held in memory until they finish, so that the filter sees them whole.** The four pages that show
    progress while they work (GEDCOM import, check, export, language check) now push their output through the
    filter at each step. File downloads (media, backups, GEDCOM download) bypass the filter. One loss: the
    relationship calculator no longer sends a space now and then to notice that the visitor has gone away.

38. **A signed-in visitor sent by another site to an address with parameters must confirm with a click**
    (`YooperGEDView\Security\CrossSiteRequestPolicy`, applied in `includes/session.php`). Many inherited pages
    change things on a plain link: delete, accept or reject, sign out. The token does not cover links, and
    SameSite=Lax cookies do not either, since a link clicked on another site is an ordinary navigation. Rather
    than find and convert every such link now, one rule covers them all: the page is not run; a short page shows
    the address and a "continue" link. The click is made on this site, so the next request goes through.
    Alternative: SameSite=Strict cookies, which make every arrival from another site look signed out, with no
    way to carry on; or converting each link to a POST, which belongs with the router in Phase 3.
39. **How "sent by another site" is told.** From the browser's `Sec-Fetch-Site` header (anything but
    `same-origin` or `none`); from `Referer` when that header is missing (older browsers). A request with
    neither is let through: an address typed in, a bookmark, or a program that is not a browser. The gap: an old
    browser without `Sec-Fetch-Site`, on a link made to send no `Referer`. Browsers released since early 2023
    all send `Sec-Fetch-Site`.
40. **What the confirmation step costs.** A signed-in user who follows a link from a mail message or another
    site to anything but a bare page address sees the extra page once. Visitors who are not signed in never see
    it. The host name compared with `Referer` is the one in the request, so a reverse proxy must pass the
    public host name on.

41. **The program sends its own security headers** (`YooperGEDView\Security\SecurityHeaders`), so they apply
    under any web server: Content-Security-Policy, X-Content-Type-Options, X-Frame-Options, Referrer-Policy,
    and Strict-Transport-Security when the site is reached over HTTPS (one year, this host only). Apache still
    sets three of them for the files it serves itself, and drops the program's copies so none goes out twice.
42. **The content security policy keeps everything on this site but cannot yet forbid inline code.** Scripts,
    styles, images, frames, plug-ins and form targets must come from the site itself. `'unsafe-inline'` and
    `'unsafe-eval'` stay for scripts, because the inherited pages write scripts and event handlers into the HTML
    and Prototype runs code from text; so the policy does not stop a script injected into a page. What it does
    stop: loading scripts from elsewhere, forms posting elsewhere, a changed base address, framing by other
    sites. The policy was tried in a real browser on the 113 pages of the smoke test.
43. **Found by that trial: the statistics charts sent data from the tree to Google.** Six kinds of page
    (statistics, individual and family lists, source pages) asked `chart.apis.google.com` for chart images, with
    surnames, given names, couples' names and counts in the address. Google closed that service in 2019, so
    the charts were already broken pictures; the requests were still being made. The policy now stops the
    browser from making them. The code that builds those addresses is still there and should be removed or
    replaced with charts drawn on the site.
44. **No other site is allowed, so the two features that load from elsewhere stop working:** the ClustrMaps
    visitor map in the page footer (off unless configured) and the Google translation helper in the language
    editor. Add-on modules that load from other sites, such as a maps module, would be stopped too. A site
    that wants one back must add its host to the policy. Ordinary links to other sites are not affected.

45. **The Google chart images are removed, and with them every chart in the program.** 22 places built an
    address at `chart.apis.google.com` holding names and counts from the tree (see 43). Each now produces
    nothing. What is lost on screen: nothing that worked, since the service closed in 2019. Affected: the
    charts in the statistics page and its blocks, the charts under individual and family lists, and the
    "own charts" plot page, which now shows only its heading. Charts drawn on the site itself are listed for
    Phase 5. Alternative: write a chart drawer now, which is a new feature and not security work.
46. **Chart functions in the statistics class still do their counting before returning nothing.** Only the line
    that made the picture is replaced, to keep the change small. The wasted work goes when the class is
    rewritten.
47. **The smoke test fails if any page fetches anything from another site.** It found one more: the language
    editor loaded a script from Google for a translation helper. That is no longer loaded; the page itself is
    due for deletion.

48. **`bin/yooper install` creates the first administrator** (`YooperGEDView\Console\Yooper`). It is the part of
    the web installer that mattered for security: whoever reached `install.php` first on a new site became its
    administrator. The command needs a shell on the server, which a passer-by does not have. It refuses when
    the site already has an administrator.
49. **The password comes from standard input, never from the command line**, where it would show in the list of
    running programs and in the shell's history. At least 12 characters. Typed at a keyboard it is echoed;
    hiding it needs a terminal library and is left for later.
50. **The command does not create the tables or write settings.** The program still creates its tables on the
    first page request, and the database settings come from the environment (as in the container image) or
    are written into `config.php` by hand. So setting up is: start the site, ask for one page, run the
    command. Moving table creation into the command comes with the migrations of Phase 3.
51. **The database is found through environment variables** (`DB_TYPE`, `DB_HOST`, `DB_PORT`, `DB_NAME`,
    `DB_USER`, `DB_PASSWORD`, `DB_PREFIX`), not by reading `config.php`, which is PHP code and would have to be
    run. A site set up by editing `config.php` must give the same values to the command.
52. **The tests set up their site with the command.** `tests/provision.php` and the image job in CI both create
    their administrator with it, so every smoke run signs in with an account it made, on SQLite and MariaDB.

53. **The old administration pages are deleted** (13 files, about 5,200 lines):
    - `install.php`: the web installer. Whoever reached it first on a new site became administrator; later it
      was the page for editing `config.php` from the browser.
    - `dir_editor.php`: deleted files in the settings folder from the browser.
    - `editlang.php`, `editlang_edit.php`, `editlang_edit_settings.php`, `changelanguage.php` and their helpers:
      edited the language files, which are PHP code, from the browser. `changelanguage.php` was not on the
      roadmap's list but only worked through the others, and the program is English only.
    - `pgvinfo.php`: showed `phpinfo()`, which lists the server's settings and environment.
    - `config_download.php`: handed out settings files as downloads.
    - `usermigrate.php`, `usermigrate_cli.php` and their controller: exported and imported accounts with
      their password hashes.
54. **What an administrator can no longer do from the browser:** change the site's settings in `config.php`
    (edit the file, or set the environment in the container image), tidy the settings folder, back up
    accounts to a file, edit translations. The admin page's links to these are removed. Settings move to the
    database later in Phase 2, with a page of their own.
55. **A site that is not ready says so in one line of plain text, with status 503**, instead of sending the
    visitor to the installer: not configured, cannot reach its database, or has no administrator yet (with
    the command to run). Alternative: a styled page, which would need the theme code to run on a site that may
    have no database.

56. **The container image believes one address about who the visitor is: `TRUSTED_PROXY`.** A reverse proxy in
    front of the site passes the visitor's address in `X-Forwarded-For` and whether they used HTTPS in
    `X-Forwarded-Proto`. Apache (`mod_remoteip`) takes these only from requests that arrive from that address
    or range, and ignores them from anyone else, because a visitor can write the same headers. The default is
    the container itself, so a site with no proxy believes nobody. This closes the gap in 32: without it, all
    visitors behind a proxy shared one address and one sign-in limit.
57. **HTTPS at the proxy counts as HTTPS.** With the proxy's word, the session cookie is marked Secure, the
    browser is told to keep to HTTPS, and the program builds `https://` links. Without this a site behind a
    proxy that ends TLS would send its cookie unprotected and redirect to `http://` addresses.
58. **This is Apache configuration in the image, not program code.** A site on another web server must set up
    the same thing there. The program reads only what the web server tells it.

59. **A lost password is replaced through a one-time link, not by mailing a new password**
    (`YooperGEDView\Security\PasswordReset`, table `pgv_password_reset`, schema version 16). Before, anyone
    could type a user name and the program at once replaced that user's password with a new 8-character one
    and mailed it in plain text: a way to lock any user out, as often as wanted, and a password sitting in a
    mailbox. Now asking changes nothing. The message holds a link with a random token that works once, for an
    hour, and leads to a form for choosing a password. Only a hash of the token is stored.
60. **Asking for a link gives the same answer for every user name**, real or not, with or without a mail
    address, so the page cannot be used to find out which names exist. Before, it said "could not verify" for
    unknown names. If the message cannot be sent, the reason goes to the log, not to the page: the mail
    function prints addresses in its errors.
61. **One link per user every five minutes.** Asking again sooner sends nothing, so the page cannot be used
    to flood someone's mailbox. A new link replaces the user's earlier one.
62. **Changing a password ends that user's other sessions** (`endOtherSessions()`): by the link, on the user's
    own account page, or by an administrator. Each user has a random mark that is replaced when the password
    changes; a session carries the mark it signed in under, and one carrying an older mark is signed out at
    its next request. A first version compared times instead, and let a session survive when it had signed in
    during the same second as the change; the test caught that in CI. The session that made the change carries
    on. Why: someone who has got into an account should not stay in after its owner changes the password.
63. **The mail address check no longer asks DNS whether the domain takes mail.** That lookup made sending
    depend on the network at the moment of the request, refused addresses whenever DNS was slow or missing,
    and made mail impossible to test. An address that cannot take mail now fails when the message is sent.
64. **The test site writes its mail to a file** instead of sending it, so the smoke test can follow the link
    in the message. This is the first test of anything the program mails.

65. **Every `eval` is gone** (13 calls). They fell into five kinds, 66 to 70.
66. **Report conditions are worked out by an interpreter of their own**
    (`YooperGEDView\Report\ConditionEvaluator`). The inherited code took a condition from a report file, such
    as `@AUTH!=''`, pasted the record's values into it as quoted text, and ran the result as PHP. A value in
    the tree written with PHP's `{${...}}` form ran as code: anyone who could edit one record, or get a GEDCOM
    file imported, could run anything on the server by having a report printed. Confirmed on the old code
    with the sample tree: the family report printed the result of a sum written into a source's author. The
    interpreter reads the condition once, and asks for each `$variable` and `@TAG` as it goes; a value is
    only ever a value. It understands what the 820 conditions in the bundled reports use (comparisons,
    `and`/`or`/`!`, brackets, `stristr()`) and nothing else. A condition it cannot read counts as false, as
    in 19.
67. **Comparisons in conditions follow PHP 8's rules for `==`**, written out in the interpreter: `"1"`
    equals `1`, a missing value equals `''`, text that is not a number never equals a number.
68. **`@fact` in a condition now means what it was meant to.** The old code replaced it by the fact's name as
    bare text, which PHP 5 happened to read as a word and PHP 8 rejects; so `@fact=='MARR'` had been false
    since Phase 1, and `@fact:TEMP` never worked. Now `@fact` is the current fact's name and `@fact:TEMP` is
    that fact's TEMP value. Three conditions in the bundled reports use this.
69. **A text can name only listed values** (`YooperGEDView\Text\NamedValues`). Language texts hold
    placeholders such as `#pgv_lang[edit]#` and `#GLOBALS[MEDIA_DIRECTORY]#`, and the same expansion is
    applied to news items, FAQ entries and HTML blocks, which users write. The old code ran the placeholder
    as a PHP variable reference, so `GLOBALS[...]` reached every variable in the program, the database
    password included. Now the language lists, the eleven values the function was given, and the 32
    `GLOBALS` names that the English language files actually use can be named; anything else is left as it
    stands. Report files get the same treatment for `pgv_lang[...]` and `factarray[...]`.
70. **Home-page blocks are called by name, after the name is checked against the list of installed blocks.**
    The old code built a line of PHP from the block's name, the side and the block number from the request.
    The checks around it happened to make that safe; it no longer depends on them.
71. **`update_site_config()` and `update_config()` are deleted.** They rewrote `config.php` and tested the
    result by running it. Nothing called them once the installer was gone.
72. **Reports were compared before and after**, since no test knows what a report should look like: all 19
    reports for three people and two families, with sources and notes on, plus 84 home-page blocks and 11
    pages with help texts, from the old and the new code. All 209 outputs are the same, apart from a
    timestamp in the pages.
73. **The smoke test now runs reports with sources and notes switched on.** It passed `on` where the reports
    expect `1`, so those sections had never been printed in a test. That turned up one more PHP 8 deprecation
    in the report engine, fixed here.

74. **Every uploaded file is checked before any page code runs** (`YooperGEDView\Upload\UploadPolicy`, applied
    in `includes/session.php`). The five places that take uploads saved the file under the name its sender
    gave it, in the media folder, which the web server serves. None looked at that name. An editor could
    upload `x.php` and have it run as a page of the site; the quick upload on the edit page also took a
    folder from the request, so `..` put the file in the program's own folder. Confirmed on the old code:
    all four of the new upload tests fail there. A refused upload gets status 400 and one sentence saying
    why; nothing is saved.
75. **The rules.** The name must end in a type from a list: the media types the inherited code names, plus
    GEDCOM, zip and a few current media types. No part of the name between dots may be a type that servers
    run or browsers show as a page (`php`, `phtml`, `html`, `svg`, `htaccess` and others), since some servers
    run `x.php.jpg`. The content, as PHP's `fileinfo` reads it, must not be a program or a web page; and for
    pictures, PDF and zip it must be what the name says.
76. **`htm`, `html`, `swf` and `scr` are no longer media types for upload.** The inherited list had them. A
    web page in the media folder is a page of the site written by whoever uploaded it. Files of those types
    already in a media folder are untouched.
77. **A picture that also holds PHP is kept, under a picture name.** Such files are harmless unless something
    runs them, and the name rules are what prevent that. Looking for PHP inside pictures would refuse real
    photographs whose data happens to hold `<?`.
78. **The quick upload's folder must be a plain path inside the media folder.** Anything with `..` or other
    characters is replaced by the media folder itself.

79. **Pending edits are kept as data, in `index/pgv_changes.json`, and no longer as a PHP file that is run.**
    The old code wrote each pending change into `pgv_changes.php` as lines of PHP and loaded that file on
    every page an editor opened. The editor's user name went between quotes with nothing escaped, and user
    names may hold quotes; users can change their own. Confirmed on the old code: an editor named
    `x'.print(...).'` had that code run on every page load after making one edit. The file is now written
    with `json_encode` and read with `json_decode`; nothing in it is run.
80. **A `pgv_changes.php` left by PhpGedView is not read.** It is PHP code and may hold exactly what 79
    describes. Pending edits in it are not carried over; the upgrade tool will read that file as text. A
    site should accept or reject its pending changes before moving to this version.
81. **JSON in a file for now, a table later.** The roadmap puts pending edits in a database table. That
    touches every place that reads `$pgv_changes`, and belongs with the rest of the settings work. This
    change closes the hole with the smallest step: the same list, the same file name but for its ending,
    written and read as data.
82. **The record's own text was not a way in.** The old code's escaping of the record held, because
    backslashes are stripped from what is sent before it gets there. Only the user name, and the other
    fields written without escaping, were.

83. **One rule for a new password: 12 to 1000 characters** (`YooperGEDView\Security\PasswordPolicy`), on the
    account page, in user administration, at registration, behind the reset link and in `bin/yooper`. The
    inherited pages asked for six. Nothing is asked about kinds of characters: length is what makes a
    password hard to guess. The upper limit keeps hashing from being used to tie the server up. Signing in
    takes whatever is typed, so the rule never locks out a password that already exists.
84. **`bin/yooper set-password <user-name>`** sets a password from the server and ends that user's sessions.
    It is for the accounts the reset link cannot reach: a site with no mail set up, a user with no address,
    and above all the administrator of a site just moved from PhpGedView, whose old password no longer
    works. Like `install`, it reads the password from standard input.

## Upgrade path

85. **`bin/yooper upgrade-from-pgv --index=<folder> [--apply]`** (`YooperGEDView\Upgrade\UpgradeFromPgv`) looks
    over a copy of a PhpGedView 4.3.0 site and reports; with `--apply` it makes the changes that must be made
    before this program is started on that copy. It came before the rest of the hardening because three ways
    to run code on the server were found in 4.3.0 (65, 74, 79), and a fix helps a site only once the site
    runs it.
86. **It works in place, on a copy.** The roadmap had it keep the old tables and write new ones beside them.
    This program still uses the same tables as PhpGedView, so there is nothing to write beside: the copy is
    what makes going back possible. The command says "use a copy" and cannot check that it is one.
87. **Old password hashes are removed, not just left unused.** They no longer sign anyone in (23), but an
    MD5-crypt hash can be turned back into its password with modest effort, and people reuse passwords. A
    copy of the database should not carry them. The stored value becomes `*`.
88. **No file from the old site is run.** `pgv_changes.php` is taken apart into PHP's own tokens and must
    consist of the handful of statements PhpGedView wrote there; anything else and the file is refused and
    left alone, with a note that it may show the old site was tampered with (79). A good file is written
    out as `pgv_changes.json` and renamed.
89. **Each tree's settings files are read and anything beyond settings is pointed out, with its line.** The
    program loaded `*_conf.php` and `*_priv.php` as PHP when this was written (it no longer does: 104, 109), so code
    in them would run. The check knows the five functions PhpGedView's own templates call and reports any
    other call, `include`, `eval`, backticks and the like. It reports; it does not block or edit. It is a
    reading aid: a determined author could hide code from it, so a file from an untrusted site should be
    read by a person.
90. **Languages.** A user set to a removed language sees English with no error, as tested; the command sets
    such users to English so that their settings say what they get.
91. **How it is tested, and what that does not cover.** Unit tests run the command on a made-up site built in
    the test. The smoke test makes its own site look old (MD5-crypt passwords, German, pending edits as PHP),
    upgrades it, and uses it. Neither is a database written by PhpGedView 4.3.0 itself, on MariaDB, with a
    real site's years of oddities. That needs the reference site, and before the first real site is moved,
    a trial on a copy of it.

92. **First run on a copy of a real site, on MariaDB:** the command ran clean and changed
    nothing, and the copy matched the original. Two things in its report were wrong and are corrected:
    - It called every password that is not in this program's form "stored the way PhpGedView stored it" and
      "weak". One was bcrypt, set by another tool, and eight were placeholders. The report now tells apart
      weak hashes (MD5-crypt and older), other forms of hash, and no password at all. Only weak ones are
      removed. 87 stands for those.
    - It reported the guard at the top of the trees' settings files as "more than settings". Versions of
      PhpGedView before 4.3 wrote a different guard from the one in 4.3.0's templates, and a site that
      began on one keeps it. The inspector now knows both, and no longer reports the printing of one
      fixed text.
    The lesson for 91 held: a real site showed what made-up ones did not.

93. **The first trial on a copy of a real site found what the sample tree could not: a family with only one
    parent recorded.** Every such family's page showed a PHP warning, because the name of the missing parent
    was asked of a record that is not there; PHP 5 let that pass in silence. The sample tree now has such a
    family, which turned up six more places of the same kind (lists, statistics, privacy, events), all
    fixed with a cast as in 4. Two addresses for a person's tabs that a browser does not ask for, but
    anyone can type, ended in a fatal error: a tab with no number, and a tab type whose code was never
    there. Both now answer "No tab found".
94. **The sample tree grows when a real site shows a shape it lacks.** That keeps the finding as a test
    without putting anything from the real site in this repository.

95. **A sweep of every page of the real copy** (all people, families, lists, charts, some reports) found four
    more things, all fixed and all now in the smoke test: the list of families with an unknown surname failed
    because its query was given a value it had no place for, which PHP 8 refuses; the media list failed on a
    page size that was not a number; descendancy charts warned for people with no parents recorded; and the
    upgrade said "the changes above have been made" when there were none to make. A fifth, lists by surname
    letter failing on a database whose tables are in another character set than the connection, is not fixed
    here: see the next entry.
96. **Tables in another character set are converted to utf8mb4 by the upgrade.** PhpGedView made its tables
    in the database's default character set, on most old servers latin1, and sent them UTF-8 over a
    connection that said latin1. So the columns hold UTF-8 bytes under the latin1 label. Asking such a column
    for a letter latin1 does not have fails in the database ("illegal mix of collations"), which is what the
    lists by surname letter do. `upgrade-from-pgv` now tells, column by column and from the data, which of
    two things it holds: UTF-8 under the wrong label (the bytes are kept and the label put right, by way of a
    binary type) or real latin1 (converted in the ordinary way). A column with both in it cannot be put right
    by rule: its table is left alone and reported. If the server refuses a table, it is put back as it was.
    The new comparison rules mirror the old (Swedish stays Swedish), so that two values a unique index held
    apart stay apart. The database's default is changed too, so that tables added later match. The program's
    own connection now always says utf8mb4, instead of taking the server's default.
    *Alternatives:* connect as latin1 and leave the tables (keeps every sort and search wrong for non-ASCII
    letters, and breaks the day a table is added in another character set); convert everything the ordinary
    way (turns each "ö" stored as UTF-8 into two wrong letters, for good). *Side effects, both the database's
    doing:* a TEXT column becomes MEDIUMTEXT, so that it holds as many letters as before, and on MyISAM an
    ordinary (not unique) index on a long column covers its first 250 letters only. *Tested* on a MariaDB
    server (`composer test-mariadb`, run in CI), and by hand on the sample tree imported into latin1 tables:
    the list by surname letter failed before and worked after.
97. **The first conversion of a real copy left two tables behind**, both from the research module and both
    empty: their primary key holds a 255-letter column, which at four bytes a letter is more than the 1000
    bytes MyISAM allows an index. The sample tree has no such table. A table refused for that reason is now
    moved to InnoDB, which allows three times as much, and converted there; if that fails too it goes back,
    engine included. *Alternative:* shorten the column or the index (changes what the table can hold, or
    what it keeps unique). The same run showed a database whose own default was already utf8mb4 under other
    comparison rules than the converted tables got: the default is now set to the converted tables' rules,
    so that tables added later can be compared with them.
98. **The reference site, and the comparison with it.** PhpGedView 4.3.0 as released runs in CI on PHP 5.6
    with the sample tree, and its database and index folder are moved to this program on every change
    (`tests/reference/`). Then the same pages are asked of both and the words on them compared: not the HTML,
    which differs everywhere for good reasons (form tokens, removed scripts). Each difference is either a
    fault to fix or is written down with its reason in `differences.php`; an entry that no longer matches
    anything fails too, so the list cannot rot. *Alternative:* comparing HTML (too many meant differences
    to see a fault among them); comparing pictures of pages (the same, and slow).
    What the first runs showed: one fault of the kind this was built for (an event of a family dated before
    the person's birth showed "(Age )" with a warning picture, because PHP 8 compares text with a number
    otherwise than PHP 5 did); the program's own image lacked PHP's calendar functions, without which the
    Jewish calendar is quietly left out; and two things about comparing at all. The sites must have been
    looked at equally, because both programs work out on first need whether a person is alive and keep the
    answer, so the statistics of a much-visited site differ from a fresh one's. And the reference site should
    have what a server of its time had (picture and calendar libraries), or the comparison finds the server,
    not the program. One such gap remains and is in the list: no FreeType in the old image, so no circle
    diagram there.
99. **Outgoing mail is set in the environment.** On the first trial with a copy of a real site, the
    lost-password link was asked for and no mail came: the image has no mail program, the program's SMTP
    settings could only be set by editing `config.php`, and the sender address was made up from the address
    the site was opened by, which no mail server takes. The image now reads `SMTP_HOST`, `SMTP_PORT`,
    `SMTP_SECURITY`, `SMTP_USER`, `SMTP_PASSWORD` and `MAIL_FROM`. `MAIL_FROM` comes before the sender address
    in a tree's settings, because it is the one the site's mail server accepts. Without `SMTP_HOST` nothing
    is sent, which the README and the upgrade report now say. *Alternative:* a mail program in the image
    (one more thing to keep patched, and mail sent straight from a home address is refused nearly
    everywhere). *Tested* in the image job with a stand-in mail server (`tests/smtp-sink.php`): the link
    goes out, to the user, from `MAIL_FROM`. That test found one more thing: on a site with no tree yet, the
    lost-password page sent everyone to the page for adding a tree, the administrator who needs the link
    included. It is now let through, as the sign-in page is.
100. **Links in mail are built from the site's own address, never from the request.** Reported from the
    trial: the address in a password link was whatever the request said the site was called. Someone who
    can reach the site and knows a user name could ask for a link under another site's name; the user would
    get a real message from the site whose link leads elsewhere, and following it hands over the key to a
    new password. The site's address is now a setting (`SITE_URL`), and when it is set every link the
    program builds comes from it. When it is not set, no password link is mailed, and the log says why:
    a wrong link is worse than none, and an administrator can still set a password on the server.
    *Alternatives:* redirect every request that names another host (the program has such a setting, but
    it loops behind a proxy that listens on another port); a list of allowed host names (two settings to
    keep in step where one will do). *Tested* on the image, behind Apache, where the request's name is
    what the program used to see: asked for under another name, the link leads to the site's own address.
    PHP's built-in server, which the smoke test uses, never took the name from the request, so the same
    check there passes on the old code too; the smoke test does show that a site with no address mails
    no link. The image check, which lets nothing of the request's name into the message, also found
    that name in two places the link was not: the name the site gives the mail server, and the id of the
    message. The mail library took both from the request. They come from the site's address now.

101. **The privacy tests, and what they found on their first run.** `tests/privacy.php` asks a site what it
    shows of every person and family in the sample tree to four kinds of user, and holds the answers against
    a file that PhpGedView 4.3.0 itself is held against in CI. Why from outside and not as unit tests: the
    rules are loose functions that read some twenty global variables, and what has to be protected is what a
    page shows, whatever the functions return. It asks for the raw record (`gedrecord.php`), because that page
    shows either the kinds of fact the user may see or that the record is private, with nothing to interpret.
    The rules themselves came out the same on PHP 8.3 as on PHP 5.6. What the test found was beside them: its
    visitor was shut out for an hour. PhpGedView sends someone who is not an administrator from the user page
    to `login.php?url=useradmin.php%3F`, and the "contact" link on any page asked for with nothing after its
    name opens `message.php?...&url=index.php%3F&...`; with sign-in required for everything, the same happens
    on every such page. The check for break-in attempts takes the `?` for an attack. 4.3.0 does this too. The
    three places now leave the `?` out when nothing follows it. The check itself is not changed here.

102. **The check for break-in attempts refuses a request; it no longer shuts anyone out.** PhpGedView answered a
    match in `session_spider.php`, or a module name that does not exist, by banning the caller's address for an
    hour. The matches were wide: any address with `set`, `select`, `cast`, `drop`, `join`, `insert`, `declare`,
    `md5`, `benchmark` or `sleep` in it as a word, so a search for a person called Cast or for "sleep" was an
    attack. And the address banned is the one the server sees, which behind a proxy that is not named in the
    settings is the proxy's: one such search shut the site for everyone. Now a match gets a 403 and three lines
    in the log, and the next request is judged on its own. The list of SQL words stays, but one word alone no
    longer counts: it takes two different ones, or one with a quote, a parenthesis or the start of a comment.
    Why not drop the list: the first plan was to, on the grounds that queries bind their values, and a look
    showed that several hundred build their text by joining values into it. Most of those values are the
    program's own, but nobody has checked each one, so the crude filter keeps its place until the repository
    classes of Phase 3 own the SQL. `union` joins the list. Gone are the tests for an address that is merely
    untidy (`??`, `?&`, `&&`, a `?` or `&` at the end), which is what other sites' links and old bookmarks look
    like. What else stays: markup characters, another site's address inside the address, `//`, a quote at the
    edge of a value, `../`, and the list of programs that are not browsers. They are a second line behind
    escaping that is still done by hand in 692 places. *Alternative:* keep the ban but only after several
    matches from one address; that needs a count per address and still shuts out everyone behind one proxy. An
    administrator can still ban an address, for good or until a time, on the "Manage sites" page; bans already
    in the table run out as before.

103. **The privacy tests change the settings the way an administrator does.** The other privacy settings are
    tried by sending the form of the settings page (`edit_privacy.php`) as the administrator, asking the same
    questions, and sending the form again to put things back. Why not write the settings file from the test:
    the reference site keeps its file inside a container and the moved site somewhere else, while the page is
    the same on all three; and the page is then tested too. The test puts the settings back even when it
    stops early, because the pages are compared with PhpGedView's right after it. All six sets of settings
    give the same 528 answers on PHP 8.3 as on PHP 5.6. Left out on purpose: a lower age for being taken to be
    dead, whose answers would change from one year to the next.

104. **A tree's privacy settings are data.** PhpGedView kept them as `index/<tree>_priv.php`: the settings page
    put what the form sent between the lines of a PHP file, unchecked, and every page ran that file. An
    administrator, or anyone who could write to the index folder, could so run code on the server; and a slip in
    the file took the site down. Now the settings are a checked value (`YooperGEDView\Privacy\PrivacySettings`:
    four levels, on or off, whole numbers in a range, rules under names that can be record ids, user names and
    kinds of fact) kept as JSON in a table of their own, one row a tree (schema 17). The settings page builds
    that value from the form and saves it, or says what was wrong and changes nothing. *Why a table of its own:*
    the tree settings table holds 255 characters a value, and rules for single people do not fit. *Why JSON in
    one row and not a row a setting:* the inherited code wants the whole set at once on every page, and nothing
    asks for one setting across trees. *A file left by PhpGedView* is read as text, token by token
    (`LegacyPrivacyFile`), the first time the tree's settings are wanted, and saved; after that the file is not
    looked at and can be deleted. It must hold only what the old settings page wrote; with anything else in it,
    it is not used, the log says so, and the tree is shown to administrators only until one of them saves its
    settings. *Why closed and not the defaults:* the defaults show the dead and the names of the living to
    everyone, and a site whose owner had chosen less would be showing more than they chose without anyone
    noticing. Showing too little gets noticed and put right. The same holds for a stored value that cannot be
    read. *Tested* by the privacy tests of 101 and 103, which now run through this storage and still give the
    answers of PhpGedView 4.3.0 under all six sets of settings, on SQLite and, for a site moved from 4.3.0, on
    MariaDB; by unit tests of what is refused; and in the smoke test by a file the old page wrote (taken over,
    then deleted, the settings stay) and one with a line of code added (not run, tree closed, log written). *Not
    done:* a tree's other settings (`_conf.php`, some 150 of them) and `config.php` are still PHP files; the
    settings page still cannot add a rule for one user from a browser (see below).

105. **The reader of old privacy files knows the older opening guard too.** The first trial on a copy of a real
    site refused its privacy file, which would have left the tree shown to administrators only: the file opened
    with the guard of PhpGedView releases of about 2009 (a test of the script's name, and "Naughty, Naughty,
    Naughty!"), not the one 4.3.0 writes. The old settings page only ever rewrote the lines below the guard, so
    a file keeps the guard of the release that first made it. Both exact shapes are now passed over; nothing in
    them is run or used, and the same words anywhere else in the file are refused as before. That it failed
    closed is what 104 chose, and it is why the trial site showed too little for a moment in a test and not too
    much in use. What it also shows: the made-up old site and the reference site are both 4.3.0 from the start,
    and a real site has files older than its program.

106. **`bin/yooper password-link <user-name>` prints a one-time link for the administrator to pass on.** A site
    moved from PhpGedView has no usable passwords, and the way back in is the link by mail. Some users have no
    mail address on the site, or one that no longer works. `set-password` covers them, but then the
    administrator chooses the password and has to tell it to them. This prints the same kind of link the site
    would mail: the user chooses the password, and the administrator never knows it. It works once, for 24 hours
    unless `--hours` says otherwise, up to a week: a link sent by text message to a relative is not opened
    within the hour a mailed one gets. The link is built from `SITE_URL` and nothing else, as mailed ones are
    (100), and only its hash is kept. *Why on the command line and not a button for administrators on the site:*
    whoever can run it can already set any password, so it adds no new power; a button would let a signed-in
    administrator's browser mint links, which wants the audit log first. *How the longer life is kept:* the
    table has the time a link was made and no column for how long it lasts, so a link handed out is recorded as
    made later, by as much as it outlasts an hour. A user who has one can still ask for a link by mail, which
    replaces it. Also here: where visitors may not ask for an account, the sign-in page no longer tells them to
    apply with "the appropriate link below", which is not there; it says how to get a new password.

107. **A password link for an account that is not approved says so, three times.** Reported from the trial: a
    link was made for an account no administrator had approved, the user chose a password, and signing in said
    only "Unable to authenticate user". Signing in needs a confirmed mail address and an administrator's
    approval as well as a password, and accounts carried over from an older site may lack them. Now `bin/yooper
    password-link` warns when the account may not sign in, and with `--approve` approves it; and the page behind
    any such link, mailed or handed out, tells the user before and after they choose the password. *Why the
    command does not approve by itself:* approval is a decision about who gets into a tree of living people, and
    making a link for someone is not that decision. *Why the sign-in page still says only that it failed:* that
    message goes to anyone who types a name, and should not tell them which accounts exist and are waiting.
    Behind a link the reader has already been given the account. The text for a link that no longer works also
    stopped saying "more than an hour old", which is not so for one handed out.

108. **What `bin/yooper` does to an account is noted in the site's log.** Found in testing: `password-link
    --approve` approved an account and the site's log recorded nothing, and a password chosen through a link
    made on the command line was logged as changed "through a link sent by mail". `set-password` and
    `password-link` now add a line each to the log in the site's index folder, in the shape of the site's own
    lines, with `cli` where the address goes and `bin/yooper` where the user goes: that a password was set, that
    a link was made and for how long, that an account was approved. Never the password or the link. The site's
    line for a password chosen through a link says "a one-time link (sent by mail, or made with bin/yooper
    password-link)": the table of links does not record how one was made, and need not. *Where the log is:*
    `app/index` beside the program, as it is installed and in the image, or the folder `YOOPER_INDEX` names.
    *Run as root*, as in the image, a log file the command creates is handed to the owner of the index folder,
    or the site could add nothing to its own log for the rest of the month. *When the log cannot be written* the
    command still does what was asked and says the note could not be made: a password link not made because a
    log file was missing would be the worse failure. This is not the audit log of the roadmap, which is a table
    and a page to read it on; when that exists these lines go there.

109. **A tree's settings are data, like its privacy settings (104).** `index/<tree>_conf.php` was the bigger of
    the two: the settings page built it with 142 text replacements that put what the form sent between the
    quotes of a PHP file, and thirteen places ran the file. A quote in a welcome text took the site down;
    anything after the quote ran. Now the settings are a checked value (`YooperGEDView\Tree\TreeSettings`) kept
    as JSON in a table of their own (schema 18), and the thirteen places are handed the values. *Which settings
    there are, and of what kind,* comes from the file the program ships with the defaults (`config_gedcom.php`,
    147 settings: 83 texts, 63 on or off, one level), read as text by the same reader as the old files. A
    setting added there is a setting everywhere; a name that is no longer a setting is dropped when read. *The
    settings page still builds its text the old way, and the text is then read, not run.* Rewriting 142 lines of
    form handling by hand, with no request object yet, would have been the larger risk; reading the text back
    token by token checks every value and refuses anything that is not a setting, so a form can no longer put
    code anywhere, and a quote in a text is an error on the page with nothing saved. The form handling goes with
    the request object (Phase 2, open). *A file left by PhpGedView* is read the first time the tree's settings
    are wanted, and saved. It must hold settings, each a plain value, and the few fixed lines both guards and
    the release wrote around them. With anything else in it, it is not used: the tree has the program's defaults
    with everything behind a sign-in, and the log says so. *Why the defaults behind a sign-in:* there is no
    stricter setting for a tree than requiring a sign-in, and unlike the privacy file's case the rest of the
    defaults have to be used for the pages to work at all. *Tested* by the smoke test, whose test site is set up
    through the settings page; by a file that PhpGedView 4.3.0 itself wrote, taken over on the moved site with
    every compared page reading as before; by a file with a line of code added (not run, tree behind a sign-in,
    log written); and by unit tests of what is refused. *Found on the way and fixed:* with the shipped defaults
    as a tree's settings, the contact link passed nothing where a text was wanted, a deprecation on PHP 8.1 and
    later. *Not done:* `config.php`, the site's own settings, is still a PHP file; the old `_conf.php` files are
    left where they are.

110. **No PHP file in the index folder is run.** After the trees' two settings files (104, 109), a search for
    what else was run from there found four more. `lang_settings.php` was run on every page when it was there;
    `banned.php` and `search_engines.php` on the page for managing sites; `gedcoms.php` and the last two again
    by the steps that bring tables of releases older than 4.3.0 up to date. The index folder is the one folder
    the web server may write to, an old site's copy of it comes along when a site is moved, and
    `upgrade-from-pgv` already called these files "no longer used", which was not so. None is run now. What they
    held: the languages a site offers (this program has English only), and lists that 4.3.0 moved into the
    database. A site older than 4.3.0 is opened once on 4.3.0 before it is moved here, as the upgrade report
    says, and that does what the removed steps did. Also removed: two functions nothing called any more, one
    that wrote `lang_settings.php` and one that wrote every account with its password hash to `authenticate.php`
    in that folder. *Not done:* a new media folder still gets an `index.php` of three fixed lines that sends a
    visitor to the media list; the image does not run PHP there. `config.php` is the program's own file, made
    when the image is built, and is not in a folder the server may write to.

111. **What administrators do is recorded in the database, and read on a page.** Until now it went only to the
    log files in the index folder, the one folder the web server may write to, mixed in with errors and every
    refused request; and the record of sign-in attempts (kept since the limit on failed sign-ins) could be read
    only with a database tool. A table now holds one row an action: when, who, from where, what. *Recorded:* an
    account created, approved, renamed or deleted; a password changed by an administrator, by the user, or
    through a one-time link; a tree's settings or privacy settings saved; the media firewall switched; a tree
    deleted; a pending change accepted; an address banned or unbanned; and what `bin/yooper` does to an account
    (108), with `bin/yooper` as who and `cli` as where. Never a password or a link. Each is still written to the
    log file as before, by the same call. *The page* (`auditlog.php`) is for site administrators only and shows
    the newest 200 actions and the newest 200 sign-in attempts. Everything on it was typed by someone, so all of
    it is escaped. *Not in it:* errors, refused requests and ordinary page views stay in the log files; what an
    editor changes in a tree is in the tree's own change log. *When the table cannot be written,* what was being
    done is still done, and the log file says the record could not be made. *Not done:* nothing removes old
    rows; rejecting a pending change is not recorded, because the program logs nothing there to hang it on;
    there is no filter or search on the page.

112. **A media file is sent only by the program, after it has checked who is asking.** Found while looking at
     uploads: on a tree that requires sign-in, every page sent a visitor to the sign-in form, but a photograph
     under `media/` was handed to anyone who had its address. The web server served the folder as files, as it
     did for PhpGedView; privacy rules on a media record, and the sign-in requirement, applied to pages only.
     PhpGedView's own answer was optional (the "media firewall" setting, which moves files to another folder
     and needs `.htaccess` rewriting). Here it is not a setting:
     - The image's web server sends every address under `media/` to `mediafirewall.php` (`AliasMatch` in
       `docker/apache.conf`) and refuses the folder itself. The test server does the same through
       `tests/router.php`. Files stay where they are; nothing has to be moved on an existing site.
     - The program then answers as it does for the page of the media record: a visitor is sent the file of a
       record they may see, and a "not found" picture otherwise. A file that no record of the tree names is
       sent to administrators only (PhpGedView had this rule, switched off in code).
     - Where the tree requires sign-in, a visitor is sent to the sign-in page. The redirect was relative and
       would have led to `media/login.php`; for this script it now names the site's own folder.
     - What is refused or missing is answered with status 404; it was 200 with a picture of the error text.
     - A site whose web server is set up by hand (not the image) must add the same rule, or its media folder
       is served as before.

     Not done: thumbnails (`media/thumbs/`) go through the same script but have no test of their own yet; file
     names are still the uploader's
     and files still live inside the web root (the next item on the roadmap). Every picture now costs a
     program start; nothing is cached beyond the browser's own copy (`ETag`, `Last-Modified`).

113. **What is uploaded is kept in the protected folder.** After 112 a media file is sent only by the program,
     but it still lay in `media/`, where a web server set up without the rule of 112 would hand it out.
     PhpGedView already had a second place for media, used when its "media firewall" was switched on:
     `media/` under a root that defaults to the index folder, which every site must keep from being served
     because the settings and logs are there. That is now always used:
     - `USE_MEDIA_FIREWALL` and `MEDIA_FIREWALL_THUMBS` are true whatever was saved, and are gone from the
       tree's settings form. The root folder is still a setting; empty means the index folder.
     - The upload page already wrote to the protected folder when the setting was on. The two quick-upload
       paths (`edit_interface.php`, `edit_quickupdate.php`) wrote to `media/` regardless; they now do the same.
     - Nothing is moved. A file already in `media/` is found there first, as before; the media page offers to
       move a folder's files to the protected folder, as PhpGedView did with the firewall on.
     - A media address is unchanged (`media/<name>`), and so is the name in the GEDCOM record.

     The owner chose this over random stored names: those would need a table of names, a move of every
     existing file, and GEDCOM exports that either carry meaningless names or are translated back. With the
     access check in front of every file, the name on disk is not what protects it.

     Not done: existing files are not moved for the site; an administrator moves them folder by folder on the
     media page, or leaves them. A backup must now include `index/media/` as well as `media/`.

114. **A tree without its GEDCOM file can be edited, and a PNG thumbnail is a picture.** Both found on the
     trial, on the first upload through a browser.
     - A tree is set by default to keep its GEDCOM file in step with accepted edits. The trial's tree has no
       such file (the site was copied without it). Accepting an edit then read a file that is not there and
       ended in a fatal error, after the record was made and with the edit's lock left behind for five
       minutes. Now the file is kept in step only when it is there and can be written; otherwise the edit is
       saved in the database, which is where the program reads from, and the site's log says so once per
       request. The setting is left alone: a site that has the file behaves as before.
     - Thumbnails were saved with 90 as the last argument for every kind of picture. That is a quality for
       JPEG; for PNG the place holds a compression level of 0 to 9, PHP 8 refuses 90, and the thumbnail was an
       empty file. The number is now given for JPEG only (two places).
     - The upload page showed a deprecation notice when the folder field was left empty, as it usually is.

     The smoke test's upload check sent only part of the form and passed on the status alone, with a fatal
     error in the page. It now sends the fields the form sends and reads the page.

115. **Values kept in one column or one file are JSON, and nothing calls `unserialize()`.** PhpGedView kept the
     settings of home page blocks, FAQ entries and its list of reports with `serialize()` and read them back
     with `unserialize()`, which makes whatever objects the text describes: whoever can write such a value
     (a database account, a restored backup, an import) can have code of the program's classes run.
     - `YooperGEDView\Storage\StoredValue` writes JSON and reads JSON. The inherited code calls it where it
       called `serialize()` and `unserialize()`.
     - A site moved from PhpGedView holds its block settings and FAQ entries in the old format. They are still
       read, by a reader written here that knows arrays, texts, numbers, true, false and nothing, and gives
       the whole value up at anything else. PHP's own reader is not used even with objects switched off: the
       rule against calling it (`docs/CODING-STANDARDS.md`) has no exception. A value is rewritten as JSON when
       its page next saves it; nothing converts a site's rows in one go, since reading both costs nothing.
     - Three uses were not storage at all and are gone: the fan chart wrapped its picture in `serialize()` to
       put it in the session; the calendar turned events into text and back to drop duplicates, and now keeps
       the first of each as it is; the user list looked for rights in settings that have not been written
       since PhpGedView's schema 12 (left in, through the same reader).
     - The smoke test stores a FAQ entry from its page, checks it is JSON, rewrites it in the old format and
       reads it on the page, replaces it with the description of an object and finds no trace of it, and
       fails if any `unserialize(` call appears in `app/`, `src/` or `bin/`.

     Not done: a block's settings in the old format are covered by the unit tests of the reader, not by a page
     test. `serialize()` is still called in one place, on the program's own values, to compare them.

116. **The site's own settings come from the environment, and `config.php` is the same file on every site.**
     PhpGedView's `config.php` was PHP that the administrator edited and its settings page rewrote; the page
     went earlier (54, 71), but the file was still made per site: the image spliced a block of PHP into it
     when it was built, the test server another. Now:
     - `YooperGEDView\Site\SiteSettings` reads the database's place and account, the site's address, the mail
       server and the sender from the environment (the names the image already used, listed in the class) and
       checks each: a kind of database it knows, ports that are numbers, an address that is an http or https
       address with nothing after the path, a sender that is one mail address, a table prefix of letters,
       digits and underscores.
     - `config.php` asks that class and is not touched by anything. The image's build step that wrote into it,
       its settings block and the test server's writer are gone (the reference site, which is PhpGedView
       itself, keeps its own writer in `tests/reference/`).
     - With a setting it cannot be run with, the site does not start: every page answers 503 and names the
       setting, never its value. Without `DB_NAME` it says it is not set up. No page is exempt from either;
       three were, from the time of the web installer.
     - `DB_PREFIX` is read by the site as it already was by `bin/yooper`; before, the two could disagree.
     - Two things are fixed, as they already were in the image and the tests: visitors cannot register
       themselves, and the memory limit is 256M.

     A site not run from the image sets the same variables wherever its web server sets them (`SetEnv`, the
     service's environment, the host's panel). *Not done:* the site's other choices in `config.php` (user
     themes, session length, how often a new log is started, the analytics services) are still its fixed
     defaults with no way to change them but the file; they belong in the database with a page of their own.

117. **The choices for the whole site are rows in the database, changed on a page.** After 116 seven lines of
     `config.php` were still a site's only way to choose: nobody could change them without editing a file the
     program ships. Now:
     - `YooperGEDView\Site\SiteChoices` holds them and checks them: members pick their own theme (yes/no),
       visitors and members switch between trees (yes/no), seconds an unused session lasts (300 to 86400),
       how often a new log file is started (none, daily, weekly, monthly, yearly), messages are kept for the
       member to read on the site (yes/no), mail shows the address only (yes/no), and the name mail is sent
       under (100 characters, one line, no `<`, `>` or `"`). The defaults are what PhpGedView shipped.
     - They are kept in `pgv_site_setting`, the table PhpGedView already had for the site's own values, one
       row each under the name the pages have always used. No new table and no schema step: the column is
       255 characters, too short for all of them as one JSON value, and a moved site already has the table.
     - `siteconfig.php`, for site administrators, shows and saves them. All seven are checked together and
       saved in one transaction, or none is; a refusal names the choice and shows again what was typed. A
       save is recorded in the audit log.
     - A stored choice the program cannot use (a row changed by hand) does not stop the site, unlike a wrong
       setting in the environment (116): the site runs on the defaults for all seven, the administration
       menu and the page say which choice is wrong, and saving the page mends it. Stopping would lock the
       administrator out of the one page that repairs it.
     - The seven lines are gone from `config.php`.

     *Alternative:* a column for each choice in a table of their own; more to migrate for no gain while the
     inherited pages read them as variables. *Not offered on the page, and fixed in code:* visitors cannot
     register (116); the three analytics services, which the Content-Security-Policy stops from loading in
     any case; committing files to CVS or Subversion; the pause between page views. *Not done:* the dead
     code for those is still there; the session length has no end-to-end check, only the unit tests of the
     limits.

118. **Edits that wait to be accepted are rows in the database.** They were one file in the index folder
     (`pgv_changes.json`, decision 79; before that a PHP file that was run). Every save rewrote the whole
     file from the copy the page had read when it started, so of two editors saving at about the same time
     the second put back the list as it had been before the first: the first one's edit was gone, or an edit
     just accepted came back. Now:
     - Schema step 20 makes `pgv_pending_change`: an id, the record and tree (`I1_tree.ged`), the edit as JSON.
     - `YooperGEDView\Tree\PendingChangesRepository` reads them, oldest first, and remembers the rows it gave
       out. The inherited pages still keep all pending edits in one array (188 places read or change it) and
       hand the whole array back; the repository then removes only the rows that left the array and adds only
       what is new, in one transaction. Rows it never read are another editor's and are not touched. For each
       record the edits keep their order: what follows a changed edit is written again after it.
     - `read_changes()` and `write_changes()` keep their names and what they return. The lock file
       (`Mutex`) around the write is gone; the transaction does its work.
     - A `pgv_changes.json` in the index folder, from an earlier version or from `upgrade-from-pgv`, is taken
       into the table the first time an editor loads a page and renamed to `pgv_changes.json.carried-over`.
       It is renamed first: a file that cannot be renamed is not taken in, and the log says so, rather than
       being taken in again on every page.

     *Alternative:* change the 188 places to ask the database for one record's edits; that is the rewrite of
     editing (Phase 4), not this. *Not done:* two editors changing the same record still both succeed, and the
     later edit is the one accepted, as before; `upgrade-from-pgv` still writes the file and leaves the last
     step to the site; rows whose JSON cannot be read are left in the table and shown nowhere.

119. **What a visitor sent is read through one object; the inherited pages move to it file by file.**
     PhpGedView read `$_REQUEST`, `$_GET`, `$_POST` and `$_COOKIE` wherever a value was wanted, 1084 mentions
     in all, and for a part of them through `safe_GET()` and its like, which check a value against a pattern.
     - `YooperGEDView\Http\Request` holds the address, the form and the cookies of one request. It gives a
       value out only if all of it matches a pattern the caller names, exactly as `safe_REQUEST()` did
       (anchored, lists checked value by value, spaces around a value removed), so nothing a page receives
       changes. `Source` says where to look: the address, the form, a cookie, or "the form's field, else the
       address" for the pages that never decided.
     - The `safe_*` helpers read through it. `safe_REQUEST($_REQUEST, 'name', ...)`, 62 calls, became
       `safe_REQUEST('name', ...)`: it no longer takes PHP's merged array, and never looks at a cookie.
     - `$_REQUEST` holds what the server's `request_order` says. The image had none set, so there a cookie
       named like a form's field took the field's place in every direct read; the test server had `GP`. Both
       are now `GP` (address, then form), and the image job checks it. A site not run from the image should
       set `request_order = GP` too; pages moved to `Request` do not depend on it.
     - The smoke test counts the mentions left in `app/` (1022). The number must match: more fails, and fewer
       fails until the number is lowered, so it only goes down and each step is visible in a diff.
     - The object is made again at each call for now: `editconfig_gedcom.php`, `search_ctrl.php` and
       `family_ctrl.php` change `$_POST` or `$_REQUEST` after the request arrives and read the result back.
       It becomes one object for the request when those are moved.

     *Alternative:* convert everything in one change; 1022 edits to pages with few tests of their own cannot
     be reviewed or bisected. *Not done:* the 1022 mentions themselves; `$_SERVER` and `$_FILES`, which stay
     as they are for now; no page-level check that a cookie is not read in a field's place (none of the pages
     tried showed a difference to test by), only the unit test and the image's setting.

120. **A page that checked nothing is moved to the request object as it is.** Most of the direct reads are
     of the kind `if (isset($_REQUEST['GIVN'])) $GIVN = $_REQUEST['GIVN'];`: free text of a record, a name or a
     place, where every character is allowed and no pattern would be right. `Request::unchecked()` gives such
     a value out exactly as it was sent, and says so in its name; `sent_REQUEST()`, `sent_POST()`, `sent_GET()`
     and `sent_COOKIE()` and the four `was_sent_...()` stand in the inherited pages where the arrays were read
     and `isset()` was asked. Nothing a page receives changes, except that what was `$_REQUEST` no longer
     depends on the server's `request_order` (119).
     - A file is moved by a script that rewrites reads only and reports every line that writes to an array,
       takes one whole or indexes into a value; those are done by hand.
     - First file: `edit_quickupdate.php` (147 lines). It had no test of a save, so one was added first and
       run against the file before and after: the form is loaded, one field changed, everything sent as a
       browser sends it, and the edit is found waiting with the text as typed.

     *Alternative:* give every value a pattern while moving it; that changes what each page accepts, 1000
     times over, with few tests to notice. Patterns come where a value is not free text, page by page, after
     the arrays are gone. *Not done:* the other 56 files.

121. **No page changes what was sent.** Three inherited files wrote into PHP's request arrays and read the
     result back; moved to the request object by hand (120), they keep what they decided in a variable of
     their own:
     - `session.php` took a request for a language that is not in use out of `$_REQUEST`. It now refuses it
       where the language is chosen. That first block also ran before the helper functions are loaded.
     - `family_ctrl.php` put the family's id back in capitals; it now holds it in a variable.
     - `search_ctrl.php` wrote the trees it chose to search into `$_POST`. They are a property of the
       controller now. This also undoes a change the move of `search.php` (the step before) had made by
       accident: that page used to look for the tree's checkbox in `$_REQUEST`, which the controller's
       writes to `$_POST` never reached, so on a site with several trees the box of the tree being viewed
       was not ticked on first arrival; reading both through the request object made the writes visible and
       ticked it. With the writes gone it is as PhpGedView had it.
     - `get_query_string()` walks through everything in the address or the form: `Request::allUnchecked()`.

     *Not done:* `editconfig_gedcom.php` and `import_req_variables()`, which make a variable of every field
     sent; that page gets a change of its own. Until then the request object is still made at each call.
122. **The request object is made once, and nothing else names PHP's request arrays.** The tree settings page
     (`editconfig_gedcom.php`) tidied what the form sent by writing into `$_POST` (a slash after the media
     folder, `http://` before the home page's address, the limits of a number) and then read it back.
     It now takes one copy of the form when it starts (`$sent_form`) and tidies and reads that.
     `import_req_variables()` reads the address, the form and the cookies through the request object.
     With no writer left, `pgv_request()` keeps the one object for the whole request, and the check in
     `tests/smoke.sh` is no longer a number that goes down: it names the one line that may mention the arrays.

     *Not done:* `import_req_variables()` still makes a variable of every field sent to the two pages that
     call it, as PHP's `register_globals` once did. Both pages are for a tree's administrator only and leave
     at once for anyone else, but which variables they need should be written down and the rest refused.
     The settings page is tried by the tests only through the form that makes a new tree and the checks of
     saved settings; the tidying of each field has no test of its own.
123. **The two pages that make variables of what was sent take only the fields they name.**
     `import_req_variables()` stood in for PHP's removed `import_request_variables()`: on
     `editconfig_gedcom.php` and `uploadgedcom.php` every field in the address or the form became a global
     variable of the same name, the program's own included (the table prefix, the language texts, the index
     folder). Both pages are for a tree's administrator, so this was a way for a link to make an
     administrator's browser run those pages with the program's variables changed, not a way in for a
     visitor. The function now takes a list of names and leaves everything else alone; each page lists the
     fields its own forms and links send. The settings page reads the `NEW_...` fields from its copy of the
     form (122), so only two of them are in its list. `tests/smoke.sh` sends both pages a table prefix and
     the language texts and expects the page unchanged; on the code before, both checks fail.

     *Not done:* the listed fields are still unchecked text, and the settings page still takes `THEME_DIR`
     from the address by a line of its own. The lists were made by reading the two pages' forms and links;
     the steps of an import that runs out of time and goes on in a second request are not tried by a test.
124. **A tree's settings are saved when its GEDCOM file is no longer where it was read from.** The settings
     page turned every request into "add a tree" when the file named in the tree's path was missing, a save
     included: the form came back and nothing was written, with no word about it. The trial on a copy of a
     real site found it; its tree had been imported long ago and the file was gone. A tree lives in the
     database, so the page now saves when the tree is there and has been imported. It still says that the
     file is missing. `tests/save-tree-settings.php` sends the form with one field changed; the smoke test
     runs it with the file there and with it moved away, and the second fails on the code before.

     *Not done:* adding, uploading or replacing a tree still needs the file, as it should. The page's other
     tidying has no test beyond the home page's address.
125. **The message page, for a visitor who has not signed in.** It is one of the four pages a visitor reaches
     on a tree that wants a sign-in, and it sends mail. Read before the site went back on the internet:
     - Writing to many users at once was refused for "all" unless the sender is an administrator, but not for
       the two other groups (users who never signed in, users away for six months). Anyone could mail them.
       All three are for administrators now.
     - A visitor could write to any user whose name they knew or guessed. A visitor may now write to the tree's
       contact and its webmaster, the two a visitor is shown a link for.
     - The sender was a field of the form. A signed-in user could write under another user's name, and a
       visitor under any user's. A signed-in user now writes as themselves; a visitor gives a mail address.
     - That address needed only an @, and the server looked its host name up, so a stranger could make the
       server ask for any name. It is now checked by its form (`FILTER_VALIDATE_EMAIL`) and nothing is looked up.
     - What was typed went back into the form as HTML. It goes back as text.

     *Not done:* (the limit on a visitor's messages came with 126.) The page's "delete" action reads a variable nothing sets and deletes
     nothing; it is left as it is. Other pages that print what was sent have not been read for this.
126. **A visitor who has not signed in can send a few messages, not any number.** Each is mail to the tree's
     contact, sent by the site under its own name, so the page could be used to fill an inbox and to get the
     site's mail refused elsewhere. Counted in a table of their own (`visitor_message`, schema 21: an address
     and a time, not the message): three an hour from one address, and twenty a day from all such visitors
     together, so that many addresses cannot do what one may not. A message is counted when it is about to be
     sent; one refused for another reason is not. Past the limit the page says so and shows no form. Rows
     older than a day are deleted as new ones are written. Signed-in users are not limited: they are known,
     and an administrator can remove one.

     *Not done:* the two numbers are fixed in the program, not choices of the site. Counting and writing are
     two steps, so requests arriving together can pass the limit by one or two. A visitor behind an address
     shared with others (a mobile network) shares its three. Every refusal is a line in the site's log.
127. **There is one way to sign in: the sign-in page.** PhpGedView also took a user name and password by Basic
     HTTP authentication: on any page of a tree that wants a sign-in when the address said `auth=basic`, and
     on the iCal page always. The right password given that way signed the caller in, with a session, from one
     request that carried no token and came from no form; a wrong one was a guess like any other. It shared
     the limit on failed attempts, but what is added to the sign-in page later (a second factor) would not
     have been asked for there. The function is deleted. `auth=basic` means nothing and the visitor is sent
     to the sign-in page; the iCal page, which was for signed-in users only, sends anyone else there too.

     *Not done:* a calendar program can no longer fetch the iCal page with a user name and password; a
     signed-in user downloads the file in the browser. A feed for programs would need a key of its own, made
     for that and nothing else. The language strings for the old prompt (`basic_realm`,
     `basic_auth_failure`, `basic_auth`, `feed_login`) and the commented-out code in `rss.php` are left.
128. **A user can ask the site for a one-time code after the password (two-step sign-in).** The sign-in page
     is all that stands between a stranger and the living, and a password can be guessed, reused or phished.
     - The codes are TOTP (RFC 6238, SHA-1, six digits, thirty seconds), which every authenticator app
       reads; `YooperGEDView\Security\Totp` is checked against the standard's own examples. A code is good
       for its half minute and the one before and after, and once: the half minute last used is kept with
       the user, and nothing for it or earlier is taken again.
     - Turning it on (`twofactor.php`, linked from the account page): the site makes a key, shows it as a QR
       picture and as text, and keeps it in the session until the user types a code that shows the app has
       it. Only then is it the user's key. The picture is drawn on the server with the QR code of TCPDF,
       which the program already has, as SVG in the page: the key is sent to no other site. Other sessions
       open as that user are ended, since they got in by the password alone.
     - Signing in: a right password for such a user signs nobody in. The session, under a new id, remembers
       for five minutes whose password it was, and the sign-in page asks for the code. A wrong code counts
       as a failed sign-in, in the same record and under the same limit as a wrong password, so codes cannot
       be guessed at faster than passwords. The link for a lost password still only sets a password: reading
       the user's mail does not get past the code.
     - Turning it off takes the password and a code, on the same page. For a lost phone:
       `bin/yooper two-factor-off <user>` on the server, noted in the log like the other commands.

     *Not done:* it is each user's choice; a site cannot yet require it of administrators, and an
     administrator cannot see on the user page who has it. There are no codes to keep on paper: a lost phone
     needs someone with the server. The key is kept in the user's settings as it is, not encrypted, so a copy
     of the database holds it (as it holds the password hashes). Passkeys stay in Phase 4.
129. **The smoke test fails on an error that no page shows.** It read pages. An error PHP reports before a
     page's header, or while a form's target answers, is in no page: it goes to the site's log and the
     server's output, and one run left 94 lines there. The test now reads both at its end and fails on any.
     What was there, each fixed where it arose:
     - Four pages (`inverselink.php`, `manageservers.php`, `edit_merge.php`, `export_gedcom.php`) used a text
       for their title before loading the language file it is in. A visitor sent away from them got a
       warning in the log each time. They load the file first.
     - `addmedia.php`, sent a file without the form's other fields, saved the file and then stopped at
       `count(null)` (a fatal error in PHP 8), leaving a file no record names. It now makes the record, with
       the file in it. `edit_interface.php`, sent the same way, raised four warnings and does not now.
     - The statistics page printed the word "Array" where privacy hides every pair of siblings.
     - Nine places handed `null` to a function that wants text (deprecated in PHP 8.1, an error in 9): the
       feed link in every theme's header, the sign-in form, the Gramps export, the guess at whether someone
       has died, the name of a media record with no file.
     - The check found one more the day it was written: the form for the one-time code (128) was drawn in
       the request that had just emptied the session, and logged a warning for a value every session
       starts with. After a right password the browser is now sent to the form as a request of its own.

     *Not done:* this covers what the smoke test asks for. The page comparison and the privacy tests run
     against sites of their own, whose logs are not read.
130. **The base images are named by digest, and Dependabot moves the names.** `php:8.3-apache` named whatever
     that tag pointed at on the day of the build, so two builds of one commit could differ, and a site's
     `update.sh` could bring in a change nobody had looked at. Each image is now named `tag@sha256:…`, the
     digest of the list for all architectures.
     - A pin nobody moves goes without the image's security fixes, which is worse than no pin. So
       `.github/dependabot.yml` asks GitHub to open a pull request each week when an image has a newer
       digest, and likewise for Composer packages and workflow actions. Each runs the checks like any other.
     - It is told not to offer another PHP or MariaDB version (8.4, 11.8): those are decisions, not updates.
     - The database image in the workflow's `services:` is not read by Dependabot and is moved by hand with
       the one in `compose.yaml`. The reference site's images were pinned already and are never moved.
131. **A tree made in this program starts with the names of the living hidden from visitors.** PhpGedView
     ships with them shown: a visitor reads who is alive, who their parents, spouse and children are, and is
     kept only from the dates. For a family site that is the wrong way round, and an administrator who never
     opens the privacy page never learns of it.
     - Only a new tree: `editconfig_gedcom.php` saves `PrivacySettings::forNewTree()` when it adds one, which
       is what PhpGedView ships with that one level set to signed-in members. An administrator can set it
       back on the privacy page.
     - A tree that is there already keeps what it has, also when it never saved any settings and so runs on
       PhpGedView's; and a tree that comes with a privacy file of PhpGedView's takes that file's settings.
       Nothing an upgrade does changes who is shown what.
     - `PrivacySettings::defaults()` therefore stays what PhpGedView ships, and the answers in
       `tests/fixtures/privacy.txt` stay that release's: the privacy test sets the level back before each
       round of questions. The smoke test checks the new start on its own.

132. **Turning two-step sign-in on gives the user ten codes to keep on paper.** Without them a lost or broken
     phone locks the user out until someone with a shell on the server runs `bin/yooper two-factor-off`, and on
     a family site that someone is the person locked out.
     - Ten codes of ten digits, shown once, on the page that confirms it is on. Each is taken wherever a
       code from the app is (signing in, turning it off) and works once. Digits, so that the field and what a
       phone's keyboard offers for it stay as they are; six digits are a code from the app, ten a paper one.
     - The site keeps a SHA-256 hash of each (`YooperGEDView\Security\RecoveryCodes`, user setting
       `totp_recovery`). The codes are random, so a slow password hash would add nothing; and whoever reads
       the database has the key of the app beside them anyway.
     - A wrong one counts as a failed sign-in, as a wrong code from the app does. Ten among ten thousand
       million leaves nothing to guess at within what the limit on sign-ins allows.
     - Turning it off checks the password before the code, so that a right code is spent only when it does
       something.

     *Not done:* new codes without turning it off and on again; a warning when few are left (the page says
     how many are). The smoke test signs in with a paper code; turning it off with one goes through the same
     function and is not tested on the page.

133. **A site can require two-step sign-in of its administrators.** An administrator's password opens the
     users, the settings and every living person's record; on a site that has decided so, it opens nothing
     alone.
     - One more of the choices for the whole site (`REQUIRE_ADMIN_TWO_STEP`, off unless chosen). With it on,
       `session.php` sends an administrator who has not set two-step sign-in up to `twofactor.php`, whatever
       page was asked for. Signing out still works. Other users are not asked.
     - It is checked on every request and not at sign-in, so that it also holds for a session that was open
       when the choice was made, and for an administrator whose codes were turned off on the server.
     - Nobody is locked out by it: setting it up takes a phone and a minute, and the page is the one place
       that still opens. The administrator who turns the choice on without having it is the first to be
       sent there.

     *Not done:* requiring it of everyone who can edit, which a site may come to want.

134. **The program looks through a tree for what is most likely a mistake.** The first step of Phase 6, taken
     before Phase 3 because it needs nothing from it and is useful on the day it arrives: a tree that came
     through several programs over twenty years holds dates typed into the wrong person.
     - `YooperGEDView\Checks\ConsistencyChecks` reads what the program already keeps for every record (dates
       as day numbers, the links between people and families, names as sorted) with a dozen plain queries
       for one tree, and compares in PHP. No query differs between MariaDB and SQLite, and the tests run on
       made-up rows.
     - Nineteen checks, with fixed limits: over 110 at death, parents under 13, a mother over 55, a father
       over 80, a child more than a year after the father's death, married under 13. A date that names only
       a year counts as its last day where that favours the record. The limits are not settings: a setting
       would be one more thing to get wrong, and a finding is a question, not a verdict.
     - `checks.php` lists the findings by check, each with a link to the record, for whoever can edit the
       tree. A record the reader may not see is left out, so the page says nothing the tree's privacy
       settings would not. Lists stop at 200.
     - It changes nothing and sends nothing anywhere.

     *Not done:* marking a finding as right as it is, so that it stops being listed; names that are alike
     but not spelled the same; a count on the home page.

135. **Static analysis of the inherited code is blocking, against a baseline.** It ran on every push and was
     allowed to fail, so a new undefined variable in `app/` was one more line among 612. (One of them PHPStan will not let be recorded, a `[] .=` in `calendar.php`; it is fixed.)
     - `phpstan-baseline.neon` records the other 611 as found. 511 are `self::` in the schema files, which are
       included inside a method and are right as they are. The check now fails on anything that is not in
       the file, and on an entry that is no longer needed.
     - The baseline is for `app/` only and only shrinks. New code (`src/`, `tests/`, `bin/`) keeps its own
       strict check with no baseline.
     - About fifty of the rest are real: calls to functions that no longer exist (the map and research
       add-ons that were removed), variables read before they are set, `find_person_record()` called with
       one argument where it takes two. They sit in code no test reaches. Each is to be fixed, and its
       entry deleted, when a test reaches it; the level is raised after that.

136. **Every page is reached through one door.** The first step of Phase 3. PhpGedView is 80-odd scripts in
     the folder the web server serves, each its own way in, and beside them hundreds of files that are only
     ever included, each relying on a line at its top to refuse being run on its own.
     - `app/front.php` is where the web server now sends every request for a page. It asks
       `YooperGEDView\Http\Routes` which page the address leads to and runs that script; an address that is
       not on the list is answered "not found". The list is the 83 page scripts by name, the site's address
       alone (its first page), and everything under `media/` (the check of who is asking). A unit test holds
       the list against the files in `app/`, so a page cannot be added or dropped without it.
     - Nothing about a page changes: same addresses, same scripts, same output. The script is told its own
       name as the running script, as before, since the program works out where the site is from that. It
       runs in the scope of `front.php`, which therefore has no variables of its own.
     - In the image, Apache rewrites every address that ends in `.php`, and the site's address alone, to
       `front.php`, and refuses anything after a script's name (`AcceptPathInfo Off`). Pictures, scripts and
       styles are served as files. The test server's router does the same. A site on another web server
       that has no such rule runs as before, page by page, until the scripts move out of the served folder.
     - What this buys today is small: a PHP file that is not a page cannot be run by asking for it, by a
       rule in one place and not by a line in each file. What it is for is the next steps: checks that
       stand in front of every page, and pages replaced one at a time behind an address that stays.

     *Not done:* the scripts are still in the served folder; no check has moved in front of the pages yet;
     addresses still end in `.php`.

137. **A user is added, changed or deleted only by a form.** `useradmin.php` took its action from the
     address as readily as from a form, and deleting a user was a link. A link carries no token: what kept
     another site from sending a signed-in administrator to it was the confirmation step of decision 38
     alone.
     - The four actions that change something (`createuser`, `edituser2`, `deleteuser`, `cleanup2`) are done
       only when a form sent by POST named them, which the central check has then found the session's token
       on. An address that names one shows the list of users and does nothing.
     - The link "Delete" in the list is a small form with a button; the question before it is the same.
     - This is the first page done so; the others follow one at a time, and the confirmation step for
       addresses from other sites stays until the last has.
138. **A pending edit is accepted or taken back only by a form.** `edit_changes.php`, the list of edits that
     wait for a moderator, did all four of its actions (`accept`, `undo`, `acceptall`, `undoall`) from links.
     - The page reads its action only from a form sent by POST; an address that names one shows the list and
       does nothing. Each link is a small form with a button, and "undo all" asks the same question first.
     - Not done here: the "accept all" and "undo all" entries in the menu of a record's own page (person,
       family, source, media, note, repository) are still links to that page with `action=accept` or
       `action=undo`. They are menu entries, not text on the page, and are the next page of this work.
139. **A record's page accepts or takes back its edits only by a form.** The six record pages (person,
     family, source, media, note, repository) and three charts (ancestry, descendancy, hourglass) did
     `action=accept` and `action=undo` from the address; "accept all" and "undo all" in a record's menu were
     links to it.
     - `record_action_asked()` gives a controller its action: `accept` and `undo` count only when sent by
       POST, and in an address are dropped. Every other action of those pages is read as before.
     - A menu entry cannot hold a form, so the footer of every page a signed-in reader gets holds one hidden
       form, `post_action_form`, and `post_action(url, action)` in `phpgedview.js` sends it. Being a form in
       the page, it goes out with the session's token like any other. The two menu entries call it.
     - The same form is there for the links still to be done (removing a favourite, deleting a tree).
     - Without JavaScript the two menu entries do nothing; the list of pending edits (138) does the same
       work with plain buttons.
140. **A tree is deleted, or made the default, only by a form.** `editgedcoms.php` deleted a whole tree from
     a link, `action=delete&ged=…`, and its form for the default tree was sent by GET.
     - Both actions are read only from a form sent by POST. "Delete" asks the same question and then sends
       the footer's form (139); it could not be a form of its own, because the list it is in is one.
     - After deleting, the page stopped at its redirect in name only: the rest was still made with the deleted
       tree in its list, and PHP 8 complained about the settings it no longer had. It stops there now.
141. **The home pages change something only by a form.** `index.php` removed a favourite, a message or a
     news item from a link, and took `addfav` from the address as readily as from its forms.
     - Its four actions that change something (`addfav`, `deletefav`, `deletemessage`, `deletenews`) count
       only when sent by POST. The nine "delete" and "remove" links in the blocks ask their question and
       then send the footer's form (139); the form that deletes the ticked messages is sent by POST.
     - Not done: "add to favourites" in a record's menu is still a link to that record's page. Adding a
       favourite by address loses nobody anything, so it waits for the menus to be reworked.
142. **The editing window changes a record only when sent by POST.** `edit_interface.php` read its action
     from the address or a form alike. Its forms were all sent by POST already, but deleting a fact, a
     person, a family, a source, a note or a repository, and pasting a copied fact, were windows opened on an
     address: the record was changed for any editor who followed that address while signed in.
     - The 26 actions of that window that change something without asking anything more count only when
       sent by POST; in an address they are dropped and the window opens empty.
     - `post_action_window(url, action, features)` opens the window and sends the footer's form (139) into
       it; the seven `window.open` calls use it. The footer of the small windows holds that form too.
     - Not in the list, because one address both shows their form and takes it: `addmedia_links` and
       `mod_edit_fact`.
143. **A session has its token before any page can close it.** The token was first made as a page went
     out, when its forms were given it. The home pages and the pages of a person, a source, a note and a
     repository close the session before they print anything, so a token first made on one of them was in
     its forms and never kept: after signing in, every form sent from those pages was refused until some
     other page had kept a token. Found by sending the footer's form (139) from a real browser; the checks
     with curl had always fetched their token from the sign-in page, which keeps it.
     - `session.php` gives the session its token where it starts holding pages back for it.
     - Known and left: a signed-in user who sends the sign-in form with a wrong password is signed out, and
       the page that follows raises a warning in the log about a session setting that is gone.
144. **The media manager and the message window change something only when sent by POST.** `media.php`
     deleted a file, removed a media object, moved a file between the open and the protected folder and made
     thumbnails from links; `message.php` deleted a message from an address.
     - The eleven actions of `media.php` that delete, move or make something count only when sent by POST;
       in an address they are dropped and the list is shown. Its six links send the footer's form (139).
     - `message.php` deletes only when sent by POST. Nothing in the program opens that address any more (the
       home page deletes messages itself, 141); the JavaScript that did is changed all the same.
145. **A button for reporting a problem.** Asked for by the first site: its members are not at home with
     computers, and a problem reached the administrator only when somebody phoned. A site can now offer
     every signed-in user a button in the lower corner of each page: one box, one large button, large text.
     - Off until a site turns it on (`PROBLEM_REPORTS` among the site's choices). The site may name whom the
       reports are told to (`PROBLEM_REPORT_NAME`: the button then says "Send to" and the name) and give a
       picture for the button (`PROBLEM_REPORT_PICTURE`, a path among the site's own files). The name and
       the picture are the site's, in its database; none is in this repository.
     - A report is a message of the program from the user to the tree's contact for technical help
       (`problem.php`, `YooperGEDView\Feedback\ProblemReport`): kept, mailed or both as that contact has chosen
       for their messages, by the mail the site already sends. Nothing goes to anyone else or to another site.
       It carries the words, the page they were typed on and the browser's name, all in the message's text:
       the program's own place for a message's page is left out when an administrator is the sender. The page and the browser are
       what the browser said: an address that is not a plain page of this site is left out.
     - Only a signed-in user, only by POST with the session's token. No limit on how many: the same user can
       already write any number of messages to the contact on the message page.
     - What was typed is kept in the browser's window until it is sent, so closing the box or going to another
       page loses nothing; an answer that is not the page's own word "sent" counts as not sent, and the words stay.
     - The button is new code in `app/` (`includes/problem_report.php`, `js/problem_report.js` and `.css`),
       because the footer is still printed there; it moves with the footer in Phase 5.
     - Not done: the small windows (editing, messages) have no button; a picture outside `media/` is handed
       to anyone who asks for its address.
146. **The list of messages shows a subject and a sender as text.** The block of a user's messages on their
     home page printed the subject and, for a sender who is not a user, the address as they were stored, and
     put the subject into the "Reply" link's line of script. The message page takes a subject unchecked, and
     a visitor can write to a tree's contact: so anybody could write part of an administrator's home page.
     Found while building the button of 145, whose subject is the first line somebody typed.
     - `blocks/user_messages.php` escapes the subject and the address for the page, and gives the subject to
       the script as a string of JavaScript, escaped for the attribute it is in. PhpGedView 4.3.0 has the
       same hole.
     - Not done: a reply to a subject that holds `<`, `"` or `%` opens an address the check for break-in
       attempts refuses, as before.
147. **A record is known by the ID it has, whatever case it was asked for in.** Reported by the first site:
     a user could not add a fact to their own record. `find_gedcom_record()` finds I123 for "i123", on purpose,
     but the code after it compares IDs letter for letter, and the forms for an account store the linked record
     as it was typed. So the editing window found the record and refused it ("Privacy settings prevent you
     from editing this record"), and an account that held the lowercase ID was not treated as that person by
     the privacy rules: a user limited to close relatives was not shown their own record.
     - `record_id_as_stored()` turns an ID into the one the record has. The editing window does that to the
       person and the family it is asked for; `session.php` does it to the signed-in user's own record and
       the record their charts start from, at the cost of one query a page for a user who has them.
     - Accounts that hold lowercase IDs need no change and are not rewritten.
     - Not done: the other pages still take an ID as asked. The pages of a record show it either way; any that
       compares letters will show less than it should, not more.
149. **A favourite is removed by a button one can see.** Reported by the first site in a user's words:
     "there is no delete from my favorites". There was: the word "Remove" in the smallest type the themes
     have, above the corner of each box, 34 by 10 pixels on the reporter's screen.
     - In both favourites blocks it is a bordered button in ordinary type that says "Remove from Favorites".
       It asks before it removes, as before, and sends the footer's form (141).
     - The look is set on the link itself, so it is the same in the five themes; it moves to the style sheets
       with the templates of Phase 5.
148. **The place fields ask for no suggestions.** Reported by the first site: an error in its log each time
     somebody typed in the parts of a place while adding or editing a fact. Those fields asked
     `places/getdata.php` for a list as one typed. That script was a page of its own outside the program: it
     called a function it never loaded, read files whose names it built from the request, and looked for
     lists of places (`places/USA/` and the like) that are not in this program. Since the front controller
     (136) its address is not found.
     - `places/getdata.php` and `places/acdropdown.js` are removed, and the fields no longer name them.
       Nothing is lost that worked: no list was ever served.
     - Not done: suggestions for places from the tree's own places, which the search box next to the field
       already offers.
150. **A message without a readable date is not dated today.** Reported by the first site: messages from
     2008 and 2009 on a home page showed the minute the page was opened as the time they were sent. The list
     put the present time where a message had no date stored, and gave a date it could not read to the
     formatting as "false".
     - `blocks/user_messages.php` shows such a message with what is stored for it, as text; for none, nothing.

151. **The answer to a report is shown where the report was written.** Asked for by the first site: a member
     who was told to click the button for a problem is not at home on the page of messages either, so the
     contact's reply waited there unread.
     - A reply to a report is still a message of the program, written from the list of messages with its
       Reply link, and it stays in that list. Nothing new is stored but one number per user: the last answer
       they said they had read (`problem_report_seen`).
     - `YooperGEDView\Feedback\ProblemAnswer` picks the answers out of a user's messages: the subject of a
       report with "RE:" before it, from the tree's contact or an administrator. Who sent it is what makes it
       an answer: any user can send a message with any subject, and only those words appear as the contact's.
     - The button then says there is an answer, and the box shows it above the place to write, as text, with
       one button to put it away. `problem.php` takes `action=seen` for that and marks nothing as read that
       was not shown.
     - Limits: an answer is shown only if it is kept on the site, so a user who has chosen mail only for
       their messages gets it by mail and not in the box; a reply the contact sends from their own mail
       program is not a message of the site at all.

152. **The Reply link under a message is addressed to its sender.** Found on the first site's trial: a reply
     written from the list of messages was sent to nobody. The link gave the page for writing a message the
     sender's number, and that page knows a user by name. PhpGedView 4.3.0 has the same two lines.
     - `blocks/user_messages.php` and the same list in `class_stats_ui.php` give the link the sender's user
       name, put into the script as text, as the subject is.
     - `reply()` in `js/phpgedview.js` encodes the name and the subject for the address: a "#", "&" or "+"
       in either cut the subject short or changed it.
153. **The picture on the reporting button is handed out by the page behind it.** Found on the first site's
     trial: the picture was kept in the media folder, the one place that outlasts a new image of the program,
     and there a file is only for those who may see a record it belongs to. It belonged to none, so
     administrators saw it and members got the picture of an error instead.
     - `problem.php?action=picture` sends the file the site's choice names to every signed-in user, and to
       nobody else; the button's `<img>` points there, wherever the file is kept. Its address in the media
       folder stays as closed as any other.
     - It is sent only if it is a gif, jpeg, png or webp picture of no more than two megabytes, under the
       type it has. A file that is missing or is no picture is left out of the button.

154. **Keywords in a home-page block of HTML are replaced again, and its list of messages is text.** Found
     while closing a gap left by decision 146. The advanced HTML block replaces keywords (`#totalIndividuals#`,
     `#userMessages#` and the like) by calling the method of that name; the call was written in a way PHP 5
     and PHP 7 read differently, so since Phase 1 no keyword was replaced and the block printed warnings.
     - `class_stats.php` calls the method named by the keyword (`$this->{$tags[$i]}()`). The same spelling in
       `getAllTags()` and `getAllTagsTable()` is left: nothing calls them.
     - With keywords working, `#userMessages#` reaches a second copy of the list of messages, which put a
       message's subject into the page as it was. `class_stats_ui.php` now shows the subject, the sender's
       address and the date as `blocks/user_messages.php` does (decisions 146 and 150). The two had to come
       together: mending the keywords alone would have opened what their being broken had closed.
155. **Signing out and "add to favourites" are sent by a form.** The last two of the links that changed
     something (decision 38). `?logout=1` in any address signed the reader out, so a page on another site
     could do it by naming that address as a picture; a record's address with `action=addfav` added it to the
     reader's favourites.
     - A reader is signed out only when `logout=1` comes by POST, which carries the session's token. The
       link at the top of each page sends the footer's form (139); the sign-out block was a form already.
     - `record_action_asked()` (139) takes `addfav` by POST only. The entry in a record's menu, the one in
       the favourites menu and the list of favourites at the top of the page send the footer's form, to an
       address that no longer carries an action over from the one the page was asked for.
     - Without JavaScript the sign-out link does nothing; the sign-out block on the home page still works.
     - Not done: the confirmation step of decision 38 stays until every page has been gone through for
       actions an address can still start.

156. **The first release, under the program's own name.** Decided by the owner: with the first tagged
     release the program stops calling itself PhpGedView.
     - Version `5.0.0-alpha.1`, tag `v5.0.0-alpha.1`, named "Personal Home Peninsula". An alpha, because the
       rebuilding of Phase 3 is ahead and addresses and storage may still change. `CHANGELOG.md` lists what a
       release holds.
     - `includes/session.php` gives the name (`YooperGEDView`), the number and the program's address. The
       constants keep PhpGedView's names (`PGV_PHPGEDVIEW`, `PGV_VERSION`): the inherited code asks for them
       all over, and they go with that code in Phase 3. So the name is what the program writes into page
       titles, the administration page, GEDCOM files (`1 SOUR`), calendars and reports.
     - A tree notes the version that imported it (`pgv_ver`); nothing reads that note, so trees imported
       before keep "4.3.0" there and need nothing done.
     - Left as PhpGedView's: the copyright notices (the licence asks for them), the texts in the language
       files, the logo in the footer and the links to PhpGedView's wiki. They change with the pages
       (Phase 5).
     - The test of the two-step page said "no https:// anywhere on the page" to mean "nothing is fetched from
       elsewhere". With the program's address now an https link in the footer, it says what it means: no
       element or style loads from another site, by either scheme.

157. **A plain wordmark until the program has a look of its own.** Decided by the owner after the first
     release: the pictures still said PhpGedView at the top and the foot of every page.
     - The two header pictures (`themes/standard`, `themes/ocean`) and the four "powered by" marks
       (`images/` and three themes) are redrawn as the name in plain bold letters, in each theme's colours and
       at the sizes the pages reserve. Nothing else about the pages changes. This replaces what decision 156
       left as PhpGedView's logo.
     - The pictures were drawn with PHP's GD and the DejaVu Sans typeface; the short script that drew them is
       not kept, since the look they stand in for is to be replaced.
     - A theme of the program's own, a bold one, is on the roadmap (Phase 5); these pictures go with it.
     - The link "Version … changes" on the administration page opens PhpGedView's own list of changes, which
       ends with its 4.3.0; with the program's number now 5.0.0 the link says whose list it is.

158. **The English texts name the program as YooperGEDView.** Asked for by the owner after decision 157: the
     page titles, mail subjects, help and administration texts in `app/languages/*.en.php` said "PhpGedView"
     for this program, and now say its name. Left as they were: the file headers, the texts that mean the
     original project (its home site, its developer team, its translations forum, the list of changes up to
     4.3.0), and the abbreviation "PGV". The help entry on what the program is says it is built on PhpGedView
     and keeps the credit to its author. The default news text no longer links to phpgedview.net. A new tree's
     home link defaults to "About YooperGEDView" and the program's own page; a tree that already exists keeps
     the text and address stored in its settings, which its administrator changes there. The other languages'
     files are not changed: they are inherited as they are, and only English is maintained.

159. **The first release takes in the wordmark and the renamed texts.** Asked for by the owner: the tag had
     not yet been made when decisions 157 and 158 were merged, so `CHANGELOG.md` lists them under
     `5.0.0-alpha.1` and has no "Not yet released" section. The tag `v5.0.0-alpha.1` goes on the commit
     that carries this entry, or a later one, and the release is dated 2026-12-06.

160. **A place lookup that gets no answer gives no suggestions, and no error.** Found by the owner on the
     live site: with "Use Geocode database" on, a place the tree does not know is asked of an outside
     service, and when that service does not answer the field showed "Trying to access array offset on
     null". PhpGedView read whatever came back as a list of places.
     - `YooperGEDView\Place\GeoNamesPlaces` reads the answer and gives no places for anything that is not
       a list of them; the second lookup (with a key) checks its answer the same way in place.
     - Both requests give up after five seconds, so a service that hangs does not hold the page.
     - The test site's server cannot reach another site, so the test tries exactly the case that failed.
     - Not decided here: whether the lookups stay. The first sends what is typed in a place field to
       another site without encryption, to an address that now refuses requests without an account, so it
       can give no suggestions as it is. Turning the setting off loses nothing; taking the lookups out is
       the owner's decision.

161. **"Close Window" closes the edit window whatever became of the page behind it.** Reported by the
     owner through the site's reporting button: after adding a fact, the close link did nothing. The link
     first tells the page the window was opened from to show the change, and only then closes; when that
     page had been closed, or showed another site's page, the first step failed and the second never ran.
     On a tablet the edit window is a tab of its own, and the page behind it is easily closed.
     - `edit_close()` in `edit_interface.php` tries the first step and closes either way.
     - Tried in a browser with the page behind open, closed and elsewhere: before, the window stayed in
       the last two; now it closes in all three. The smoke test holds that the page carries the guard; it
       has no browser to click with.
     - Not changed: the other windows that paste a value into the page behind them (`openerpasteid`),
       where there is nothing to do without that page.

162. **No page carries the id of its session.** Found on a running site while a report was traced: every
     page wrote the session's id into its script, and the windows the page opened (edit, message, media
     link) had it in their address, so it stood in the web server's log and in the Referer of whatever such
     a window loaded next. The id is what a signed-in session is known by.
     - The page's `sessionid` variable is now empty. The session has been kept by its cookie alone since
       `session.use_only_cookies` was set, so nothing read the value from an address: no window loses its
       session by this.
     - The addresses keep an empty `PHPSESSID=`; taking the 29 mentions out of the inherited scripts is not
       worth the change.
     - A test asks four pages as a signed-in administrator and looks for the id of that session in them.
     - For a site that ran before this: the ids in its old logs die when their sessions end, at sign-out or
       when the session runs out. Signing out once after the update ends the current one.

163. **The "another site" notice says why in the site's log.** The owner met the notice of decision 38 on
     their own site after saving an edit, with nothing from another site involved, and the web server's log
     could not say what the browser had sent. The notice now writes one line to the site's own log: the
     page's name and the browser's Sec-Fetch-Site, -Mode, -Dest and -User headers, and whether the Referer
     was this site's, another's or not sent. No address is written, neither the one asked for nor the one
     come from, and a header that is not a browser's short word is written as "unusual".
     - Nothing about when the notice is shown is changed: the cause is not yet known, and a guess would
       open what the notice guards. The next time it appears, the log line decides.

164. **Place names from GeoNames, turned on by each site with an account of its own.** Decided by the
     owner after decision 160: the lookup is worth having, and each site that wants it enables it with its
     own key. As inherited it asked GeoNames at an unencrypted address and without an account name, which
     that service does not answer.
     - A tree setting more, `GEONAMES_USERNAME`: the owner's account name at geonames.org. "Suggest place
       names from an outside service" (`USE_GEONAMES`, off on a new tree) still turns the lookup on; with it
       on and no account name and no Google key, nothing is asked of anyone.
     - `YooperGEDView\Place\GeoNamesLookup` asks at the service's encrypted address, sends nothing shorter
       than three letters and no more than a hundred, and reads the answer with decision 160's class. The
       account name is kept as letters, digits, ".", "_" and "-" only, so nothing typed there can reach the
       stored settings or the request as anything else.
     - The Google lookup that PhpGedView already had (a key of the owner's) stays as the second choice, now
       also only when the setting is on and three letters are typed; before, a key alone turned it on.
     - The labels and help say what is sent to whom, and that a place field is not for a street address.
     - Tested without the service: the unit tests hand the class a stand-in for the request and hold what is
       asked and when nothing is; the smoke test holds the setting and the page with a service that does
       not answer. Not tested: an answer from the real service, which needs an account; the first site to
       turn it on does that on its trial.

165. **Every reported problem is kept in a bucket until it is dealt with.** Asked for by the owner, after
     reports sent with the reporting button turned out to be waiting unread in a mailbox: a report was a
     message to the site's contact and nothing else, and a message is gone when its reader deletes it.
     - Each report that is passed on is also added to `problem-reports.jsonl` in the site's index folder,
       beside the log: a file that only grows, one line a report and one line for each report dealt with,
       readable by its owner only. A bucket that cannot be written to costs the reporter nothing.
     - `bin/yooper reports` lists what waits (`--all`: everything); `bin/yooper report-done <number> <note>`
       ticks one off and notes it in the site's log.
     - What users wrote may name people, and stays on the site. `--technical` is what may leave it for
       whoever mends the program: the number, the time, the page without what was asked of it, the browser
       and how much was written. `--json` is for a script that collects from more than one site.
     - A log grab, asked for by the owner in the same breath: each report carries the lines of the site's
       own log (`pgv-*.log`) from the 15 minutes before it, 60 at most, taken as the report is made
       (`LogExcerpt`). That log holds the program's errors with file and line, so the error a user saw is
       beside their words. The lines name users and addresses and stay in the bucket; the technical view
       keeps only the program's errors and its notices about a request, with the time of day.
     - How the work goes: the site's keeper runs `reports`, passes the technical view on with their own
       summary of each report's words, and runs `report-done` with the version that mended it.
     - Not done: reports made before this are messages only; nothing shows the bucket on a page; the web
       server's own log is not grabbed, since the program cannot read it.

166. **The texts of pages that are gone are gone too.** Left over from Phase 2: the language files still
     held the words of the pages and features removed since Phase 1.
     - 167 texts are removed: the web installer and its checks of the server, the copying of users between
       sites, the language editor, the module administration, the links to remote sites, the page that
       showed PHP's settings, the download of the settings file, the help for the database settings a form
       once took, the names of databases no longer supported, the mailed-password texts
       (`mail04_line03` to `05`, `pwreqinfo`) and those of signing in with the browser's own box.
     - How they were found: a text whose name stands nowhere in `app/` but where it is given, and whose
       name is not put together as the program runs. Only texts that belong to something removed were
       taken; some 570 others that are named nowhere (lists of relationship names, kinds of media, help
       texts looked up by name) stay, since a name can be built at run time.
     - The note that uploaded files stay in a folder the web server serves is struck from the list below:
       decisions 112 and 113 dealt with it.

167. **Pages that never asked who was asking.** Found while going through every page for actions an address
     can still start (the last open line of Phase 2): several pages had no check of their own at all, which
     no token mends. A site that puts everything behind a sign-in was open in these ways to its members
     only; one that shows a tree to visitors, to anybody.
     - `checklang.php` is deleted. It rewrote the language files for any visitor who named a language in
       the address, and it was a translator's tool for a program that is English only now.
     - `faq.php`: the questions were added, blanked, deleted and moved by anybody, signed in or not. Only
       the tree's administrators change them now, and only by a form sent by POST.
     - News, favourites, messages and home-page layouts each belong to a user or to a tree, and the pages
       took the number or the name from the request and changed whatever had it. `Ownership` is the one
       rule now: a user's things are that user's, a tree's are its administrators'. It is asked before a
       news item is saved or deleted (`editnews.php`, `index.php`), a favourite added to a tree's list or
       removed, a message deleted (`index.php`, `message.php`) and a layout saved (`index_edit.php`).
       `editnews.php` and `index_edit.php` save only what a form sent by POST.
     - `inverselink.php` linked a media object to any record the reader could see; being an editor is
       needed again, and the form is sent by POST.
     - **An export was made with whatever rights the request named.** The clippings cart and the GEDCOM
       download offer the tree "as a visitor sees it", "as a member", "as an administrator"; the forms greyed
       out what was above the reader's own and the pages took whichever was sent, so a member could have
       living people exported as an administrator sees them. `ExportRights` gives nobody more than their own.
     - `themechange.php` sent the reader on to any address named in the request, another site's too, and
       kept the theme for a signed-in reader on a plain address. It goes back to this site's pages only, and
       a signed-in reader's choice is sent by the menu as a form. A visitor's choice lasts for the visit and
       still comes by address.
     - `imageflush.php` took any name and forgot what the session kept under it, the form token among it;
       it takes the names the fan chart makes. `find.php` no longer writes a thumbnail for a file named in
       the address: nothing in the program asked for it, and any visitor could.
     - `message.php` never read which message it was to delete, so that action did nothing; it reads it now.
     - Not done here, and next: the actions that are checked properly but still start from an address
       (the sign-in page, the tree administrator's pages, the editing pages).

168. **The sign-in pages act only on a form.** `login.php` and `login_register.php` took their action from
     the address when no form named one.
     - `login.php?action=login` had no name and no password to try, but trying began by signing out whoever
       was signed in, and ended as a failed attempt counted against the reader's address: another site
       could sign a reader out with a picture's address (what decision 155 closed for `?logout=1`), and with
       fifty of them have sign-in refused from that address for a while. `action=code` did the same to a
       user half-way through a two-step sign-in.
     - `login_register.php?action=requestpw&user_name=...` mailed a password link to that user and ended
       the link they already had.
     - Signing in, the one-time code, asking for a link, setting a password, making an account and
       confirming one are now done only when a form sent by POST names them. The addresses that show a
       form (`pwlost`, `register`, `resetpw`, `userverify`) work as before.

169. **A tree's administrator acts by forms.** The pages for importing a tree, its settings, writing its file
     and banning addresses each did their work from an address as readily as from a form.
     - `uploadgedcom.php` read every step of the import from the address or the form alike: an address
       could empty a tree and import it again, delete a tree and a file named beside it, write a new GEDCOM
       file over one, or rewrite a tree's file. All its steps are forms but the first, so what is not sent
       by POST is now left only what shows a form (`action`, `GEDFILENAME`, `verify`, `import_existing`,
       `step`, `error`).
     - That first step comes by address from the tree's settings page, which sends the administrator on
       after its own form was saved. What it asks for (use the uploaded file, add the file, make a new
       tree) is left in the session, to be used once, and is no longer read from the address.
     - `editconfig_gedcom.php` saves, uploads and unpacks only when sent by POST. An address could make a
       tree, change a tree's title, or unpack a zip file already on the server.
     - `export_gedcom.php` writes a tree's file from the database only for a form; the two links that open
       it send the footer's form into the new window (`post_action_window`).
     - `manageservers.php` reads its action from its own forms only. An address could ban the
       administrator's own address or lift a ban.
     - `downloadgedcom.php`: the form is sent by POST, and the zipped copy, which is left in the index
       folder to be fetched, is made for the form only. A plain download is still had by address: it is a
       read. The stand-in user the inherited code makes for it and deletes again goes with the privacy
       service of Phase 3.
     - Left as it is: the list of users gives an account whose language is not one the program has the
       site's language as the list is shown (`useradmin.php`). The address does not steer it: there is one
       language.

170. **The editing pages save only what a form sent.** The editing window was done in decision 142; these
     were left.
     - `edit_quickupdate.php` saved on an address: a person's name, a new fact, an address, a new spouse,
       child or parents. Any signed-in user reaches the form for their own record where a tree allows it.
     - `addmedia.php` made, rewrote and deleted a media object, and renamed its file, from an address.
     - `message.php` sent a message from an address. PhpGedView's two guards, a switch in the session that
       looking at the form sets and the word "message.php" somewhere in the address come from, are not the
       session's token; an administrator's browser could be made to write to every user.
     - Each now acts only when a form sent by POST names the action, and shows its form otherwise.
     - `edit_interface.php`: copying a fact to the clipboard joins the actions sent by POST (the link sends
       the footer's form into the window), and the hook for a module's own editing takes a module's name
       and nothing else: `mod=../media` made the editing window run the media manager inside itself.
     - **Search and replace** asked whether the reader may accept changes by looking at the form's field
       alone, so `search.php?action=replace` with the rest in a form passed for anyone. It asks now
       wherever the name is put, and replaces only for a form that names it.

171. **The "continue?" step for arrivals from other sites is gone; a test holds what replaced it.** Decision 38
     stopped a signed-in visitor whom another site sent to an address with parameters, because many pages
     changed things on a plain link. Decisions 137 to 155 and 167 to 170 took those links away one page at a
     time. What says that none is left is a test, not a reading of the code.
     - `tests/address-changes-nothing.php` signs in as the administrator and asks for every page on the
       list of pages by address: once with the names the pages take, and once for every action, type and
       check word the page's own code and its controllers name. It then compares every row of every table
       and every file in the index and media folders with what was there before, and fails on any
       difference, and when the administrator is no longer signed in. The smoke test runs it on a copy of
       its site as it stands late in the run, with news, messages, favourites and pending edits to lose.
       A page that is added is on the list, so it is asked too.
     - Left out of the comparison, each because the address does not steer it: the page counter; the time
       a user was last seen; the time the reminder of pending edits last went out, and that mail itself;
       whether a person is alive, which is worked out from the record and kept; the caches and thumbnails;
       the logs. The list of users gives a user without a language the site's (decision 169).
     - What an address still changes, and may: the reader's own session. Which tree is shown (`ged=`), the
       language, whether help links show, the people on the timeline and lifespan charts, the choices on
       the statistics plot, the clippings cart and the choices of the export. Another site can set these
       for a reader who follows its link. None is kept after signing out, none gives or takes a right,
       and each is what a bookmark or a link in a mail is expected to do.
     - The step itself, `CrossSiteRequestPolicy` and the log line of decision 163 are removed. The notice
       met the owner on their own site with nothing from another site involved (decision 163); that
       cannot happen now.
     - The technical view of a problem report (decision 165) kept the notice's log line beside the
       program's errors; it keeps the errors.
     - Signing out stays a form (decision 155), and every request other than a read still needs the
       session's token.
     - The test's site has a log of its own. Addresses nobody would write end in PHP errors on some
       inherited pages (see "Found on the way"); the main site's log must still be clean.

172. **The second release, `5.0.0-alpha.2`, closes Phase 2.** Everything listed as not yet released since
     alpha.1 goes into it, the security fixes of decisions 167 to 171 first among them. The tag
     `v5.0.0-alpha.2` goes on the commit that carries this entry. No database or settings change that a
     site has to make by hand.

173. **A save is all or nothing, and a date the index cannot hold is left out of it.** Reported by the
     owner on the live site, the day alpha.2 went on it: adding a fact to a person's record ended in
     "Access Denied" and then "Unable to find record". The web server's log held one error: a year out of
     range for the column `d_year`.
     - Saving a record deletes its rows (the record, its names, dates, places and links) and writes them
       again from its text. The dates were written before the record's own row, with no transaction, so the
       error left the person with no row and no names; families still named them.
     - The index of dates holds a year from -32768 to 32767 and day numbers up to 16777215 (`SMALLINT`,
       `MEDIUMINT UNSIGNED` on MariaDB). A date typed as one number is read as that year. Such a date is
       kept in the record as typed and left out of the index (`DateIndexRow`), as a date the program cannot
       read already is: it is not on the calendar or in a search by date.
     - `update_record()` runs in a transaction: on any error the rows are as they were and the error is
       shown as before. An edit that fails this way is not saved.
     - The smoke test runs on SQLite, which keeps any number in any column, so one check saves such a date
       and looks for the person and for oversized rows, and another makes the failure with a trigger that
       refuses one date, on the copy of the site the address sweep uses. Both fail without the fix.
     - Not done: the editing forms still take such a date without a word. The live record is repaired from
       the backup by the site's keeper, with the owner.

174. **Correction to 173: on MariaDB a save is not all or nothing yet.** Found while writing the work briefs
     (`docs/NEXT.md`). The program makes its MySQL and MariaDB tables as MyISAM (`$DB_ENGINE` in
     `class_pgv_db.php`, inherited), and MyISAM ignores transactions. The transaction of decision 173 was
     tested on SQLite, where it holds. The first site's record tables are MyISAM, so there only the other
     half of 173 protects a save: a date that does not fit is left out of the index, which was the one error
     known to stop a save.
     - Nothing in the program is changed by this entry. The tables become InnoDB in the second step of
       "Next" in the roadmap, after the smoke test runs on MariaDB, so that the change is tested where it
       matters.
     - Until then another value MariaDB refuses could stop a save halfway as the date did. The third step
       goes through the columns for those.
     - What this cost: a claim in the changelog and to the owner that was true only of the test database.
       The briefs now say to show a check failing and passing on the database the sites run on.

175. **The smoke test runs on MariaDB too, and what it found.** `SMOKE_DB=mariadb tests/smoke.sh` runs every
     check with the three test sites on MariaDB; the CI job `smoke-mariadb` does it on MariaDB 11.4 in its default,
     strict `sql_mode`, beside the SQLite job. The helpers open "the test site's database" through
     `tests/database.php`, and `tests/sql.php` runs the statements `smoke.sh` used to run inline. No check means
     something on one database only.
     - *Found and fixed: two-step sign-in could not be turned on on MariaDB.* The ten recovery codes were kept as
       whole SHA-256 hashes, about 670 characters, in a user setting of 255; strict mode refused it and the page
       ended in a PHP error, after the key had been saved. They are kept now as the first 20 hex digits of each
       hash (231 characters). A code has about 33 bits of chance, so 80 bits of its hash give away nothing the
       whole hash would not. Codes kept whole, as on an SQLite site, are still good.
     - *Found and fixed: a save that fails halfway was not undone on MariaDB* (decision 174). The check failed
       there before the change ("person rows: 0, names: 0") and passes after. New tables are made InnoDB
       (`$DB_ENGINE` in `class_pgv_db.php`, one line, the first half of the second step of "Next"). Tables a site
       already has stay MyISAM until that step converts them, so on the live sites a save is still not all or
       nothing.
     - The test databases are given utf8mb4 as their default, which every site has once `upgrade-from-pgv` has
       run. Left at a server's latin1 default, a list page failed on a letter outside latin1 (see "Found on the
       way").

176. **The tables are InnoDB.** Schema step 22 (`db_schema_21_22.php`) converts every table of the site that is
     not InnoDB, one `ALTER TABLE … ENGINE=InnoDB` at a time, with `YooperGEDView\Database\TableEngines`. It runs
     on the first page after the update, like every schema step; on SQLite it does nothing. Since decision 175
     new tables are made InnoDB already. With this, a save that fails halfway is undone on MariaDB too, which
     is what decision 173 meant and decision 174 said it did not yet do.
     - Only tables whose names start with the site's prefix are converted; another program's tables in the
       same database are left alone. A converted table is not looked at again, so an interrupted first page
       picks up where it stopped. Not in a transaction: `ALTER TABLE` commits anyway.
     - Nothing in the inherited schema needs MyISAM: no `FULLTEXT` index, and every `AUTO_INCREMENT` column is
       a primary key on its own. InnoDB allows longer index keys than MyISAM, so every index that fitted fits.
     - A moved site gets the same on its first page. The smoke test makes its old site MyISAM, as PhpGedView
       did, and checks after the move that no table is left otherwise; `tests/reference/moved.sh` checks the
       same on 4.3.0's own database.
     - Converting rewrites each table and locks it while it lasts: for a tree of a few thousand people,
       seconds. The changelog tells the keeper to take a backup first.

177. **Text longer than an index column: the record keeps it, the index keeps what fits.** The first part of
     the third step of "Next" (`docs/NEXT.md`, brief 3): the columns that index what a record holds. Sent one
     character too many through the raw edit on MariaDB in strict mode, these ended the save in a PHP error:
     `places.p_place` (150), every column of `name` (255: the forms of a name and the lists of soundex codes,
     which many name parts make long), `dates.d_fact` (15, a tag of one's own), `media.m_titl` (255) and
     `sources.s_name` (255, which fails in `name` first). SQLite kept them all. Since decision 176 the record
     was left as it was, but the edit could not be accepted.
     - The rule, in `YooperGEDView\Tree\IndexText`: text is cut to what fits, counted in characters as
       MariaDB counts them and never inside one (`mb_substr`). A tag is not cut, since a cut tag is another
       tag: a date of a fact whose tag does not fit, and a name of a kind that does not fit, are left out of
       the index. A picture's extension longer than six is left out (`m_ext` is then empty); its title is cut.
     - Already so before, and left: a link (`link`, `remotelinks`) whose ID or tag does not fit is not indexed,
       because the inherited code ignores an error on that insert.
     - Not done here, for the next pull request: what is an identity or a thing of its own and must be refused
       on the form with a message rather than cut. These are a record's ID (20), a record's own tag
       (`other.o_type`, 15), and a picture's file (`media.m_file`, 255), which still ends the save in an error
       when longer. After them come the other tables (users, messages, news, blocks).

178. **A record's ID, its kind or a picture's file too long for its column is refused, with a message.** The
     second part of brief 3. These name the record itself or a thing of its own, so they cannot be cut as an
     index is (decision 177): a cut ID is another record, a cut file name another file. `check_gedcom()`, which
     every edit form passes through before an edit is kept, now refuses a record whose ID is longer than 20,
     whose kind (`0 @X1@ KIND`) is longer than 15, or with any `FILE` line longer than 255. The page says
     "Nothing was saved." and what is too long and how long it may be; the change log says the same.
     `YooperGEDView\Tree\RecordLimits` holds the rule.
     - Before, on MariaDB: the file name ended the accept in a PHP error (`media.m_file`). An ID or a kind too
       long was kept as a pending edit that could not be accepted.
     - Not done here: a GEDCOM file imported whole does not pass through `check_gedcom()`; an import is the
       fourth step of "Next". The other tables (users, messages, news, blocks) are the next part of this one.

179. **The other forms refuse what is too long for its column, with a message.** The third part of brief 3: the
     tables beside the records. Sent too much on MariaDB in strict mode, five forms ended in a PHP error: a news
     item's title (`news.n_title`, 255), a favourite's address and title (`favorites.fv_url`, `fv_title`, 255),
     a new user's name (`user.user_name`, 32; the user's settings then failed on a missing user), a user's
     first and last name, e-mail address and comment (`user_setting.setting_value`, 255) on the user page and
     on one's own account page, and a tree's title and file name (`gedcom_setting.setting_value`, 255).
     - These are things of their own, so the rule is the second of the brief's two: the form is refused with a
       sentence that says what is too long and how long it may be, and nothing is saved.
       `YooperGEDView\Form\FieldLimits` makes the sentence; each page calls it before it saves.
     - Found to be safe already and left: what a visitor reaches. A user name of any length at sign-in is cut
       to 64 for the record of attempts (decision 31's table); a visitor's message with a long sender or
       subject is refused by the message form's own checks; an address that asks for a person by an ID longer
       than 20 counts no hit, since no such record can be saved (decision 178).
     - Not looked at yet: the list of banned addresses (`ip_address.comment`), the site's settings page (which
       checks its own choices, decision 117), the audit log's text (`audit_log.action`, 500, written by the
       program) and the blocks' names. They are the last of brief 3.

180. **The last of brief 3: a ban's comment is refused when too long; the rest was safe.** The list of banned
     addresses and search robots kept its comment in `ip_address.comment` (255); a longer one ended in a PHP
     error on MariaDB and was kept whole on SQLite. It is now refused with the sentence of decision 179, and the
     address is not banned.
     - Looked at and left, as they already fit: the audit log cuts its own text to the column before it writes
       it; the blocks' names are chosen from a fixed list, never typed; the site's settings page checks each of
       its choices (decision 117).
     - With this, every form a person can send was tried with values one longer than their columns, on both
       databases, and none ends in an error halfway through a save. Step 3 is done.

181. **Accepting an edit is all or nothing.** The first part of brief 4. Accepting an edit wrote the record's
     rows (one transaction since decision 173) and then, in a second save, took the edit out of the pending
     edits. When the second failed, the record had changed and the edit still waited to be accepted; accepting
     all stopped at the first edit that failed, with a PHP error, and the edits accepted before it stayed
     pending too, since they were taken away only at the end.
     - What a person expects if it stops halfway: the edit is either accepted (record changed, no longer
       pending) or not (record as it was, still pending), and the page says which. Accepting all saves every
       edit it can; one that fails stays pending and is named on the page.
     - `accept_changes()` now runs the inherited steps in one transaction with the removal of the pending
       edit (`YooperGEDView\Database\Transaction`, which joins a transaction already open, so a linked edit
       accepted with it is part of the same one). The pending edits' store joins it too. The GEDCOM file is
       written only after the commit, so a failure leaves the file as it was. After a failure the pending
       edits are read again from the database, so the page and a later save see what is really there.
     - The review page catches the failure, logs the reason and says "Not accepted, and still waiting: I3.";
       the other pages that accept an edit at once (a user whose edits need no review) still end in an error
       when the save fails, as before, but nothing is half saved.
     - Not done yet (the rest of brief 4): deleting a record with its links, the media upload, the slices of
       an import.

182. **Deleting a record is all or nothing.** The second part of brief 4. Deleting a person changed each of
     their families (taking the person out, or deleting a family left with fewer than two people) and then
     deleted the person, each a save of its own; deleting a source, note or repository did the same with
     every record that pointed at it. A failure in between left some records changed and the record itself
     still there: for an editor whose edits are accepted at once, a family without its child and the child
     still in the tree.
     - What a person expects if it stops halfway: the record and the lines that point at it are all gone,
       or all as they were; for an editor whose edits wait, no pending edit is left for only part of it.
     - `delete_person()`, `delete_family()` and the deletion of a source, note or repository run in one
       transaction through `save_all_or_nothing()`, which `accept_changes()` uses too (decision 181). A save
       that throws or returns false is rolled back; the GEDCOM file is written after the commit.
       `Transaction::runUnlessFalse()` is the new part: the inherited code says "failed" by returning false.
     - `write_changes()` swallowed a failure to save the pending edits (it printed "ERROR 7" and went on, and
       `delete_gedrec()` did not look). Inside a larger save it now passes the failure on, so the whole save
       is undone; on its own it behaves as before.
     - A deletion that fails still ends in an error page, as before; nothing is half deleted. Merging two
       records (`edit_merge.php`) and deleting from the media page are not changed yet.
     - Left in brief 4: the media upload and the slices of an import.

183. **A long file name written over several lines is measured whole.** Decision 178 refuses a picture's file
     name longer than its column (255) on the form. The forms write a long value over several lines, the rest
     of it on CONC lines one level below, and only the first line was measured: a name of 259 characters sent
     with the media form went through, and on MariaDB the save then ended in a PHP error. `RecordLimits` now
     joins the CONC lines of a FILE before it measures it. Found while writing the check for the media upload
     (brief 4).

184. **A media upload whose record is not saved does not keep its files.** The third part of brief 4. The media
     form puts the file (and its thumbnail) in place first and writes the record after; when the record was
     refused or its save failed, the file stayed, named by no record, and sending the same picture again was
     refused because the file already existed.
     - What a person expects if it stops halfway: no picture, no file; or the picture with its file. A file
       on disk is outside any transaction, so the order stays (file first, record after) and what a failure
       leaves behind is taken away: `YooperGEDView\Upload\PlacedFiles` remembers each file the upload makes
       that was not there before, and removes them at the end of the request unless the record was saved.
       It runs at shutdown, so a save that ends in an error is covered too. A file that existed before is
       never touched.
     - The media record and the link from the person to it are one save (`save_all_or_nothing()`), so there
       is no longer a picture saved without the link that was asked for.
     - The page says "The uploaded file was not kept." and no longer "Update successful" after a refusal.
     - Not changed: the upload in the editing window (`edit_interface.php`) and the quick update. Both put a
       file in place for a record written later in the same request; the same guard fits them, with a check
       of their own. Left in brief 4: the slices of an import.
185. **A tree's import keeps each slice and each record whole.** The last part of brief 4. A large tree is
     imported over several requests, a slice of its file each, and the session says where the next one starts.
     - A slice is one transaction now, committed when the slice ends, just before the session records where
       the import has got to. A request that stopped halfway (a browser closed, a time limit of the server)
       left its records in the database, and the next request imported them again. On InnoDB it is also much
       faster: one commit for a slice instead of one for every row.
     - A record is a savepoint inside it (`YooperGEDView\Tree\ImportSlice`). The import writes a record's
       places, dates and links before its own row; when the database refused the row, the rest stayed behind.
       Now none of the record's rows is kept, the error and the record are shown as before, and the import
       goes on with the next record.
     - The tree's file is written again during the import from what was read, and copied over the old file at
       the end. A record that failed was left out of it, so the file lost the record for good (the copy in
       `.bak` aside). It is now written to the file as it was read.
     - An import that did not finish is plain to see, as the brief asked to check: the list of trees says "This
       GEDCOM has not yet been imported." and the tree's pages lead there. That was so already; it has a check
       now.
     - Not done: the tree's file is still written outside any transaction; after a request that stopped halfway
       it can hold the records of that slice twice until the import is run again to its end.
     - Found on the way, on SQLite only: after one statement is refused, the import's later uses of the same
       prepared statement fail with "bad parameter or other API misuse", so one refused date loses every later
       record with a date. Sites run MariaDB, which does not do this; left for later.
186. **The form that gives a person a further name shows no PHP message.** Found by the first checks of brief 5.
     - "Add new name" opens the name form with no name to start from, and `print_indi_form()` read the missing
       name as null; PHP 8 printed "Passing null to parameter #2 ($subject) of type string is deprecated" at
       the top of the form. The name is now read as empty text, as PHP 5 did; the form and what it saves are
       the same.
     - The form is in the list of pages the smoke test opens as the administrator, and `tests/edit-form.php`
       now fails when the form it fills in shows a PHP message: a person would see it even when the save works.
187. **The editing forms are tested the way a person uses them.** Brief 5, roadmap step 5.
     - `tests/edit-form.php` fills in any editing form as a browser does: every field the form holds, in its
       order and as often as it holds it, with the named ones changed; the parallel lists (`tag[]`, `text[]`)
       stay in step. It sends a list of several choices with nothing chosen as nothing, a file field as
       multipart with the file or empty, and can move a field before another as dragging an item does on the
       pages that reorder. It fails when the form shows a PHP message.
     - The smoke test uses it for every pair of the editing window and for the media form, on both databases:
       add a child, a spouse, a parent, a child with no other parent; link a spouse and a child already in the
       tree; add and edit a fact; add and change a name; a new source, shared note and repository; reorder
       children, families and pictures; delete a fact and each kind of record; add a picture. Each is accepted
       and read back from the database and from the pages a person looks at. The dates cover every form GEDCOM
       has; names include letters outside ASCII and an apostrophe; places have four parts.
     - Found: the add-name form's PHP message (decision 186), and in the helper itself, choices and ticked
       boxes not sent as a browser sends them.
     - Left: the reorder pages end in a fatal error when sent no order at all, which no page offers (two or
       more items are needed for the link to appear). An intermittent failure seen twice with three smoke runs
       at once on SQLite, in a deletion check and in a name check; both now report what they read.
188. **A tree can be checked from the command line; the repair waits for the saving service.** Brief 6.
     - `bin/yooper check-tree [<tree number>]` (`YooperGEDView\Tree\TreeCheck`) reads a tree's tables with plain
       SQL, without the program in `app/`, and reports: links to or from a record that has no row; a family's
       husband, wife or child with no row; names, dates, place links and media links whose record is gone; a
       media link to a media object that is gone; a person, family or source whose text does not start with
       its own ID; pending edits for a tree that is gone. Exit status 1 when anything is found.
     - Record IDs and tree numbers only, never names, record text or a tree's name: its output may be pasted
       into a pull request, and a tree's file is often named after the family.
     - IDs are compared without regard to case, as MariaDB compares them, so what the site itself resolves is
       not reported as missing.
     - `reimport-record` is not built now. It has to run the program's own save, which needs `app/` started;
       from the command line that takes a browser's variables set by hand. The owner chose to build it on
       Phase 3, step 4 (saving a record as one service) instead of making that start a supported one first.
       Until then a missing row is put back as decision 173's was, from a backup.
     - The smoke test runs it after every editing form (nothing found), takes a person's row away by hand
       (found where the family still names them, status 1), and puts it back (nothing found).
189. **A date the program does not read is kept as typed and named on the page after the save.** Brief 7.
     - `YooperGEDView\Tree\DateText::isRead()` says whether a date text is in a form GEDCOM 5.5.1 has: day
       month year, month year, year (with `B.C.` or a dual year such as `1731/32`); `ABT`, `CAL`, `EST`, `BEF`,
       `AFT`, `INT`, `FROM`, `TO`, `BET … AND …` and `FROM … TO …`; the calendar escapes `GedcomDate` knows
       (Gregorian, Julian, Hebrew, French, Hijri, Roman), with a month of that calendar; text in brackets, alone
       or after a date. Letters in any case and `.,-:;` as spaces, as `GedcomDate` reads them. A year has at
       most four digits: `GedcomDate` reads `20250612` as the year 20250612, which is the case this is for.
     - Every date typed on a form goes through `check_input_date()` (the edit, add and quick-update forms
       alike); that is where one not read is noted. The page that follows names each and gives two that are
       read (`12 JUN 2025`, `ABT 1890`). With "close the window after a save" on, the window stays open when
       there is something to say.
     - The save is not refused and what was typed is not changed beyond what `check_input_date()` already did
       (words of the site's language put in GEDCOM's). `valid_date()` in the browser is left as it is.
     - The smoke test adds a fact dated `20250612` (named, kept as typed) and one dated `12 JUN 2025` (nothing
       said, kept). Without the change the first check fails.
190. **The third release, `5.0.0-alpha.3`, closes the steps that made saving safe.** Steps 1 to 7 of the
     roadmap's "Next" (decisions 174 to 189): the smoke test on MariaDB, InnoDB tables, values that fit their
     columns, saves that are all or nothing, the editing forms tested, `bin/yooper check-tree`, and dates the
     program cannot read pointed out. The tag `v5.0.0-alpha.3` goes on the commit that carries this entry.
     On the first page after the update a site's MyISAM tables are converted to InnoDB (decision 176); no
     other database or settings change has to be made by hand.
191. **Phase 3 goes on with its second step, and the step has its brief.** With saving made safe (190), the
     next piece of work is the checks every page needs, run once in front of every page. `docs/NEXT.md` now
     holds the brief for it and no other: the eight briefs behind release `5.0.0-alpha.3` are done and taken
     out, and what they found stays here (174 to 190). The brief was written from a look at the code: 54 of
     the 83 pages decide for themselves who may ask for them, each in its own way; `session.php` holds four
     more checks with their lists of pages written into the lines; and the tests have no editor who is not
     an administrator, so what an editor may reach is tried by no check today. The step moves checks and
     changes nobody's rights: a page found open to someone it should not be is mended on its own, first.
     Nothing in the program changes with this entry.
192. **One table says what every page needs of whoever asks for it.** The first piece of Phase 3, step 2
     (191). `YooperGEDView\Http\Access` gives, for each of the 83 pages behind the one door, the least it
     needs: anyone, signed in, editor, may accept, the tree's administrator, the site's administrator
     (`Need`). It was read from each page's own first check, not guessed from its name.
     - 61 pages need the same whatever is asked of them: 44 are open to anyone as far as the tree's privacy
       settings leave them open, 3 need a sign-in, 2 an editor, 2 someone who may accept, 7 a tree's
       administrator and 3 the site's.
     - 22 pages look further at what is asked of them (an action, whose record, one of the tree's settings),
       and are marked so: the table holds the least any use of them needs, and they keep their own checks.
     - No page asks for itself whether the user may see the tree; the tree's rule that everyone signs in does
       that in `session.php`. So there are six needs, where the brief expected seven.
     - A unit test holds the table to the list of pages: a page added without a rule fails it, and asking
       for the rule of a page that has none is an error, never "open".
     - Nothing uses the table yet: every page decides as before. The check that holds requests to it is the
       next piece.
193. **The check on who may ask for a page runs in front of every page.** The second piece of Phase 3, step 2.
     At the end of `session.php`, which every page passes before its own first line, `YooperGEDView\Http\Gate`
     asks the table (192) what the page needs and whether whoever asks has it (`Asker`: signed in, editor,
     may accept, the tree's administrator, the site's). Someone who has not is sent where the page itself
     sent them.
     - It was put at the end of `session.php` and not in `front.php`: who is asking is known only once
       `session.php` has opened the session and settled the tree, and the pages take that from the scope
       they run in.
     - It sends away from thirteen pages today, those whose own check is a plain redirect: the audit log,
       the site's choices, the change log, the checks, the pending edits, the privacy and tree settings, the
       list of trees, the tree check, the two uploads, the two-step page and the calendar file. Each goes
       where it went: most to the sign-in page with the page's name, the change log with `admin.php`'s, the
       two settings pages to the list of trees, the calendar file back to the very address asked for.
     - Four pages tell a user in their own words or with a status (`edit_merge.php`, `manageservers.php`,
       `problem.php`), or send to a sign-in page the site can set elsewhere (`useradmin.php`). They and the
       22 that look further at what is asked are let through to give their own answer, as before.
     - Nobody's rights change, and the pages keep their own checks: every request to these thirteen is now
       checked twice. The pages lose theirs one at a time, each shown to need none.
     - `ajax_block.php` calls itself `index.php` to the program, so it is checked by that page's rule; both
       are open to anyone.
     - Unit tests try every kind of user against every need, and where each page sends. The smoke test asks
       the thirteen as a member or a visitor and holds the address they are sent to. With the check taken
       out these still pass, by the pages' own checks; that the new one works alone was tried by taking a
       page's own check out on a scratch copy, where the visitor was still sent to sign in.
194. **A tree's own administrator reaches the tree's privacy settings.** Found by asking every page as every
     kind of user (the third piece of Phase 3, step 2), on the first run. `edit_privacy.php` asked whether
     the user administers the tree by the tree's name, where the question takes its number; the answer was
     always no, and only a site administrator got past. A user made administrator of one tree saw the "Edit"
     link for its privacy settings in the list of trees, and was sent back to the list. PhpGedView 4.3.0 has
     the same line. The page now asks by the number.
     - Nobody gains a right they were not meant to have: the page is for the tree's administrators, the list
       of trees offers it to them, and editors and those who may accept are still sent away.
     - The test site gets the users it lacked (`tests/access-users.php`): an editor, one who may also accept,
       and a tree administrator, none of them a site administrator. The smoke test asks for the page as each.
       Without the change the tree administrator's check fails.
     - `printlog.php` asked the same question the same wrong way for a tree's own log files; mended in 199.
195. **Every page is asked as every kind of user, and held to the table.** The third piece of Phase 3, step 2.
     `tests/access-sweep.php`, run inside the smoke test on both databases, asks each of the 83 pages once as
     a visitor, a member, an editor, one who may accept, a tree administrator and a site administrator: 498
     requests, seven results: one for each kind of user, and one for the pages that fail.
     - Whoever has what a page needs must not be turned away: not sent to the sign-in page, not sent where
       that page sends the ones it refuses, no "Access Denied", no 403.
     - Whoever has not must be turned away. Where the table names an address, to exactly that address;
       where the page answers for itself, by a redirect, a 403 or 404, or the words "Access Denied".
     - A page that looks further at what is asked of it may turn away someone who has its least need, since
       it is asked here with nothing; it must not fail.
     - `inverselink.php` turns nobody away: to someone who is not an editor it says "nothing to do" on an
       otherwise empty page. The sweep takes that for its answer; the page gets a proper one when it loses
       its own check.
     - What this is for: a page added to the list without a rule fails the unit test (192); one with the
       wrong rule, or whose own check disagrees with the table, fails here. Tried on a scratch copy with
       the checks page marked open to anyone: the sweep failed for the visitor and the member.
     - Its first run found that a tree's administrator was sent away from the tree's privacy settings (194).
     - It runs on the smoke test's second site, whose log is its own: asked with nothing, three inherited
       pages end in a PHP error for someone they let in and four more write a warning ("Found on the way").
       The sweep names the three, fails on any other page that does so, and fails when one of the three no
       longer does, so the list can only get shorter.
     - Not asked: pages with what a use of them sends (an action, a record). The sweep holds the door of each
       page, not what is behind it; the editing tests of decision 186 and the privacy tests do that.
196. **The four older checks in front of every page read their pages from the table.** The fourth piece of
     Phase 3, step 2. `session.php` already turned requests away in four states of a site, each with the
     pages it lets past written into its line: no database or no administrator yet, no tree yet, a tree
     that lets nobody in without a sign-in, an administrator who must set up two-step sign-in. The four
     lists are now in `YooperGEDView\Http\Access`, beside what each page needs, and the lines ask it.
     - The lists are as they were, less five names that are no pages any more (`client.php`,
       `genservice.php`, `addnewgedcom.php`, `validategedcom.php`, `importgedcom.php`); a unit test holds
       that every name on them is a page. Nobody is served a page they were not served before.
     - Unit tests say which pages each state serves: where everyone must sign in, a visitor gets the
       sign-in page, the page for a lost password or a new account, the help, and a message to the tree's
       contacts, and all four are open to anyone by the table.
     - Seen while reading, not tried and not changed: on a site with no tree whose administrators must use
       two-step sign-in, one who has not set it up is sent from the two-step page to the list of trees and
       back, without end. The setting can only be turned on from a site that has a tree, so it takes a tree
       deleted afterwards. `twofactor.php` would have to be served without a tree; that changes who is
       served what, so it is left for the owner to say. Tried and mended in 200.
197. **Seven pages no longer check for themselves who may ask for them.** The fifth piece of Phase 3, step 2,
     its first part. `auditlog.php`, `siteconfig.php`, `checks.php`, `edit_changes.php`, `gedcheck.php`,
     `uploadgedcom.php` and `uploadmedia.php` each began with one line that sent away whoever had not what
     the page needs. The check in front of every page (193) does that from the table (192), to the same
     address, so the line in the page is gone and a comment says where the check is.
     - Nothing a user sees changes: whoever was sent to the sign-in page still is, with the same address to
       come back to.
     - From here on the table is the only thing between these seven pages and someone who may not have
       them. What holds it: the smoke test asks for each as a member and for some as a visitor and wants
       the sign-in page (193), and the sweep asks all 83 pages as six kinds of user (195).
     - Shown to matter: on a scratch copy with the audit page marked open to anyone in the table, the smoke
       test failed where a member and a visitor ask for that page.
     - None of the seven is included by another page, so none is reached under another page's rule.
     - Still with a check of their own: the other six pages the check in front sends away from, the four
       that answer in their own words, and the 22 that look further at what is asked of them.
198. **Six more pages leave who may ask for them to the check in front.** The second part of the fifth piece
     of Phase 3, step 2. `changelog.php`, `edit_privacy.php`, `editconfig_gedcom.php`, `editgedcoms.php`,
     `twofactor.php` and `ical.php` lose their own check, as the seven of 197 did. With them, every page
     the check in front sends away from has no check of its own left.
     - Each is sent where it was: the change log to the sign-in page with `admin.php`'s address, the two
       settings pages to the list of trees, the list of trees and the two-step page to the sign-in page,
       the calendar file to the sign-in page and back to the very address asked for.
     - `edit_privacy.php` asked about the tree named in the request; that is the tree the request is for,
       which is what the table's "tree's administrator" means, so nothing is lost (194 stays mended: the
       smoke test still asks as a tree's administrator, an accepter and an editor).
     - Shown to matter: on a scratch copy with the six marked open to anyone in the table, the smoke test
       failed for each of them.
     - Still with a check of their own: the four pages that answer in their own words, and the 22 that
       look further at what is asked of them.
199. **A tree's own administrator reads the tree's log files.** Left open in 194, mended on the owner's word.
     `printlog.php` shows a log file of the index folder: the site's log to the site's administrators, a
     tree's log and its search log to that tree's. For the tree it took the tree's name out of the file's
     name and then looked it up as if it were a number, which found nothing, so only the site's
     administrators read any log. PhpGedView 4.3.0 has the same line. It now looks the name up as a name.
     - Looked at, because the change lets more people in: the page takes the file's name as it is sent,
       so `ged-<tree>/../<another>.log` would pass for that tree's log. It does not get that far: the check
       for break-in attempts in front of every page answers any address with `../` in it with a 403, and a
       folder of that name would have to exist. The page is left as it is there.
     - The smoke test writes four made-up logs and asks as a tree's administrator, as one who may accept and
       as the site's administrator: the tree's own two are shown to its administrator; the site's log, the
       log of another tree and a name with a folder in it are not. With the page as it was the first check
       fails.
     - Not changed: the tree's name is found in the file's name by its first ".ged", so the administrator
       of a tree `a.ged` would be shown the log of a tree named `a.gedcom` on the same site. Tree names that
       begin alike in that way are unlikely, and the logs go when the audit log takes their place.

200. **The page for two-step sign-in is served on a site with no tree.** Seen while the older checks of
     `session.php` were moved to the table (196), tried on the owner's word and found real. A site may ask
     two-step sign-in of its administrators; one who has not set it up is sent to `twofactor.php` from every
     page. A site with no tree yet sends every page but a few to the list of trees, and `twofactor.php` was
     not among the few. So the administrator was sent from the list of trees to the two-step page and back
     until the browser gave up, and could add no tree.
     - `twofactor.php` joins the pages served with no tree (`Access::OPEN_WITHOUT_A_TREE`). The page needs
       nothing of a tree. A unit test holds every page served before two-step sign-in to being served with
       no tree as well, so a second such page cannot bring the circle back.
     - The smoke test turns the choice on, marks the tree as not imported, and follows the administrator
       from the first page: they end on the two-step page with its form. A member is still sent towards
       the list of trees. Without the change the first check ends in a redirect that leads nowhere.
     - How a site gets there: the choice is saved on `siteconfig.php`, which is not served without a tree,
       so it takes a site whose only tree was deleted or whose import stopped, or a choice put in the
       database by hand. Unlikely, but the only way out was the database.

201. **Phase 3, step 2 is done: who may ask for a page is checked in front of every page.** Closed on the
     owner's word. What the brief asked for is there: all 83 pages have an entry in `Access` (192), every
     request passes `Gate` at the end of `session.php` before the page's first line (193), the smoke test
     holds every page to its entry on both databases (195), the four older checks read their pages from
     the same table (196), and the thirteen pages whose own check was a plain redirect have none (197,
     198). The privacy tests and the page comparison passed unchanged throughout. The brief is deleted.
     - Six kinds of user are asked, not the seven the brief counted: no page asks "may see the tree" for
       itself, so there is no seventh need to make a user for (192).
     - What the step found and mended on the way: a tree's administrator could not open the tree's privacy
       settings (194) nor read its logs (199), and an administrator who had to set up two-step sign-in on
       a site with no tree was sent in circles (200).
     - Pages that keep a check of their own, and why:
       - `edit_merge.php`, `manageservers.php`, `problem.php`, `useradmin.php` refuse in their own words
         on a page of their own, not by a redirect. The check in front would have to learn each answer;
         the owner chose to leave them. The sweep holds them to the table all the same.
       - The 22 whose need depends on what is asked of them. The table holds the least any use needs, the
         check in front holds them to that, and the page decides the rest: `addmedia.php`, `admin.php`,
         `clippings.php`, `downloadbackup.php`, `downloadgedcom.php`, `edit_interface.php`,
         `edit_quickupdate.php`, `editnews.php`, `edituser.php`, `export_gedcom.php`, `faq.php`,
         `gedrecord.php`, `index.php`, `index_edit.php`, `inverselink.php`, `media.php`,
         `mediafirewall.php`, `message.php`, `module.php`, `printlog.php`, `reportengine.php`,
         `themechange.php`.
     - Still known and not mended: `edit_quickupdate.php`, `expand_view.php` and `ical.php` end in a PHP
       error when asked with nothing after their name (195). No link of the program asks them that way.
     - Not released: the family site stays on `5.0.0-alpha.3` until the owner asks for a release.

202. **Phase 3 goes on with its third step, and the step has its brief.** On the owner's word. The rules
     for who is shown what of a person are about 1,000 inherited lines that read some forty globals and
     ask the database as they go, tested only from outside. `docs/NEXT.md` holds the brief for moving them
     into `src/Privacy/` with unit tests, in seven pull requests: the privacy sweep widened first, then who
     is asking as a value, alive or dead, the record and the name, facts, the record as it is handed out,
     and last the reads that go round the rules. The step moves rules and changes what nobody is shown:
     `tests/fixtures/privacy.txt`, which is what PhpGedView 4.3.0 decides, stays as it is.
     - Seen while reading, not tried: the answers are remembered by record and not by who asks, and a
       download "as a visitor" asks as a made-up user within the administrator's request. Whether that
       hands out more than a visitor is shown is the first thing the brief has looked at.
     Nothing in the program changes with this entry.

203. **The clippings cart makes a GRAMPS file again when it holds a person and a source the person cites.**
     Found while trying the first question of the brief for Phase 3, step 3 (202). The cart's GRAMPS writer
     (`class_geclippings.php`) looked the source up with one argument where the function takes two, and
     handed the tree's ID to `create_source()` as a line's level. PHP 5 let the first pass with a warning
     and the second happened to be 1; PHP 8 ends the page with an error, so the download was a page of
     error text. PhpGedView 4.3.0 has the same lines.
     - The lookup is given the tree's ID, and `create_source()` is left to its own level. Two lookups of a
       person in the same file were one argument short in the same way and are mended with it; they are
       reached only when a family is written before its parents, which the cart's order prevents.
     - The smoke test puts a person and a source they cite into the cart and asks for the GRAMPS file.
       Without the change it holds no file and the error.
     - Seen with it and not mended here: a GRAMPS file writes the date `1900` as `1899-09-09`; and a
       GRAMPS file of the cart made "as a visitor" holds what its maker is shown. The second is a privacy
       matter and is next, on its own.

204. **A GRAMPS file of the clippings cart made "as a visitor" holds what a visitor is shown.** The first
     finding of Phase 3, step 3, from the brief's first question (202). A file of the cart can be made as
     a visitor, a member or an administrator would see the tree, to hand on. For the GEDCOM form the cart
     makes up a user of that kind and asks as them. For the GRAMPS form it did not: the records were made
     private for whoever asked for the file. An administrator who chose "visitor" got a file with the
     birth dates of the living and the marriages of living couples in it, and nothing said so. PhpGedView
     4.3.0 does the same.
     - Nobody was shown more than they may see themselves; what was wrong is the file, which is made to be
       given away.
     - The GRAMPS form now asks as the made-up user, as the GEDCOM form does, and deletes that user
       afterwards. The whole-tree download (`downloadgedcom.php`) always did, in both forms.
     - The smoke test puts a living person into the cart: the GRAMPS file made as a visitor holds the
       person and not the birth date, the full file holds the date. Without the change that fails. Tried
       by hand on a fresh site with a living couple and their family as well: their marriage is kept out
       the same way.
     - What the brief asked about is answered: the answers `displayDetailsById()` remembers are kept by
       record and not by asker, but no download asks anything as its maker before it asks as the made-up
       user, so nothing remembered reaches a file today. That it is kept by asker is still item 2 of the
       brief.
     - Not looked at here: both GRAMPS writers fetch some records themselves (a family from a person, a
       source from a citation) and write them as stored. With the whole sample tree in the cart the file
       made as a visitor holds the same dates as the whole-tree file, under the default settings; other
       settings are for the list of raw reads the brief asks for.
     - For the site's keeper: a GRAMPS file made from the cart "as a visitor" or "as a member" before this
       release may hold more than was meant. If one was handed on, make it again.

205. **The privacy tests ask every page about the records it must not show.** The first piece of Phase 3,
     step 3, before any rule moves. `tests/privacy.php` read the pages of the smoke test's lists and the
     page of every person and family for a private date or a hidden name. The lists ask the charts, the
     tabs, the calendar file and the rest about people anyone may see, so those pages were never asked
     the question that matters.
     - Now every address in the lists that names a person or a family is asked again for each record that
       is private to the user: 4,816 pages read where there were 2,394, about 40 seconds on SQLite.
     - A date is looked for as the pages write it and also as `19750201` and `1975-02-01`, the way a
       calendar file and a GRAMPS file do.
     - It found nothing: no page shows a visitor, a member or a relative a private date or a hidden name,
       under any of the six sets of settings.
     - Seen to work: with `expand_view.php` made to print the stored record, the sweep as it was reports
       4 things shown and the widened one 69.
     - Not covered still: `module.php`, `statisticsplot.php` and `search_engine.php` are in no list, and no
       search or suggestion is asked for a hidden person by name. `gedrecord.php` is what the test asks
       its answers of, so it is held to `privacy.txt` itself.
     Nothing in the program changes with this entry.

206. **Who is asking is worked out in one place.** The second piece of Phase 3, step 3. Five of the
     inherited privacy functions began with the same lines: the constants of whoever is signed in, or,
     while a download is made as another kind of user, that user's values from the session. Those lines
     are now one function, `privacy_viewer()`, which hands back a `YooperGEDView\Privacy\Viewer`: the
     tree, the name, the access level, whether they administer the tree, whether they are a member of it,
     and which person in the tree they are. The rules read the same values as before, from it.
     - What `displayDetailsById()` remembers within a request is now kept by viewer and record. It was
       kept by record alone. No request was found that asks as two viewers about the same record (204),
       so this changes no answer today; it makes the mistake impossible instead of absent.
     - Unit tests: two viewers have the same key only when nothing about them differs.
     - What nobody is shown has not changed: the privacy answers (`tests/fixtures/privacy.txt`) and the
       widened sweep (205) pass as they were, on both databases.
     - Kept as it is, and seen: inside the rule for members, the user's own "relationship privacy"
       setting is read for whoever is signed in, not for the made-up user of a download.
       `createTempUser()` sets that setting to "N" for the made-up user, and it is never looked at.
       A download made "as a member" by an administrator on a tree with relationship privacy is the case
       to look at when that rule moves (item 4 of the brief).

207. **A date written as digits counts in the privacy sweep only when it stands alone.** A mistake in 205,
     found when the comparison with PhpGedView failed on a pull request that had nothing to do with it:
     "a visitor reads 20010503 on the list of people". The list writes no date that way. Every page
     carries dozens of numbers made up on the spot, for its menus and tables, ten to sixteen digits long,
     and the eight digits of a private date are found inside one of them by chance: about once in ten
     runs of the sweep's 4,816 pages.
     - The sweep now takes a date of digits alone for shown only where no digit stands before or after
       it. A calendar file and a GRAMPS file write it that way; a menu's number does not.
     - Tried on examples of both kinds; the other spellings are looked for as before.
     - Nothing was shown that should not have been, then or now.
     Nothing in the program changes with this entry.
208. **Whether a person is taken for dead is decided by a class with unit tests.** The third piece of
     Phase 3, step 3. `is_dead()` was 200 lines that read globals and the database as they went.
     The rule is now `YooperGEDView\Privacy\AliveOrDead`: it is handed the person's record, the year,
     the oldest age, and four ways to ask (a person's record, a family's, a family's parents, the year of
     a date), and knows nothing of where any of it comes from. `is_dead()` hands those over, and does
     with the answer what it did: keeps it in `i_isdead`, unless a sitemap asked.
     - The rule is 4.3.0's, in its order: an undated death; the first death date that can be read; any
       date of the person's the oldest age ago; then, where the tree says to ask relatives, a parent
       (40 years more), the person's marriage (10 less), a spouse (40 more), a child (15 less), a
       grandchild (30 less). 43 unit tests, one or more for each, with the year on each side of the edge.
     - Kept, and pinned by a test each, because 4.3.0 does it:
       - A death dated in the future decides that the person is alive, whatever else in the record is
         old.
       - The marriage is looked for in the person's own record, where GEDCOM does not keep it, once for
         every family the person is a spouse in. A marriage in the family's record is not looked at.
         So the fifth rule answers almost never. Whether it should read the family is the owner's to
         say: it would make some people dead who are taken for living today, and show them to visitors.
     - One thing is different and cannot be seen from outside: a parent named in a family but missing
       from the tree gave PHP 8 a deprecation notice in the log; now it gives none.
     - What nobody is shown has not changed: `tests/fixtures/privacy.txt` and the sweep pass as they
       were, on both databases, and the import still stores "not known yet" for whoever's own record
       does not say.

209. **Whether a record is shown is decided by a class with unit tests.** The fourth piece of Phase 3,
     step 3. `displayDetailsById()` and `showLivingNameById()` were 350 lines that read fifteen globals,
     the session and the database as they went. The rules are now `YooperGEDView\Privacy\RecordPrivacy`:
     it is handed the tree's settings, who is asking, the year, and a `Tree` to ask (a record, a family's
     parents, what a media item or a shared note hangs on, who is dead, who is related, what a member
     chose). The two functions in `app/` are the call.
     - The rules are 4.3.0's, in its order, and are written out at the top of the class. 58 unit tests,
       one or more for each.
     - Kept, and pinned by a test each, because 4.3.0 does it:
       - A user who is signed in but was not given access to the tree is shown the living only where
         the level for their names is *above* the user's own; every other rule compares with "at least".
       - An answer is remembered by the record's ID alone, so what a record was first asked as decides.
       - A restriction of "privacy" in a record lets the person whose record it is see it only if they
         are a member of the tree.
       - Where the recently dead are kept private, the marriage is looked for in the person's own
         record, as in 208.
       - A rule for a record that names a repository hides the sources kept there.
       - Whether a member is shown only relatives is asked of the user who is signed in, also while a
         download is made "as" somebody else (noted in 206).
     - Different, each in the direction of showing less:
       - IDs are compared as text. PHP compared them loosely, so that "10" and "1e1" were one record.
       - A restriction is what its own line says. 4.3.0 glued continuation lines to it, so that a
         "confidential" with a second line was not confidential to a member.
     - Different, and not to be seen from outside:
       - The settings are the tree's own, as they are stored (`get_privacy_settings()`), not the global
         variables they were copied to. If they change while a page is made, what was remembered
         under the old ones is dropped; it was kept.
       - `checkPrivacyByYear()` is gone, into the class. The log that `PGV_DEBUG_PRIV` could switch on
         in the source is gone from these two functions; it was off.
     - What nobody is shown has not changed: `tests/fixtures/privacy.txt` and the sweep pass as they
       were.

210. **A fact marked for the family alone is not shown where the family lacks a parent.** Found while
     reading the rules for facts, before moving them (Phase 3, step 3). A fact with `2 RESN privacy` in
     a family's record is for its two parents; one with `privacy` or `locked` may be changed by them
     alone. `FactViewRestricted()` and `FactEditRestricted()` asked whether the viewer's own record is
     the husband's or the wife's. A family with one parent not known has an empty ID there, and a
     visitor, or a user who is nobody in the tree, has an empty ID too: the two were equal, and the
     fact was shown to every visitor, and could be changed by every member with the right to edit.
     - Now an empty ID is nobody's. Two lines in `app/`.
     - This is PhpGedView 4.3.0's own behaviour, not something this program added, so
       `tests/fixtures/privacy.txt` does not hold it: the sample tree has no such fact.
     - Three checks in `tests/smoke.sh`, on a family changed in the database for it and put back:
       the fact is hidden with both parents known, with one, and on the family's page. Seen to fail
       without the fix.
     - Not tested: the change of such a fact by a member. The rule moves to a class with unit tests
       next, and gets its test there.
     - Site keepers: the marking is rare (`RESN` on a fact, in a family with one parent). Nothing has
       to be done; what was shown is no longer.

211. **Whether a fact is shown is decided by a class with unit tests.** The fifth piece of Phase 3,
     step 3. `showFact()`, `showFactDetails()`, `FactViewRestricted()` and `FactEditRestricted()` are now
     the call; the rules are `YooperGEDView\Privacy\FactPrivacy`, handed the tree's settings, who is
     asking, the rules for records (209) and the `Tree`. `privacy_rules()` in `app/` keeps one set of
     both for each viewer and tree.
     - The rules are 4.3.0's, with the fix of 210. 34 unit tests, one or more for each; the change of a
       restricted fact, which 210 left untested, is among them.
     - Kept, and pinned by a test, because 4.3.0 does it: what a fact says (`showFactDetails()`) asks
       about its record as a person whatever it is. A family that was not asked about before is then a
       person nobody knows, taken to be alive, and hidden from a visitor. The pages of a record ask
       about the family first, so it is not seen there. The lists of events by date in
       `functions_db.php` do not, as far as they were read: a marriage of two people long dead may be
       missing from a visitor's calendar because of it. It errs towards hiding, and was not looked
       into further; whether to put it right is the owner's to say.
     - Different, each in the direction of showing less:
       - IDs are compared as text, as in 209.
       - Whether a record is a family, and who its parents are, is asked of the tree that is being
         asked about. 4.3.0 asked the tree the visitor came in by, also in a list that spans trees.
     - Whether a fact may be changed is asked of the user who is signed in, as it was, also while a
       download is made "as" somebody else.
     - What nobody is shown has not changed: `tests/fixtures/privacy.txt` and the sweep pass as they
       were.

212. **The record as a viewer is given it is made by a class with unit tests.** The sixth piece of
     Phase 3, step 3. `privatize_gedcom()` is now the call; the rules are
     `YooperGEDView\Privacy\RecordAsShown`: GEDCOM in, and out comes a `ShownRecord` with the text, the
     ID and what was held back. It is handed the settings, the rules for records (209) and facts (211),
     a way to ask whether a word is a kind of fact, and the four phrases that stand in for what is
     private.
     - The rules are 4.3.0's, line for line. 15 unit tests.
     - `privatize_gedcom()` keeps what was held back in `$pgv_private_records`, as before, for
       `get_last_private_data()` and the edit that puts it back.
     - Kept because 4.3.0 does it: a fact or event is taken for the kind its `TYPE` line names by its
       first word alone; what was held back is not cleared when the same record is next handed on
       untouched.
     - Nothing differs. `tests/fixtures/privacy.txt` and the sweep pass as they were.

213. **The privacy functions can no longer be replaced, and their debug log is gone.** Part of the
     seventh piece of Phase 3, step 3. PhpGedView let a tree's privacy file define `is_dead()`,
     `displayDetailsById()`, `showLivingNameById()`, `showFact()` and `showFactDetails()` itself: each was
     wrapped in `if (!function_exists(...))`. A tree's privacy settings have been data since 104 and
     are never run, so nothing can define them first; the five wrappers go. `PGV_DEBUG_PRIV`, a
     constant set to false in the source that nothing reads since 209, goes with them.
     - The global variables the settings are copied to stay. The settings page, the search across
       trees, the registration form and a dozen other files still read them; the rules themselves no
       longer do. They go when those pages ask `get_privacy_settings()` instead.
     - Nothing anybody is shown changes.

214. **The raw reads of records are counted and sorted; none is changed yet.** The inventory the
     seventh piece of Phase 3, step 3 needs first. 269 calls of `find_*_record()` in 52 files were
     read: 88 only look something up, 53 show text after a check on the same record, 87 are on the
     way to saving, importing or exporting, and 41 show something with no check found. The list of
     the 41, in the order to take them, is in `docs/NEXT.md`.
     - The list was made by reading. An entry is a place to try on a site, not a leak: the first
       group tried (relatives in the GRAMPS file of the cart) showed nothing private in four tries.
     - Each entry that holds gets its own pull request with a check that fails without the fix, as
       210 did. What does not hold is struck from the list with what was tried.
     Nothing in the program changes with this entry.

215. **The ZIP of the cart packs only the pictures of what is shown.** The first entry of the list in 214
     that held when tried. A download of the clippings cart as a ZIP packs the media files named in
     each record. The text went through `privatize_gedcom()`, but the files were taken from the whole
     record: a picture in a fact that is kept from the viewer (a restriction written in the fact, or
     a rule of the tree for that kind of fact) was packed, though the GEDCOM file beside it did not
     mention it. A visitor could do it.
     - The files are now taken from the record as the viewer is given it. One line in
       `clippings_ctrl.php`.
     - PhpGedView 4.3.0 does the same; the sample tree has no such fact, so
       `tests/fixtures/privacy.txt` does not hold it.
     - A check in `tests/smoke.sh`: a visitor's ZIP of a person with two pictures, one in a
       restricted fact, holds the one and not the other. Seen to fail without the fix.
     - A record that is private as a whole was already safe: nothing of it was packed before either,
       for a visitor cannot put it in the cart. A file made "as a visitor" by an administrator now
       leaves its pictures out too.

216. **A shared note that is kept from the viewer is not printed with a record that cites it.** The second
     entry of the list in 214 that held when tried. A shared note is hidden if any record that points
     to it is (209). Its own page said so, and so did `print_fact_notes()`; `print_main_notes()`, which
     prints the notes of a person, a family or a source on its page, printed the note's text whenever
     the citing record was shown. So a note shared by a dead person and a living one was read on the
     dead person's page.
     - `print_main_notes()` now asks about the note, as `print_fact_notes()` does. Three lines.
     - PhpGedView 4.3.0 does the same; the sample tree has one shared note, cited by one person.
     - A check in `tests/smoke.sh`: a living person is made to point to the note, and a visitor no
       longer reads it on the notes of the dead person who cites it. Seen to fail without the fix.
     - Tried and not changed: a shared note under a source citation (`printSourceStructure()`,
       `functions_print_facts.php:1026`). With the same setup it was not shown on any tab of the
       person's page, before or after the fix. `get_gedcom_value()` (`functions.php:840`), which
       reports and the GRAMPS writer use, was not tried.

217. **A marriage with a restriction written in it is not dated on the family book or the booklet charts.**
     The third entry of the list in 214 that held when tried. A fact marked `2 RESN confidential` is for
     administrators, `privacy` for the family. The family's own page, the person's page and the
     plain charts left such a marriage out. Two places printed its date from the family's record as
     it is kept:
     - `familybook.php` printed the whole marriage beside each spouse, with no check on the fact at
       all. It now asks the rules for a fact of a family (`showFact`, `showFactDetails`,
       `FactViewRestricted`).
     - `print_family_children()` in `functions_charts.php`, which the booklet form of the ancestry
       and descendancy charts uses, printed the years of marriage and divorce after asking only
       whether marriages are shown. It now asks about the restriction too.
     - PhpGedView 4.3.0 does the same; the sample tree has no restricted fact.
     - Two checks in `tests/smoke.sh`, on a family changed in the database and put back: the family
       book and the ancestry booklet. Seen to fail without the fix. The descendancy booklet runs
       the same lines; it was seen fixed on a trial site, and is not in the smoke test because the
       page no longer shows that marriage by the time the test gets there.
     - A visitor could read the date. Nothing else of the fact was printed there.

218. **A record a fact points to is printed with it only if the viewer may be shown that record.** A fact
    of a person may point to a record that is neither a person nor a repository, such as who submitted the
    tree (`1 SUBM @U1@`), and `print_fact()` then prints that record's name, address and media links
    through `print_submitter_info()`, which read the record raw and asked nothing. Tried on a site first:
    a made-up submitter with a rule that keeps it for administrators was not shown on its own page, and
    its name and address were still read by a visitor on the page of the person who names it. PhpGedView
    4.3.0 does the same. The caller now asks `displayDetailsById()` with the record's own kind, as the
    branch beside it does for a repository; a record with no rule and no restriction is shown as before.
    `tests/smoke.sh` holds it and was seen to fail without the change. Also tried while here, with nothing
    shown, so nothing changed: the text of edits an administrator made and nobody approved (a media
    item's title, a family's facts), which a visitor read on none of thirteen pages (`docs/NEXT.md`).

219. **A report shows the picture of a media item only if the viewer may be shown that item.** The report
    engine makes the raw record the report's current one, and most of its handlers ask before they print.
    Tried on a site first, as a visitor: all nineteen shipped reports run for living people and their
    families printed no name, date or place of theirs, so the unchecked reads in `PGVRSetVar` and
    `PGVRif` show nothing in a shipped report and are left. The picture handler did not hold: the report
    of a person asked for with all pictures (`photos=all`) showed the file of a media item that a rule
    keeps for administrators, and as a PDF it puts the picture itself in the file, past the check that
    guards `media/` (decision 112). The handler for the highlighted picture already asked. PhpGedView
    4.3.0 does the same. `PGVRImageSHandler` now asks `displayDetailsById()` about the item before it
    reads it. `tests/smoke.sh` holds it and was seen to fail without the change. The check was the first
    to run a report that shows a picture, and found that one logs four PHP warnings each time: a text
    box asks each thing in it for a list of three widths, and a picture answers with one number
    (`class_reporthtml.php`, `class_reportpdf.php`). PHP 5 read that as nothing; the text box now says
    so itself, and the report comes out as before.

220. **The GRAMPS file of a cart leaves out a source or media item that is kept from whoever the file is
    for.** The cart's GEDCOM form makes each record private before it writes it. The GRAMPS form did so
    for the records in the cart, but fetched two kinds of record itself, as they are kept: a source cited
    under a fact (`class_geclippings.php`, `create_sourceref()`) and every media item
    (`class_grampsexport.php`, `create_mediaref()`). Tried on a site first: a visitor's file held the
    title of a source and the file name of a media item that rules keep for administrators, where the
    GEDCOM form of the same cart held neither; and the media item's file goes on the list the ZIP is
    packed from. PhpGedView 4.3.0 does the same. The cited source is now made private as the others are,
    and a media item that may not be shown is left out with its reference. `create_mediaref()` is shared
    with the GRAMPS file of a whole tree, which only an administrator makes; made "as a visitor" it now
    leaves such media out too. `tests/smoke.sh` holds it and was seen to fail without the change.
    Tried while here, with nothing shown, so nothing changed: the "not married" and "childless" labels
    of a family that is kept, on twelve pages of its one parent who is shown. Found and left, since
    nothing private is in it: the cart hands a source of its own to `create_source()` with the record
    and the ID in each other's place, so the file gets a second, malformed `<source>` for it.

221. **The lookup of a value does not read a shared note that is kept from the viewer.**
    `get_gedcom_value()` follows a pointer to another record for one thing only: the text on that
    record's first line, which a shared note has (`0 @N1@ NOTE text`). It fetched the note as it is kept.
    Tried on a site first: with a rule that keeps a note for administrators, the note's own page and the
    GEDCOM form of a cart held nothing of it, and a visitor read all of it in the reports of a person, of
    their ancestors and of their family, and in the GRAMPS form of the cart. PhpGedView 4.3.0 does the
    same. The lookup now asks `displayDetailsById()` about a note first and answers with nothing for
    one that is kept. Only for a note: for any other pointer the lookup's answer is the ID, which
    callers go on to use. `tests/smoke.sh` holds it, in a report and in the cart, and was seen to fail
    without the change.

222. **The LDS letters of a person do not say that a family kept from the viewer is sealed.** Where a tree
    shows LDS ordinances at a glance, `get_lds_glance()` gives four letters, the third an "S" if any
    family of the person as a spouse has a sealing. It read each family as it is kept. Tried on a site
    first: the "S" showed on the page of a dead wife whose family, with a living husband, is kept from
    a visitor. PhpGedView 4.3.0 does the same. A family now counts only if `displayDetailsById()` shows
    it. `tests/smoke.sh` holds it and was seen to fail without the change. Tried while here, and
    recorded in `docs/NEXT.md`: a sealing to parents cannot leak through the GRAMPS file of a cart,
    because any cart with such a person ends in a PHP error first (`create_lds_event()` reads a
    variable it was never given), which is a fault of its own and is left; and a relative who is kept
    is shown as a "Private" box that links to their ID on every page that shows relatives, the person's
    and the family's own pages with the charts, so the charts that read IDs from the record as it is
    kept show nothing the checked pages do not.

223. **A tree's GRAMPS file made for a visitor holds no source that is kept from a visitor.** An
    administrator may download a whole tree "as a visitor", to hand on. The GEDCOM form makes every
    record private first. The GRAMPS form does so for the records it writes one kind after another, but
    `create_sourceref()` (`class_gedownloadgedcom.php`) fetched a source cited by a person as it is
    kept and wrote it first, the same fault as in the cart's writer (decision 220). Tried on a site
    first, with rules on a source, a media item, a shared note and a family: the living, the family,
    the note and the media item were not in the file; the source's title was. The cited source is now
    made private as the others are. `tests/smoke.sh` holds it and was seen to fail without the change.
    The two other reads of that writer were tried by the same file and show nothing: a person's
    families (`:249`), and a sealing's family (`:424`), which no tree reaches, since it reads the same
    variable it was never given as the cart's writer does. Found and left, as in decision 220: the
    file gets a second, malformed `<source>` for every source, the record and the ID handed over in
    each other's place (`functions_export.php:449`).

224. **The merge form does not read a record that is kept from its user.** `edit_merge.php` is for users
    who may accept changes. It fetched the two records as they are kept and listed their facts, and
    then merged them. A tree's rules can keep a record from such a user who is not an administrator.
    Tried on a site first: with a rule that keeps a source for administrators, its own page and the
    form for editing it showed that user nothing, and the merge form listed its facts. PhpGedView 4.3.0
    does the same. The form now asks `displayDetailsById()` about each record of the tree it is in and
    answers, for one that is kept, as it does for one that is not there. A record named from another
    tree is not asked about: the rules in hand are this tree's. `tests/smoke.sh` holds it, with an
    administrator still shown the same form, and was seen to fail without the change. Tried while
    here, with nothing shown: the form that adds a child, which fills in a surname from the parents'
    records as they are kept (`functions_edit.php:459,460`); an editor from whom the family is kept is
    refused the form before that, and a family is kept whenever a parent is.

225. **A name is suggested only if someone who bears it may be named to whoever asks.** The forms suggest
    names while one types, through `autocomplete.php`, which answers anyone. Its suggestions of people
    and families ask the privacy rules. Those of given names and surnames (`field=GIVN`, `SURN`,
    `NAME`) read the table of names and asked nothing, so a visitor who typed two letters was handed
    the given names and surnames of the living, where the tree keeps their names: not whose they are,
    but in a family's tree a given name alone says who. Found by asking, as a visitor, the pages the
    privacy sweep leaves out (decision 205) for the living of the sample tree. PhpGedView 4.3.0 does
    the same. The two lookups now hand back whose name each is, and a name is suggested only if
    `showLivingNameById()` shows one of its bearers. The limit on what is fetched now counts a name
    once for each bearer, so a very common name uses up more of it. `tests/smoke.sh` holds it and was
    seen to fail without the change. Asked the same way, with nothing of the living shown: the searches
    (general, by sound, advanced), the suggestions of people, families and records, `search_engine.php`,
    `statistics.php` and `statisticsplot.php`. Places are suggested and counted whoever lives there,
    as the tree's list of places shows them. No module is installed, so `module.php` has nothing to ask.

226. **A search sends its reader on to the one family it found only if that family may be shown.** A
    general search that finds a single record forwards to it. For a person it asks first whether they
    may be named. For a family it asked the same of the family, and a family always has a name to
    show, "Private + Private" at the least. So a visitor who searched people and families for the
    given name of a living husband or wife was sent to their family's page: the page says "Private",
    but the address says which family, and that the name was right. Found on asking the searches
    again by POST: the trials for decision 225 had asked them by address, which searches nothing, and
    their "nothing shown" for the searches was worth nothing. Asked properly, the general and the
    sound-alike search list no living person, and this forward was the one thing shown. PhpGedView
    4.3.0 does the same. The forward now also needs `canDisplayDetails()`. `tests/smoke.sh` holds it
    and was seen to fail without the change. Only a family kept because someone in it is living was
    forwarded to, and only when found by a name: one kept by a rule of its own, or found by its text,
    was not. Left, and the owner's to decide: the page of results
    says "Hidden : 1" where a family that is kept matched, as every list of the program counts what
    it leaves out, so a name can still be tried against the tree, though not placed in it.

227. **A search does not find what its reader may not be shown.** The lists a search prints leave out
    the records kept from the reader and say how many ("Hidden : 1"). For a list the reader chose, that
    says little; for a search it answers the question asked: a visitor who tried a given name, a
    surname, a year or a date of birth, or a place in the advanced search was told how many of the
    living it belongs to, and could go on trying until the count was one. The general search and the
    search by sound said the same of what they matched. All three now drop such a record before the
    list is made, in `SearchControllerRoot::foundFor()`: a record is found if its details may be
    shown; a person whose details are kept but whose name may be shown is found only by a search of
    names alone, and in the general search only if every word asked is in the name, since that search
    reads the whole record. A record whose name is kept is not found at all. A member or an
    administrator finds what they found before. PhpGedView 4.3.0 counts them. The count stays in
    every other list. A smoke check asks the three searches as a visitor for a living person's given
    name; the advanced and the general search were seen to fail it without the change, the search by
    sound passed it either way and is checked so that it stays so.

228. **Phase 3, step 3 is done: privacy is one service.** What the brief asked for, and how each part
    stands:
    - The rules are in `src/Privacy/` with no global, no session and no database inside. With a
      coverage driver the unit tests run every line of `AliveOrDead`, `RecordPrivacy`, `FactPrivacy`,
      `RecordAsShown`, `PrivacySettings` and `Viewer`. `functions_privacy.php` holds the calls.
    - `tests/fixtures/privacy.txt` is unchanged and passes on both databases and against 4.3.0; the
      page comparison passes.
    - The sweep reads every page in the lists. `search_engine.php` is added to them with this entry.
      `statisticsplot.php` cannot be: it answers only a form sent to it and draws counts, no record.
      `module.php` has no module to ask. The searches and the suggestions are asked for a hidden
      person by smoke checks of their own (225 to 227).
    - The raw reads: of the 269 sorted in 214, each of the 41 that show something with no check found
      was tried on a site, and those that held were fixed (215 to 224). The brief also asked that each
      read that only looks something up say so in a comment. That is not done and is dropped: it
      would add 88 comments to inherited code that is otherwise left alone, and the sorting in 214
      is the record.
    - The global variables the settings are copied to stay (213).
    Left for the owner, none of it new: whether a kept relative shows as a "Private" box that links
    to their ID; the count of what a list leaves out, outside the searches (227); the calendar quirk
    (211) and the marriage read from the person's record (208, 209), both kept as 4.3.0 has them; the
    fatal error of the cart's GRAMPS file for a person sealed to parents, and the malformed second
    source in both GRAMPS writers (220, 223); the merge form does not check a record of a second
    tree (224).

229. **The fourth release, `5.0.0-alpha.4`, closes steps 2 and 3 of Phase 3.** The checks every page
    needs, run in front of every page (192 to 201), and privacy as one service (203 to 228), with the
    fifteen places mended where a record was shown to someone it is kept from. The tag
    `v5.0.0-alpha.4` goes on the commit that carries this entry, and is the owner's to make. The
    database and the settings are as in `5.0.0-alpha.3`: nothing is converted on the first page after
    the update and nothing has to be done by hand. A GRAMPS file of a clippings cart that was made
    "as a visitor" or "as a member" before this release may hold more than was meant (204).

230. **Phase 3 goes on with its fourth step, and the step has its brief.** Saving a record as one
    service. `docs/NEXT.md` holds the brief, written from a look at the code: every edit ends in
    `update_record()`, which has one caller (accepting a pending edit) and with `import_record()` and
    its helpers writes twelve tables in some 650 inherited lines; the whole-tree import uses the same
    lines. The step moves the save and does not change what is saved, so its first piece is a written
    record of the rows the program writes today, on both databases, which later pieces must leave as
    it is. Name and date parsing stay in the inherited classes until step 5; the service is handed
    what they work out. `bin/yooper reimport-record` (188) is the step's last piece. Nothing in the
    program changes with this entry.

231. **The rows a save writes are written down before the save moves.** The first piece of Phase 3,
    step 4 (230). Nothing recorded what the program keeps for a record: the tests read a count here
    and a text there. `tests/rows.php` prints every row of the twelve tables a save rewrites (people,
    families, sources, media, other records, names, dates, places and their links, links between
    records and to other sites, media shown by a record), in a fixed order and without the counters
    (the numbers of a place, a media row and a media link). `tests/fixtures/rows.txt` is its answer
    for the sample tree: 218 rows.
    - The smoke test holds the import to it, on SQLite and on MariaDB, before any page is asked.
    - It also saves every record of its second site again, with its own text, after that tree has
      been edited by all the other checks, and the rows must be the same before and after.
    - Left out of the rows: a record's last-change lines, which a save writes with the day's date, and
      whether a person is dead, which the import leaves open and the first page that asks works out
      and keeps. That makes `i_isdead` a cache, not part of a save.
    - Found by the second check, and left as it is: a picture written inside a person's record
      (`1 OBJE` with its file and title under it) is made a media object of its own when the person
      is saved, with a row among the media and none among the names. Saved again by itself, the
      media object gets its name row. So the same record has other rows by the way it came to be.
      The check leaves such media objects out and says so; what the service should write for them
      is a question for the piece that moves the media rows, and the owner's if the answer changes
      what a list of media shows.
    - The head and the end of a tree's file are kept as records too; no form saves them.
    - Corrected a day later: the rows as first written down held the date the import gives the head
      of a file that has none, which is the day of the import, so the check failed from the next
      day on. `tests/rows.php` leaves that line out, as it leaves out the last-change lines.
    - Seen to fail, each in a copy: with the dates left out of the import the first check fails and
      lists the missing rows; with the links left out of a save the second does.
    - Not done: the same rows read from PhpGedView 4.3.0's database, to know where the two differ.
    Nothing in the program changes with this entry.

232. **Taking a record's rows away is the first part of the save in `src/`.** The second piece of
    Phase 3, step 4. `YooperGEDView\Tree\RecordRows::delete()` holds the deletes that stood in
    `update_record_rows()`, the same statements in the same order: the record's links to places,
    its dates, each of those places that no record of the tree is linked to any more, the media it
    shows, its links to other sites, its names, its links to other records, and the row with its
    text from the table of its kind. `update_record_rows()` calls it and then, as before, has the
    record written again by `import_record()`.
    - It joins a transaction that is open and is one of its own otherwise, so it is all or nothing
      also where nobody wrapped it.
    - Unit tests on SQLite in memory: every kind of record, other records and other trees left
      alone, links that point at the record left alone, shared places, a failing delete, an open
      transaction.
    - The rows written down in 231 are unchanged, and saving every record again still leaves every
      row as it was, on both databases.
    - Who else writes these tables was looked for: only the emptying of a whole tree and the cache
      of who is dead. No page writes a row of them by itself.
    Nothing a user sees changes.

233. **The rows read from a record's text alone are written in `src/`.** The third piece of Phase 3,
    step 4. `YooperGEDView\Tree\RecordRows` now writes a record's links to other records, its links
    to other sites, and the row with the text of a family (husband, wife, children, their number),
    of a source (its name for the lists, whether it is a database) and of any other record.
    `import_record()` calls it; `update_links()` and `update_rlinks()` are taken out, and the three
    statements kept in `static` variables with them.
    - What is written is what was written, quirks included, each pinned by a unit test: a link is
      taken for written already when its tag and ID put together read the same as an earlier one's
      ("FAM @S1@" after "FAMS @1@"); a link the table refuses is left out and the rest written; the
      number of children is the larger of those listed and `1 NCHI`.
    - A family, a source or another record that the table refuses is an error, as it was.
    - The head of a tree's file is still given the day's date in `import_record()`, because the
      import writes the same text to the tree's file.
    - A statement is now prepared for each row and not once for a page. For an edit that is nothing;
      a whole-tree import of a large tree has not been timed.
    - The rows written down in 231 are unchanged on both databases.
    Nothing a user sees changes.

234. **A record's dates are written in `src/`, handed a way to read a date.** The first part of the
    fourth piece of Phase 3, step 4. `RecordRows::writeDates()` finds the dated facts in a record's
    text, leaves out what the table cannot hold (178, 179) and writes the rows. Reading a date's text
    (calendars, months, day numbers) stays with the inherited `GedcomDate` until step 5:
    `update_dates()` hands the service a function that reads one and gives back one or two
    `YooperGEDView\Tree\IndexedDate`, and a function that says which tags are facts the program
    knows.
    - Pinned by unit tests as PhpGedView has it: of two dates under one fact the last counts; a date
      below the second level is not the fact's; `1 EVEN` or `1 FACT` with a known `2 TYPE` is kept
      under that name; a date of two is two rows, or none when either part does not fit.
    - The rows written down in 231 are unchanged on both databases.
    Nothing a user sees changes. Names, places, media and a person's own row are still to move.

235. **A record's names are written in `src/`, handed their forms and a way to tell how one sounds.**
    The second part of the fourth piece of Phase 3, step 4. `RecordRows::writeNames()` decides which
    names are kept, cuts each form to its column (179) and writes the rows. Working a name out of a
    record's text (surname prefixes, the forms for sorting and for lists) and the two soundex methods
    stay with the inherited classes until step 5: `update_names()` hands them over.
    - Pinned by unit tests as PhpGedView has it: a family has no names; how a name sounds is kept
      between single quotes; whether a surname is unknown is asked of its plain form and what is
      sounded is the surname as written; a sound is worked out from what is kept of a long name and
      is cut itself, its closing quote with it.
    - The rows written down in 231 are unchanged on both databases.
    Nothing a user sees changes. Places, media and a person's own row are still to move.

236. **A record's places are written in `src/`, and the list of places seen on the page is gone.** The
    third part of the fourth piece of Phase 3, step 4. `RecordRows::writePlaces()` finds the places
    in a record's text, looks each part up among the tree's, writes the parts that are new and links
    the record to every part once. `update_places()` hands it the two soundex functions.
    - The inherited function kept every place it had seen in a global list for the rest of the page
      and did not ask the database for those again. The list was not cleared when a save took a
      place away, and its keys did not name the tree. Saving one record twice on one page would
      link it to a place that is gone; no way to do that was found (two pending edits of one record
      are accepted as one save), so nothing is known to have gone wrong. The service keeps no such
      list and asks the database for each part.
    - That costs a query for each part of each place of each record in a whole-tree import. Timed
      on SQLite with a made-up tree of 2,000 people, two places each, 349 places in all: 1.4 seconds
      where it was 1.0. Not timed on MariaDB.
    - A new place takes the number after the highest in the table, asked each time, where a count
      was kept for the page.
    - Pinned by unit tests as PhpGedView has it: a place of the first level is not the record's;
      once a part is new, everything below it is written without looking; a part is looked for as
      a pattern, so `%` in a name finds any; an empty part is a place without a name.
    - The rows written down in 231 are unchanged on both databases.
    Nothing a user sees changes. Media and a person's own row are still to move.

237. **A person's row, a media object's row and a record's media links are written in `src/`.** The
    last part of the fourth piece of Phase 3, step 4: `RecordRows::writePerson()`, `writeMedia()`
    and `writeMediaLink()`. With it every insert and delete of a record's rows is in `RecordRows`,
    and `functions_import.php` prepares no statement for them.
    - What stays in `app/`, handed in as values: whether a person is taken to be dead, the number
      another program gave the record (`$USE_RIN`), the sex, a media file's ending and title as the
      `Media` class reads them, and the two row numbers from `get_next_id()`, which counts them for
      the page.
    - What also stays, and is not a row: `update_media()` and `insert_media()` still find the
      picture lines in a record, give a picture written inside a record an ID and a record of its
      own, and leave out a picture that is already there with the same file and title. That
      rewrites the text being saved, with five globals. It moves with the one save (piece 5).
    - The picture made from lines inside a person's record still has no name row until it is saved
      itself (decision 231). Not changed here: the fix is to send the new record through the same
      save as any other, which is piece 5.
    - `IndexText`'s rules for the ending and the title (decision 30) are now applied inside the
      service; the three calls in `app/` that applied them are gone.

238. **A record that changes goes through one `save()` or `remove()` in `src/`.** The first part of
    the fifth piece of Phase 3, step 4. `RecordRows::save(tree, text, write)` reads the ID and the
    kind from the text, takes the record's rows away and has them written again as one piece of
    work; `remove(tree, text)` takes them away. `update_record()` is the call, and
    `update_record_rows()` is gone.
    - A text that does not start as a record is refused with `NotARecord` before anything is taken
      away. The message the page shows ("ERROR: Invalid gedcom record.") is printed by
      `update_record()`, not from inside the service.
    - The transaction is `Transaction::run()`, as the rest of `src/` has it, where `update_record()`
      opened and closed one by hand (decision 59). Nothing changes in what is undone: a failure
      while writing leaves the old rows, and a save inside a larger piece of work is left to it.
    - What writes the rows is still handed in as a function, and is `import_record()`: it rewrites
      the picture lines, builds the inherited record classes and calls the `write…()` methods one
      by one. Moving that order into the service, so that the whole-tree import and a save call
      the same writer, is the rest of piece 5.
    - `import_record()` still prints a message of its own for a text it cannot read; a save never
      gets there, the import of a whole file can.

239. **The order a record's rows are written in is in `src/`, and what the inherited classes read is
    handed over as one thing.** The second part of the fifth piece of Phase 3, step 4.
    `RecordRows::write(tree, id, kind, text, reading)` writes the places, the dates, the links, the
    names and then the row with the text, as `import_record()` did line by line. A save and the
    import of a whole tree both get there through `import_record()`, so they share the writer.
    - `RecordReading` is the interface for what the service cannot tell from the text: the forms of
      the names, the reading of a date, whether a tag is a known fact, the two soundex methods, and
      for a person the sex, dead or alive and the number another program gave. `record_reading()`
      in `functions_import.php` answers it with the inherited classes; step 5 answers it from
      `src/`. `update_places()`, `update_dates()` and `update_names()` are gone.
    - A person is asked for sex, death and number only when the person's row is written, last, as
      before: asking whether someone is dead also tries to note the answer on a row that is not
      there yet.
    - The date a file's head is given is now added before the head's rows are written, where it was
      added between its links and its row. A date on the first level is no dated fact, place or
      link, so the rows are the same; the fixture says so.
    - Still in `app/`: `update_media()` and `insert_media()` rewrite the picture lines of the text
      before any row is written, with their globals, and write the media rows from there.

240. **`reimport-record` cannot be built on the inherited reading of names and dates; it waits for
    step 5.** The fourth thing to find out for Phase 3, step 4. The writer is in `src/` now
    (decision 239) and the command line could call it, but it must be handed a `RecordReading`, and
    the only one there is asks the inherited classes.
    - What those need, read from the code: a person's names come from `Person::_addName()`, which
      reads four settings of the tree (`$UNDERLINE_NAME_QUOTES`, `$NAME_REVERSE`, `$unknownNN`,
      `$unknownPN`), the language arrays and `whatLanguage()`; `_getAllNames()` asks the privacy
      rules whether the name may be shown; `GedcomDate` reads the language and the calendar
      settings; `class_gedcomrecord.php` loads every other record class and the client for other
      sites. That is `session.php`, which from the command line takes a browser's variables set by
      hand (decision 188).
    - Writing only the rows that come from the text alone (links, a family's row, a source's row)
      would put back a person without names or dates and say nothing of it. Not done.
    - So the command is the first use of step 5: when names and dates are read in `src/`, a
      `RecordReading` that needs no `app/` is what it is handed. Until then a record whose rows are
      lost is put back as before: from a backup, or by saving it again in the browser, which
      writes every row.
    - For the owner: step 4's "done when" names this command. Everything else in it holds but the
      picture lines (decision 239). Whether step 4 is ticked with the command moved to step 5, or
      stays open until it exists, is not decided here.

241. **A record's picture lines are read in `src/`.** The last part of the fifth piece of Phase 3,
    step 4. `RecordPictures::write()` is `update_media()` and `insert_media()`: it writes a media
    object's row, notes which media any other record shows and in what order, and gives a picture
    written inside a record an ID and a record of its own. `update_media()` is the call;
    `insert_media()` is gone.
    - `PictureReading` is what it asks the inherited code: what a media object's text says of
      itself (`Media`), an ID for a new one (`get_new_xref()`), and the lines a record keeps for a
      picture that moved out (`subrecord_createobjectref()`). `PicturesWritten` is what it gives
      back: the record's text as it is to be kept, and the new media records, which
      `update_media()` writes to the file an import makes.
    - Shown to write what the old code wrote: a made-up tree with pictures of every kind below was
      imported, and five people were saved with such pictures through the raw-text form, once with
      `main` and once with this; the rows (`tests/rows.php`), the tree's file and the ID counters
      were the same. The first run differed in one row, which is how the rule about a picture
      with no file (below) was found.
    - Kept as PhpGedView has it, pinned by unit tests, and **wrong in ways the owner should know**:
      - A media object with the file and title of another in the tree is left out. Saving a media
        object so that it matches another therefore takes it out of the tree, and the records that
        showed it keep a line that points at nothing. On an import the page prints "Invalid GEDCOM
        format" for it.
      - The title is compared with `LIKE`, so "100% made_up" is the same as "100 percent madeXup".
      - A media object that names no file is the same as none.
      - Any line with a digit, a space and "OBJE" in it starts a picture: "1 NOTE see 1 OBJE in the
        box" becomes a media object whose record starts "0 NOTE".
      - A picture written inside another takes its place; the outer one's file is lost.
      - An import that does not keep the tree's media counts new media IDs from 1, so a picture
        written inside a record can be given the ID of a media object further down the file; the
        tree then has two with one ID.
      - A picture given a record of its own gets a row among the media and nothing else: no name
        row, no links (decision 231). Sending it through `RecordRows::save()` would be the fix.
      None of these is changed here: this pull request moves the code and the fixture is the proof.
    - Changed, and not reachable as far as was found: the tree in which a media object with the
      same file and title is looked for is the tree being written, where it was the tree the page
      was opened for (`PGV_GED_ID`).
    - A row's number is the one after the highest in its table, asked when the row is written,
      where `get_next_id()` kept a count for the page (as for places, decision 236). Nothing else
      writes these two tables.
    - Gone with `insert_media()`: `$zero_level_media`, which nothing read, `$tempGlobal`, and the
      filling of `$found_ids`, which nothing read either. `$media_count` and an empty `$found_ids`
      are still set, because the import page keeps both between its steps.
    - With this, step 4's "done when" holds but for `reimport-record` (decision 240).

242. **Phase 3, step 4 is done: saving a record is one service.** What the brief asked for, and how
    each part stands:
    - Every delete and insert of a record's rows is in `src/Tree/` (`RecordRows`, `RecordPictures`)
      with unit tests and no global. `functions_import.php` holds the calls and what the inherited
      classes read, behind two interfaces (`RecordReading`, `PictureReading`).
    - A save is `RecordRows::save()`, all or nothing, and refuses a text that is no record without
      printing; a save and a whole-tree import share one writer.
    - `tests/fixtures/rows.txt` is unchanged since it was written down, but for the day of the
      import that should never have been in it (decision 231), and passes on both databases. The
      forms' checks and the page comparison pass unchanged.
    - **Not done, and moved by the owner:** `bin/yooper reimport-record`. It needs names and dates
      read outside `app/` (decision 240), so it is the first thing step 5 delivers. The owner
      chose to tick step 4 without it.
    - Left in `app/` on purpose: `import_record()` still makes the text ready (the standard form,
      a `_UID`, the date of a file's head), keeps the highest ID seen, and writes each record to
      the file an import makes; `update_media()` still keeps the import page's counters.
    - Open for the owner, from decision 241: the things PhpGedView gets wrong with pictures. The
      owner asked for three to be fixed, each in a pull request of its own: a media object taken
      out of the tree when its file and title match another's, a note that mentions "1 OBJE" taken
      for a picture, and two media objects given one ID by an import.
    - Not found out: where the rows of 4.3.0 differ from these; the reference site's database is
      still read by no test.

243. **A media object with an ID of its own is always kept.** The first of the three picture faults
    the owner asked to have fixed (decisions 241 and 242). PhpGedView left a media object out when
    the tree had another with the same file and title: saving one so that it matched another took
    it out of the tree while the records that showed it kept their line, and an import printed
    "Invalid GEDCOM format" for the second of two such objects and left it out of the tree's file.
    - Now the row is written whatever other media objects say. Only when the tree has a row with
      this very ID, file and title is it not written a second time: that is an import that keeps
      the tree's media, where the row is there before the record comes. Such a record now gets
      its names and links written and stays in the tree's file, where it was left out of both.
    - Not changed: a picture written inside a record with the file and title of a media object
      the tree has is still that media object, and gets no record of its own. That is the use the
      comparison was made for.
    - Not changed either: on an import that keeps the tree's media, a media object whose ID the
      tree has with another file or title is written beside it, two rows with one ID; and a media
      object that names no file is written again each time.
    - `PicturesWritten::$text` is never empty now, so `import_record()` no longer gets to its
      message for a media object; the lines are left as they are.
    - The smoke test saves a media object with the file and title of M1 and finds it, M1 and the
      line of the person who shows it in place. Seen to fail without the fix.

244. **A picture starts at a line that is one, not at a line that mentions one.** The second of the
    three picture faults the owner asked to have fixed. PhpGedView looked for a digit, a space and
    "OBJE" anywhere in a line, so "1 NOTE see 1 OBJE in the box" was taken out of the record and
    made into a media object whose record started "0 NOTE".
    - A picture now starts at a line that is a level from 1 up, `OBJE`, and then nothing or a
      space and more. `1 OBJECT` and `1 _OBJE` are not pictures either.
    - The same looseness in three more places, fixed with it: a record is a media object when its
      first line says so, not when any line holds "0 @...@ OBJE"; a picture points at a record
      when its first line does, not when a note below it holds "OBJE @...@"; and the ID a picture
      written inside a record is given is put into its first line only, where it was put after
      every " OBJE" in the picture, a title's too.
    - Not changed: a picture written inside another still takes its place (decision 241).
    - The smoke test saves a person with such a note and finds the note in the record and no new
      media object. Seen to fail without the fix (seven media objects before, eight after), on a
      copy with its own `vendor` folder.

245. **An import counts new media IDs from after the highest in the file.** The third of the three
    picture faults the owner asked to have fixed. An import that did not keep the tree's media
    counted from 1, and looked only among the records already imported for an ID in use. A picture
    written inside a person's record became M1; the file's own M1, further down, was imported
    beside it, and the tree had two media objects with one ID.
    - `YooperGEDView\Tree\HighestIdNumber::inFile()` reads the file once before the import, in
      pieces of a megabyte, and gives the highest number among the IDs of its media objects, read
      from an ID as the import reads it. `uploadgedcom.php` starts the count one after it, and
      after the tree's own count as well when the tree's media are kept. `update_media()` no
      longer sets the count.
    - A file the function cannot read (one named by an address, not a path) gives 0, and the count
      starts at 1 as before.
    - Not changed: the count kept for the tree after an import is one higher than it need be when
      two pictures in the file were the same; an ID is skipped.
    - Only an import was at fault. A save asks for an ID among all the tree's records.
    - The smoke test gives the first person of a tree's file a picture and imports the file: no
      ID is held twice, and the picture's record is in the file the import writes. Seen to fail
      without the fix (the picture was M1, one ID held twice), on a copy with its own `vendor`.

246. **The other four picture faults of decision 241 are closed.** The owner asked for the rest
    after the three of decisions 243 to 245.
    - **A title is compared as it is written.** Whether the tree has a media object with a
      picture's file and title was asked with `LIKE`, so "%" in a title was any text and "_" any
      letter, and a picture could be taken for another. The signs now stand for themselves
      (`LIKE ... ESCAPE`). Capitals and small letters are still the same, as the database has it.
    - **A picture line inside a picture is one of its lines.** PhpGedView started a new picture
      there and lost the outer one's file. The inner lines now go into the outer picture's record
      as they are; nothing is made of them.
    - **A picture written inside a record that names no file stays as it is.** PhpGedView gave it
      an empty media object and a line in the record pointing at it. There is nothing to show, so
      no media object is made and the lines stay in the record. An ID is still used up for it. A
      media object with an ID of its own that names no file is kept, once for its ID.
    - **A picture given a record of its own gets every row a media object has**: its name, its
      links, as if it had been saved itself (the open point of decision 231). `update_media()`
      hands the new record to `RecordRows::write()`. The smoke test's check that saving every
      record again changes no row left such media objects out; it no longer does.
    - Not changed: media objects that earlier versions made this way have no name row until they
      are saved once, by an edit or a new import. Nothing looks for them.
    - Not changed: a line inside a picture that is no line of a record still stays in the record.
    - The rows fixture is unchanged: the sample tree has no picture written inside a record.

247. **"Remove object" and "Remove links" on the media page act on the one object asked for.**
    Found on the site's trial copy after decision 243 and reported by its keeper. The three
    actions "Delete file", "Remove object" and "Remove links" share one piece of `media.php`,
    which gathers every media object of the tree that names the same file. That is right when
    the file is deleted. For the other two it took the other objects as well: their records were
    removed and the people who showed them lost the line.
    - Reproduced on a trial site with two media objects that name one file under different
      titles, so it could be reached before decision 243 too; that decision made it easier, since
      two objects may now also share a title.
    - Now the other objects are gathered only when the file itself is deleted. One line of
      `media.php`.
    - "Delete file" still removes every media object of the tree that names the file, and still
      refuses when another tree names it.
    - The smoke test removes one of two objects that name a file and finds the other, and the
      records that show it, as they were. Seen to fail without the fix. "Remove links" was tried
      by hand on a trial site: the object is given a new ID without its links, and the other
      object is left alone.

248. **Phase 3 goes on with its fifth step, and the step has its brief.** Domain classes, starting
    with the person. `docs/NEXT.md` holds the brief, written from a look at the code: what a record
    is gets worked out by some 5,600 inherited lines that also ask the database, read settings, decide
    privacy and print HTML, and saving needs only a small part of it, which `RecordReading` and
    `PictureReading` already name. Of the ten forms `Person::_addName()` gives a name, the seven the
    index takes depend on the record's text alone; the two for display depend on the reader's
    language and stay where they are for now. So the step reads names, sounds-like codes and dates
    for the index in `src/` first, each held against the rows fixture, then delivers
    `bin/yooper reimport-record` (188, 240, 242), then moves the classes one kind at a time with the
    inherited class asking the new one. How far the last piece goes before the step is called done
    is the owner's to say. Nothing in the program changes with this entry.

249. **A person's names for the index are read in `src/`.** The first piece of step 5 (248).
    `Tree\PersonNames::inRecord()` is handed a person's record and gives, for every name and every
    other spelling under it, the seven forms the table of names takes; `record_reading()` uses it
    for a person. `Person::_addName()` is not edited and still makes what pages show. What was found
    out first:
    - The seven forms need the record's text and nothing else. Settings and the reader's language
      touch only the two display forms, which stay in `app/`.
    - PhpGedView's upper-casing is a table of 264 letters and PHP's own is not the same: PHP changes
      732 more letters below U+2D00 ("š", "ť", "ß" to "SS") and turns a dotless "ı" into "I" where
      the table gives "İ". A tree's rows were written with the table, so the table came along as
      `Text\IndexUpperCase`. A surname "Šťastný" therefore still sorts as "ŠťASTNÝ"; that is a fault
      of the old table, written down here and not changed in this piece.
    - Side by side on a test site, 54 made-up people with hard names (no surname, only a surname,
      words before a surname, titles, endings, nicknames, several surnames, "Mc", parts typed as
      "??", other spellings, four alphabets) got the same 63 rows from the old reading and from the
      new, sounds-like codes included. Those rows are the unit tests' expected values.
    - Odd results that are what PhpGedView writes and are kept: a name with `SURN` and no `GIVN`
      gets no given names at all, though the name line has them; "John/Smith" is kept as
      "JohnSmith" given names first; a title with no given name ("Sir /Lancelot/") is kept as
      "Sir @P.N. Lancelot".
    - The import tidies spaces in a line before a record is read, so a name with spaces to spare
      was not a case of its own.
    Not done: the names of a family, a source and a picture (piece 4), the sounds-like codes
    (piece 2).

250. **The two sounds-like codes of a name are made in `src/`.** The second piece of step 5 (248).
    `Text\SoundsLike::plain()` and `::daitchMokotoff()` give what `soundex_std()` and `soundex_dm()`
    give; `record_reading()` uses them when a record is saved. The Daitch-Mokotoff table (507 runs
    of letters, and the fifteen replacements made first) is `Text\DaitchMokotoffSounds`, made from
    PhpGedView's file and not changed. The searches by sound still call the old functions, so both
    must give the same codes: 20,193 made-up words (the hard names of 249, and random runs of the
    table's own letters with spaces, marks and five more alphabets) were put through both, and no
    code differed. What was found out first:
    - The tables load outside `app/` with nothing but a constant defined; nothing in them depends on
      a setting or a language.
    - `Character_Substitute()`, called first by both old functions, changes nothing: it works on a
      copy and throws the result away. So "ae" is not read as "ä", and the new code does not either.
    - Nor does the old code take the spaces out before it codes a name of several words as a whole
      (`strtr()` with nothing to put in their place changes nothing). The codes are as if it had,
      since a space has no sound.
    - The limits (51 plain codes, 36 Daitch-Mokotoff codes) are applied before doubles are taken
      out, so a long name of the same words over and over keeps few codes. Kept as it is.
    - The Daitch-Mokotoff method asks which alphabet a word is in (Hebrew and Arabic count a sound
      said twice). That is `Text\Alphabet`, PhpGedView's `whatLanguage()`. The old code works out
      the number of a letter of three or four bytes wrongly (it takes the second byte twice), so
      Chinese, Thai and Vietnamese letters are told by a number that is not theirs; the answers
      happen to be right for the letters tried. Kept, because the codes depend on it, and written
      down here.
    Not done: the searches by sound still use the old functions; they move with the pages.

251. **A date is read for the index in `src/`.** The third piece of step 5 (248).
    `Tree\IndexedDates::inText()` gives what `GedcomDate` gave `record_reading()`: for each date in
    a text its day, month, year, first and last day number and calendar. `GedcomDate` and the
    calendar classes are not edited and still print and compare dates on the pages. What was found
    out first:
    - Six calendars are read: Gregorian, Julian, Hebrew, French republican, Hijri and Roman. The
      Roman one is a name only: its day numbers are 0, and a Roman year alone ends the day before
      it starts (0 to -1). A calendar the program does not know gives no date, unless the month's
      letters belong to one calendar only; then that calendar is used whatever was named.
    - Text that is no GEDCOM date is still read: a year of three or four digits and a month from
      anywhere in it ("summer of 1885" is 1885, "6/12/2025" is 2025). Nothing at all is a date with
      no year in the Gregorian calendar. Kept; whether such a date is told to the person saving is
      `Tree\DateText` (189).
    - The site's language chooses between two classes for a Hebrew and for a Hijri date, which
      differ in what they print and not in their numbers. So the index needs no language.
    - Hebrew day numbers came from PHP's calendar extension, and were 0 without it. They are now
      worked out in `Tree\HebrewCalendar`, which gives what the extension gives for every year,
      month and day from year -2 to 10000 (4.8 million compared, invalid ones included). A host
      without the extension now gets Hebrew dates indexed rightly. Above year 32767 the extension
      wraps round and the new code does not; such a year is not indexed either way.
    - 60,030 made-up date texts (every calendar and month, words before, double dates, years before
      Christ, double years, marks, remarks, nonsense) were read by old and new: the same, but for
      that wrap.
    Not done: `GedcomDate` on the pages; the fourth piece (a reading that needs no `app/`).

252. **Saving a record reads it from its text alone.** The fourth piece of step 5 (248), all but
    the pictures. `Tree\TextRecordReading` answers `RecordReading` for every kind of record and is
    handed the record's ID, kind and text, whether the tree goes by `RIN`, the oldest age and the
    year. `record_reading()` and the lines of `import_record()` that built a `Person`, `Family`,
    `Source`, `Repository`, `Media` or `GedcomRecord` for every record saved are gone; the import
    and the save make no inherited record object. What was found out first:
    - The index of names keeps none for a family, so a family's names (made from its partners'
      records) are not needed to save one.
    - A source goes by its titles, a repository by its names, a media object by its title at the
      first level or else under its file, each with the other spellings under it. A note and any
      other kind go by their ID, because the import built them as plain records; a record with no
      such line goes by its ID too, and a media object by its file's name in upper case.
    - The facts the program knows are the 395 tags of the English file; no language adds one. They
      are `Tree\KnownFacts`. A site that added a fact in a file of its own would no longer have
      it indexed under an `EVEN` of that type; none is known to.
    - Whether a person is dead is asked of the person's own record only when saving (rules 1 to 3
      of `Privacy\AliveOrDead`), which needs the year of a date in the Gregorian calendar:
      `IndexedDates::gregorianYear()`, the same as the old code for 40,000 made-up dates.
    - The inherited classes did two things to a record before they read it, which the new reading
      does not: they blanked what whoever was saving may not see, and they merged in the record of
      another site where the record has an `RFN` line. So a name in the index could depend on who
      accepted the change. Now it never does; the index holds what the record says, and privacy is
      asked when a row is shown. This has been so for a person's names since 249.
    - Side by side on a test site, a made-up file of every kind (the 54 hard names, seven people
      for dead-or-alive, sources, repositories, media, a note, a submitter, a family) got the same
      326 rows from old and new: names, dates, people with sex, other number and dead-or-alive,
      and all that `tests/rows.php` prints.
    Not done: `record_picture_reading()` still asks `Media` and the database for a picture written
    inside a record; it is the rest of this piece. `Person` and the others are untouched and still
    serve every page.

253. **`bin/yooper reimport-record` writes one record's rows again.** The fifth piece of step 5
    (248), the command decisions 188, 240 and 242 put off until a record could be read outside
    `app/`. `reimport-record <tree number> <record ID> [--from=<file>] [--apply]` takes every row
    kept for the record away and writes them from the record's text, as a save does, in one
    transaction: `Tree\RecordReimport`, with `RecordRows`, `RecordPictures` and
    `TextRecordReading`. It loads nothing of `app/`.
    - The text is the one the tree has. When the tree has lost the record's own row, `--from` names
      a GEDCOM file in UTF-8 that has the record; its text is taken as the file has it, with plain
      line ends. What an import tidies in a line is not tidied.
    - Without `--apply` the rows are written, counted and undone, so the command says what it
      would do by doing it. It prints the tree's number, the record's ID and kind, and for each
      table the count of rows and what it was: never a name, a date or the text (188). With
      `--apply` it is noted in the site's log, by ID.
    - Whether the tree goes by `RIN` and the oldest age come from the tree's stored settings; the
      year is the day's.
    - Refused for now, with nothing changed: a media object (its own row is written where its
      file is read) and a record with a picture written inside it (it would be given a record of
      its own, which needs a new ID from the inherited code). A record the tree has never holds
      such a picture; one from a file may.
    - The smoke test takes a person's name and links away, has the command say what it would
      write, then write it; then takes every row of the person away and has them written from a
      file; `check-tree` finds nothing after each, on SQLite and on MariaDB.
    Not done: media objects; the picture reading in `src/` (the rest of the fourth piece); many
    records at once (a tree is imported again for that).

254. **What a picture's text says, and the ID of a new media object, are read in `src/`.** The rest
    of the fourth piece of step 5 (248). `Tree\TextPictureReading` answers `PictureReading` from
    the text alone, and `Tree\NewMediaIds` gives out the IDs; `record_picture_reading()` and
    `subrecord_createobjectref()` are gone from `functions_import.php`. Saving a record and
    importing a tree no longer build a `Media` object or call `get_new_xref()`.
    - The title is the one at level 1, else the one at level 2, else the file; the file is the one
      at level 1. Kept as PhpGedView has them: `ABBR` stands in for a title that is not there; a
      title that is `0` counts as none; a level 2 title is taken wherever it is, a source's among
      them; `<br />` in a value becomes a line end; of a value with two `@` only what is between
      the first and the last is kept, without its `CONC` and `CONT` lines.
    - The file's ending in the media row stays empty. `Media` worked it out only when a page asked
      for the file's size, never when a row was written, so the column has never held anything.
    - The lines a record keeps for a picture are the pointer, then the picture's notes, `_PRIM`
      and `_THUM` lines, with a backslash put before every quote and backslash (`addslashes()`),
      as before. That is a fault from the days the text went into a query as it was: a note with
      an apostrophe in a picture written inside a record is kept with a backslash in it. It is
      not mended here, so that this change moves the reading and nothing else.
    - A new ID is the tree's prefix for media and a number no record of the tree has, nor one
      that waits to be accepted. An import counts on its own from where `uploadgedcom.php` starts
      it (245), and the count goes on by one for each ID, whatever was passed over; anything else
      takes the count the tree keeps in `nextid` and moves it on. `update_media()` hands in the
      import's count and takes it back, and says which IDs wait to be accepted.
    - Changed: a value with two `@` is no longer looked up as the ID of a record of the tree (it
      was, and when there was such a record its continuation lines were read instead of the
      picture's). And a tree that keeps no count for media starts one at 1 and passes over what
      is taken; when the tree's file happened to be in memory, PhpGedView read the highest ID
      from it each time and kept no count.
    - Compared before the old code was let go: 2,400,000 made-up picture texts read both ways,
      none differ; a made-up file with pictures written inside people, a family, a source and a
      fact, imported with the old code and the new, gives the same 183 lines of rows, records
      and file.
    Not done: `reimport-record` for a media object and for a record with a picture written inside
    it; the backslashes; the sixth piece.

255. **`reimport-record` takes media objects and pictures written inside a record.** The rest of
    the fifth piece of step 5 (248), which 253 refused until a picture could be read in `src/`
    (254). `Tree\NoPictureReading` is gone.
    - A media object is written again like any other record: its row among the media, from its
      text, and the rows any record has. The rows that say which records show it are those
      records' and stay.
    - A picture written inside a record can only come from a file named with `--from`; the tree's
      own text of a record never holds one. It is treated as a save treats it: it becomes the
      media object of the tree with the same file and title, or is given a record of its own with
      every row a media object has, and the record keeps a line that points at it. The command
      says how many media objects were made, or would be.
    - A new ID is the tree's prefix for media, from its stored settings, and the next number of
      the count the tree keeps, passing over IDs that records have and IDs that wait to be
      accepted (read from the pending changes of that tree). Without `--apply` the count is put
      back with everything else.
    - Whether lines that go on are joined with a space is the tree's stored setting too.
    - The media object made this way is in the database only, as one made when an edit is
      accepted is. The command does not touch the tree's GEDCOM file, for any record.
    - The smoke test spoils a media object's title and name and has them written again, with
      what shows it left alone; then hands the command a file with a picture inside a person,
      without `--apply` (nothing made) and with it (one made, pointed at, named); `check-tree`
      finds nothing after each, on SQLite and on MariaDB.
    Not done: many records at once; the backslashes of 254; the sixth piece.

256. **The note of a picture written inside a record keeps its quotes.** The fault 254 wrote down
    and left. The lines a record keeps for such a picture (the pointer, and the picture's notes,
    `_PRIM` and `_THUM` lines) went through `addslashes()`, from the days a text went into a query
    as it was. With prepared statements the backslashes were simply stored: a note `It's ours`
    became `It\'s ours` in the record's text, in the row that says the record shows the picture
    and, on an import, in the tree's file. `Tree\TextPictureReading` now keeps the lines as they
    are written.
    - It changes what is stored from here on, for an import, an accepted edit and
      `reimport-record --from`. The media object made for the picture was never affected: its own
      note was always kept as written.
    - What is stored already is not touched. A record saved with such backslashes keeps them
      until it is edited; there is no telling a backslash the program added from one somebody
      wrote, so nothing goes looking for them.
    - `tests/fixtures/rows.txt` has no such note and is unchanged. The smoke test's import of a
      picture inside a person now has a note with both kinds of quote, and looks for it, as
      written, in the person's text, the row and the file.

257. **The inherited `Person` asks `src/` what a name's text says.** The start of the sixth piece of
    step 5 (248). `Person::_addName()` read every name a second time, with the same rules as
    `Tree\PersonNames` (249): two copies of 120 lines that had to stay alike. It now asks
    `PersonNames::ofName()` for the given names, the surname, the name with what is not known
    marked, and the forms to list and sort by, and keeps only what a page shows of them: the
    surname-first order of some languages, the starred name, and the words for a part that is not
    known in the name's own alphabet.
    - Compared before the old copy was let go: the 54 hard names and 60,000 made-up ones, under
      each of the four settings of `NAME_REVERSE` and `UNDERLINE_NAME_QUOTES`, 457,680 names in
      all; every form of every name is the same.
    - Dropped: the `spfx` form of a name, which nothing in the program reads.
    - Find-out 5 of the brief, roughly, by calls from outside the class (method names shared with
      other record classes are counted with them): the link to the person's page (129 calls), sex
      and its picture (64 and 62), dead or alive (40), the families as a spouse and as a child (34
      and 17), the label on a chart (34), the birth date (26) with its estimate (15), names (18
      direct, and every `getFullName()` behind them), the death date (9) with its estimate (8),
      places of birth and death (7 each). The order this gives for the rest of the piece: names
      (here), then sex and dead or alive, then the dates of birth and death, then the families.
      The facts shown on a person's page (`parseFacts()` and the `add_*_facts()` methods) are HTML
      and privacy together and come last, if at all.
    - Not here: a `Person` class of its own in `src/` and its repository. Nothing would ask them
      yet; they come with the first thing that needs a person without the inherited class.
    Not done: the rest of the sixth piece.

258. **The inherited `Person` asks `src/` for the dates of its events, and step 5 is closed there.**
    `Tree\Person` is a person as the record says: handed the text, with no database, settings,
    language or HTML. It gives the names (through `PersonNames`) and, for one kind of fact, the
    date of each as written. `Person::getAllEventDates()`, behind the dates and years of birth and
    death on every list, chart and page, asks it; the inherited class still asks whether the
    viewer may see the person, and still makes a `GedcomDate` of each text and keeps those it can
    read.
    - The facts are read as `GedcomRecord::parseFacts()` and `Event` read them: a fact is a line
      of level 1 and what is under it; `1 EVEN` or `1 FACT` with `2 TYPE BIRT` is a birth when
      the kind is one of the 395 the program knows; of several `2 DATE` lines under one fact the
      last counts; a date that looks like a pointer loses its `@`.
    - Compared before the change: 400,000 made-up records, the dates of birth (`BIRT`, `CHR`,
      `BAPM`, `_BRTM`, `ADOP`) and of death (`DEAT`, `BURI`, `CREM`) found both ways; none differ.
      The unit tests' cases were asked of the old code as well.
    - Changed: for an editor who looks at a person with a change that waits to be accepted, the
      list of facts for the page has the new facts merged in, and a date of birth or death asked
      after that could come from one of them. It now always comes from the record as it is. And a
      fact kind a site added to its own language file no longer makes `1 EVEN` count as that kind
      here, as in the index since 252.
    - The owner closed the sixth piece here (path A): names (257) and dates. Not built, and left
      for a later step with a brief of its own: sex and dead or alive, the families, the places,
      the facts of the person's page, the same for `Family`, `Source` and `Media`, and the
      repositories that own the SQL. Nothing asks for a repository yet.
    - Of the brief's "done when", what is left is the owner's: `reimport-record` in a release's
      changelog. It is under "Not yet released".

259. **Step 5 is finished as step 5b, and the step has its brief.** The owner asked to finish the
    domain classes before the next release. `docs/NEXT.md` holds the brief, written from a look at
    the code, and the brief of step 5 is gone from there (its findings are entries 248 to 258).
    The step moves what a record says in its text (a person's sex, families and places; a
    family's partners, children and marriage; the titles and files of the other kinds) to classes
    in `src/` that the inherited classes ask, and the SQL that fetches a record to a repository.
    Left out on purpose, for Phase 4: the facts of a person's page and everything that makes
    HTML; and `getInstance()` with its cache stays where it is. Nothing in the program changes
    with this entry.

260. **What a person's record says of sex, families and places is read in `src/`.** The first piece
    of step 5b. `Tree\Person` now also answers the sex, the IDs of the families the person is a
    spouse in and a child of, which of the parents' families counts as the first (one marked
    `_PRIMARY`, else one by birth, else one that says nothing, else the first), how the person
    is a child of a family (`PEDI`), and the places of the events of one kind. The inherited
    `Person` asks it in `getSex()`, `getSpouseFamilyIds()`, `getChildFamilyIds()`,
    `getPrimaryChildFamily()`, `getChildFamilyPedigree()` and a new `getAllEventPlaces()`;
    `TextRecordReading` asks it for the sex, so that rule is written once. The three helpers
    that read lines of a record (`get_gedcom_value()`, `get_sub_record()`, `get_cont()` as
    ported in 254) moved from `TextPictureReading` to `Tree\GedcomLines`, because two classes
    use them now. Old and new were run side by side on 300,000 made-up records: none differ.
    What the look at the classes found (find-out 1 of the brief; the whole table is in the pull
    request): from the text alone answer, for a person, the things above and the names and
    dates (257, 258); for a family, the IDs of partners and children, `NCHI`, divorced and not
    married, and the marriage's dates, places and type; for a source the titles and the
    author; for a repository the name; for a note its first line; for a media object the title
    and the file's name. Everything else asks the database, another record, a setting, privacy,
    the file system or makes HTML, and stays. One thing differs: for an editor looking at a
    person with a change waiting to be accepted, the places of birth and death are those of the
    record as it is, as its dates have been since 258. Not done: pieces 2 to 5 of the brief.

261. **What a family's record says is read in `src/`, and so are the dates and places of any
    record's events.** The second piece of step 5b. `Tree\Family` answers the IDs of the two
    partners and of the children, the number of children the record gives, whether it has a
    divorce, an annulment or a separation, whether it says the two never married, and the first
    marriage with its lines. The inherited `Family` asks it where it read the text itself: when
    it is made, when it lists its children and when it looks up the marriage. Which of the two
    partners is the husband, and whether the people are there and may be seen, is still worked
    out in the inherited class. `Tree\Facts` now holds the reading of a record's facts of one
    kind with their dates and places (it was inside `Tree\Person` since 258 and 260), and the
    inherited `GedcomRecord` asks it in `getAllEventDates()` and `getAllEventPlaces()`, so a
    family's marriage dates and places on the lists come the same way as a person's birth and
    death; the two methods added to the inherited `Person` for that are gone again. Old and new
    were run side by side on 300,000 made-up family records: none differ. PhpGedView's two
    rules for a child's line are both kept as they were: the list of children takes any
    `1 CHIL @...@` however spaced, the count takes only lines that start with it. One thing
    differs: for an editor looking at a family with a change waiting to be accepted, the
    marriage dates and places on a list are those of the record as it is. Not done: pieces 3
    to 5 of the brief.

262. **What a source, a repository, a shared note and a media object say is read in `src/`.** The
    third piece of step 5b. A class each: `Tree\Source` (titles, author), `Tree\Repository`
    (names), `Tree\Note` (the text on the record's own line), `Tree\MediaObject` (titles, with
    the rule for which level the title stands at; the one title and the file a row is written
    with). `Tree\NameLines` finds the lines that name a record and the other spellings under
    them; the inherited `GedcomRecord::_getAllNames()` asks it, and the inherited `Source`,
    `Repository`, `Note` and `Media` hand it what their class in `src/` found. `Media` asks
    `MediaObject` for its title and file when it is made from a text, and `Source::getAuth()`
    asks `Source`. `TextRecordReading` and `TextPictureReading`, which write the rows when a
    record is saved, ask the same classes, so each rule is written once. Old and new were run
    side by side on 300,000 made-up records, with the tree's setting for lines that go on both
    ways: none differ. Stays in the inherited classes: a note's name cut at 100 characters
    (the ellipsis is the language's), a media object's own note and kind (they look up other
    records), and everything about the file on the disk. Two things differ, both as 254
    already has for saving: a title, file or author with two `@` in it is no longer looked up
    as the ID of a record, and (260, not said there) how a person is a child of a family is
    read without the space the tree's setting may put between the pieces of a line that goes
    on, which no `PEDI` line has. Not done: pieces 4 and 5 of the brief.

263. **Fetching a record's row is a repository.** The fourth piece of step 5b.
    `Tree\RecordRepository` owns the SQL that fetches one record by its ID from the table of
    its kind, and from every table in turn when the kind is not known; it has unit tests on
    SQLite. The six `fetch_*_record()` functions and `fetch_gedcom_record()` in
    `functions_db.php` are one line each now and ask it. It remembers no record, only its
    prepared statements, and it tells each query to whoever counts them, so the page's count of
    queries and the query log hold them as before. What was found first (find-out 3 of the
    brief): a row has the kind, the ID, the tree and the text under the same four names for
    every kind, plus `i_isdead` and `i_sex` for a person, `f_husb`, `f_wife`, `f_chil` and
    `f_numchil` for a family, `m_titl` and `m_file` for a media object; a record that is not in
    the database is then looked for on another site (an ID with a colon) and, for an editor,
    among the changes waiting to be accepted, and that stays in `getInstance()`; the cache in
    `$gedcom_record_cache` is read only there, by the advanced search and by three functions
    in `functions_db.php`, and stays. Forty-four pages (charts, lists, the pages of each kind
    of record, as an administrator and as a visitor) were fetched from a trial site with the
    old and the new code: the same, apart from the random numbers a page makes. On the test
    tree of 16 people a chart takes about a hundredth of a second either way; the difference
    is within what two runs differ by, and a large tree was not measured. Not done: piece 5,
    the `find_*_record()` functions.

264. **The text of a record comes from the same repository, and step 5b is done.** The fifth piece.
    `Tree\RecordRepository` also gives the text of one record from the table of its kind, the
    text of a record of any kind, and a record's kind. `find_person_record()`,
    `find_family_record()`, `find_source_record()`, `find_media_record()`,
    `find_other_record()`, `find_gedcom_record()` and `gedcom_record_type()` ask it; no SQL that
    fetches a record by its ID is left in `functions_db.php`. What was found first (find-out 4
    of the brief): none of these functions kept a record, only a prepared statement each, so
    all 200 calls could be answered by the repository as they are, and none can give a text
    that an edit in the same request has replaced. `find_gedcom_record()` keeps its second
    try, the way LIKE compares, which finds I123 for i123 on a database that tells IDs apart
    by case; as in PhpGedView that try takes `_` and `%` in an ID for any character and any
    text; that is left as it was, not looked into here. Sixty-eight pages (charts, lists, the pages of each kind of
    record, IDs in the other case, an ID that is not there; as an administrator and as a
    visitor) were fetched from a trial site with the old and the new code: none differ. With
    this the brief of step 5b is done and gone from `docs/NEXT.md` (entries 260 to 264): what a
    record says in its text is answered by classes in `src/` that are handed text, and
    fetching a record is one class with tests. Left where the brief left it, for Phase 4: the
    facts of a person's page, labels, links and everything that makes HTML; and
    `getInstance()` with its cache, the changes waiting to be accepted and records of other
    sites. The changelog of the next release says so.

265. **Nothing is fetched from an address while a PDF is made, and one advisory against the PDF
    library is listed as accepted.** On 2026-12-26 `composer audit` began to fail on every pull
    request: an advisory (GHSA-w76r-cf73-c2vx, PKSA-2q83-1815-s24b) says TCPDF below 7.0.0 fetches
    any address it is handed as a picture, a style sheet or a font, and follows where the answer
    sends it. There is no fix for version 6, the one in use. Tried against a listener on this
    machine, the report's PDF class fetched for a font named by an address, for a picture at
    one, and for `<img>` and `<link>` in text it writes as HTML. The font was open to anyone who
    may run a report: its name comes from the request (`vars[fonts]`). In the address of a
    page the check for break-in attempts refuses it ("an address inside an address"); sent as
    a form sends it, with the token a page gives its reader, nothing did. A picture's file is
    looked for with `file_exists()` before it is handed on, which an `http` address does not
    pass; other schemes, and whether a record's text can carry such tags into a report, were
    not tried. The library is closed to all of them alike.
    - **What is changed.** `YooperGEDView\Report\PdfSources` says what may be handed on: a font
      by a plain name, a file that is an ordinary file on this machine and is named without a
      scheme or one of the library's marks. `PGVRPDF` asks it in `AddFont()`, `Image()` and the
      two methods every other read of the library goes through (`getCachedFileContents()`,
      `fileExists()`). A font that is not a plain name becomes `dejavusans`; a picture that is
      not a file here is left out, as one that is missing always was. The same listener is
      asked nothing afterwards, by any of the five ways tried; a picture on the machine, with
      and without see-through parts, is still drawn. The smoke test asks for a report with a
      font at the test server's own address and looks in the server's log.
    - **Why not version 7.** Tried first: it is another program behind the old name. It makes no
      PDF until font files are built in a step of their own, two methods the report class
      calls are gone and so is the class that draws the picture for two-step sign-in. That is
      a piece of work with pages to compare, not a change of number; it is on the roadmap
      (Phase 4).
    - **The exception.** The owner chose this (26 December 2026) and allowed the one entry:
      `config.audit.ignore` in `composer.json` names this advisory and no other, with the reason
      beside it. Any other advisory, against this library too, fails the check as before. The
      entry goes when the library does.
    - **Not closed here.** `Annotation()` with a file to attach asks the library's own check
      whether the file is there; no report calls it. The web page form of a report writes
      `<img>` for the reader's browser and is not part of this. The report file's `<PGVRImage
      file="...">` takes any picture file on the machine that the web server can read, as it
      did; not looked into here.

266. **The fifth release, `5.0.0-alpha.5`, closes steps 4, 5 and 5b of Phase 3.** Saving a record as
    one service (230 to 242), the faults with pictures found beside it (243 to 247), the domain
    classes (248 to 258) and the rest of them with the record repository (260 to 264), and
    reports that fetch nothing while a PDF is made (265). The tag `v5.0.0-alpha.5` goes on the
    commit that carries this entry, and is the owner's to make; a tag of that name made on an
    earlier commit, before 265 held the release up, is made again here. The database and the
    settings are as in `5.0.0-alpha.4`: no schema file, no setting and nothing in the container
    image's set-up has changed since that tag, nothing is converted on the first page after the
    update and nothing has to be done by hand. `bin/yooper reimport-record` is new for a site's
    keeper; it changes nothing without `--apply`. With this the last condition of the brief of
    step 5b holds: a release's changelog says the step is done.

### Left for later (Phase 3)
- The GEDCOM upload on the tree settings page takes its folder from the request. Only administrators reach it,
  and only by a form.
- An add-on's language file that refers to other `GLOBALS` names in its texts will find them not replaced.

### Found on the way, not changed
- A site made new on a MariaDB server whose default character set is latin1 gets latin1 tables, and the list of
  people for a letter ends in a PHP error ("Illegal mix of collations") when the letter has forms outside latin1
  (N and Ń). `upgrade-from-pgv` converts the tables and the error goes. Moved sites are converted that way;
  nothing is changed for a new one yet (decision 175).
- Asked for with parameters no link of the program writes, some inherited pages end in a PHP error instead of a
  message: `edit_interface.php` (an action without its record, a module that is not installed),
  `clippings.php` (a record that is not there), `find.php`, `reportengine.php` (no report named) and
  `changelog.php`. Nothing is changed and nothing private is shown. They get their checks as each page moves
  behind the front controller's own (Phase 3). Asked with nothing at all, as the sweep of decision 195 asks,
  three end in a PHP error for someone they let in: `expand_view.php` (anyone; no person named),
  `ical.php` and `edit_quickupdate.php` (a signed-in user whose account is not tied to a person of the tree).
  The sweep lists the three and fails on a fourth. `index_edit.php`, `edit_interface.php`,
  `individual.php` and `family.php` write a warning to the log the same way.
- The check for break-in attempts still refuses any address that holds `<`, `>`, `"`, `%`, `{`, `}` or `;` once
  decoded, so a search for `50%` or `a;b` gets a 403. It goes when output is escaped by templates (Phase 4).
- The same check refuses any program that does not call itself a browser or a known search engine (`curl`,
  `Wget`, `Python`, an empty name). A monitoring probe has to name a browser.
- A rule for one user cannot be made in a browser. The settings page lists users by number and sends the
  number, and accepts only a user name, so the rule is dropped without a word. PhpGedView 4.3.0 does the same.
  The privacy test sends the name, which the page takes, to try the rule itself.
- A member who is shown living people only when they are close relatives, and is not shown a niece, is still
  shown the family she is a child of, with her in it (`relative`, F4 and I10 in `tests/fixtures/privacy.txt`).
  PhpGedView 4.3.0 does the same.

### Known risk: comparisons that changed meaning in PHP 8
Item 8 is one case of a wider change: in PHP 8, `0 == ''` and `0 == 'abc'` are false where PHP 5 said true. Such
code raises no error or warning; it just takes the other branch. There is no reliable automatic finder. The
defence is the page comparison against the reference site (the 4.3.0 release on PHP 5.6), which is why that is
the reference site was built, and after it the tests of the privacy rules (101).
