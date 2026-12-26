# Changelog

Every release of YooperGEDView, newest first. Versions follow [Semantic Versioning](https://semver.org/);
a release is a tag `v<version>` on `main`. The reasons behind each change are in `docs/DECISIONS.md`.

## 5.0.0-alpha.5 (2026-12-26)

Saving a record and reading one are new code with tests of their own (Phase 3, steps 4, 5 and 5b): the rows
a save writes, the names, dates and places read from a record's text, and every query that fetches a record
by its ID. Nine faults with pictures and notes found on the way are mended, and `bin/yooper
reimport-record` writes one record's rows again from its text. One security fix: a report made as a PDF file
could be made to fetch an address of the asker's choosing (decision 265). No change to the database or the settings;
nothing to do by hand after updating. Two things a user can notice: for an editor looking at a person or a
family with a change waiting to be accepted, the dates and places of birth, death and marriage on lists and
charts are those of the record as it is (decisions 258, 260 and 261); and notes below pictures stored with
backslashes by earlier versions stay as they are (decision 256).

- Security: a report made as a PDF file fetches nothing from an address. The PDF library fetches any address
  it is handed in place of a file name, and a report took the name of its font from the request, so anyone
  who may run a report could make the server ask an address of their choosing. Fonts now go by their plain
  names, and pictures and style sheets are files on the server or are left out. The advisory against the
  library itself (GHSA-w76r-cf73-c2vx) has no fix for the version in use and is listed as accepted in
  `composer.json` until reports move to another library (decision 265).
- Internal: the rest of the domain classes (Phase 3, step 5b) is done. What a person, a family, a source, a
  repository, a shared note and a media object say in their text is read by classes outside the inherited
  code, and every query that fetches a record by its ID is in one class with tests. Nothing changes in what
  is shown (decisions 260 to 264).
- Internal: the database queries that fetch a record for a page are in one class outside the inherited code,
  with tests of its own. Nothing changes in what is shown (decision 263).
- Internal: the titles of a source and a media object, the name of a repository, the first line of a shared
  note, a source's author and a media object's file are read from the record's text by classes outside the
  inherited code, the same ones that write the rows when a record is saved. Nothing changes in what is shown
  (decision 262).
- Internal: a family's partners, children, marriage and divorce are read from the record's text by a class
  outside the inherited code, and the dates and places of a family's events come the same way as a person's.
  Nothing changes in what is shown, but for an editor looking at a family with a change waiting to be accepted
  the marriage dates and places on a list are now always the ones of the record as it is (decision 261).
- Internal: a person's sex, families and the places of birth and death are read from the record's text by a
  class outside the inherited code, the first piece of finishing the domain classes. Nothing changes in what
  is shown, but for an editor looking at a person with a change waiting to be accepted those places are now
  always the ones of the record as it is (decision 260).
- Internal: the dates of a person's birth and death on lists, charts and pages are read from the record's text
  by a class outside the inherited code. For an editor looking at a person with a change waiting to be
  accepted, those dates are now always the ones of the record as it is (decision 258).
- Internal: the pages read a person's names with the same code the index of names is written from; there were
  two copies of the rules. Nothing changes in what is shown (decision 257).
- Fixed: a note below a picture that is written inside a record (not a media object of its own) was stored
  with a backslash before every apostrophe, quote and backslash, in the record and in the tree's file after an
  import. It is now kept as written. Notes stored that way before are not changed (decision 256).
- Changed: `bin/yooper reimport-record` also writes the rows of a media object again, and takes a record with a
  picture written inside it from a file named with `--from`: the picture becomes the tree's media object with
  the same file and title, or is given a record of its own, and the command says how many were made (decision
  255).
- Internal: saving a record and importing a tree read a picture's title and file, and give a new media object
  its ID, outside the inherited code. Nothing changes in what is stored, a title or file name with two `@`
  aside, which is no longer looked up as a record's ID (decision 254).
- Added: `bin/yooper reimport-record <tree number> <record ID> [--from=<file>] [--apply]` writes the rows of
  one record again from its text, for a record that `bin/yooper check-tree` reports or whose lists and
  searches do not fit its page. Without `--apply` it changes nothing and says how many rows each table would
  have; it prints IDs, table names and counts only. `--from` names a GEDCOM file for a record whose own row
  the tree has lost. Not yet for a media object (decision 253). For whoever keeps a site: run it without
  `--apply` first, and take a copy of the database before the first `--apply`.
- Internal: saving a record and importing a tree read a record's names, dates, sex and the like from its text
  by new code with unit tests; the rows are the same (decision 252). Changed: what is indexed no longer
  depends on what the person who accepts a change is allowed to see. Nothing to do on a site.
- Internal: the dates kept in the index of dates are read by new code with unit tests; the rows are the same
  (decision 251). Changed: a Hebrew date is indexed with its day numbers on a host whose PHP has no calendar
  extension, where it was indexed without them. Nothing to do on a site.
- Internal: the sounds-like codes kept with a name are made by new code with unit tests; the codes are the
  same (decision 250). Nothing to do on a site.
- Internal: a person's names for the index of names are read by new code with unit tests; the rows written
  are the same (decision 249). Nothing to do on a site.
- Fixed: on the media page, "Remove object" and "Remove links" for one media object also took every other
  media object that names the same file (decision 247).
- Fixed, four more faults with pictures written inside a record (decision 246): a "%" or "_" in a title made
  it match other titles; a picture inside a picture lost the outer one's file; a picture that named no file
  became an empty media object; and a picture given a record of its own was not indexed by its name until it
  was saved again.
- Fixed: importing a tree whose file has a picture written inside a person's record could give that picture
  the ID of a media object further down the file, leaving two media objects with one ID (decision 245).
- Fixed: a note or any other line that mentioned "1 OBJE" was taken out of the record and turned into a
  media object (decision 244).
- Fixed: a media object saved with the same file and title as another was taken out of the tree, and the
  people who showed it were left pointing at nothing. An import left the second of two such objects out and
  printed "Invalid GEDCOM format" (decision 243).
- Saving a record is now one piece of new code with tests of its own (roadmap, Phase 3, step 4). The command
  that rebuilds one record's rows, `bin/yooper reimport-record`, is not part of it and comes with the next
  step (decision 242).
- The part of a save and of an import that reads a record's picture lines has moved into new code with tests
  of its own; nothing a user sees changes. Seven things PhpGedView does wrong with pictures were found and are
  written down, not changed (decision 241).
- The order in which a save writes a record's rows has moved into new code with tests of its own; nothing a
  user sees changes (decision 239).
- Saving a record and taking one out of a tree go through one piece of new code that is all or nothing and
  has tests of its own; nothing a user sees changes (decision 238).
- The last inserts of a save (a person's row, a media object's row and which media a record shows) have
  moved into new code with tests of its own; nothing a user sees changes (decision 237).
- The part of a save that indexes a record's places has moved into new code with tests of its own; nothing
  a user sees changes. Importing a whole tree takes somewhat longer (1.4 seconds where it was 1.0 for
  2,000 made-up people), because each place is looked up in the database where a list was kept in memory
  (decision 236).
- The part of a save that indexes a record's names has moved into new code with tests of its own; nothing
  a user sees changes (decision 235).
- The part of a save that indexes a record's dates has moved into new code with tests of its own; nothing
  a user sees changes (decision 234).
- The part of a save that writes a record's links and the row of a family, a source or a note has moved
  into new code with tests of its own; nothing a user sees changes (decision 233).
- The part of a save that takes a record's old rows out of the database has moved into new code with
  tests of its own; nothing a user sees changes (decision 232).
- The tests now hold the program to a written list of every database row it keeps for the sample tree, and
  to leaving a record's rows as they are when it is saved again unchanged; nothing in the program changes
  with it (decision 231).

## 5.0.0-alpha.4 (2026-12-08)

Privacy is one service with its own tests, and every place that read a record without asking it was tried
on a site: fifteen showed a visitor or a member something kept from them, and are mended. Who may ask for a
page is checked once, in front of every page. No change to the database or the settings; nothing to do by
hand after updating, but for the one note to site keepers below (decision 204).

- **A search no longer says how many hidden records matched.** The general, sound-alike and advanced
  searches printed "Hidden : N" for matches the visitor may not see, which confirmed that a name, a
  date or a place tried belongs to a living person. Records hidden from the reader are now left out
  of what a search finds. PhpGedView 4.3.0 counts them (decision 227).
- **A search that matches a single family no longer forwards the visitor to that family if it is hidden
  from them.** Searching for a living spouse's given name led straight to their family's address.
  PhpGedView 4.3.0 does the same (decision 226).
- **The names suggested while typing in a form no longer include the given names and surnames of living
  people whose names are hidden from the visitor.** PhpGedView 4.3.0 does the same (decision 225).
- **The form that merges two records no longer shows a record that a privacy rule hides from the user,
  nor merges it.** Only users who may accept changes reach it. PhpGedView 4.3.0 does the same
  (decision 224).
- **A whole tree downloaded as a GRAMPS file "as a visitor" no longer holds the title of a source that a
  privacy rule hides from visitors.** PhpGedView 4.3.0 does the same (decision 223).
- **The LDS ordinance letters of a person no longer show an "S" for the sealing of a family that is hidden
  from the viewer.** PhpGedView 4.3.0 does the same (decision 222).
- **Reports and the GRAMPS file of a clippings cart no longer hold a shared note that a privacy rule
  hides.** PhpGedView 4.3.0 does the same (decision 221).
- **The GRAMPS file of a clippings cart no longer holds the title of a source or the file of a media item
  that a privacy rule hides from whoever the file is for.** PhpGedView 4.3.0 does the same (decision 220).
- **The report of a person with all pictures no longer shows the picture of a media item that a privacy
  rule hides.** PhpGedView 4.3.0 does the same (decision 219).
- A report that shows pictures no longer writes four PHP warnings to the log each time (decision 219).
- **The name and address of a submitter (or other record a fact points to) that a privacy rule hides are
  no longer printed on the page of a person who names it.** PhpGedView 4.3.0 does the same (decision 218).
- **The date of a marriage marked confidential or private (`RESN`) is no longer printed on the family book
  and the booklet form of the ancestry and descendancy charts.** PhpGedView 4.3.0 does the same
  (decision 217).
- **A shared note that is hidden because a living person cites it is no longer printed on the page of
  another person who cites it.** PhpGedView 4.3.0 does the same (decision 216).
- **A ZIP of the clippings cart no longer packs a picture from a fact the viewer is not shown.** The text
  in the ZIP left the fact out, but the picture file was packed, also for a visitor. PhpGedView 4.3.0
  does the same (decision 215).
- Every place that reads a record without the privacy rules is listed, for checking one by one; nothing
  in the program changes with it (decision 214).
- Leftovers of the old privacy code are removed: the functions could be replaced by a tree's privacy file,
  which is no longer run, and a debug log that was switched off (decision 213).
- What is left of a record for somebody who may not see all of it is worked out by a class of its own with
  unit tests; it is the same as before (decision 212).
- The rules for whether a fact is shown, and whether it may be changed, are a class of their own with unit
  tests; they decide as before (decision 211).
- **A fact of a family that is marked private (`RESN privacy`) is no longer shown to visitors where one
  of the family's parents is not known.** PhpGedView 4.3.0 showed it, and let any member who may edit
  change one marked `locked` (decision 210).
- The rules for whether a record and a name are shown are a class of their own with unit tests; they
  decide as before (decision 209).
- The rule for who is taken to be alive is a class of its own with unit tests; it decides as before
  (decision 208).
- The privacy tests no longer take a page's made-up numbers for a private date now and then; nothing in
  the program changes with it (decision 207).
- The privacy rules take who is asking from one place; nobody is shown anything else than before
  (decision 206).
- The privacy tests now ask every page about the records it must not show; they found nothing wrong, and
  nothing in the program changes with it (decision 205).
- **A GRAMPS file of the clippings cart made "as a visitor" or "as a member" now holds only what they are
  shown.** It held everything its maker sees, the dates of the living with it. Site keepers: a file made
  that way before this release may hold more than was meant; if one was handed on, make it again
  (decision 204).
- **The clippings cart's GRAMPS download works again** when the cart holds a person and a source they
  cite. It ended in a page of error text (decision 203).
- The work brief for Phase 3, step 3 (privacy as one service) is written; nothing in the program changes
  with it (decision 202).
- Phase 3, step 2 of the roadmap is closed; nothing in the program changes with it (decision 201).
- **An administrator who must set up two-step sign-in can do so on a site with no tree.** The two-step page
  and the list of trees sent the browser to each other until it gave up (decision 200).
- **A tree's own administrator can read the tree's log files.** Only site administrators could
  (decision 199).
- **A tree's own administrator can open the tree's privacy settings.** A user who administers one tree and
  not the site was sent back to the list of trees; only site administrators got in (decision 194).
- **Who may ask for a page is now checked once, in front of every page**, from one table of what each page
  needs (decisions 191 to 193). Nothing a user sees changes: whoever was sent to sign in or to another page
  is sent to the same place, and each page still has its own check behind the new one. Nothing for a
  site's keeper to do.

## 5.0.0-alpha.3 (2026-12-07)

Saving data is made safe on MariaDB: every save is all or nothing, every value fits its column or is refused
with a message, and the editing forms are tested on both databases. Take a whole backup before updating.

- **A date the program cannot read is pointed out** on the page after a save, with two examples of dates it
  reads. The date is still saved as typed (decision 189).
- **`bin/yooper check-tree`** looks for rows of a tree that do not fit together, such as a family that names a
  person who has no row, and reports them by ID only (decision 188).
- **"Add new name" no longer shows a PHP message** at the top of the form (decision 186).
- **Importing a tree keeps each part whole.** A record the database refuses no longer leaves some of its rows
  behind, and no longer disappears from the tree's GEDCOM file; an import that stops halfway no longer imports
  the same records twice when it goes on (decision 185).
- **A picture that cannot be saved no longer leaves its file behind.** The upload is taken away again, and
  the page says so instead of "Update successful" (decision 184).
- **A picture's file name too long for the database is refused also when the form wrote it over several
  lines**, instead of a PHP error on MariaDB (decision 183).
- **Deleting a person, family, source, note or repository is now all or nothing.** A deletion that fails no
  longer leaves a family without its child, or some records changed and the record still there (decision 182).
- **Accepting an edit is now all or nothing.** If the save fails, the record stays as it was, the edit keeps
  waiting and the review page names it. "Accept all" saves every edit it can instead of stopping at the first
  that fails (decision 181).
- **A comment on a banned address or search robot too long for the database is refused**, with a message,
  instead of a PHP error on MariaDB (decision 180).
- **News, favourites, users and tree settings refuse a value too long for the database**, with a message saying
  which and how long it may be, instead of a PHP error on MariaDB (decision 179).
- **A record's ID, its kind or a picture's file name too long for the database is refused on the form**, with a
  message saying what is too long and how long it may be, instead of a PHP error (decision 178).
- **A long name, place, title or fact tag no longer stops a save on MariaDB.** The record keeps the text as typed;
  the lists and searches keep as much as fits (decision 177).
- **A save that fails halfway is now undone on MariaDB too.** On the first page after this update, the site's
  database tables are converted from MyISAM, which ignores transactions, to InnoDB (decision 176). Take a whole
  backup before updating; the first page may take some seconds longer than usual. Nothing else changes.
- **Saving a person could lose them.** A date typed as one number ("20250612") is too large for the
  database's index of dates on MariaDB; the save stopped halfway, after the person's own row was deleted, and
  their page then said the record could not be found. Such a date is now kept in the record and left out of
  the index. A save of a record is also one transaction, which protects it on SQLite; on MariaDB the tables
  do not keep transactions yet (decision 174), so there it is the first change alone that helps.
- `docs/NEXT.md`: a work brief for each next step of the roadmap.
- **Two-step sign-in could not be turned on on MariaDB**: the recovery codes were too long for the column, and
  the page ended in an error. They are kept shorter now; codes kept before are still good.
- New database tables on MariaDB are InnoDB, so a save that fails halfway is undone in them. Tables a site
  already has are converted in a later step.
- The smoke test runs on MariaDB as well as SQLite (`SMOKE_DB=mariadb`), in CI (decision 175).

## 5.0.0-alpha.2 (2026-12-06)

The security core of `docs/ROADMAP.md` (Phase 2) is finished. Update a site that runs alpha.1: several of the
entries below close holes.

- With "Use Geocode database" on, typing a place the tree does not know no longer shows an error under the
  field when the outside service does not answer.
- "Close Window" closes the window an edit was made in even when the page it was opened from has been
  closed or shows something else.
- **Security**: the id of the signed-in session is no longer written into every page and into the address
  of the windows a page opens, from where it reached the web server's log. Sign out once after updating.
- The "another site has sent you to this address" notice is gone. A link in a mail or on another site leads
  a signed-in reader straight to the page: no page changes anything any more when it is only asked for by
  address, and a test asks every page to make sure.
- **Place names from GeoNames**: a tree can suggest places it does not know yet, under a free geonames.org
  account of the site's own (tree settings: "Suggest place names from an outside service" and "GeoNames
  account name"). Off unless both are set; requests are encrypted, and fewer than three letters are not sent.
- **A bucket of reported problems**: every report sent with the reporting button is also kept in the
  site's index folder until it is dealt with. `bin/yooper reports` lists them and `bin/yooper report-done`
  ticks them off; `--technical` leaves out who wrote and what, for passing on. Each report carries the
  lines of the site's log from the 15 minutes before it, so the error a user saw is beside their words.
- The words of pages removed earlier (the web installer, the language editor and others) are no longer
  carried in the language files.
- **Security**: several pages never checked who was asking. The questions page (FAQ) could be changed by
  anybody; any signed-in user could delete or change another's news, messages, favourites and home-page
  layout; a member could have a GEDCOM export made with an administrator's view of living people; and
  `checklang.php`, which rewrote the language files for any visitor, is removed. Update soon.
- **Security**: an address could sign a reader out, count failed sign-ins against them, or have a
  password link mailed to any user. The sign-in pages now act only on their forms.
- **Security**: the tree administrator's pages (importing a tree, its settings, writing its file, banning
  addresses) did their work from a plain address as readily as from a form, so another site could send a
  signed-in administrator's browser to delete or re-import a tree. They act on their forms only now.
