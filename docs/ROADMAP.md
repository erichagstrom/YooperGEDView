# Roadmap: from PhpGedView 4.3.0 to YooperGEDView

Status: Phase 1 (runs on PHP 8.3) done as far as the tests reach. Phase 2 (security core) done (decision 171).
Phase 3 is next. A first site runs the program on the internet: moved from PhpGedView 4.3.0 with
`upgrade-from-pgv`, behind a proxy that carries HTTPS, every tree behind a sign-in. Scope: `app/`
(PhpGedView 4.3.0). Backend first; pages keep their current look until Phase 5.

## Next

With a site on the internet the order is: what a stranger can reach first, then what protects an account, then
the large rebuilding of Phase 3. Each line is one pull request or a short run of them.

1. [x] **A limit on the messages a visitor can send** to a tree's contact: three an hour from one address,
   twenty a day from all visitors together (decision 126).
2. [x] **Basic HTTP authentication is gone** (`?auth=basic`, and the iCal page): it was a second way to try
   passwords, and to sign in, without the sign-in page around it (decision 127).
3. [x] **Two-step sign-in (TOTP)**, brought forward from Phase 4: each user can turn on one-time codes for
   their own account (decision 128), and is given ten codes to keep on paper for a lost phone (decision 132).
   A site can require it of its administrators (decision 133).
4. [x] **The site's log is clean after the smoke test**, and the test fails when it is not (decision 129).
5. [x] **Names of the living hidden from visitors by default** on a tree made in this program; a tree that
   was there before, or came from PhpGedView, keeps what it had (decision 131).
6. [x] **The actions the tests do not reach**: saving edits (the raw record and the quick update form), accepting
   changes, uploading media, and adding and deleting users are each done by the smoke test the way a person
   does them. Adding a person or a family on the forms for it is not, and gets its test with the Phase 3 step
   that moves that form.
7. [x] A first tagged release, `v5.0.0-alpha.1`, under the program's own name (decision 156), so that a site
   names a version, not a commit. The base images are pinned by
   digest (decision 130).
8. [ ] Phase 3. Begun: every page is reached through one front controller with a list of the pages there are
   (decision 136). Next: the checks every page needs (sign-in, tree, privacy) move in front of the pages, and
   the privacy rules become one service.

## What the code looks like today

Measured on the untouched 4.3.0 release in `app/` (397 PHP files, about 240,000 lines).

| Area | Finding |
|---|---|
| Structure | 103 separate page scripts in the web root, each its own entry point. No router, no autoloader, no Composer |
| State | 1,358 `global $` statements in 157 files. Settings, user and current tree are all global variables |
| Classes | 27 class files and 18 "controllers", no namespaces. Most logic is 881 loose functions |
| Database | Already PDO with prepared statements (336 `prepare` calls). The best part of the codebase |
| Input | 779 direct `$_GET/$_POST/$_REQUEST/$_COOKIE` reads in 66 files, next to 522 uses of the `safe_GET` regex helpers |
| Passwords | MD5-crypt (`$1$`), with the salt taken from the session id (`includes/session.php:380`) |
| Forms | No CSRF protection anywhere (POST requests fixed in Phase 2) |
| Sessions | Cookie flags not set by the app; a session id can be supplied by the caller in one code path (`session.php:363`) |
| `eval` | (All removed in Phase 2.) 12 uses in PhpGedView's own code: home-page blocks (`index.php`, one with a request value inside the string), the report engine, settings loading (`functions.php:356`) |
| Settings as code | The app writes PHP files and then `require`s them: `config.php`, per-tree `_conf.php` and `_priv.php`, `pgv_changes.php` (pending edits), `lang_settings.php`, `banned.php` |
| `unserialize` | 26 uses in 11 files, on database and session values (none left: decision 115) |
| Risky admin pages | `dir_editor.php`, `editlang*.php` (writes PHP), `pgvinfo.php` (phpinfo), `config_download.php`, `install.php`, `usermigrate*.php`, `client.php` / `genservice.php` (SOAP) |
| Bundled libraries | TCPDF 4.8 (54,800 lines), PHPMailer 5.2.23, PEAR + SOAP (11,700 lines), PclZip, Prototype, script.aculo.us, old jQuery. All unmaintained at these versions |
| Translations | 32,700 lines of PHP arrays in `languages/` |
| PHP 8 | 35 files failed a PHP 8.3 syntax check: 18 of the program's own (now fixed) and 17 in the bundled SOAP, TCPDF and PHPMailer code (removed or replaced in Phase 1). A further 33 calls to removed functions (`each`, `split`, `create_function`, `ereg`) and the magic-quotes code will fail at run time |
| Tests | None |

