# YooperGEDView

A web-based genealogy program for GEDCOM family trees, written in PHP. YooperGEDView is a fork of
[PhpGedView](https://sourceforge.net/projects/phpgedview/) 4.3.0, being brought up to current PHP and current
security practice.

**Status: alpha.** The program runs on PHP 8.3 and its security core is done (Phase 2 of the roadmap). One
family site runs it, behind a proxy with HTTPS and with every tree behind a sign-in; it is not yet meant for
a tree open to everyone. Making every save safe comes next, then the rebuilding of the inside. See
[`docs/ROADMAP.md`](docs/ROADMAP.md) for the plan and [`docs/DECISIONS.md`](docs/DECISIONS.md)
for what was changed and why.

## Try it
```bash
composer install
tests/serve.sh 8099        # http://127.0.0.1:8099, SQLite, throw-away copy
tests/smoke.sh             # sets up a site with the sample tree and checks it
```
`Dockerfile` and `compose.yaml` build the same program on Apache with MariaDB. There, every request for a page
goes through `app/front.php`, which runs only the pages on its list (`docker/apache.conf` has the rule).
To set up a new site there:
```bash
cp .env.example .env       # then set the two passwords in it
docker compose up --build --detach --wait
curl -s -o /dev/null http://127.0.0.1:8080/index.php    # the first request creates the tables
docker compose exec -T web php bin/yooper install anna --email=anna@example.org < password-file
```
Behind a reverse proxy, set `TRUSTED_PROXY` in `.env` to the proxy's address so that the site learns each
visitor's own address and whether they came over HTTPS.

`bin/yooper install` creates the first administrator; the password is the first line of its standard input.
`bin/yooper set-password <user-name>` gives an existing user a new one the same way. Then
sign in at `http://127.0.0.1:8080/login.php` and add a family tree.

## Moving a PhpGedView 4.3.0 site
Work on a copy of the site's database and of its `index` folder, never on the site itself.
```bash
bin/yooper upgrade-from-pgv --index=/path/to/copy/of/index            # looks, reports, changes nothing
bin/yooper upgrade-from-pgv --index=/path/to/copy/of/index --apply    # makes the changes
bin/yooper set-password <administrator> < password-file               # old passwords no longer work
bin/yooper password-link <user-name>                                  # for a user with no mail address
```
`password-link` prints a link on which that user chooses a password themselves. It works once, for 24 hours
(`--hours=72` for longer, up to a week), and needs `SITE_URL`. Pass it on in a way only they will see.
An account that no administrator has approved cannot sign in whatever its password, and accounts carried over
from an older site are often like that: the command says so when it meets one, and with `--approve` it approves
the account as well. `set-password` and `password-link` note what they did in the site's log, never the password
or the link.
The database is given through the same environment variables as for `install`. The report says what each user
has to do, and points out anything in the old site's files that is not what PhpGedView wrote. Before the old site
is copied, accept or reject its pending changes if you can: fewer things to carry.

On MySQL and MariaDB the upgrade also converts tables that hold their text in another character set (usually
latin1) to utf8mb4, keeping letters such as "ö" right whichever way the old site stored them. On a large tree
that step rewrites every table and can take minutes.

This has been tried on made-up sites only. Try it on a copy of a real one before relying on it.

## The site's own address
Set `SITE_URL` (see `.env.example`) to the address people open the site by, such as `https://tree.example.org/`.
Links in mail are built from it. Without it the site mails no password link at all, and says so in its log: the
only other place to take the address from is the request, and a request can name any address it likes.

## Checking a tree
`bin/yooper check-tree [<tree number>]` looks through a tree's tables, or every tree's, for rows that do not fit
together: a link to a record that has no row, a name, date, place or media link whose record is gone, a record
whose text is not its own, pending edits for a tree that is gone. It changes nothing, says what it found with
record IDs and tree numbers only (never names, so that it can be passed on), and ends with status 1 when it
found anything. Run it after a restore or an import, or when a page shows a person who is not there.

`bin/yooper reimport-record <tree number> <record ID> [--from=<file>] [--apply]` mends one record that
`check-tree` reports, or whose lists and searches do not fit what its page shows: it takes every row kept for
the record away and writes them again from the record's text, as a save does. Without `--apply` it changes
nothing and says how many rows each table would have. When the tree has lost the record's own row, `--from`
names a GEDCOM file in UTF-8 that has the record. It prints record IDs, table names and counts only. A picture
written inside a record in such a file becomes the tree's media object with that file and title, or is given a
record of its own. Take a copy of the database before the first `--apply`.

## Two-step sign-in
Each user can turn on one-time codes for their own account (the link is on their account page): signing in
then takes the password and a six-digit code from an authenticator app (TOTP). The page shows the key as a
picture drawn by the site itself and as text. Turning it on also shows ten codes to keep on paper: each signs
the user in once in place of a code from the app, for the day the phone is lost. A user with neither is helped
on the server: `bin/yooper two-factor-off <user-name>` turns it off and signs them out everywhere.
A site can ask it of its administrators (Administration, the choices for the whole site): one who has not set
it up is taken to the page for it after signing in, and to no other page until it is on.

## Checking a tree
"Check the tree", in the menu of anyone who can edit, lists what in the current tree looks like a mistake:
dates in an order that cannot be, parents too young or too old, a person who may have been entered twice, and
what is missing. It reads what the site already holds, changes nothing and sends nothing anywhere.

## Outgoing mail
The site mails password links and messages between users through an SMTP server. The container image has no
mail program of its own: until `SMTP_HOST` is set (see `.env.example`), nothing is sent, and a user who has lost
their password can get a new one only from an administrator on the server (`bin/yooper password-link`, or
`bin/yooper set-password`).
`MAIL_FROM` is the address the site's mail comes from, and should be one the SMTP server accepts from that
user; without it the site makes one up from its own address, which most mail servers refuse. When a message
cannot be sent, the reason is in the site's log (`index/pgv-<year><month>.log`), not on the page.

## Layout
- `app/`: the program. The first commit that adds it is the untouched upstream release, so
  `git diff <that commit> -- app` shows every change made since.
- `docs/ROADMAP.md`: where things stand, what comes next, the phases, and the upgrade path from PhpGedView.
- `docs/NEXT.md`: a work brief for each line under "Next" in the roadmap.
- `docs/DECISIONS.md`: each choice made so far, with the reason and the alternative.
- `docs/CODING-STANDARDS.md`: the rules for new and inherited code.
- `src/`: new code, written to the coding standards and unit-tested. `bin/yooper`: the command-line tool.
- `tests/`: sample data, local server and smoke test. See `tests/README.md`.
- `composer.json`, `phpstan.neon`, `.github/workflows/checks.yml`: development checks.

## Development checks
```bash
composer install
composer check    # syntax, formatting, static analysis
composer test     # unit tests of src/
composer test-mariadb   # the tests that need a MariaDB server: see tests/README.md
```

## License
GPL-2.0-or-later, as PhpGedView. See `app/GPL.txt`. Copyright remains with the PhpGedView contributors for their
work.
