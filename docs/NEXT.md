# Work briefs for "Next"

One brief for each open line under "Next" in `ROADMAP.md`, written so that whoever picks a line up can start
without having been there when it was planned. When a brief is done, tick its line in the roadmap and delete
the brief here in the same pull request. The briefs for the eight steps that made saving safe (release
`5.0.0-alpha.3`) are done and gone; what they found is in `DECISIONS.md`, entries 174 to 190. So is the
brief for Phase 3, step 2 (the checks in front of every page), entries 192 to 201, and the brief for
Phase 3, step 3 (privacy as one service), entries 203 to 228; both are in release
`5.0.0-alpha.4`. The one open brief is Phase 3, step 4.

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

## Phase 3, step 4. Saving a record as one service

**Why.** Every edit ends in one inherited function that takes a record's rows out of up to twelve tables and
writes them again from the record's text. It was made all or nothing in the last weeks (decisions 177 to
182) by wrapping it; inside, it is still some 650 inherited lines that read globals, keep prepared
statements in `static` variables, print their errors into the page, and are tested only from outside,
through the forms. A person was lost from a live tree by this code (decision 173). And a row that is gone
can today be put back only from a backup: `bin/yooper reimport-record` was put off until saving is a
service that can be called without a browser (decision 188).

**What is there.**
- `update_record()` (`app/includes/functions/functions_import.php:1594`) opens a transaction unless one is
  open and calls `RecordRows::save()` or `remove()` (decision 238; it was `update_record_rows()`). That deletes the record's rows from `placelinks`,
  `dates`, `places` (those no other record uses), `media_mapping`, `remotelinks`, `name`, `link`, and from
  one of `individuals`, `families`, `sources`, `media`, `other` by the record's kind; then, unless the
  record is being deleted, it calls `import_record()` (`:620`).
- `import_record()` calls `update_media()` / `insert_media()` and then `RecordRows::write()` (decision 239;
  it called `update_places()`, `update_dates()`, `update_links()`, `update_rlinks()` and `update_names()`). It is
  also what a whole tree is imported with (`uploadgedcom.php:1031`, with `$update` false, inside
  `YooperGEDView\Tree\ImportSlice`), and then also writes each record to a file (`$fpnewged`).
- What it needs from the inherited code: `Person`, `Family`, `Source`, `Repository`, `Media` and
  `GedcomRecord` for the names and the sex; `GedcomDate` for the dates; `is_dead()` for `i_isdead`;
  `get_next_id()` for a media row's number; the globals `$USE_RIN`, `$MAX_IDS`, `$GENERATE_UIDS`,
  `$placecache`, `$found_ids`, `$media_count`, `$zero_level_media`, `$keepmedia`.
- `update_record()` has one caller, `accept_one_change()` (`:1479`), reached through `accept_changes()`
  and `save_all_or_nothing()` (`:1407` on). The forms do not call it: `replace_gedrec()`,
  `append_gedrec()` and `delete_gedrec()` (`functions_edit.php:92` to `:250`) write a pending edit
  (`YooperGEDView\Tree\PendingChangesRepository`), and accept it at once for a user whose edits need no
  approval.
- The checks made so far, all in `src/` with unit tests: `Tree\RecordLimits` (an ID, a kind or a file
  name too long is refused, in `check_gedcom()`), `Tree\DateIndexRow` and `Tree\IndexText` (what the
  index tables can hold; called from inside the `update_*` functions), `Form\FieldLimits`,
  `Tree\DateText`, `Database\Transaction`.
- From outside: the smoke test saves through every editing form on SQLite and on MariaDB, reads rows back
  with `tests/kept.php`, makes saves fail halfway with `tests/refuse.php`, and runs `bin/yooper
  check-tree` after the forms. `Tree\TreeCheck` knows which rows must fit together.

**Find out first.**
1. **What the rows are today.** Answered (decision 231): `tests/rows.php` prints them and
   `tests/fixtures/rows.txt` holds them for the sample tree, 218 rows of twelve tables. Saving every
   record again unchanged leaves them as they are, but for the last-change lines. `i_isdead` is not a
   saved value: the import leaves it open (-1) and the first page that asks fills it in, so it is left
   out. A media object made from a picture written inside a person's record has no name row until
   it is saved itself (decision 231); item 5 of "Do" sends it through the same save (decision 237).
   *Not found out:* where the rows of 4.3.0 differ; the reference site's database is not read by
   any test yet.
2. **What a row is made from.** For each table: which columns come from the text alone (links, the
   family's husband, wife and children, the source's title) and which from an inherited class (the forms
   of a name and their soundex, a date's day numbers, the place hierarchy, a media file's extension, dead
   or alive). That list decides the service's interface, as it did for privacy: the service is handed
   ways to ask for what the inherited classes work out, and does not rewrite name or date parsing. Those
   move with step 5 (domain classes).
