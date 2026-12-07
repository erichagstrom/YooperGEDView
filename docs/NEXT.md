# Work briefs for "Next"

One brief for each open line under "Next" in `ROADMAP.md`, written so that whoever picks a line up can start
without having been there when it was planned. When a brief is done, tick its line in the roadmap and delete
the brief here in the same pull request. The briefs for the eight steps that made saving safe (release
`5.0.0-alpha.3`) are done and gone; what they found is in `DECISIONS.md`, entries 174 to 190.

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

## Phase 3, step 2. The checks every page needs run before the page

**Why.** Who may ask for a page is decided today by each page for itself, in its first lines, in a dozen
different ways: `auditlog.php` sends anyone who is not a site administrator to the sign-in page,
`downloadbackup.php` prints "access denied", `admin.php` sends a signed-in user home and a visitor to sign in,
`edit_privacy.php` asks `userGedcomAdmin()` again instead of reading what `session.php` worked out. A page
that forgets its lines is open, and nothing says so. The list of pages (`YooperGEDView\Http\Routes`, decision
136) is where the answer belongs: one table says what each page needs at the least, one piece of code holds
every request to it, and a test fails when a page is listed without an answer.

**What is there.**
- `app/front.php` finds the page and `require`s it. It knows nothing of users: the page's own
  `require './config.php'` loads `app/includes/session.php`, which opens the session and the database, works
  out the tree, and defines who is asking: `PGV_USER_ID`, `PGV_USER_IS_ADMIN`, `PGV_USER_GEDCOM_ADMIN`,
  `PGV_USER_CAN_ACCEPT`, `PGV_USER_CAN_EDIT`, `PGV_USER_CAN_ACCESS` (lines 626 to 635; each includes the ones
  above it).
- `session.php` already holds four checks that run in front of every page, each with its own list of pages
  let through, written out in the line: a site with no tree yet (to `editgedcoms.php`), a tree that asks
  everyone to sign in (`$REQUIRE_AUTHENTICATION`, to `login.php`, with a special case for
  `mediafirewall.php`), an administrator who must set up two-step sign-in (to `twofactor.php`), and a site
  with no database or no administrator (`site_not_ready()`).
- Of the 83 pages in `Routes::PAGES`, 54 name one of the `PGV_USER_*` constants or a `user…()` function.
  For some it is the gate in the first lines (`auditlog.php`, `siteconfig.php`, `useradmin.php`,
  `edit_changes.php`, `checks.php`, `uploadmedia.php`, `gedcheck.php`); for others it only decides whether a
  link is shown (`family.php`, `search.php`). The two are not told apart by a grep.
- The smoke test asks every listed page as a visitor and as the administrator, and has sections on who may
  change what; jars for a visitor, a member who is not an editor (`approved`), a member limited to relatives
  (`relative`) and two administrators. There is **no editor who is not an administrator** and no tree
  administrator who is not a site administrator among them.

**Find out first.** Write the table before any code, and put it in the pull request.
1. For each of the 83 pages: what it needs at the least today (anyone; signed in; may see the tree; editor;
   may accept; tree administrator; site administrator), and what it answers to someone with less (which
   address it sends them to, or which words and status). Read the page's first gate, not a grep. Where a
   page's need depends on what is asked of it (`edit_interface.php` by action, `message.php`, `index_edit.php`,
   `clippings.php`, `module.php` by module), the table holds the least any use of it needs, and says that the
   page decides the rest.
2. Which pages are let past each of the four checks in `session.php`, and whether the lists agree with the
   table (`client.php` and `genservice.php` are named there and are not pages any more).
3. Where the check can run. The roles are known only after `session.php` has run, and `session.php` is run by
   the page. The plain place is the end of `session.php`, which every page passes before its own first line.
   Whether `front.php` could load `config.php` itself, so that the page starts with it already done, depends on
   what the pages take from the scope they start in (`front.php` has none on purpose): look, and say which
   was chosen and why.
4. What the page comparison and the privacy tests see. A visitor sent to sign in by the new check must end
   where the old gate sent them, or `tests/reference/differences.php` has to explain it.

**Do.** In this order, each a pull request that leaves every check green.
1. **The table and its test.** Done (decision 192): `YooperGEDView\Http\Access` holds the least every page
   needs as a `Need`, and says which pages decide the rest themselves. Six needs, not seven: no page asks
   "may see the tree" for itself; that is the tree's sign-in rule in `session.php`.
2. **The check.** Done (decision 193): `YooperGEDView\Http\Gate`, called at the end of `session.php`, sends
   away from the thirteen pages whose own gate is a plain redirect, to the same address. The pages that
   answer in their own words (`edit_merge.php`, `manageservers.php`, `problem.php`, `useradmin.php`) and the
   22 that decide the rest are still left to answer themselves; item 5 takes them on.
3. **The users the tests lack, and the sweep.** Done (decisions 194 and 195): `tests/access-users.php` makes
   an editor, an accepter and a tree administrator; `tests/access-sweep.php` asks every page once as each of
   six kinds of user and holds the answer to the table. Its first run found decision 194.
4. **The four checks in `session.php`.** Done (decision 196): which pages are served on a site with no
   tree, before sign-in, before two-step sign-in and without a database is read from `Access`.
5. **Pages lose their own gate**, a few at a time, each shown to need none: with the page's gate taken out,
   the smoke test's checks of where that page sends a member still pass, and with the table's entry loosened
   they fail. Done for the seven whose gate was one constant in the first lines (decision 197). Still to do:
   the other six the check in front sends away from (`changelog.php`, `edit_privacy.php`,
   `editconfig_gedcom.php`, `editgedcoms.php`, `twofactor.php`, `ical.php`), then the four that answer in
   their own words, for which the table has to learn their answer first. A page whose need depends on what
   is asked of it keeps its inner checks.

**Done when.** Every page has an entry; every request passes the check before the page's first line; the
smoke test holds every page to its entry for seven kinds of user on both databases; the pages with a plain
gate have none of their own; the privacy tests and the page comparison pass unchanged. Tick step 2 in the
roadmap. Pages that keep inner checks are listed in the decision, each with why.

**Traps.**
- This step moves checks; it does not change who may do what. A page found open to someone it should not be
  open to is a finding: fix it in a pull request of its own, before the step that would hide it, with a check
  that fails without the fix, and tell the owner.
- A refusal must not say more than the old one did: no page name, record or user in an address or a message
  that the old gate did not put there.
- `PGV_USER_GEDCOM_ADMIN` and the three below it are about the tree the request is for. A request that names
  another tree (`ged=`) is checked against that tree; `session.php` has settled it by line 475, and the check
  must come after.
- Some pages answer scripts, not people (`autocomplete.php`, `ajax_block.php`, `expand_view.php`,
  `hourglass_ajax.php`, `imageflush.php`, `mediafirewall.php`, `ical.php`, `rss.php`): a redirect to the
  sign-in page is the wrong answer there if it is not the answer today. The table says what each gives.
- `login.php`, `login_register.php`, `twofactor.php` and `help_text.php` must stay reachable by someone who
  is refused everything else, or nobody can sign in.
- Do not make the smoke test's sweep of every page slower than it has to be: seven users times 83 pages is
  one request each, with no page read twice.
- The address sweep (`tests/address-changes-nothing.php`) asks every page as administrator and must still
  find nothing changed.

---

## After this

Before starting the next step of Phase 3, write its brief here in the same form (why, what is there, find
out first, do, done when, traps) as a pull request of its own, and have it merged. A step with no brief is
not started. When a brief is done, tick its line in the roadmap and delete the brief in the same pull request.