## The decision

| Path | What it is | For | Against |
|---|---|---|---|
| **A. Move to webtrees 2.x** | Import the data into the maintained fork | Someone else carries security fixes. Weeks, not months | Not a continuation of PhpGedView itself |
| **B. Modernize in place** (chosen) | Keep PhpGedView running, replace it piece by piece behind a new core | Always a working site. Every step is testable against the old behaviour | Long. Old and new code live side by side for a while |
| **C. Rewrite from scratch** | New app on a framework, import the data | Cleanest result | No working site for a long time; privacy rules and GEDCOM edge cases get rediscovered the hard way |

Chosen: **B**, borrowing design ideas (not code blindly) from webtrees, which solved the same problems from
the same starting point. webtrees is GPL-3.0 and PhpGedView is GPL-2.0-or-later, so copying webtrees code makes the
fork GPL-3.0-or-later.

Cost of B: a small project carries the security of an app that holds data on living people.

## Phases

Each phase ends with the test suite passing, and with a site that still works.

### Phase 0. Safety net
- [x] Project name: YooperGEDView (versions start at 5.0.0-dev); keep upstream copyright notices
- [x] Composer project, syntax check and PHPStan at its lowest level (`composer.json`, `phpstan.neon`)
- [x] PHPStan baseline file (`phpstan-baseline.neon`), and the check is blocking (decision 135)
- [x] CI on every push: syntax check, static analysis, dependency audit (`.github/workflows/checks.yml`); tests join when they exist
- [x] Sample tree, local server and smoke test (`tests/`)
- [x] Reference site and page comparison (see "Test infrastructure")
- [x] Tests of the privacy rules from outside, before anything touches them: who is shown what, held against 4.3.0 (see "Test infrastructure")
- [ ] Unit tests for the privacy rules (`functions_privacy.php`), when they become a service of their own (Phase 3)

### Phase 1. Run on a supported PHP (8.3)
Done as far as the tests reach. Details and reasons are in `DECISIONS.md`.
- [x] Fix syntax that PHP 8 rejects in the program's own code
- [x] Fix removed and deprecated function calls, PHP 4 style constructors, and the dead PHP 5 start-up code
- [x] Fix what PHP 8 treats differently at run time on every page and report the smoke test visits
- [x] Remove the SOAP web service, PEAR, the CMS bridges and remote-site linking
- [x] TCPDF and PHPMailer from Composer; PclZip replaced by `ZipArchive`
- [x] Full error reporting; the server decides whether errors are shown or logged
- [x] Container image on the official PHP 8.3 image with MariaDB 11.4 (`Dockerfile`, `compose.yaml`)
- [x] English only: the other language files are removed

Left over from Phase 1:
- [ ] Pages and actions the tests do not reach yet: adding a person or a family on the forms for it, sending mail other than the password link and the approval, PDF for reports other than the individual report
- [ ] Comparisons that changed meaning in PHP 8 (see "Known risk" in `DECISIONS.md`); needs the reference site
- [x] PHPStan baseline for `app/`, and that check is blocking
- [x] `bin/yooper install` creates the first administrator, so the container image can set up a new site without the web installer
- [x] Behind a reverse proxy, the container image takes the visitor's address and HTTPS from the proxy, and from nobody else
- [x] The base images are pinned by digest, and Dependabot offers newer ones (decision 130)

