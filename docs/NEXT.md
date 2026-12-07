# Work briefs for "Next"

One brief for each line under "Next" in `ROADMAP.md`, written so that whoever picks a line up can start without
having been there when it was planned. Do them in order: each leans on the one before. When a brief is done,
tick its line in the roadmap and delete the brief here in the same pull request.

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
- CI has four jobs today (`checks`, `smoke`, `image`, `reference`). Brief 1 adds a fifth; from then on wait
  for five.

**What the site's keeper does, not you**
- The sites are run from another repository by another session. This repository never holds their data or
  their host details. A change that a site must act on (a migration that takes long, a setting to add, a
  repair) is written into the changelog entry as an instruction to the keeper.

---

## 1. The smoke test runs on MariaDB as well as SQLite

**Why.** The sites run on MariaDB; every test of saving runs on SQLite, which keeps any value in any column
and never refuses one. Decision 173 was found by a user, not by a test.

**What is there.**
- `tests/serve.sh` already serves on MariaDB when `DB_TYPE=mysql` is in the environment with `DB_HOST`,
  `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`. `tests/provision.php` honours the same. `tests/reference/moved.sh`
  serves a site on MariaDB this way and is the model to copy.
- `tests/smoke.sh` names the SQLite file about fifty times (`$work/site/app/index/test.sqlite`), calls
  `bin/yooper` with `DB_TYPE=sqlite DB_NAME=…` in five places, and sixteen helper scripts under `tests/` open
  `sqlite:` with a file path (`grep -l "sqlite:" tests/*.php`).
- The CI job `checks` has a MariaDB 11.4 service for `composer test-mariadb` (`.github/workflows/checks.yml`);
  it shows how a job gets a database.
- The second site (`$work/sweep/site`) is made by copying the first one's folder, SQLite file and all.

**Do.**
1. One helper, `tests/database.php`, with one function that returns a `PDO` for "the test site's database":
   given a path it opens SQLite; given the word `env` it builds the connection from `DB_*` with
   `YooperGEDView\Database\ConnectionFactory`. Change the sixteen helpers to use it. Their SQL must run on both
   (no SQLite-only functions; check each).
2. In `smoke.sh`: one variable for "the database" and one `yooper()` function, used everywhere the file path
   and `DB_TYPE=sqlite` are written out now. `SMOKE_DB=mariadb tests/smoke.sh` picks MariaDB; without it,
   nothing changes.
3. The second site on MariaDB: it needs a database of its own, filled from the first (`mariadb-dump` piped
   into the second database is enough). `tests/refuse-date.php` (now `tests/refuse.php`) needs a MariaDB form of its trigger
   (`SIGNAL SQLSTATE '45000'`).
4. A CI job `smoke-mariadb` beside `smoke`, with a MariaDB 11.4 service pinned by the same digest, and the
   server left in its default `sql_mode` (strict). Update the table in "Test infrastructure" in the roadmap and
   `tests/README.md`.

**Done when.** Both `tests/smoke.sh` and `SMOKE_DB=mariadb tests/smoke.sh` run every check; if a check can
only mean something on one database, it says so in its own words and the pull request lists each one and why.
CI runs both and both are required to pass.

**Traps.** Expect checks to fail on MariaDB that pass on SQLite: that is the point. Each one is a finding.
Fix it in this pull request if it is a line or two, otherwise list it in `DECISIONS.md` under "Found on the
way" with the failing check left in and reported, and ask the owner how to order them; do not hide it to get
the job green. MariaDB compares text without regard to case by default and SQLite does not; record IDs
(`I12` and `i12`) are where that shows.

## 2. The tables keep transactions (InnoDB)

**Why.** `app/includes/classes/class_pgv_db.php` sets `$DB_ENGINE = 'ENGINE=MyISAM'` for MySQL and MariaDB, and
every `CREATE TABLE` in `app/includes/db_schema/` uses it. MyISAM ignores `BEGIN` and `ROLLBACK`. So the
"all or nothing" of decision 173 holds on SQLite, where it was tested, and **not on a MariaDB site**, unless
its tables were converted by hand. Only the other half of that decision (a date that does not fit is left out
of the index) protects such a site today.

