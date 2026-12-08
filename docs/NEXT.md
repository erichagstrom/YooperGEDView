# Work briefs for "Next"

One brief for each open line under "Next" in `ROADMAP.md`, written so that whoever picks a line up can start
without having been there when it was planned. When a brief is done, tick its line in the roadmap and delete
the brief here in the same pull request. The briefs for the eight steps that made saving safe (release
`5.0.0-alpha.3`) are done and gone; what they found is in `DECISIONS.md`, entries 174 to 190. So is the
brief for Phase 3, step 2 (the checks in front of every page), entries 192 to 201. The one open brief is Phase 3, step 3.

A brief says what is known. Where it says **find out first**, that is not known yet: look before building, and
write what you found into the pull request.

## Before any of them

Read `CLAUDE.md` and `docs/CODING-STANDARDS.md` first; they are the rules. What follows is what the rules do not
say and has cost time before.

**How a change is made here**
- Branch from `main`, one purpose a pull request. Program logic that is new goes in `src/` with unit tests
  (`tests/Unit/<Area>/`, namespace `YooperGEDView\Tests\<Area>`, `#[CoversClass]`); `app/` gets the smallest
  call to it, by full name (`\YooperGEDView\Tree\DateIndexRow::fits(...)`), with a comment that starts
  `// YooperGEDView:` and says what was wrong. No reformatting of inherited lines.
- Every pull request adds a numbered entry to `docs/DECISIONS.md`, just before the heading
  `### Left for later (Phase 3)` (the next number is one above the last), and a line under
  `## Not yet released` at the top of `CHANGELOG.md` (add that heading above the newest release if it is not
  there). Write both for the site's owner: what a user saw, what was wrong, what is different now, what is not
  done.
- Before every push: `composer cs` (fix with `vendor/bin/php-cs-fixer fix`), `composer check`,
  `composer stan-src`, `composer test`, `shellcheck -x tests/*.sh tests/reference/*.sh`, `tests/smoke.sh`.
  The smoke test takes about ten minutes; run the others first.
- A new check must be seen to fail without the fix. Copy the repository to a scratch folder, put the file from
  `main` back with `git show main:<file> > <copy>/<file>`, and run `PORT=8300 tests/smoke.sh` there. Say in the
  pull request that it failed and how.
- Never make a check pass by loosening it: no skipped tests, no added ignores, no lowered levels, no
  `sql_mode` made laxer, no explanation in `tests/reference/differences.php` wider than the difference it
  explains.

**How the tests are built**
- `tests/serve.sh <port> <folder>` serves a **copy** of `app/` made when it starts. After changing `app/`,
  start a new one. `tests/provision.php <address> <folder>/app` makes the administrator (`admin`,
  `test-admin-password`) and imports `tests/fixtures/sample.ged`.
- `tests/smoke.sh` sources `tests/checks.sh`. A check is: do something with `curl` or a helper, then
  `result ok "<what holds>"` or `result other "<the same words>"`. Helpers: `as <jar> <curl arguments>` (the
  answer is in `$work/body`; jars are `admin`, `csrf-a` (an administrator), `approved` (the user `member`, not
  an editor), `visitor`, `relative`), `token <jar file>`, `sign_in`, `signed_in`, `no_errors`, `status <page>`,
  `kept <fact> [<value>]` (one fact read from the database by `tests/kept.php`). New sections go just before
  the comment line that starts `# Links from other sites.`
- The last checks of the smoke test fail when the server's output or the site's log holds a PHP error. A check
  that has to cause an error does it on the second site the smoke test makes (`$work/sweep/site`, served on
  `$sweep_port`), whose log is its own. Look for `refuse.php` in `smoke.sh` for how.
- PHP written inside `smoke.sh` fails shellcheck. Put it in a small script under `tests/` and call that.
- A helper script that reads the SQLite file must let go of it: open the connection inside a function, read
  with `fetchAll`, return. A connection or an unread result left open makes every save on the test site wait
  for the lock, and the test hangs with no error.
- When a page's words change, the page comparison (`tests/reference/`, the CI job `reference`) fails until
  `tests/reference/differences.php` explains the difference. Explain exactly that difference.
- All test data is made up. Nothing from a real site, not a name, not a date, not a host name, goes into this
  repository, a commit message or a pull request.

