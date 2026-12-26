# Roadmap: from PhpGedView 4.3.0 to YooperGEDView

## Where things stand

- **Phases 0 to 2 are done.** The program runs on PHP 8.3, its known security weaknesses are closed, and no page
  changes anything when it is only asked for by address (decision 171). Release `5.0.0-alpha.2` closes Phase 2
  (decision 172).
- **A family site runs it on the internet**, moved from PhpGedView 4.3.0 with `upgrade-from-pgv`, behind a
  proxy that carries HTTPS, every tree behind a sign-in. Its users edit the tree every day.
- **What the first weeks of real use taught.** The serious problems found since the site went live were in
  saving data, not in keeping strangers out. A date too large for a database column stopped a save halfway and
  took a person out of the database (decision 173). The tests had not seen it: they run on SQLite, which keeps
  any number in any column, and the site runs on MariaDB, where the tables do not keep transactions either
  (decision 174).
- So the order changed: **first every save was made safe and tested on the database the site runs on**
  (release `5.0.0-alpha.3`, decision 190); now the rebuilding of Phase 3, in small steps that each ship.

Scope: `app/` (PhpGedView 4.3.0) is modernized in place (path B, below). Pages keep their current look until
Phase 5.

## Next

Each line is one pull request or a short run of them. **`docs/NEXT.md` holds a work brief for each open
line**: why, what is there already, what to do, when it is done, and the traps.

- [x] **Saving is safe and tested on the database the sites run on**: the smoke test on MariaDB, InnoDB
  tables, values that fit their columns, saves that are all or nothing, the editing forms tested as a person
  uses them, `bin/yooper check-tree`, dates the program cannot read pointed out. Eight steps, decisions 174
  to 190, released as `5.0.0-alpha.3`.
- [x] **Phase 3, step 2: the checks every page needs run before the page.** One table says what each page
  needs at the least, one check holds every request to it, and the smoke test asks every page as every kind
  of user. Decisions 192 to 201.

- [x] **Phase 3, step 3: privacy as one service that every read goes through.** The rules for who is
  shown what are in `src/Privacy/`, with unit tests that run every line of them; the inherited functions
  call them. Every raw read of a record that shows text was tried on a site, and those that showed
  something kept were fixed. Decisions 203 to 228; what is left for the owner is in 228.
- [x] **Release `5.0.0-alpha.4`**: Phase 3, steps 2 and 3. Decision 229.

- [x] **Phase 3, step 4: saving a record as one service.** The deletes and inserts of a record's rows
  are in `src/` with unit tests and a fixture of the rows that must not change. Decisions 230 to 242;
  `bin/yooper reimport-record` moved to step 5.

- [x] **Phase 3, step 5: domain classes, starting with the person.** Names, sounds-like codes and dates
  are read in `src/`, saving and importing ask nothing of the inherited record classes, and
  `bin/yooper reimport-record` is there. The inherited `Person` asks `src/` for its names and dates; the
  owner closed the step at that. Decisions 248 to 258.

- [x] **Phase 3, step 5b: the rest of the domain classes.** What a person, a family, a source, a
  repository, a shared note and a media object say in their text is answered in `src/`, and fetching a
  record is a repository. The facts of a person's page and everything that makes HTML wait for Phase 4.
  Decisions 260 to 264.
- [x] **Release `5.0.0-alpha.5`**: Phase 3, steps 4, 5 and 5b. Decision 266.

Then the further steps of Phase 3, in the order given below. Each gets a brief in `docs/NEXT.md` before it
is started.

## Phases

Each phase ends with the test suite passing and a site that still works.

### Done: Phases 0, 1 and 2
The reasons and the details are in `DECISIONS.md`.

- **Phase 0, safety net.** Composer, PHPStan with a blocking baseline, CI on every push, a sample tree, the
  smoke test, the reference site with PhpGedView 4.3.0 on PHP 5.6, the page comparison against it, and the
  privacy tests that hold this program to what 4.3.0 shows.