3. **Who else writes these tables.** Answered (decision 232): outside `functions_import.php` only
   three places do. `delete_gedcom()` empties them for a whole tree (`functions_db.php:1822`).
   `update_isdead()` and `reset_isdead()` (`:1035`, `:1045`) keep whether a person is dead, which is a
   cache (decision 231). No page writes a row of these tables by itself: the media pages and the
   batch updates save a record's text as a pending edit like every form.
4. **What `reimport-record` can start.** Answered (decision 240): not without `session.php`, so the
   command waits for step 5 unless the owner wants `app/` started from the command line. Decision 188 says the program's own save needs `app/` started,
   which from the command line takes a browser's variables set by hand. Once 2 is known: can the command
   start only what the handed-in ways need (the classes, `GedcomDate`, the tree's settings) without
   `session.php`? If not, what is the least of `app/` it must start, and is that worth supporting?

**Do.** In this order, each a pull request that leaves every check green.
1. **The rows are written down.** Done (decision 231): `tests/rows.php`, `tests/fixtures/rows.txt`, and
   two checks in the smoke test on both databases: the rows after the import are the fixture, and
   saving every record of an edited tree again leaves every row as it was.
2. **Taking a record's rows away.** Done (decision 232): `YooperGEDView\Tree\RecordRows::delete()`;
   `update_record()` is the call since decision 238.
3. **Writing the rows that come from the text alone.** Done (decision 233): `RecordRows::writeLinks()`,
   `writeRemoteLinks()`, `writeFamily()`, `writeSource()` and `writeOther()`; `import_record()` is the
   call. `update_links()` and `update_rlinks()` are gone.
4. **Writing the rows that need the inherited classes** (done: dates, decision 234; names, 235; places, 236;
   media and the person's row, 237; what rewrites a record's picture lines is left for 5): names, dates, places, media, the person's main
   row, each handed what it needs as a value worked out in `app/`. The `static` statements and the
   globals go as each function moves; `IndexText` and `DateIndexRow` are called from the service.
5. **One save** (the way in is done, decision 238: `save()` and `remove()` with the transaction and the
   check that the text is a record; the order of the writes is done, decision 239: `write()` and
   `RecordReading`; left: the picture lines). What `update_media()` and `insert_media()` do to the text (an ID and a record for a
   picture written inside a record, with `$found_ids`, `$media_count`, `$zero_level_media`, `$keepmedia`
   and `$MAX_IDS`) moves first. The service's `save(tree, text)` and `delete(tree, id)` are the transaction and the
   checks; `update_record()` is the call. A record the service refuses is refused with a message the
   page shows, not printed from inside. The whole-tree import calls the same writer.
6. **`bin/yooper reimport-record <tree> <record ID> [--from=<file>] [--apply]`** (from 4; waits, decision
   240: the names and dates of a record cannot be read from the command line yet): without
   `--apply` it says what it would write, by ID and table and count only, never a name or the record's
   text (decision 188). The smoke test takes a person's rows away, as it does for `check-tree`, puts
   them back with it, and `check-tree` finds nothing.

**Done when.** The deletes and the inserts of a record's rows are in `src/` with unit tests and no global;
`functions_import.php` holds the calls and what is worked out by inherited classes; the rows fixture is
unchanged from item 1 and passes on both databases; the forms' checks and the page comparison pass
unchanged; `reimport-record` puts back a row taken away. Tick step 4 in the roadmap.

**Traps.**
- This step moves the save; it does not change what is saved. The fixture of item 1 is the proof, so it
  comes first and is not regenerated to make a later pull request pass. A row that looks wrong and is what
  the program writes today stays, with a unit test that pins it and a word to the owner.
- The tables were MyISAM on sites that came from PhpGedView and are converted on the first page after
  an update (decision 176). The service may rely on transactions; `Transaction` joins one that is open,
  and accepting an edit, deleting a person and the import slice each open their own around the save.
- IDs compare without regard to case on MariaDB and with it on SQLite (decision 188). A delete by ID
  must take the same rows on both.
- Places are shared: a place row goes only when no other record of the tree links to it, and a new one
  needs its parents first. Media rows have a number from `get_next_id()`, which is a table of its own.
- `import_record()` during a whole-tree import also writes the file of the tree and counts as it goes
  (`$fpnewged`, `$MAX_IDS`, `$found_ids`); an edit does neither. Keep the two apart rather than hand the
  service a flag for each.
- The inherited functions print an error and go on (`print "ERROR: Invalid gedcom record."`). Inside a
  transaction that is a save that half happened and was committed. The service throws; the call in
  `app/` decides what the page says.
- A script that reads the SQLite file and keeps it open makes every save wait (see "How the tests are
  built"). The fixture script reads with `fetchAll` and lets go.
- `reimport-record` prints IDs, tables and counts. A tree's file is often named after the family, and a
  record's text is the family's data: neither goes to the terminal by default.

---

## After this

Before starting the next step of Phase 3, write its brief here in the same form (why, what is there, find
out first, do, done when, traps) as a pull request of its own, and have it merged. A step with no brief is
not started. When a brief is done, tick its line in the roadmap and delete the brief in the same pull request.