- **Security**: the quick update form, the media form and the message window acted on a plain address;
  search and replace could be started by someone not allowed to accept changes. All four are closed.

## 5.0.0-alpha.1 "Personal Home Peninsula" (2026-12-06)

The first release, and the one in which the program goes by its own name. PHP once stood for "Personal Home
Page"; this is PhpGedView's code moved to a home of its own in the Upper Peninsula.

An alpha: it runs a real site, and Phase 3 of `docs/ROADMAP.md` (the rebuilding of the inside) is still ahead.
Addresses, the database and the settings may change between alphas; `docs/DECISIONS.md` says how.

### Its own name
- The program calls itself YooperGEDView 5.0.0 alpha.1: in page titles, mail subjects, the help and the
  administration pages, and in the GEDCOM files, calendars and reports it writes. PhpGedView's copyright
  notices stay, as its licence asks.
- The pictures at the top and the foot of each page say YooperGEDView, in a plain wordmark. A theme of the
  program's own is on the roadmap.
- Still PhpGedView's: the credit to its author, the links to its wiki and its list of changes up to 4.3.0,
  which the administration page names as such, and the abbreviation "PGV" in the help.
- A tree set up before this release keeps the home-link text and address in its settings until they are
  changed there.

### Since PhpGedView 4.3.0
- **Runs on PHP 8.3**, with MariaDB or SQLite, from a container image. The SOAP service, PEAR, the CMS bridges
  and linking to other sites are gone; TCPDF and PHPMailer come from Composer. English only.
- **Accounts**: passwords hashed with Argon2id; reset by a one-time link; a limit on failed sign-ins; two-step
  sign-in with one-time codes and paper codes, which a site can require of its administrators.
- **Sessions and requests**: safe cookie flags and a new session at sign-in; a token on every form; everything
  that changes something is sent by a form, not started from an address.
- **Nothing stored is run**: settings, privacy rules and pending edits are data in the database; every `eval`
  and `unserialize` is gone; the site's own settings come from the environment.
- **Media and uploads**: every media file is sent only after the tree's privacy rules are applied; every
  upload is checked by name and by content.
- **Privacy**: on a new tree the names of the living are hidden from visitors; the rules are held against
  PhpGedView's own answers by a test.
- **For the people who use it**: a button for reporting a problem, which also shows the answer; a clear
  button for removing a favourite; messages shown as text.
- **Moving over**: `bin/yooper upgrade-from-pgv` moves a PhpGedView 4.3.0 site, and every account sets a new
  password.
- **Tests**: a black-box test of the whole site, unit tests for the new code, and a comparison of every page
  against PhpGedView 4.3.0 running beside it.