- **Phase 1, PHP 8.3.** The program's code fixed for PHP 8; SOAP, PEAR, the CMS bridges and remote-site linking
  removed; TCPDF and PHPMailer from Composer; a container image on PHP 8.3 with MariaDB 11.4, pinned by digest;
  English only.
- **Phase 2, security core.** Argon2id passwords and reset by one-time link; safe sessions; a limit on failed
  sign-ins; two-step sign-in with one-time codes (decisions 128 to 133); an audit log; a CSRF token on every
  form; no page changes anything by address (decisions 137 to 171, held by a test that asks every page); one
  request object for all input; no `eval`, no `unserialize`, no settings or pending edits kept as PHP files
  that are run; the site's settings from the environment; the risky administration pages and the web
  installer deleted; uploads checked and kept out of the web server's reach; media sent only after the
  privacy check; security headers; nothing in a page fetched from another site.

Carried forward from them:
- [x] Unit tests for the privacy rules, when they become a service of their own (Phase 3).
- [ ] Mail other than the password link and the approval, and PDF for reports other than the individual
  report, are not reached by the tests.
- [ ] Comparisons that changed meaning in PHP 8 (see "Known risk" in `DECISIONS.md`): the page comparison is
  the defence; it needs more pages and more shapes of data.
- [ ] Most input is still unchecked text (`sent_*`), to be given a pattern or a type as each page is worked on.
- Not planned: random stored names for media. A media record names its file, the name is part of the
  family's GEDCOM, and the file is sent only after the access check.

### Phase 3. Architecture
The largest piece of work. Cut into steps that each leave a working site, each worth a release on its own.

1. [x] **One door**: every request for a page goes through `app/front.php`, which runs only what is on the
   list in `YooperGEDView\Http\Routes` (decision 136).
2. [x] **The checks every page needs run before the page**: signed in or not, which tree, whether the tree
   needs a sign-in, whether the user may see or edit it. Done once in front of every page, so that no page
   can forget one (`YooperGEDView\Http\Access` and `Gate`, decisions 192 to 201). The pages whose own
   check was a plain redirect have lost it; the ones that keep a check are listed in decision 201.
3. [x] **Privacy as one service that every read goes through**, with its own unit tests; the privacy tests
   from outside stay as they are and must pass unchanged.
4. [x] **Saving a record as one service**: delete and write a record's rows, in a transaction, with the
   checks of item 3 in "Next". The forms and the import call it (decisions 230 to 242).
5. [x] **Domain classes** (decisions 248 to 258, and 260 to 264 for the rest, step 5b under "Next").
   (`Person`, `Family`, `Source`, `Media`) with no database or HTML inside, and
   repositories that own the SQL, one record type at a time, starting with the person.
   `bin/yooper reimport-record <tree> <record ID> [--from=<file>] [--apply]` comes first: it rebuilds one
   record's rows from its text, or from a file when the row is gone, and needs a person's names and dates
   read outside `app/` (decisions 188 and 240; moved here from step 4 by the owner, decision 242).
6. [ ] **A small service container** in place of `global`, file by file as each is touched; the PHPStan level
   for `app/` goes up as the globals go.
7. [ ] **Schema changes as numbered migrations** that run on start-up; the `db_schema_N_M.php` chain is the
   starting point.
8. [ ] **The page scripts move out of the folder the web server serves**, one group at a time; addresses
   without `.php`, and the old ones redirect.

### Phase 4. Output layer (still the same look)
- [ ] Templates with escaping on by default; HTML moves out of the logic functions (`functions_print*.php`,
  692 hand-escaped spots at the start).