### Phase 2. Security core
- [x] Passwords: `password_hash` (Argon2id). No old hashes need migrating; every account gets a reset
- [x] Sessions: Secure, HttpOnly, SameSite cookies; new session id at sign-in; no caller-supplied ids; idle timeout
- [x] Password reset by one-time link; changing a password ends the user's other sessions
- [x] Sign-in: limit on failed attempts with a temporary lock, and a record of every sign-in attempt
- [x] Audit log of administrator actions in the database, and a page for administrators to read it and the sign-in record
- [x] CSRF token on every POST request, enforced centrally and added to every form as the page goes out
- [x] Links that change something (`?action=delete`, `?logout=1` and the like): a signed-in visitor sent to one by another site had to confirm first, until the links were gone (decisions 38 and 171)
- [x] Those links become POST requests, page by page; the confirmation step then goes
  - [x] User administration: adding, changing and deleting a user, and the clean-up, are done only when a form sent them (decision 137)
  - [x] The list of pending edits: accepting one or all, and taking one or all back (decision 138)
  - [x] "Accept all" and "undo all" in the menu of a record's page, and the same actions on the charts (decision 139)
  - [x] Deleting a tree and choosing the default tree (decision 140)
  - [x] The home pages: adding and removing a favourite, deleting a message or a news item (decision 141)
  - [x] The editing window: deleting a fact or a record, and pasting a fact (decision 142)
  - [x] The media manager's links, and deleting a message in the message window (decision 144)
  - [x] Signing out, and "add to favourites" in a record's menu and in the list at the top of the page (decision 155)
  - [x] Every page gone through for an action an address could still start (decisions 167 to 170); a test asks for every page by address and holds the database and the files against what they were, and the confirmation step of decision 38 is gone (decision 171)
- [x] One request object for all input; remove the direct superglobal reads file by file. Done (decisions 119 to 122): `YooperGEDView\Http\Request` is made once for each request, one line of the inherited code hands PHP's three arrays to it, and a check fails when anything else in `app/` or `bin/` names them (1084 mentions at the start). `import_req_variables()` makes variables only of the fields `editconfig_gedcom.php` and `uploadgedcom.php` name (decision 123). Left for later: most reads are still unchecked text (`sent_*`), to be given a pattern or a type as each page is worked on.
- [x] Remove every `eval`: blocks are called by a name checked against a fixed list, report conditions are worked out by a small interpreter, texts can name only listed values
- [x] Pending edits are no longer a PHP file that is run: they are kept as data (`pgv_changes.json`)
- [x] A tree's privacy settings are data in the database, checked when saved; the file PhpGedView kept them in is read as text once and never run
- [x] A tree's other settings (`_conf.php`, 147 of them) are data in the database too, checked when saved; the file PhpGedView kept them in is read as text once and never run
- [x] No PHP file in the index folder is run: not a tree's settings, and not `lang_settings.php`, `banned.php`, `search_engines.php` or `gedcoms.php` either
- [x] `unserialize` replaced by JSON; values a moved site still holds in the old format are read without making objects (decision 115)
- [x] The site's own settings come from the environment, checked; `config.php` is the same file on every site and nothing edits or generates it (decision 116)
- [x] The site's remaining choices (user themes, switching trees, session length, log rhythm, how messages are kept and addressed) in the database, checked, with a page to change them (decision 117)
- [x] Pending edits are rows in the database, one an edit; a save adds and removes only its own, so two editors no longer lose each other's (decision 118)
- [x] `bin/yooper install` replaces the web installer for creating the first administrator
- [x] One rule for a new password in every place it can be set (12 characters); `bin/yooper set-password` for when the link by mail cannot be used
- [x] Delete `dir_editor.php`, `editlang*.php`, `pgvinfo.php`, `config_download.php`, `install.php`, `usermigrate*.php` (and `changelanguage.php`, which depended on them)
- [x] Uploads: every file checked by name and by content before any page sees it
- [x] Media is served only through the access check: every address under `media/` goes to the program, which
  applies the tree's privacy rules and its sign-in requirement before sending the file (decision 112)
- [x] Uploads are kept in the protected folder (`index/media/`), not in the folder the web server knows as
  media; files already there stay and are found as before (decision 113)
- [ ] Not planned: random stored names. A media record names its file, the name is part of the family's
  GEDCOM, and the file is sent only after the access check
- [x] Response headers: Content-Security-Policy, HSTS, and the three already set in Apache, sent by the program
- [x] Nothing in a page is fetched from another site: the Google chart images are removed
- Moved to Phase 4: tightening the Content-Security-Policy, which needs the templates.

### Phase 3. Architecture
- [ ] Single front controller and router; the page scripts become routes, old URLs redirect
  - [x] One door: every request for a page goes through `app/front.php`, which runs only what is on the list
    in `YooperGEDView\Http\Routes` (decision 136). The pages themselves are still the inherited scripts.
  - [ ] The scripts move out of the folder the web server serves, one group at a time
  - [ ] Addresses without `.php`, and the old ones redirect
