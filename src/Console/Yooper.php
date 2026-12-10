<?php

declare(strict_types=1);

namespace YooperGEDView\Console;

use InvalidArgumentException;
use PDOException;
use YooperGEDView\Database\ConnectionFactory;
use YooperGEDView\Feedback\ReportBucket;
use YooperGEDView\Log\AuditLogRepository;
use YooperGEDView\Log\SiteLog;
use YooperGEDView\Privacy\PrivacySettings;
use YooperGEDView\Privacy\PrivacySettingsRepository;
use YooperGEDView\Privacy\UnreadableSettings;
use YooperGEDView\Security\PasswordHasher;
use YooperGEDView\Security\PasswordPolicy;
use YooperGEDView\Security\PasswordReset;
use YooperGEDView\Security\PasswordResetRepository;
use YooperGEDView\Tree\CannotReimport;
use YooperGEDView\Tree\NewMediaIds;
use YooperGEDView\Tree\PendingChangesRepository;
use YooperGEDView\Tree\RecordReimport;
use YooperGEDView\Tree\TextPictureReading;
use YooperGEDView\Tree\TreeCheck;
use YooperGEDView\Tree\TreeProblem;
use YooperGEDView\Tree\TreeSettingsRepository;
use YooperGEDView\Tree\UnreadableTreeSettings;
use YooperGEDView\Upgrade\CharacterSetConverter;
use YooperGEDView\Upgrade\LegacySiteRepository;
use YooperGEDView\Upgrade\UpgradeFromPgv;
use YooperGEDView\User\Administrator;
use YooperGEDView\User\AdministratorRepository;
use YooperGEDView\User\UserRepository;

/**
 * The command-line tool, bin/yooper. "install" creates the first administrator, which the web installer used
 * to do from a page that anyone could reach first. "set-password" gives an existing user a new password, for
 * when the link by mail cannot be used: no mail set up, or an account carried over without a usable password.
 * "password-link" prints the same kind of link the site would mail, for the administrator to pass on.
 * "upgrade-from-pgv" prepares a copy of a PhpGedView site for this program. "reports" and "report-done" read
 * and tick off the problems users have reported. "check-tree" looks for rows of a tree that do not fit together,
 * and "reimport-record" writes the rows of one record again.
 */