**GitHub**
- Only `gh api` works here (REST). Open: `gh api repos/<owner>/<repo>/pulls -f title=… -f head=… -f base=main
  -F body=@file`. Checks: `gh api repos/<owner>/<repo>/commits/<sha>/check-runs`. Merge, once **every** check
  has finished and passed: `gh api -X PUT …/pulls/<n>/merge -f merge_method=squash -f sha=<head sha>`.
- CI has five jobs (`checks`, `smoke`, `smoke-mariadb`, `image`, `reference`). Wait for all five.

**What the site's keeper does, not you**
- The sites are run from another repository by another session. This repository never holds their data or
  their host details. A change that a site must act on (a migration that takes long, a setting to add, a
  repair) is written into the changelog entry as an instruction to the keeper.

---

## Phase 3, step 3. Privacy as one service that every read goes through

**Why.** What a visitor, a member or a relative is shown of a person is decided by about 1,000 inherited
lines in `app/includes/functions/functions_privacy.php`. They read some forty globals, ask the database as
they go, and are made of comparisons whose meaning PHP 8 changed without raising an error. They are tested
only from outside: `tests/privacy.php` asks a running site and holds the answers to what PhpGedView 4.3.0
shows (`tests/fixtures/privacy.txt`). That says whether the answers are right; it does not say why, and a
rule nobody's sample person happens to meet is tried by nothing. The roadmap's hardening list has waited for
this step: "Unit tests for the privacy rules, when they become a service of their own".

**What is there.**
- The rules, all in `functions_privacy.php`:
  - `is_dead()` (200 lines): whether a person is taken for dead, from their own dates and those of
    parents, spouses, children and grandchildren against `$MAX_ALIVE_AGE`. It writes its answer into
    `i_isdead` (`update_isdead()`).
  - `displayDetailsById($pid, $type)` (330 lines): whether a record's details are shown. Called 46 times in
    25 files. Rules for single users and records, `RESN`, the dead and the living, relationship privacy
    (`get_relationship()`), and per kind of record: a family by its two parents, a source by its
    repository, a media object and a note by the records linked to them.
  - `showLivingNameById()`, `showFact()`, `showFactDetails()`, `FactViewRestricted()`,
    `FactEditRestricted()`: names of the living and single facts (89 calls together).
  - `privatize_gedcom($gedrec)`: the text of a record with what the asker may not see taken out. Called 18
    times; `GedcomRecord`'s constructor (`class_gedcomrecord.php`, line 88) is one, so everything read
    through the classes `Person`, `Family` and the rest has passed it.
  - `checkPrivacyByYear()`, `getUserAccessLevel()`, `get_last_private_data()`.
- The settings are already out: `YooperGEDView\Privacy\PrivacySettings` (checked values, unit tests) and
  its repository. `load_privacy_file()` still spreads them into globals (`forInheritedCode()`), which is
  where the functions above read them.
- Who is asking is read from the `PGV_USER_*` constants, or, when `getUserId()` is not `PGV_USER_ID`, from
  `$_SESSION['pgv_USER_*']`: `functions_export.php` (line 205) makes a made-up user so that a tree can be
  downloaded "as a visitor" or "as a member" would see it.
- `displayDetailsById()` keeps its answers in a `static` array under the tree's name and the record's ID.
  Who is asking is not part of the key.
- Records are also read without the classes: `find_person_record()`, `find_family_record()`,
  `find_gedcom_record()` and their kin are called about 200 times in some 45 files and return the stored text
  as it is. Whether the caller asks before showing it is up to the caller.
- The tests from outside: `tests/privacy.php` under six sets of settings for four kinds of user, then every
  page of the smoke test and the page of every person and family for a private date or a hidden name. In the
  smoke test on both databases, and against 4.3.0 itself in `tests/reference/moved.sh`.
- Dead code: every function is wrapped in `if (!function_exists(...))`, from when a tree's privacy file was
  PHP and could bring its own; `PGV_DEBUG_PRIV` is `false` and writes a file when it is not.

**Find out first.** Write what you find into the pull request of the item it belongs to.
1. **The cache and the made-up user.** Answered (decisions 203 and 204): no download asks anything as its
   maker before it asks as the made-up user, so nothing remembered reaches a file. What was found instead:
   the cart's GRAMPS file was not made as the made-up user at all. Mended.