- [ ] PSR-4 namespaces and autoloading; a small service container replaces `global`
- [ ] Middleware for sign-in, CSRF, tree selection and privacy, so no page can forget a check
- [ ] Domain classes (`Person`, `Family`, `Source`, `Media`) with no database or HTML inside; repositories own the SQL
- [ ] Privacy as one tested service that every read goes through
- [ ] Schema changes as versioned migrations (the existing `db_schema_N_M.php` chain is the starting point)
- [ ] Raise the PHPStan level as globals disappear

### Phase 4. Output layer (still the same look)
- [ ] Tighten the Content-Security-Policy: no scripts or styles written into the HTML, no code run from text
- [ ] Templates with escaping on by default; HTML moves out of the logic functions (`functions_print*.php`, 692 hand-escaped spots today)
- [ ] Translations to a standard format (gettext or equivalent), English only; adding a language is one file
- [ ] Passkeys, as a second way beside the one-time codes (TOTP) that "Next" brings forward

### Phase 5. Later
- Statistics charts drawn on the site itself (they were Google chart images, removed in Phase 2).
- [ ] **A theme of the program's own: a bold one.** Asked for by the owner. Its own logo, colours and type,
  in place of the five inherited themes' look and of the plain wordmark that stands in for a logo now
  (decision 157). It comes with the templates of Phase 4, so that it is made once and not five times.
- Visual redesign of the pages themselves, replacement of Prototype / script.aculo.us, JSON API, GEDCOM 7
  import and export.

### Phase 6. Checking and enriching the data
Finding mistakes in a tree, and help from outside sources. In this order, each step useful without the next.

- [x] **Consistency checks, on the site's own data, sending nothing anywhere** (decision 134). Dates out of
  order (died before born, married after dying), parents too young or too old, children born after a parent
  died, people old enough to be dead with no death recorded, possible duplicates, missing basics. A page for
  editors (`checks.php`, "Check the tree" in the menu) lists what was found; each finding leads to the record.
  Still to come: marking a finding as looked at and right as it is, and likeness of names beyond the same
  spelling.