final readonly class Yooper
{
    public const int OK = 0;
    public const int FAILED = 1;
    public const int WRONG_USE = 2;

    /** How many problems of one kind check-tree lists before it only counts them. */
    private const int LISTED = 20;

    private const string USAGE = <<<'TEXT'
        Usage: bin/yooper install <user-name> --email=<address> [--first-name=<name>] [--last-name=<name>]
               bin/yooper set-password <user-name>
               bin/yooper password-link <user-name> [--hours=<number>] [--approve]
               bin/yooper two-factor-off <user-name>
               bin/yooper upgrade-from-pgv --index=<folder> [--apply]
               bin/yooper reports [--all] [--technical] [--json]
               bin/yooper report-done <number> [<note>]
               bin/yooper check-tree [<tree number>]
               bin/yooper reimport-record <tree number> <record ID> [--from=<file>] [--apply]

        install            Creates the site's first administrator.
        set-password       Gives an existing user a new password and signs them out everywhere.
        password-link      Prints a link on which that user chooses a new password themselves. It works once,
                           for 24 hours unless --hours says otherwise (1 to 168). For a user the site cannot
                           send mail to: pass the link on yourself. Needs SITE_URL, the site's own address.
                           An account that no administrator has approved cannot sign in whatever its
                           password: the command says so, and with --approve it approves the account too.
        two-factor-off     Turns two-step sign-in off for a user who has lost the phone with the authenticator
                           app, and signs them out everywhere. Their password then signs them in again.
        upgrade-from-pgv   Looks over a copy of a PhpGedView 4.3.0 site (its database, and its "index" folder)
                           and says what moving it to this program involves. With --apply it makes the
                           changes that are needed before the program is started on it. Use a copy.

        reports            Lists the problems users have reported with the site's reporting button that
                           nobody has dealt with yet, oldest first; with --all, those dealt with too. They
                           are kept in problem-reports.jsonl in the site's index folder, each with the
                           lines of the site's log from the 15 minutes before it. --technical leaves out who
                           wrote, what they wrote and what was asked of the page, and keeps of the log only
                           the program's own errors and notices: that much may be passed to whoever mends
                           the program. --json prints one JSON object a line.
        report-done        Marks a report as dealt with, with a note on how (a version, a commit, "not a
                           fault"), and notes that in the site's log.

        check-tree         Looks through a tree's tables, or every tree's, for rows that do not fit together:
                           a link to a record that has no row, a name, date, place or media link whose record
                           is gone, a record whose text is not its own, pending edits for a tree that is gone.
                           Changes nothing. Says what it found with record IDs and tree numbers only, never
                           names, so that it may be passed on. Ends with status 1 when it found anything.

        reimport-record    Writes the rows of one record again from the record's text, as a save does: for a
                           record that check-tree reports, or whose lists and searches do not fit what its
                           page shows. The text is the one the tree has; when the tree has lost it, --from
                           names a GEDCOM file (UTF-8) that has the record. Without --apply it changes
                           nothing and says how many rows each table would have. Says so with the record's ID,
                           table names and counts only, never a name. A picture written inside a record
                           from a file becomes the tree's media object with that file and title, or a new one.

        The password is read from standard input, one line, so that it does not show up in the list of
        running programs or in the shell's history:

            bin/yooper install anna --email=anna@example.org < password-file

        The database is found through the environment: DB_TYPE (mysql, pgsql or sqlite), DB_HOST, DB_PORT,
        DB_NAME, DB_USER, DB_PASSWORD, and DB_PREFIX for the table prefix (pgv_ when not set).

        set-password, password-link and two-factor-off note what they did in the site's log (pgv-<year><month>.log in the
        site's index folder), never the password or the link. YOOPER_INDEX names that folder when it is
        not app/index beside this program.

        TEXT;

    /**
     * @param string|null $indexFolder the site's index folder, where its log is; null when what is done is not logged
     */
    public function __construct(private int $now, private ?string $indexFolder = null) {}

    /**
     * Notes in the site's log what was done here, and says so when that could not be written.
     */
    private function logged(string $what, ?\PDO $database = null, string $prefix = ''): string
    {
        // In the table the site's audit page reads, when the site has it yet: the tables are brought up to date
        // by the site's first page, and a command run before that still does what was asked.
        if ($database !== null) {
            try {
                (new AuditLogRepository($database, $prefix))->add($this->now, 'bin/yooper', 'cli', $what);
            } catch (PDOException) {
                // No such table yet. The line below still goes to the log file.
            }
        }
        if ($this->indexFolder === null || (new SiteLog($this->indexFolder))->add($what, $this->now)) {
            return '';
        }

        return "\n\n(This could not be noted in the site's log.)";
    }

    /**
     * @param list<string> $arguments the command line without the program's own name
     * @param array<string, string> $environment
     * @param resource $input where the password is read from
     * @param resource $output
     * @param resource $errors
     */
    public function run(array $arguments, array $environment, $input, $output, $errors): int
    {
        if ($arguments === [] || in_array($arguments[0], ['help', '--help', '-h'], true)) {
            fwrite($output, self::USAGE);

            return $arguments === [] ? self::WRONG_USE : self::OK;
        }

        try {
            $message = match ($arguments[0]) {
                'install' => $this->install($this->administratorFrom(array_slice($arguments, 1)), $environment, $input),
                'set-password' => $this->setPassword($this->userNameFrom(array_slice($arguments, 1)), $environment, $input),
                'password-link' => $this->passwordLink(array_slice($arguments, 1), $environment),
                'two-factor-off' => $this->twoFactorOff($this->userNameFrom(array_slice($arguments, 1)), $environment),
                'upgrade-from-pgv' => $this->upgradeFromPgv(array_slice($arguments, 1), $environment),
                'reports' => $this->reports(array_slice($arguments, 1)),
                'report-done' => $this->reportDone(array_slice($arguments, 1)),
                'check-tree' => $this->checkTree(array_slice($arguments, 1), $environment),
                'reimport-record' => $this->reimportRecord(array_slice($arguments, 1), $environment),
                default => throw new InvalidArgumentException('Unknown command "' . $arguments[0] . '".'),
            };
        } catch (InvalidArgumentException $exception) {
            fwrite($errors, $exception->getMessage() . "\n\n" . self::USAGE);

            return self::WRONG_USE;
        } catch (ProblemsFound $exception) {
            fwrite($output, $exception->getMessage() . "\n");

            return self::FAILED;
        } catch (CommandFailed $exception) {
            fwrite($errors, $exception->getMessage() . "\n");

            return self::FAILED;
        } catch (PDOException $exception) {
            fwrite($errors, 'The database refused: ' . $exception->getMessage() . "\n");

            return self::FAILED;
        }
        fwrite($output, $message . "\n");

        return self::OK;
    }

    /**
     * @param array<string, string> $environment
     * @param resource $input
     */
    private function install(Administrator $administrator, array $environment, $input): string
    {
        $repository = new AdministratorRepository($this->database($environment), $this->tablePrefix($environment));
        if (!$repository->tablesExist()) {
            throw new CommandFailed('The database has no tables yet. Open the site in a browser once, then run this again.');
        }
        if ($repository->administratorExists()) {
            throw new CommandFailed("This site already has an administrator. Further ones are added on the site's own pages.");
        }
        if ($repository->userNameIsTaken($administrator->userName)) {
            throw new CommandFailed('There is already a user called "' . $administrator->userName . '".');
        }
        $repository->create($administrator, (new PasswordHasher())->hash($this->passwordFrom($input)), $this->now);

        return 'Administrator "' . $administrator->userName . '" created. Sign in on the site to add a family tree.';
    }

    /**
     * @param array<string, string> $environment
     * @param resource $input
     */
    private function setPassword(string $userName, array $environment, $input): string
    {
        $prefix = $this->tablePrefix($environment);
        $database = $this->database($environment);
        if (!(new AdministratorRepository($database, $prefix))->tablesExist()) {
            throw new CommandFailed('The database has no tables yet. Open the site in a browser once, then run this again.');
        }
        $users = new UserRepository($database, $prefix);
        $userId = $users->idOf($userName);
        if ($userId === null) {
            throw new CommandFailed('There is no user called "' . $userName . '".');
        }
        $users->setPasswordHash($userId, (new PasswordHasher())->hash($this->passwordFrom($input)));
        // A new mark ends every session the user has open: see endOtherSessions() in the program.
        $users->setSetting($userId, 'session_mark', bin2hex(random_bytes(8)));

        return 'The password of "' . $userName . '" has been changed, and their open sessions are ended.'
            . $this->logged('Password of user ' . $userName . ' was set on the command line (set-password)', $database, $prefix);
    }

    /**
     * @param array<string, string> $environment
     */
    private function twoFactorOff(string $userName, array $environment): string
    {
        $prefix = $this->tablePrefix($environment);
        $database = $this->database($environment);
        if (!(new AdministratorRepository($database, $prefix))->tablesExist()) {
            throw new CommandFailed('The database has no tables yet. Open the site in a browser once, then run this again.');
        }
        $users = new UserRepository($database, $prefix);
        $userId = $users->idOf($userName);
        if ($userId === null) {
            throw new CommandFailed('There is no user called "' . $userName . '".');
        }
        if ($users->setting($userId, 'totp_key') === null) {
            return 'Two-step sign-in is not on for "' . $userName . '". Nothing was changed.';
        }
        $users->removeSetting($userId, 'totp_key');
        $users->removeSetting($userId, 'totp_step');
        $users->removeSetting($userId, 'totp_recovery');
        // A new mark ends every session the user has open: see endOtherSessions() in the program.
        $users->setSetting($userId, 'session_mark', bin2hex(random_bytes(8)));

        return 'Two-step sign-in is off for "' . $userName . '", and their open sessions are ended. Their password signs them in.'
            . $this->logged('Two-step sign-in of user ' . $userName . ' was turned off on the command line (two-factor-off)', $database, $prefix);
    }

    /**
     * @param list<string> $arguments
     */
    private function reports(array $arguments): string
    {
        $unknown = array_diff($arguments, ['--all', '--technical', '--json']);
        if ($unknown !== []) {
            throw new InvalidArgumentException('reports does not know "' . reset($unknown) . '".');
        }
        $lines = [];
        foreach ($this->bucket()->reports() as $report) {
            if ($report['done'] !== null && !in_array('--all', $arguments, true)) {
                continue;
            }
            $shown = in_array('--technical', $arguments, true) ? ReportBucket::technical($report) : $report;
            if (in_array('--json', $arguments, true)) {
                $lines[] = (string) json_encode($shown, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
                continue;
            }
            $line = '#' . $shown['number'] . '  ' . date('Y-m-d H:i', $shown['time']) . ' UTC  ' . ($shown['page'] === '' ? '(no page)' : $shown['page']);
            if (isset($shown['user'], $shown['text'])) {
                $line .= '  from ' . $shown['user'] . "\n    " . str_replace("\n", "\n    ", $shown['text']);
            } else {
                $line .= '  ' . $shown['characters'] . ' characters written';
            }
            $line .= "\n    " . $shown['browser'];
            foreach ($shown['log'] as $logged) {
                $line .= "\n    log: " . $logged;
            }
            if ($shown['done'] !== null) {
                $line .= "\n    done " . date('Y-m-d H:i', $shown['done']['time']) . ' UTC: ' . $shown['done']['note'];
            }
            $lines[] = $line;
        }
        if ($lines === [] && !in_array('--json', $arguments, true)) {
            return in_array('--all', $arguments, true) ? 'No problem has been reported.' : 'No reported problem is waiting.';
        }

        return implode("\n", $lines);
    }

    /**
     * @param list<string> $arguments
     */
    private function reportDone(array $arguments): string
    {
        if ($arguments === [] || preg_match('/^[1-9][0-9]{0,8}$/', $arguments[0]) !== 1) {
            throw new InvalidArgumentException('report-done needs the number of a report.');
        }
        $number = (int) $arguments[0];
        $note = implode(' ', array_slice($arguments, 1));
        if (!$this->bucket()->done($number, $note, $this->now)) {
            throw new CommandFailed('There is no waiting report with the number ' . $number . ', or the bucket could not be written to.');
        }

        return 'Report ' . $number . ' is marked as dealt with.' . $this->logged('Problem report ' . $number . ' was marked as dealt with on the command line (report-done)');
    }

    private function bucket(): ReportBucket
    {
        if ($this->indexFolder === null) {
            throw new CommandFailed('The site\'s index folder is not known. YOOPER_INDEX names it.');
        }

        return new ReportBucket($this->indexFolder);
    }

    /**
     * @param list<string> $arguments
     * @param array<string, string> $environment
     */
    private function passwordLink(array $arguments, array $environment): string
    {
        $hours = 24;
        $approve = false;
        $userName = null;
        $wrongUse = 'password-link takes one user name, and --hours=<1 to 168> and --approve if wanted.';
        foreach ($arguments as $argument) {
            if (preg_match('/^--hours=(\d{1,3})$/', $argument, $match) === 1 && (int) $match[1] >= 1 && (int) $match[1] <= 168) {
                $hours = (int) $match[1];
            } elseif ($argument === '--approve') {
                $approve = true;
            } elseif (str_starts_with($argument, '--') || $userName !== null) {
                throw new InvalidArgumentException($wrongUse);
            } else {
                $userName = $argument;
            }
        }
        if ($userName === null) {
            throw new InvalidArgumentException($wrongUse);
        }
        // The link is built from the site's own address and from nothing else, as the ones sent by mail are.
        $site = $environment['SITE_URL'] ?? '';
        if (preg_match('~^https?://[^\s/?#]+(/[^\s?#]*)?$~', $site) !== 1) {
            throw new CommandFailed('SITE_URL is not set to the site\'s own address (such as https://tree.example.org/), and a link cannot be made without it.');
        }
        $prefix = $this->tablePrefix($environment);
        $database = $this->database($environment);
        if (!(new AdministratorRepository($database, $prefix))->tablesExist()) {
            throw new CommandFailed('The database has no tables yet. Open the site in a browser once, then run this again.');
        }
        $users = new UserRepository($database, $prefix);
        $userId = $users->idOf($userName);
        if ($userId === null) {
            throw new CommandFailed('There is no user called "' . $userName . '".');
        }
        // A password is no use to an account that may not sign in, and the site tells the user nothing more than
        // that signing in failed. Accounts carried over from an older site are often in this state.
        $approval = '';
        if (!$users->maySignIn($userId)) {
            if ($approve) {
                $users->approve($userId);
                $approval .= $this->logged('User ' . $userName . ' was approved on the command line (password-link --approve)', $database, $prefix);
                $approval = "\n\n" . 'The account of "' . $userName . '" was not approved yet. It is now, so they can sign in once they have chosen a password.' . $approval;
            } else {
                $approval = "\n\n" . '! The account of "' . $userName . '" is not approved yet: with a new password they still cannot sign in.'
                    . "\n" . '  Approve it on the site (User administration, the user\'s page), or run this again with --approve,'
                    . "\n" . '  which approves the account and prints a new link in place of this one.';
            }
        }
        $token = (new PasswordReset(new PasswordResetRepository($database, $prefix)))->issue($userId, $this->now, $hours * 3600);

        return 'A link on which "' . $userName . '" chooses a new password. It works once, until '
            . gmdate('j F Y, H:i', $this->now + $hours * 3600) . " UTC:\n\n  "
            . rtrim($site, '/') . '/login_register.php?action=resetpw&token=' . $token
            . "\n\nPass it on yourself. Whoever has it can set this account's password, so send it to them alone."
            . $approval
            . $this->logged('A link for choosing a new password was made for user ' . $userName . ' on the command line (password-link), good for ' . $hours . ' hours', $database, $prefix);
    }

    /**
     * @param list<string> $arguments
     * @param array<string, string> $environment
     */
    private function upgradeFromPgv(array $arguments, array $environment): string
    {
        $index = null;
        $apply = false;
        foreach ($arguments as $argument) {
            if ($argument === '--apply') {
                $apply = true;
            } elseif (str_starts_with($argument, '--index=')) {
                $index = rtrim(substr($argument, 8), '/');
            } else {
                throw new InvalidArgumentException('upgrade-from-pgv takes --index=<folder> and, to make changes, --apply.');
            }
        }
        if ($index === null || $index === '') {
            throw new InvalidArgumentException('Say where the old site\'s index folder is: --index=<folder>.');
        }
        if (!is_dir($index)) {
            throw new CommandFailed('There is no folder at ' . $index . '.');
        }
        $prefix = $this->tablePrefix($environment);
        $database = $this->database($environment);
        if (!(new AdministratorRepository($database, $prefix))->tablesExist()) {
            throw new CommandFailed('The database has no user tables. Is this the database of the PhpGedView site?');
        }

        return implode("\n", (new UpgradeFromPgv(new LegacySiteRepository($database, $prefix), $index, characterSets: new CharacterSetConverter($database, $prefix)))->run($apply));
    }

    /**
     * @param list<string> $arguments
     * @param array<string, string> $environment
     */
    private function checkTree(array $arguments, array $environment): string
    {
        if (count($arguments) > 1 || ($arguments !== [] && preg_match('/^[1-9][0-9]*$/', $arguments[0]) !== 1)) {
            throw new InvalidArgumentException('check-tree takes the number of one tree, or nothing for every tree.');
        }
        $check = new TreeCheck($this->database($environment), $this->tablePrefix($environment));
        $trees = array_keys($check->trees());
        if ($trees === []) {
            throw new CommandFailed('The site has no trees.');
        }
        if ($arguments !== []) {
            if (!in_array((int) $arguments[0], $trees, true)) {
                throw new CommandFailed('There is no tree ' . $arguments[0] . '. The trees are ' . implode(', ', $trees) . '.');
            }
            $trees = [(int) $arguments[0]];
        }
        $problems = $check->find($trees);
        $looked = (count($trees) === 1 ? 'Tree ' : 'Trees ') . implode(', ', $trees);
        if ($problems === []) {
            return $looked . ': nothing found.';
        }
        $lines = [$looked . ': ' . count($problems) . (count($problems) === 1 ? ' problem.' : ' problems.')];
        foreach (TreeCheck::KINDS as $kind => $meaning) {
            $ofKind = array_values(array_filter($problems, static fn(TreeProblem $problem): bool => $problem->kind === $kind));
            if ($ofKind === []) {
                continue;
            }
            $lines[] = '';
            $lines[] = ucfirst($meaning) . ': ' . count($ofKind);
            foreach (array_slice($ofKind, 0, self::LISTED) as $problem) {
                $lines[] = '  ' . ($problem->tree === 0 ? '' : 'tree ' . $problem->tree . ' ') . $problem->record . ($problem->other === '' ? '' : ' -> ' . $problem->other);
            }
            if (count($ofKind) > self::LISTED) {
                $lines[] = '  and ' . (count($ofKind) - self::LISTED) . ' more';
            }
        }

        throw new ProblemsFound(implode("\n", $lines));
    }

    /**
     * @param list<string> $arguments
     * @param array<string, string> $environment
     */
    private function reimportRecord(array $arguments, array $environment): string
    {
        $apply = false;
        $from = null;
        $named = [];
        foreach ($arguments as $argument) {
            if ($argument === '--apply') {
                $apply = true;
            } elseif (str_starts_with($argument, '--from=') && strlen($argument) > 7) {
                $from = substr($argument, 7);
            } else {
                $named[] = $argument;
            }
        }
        if (count($named) !== 2 || preg_match('/^[1-9][0-9]*$/', $named[0]) !== 1 || preg_match('/^[A-Za-z0-9:_-]+$/', $named[1]) !== 1) {
            throw new InvalidArgumentException('reimport-record takes the number of a tree and the ID of one record, and may take --from=<file> and --apply.');
        }
        $tree = (int) $named[0];
        $id = $named[1];
        $database = $this->database($environment);
        $prefix = $this->tablePrefix($environment);
        $names = (new TreeCheck($database, $prefix))->trees();
        $trees = array_keys($names);
        if (!in_array($tree, $trees, true)) {
            throw new CommandFailed($trees === [] ? 'The site has no trees.' : 'There is no tree ' . $tree . '. The trees are ' . implode(', ', $trees) . '.');
        }
        $treeName = $names[$tree];

        $reimport = new RecordReimport($database, $prefix);
        if ($from === null) {
            $text = $reimport->stored($tree, $id) ?? throw new CommandFailed('Tree ' . $tree . ' has no text for record ' . $id . '. Name a GEDCOM file that has the record with --from=<file>.');
        } else {
            $contents = is_file($from) ? file_get_contents($from) : false;
            if ($contents === false) {
                throw new CommandFailed('The file named with --from cannot be read.');
            }
            if (!mb_check_encoding($contents, 'UTF-8')) {
                throw new CommandFailed('The file named with --from is not in UTF-8.');
            }
            $text = RecordReimport::inFile($contents, $id) ?? throw new CommandFailed('The file named with --from has no record ' . $id . '.');
        }

        try {
            $settings = (new TreeSettingsRepository($database, $prefix))->find($tree, ['USE_RIN' => false, 'MEDIA_ID_PREFIX' => 'M', 'WORD_WRAPPED_NOTES' => false])?->toArray() ?? [];
            $numberIsRin = $settings['USE_RIN'] ?? false;
            $mediaPrefix = $settings['MEDIA_ID_PREFIX'] ?? 'M';
            $oldestAge = ((new PrivacySettingsRepository($database, $prefix))->find($tree) ?? PrivacySettings::defaults())->maxAliveAge();
        } catch (UnreadableTreeSettings|UnreadableSettings $exception) {
            throw new CommandFailed($exception->getMessage(), 0, $exception);
        }
        try {
            // An ID for a picture written inside the record: none that a record waiting to be accepted has.
            $waiting = static function (string $id) use ($database, $prefix, $treeName): bool {
                $changes = (new PendingChangesRepository($database, $prefix))->load()[$id . '_' . $treeName] ?? [];
                $last = $changes === [] ? [] : $changes[count($changes) - 1];

                return (bool) ($last['undo'] ?? false);
            };
            $reading = new TextPictureReading(
                new NewMediaIds($database, $prefix, $tree, is_string($mediaPrefix) ? $mediaPrefix : 'M', null, $waiting),
                ($settings['WORD_WRAPPED_NOTES'] ?? false) === true,
            );
            $done = $reimport->run($tree, $id, $text, $apply, $numberIsRin === true, $oldestAge, (int) gmdate('Y', $this->now), $reading);
        } catch (CannotReimport $exception) {
            throw new CommandFailed($exception->getMessage(), 0, $exception);
        }

        $lines = ['Tree ' . $tree . ', record ' . $id . ' (' . $done['type'] . ')' . ($apply ? ': its rows were written again.' : ': nothing was changed. With --apply its rows would be:')];
        foreach ($done['after'] as $table => $rows) {
            $lines[] = '  ' . $table . ': ' . $rows . ($rows === $done['before'][$table] ? '' : ' (was ' . $done['before'][$table] . ')');
        }
        if ($done['made'] > 0) {
            $lines[] = '  media objects ' . ($apply ? 'made' : 'that would be made') . ' for pictures written inside it: ' . $done['made'];
        }
        if (!$apply) {
            return implode("\n", $lines);
        }

        return implode("\n", $lines) . $this->logged('The rows of record ' . $id . ' of tree ' . $tree . ' were written again on the command line (reimport-record)', $database, $prefix);
    }

    /**
     * @param array<string, string> $environment
     */
    private function database(array $environment): \PDO
    {
        try {
            return (new ConnectionFactory())->fromEnvironment($environment);
        } catch (InvalidArgumentException $exception) {
            throw new CommandFailed($exception->getMessage(), 0, $exception);
        }
    }

    /**
     * @param array<string, string> $environment
     */
    private function tablePrefix(array $environment): string
    {
        $prefix = $environment['DB_PREFIX'] ?? 'pgv_';
        if (preg_match('/^[A-Za-z0-9_]*$/', $prefix) !== 1) {
            throw new CommandFailed('A table prefix may hold only letters, digits and underscores. Check DB_PREFIX.');
        }

        return $prefix;
    }

    /**
     * @param resource $input
     */
    private function passwordFrom($input): string
    {
        $line = fgets($input);
        $password = $line === false ? '' : rtrim($line, "\r\n");
        $refusal = (new PasswordPolicy())->refusal($password);
        if ($refusal !== null) {
            throw new CommandFailed($refusal . ' It is read from standard input.');
        }

        return $password;
    }

    /**
     * @param list<string> $arguments
     */
    private function userNameFrom(array $arguments): string
    {
        if (count($arguments) !== 1 || str_starts_with($arguments[0], '--')) {
            throw new InvalidArgumentException('set-password takes one user name and nothing else.');
        }

        return $arguments[0];
    }

    /**
     * @param list<string> $arguments
     */
    private function administratorFrom(array $arguments): Administrator
    {
        $userName = null;
        $options = ['email' => null, 'first-name' => 'Site', 'last-name' => 'Administrator'];
        foreach ($arguments as $argument) {
            if (preg_match('/^--([a-z-]+)=(.*)$/s', $argument, $match) === 1) {
                if (!array_key_exists($match[1], $options)) {
                    throw new InvalidArgumentException('Unknown option --' . $match[1] . '.');
                }
                $options[$match[1]] = $match[2];
            } elseif (str_starts_with($argument, '--')) {
                throw new InvalidArgumentException('Options are written --name=value.');
            } elseif ($userName === null) {
                $userName = $argument;
            } else {
                throw new InvalidArgumentException('Only one user name can be given.');
            }
        }
        if ($userName === null) {
            throw new InvalidArgumentException('No user name given.');
        }
        if ($options['email'] === null) {
            throw new InvalidArgumentException('No mail address given (--email=<address>).');
        }

        return new Administrator($userName, $options['email'], $options['first-name'], $options['last-name']);
    }
}
