# Work briefs for "Next"

One brief for each open line under "Next" in `ROADMAP.md`, written so that whoever picks a line up can start
without having been there when it was planned. When a brief is done, tick its line in the roadmap and delete
the brief here in the same pull request. The briefs for the eight steps that made saving safe (release
`5.0.0-alpha.3`) are done and gone; what they found is in `DECISIONS.md`, entries 174 to 190. So is the
brief for Phase 3, step 2 (the checks in front of every page), entries 192 to 201, and the brief for
Phase 3, step 3 (privacy as one service), entries 203 to 228; both are in release
`5.0.0-alpha.4`. The brief for Phase 3, step 4 (saving a record as one service) is done too, entries 230
to 242. One brief is open: Phase 3, step 5.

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

## Phase 3, step 5. Domain classes, starting with the person

**Why.** What a record *is* (a person's names, the dates of its facts, whether the person is dead) is worked
out by inherited classes that also ask the database, read the settings through `global`, decide privacy and
print HTML. So nothing can read a record without loading the whole of `app/`, nothing about reading one has a
unit test, and `bin/yooper reimport-record` (decisions 188, 240, 242) cannot be written: the rows of a record
need its names and dates, and only `Person` and `GedcomDate` in `app/` know them. This step puts the reading
of a record in `src/`, as classes that are handed text and answer questions, and repositories that own the
SQL. It does not change what a page shows or what a save writes.

**What is there.**
- The inherited record classes, in `app/includes/classes/`: `class_gedcomrecord.php` (960 lines, 67 methods),
  `class_person.php` (1,863 lines, 62 methods, 28 uses of `global`, HTML in two dozen lines),
  `class_family.php` (433), `class_media.php` (310), `class_source.php` (55), `class_repository.php` (47),
  `class_note.php` (60), `class_event.php` (536) and `class_date.php` (1,346 lines, ten classes: one per
  calendar and `GedcomDate`). `Person::getInstance()` or `new Person()` is called 144 times in 41 files,
  `new GedcomDate()` 58 times in 21 files.
- A person's names are made in `Person::_addName()`. It gives ten forms of each name. Seven go to the index
  (`fullNN`, `listNN`, `surname`, `surn`, `givn`, `sort`, `type`) and depend only on the record's text and on
  upper-casing (`UTF8_strtoupper()`, a table in a global). Two are for display (`full`, `list`) and also depend
  on settings and the language (`$UNDERLINE_NAME_QUOTES`, `$NAME_REVERSE`, `$unknownNN`, `$unknownPN`,
  `whatLanguage()`). `GedcomRecord::_getAllNames()` asks privacy before it answers at all.
- A family's names are made from the names of its two partners; a source's and a picture's from `TITL`.
- The sounds-like codes are `soundex_std()` and `soundex_dm()` in `app/includes/functions/functions_name.php`,
  with tables in `app/includes/dmsounds_UTF8.php` read through globals.
- What saving needs of all this is written down as two interfaces in `src/Tree/`: `RecordReading` (names,
  dates, known fact, the two sounds-like codes, sex, dead, other number) and `PictureReading`. Today they are
  answered by `record_reading()` and `record_picture_reading()` in
  `app/includes/functions/functions_import.php`, which call the inherited classes.
- Already in `src/`: `Tree\RecordRows` and `Tree\RecordPictures` (the save), `Tree\DateText` (whether a date
  is one GEDCOM 5.5.1 has), `Tree\IndexedDate` and `Tree\DateIndexRow` (a date as the index keeps it),
  `Tree\IndexText` (what fits a column), `Privacy\AliveOrDead` (dead or alive from years).
- `tests/fixtures/rows.txt` holds every row the sample tree gets on import: 22 lines of names, 30 of dates.
  It is what the new reading is held against.

**Find out first.**
1. Which of a name's forms differ between `Person::_addName()` and a reading from the text alone, over the
   sample tree and over made-up hard cases: no surname, only a surname, `SPFX`, `NPFX`, `NSFX`, `NICK`, two
   surnames with a comma in `SURN`, `Mc`/`Mac`, `@N.N.` and `@P.N.`, `_MARNM`, `ROMN`, `_HEB`, a name that is
   not Latin letters. Do it side by side on a trial site, as the picture lines were done (decision 241).
2. What `UTF8_strtoupper()` does that PHP's `mb_strtoupper()` does not, letter by letter over its own table.
   Where they differ, the index keeps what it has today.
3. Which calendars `GedcomDate` reads and what it gives for each of the things the index takes (`d`, month
   letters, `m`, `y`, `minJD`, `maxJD`, the calendar's escape), including dates before year 1, a French and a
   Hebrew date, a date of two, and text it cannot read. The sample tree has one Hebrew date and no other
   calendar; the cases are made up.
4. Whether `soundex_dm()` gives the same codes with its tables loaded outside `app/`, and what its limits (51
   and 36 codes) do to a long name.
5. How the pages use `Person` beyond names and dates: which of the 62 methods are called from outside the
   class, and how often. This sets the order of piece 6 and is written into the pull request that starts it.

**Do.** One pull request each, in this order. Each leaves `tests/fixtures/rows.txt` as it is.
Done so far: pieces 1 to 3 (decisions 249 to 251), piece 4 but for the picture reading (252), and piece 5 but
for media objects (253). Open: `record_picture_reading()` in `src/`, which needs a new ID for a media object
without the inherited code; then `reimport-record` for a media object; then piece 6.
1. *The names of a person, from the text.* A class in `src/` that is handed a person's record and gives the
   index forms of every name. `record_reading()` uses it for a person; `Person::_addName()` stays for the
   pages and is not edited. Unit tests from find-out 1; where the old code is plainly wrong, the new one does
   the same and the fault is written down.
2. *The sounds-like codes.* Both in `src/`, with their tables as constants. `record_reading()` uses them.
3. *The dates the index needs.* A reading of a date's text into `IndexedDate` for every calendar `GedcomDate`
   reads, day numbers included. `record_reading()` uses it. `GedcomDate` stays for the pages.
4. *A reading that needs no `app/`.* A class in `src/` that answers `RecordReading` for every kind of record
   (a family's names from its partners' records, a source's and a picture's from the title), and one that
   answers `PictureReading`. The two functions in `functions_import.php` go; the import and the save are
   handed the new classes.
5. *`bin/yooper reimport-record <tree> <record ID> [--from=<file>] [--apply]`.* It writes one record's rows
   again through `RecordRows`, from the record as the database has it or from a file. Without `--apply` it
   says what it would write, by ID, table and count only, never a name or the record's text (decision 188).
   The smoke test takes a person's rows away, as it does for `check-tree`, puts them back with the command,
   and `check-tree` finds nothing.
6. *The domain classes, one kind at a time, the person first.* `Person`, then `Family`, `Source`, `Media`: in
   `src/`, with no database, no settings read through `global` and no HTML inside, and a repository for each
   that owns its SQL. The inherited class of the same kind asks the new one, method by method, in the order
   find-out 5 gives; a page changes only when a method it calls moves. How far this piece goes before the
   step is called done is the owner's to say once piece 5 is in.

**Done when.** `bin/yooper reimport-record` is in a release's changelog and in the smoke test; saving a record
and importing a tree read names, dates and sounds-like codes from `src/` with nothing answered by the
inherited record classes; `tests/fixtures/rows.txt` is as it was; and the person has a domain class and a
repository that the inherited `Person` asks for at least its names and its dates.

**Traps.**
- The rows fixture is not regenerated to make a pull request pass. A row that looks wrong and is what
  PhpGedView writes is written down and changed on purpose, in a pull request of its own.
- Privacy is not part of reading a record. `_getAllNames()` hides a name it may not show; the index must hold
  the name whoever asks. The domain class answers what the record says, and `Privacy\` decides who sees it.
- The display forms of a name (`full`, `list`) depend on the language of whoever is looking. They are not
  index forms and do not belong in pieces 1 to 5.
- A family's names need its partners' records, so a reading of a family asks for other records. That goes
  through a repository handed in, not a static cache; and a change to a person's name does not rewrite the
  rows of that person's families today, so it does not after this step either.
- The inherited classes cache themselves by ID in a global. While both worlds live side by side, a record
  edited in one request must not be read stale from the other: keep the new classes free of caches until
  the inherited ones are gone.
- `class_date.php` is also what prints and compares dates on 21 pages. Piece 3 reads dates for the index; it
  does not replace `GedcomDate`.
- A date the program cannot read stays in the record as typed and is left out of the index (decision 189).
- The command's output goes to terminals and logs: IDs, tables and counts, nothing else (decision 188).
- Media objects made by earlier versions from a picture inside a record have no name row until saved once
  (decision 246). `reimport-record` is the repair for one of them; a rule in `check-tree` that finds them
  all is not part of this step unless the owner asks.

---

## After this

Before starting the next step of Phase 3, write its brief here in the same form (why, what is there, find
out first, do, done when, traps) as a pull request of its own, and have it merged. A step with no brief is
not started. When a brief is done, tick its line in the roadmap and delete the brief in the same pull request.