- [ ] Tighten the Content-Security-Policy: no scripts or styles written into the HTML, no code run from text.
- [ ] Translations in a standard format (gettext or equivalent), English only; adding a language is one file.
- [ ] Passkeys, beside the one-time codes.
- [ ] **Reports on a PDF library that is kept up.** TCPDF 6 gets no more fixes; version 7 is another program
  behind the old name (fonts built in a step of their own, two methods the report class calls gone, the picture
  for two-step sign-in drawn by another class). Until then nothing is fetched while a PDF is made and one
  advisory is listed as accepted in `composer.json`; the entry goes with this line (decision 265).
- [ ] The check for break-in attempts stops refusing addresses with `%`, `;` and the like once output is
  escaped by the templates.

### Phase 5. Later
- [ ] **A theme of the program's own: a bold one.** Asked for by the owner: its own logo, colours and type in
  place of the five inherited themes and the plain wordmark (decision 157). It comes with the templates of
  Phase 4, so that it is made once and not five times.
- Statistics charts drawn on the site itself; a redesign of the pages; Prototype and script.aculo.us replaced;
  a JSON API; GEDCOM 7 import and export.

### Phase 6. Checking and enriching the data
Finding mistakes in a tree, and help from outside sources. Each step is useful without the next.

- [x] **Consistency checks on the site's own data, sending nothing anywhere** (decision 134): dates out of
  order, parents too young or too old, possible duplicates, missing basics, on a page for editors. Still to
  come: marking a finding as looked at and right as it is, and likeness of names beyond the same spelling.
- [x] **Place names from GeoNames** (decision 164): suggestions for a place the tree does not know yet, under a
  free account of the site's own, turned on by its administrator. Only place names are sent. Still to come:
  coordinates kept with the place, and OpenStreetMap's Nominatim as a choice that can run on the site's server.
- [ ] **Suggestions from shared trees, for people who have died.** WikiTree first: its API is open and holds
  public profiles only. Matches go to an editor as suggestions, through the pending-changes review.
- [ ] **FamilySearch**, if the steps above leave a need: it needs a registered application and each user's own
  sign-in.

Rules for anything that talks to another service:
- Nobody the program treats as living is ever sent, in any form.
- For the dead, the least that finds a match: a name, a year, a place. Not whole records.
- The site fetches; it never uploads the tree.
- Nothing is changed without an editor's say.
- Keys come from the environment or the site's settings, never from the code; the content security policy
  lists each service by name.
- Each service is off until the site's administrator turns it on.

Not available to build on: Ancestry and Find a Grave publish no API; MyHeritage's is for partners. Terms
change, so each provider's are read again before work starts.

## How the work is run

- **Releases.** A tag `v<version>` on `main`, made by the owner; `CHANGELOG.md` says what is in each. A site
  runs a release, or a commit of `main` when a fix cannot wait, never a branch.
- **Problem reports.** Users report from any page; each report waits in the site's bucket with the lines of
  the log from the minutes before it (decision 165). The site's keeper passes the technical view on, and
  marks a report done with the version that mended it. A report that shows data at risk goes before
  everything else in "Next".
- **Sites.** A site running PhpGedView 4.3.0 runs `upgrade-from-pgv` on a copy, tries the result, and then
  runs one fixed version. Sites never carry patches of their own; anything they need goes into a release here.
- **Backups.** The database is the only full copy of a tree: the site writes edits to the GEDCOM file only
  when that file can be written, and the first site's cannot. A backup is of the database, taken before every
  update; an export gives a GEDCOM file whenever one is wanted.

## Upgrade path from PhpGedView 4.3.0
Goal: anyone with a PhpGedView 4.3.0 site gets to YooperGEDView with one command and no hand editing.

- One command-line tool, `bin/yooper`: `install` (new site), `upgrade-from-pgv` (existing site),
  `set-password` and `password-link` (an account whose password cannot be reset by mail), `two-factor-off`
  (a lost phone), `reports` and `report-done` (the problem reports), `check-tree` (rows of a tree that do
  not fit together, after a restore or an import). No web installer.
