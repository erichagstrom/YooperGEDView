# Work briefs for "Next"

One brief for each open line under "Next" in `ROADMAP.md`, written so that whoever picks a line up can start
without having been there when it was planned. When a brief is done, tick its line in the roadmap and delete
the brief here in the same pull request. The briefs for the eight steps that made saving safe (release
`5.0.0-alpha.3`) are done and gone; what they found is in `DECISIONS.md`, entries 174 to 190. So is the
brief for Phase 3, step 2 (the checks in front of every page), entries 192 to 201, and the brief for
Phase 3, step 3 (privacy as one service), entries 203 to 228; both are in release
`5.0.0-alpha.4`. The briefs for Phase 3, step 4 (saving a record as one service), entries 230 to 242, and
step 5 (domain classes, as far as the person's names and dates), entries 248 to 258, are done too. One brief
is open: Phase 3, step 5b.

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

## Phase 3, step 5b. The rest of the domain classes

**Why.** Step 5 put the reading of a record's names, sounds-like codes and dates in `src/`, and the inherited
`Person` asks `Tree\Person` for its names and the dates of its events (decisions 248 to 258). Everything else
a page wants to know of a record is still worked out inside the inherited classes, next to the database, the
settings, privacy and HTML: a person's sex and families, a family's partners, children and marriage, the title
of a source, the file of a picture. And the SQL that fetches a record is a dozen functions in
`functions_db.php` with a cache in a global. This step finishes what step 5 began: what a record *says* is
answered by classes in `src/` that are handed text, and fetching a record is a repository. It does not change
what a page shows.

**What is there.**
- `Tree\Person` in `src/`: `names()` and `dateTexts(kind)`. `Tree\PersonNames`, `Tree\TextRecordReading`
  (names by kind of record, sex, dead or alive from the record alone, the other number),
  `Tree\TextPictureReading` (a media object's title and file), `Privacy\AliveOrDead`.
- The inherited classes in `app/includes/classes/`: `class_person.php` (1,753 lines), `class_family.php`
  (433, 30 methods), `class_media.php` (310), `class_source.php` (55), `class_repository.php` (47),
  `class_note.php` (60), over `class_gedcomrecord.php` (960) and `class_event.php` (536).
  `Person::getInstance()` is called 118 times in 38 files, `Family::getInstance()` 39 times in 14,
  `GedcomRecord::getInstance()` 46 times in 26, the others 31 times together.
- `Person::getSex()` and `getSpouseFamilyIds()` are one line of pattern each on the record's text;
  `TextRecordReading::sex()` has the same pattern a second time. `Person::isDead()` asks `is_dead()` in
  `functions_privacy.php`.
- `GedcomRecord::getInstance()` looks in `$gedcom_record_cache`, then asks `fetch_person_record()` and its
  five siblings in `functions_db.php` (21 calls), then looks among the pending changes and other sites. The
  `find_*_record()` functions beside them return only the text: 200 calls in 49 files.
- The order the calls from the pages give for a person is in decision 257: sex, dead or alive, the dates
  (done), the families.

**Find out first.**
1. For every method of `Person`, `Family`, `Source`, `Media`, `Repository` and `Note`, and those of
   `GedcomRecord` they inherit: does it answer from the record's text alone, or does it ask the database,
   another record, a setting, privacy, or make HTML? Only the first kind moves. Write the table into the
   pull request that starts the step.
2. What `is_dead()` asks beyond the record (relatives, settings) and how much of it is `Privacy\AliveOrDead`
   already.
3. What the six `fetch_*_record()` functions return row by row, what `getInstance()` does with a record that
   waits to be accepted or lives on another site, and who else reads `$gedcom_record_cache`.
4. Which `find_*_record()` calls could be answered by the same repository, and whether their own caches
   (static arrays in the functions) hold a record that an edit in the same request has changed.

**Do.** One pull request each. Each leaves `tests/fixtures/rows.txt` as it is, and each compares old and new
side by side on made-up records before the old lines go, as 254, 257 and 258 did.
1. *The person, what the text says.* `Tree\Person` gains the sex, the IDs of the families as a spouse and
   as a child (with the pedigree of each), and the places of an event. The inherited `Person` asks it;
   `TextRecordReading` asks it for the sex.
   **Done** (decision 260, which also holds what find-out 1 found). `Tree\GedcomLines` has the helpers
   that read a tag's value and a part of a record; use them, do not port them again.
2. *The family.* `Tree\Family`: the IDs of the two partners and of the children, the marriage's dates and
   places, whether the record says divorced or not married. The inherited `Family` asks it.
   **Done** (decision 261). `Tree\Facts` reads the facts of one kind, their dates and places, for a record
   of any kind; the inherited `GedcomRecord` asks it.
3. *Source, media object, repository, note.* A class each for what the text says: the titles, the file and
   its title, the name, the note's text. The inherited classes ask them; `TextRecordReading` and
   `TextPictureReading` ask the same classes, so that each rule is written once.
   **Done** (decision 262).
4. *The repository.* `Tree\RecordRepository` owns the SQL that fetches a record's row by ID and kind, with
   unit tests on SQLite. `fetch_*_record()` ask it. No cache in it.
   **Done** (decision 263, which also holds what find-out 3 found). `record_repository()` in
   `functions_db.php` gives the one object of a request.
5. *The text of a record.* `find_*_record()` ask the repository too, as far as find-out 4 allows.

**Done when.** Every method found by find-out 1 to answer from the text alone asks a class in `src/`; no SQL
that fetches a record by its ID is left in `functions_db.php`; `tests/fixtures/rows.txt` is as it was; and
the changelog of a release says so.

**Not part of this step.** The facts of a person's page (`parseFacts()`, the `add_*_facts()` methods,
`diffMerge()`), labels, links and anything that makes HTML: Phase 4. The estimated dates of birth and
death, which ask relatives. `getInstance()` itself, its cache and its handling of pending changes and other
sites: they stay, and ask the repository for the row. `GedcomDate` and `Event` for the pages.

**Traps.**
- Privacy is not part of reading a record. The inherited class holds a text that is already cut down to
  what the viewer may see, and hands that to the class in `src/`. The class answers what it is handed.
- No cache in `src/` while the inherited caches live (the brief of step 5 says why): a record edited in a
  request must not be read stale.
- `getSpouseFamilies()` and `getChildFamilies()` build `Family` objects, ask privacy and print a warning for
  a family that is not there. Only the IDs move.
- A method that looks like text alone may read `$this->gedrec` after `diffMerge()` or `parseFacts()` changed
  the object; decision 258 found one such case. Look before moving.
- The five tables compare IDs as the database does. `find_gedcom_record()` tries the ID letter for letter
  and then without regard to case (`NewMediaIds` has that rule already); the repository keeps it where a
  caller relies on it.
- The inherited classes are asked hundreds of times on a chart page. A class built from the text on every
  call must not make such a page slower; measure one before and after.

---

## After this

Before starting the next step of Phase 3, write its brief here in the same form (why, what is there, find
out first, do, done when, traps) as a pull request of its own, and have it merged. A step with no brief is
not started. When a brief is done, tick its line in the roadmap and delete the brief in the same pull request.
