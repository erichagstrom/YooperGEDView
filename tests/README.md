# Tests

Everything here uses made-up data. `fixtures/sample.ged` is an invented family: three generations, with people who
are dead and people who would still be living, so the privacy rules have something to hide, and one family with
only a mother recorded. A second, unrelated family has the shapes a real tree has and a tidy one lacks: names and
places outside ASCII, dates that are approximate, ranges, a year only or in the Hebrew calendar, a child dated before
a parent, people with no dates, no given name or no sex recorded, two marriages and a divorce, an adopted child, a note
and a repository of their own, a source cited with a page, and a picture whose file is missing. Its one source has an
author written in a form that PHP would run as code if the text were ever made part of a line of PHP; the smoke
test checks that it comes out as written.

| Script | What it does | Needs |
|---|---|---|
| `composer test` | PHPUnit tests in `Unit/` for the new code in `src/` | `composer install` |
| `composer test-mariadb` | PHPUnit tests in `MariaDb/`: what the upgrade does to tables in another character set, and converting tables to InnoDB. They make and drop tables whose names start with `cst_` or `te`, and change the database's default character set | an empty MariaDB database of its own, given as `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`; PHP `pdo_mysql` |
| `serve.sh [port]` | Runs the program from a throw-away copy with an SQLite database, on `127.0.0.1` only. Gives the site its settings through the environment, as a real site gets them; what is set when it is started (`SITE_URL`, `SMTP_SECURITY`, the `DB_` variables for MariaDB) is passed on | PHP 8.3 with `pdo_sqlite`, `composer install` |
| `router.php` | The test server's router: sends every address under `media/` to the program, as the image's web server does (`docker/apache.conf`) | Used by `serve.sh` |
| `provision.php` | Creates the test administrator with `bin/yooper install`'s code and imports the sample tree through the program's own pages. Uses the SQLite database of `serve.sh`, or the one named by `DB_TYPE` and the other `DB_` variables when those are set | PHP `curl` and `dom` |
| `privacy.php <site> <administrator password>` | Asks the site what it shows of every person and family of the sample tree to a visitor, to the two members and to the administrator, and holds the answers against `fixtures/privacy.txt`, which PhpGedView 4.3.0 itself is held against (`reference/moved.sh`). Then reads the smoke test's pages as each of them for a date of a record that is private to them and for a name that is hidden from them; `--answers-only` leaves that out. It does all of this under six sets of privacy settings, which it makes on the site's settings page and takes back. `--show` prints the answers and compares nothing: that is how the file is made, from the reference site. Used by `smoke.sh` and `reference/moved.sh` | a provisioned site, PHP `curl` and `dom` |
| `failed-sign-ins.php` | Counts the failed sign-ins recorded for a user name, and can forget them; used by `smoke.sh` | PHP `pdo_sqlite`, or `pdo_mysql` with `SMOKE_DB=mariadb` |
| `smtp-sink.php <port> <file>` | A stand-in mail server: writes down what it is handed and delivers nothing. Run inside the web container by the image job in CI | PHP |
| `proxy-check.sh` | Run inside the web container by the image job in CI: acts as a reverse proxy would | the container image |
| `make-site-old.php` | Makes the test site look as PhpGedView 4.3.0 would have left it, for trying the upgrade; used by `smoke.sh` | PHP `pdo_sqlite`, or `pdo_mysql` with `SMOKE_DB=mariadb` |
| `old-privacy-file.php` | Leaves the test site's tree with nothing saved for its privacy settings and a privacy file in the index folder, as a tree moved from PhpGedView is found; `fixtures/customised_priv.php.txt` is such a file, written by the old settings page. Used by `smoke.sh` | PHP `pdo_sqlite`, or `pdo_mysql` with `SMOKE_DB=mariadb` |
| `approve-user.php` | Marks a user of the test site as not yet approved and approves them on their page in user administration, as an administrator does; prints the page the site answers with. Used by `smoke.sh` | PHP `curl`, `dom`, and `pdo_sqlite` or `pdo_mysql` |
| `unapprove-user.php` | Marks a user of the test site as not yet approved by an administrator; used by `smoke.sh` | PHP `pdo_sqlite`, or `pdo_mysql` with `SMOKE_DB=mariadb` |
| `old-settings-file.php` | Leaves the test site's tree with no settings saved and a settings file in the index folder, as a tree moved from PhpGedView is found. Used by `smoke.sh` | PHP `pdo_sqlite`, or `pdo_mysql` with `SMOKE_DB=mariadb` |
| `picture.php` | Makes a plain PNG picture of a given size, or prints a picture's width; used by `smoke.sh` for uploads and thumbnails | PHP `gd` |
| `pending-changes.php` | Prints how many edits wait to be accepted in the test site's database: in all, to one record, or to one record and holding a text; used by `smoke.sh` | PHP `pdo_sqlite`, or `pdo_mysql` with `SMOKE_DB=mariadb` |
| `quick-update.php` | Changes one field of a person on the quick update form as an editor does, sending everything the form holds; used by `smoke.sh` | a provisioned site, PHP `curl` and `dom` |
| `edit-form.php` | Fills in any editing form as an editor does: every field the form holds, in its order and as often as it holds it, with the named ones changed; used by `smoke.sh` | a provisioned site, PHP `curl` and `dom` |
| `site-choice.php` | Puts one of the site's choices into the test site's database unchecked, for what the site does with one it cannot use; used by `smoke.sh` | PHP `pdo_sqlite`, or `pdo_mysql` with `SMOKE_DB=mariadb` |
| `stored-block.php` | Shows what the test site stores for its FAQ entries, rewrites them in PhpGedView's `serialize()` format, or replaces them with that format's description of an object; used by `smoke.sh` | PHP `pdo_sqlite`, or `pdo_mysql` with `SMOKE_DB=mariadb` |
| `privacy-rule.php` | Sets or removes the privacy rule for one record of the test site's tree in the database; used by `smoke.sh` | PHP `pdo_sqlite`, or `pdo_mysql` with `SMOKE_DB=mariadb` |
| `tree-setting.php` | Changes one setting of the test site's tree in the database; used by `smoke.sh` | PHP `pdo_sqlite`, or `pdo_mysql` with `SMOKE_DB=mariadb` |
| `rename-user.php` | Changes a user name in the test site; used by `smoke.sh` | PHP `pdo_sqlite`, or `pdo_mysql` with `SMOKE_DB=mariadb` |
| `checks.sh` | The check functions that `smoke.sh` and `reference/moved.sh` share | sourced, not run |
| `reference/up.sh <folder>` | Builds and starts the reference site: PhpGedView 4.3.0 exactly as released (taken from this repository's history), on PHP 5.6 and MariaDB with latin1 tables, at `127.0.0.1:8098`. Loads the sample tree through its own pages, makes one edit that waits to be accepted, and saves a database dump and the index folder: the "old site" | Docker, the full git history, PHP `pdo_mysql` |
| `reference/moved.sh <folder>` | Moves that old site to this program on a copy (`upgrade-from-pgv`, a new password) and requests the smoke test's pages from the result; runs `privacy.php` on both sites | the reference site running |
| `reference/compare.php` | Run by `moved.sh`: asks both sites for the smoke test's pages and compares the words a person would read. A difference must be explained in `reference/differences.php`, and an explanation there must still be needed | both sites running |
| `browser.php` | Requests pages and fills in forms as a browser would; used by `provision.php` and `reference/compare.php` | loaded, not run |
| `reference/down.sh` | Stops the reference site and deletes its database | Docker |
| `smoke.sh` | Starts and provisions a site, requests the main pages as visitor and administrator, fails on any PHP error or warning, and checks what each may see (with `privacy.php`), that the program's own links are not refused, what the check for break-in attempts refuses and that it shuts nobody out, that every POST form carries its token, and the sign-in, session, forged-request and cross-site link rules, the security headers, the lost-password link, what may be uploaded, pending edits, the button for reporting a problem and the answers it shows, and moving a site over from PhpGedView. With `SMOKE_DB=mariadb` the three test sites run on MariaDB instead of SQLite: the database `DB_NAME` and two more beside it, `DB_NAME_sweep` and `DB_NAME_unnamed`, on the server named by `DB_HOST`, `DB_PORT`, `DB_USER` and `DB_PASSWORD`. All three are emptied first and given utf8mb4 as their default | the same, plus `curl`; for MariaDB, the three databases and PHP `pdo_mysql` |
| `database.php` | Opens "the test site's database" for the helpers: an SQLite file given as a path, or `mariadb:<name>` built from the `DB_` variables. `php database.php empty mariadb:<name>` and `copy mariadb:<from> mariadb:<to>` empty a database or fill one from another; used by `smoke.sh` | PHP `pdo_sqlite` or `pdo_mysql` |
| `rows.php <database>` | Prints every row the test site keeps for the records of its first tree, in a fixed order and without counters; `fixtures/rows.txt` is what it prints for the sample tree after the import. Used by `smoke.sh` | PHP `pdo_sqlite` or `pdo_mysql` |
| `sql.php <database> <statement> [<value>...]` | Runs one statement with its values on the test site's database and prints the rows; used by `smoke.sh` | PHP `pdo_sqlite` or `pdo_mysql` |

The test administrator is `admin` / `test-admin-password`. A second account, `legacy`, has the same password stored
in PhpGedView's old format, to show that it is refused. Two more are not administrators and may see the tree, with
the password `test-member-password`: `member`, and `relative`, who is Erik Peterson (I8) in the tree and is shown
living people only when they are one step away from him. All four exist only in the throw-away test site.