- [ ] **Places.** Standard names and coordinates from a place gazetteer (GeoNames, or OpenStreetMap's Nominatim,
  which can be run on the site's own server). Only place names are sent, never people.
- [ ] **Suggestions from shared trees, for people who have died.** WikiTree first: its API is open and holds
  public profiles only. Matches are shown to an editor as suggestions and go through the pending-changes
  review like any other edit.
- [ ] **FamilySearch**, if the steps above leave a need: the largest free tree and record index, but it needs a
  registered application and each user's own sign-in.

Rules for anything in this phase that talks to another service:
- Nobody the program treats as living is ever sent, in any form.
- For the dead, the least that finds a match: a name, a year, a place. Not whole records.
- The site fetches; it never uploads the tree. Shared trees are public and anyone can edit them.
- Nothing is changed without an editor's say.
- Keys come from the environment, like the database password. The content security policy lists each service
  by name.
- Each service is off until the site's administrator turns it on.

Not available as services to build on: Ancestry and Find a Grave publish no API; MyHeritage's is for partners.
Terms change, so each provider's are read again before work starts.

## Order and size

Phases 0 to 2 remove the known weaknesses and are the minimum before the site faces the internet, and even then
behind a reverse proxy with TLS. Phase 3 is the largest piece of work by far. Rough proportions: 0 = 5%, 1 = 15%,
2 = 25%, 3 = 40%, 4 = 15%.

## Decisions
- **Name:** YooperGEDView. Public project, GPL-2.0-or-later, upstream copyright notices kept.
- **Path:** B, modernize in place.
- **Languages:** English only. Translation support stays in the design so others can add a language; the other 55 bundled language files are removed in Phase 1.
- **Audience:** public software in the end, so upgrading from PhpGedView is a designed feature (next section).

## Upgrade path from PhpGedView 4.3.0
Goal: anyone with a PhpGedView 4.3.0 site gets to YooperGEDView with one command and no hand editing.

- One command-line tool, `bin/yooper`, with `install` (new site), `set-password` and `password-link` (an account whose password cannot be reset by mail: the administrator sets one, or hands the user a one-time link), `two-factor-off` (a user who has lost the phone with their one-time codes) and `upgrade-from-pgv` (existing site). No web installer: it was one of the weak points.
- `upgrade-from-pgv` takes a copy of the old database and of the old `index/` folder. What it does today:
  - [x] looks first and changes nothing (a report; `--apply` makes the changes)
  - [x] never runs a file from the old site: `pgv_changes.php` is read as text and carried over as data, and refused if it holds anything but pending changes
  - [x] removes the old password hashes; each user sets a new password by the one-time link, mailed by the site or handed to them by an administrator (`password-link`), or an administrator sets one (`set-password`)
  - [x] each tree's `*_conf.php` is read as text and its settings are kept in the database from then on; a file with anything else in it is refused, and the tree then has the defaults with everything behind a sign-in until its settings are saved again
  - [x] each tree's `*_priv.php` is read as text and its privacy settings are kept in the database from then on; a file with anything else in it is refused, and the tree is shown to administrators only until its settings are saved again
  - [x] says which old files and features are no longer used
  - [ ] works in place on the copy; it does not keep the old tables beside new ones, so going back means going back to the original
  - [x] `config.php` is not read: the database settings are given through the environment, to the command and to the site alike (decision 116)
  - [ ] media is left where it is; no checksums are recorded
- Every later schema change is a numbered migration that runs on start-up, so upgrades between YooperGEDView versions use the same mechanism.
- The upgrade is tested in CI on a made-up site shaped like one PhpGedView 4.3.0 left (no real family data). It is also tested on a database and index folder that 4.3.0 itself wrote: the reference site's (`tests/reference/moved.sh`).
- GEDCOM export and import stays as the fallback route in and out.

## Test infrastructure
All of it uses made-up data (`tests/fixtures/sample.ged`), so it can live in this public repository.

| Layer | Purpose | Status |
|---|---|---|
| Syntax check, static analysis | Catch breakage without running anything | In CI |
| Unit tests (`composer test`) | PHPUnit tests of the new code in `src/` | In CI, blocking |
| Local server (`tests/serve.sh`) | Run the program on PHP 8.3 with SQLite; no Docker or database server needed | Works |
| Container image | Builds, starts with MariaDB, creates its tables, refuses the settings folder, sets up an administrator with `bin/yooper install`, limits sign-ins | In CI, blocking |
| Smoke test (`tests/smoke.sh`) | About 600 checks on a freshly set-up site: about 115 pages and all 19 reports as visitor and administrator, no PHP error or warning, every POST form carrying its token, nothing loaded from another site; what each may see; exports; sign-in, session and forged-request rules; what the check for break-in attempts refuses and what it lets through; who is sent a media file | In CI, blocking |
| Reference site | The untouched 4.3.0 release on PHP 5.6 + MariaDB in CI, loaded with the sample tree; its database dump is the "old site" every upgrade test starts from | Done (`tests/reference/`) |
| Page comparison | Same requests against the reference site and the current code; differences must be explained | In CI, blocking (`tests/reference/compare.php`, explanations in `differences.php`): the words on the smoke test's pages, as visitor and administrator. Still to add: more pages and more shapes of data |
| Privacy tests | What every person and family of the sample tree shows to a visitor, a member, a member limited to close relatives and the administrator, under six sets of privacy settings that the test makes on the settings page: the defaults, names of the living for members only, the dead for members only, privacy by year, relatives only, and rules for one person, one family and one user. The answers are written down (`tests/fixtures/privacy.txt`) and 4.3.0 itself is held against them. Under each, every page of the smoke test is read as each user for a date of a record private to them and for a name hidden from them | In CI, blocking (`tests/privacy.php`, run by the smoke test and by `tests/reference/moved.sh`). Still to add: `RESN` and rules for one fact, which need records the sample tree does not have, and people on the border of being taken for dead |
| Upgrade test | `upgrade-from-pgv` on a made-up old site (unit tests), and on the test site made to look old (smoke test): the old password is refused, the administrator gets in with `set-password`, the carried-over pending edit is there | In CI, blocking |
| Upgrade test on real 4.3.0 data | `upgrade-from-pgv` on the reference dump, then the smoke test's pages and its checks of what a visitor may see, on the result | In CI, blocking (`tests/reference/moved.sh`). The old site includes a pending edit made on 4.3.0 itself, and the privacy tests run on the result |

## Who uses what
- **This repository** is the product: what gets released and deployed.
- **A site running PhpGedView 4.3.0** is the client: it runs `upgrade-from-pgv` on a copy, tries the result, and
  then runs one fixed version of the program. The first such site is live. Client sites never carry patches of their own; anything they need goes into a release here.

## Still open
- Which features can go? Candidates: SOAP service, remote-site links, Gramps export, RSS, iCal, hit counter, multi-tree support. Current default: SOAP, remote-site links and the hit counter go; the rest stay.