2. **The raw reads.** Counted and sorted (decision 214): 269 calls of `find_*_record()` in 52 files.
   88 only look something up, 53 show text after a check on the same record, 87 are on the way to
   saving, importing or exporting with privacy of their own, and 41 show something with no check found.
   The 41 were found by reading, not by trying; each is to be tried on a site before it is called a
   leak or changed. One group was tried and did not hold (first line). In the order to take them:
   - *Tried, nothing shown:* the GRAMPS file of the cart, relatives fetched raw
     (`class_geclippings.php:54,110,132`). A living family in the cart, in four orders, made "as a
     visitor": no date of theirs in the file. *Held, and fixed (decision 220):* line 438 (a cited
     source) and `class_grampsexport.php:433` (a media item), which put the title and the file of
     records kept by a rule in a visitor's file. *Cannot be reached today:* line 237 (a sealing's family): a cart with a person
     sealed to parents ends in a PHP error two lines earlier, where `create_lds_event()` reads a
     `$clipping` it was never given. A fault of its own, left; whoever mends it must make the family
     private first. *Found,
     not fixed:* `clippings_ctrl.php:451` hands `create_source()` the record where the ID goes, so a
     source in the cart gets a second, malformed element; nothing private is in it.
   - *A visitor can reach it:*
     - *Held, and fixed (decision 215):* `clippings_ctrl.php:273`, the cart's ZIP packed media files
       named in facts that were left out of the text.
     - *Held, and fixed (decision 216):* `functions_print_facts.php:1214,1215`, a shared note printed
       with the record that cites it. *Tried, nothing shown:* the same under a source citation
       (`:1026`). *Held, and fixed (decision 221):* `functions.php:840` (`get_gedcom_value`), through
       which three reports and the GRAMPS file of a cart gave a note kept by a rule.
     - *Held, and fixed (decision 218):* `functions_print_facts.php:503`, a submitter's name and
       address, of whatever a fact points to.
     - Reports: `reportengine.php:94,102`, `class_reportbase.php:1887,1897,1903` make the raw record
       the report's current one. Most handlers check; `PGVRSetVar` and `PGVRif` read it unchecked.
       *Tried, nothing shown:* all nineteen shipped reports as a visitor, for a living child, a living
       parent and the dead parents of the living: no name, date or place of the living.
       *Held, and fixed (decision 219):* the image handler (3061), which showed the file of a media
       item kept by a rule in the report of a person with all pictures.
     - *Tried, nothing shown:* text of an edit not yet approved, read with no check that the viewer
       may edit: `fanchart.php:211`, `media_ctrl.php:383`, `functions_print_facts.php:1376,1439`,
       `functions_charts.php:442`. An administrator's unapproved edits to a media item's title and a
       family's facts; a visitor read none of it on thirteen pages (a person's five tabs, the media
       viewer and list, the family, the descendancy chart in both forms, the raw record).
       (`gedrecord.php:60` needs `$fromfile`, which nothing sets.)
     - *Held, and fixed (decision 217):* `familybook.php:136`, `functions_charts.php:388`, the date of
       a restricted marriage.
     - *Tried, nothing shown:* the "not married" and "childless" labels from an unchecked family
       (`individual_ctrl.php:1231,1239`, `functions_charts.php:443,447`): a family of one dead and
       one living parent, on twelve pages of the dead one; shown once both are dead. *Held, and fixed
       (decision 222):* the LDS "S" flag (`functions_print.php:2697`).
     - *Tried, no difference:* charts and the cart read relatives' IDs from raw text
       (`familybook.php`, `fanchart.php:337-365`, `clippings_ctrl.php:643-773`). A living child of
       dead parents, as a visitor: the parent's own page, the family's page and every chart show a
       "Private" box that links to the child's ID, and none the name. Only the raw record view
       leaves the link out. Whether a kept relative should show as a box at all is the owner's to
       decide, for all of those pages at once.
   - *Administrators and editors only:* *Held, and fixed (decision 223):* the GRAMPS file of a
     whole tree made "as a visitor" held a cited source as it is kept
     (`class_gedownloadgedcom.php:190`). *Tried, nothing shown:* its families (`:249`); `:424`
     cannot be reached. *Held, and fixed (decision 224):* the merge form
     (`edit_merge.php:63-70`), which listed for a user who may accept changes the facts of a record
     kept from them. *Tried, nothing shown:* a parent's name prefilled in the add-child form
     (`functions_edit.php:459,460`): the form is refused first.
   - *Cannot be reached today:* `individual_ctrl.php:1200`, `functions.php:715`.
   - *No person in it:* six reads of the tree's header (software, place form).
   - *Tried, nothing shown:* `edit_quickupdate.php`, which reads a person's spouses, parents and
     children as they are kept: an editor from whom a rule keeps a husband and a child was shown
     neither on the wife's form, nor the marriage. Search and replace (`search_ctrl.php:297`) is for
     users who may accept changes (decision 170) and works on what the search
     found for them: a record kept from such a user was neither listed nor changed.
   - *Read one by one, nothing more shown:* the `create_*` of the three GRAMPS writers. Beyond the
     reads fixed in decisions 220, 221 and 223 they read another record in two places: a family a
     person belongs to (`class_geclippings.php:54`, `class_gedownloadgedcom.php:250`) and a family's
     parents (`class_geclippings.php:110,132`). Tried with a rule that keeps a family from visitors,
     in a tree's file and a cart's file made for a visitor: the family is written with the links to
     its members that are in the file and the "private" note, and no event, date or place. The rest
     work on the record they are handed, which the callers hand over as the reader is given it.
     `create_lds_event()` of the cart still ends in a fatal error for a person sealed to parents.
     The report handlers were tried through every shipped report (decision 219), not read one by one.
   The pages the sweep does not ask (decision 205) were asked by hand as a visitor for the living of
   the sample tree (decision 225). *Held, and fixed:* the suggestions of given names and surnames
   (`autocomplete.php`), and the forward of a search to the one family it found (decision 226; the
   searches must be asked by POST, by address they search nothing). *Nothing shown:* the lists of
   the general and sound-alike searches, the other suggestions, `search_engine.php`,
   `statistics.php`, `statisticsplot.php`; `module.php` has no module to ask. The advanced search
   was then asked by POST, and it and the other two searches *held, and are fixed:* each counted
   what its list left out ("Hidden : 1"), which told a visitor that the name, date or place they
   tried belongs to someone kept from them (decision 227). The count is still printed by every
   other list (a surname, a family's children, a place), where the reader chose the list and not
   the words; those are the owner's to decide.
3. **What the rules need to know.** For `displayDetailsById()` and `is_dead()`: every global, every
   constant, every call that reaches the database, by line. That list is the service's interface; it
   decides whether one `Records` interface (the text of a record, a family's parents, what links to a
   media object or a note, whether two people are related within a path length) is enough.
4. **Which rules the sample tree never meets.** Answered for the rules as they are now: with a
   coverage driver (`pcov`, not part of the checks) the unit tests run every line of `AliveOrDead`,
   `RecordPrivacy`, `FactPrivacy`, `RecordAsShown`, `PrivacySettings` and `Viewer`. The question
   was: run the privacy tests with coverage of `functions_privacy.php` (or put a counter in a scratch copy): which branches run under none of the six
   settings? Those need a unit test written from reading 4.3.0, and a person in `tests/fixtures/sample.ged`
   only if the answer can be held against 4.3.0 as well.

**Do.** In this order, each a pull request that leaves every check green and the answers in
`tests/fixtures/privacy.txt` untouched.
1. **The sweep is widened.** Done (decision 205): every page the lists ask about a record is asked about
   each record that is private to the user as well, and dates are looked for as a calendar file and a
   GRAMPS file write them too. It found nothing shown that should not be. Not in it: `module.php`, `statisticsplot.php`, `search_engine.php`, and a search or a
   suggestion asked for a hidden person by name; those were asked by hand (decision 225).
2. **Who is asking, as a value.** Done (decision 206): `YooperGEDView\Privacy\Viewer`, made in one place
   (`privacy_viewer()`), and what `displayDetailsById()` remembers is kept by viewer. The export still
   leaves its made-up user in `$_SESSION['pgv_USER_*']` for that one place to read; handing the rules a
   viewer directly comes with items 4 to 6, when they take one as an argument.
3. **Alive or dead.** Done (decision 208): `YooperGEDView\Privacy\AliveOrDead`, handed ways to ask for
   records and to read a date; `is_dead()` in `app/` is the call and the write to `i_isdead`.
4. **May the record be shown, and the name.** Done (decision 209): `YooperGEDView\Privacy\RecordPrivacy`,
   handed the settings, the viewer and a `Tree` to ask; `displayDetailsById()` and `showLivingNameById()`
   in `app/` are the call. `privacy_rules()` keeps one for each viewer and tree.
5. **Facts.** Done (decision 211): `YooperGEDView\Privacy\FactPrivacy`; `showFact()`, `showFactDetails()`,
   `FactViewRestricted()` and `FactEditRestricted()` in `app/` are the call. `privacy_rules()` keeps the
   rules for records and for facts together, one set for each viewer and tree.
6. **The record as the viewer is given it.** Done (decision 212): `YooperGEDView\Privacy\RecordAsShown`;
   `privatize_gedcom()` in `app/` is the call and keeps what was held back for an edit.
7. **Every read goes through.** The raw reads that show text (from 2) ask the service; the ones that only
   look something up are left, and say so in a comment. The `function_exists` wrappers and
   `PGV_DEBUG_PRIV` are gone (decision 213). The privacy globals stay for now: the settings page, the
   search across trees and others still read them.

**Done when.** The rules are in `src/Privacy/` with no global, no session and no database inside, each with
unit tests; `functions_privacy.php` holds calls to them and nothing that decides; every page that shows a
record is in the privacy sweep; `tests/fixtures/privacy.txt` is unchanged and passes on both databases and
against 4.3.0; the page comparison passes unchanged. Tick step 3 in the roadmap and the line "Unit tests
for the privacy rules" in its hardening list.

**Not yet so.** `statisticsplot.php` and `search_engine.php` are in no list the sweep reads, and the
searches and suggestions are asked for a hidden person by smoke checks of their own (decisions 225 to
227), not by the sweep. Whether each raw read that only looks something up says so in a comment (item 7)
has not been gone through. Until those are settled the step is not ticked.

**Traps.**
- This step moves rules; it does not change what anybody is shown. `privacy.txt` is what 4.3.0 decides, on
  PHP 5. Where the code looks wrong and 4.3.0 does the same (`SHOW_LIVING_NAMES` is compared with `>` in
  one place and `>=` in another; `checkPrivacyByYear()` reads the marriage date from the person's record,
  not the family's), keep it, write a unit test that pins it, and tell the owner. A changed answer is the
  owner's to decide, in a pull request of its own.
- The levels are numbers compared with `>=`, and the settings may hold them as text. PHP 8 compares a number
  with a text otherwise than PHP 5 did. `PrivacySettings` hands out integers; keep it so, and compare
  integers only.
- `is_dead()` is asked during import as well (`$import`), with the year passed in, and by the sitemap; its
  answer is stored. A different answer changes `i_isdead` for a whole tree at the next read.
- Relationship privacy asks `get_relationship()`, which is slow and has a cache of its own (`$NODE_CACHE`).
  Behind an interface it must be asked no more often than today: the charts ask for hundreds of people.
  Time the pedigree and the descendancy chart before and after, with relationship privacy on.
- `privatize_gedcom()` leaves what it took out in a global for `get_last_private_data()`, which the edit
  code uses to put the hidden lines back when a member saves a record they see only part of. Lose that and
  a save by a member deletes what they could not see.
- `displayDetailsById()` calls itself (a family asks for its parents, a media object for what it is linked
  to). The cache is what keeps that from being asked twice; a record linked to itself must not loop.
- The made-up user of the export is a real row in the user table, deleted afterwards. If the `Viewer` makes
  it unnecessary, taking it out is its own pull request.
- Names of the living, dates and places must not reach a log, an error message or a test's output. All test
  data is made up; nothing from a real tree goes into a unit test, however good an example it would be.

---

## After this

Before starting the next step of Phase 3, write its brief here in the same form (why, what is there, find
out first, do, done when, traps) as a pull request of its own, and have it merged. A step with no brief is
not started. When a brief is done, tick its line in the roadmap and delete the brief in the same pull request.