- `upgrade-from-pgv` takes a copy of the old database and `index/` folder. It looks first and changes nothing
  without `--apply`; runs no file of the old site; removes the old password hashes; carries each tree's
  settings, privacy settings and pending edits over as data, and refuses a file that holds anything else;
  takes the database settings from the environment; says which old files and features are no longer used.
- [ ] It works in place on the copy and keeps no old tables beside the new ones: going back means going back
  to the original.
- [ ] Media is left where it is; no checksums are recorded.
- Tested in CI on a made-up old site, and on the database and folder that 4.3.0 itself wrote on the reference
  site (`tests/reference/moved.sh`), with the privacy tests run on the result.
- GEDCOM export and import stays as the fallback route in and out.

## Test infrastructure
All of it uses made-up data (`tests/fixtures/`), so it can live in this public repository.

| Layer | Purpose | Status |
|---|---|---|
| Syntax check, static analysis, style, shellcheck | Catch breakage without running anything | In CI, blocking |
| Unit tests (`composer test`) | PHPUnit tests of the new code in `src/` | In CI, blocking |
| Local server (`tests/serve.sh`) | The program on PHP 8.3 with SQLite; no Docker or database server needed | Works |
| Container image | Builds, starts with MariaDB, creates its tables, sets up an administrator, limits sign-ins, mails a password link | In CI, blocking |
| Smoke test (`tests/smoke.sh`) | About 610 checks on a freshly set-up site: every listed page and report as visitor and administrator with no PHP error, every form carrying its token, the sign-in, session and forged-request rules, who may change what, uploads, exports, saves that fail halfway | In CI, blocking, on SQLite and on MariaDB (`SMOKE_DB=mariadb`, job `smoke-mariadb`) |
| Address sweep (`tests/address-changes-nothing.php`) | Every page asked by address with every action its code names, as administrator; the database and the files must be as they were | In CI, blocking, inside the smoke test |
| Reference site and page comparison | The untouched 4.3.0 on PHP 5.6 and MariaDB, loaded with the sample tree; the same pages asked of both, every difference explained | In CI, blocking. Still to add: more pages and more shapes of data |
| Privacy tests | What every person and family shows to a visitor, a member, a member limited to close relatives and the administrator, under six sets of privacy settings, written down in `tests/fixtures/privacy.txt` and held against 4.3.0 | In CI, blocking. Still to add: `RESN`, rules for one fact, people on the border of being taken for dead |
| Upgrade tests | `upgrade-from-pgv` on a made-up old site and on 4.3.0's own database, then the smoke test's pages and the privacy tests on the result | In CI, blocking |

## Decisions that set the direction

- **Name:** YooperGEDView. Public, GPL-2.0-or-later, upstream copyright notices kept.
- **Path: B, modernize in place.** Of three paths (move the data to webtrees 2.x; modernize PhpGedView in
  place; rewrite from scratch), B keeps a working site at every step and lets each step be tested against the
  old behaviour. Its cost: a small project carries the security of a program that holds data on living
  people. Design ideas are borrowed from webtrees, which solved the same problems from the same start;
  copying its code would make the fork GPL-3.0-or-later.
- **Languages:** English only; translation support stays in the design.
- **Audience:** public software in the end, so upgrading from PhpGedView is a designed feature.
- **Features still open:** Gramps export, RSS, iCal and support for more than one tree stay unless a reason to
  remove one appears. SOAP, remote-site links and the hit counter are gone.

## Where it started
Measured on the untouched 4.3.0 release: 397 PHP files and about 240,000 lines; 103 page scripts, each its own
entry point; 1,358 `global` statements; 881 loose functions; 779 direct reads of the request arrays; MD5
passwords salted with the session id; no CSRF protection; 12 uses of `eval`; settings kept as PHP files that
the program wrote and then ran; bundled libraries unmaintained at their versions; no tests. Rough share of the
work by phase, as first estimated: 0 = 5%, 1 = 15%, 2 = 25%, 3 = 40%, 4 = 15%.