**Find out first.** Which engine the tables of a site moved with `upgrade-from-pgv` have (the reference dump in
CI shows it), and whether any table relies on something only MyISAM has (a `FULLTEXT` index on old versions,
`AUTO_INCREMENT` on a second column of a key). The first site's keeper has looked: its record tables and its
pending edits are all MyISAM, on MariaDB 11.4 in strict mode.

**Do.**
1. New tables are InnoDB: change `$DB_ENGINE` for the `mysql` driver.
2. Existing sites: a schema step (the next `db_schema_N_M.php`; read two of the latest to see the pattern and
   where the target version is set) that converts every table of the program that is not InnoDB, one
   `ALTER TABLE … ENGINE=InnoDB` each, and leaves other drivers alone. It runs on start-up like the others.
   `upgrade-from-pgv` gets the same result for a moved site.
3. The check "a save that fails halfway leaves the person and their names where they were" must run and pass
   on MariaDB (brief 1 gave it a trigger there). Before this change it must fail there: show that.

**Done when.** On MariaDB, after start-up, no table of the program is MyISAM (a `kept` fact reads
`information_schema.TABLES`), the halfway check passes, and the upgrade tests (`tests/reference/moved.sh`,
`composer test-mariadb`) pass on the converted tables.

**Traps.** Converting a large table takes time and locks it; the changelog entry tells the keeper to take a
backup first and to expect the first page after the update to be slow. Do not put the conversion inside a
transaction (DDL commits anyway).

## 3. Every value a form can send fits its column

**Why.** In strict mode MariaDB refuses a value too long or too large for its column, and the save stops where
it stands. Dates are done (`YooperGEDView\Tree\DateIndexRow`, decision 173). The rest are not looked at.

**What is there.** The record tables are made in `app/includes/db_schema/db_schema_2_3.php`; the column kinds
are named in `class_pgv_db.php` (`$COL_XREF` is `VARCHAR(20)`, `$COL_TAG` is `VARCHAR(15)`). Columns a user's
typing reaches, and what feeds each (all in `app/includes/functions/functions_import.php`):

| Column | Size | Fed by |
|---|---|---|
| `places.p_place` | 150 | `update_places()`: each part of a `PLAC` line between commas |
| `name.n_sort`, `n_full`, `n_list`, `n_surname`, `n_surn`, `n_givn` | 255 | `update_names()` |
| `name.n_soundex_*` (four) | 255 | `update_names()`: codes joined with `:`; many name parts make a long list |
| `dates.d_fact`, `link.l_type`, `other.o_type` | 15 | the tag of a fact or record, a custom `_TAG` too |
| every `*_id`, `d_gid`, `l_from`, `l_to`, `pl_gid`, `mm_gid` | 20 | a record's ID; a raw edit can type any |
| `sources.s_name` | 255 | a source's title |
| `media.m_titl`, `m_file` (255), `m_ext` (6) | | `insert_media()`, `update_media()` |
| `remotelinks.r_linkid` | 255 | `update_rlinks()` |

The other tables (users and their settings, messages, news, favourites, blocks, pending edits, the audit log)
are made in the other `db_schema_*.php` files: go through each the same way.

**Do.** For each column: send one character more than fits, through the form a person would use (the raw
edit, `action=updateraw` on `edit_interface.php`, reaches most; see the check "a date too large for the index
of dates" in `smoke.sh`), on MariaDB. Then give it one of two rules and no third:
- **An index of what is in the record** (names, places, soundex, dates, links by tag): the record keeps the
  text as typed; the index gets what fits (cut at a character boundary, `mb_strcut`) or nothing. Searching
  finds the record by the part that was kept.
- **An identity or a thing of its own** (a record's ID, a user name, a title of a news item): refused on the
  form with a message that says what is too long and how long it may be; nothing is saved.

The rule for each kind lives in one small class in `src/Tree/` beside `DateIndexRow`, unit-tested with the
limit, one below and one above, and with text outside ASCII (the limits count characters, a cut must not
split one).

**Done when.** For every row of the table above and every sized column found in the other tables, a check on
MariaDB sends too much and the page answers with the record saved or a message, never a PHP error; the pull
request lists each column with its rule.

**Traps.** This is several pull requests: records first, then the rest. Do not widen a column to make a test
pass; widening is a decision of its own (it changes every site's database) and needs the owner.

## 4. Every save is all or nothing

**Why.** `update_record()` is one transaction since decision 173. The steps around it are not.

**What is there.** `app/includes/functions/functions_edit.php`: `replace_gedrec()`, `append_gedrec()`,
`delete_gedrec()` write a pending edit; for a user whose edits are accepted at once they go on to
`accept_changes()` (`functions_import.php`), which calls `update_record()`, may write the GEDCOM file, and
takes the pending edit away. `edit_changes.php` accepts one or all. `uploadgedcom.php` imports a tree over
several requests, a slice of the file each. `addmedia.php` and the upload in `edit_interface.php` put a file in
place and then write a record. Pending edits are rows (`YooperGEDView\Tree\PendingChangesRepository`).

**Do.** For each of these, write down first what a person would expect if it stopped halfway, then make it so:
- Accepting one edit: the record's rows and the removal of the pending edit succeed or fail together.
- Accepting all: each edit as above; one that fails stays pending and is named on the page; the others go
  through.
- Deleting a record: its rows, and the lines in other records that pointed at it.
- Media: if the record cannot be written, the uploaded file is taken away again.
- Importing a tree: **not** one transaction (it spans requests and can be very large). A slice is one; an
  import that did not finish must be plain to see on the tree's page, which the inherited code already tries
  to do: check that it does, and test it.

Each gets a check that makes the step fail halfway (the triggers of `tests/refuse.php` are the pattern;
widen that script, do not copy it) on both databases.

**Done when.** Each bullet has a check that fails without the change and passes with it, on SQLite and MariaDB.

**Traps.** `update_record()` joins a transaction that is already open instead of starting one
(`inTransaction()`); keep to that pattern so the pieces nest. A file on disk is outside any transaction:
order the steps so that what is left behind by a failure is harmless (a spare file, never a record without
its file).

## 5. The editing forms are tested the way a person uses them

**Why.** The smoke test saves a raw record, uses the quick update form, accepts and takes back edits, uploads
a picture. It has never added a person. The forms that do are the ones the site's users live in.

**What is there.** `tests/quick-update.php` is the model: it signs in, asks for the form, takes every field
the form holds (`formDefaults()` in `tests/browser.php`), changes one and sends it all back, as a browser
does. The editing window is `app/edit_interface.php`; its actions come in pairs, one that shows a form and
one that saves it: `addchild` / `addchildaction`, `addspouse` / `addspouseaction`, `addnewparent` /
`addnewparentaction`, `addopfchild` / `addopfchildaction`, `linkspouse` / `linkspouseaction`, `addfamlink` /
`linkfamaction`, `add` and `edit` / `update` (a fact), `editname` and `addname` / `update`, `addnewsource` /
`addsourceaction`, `addnewnote` / `addnoteaction`, `addnewrepository` / `addrepoaction`, `reorder_*`, and the
deletes. The media form is `app/addmedia.php`.

**Do.** One helper, `tests/edit-form.php`, that does for any of these what `quick-update.php` does for its
form: `<site> <password> <address of the form> <field>=<value> …`. Then a check for each pair above: fill the
form with made-up values, save, accept, and read back from the pages a person would look at (the person's
page shows the child; the family's page shows both; the list by surname has the new name) and from the
database with `kept` (the count went up by one; the links run both ways). Include, each once: a date in
every form GEDCOM has (exact, `ABT`, `BET … AND …`, a year alone), a place of four parts, a name outside ASCII
and one with an apostrophe.

**Done when.** Every pair above has a check on both databases, and the roadmap's carried-forward line about
forms the tests do not reach is gone.

**Traps.** The forms are built by `print_indi_form()` and `add_simple_tag()` in `functions_edit.php` and send
parallel arrays (`glevels[]`, `tag[]`, `text[]`, `islink[]`); a helper that drops a field it does not know
sends a different record than a browser would. Expect to find bugs; each found bug gets its own pull request
with its check, not a silent fix inside this one.

## 6. A tree can be checked and repaired from the command line

> **Split (decision 188).** Item 1 (`check-tree`) is done. Items 2 and 3's repair half (`reimport-record`) are
> built on Phase 3, step 4 (saving a record as one service), not on a start of `app/` made for the command
> line. The smoke check of item 3 does the rest: a row taken away by hand is reported, and put back by hand.

**Why.** After decision 173 a person had no row while three families still named them. Nothing reported it, and
the repair was done by hand with a script written on the spot.

**What is there.** `bin/yooper` is `YooperGEDView\Console\Yooper` (`src/Console/Yooper.php`): one private
method a command, `run()` maps the name to it, `database()` opens the connection from the environment; its
tests are in `tests/Unit/Console/`. The commands so far never load `app/`. `src/Checks/ConsistencyChecks.php`
shows how a class reads a tree's tables with plain SQL. The save itself is `update_record()` in `app/`, which
needs the whole program started.

**Do.**
1. `bin/yooper check-tree [<tree>]`: plain SQL in a new class in `src/Tree/`, no `app/` needed. Reports, with
   counts and record IDs only (never names or record text): links to a record that has no row (`link.l_to`,
   `families.f_husb` / `f_wife`, the IDs in `f_chil`); names, dates, place links and media links whose record
   has no row; a person, family or source row whose text does not start with its own ID; pending edits for a
   tree that is gone. Exit status 1 when anything is found. Unit tests on an SQLite database made in the test,
   one test a kind of finding.
2. `bin/yooper reimport-record <tree> <record ID> [--from=<file>]`: rebuilds one record's rows from its text,
   through the same code a save uses. The text comes from the row itself, or from a file when the row is gone
   (how the record of decision 173 was restored, from a backup). **Find out first** how to start `app/` from
   the command line: the keeper did it by setting `PGV_SCRIPT_NAME` and a browser's `HTTP_USER_AGENT` and
   requiring `config.php` from inside `app/`, because a plain start exits without a word. Make that a
   supported start (one small file) or, better, wait for step 4 of Phase 3 (saving as a service) and build
   on that; say which you chose and why.
3. The smoke test: take a person's row away by hand, `check-tree` reports them and exits 1, `reimport-record`
   brings them back, `check-tree` is clean.

**Done when.** Both commands are in the list `bin/yooper` prints, in `README.md` and in the roadmap's upgrade
section, and the smoke check passes on both databases.

**Traps.** Output of `check-tree` may be pasted into a pull request by a site's keeper: IDs and counts only.
`reimport-record` changes a site's data: it prints what it will do and needs `--apply` to do it, like
`upgrade-from-pgv`.

## 7. A date the program cannot read is pointed out on the form

**Why.** A date typed as `20250612` or `6/12/2025` is saved as text and understood as nothing, or as the wrong
year. Nothing tells the person.

**What is there.** `valid_date()` in `app/js/phpgedview.js` rewrites some typed forms as the field is left;
22 places in `app/` call it. `GedcomDate` in `app/includes/classes/class_date.php` is what reads a date on the
server: its constructor falls back to "an invalid date - do the best we can", and `DateIndexRow` leaves an
oversized one out of the index.

**Do.** A class in `src/Tree/` that says of a date text whether the program reads it fully (the forms GEDCOM
5.5.1 has: day month year, month year, year, `ABT` / `CAL` / `EST`, `BEF` / `AFT`, `BET … AND …`,
`FROM … TO …`, the calendar escapes the program knows, and text in brackets), unit-tested with a table of
good and bad. When a form is saved with a date it does not read, the save still goes through (people record
what a document says), and the page that follows says which date was not understood and shows two examples
of forms that are. No change to what is stored.

**Done when.** A check saves a fact with `20250612` through the form: the record holds it as typed, the page
says it was not understood, and the same with `12 JUN 2025` says nothing.

**Traps.** Do not refuse the save and do not rewrite what was typed on the server. `valid_date()` may stay as
it is; if it is changed, the 22 callers each need a look.

## 8. Release `5.0.0-alpha.3`

Follow pull request #113: `PGV_VERSION_RELEASE` in `app/includes/session.php`; in `CHANGELOG.md` the heading
`## Not yet released` becomes `## 5.0.0-alpha.3 (<date>)` with two lines on what the release is for; a
decision that says what it closes. The owner makes the tag `v5.0.0-alpha.3` on the merge commit; say so in the
pull request and give the commit.

---

## After these: Phase 3

Before starting a step of Phase 3, write its brief here in the same form (why, what is there, find out first,
do, done when, traps) as a pull request of its own, and have it merged. A step with no brief is not started.
