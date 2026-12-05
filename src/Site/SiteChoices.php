<?php

declare(strict_types=1);

namespace YooperGEDView\Site;

/**
 * What an administrator may choose for the whole site, on a page: whether members pick their own theme and
 * switch between trees, how long an idle session lasts, how often a new log file is started, how
 * messages are kept and addressed, whether administrators must use two-step sign-in, and whether signed-in
 * users are offered a button for reporting a problem. PhpGedView kept these in `config.php`, which its settings
 * page rewrote.
 *
 * Where the site runs (database, address, mail server) is not here: that comes from the environment
 * (SiteSettings).
 */
final readonly class SiteChoices
{
    public const int SHORTEST_SESSION = 300;

    public const int LONGEST_SESSION = 86400;

    public const int LONGEST_SENDER_NAME = 100;

    public const int LONGEST_REPORT_NAME = 40;

    public const int LONGEST_REPORT_PICTURE = 200;

    /** How often a new log file is started; "none" keeps no log files. */
    public const array LOG_RHYTHMS = ['none', 'daily', 'weekly', 'monthly', 'yearly'];

    /** The names the choices are stored under, with the values a site has until it chooses otherwise. */
    private const array DEFAULTS = [
        'ALLOW_USER_THEMES' => '1',
        'ALLOW_CHANGE_GEDCOM' => '1',
        'PGV_SESSION_TIME' => '7200',
        'LOGFILE_CREATE' => 'monthly',
        'PGV_STORE_MESSAGES' => '1',
        'PGV_SIMPLE_MAIL' => '1',
        'PGV_SMTP_FROM_NAME' => '',
        'REQUIRE_ADMIN_TWO_STEP' => '0',
        'PROBLEM_REPORTS' => '0',
        'PROBLEM_REPORT_NAME' => '',
        'PROBLEM_REPORT_PICTURE' => '',
    ];

    /** A picture among the site's own files: a path of plain names, with no way up or out of the site. */
    private const string PICTURE_PATTERN = '/^[A-Za-z0-9_-][A-Za-z0-9_.-]*(?:\/[A-Za-z0-9_-][A-Za-z0-9_.-]*)*\.(?:gif|jpe?g|png|webp)$/';

    private function __construct(
        public bool $membersChooseTheme,
        public bool $visitorsSwitchTree,
        public int $sessionSeconds,
        public string $logRhythm,
        public bool $messagesAreKept,
        public bool $mailShowsAddressOnly,
        public string $senderName,
        public bool $administratorsNeedTwoStep,
        public bool $problemsAreReported,
        public string $problemReportName,
        public string $problemReportPicture,
    ) {}

    public static function defaults(): self
    {
        return self::fromStored([]);
    }

    /**
     * @return list<string> the names the choices are stored under
     */
    public static function names(): array
    {
        return array_keys(self::DEFAULTS);
    }

    /**
     * @param array<string, string> $stored what the database holds; a choice not in it keeps its default,
     *                                      and names that are not choices are ignored
     *
     * @throws InvalidSiteChoices
     */
    public static function fromStored(array $stored): self
    {
        $values = self::DEFAULTS;
        foreach (self::DEFAULTS as $name => $default) {
            if (isset($stored[$name])) {
                $values[$name] = $stored[$name];
            }
        }
        $seconds = $values['PGV_SESSION_TIME'];
        if (preg_match('/^[0-9]{1,6}$/', $seconds) !== 1 || (int) $seconds < self::SHORTEST_SESSION || (int) $seconds > self::LONGEST_SESSION) {
            throw new InvalidSiteChoices('PGV_SESSION_TIME must be a number of seconds from ' . self::SHORTEST_SESSION . ' to ' . self::LONGEST_SESSION . '.');
        }
        if (!in_array($values['LOGFILE_CREATE'], self::LOG_RHYTHMS, true)) {
            throw new InvalidSiteChoices('LOGFILE_CREATE must be one of: ' . implode(', ', self::LOG_RHYTHMS) . '.');
        }
        $sender = $values['PGV_SMTP_FROM_NAME'];
        if (preg_match('/^[^\p{C}<>"]*$/u', $sender) !== 1 || mb_strlen($sender, 'UTF-8') > self::LONGEST_SENDER_NAME || trim($sender) !== $sender) {
            throw new InvalidSiteChoices(
                'PGV_SMTP_FROM_NAME must be a name of at most ' . self::LONGEST_SENDER_NAME . ' characters on one line, without <, > or ", and without spaces around it.',
            );
        }
        $reportName = $values['PROBLEM_REPORT_NAME'];
        if (preg_match('/^[^\p{C}<>"]*$/u', $reportName) !== 1 || mb_strlen($reportName, 'UTF-8') > self::LONGEST_REPORT_NAME || trim($reportName) !== $reportName) {
            throw new InvalidSiteChoices(
                'PROBLEM_REPORT_NAME must be a name of at most ' . self::LONGEST_REPORT_NAME . ' characters on one line, without <, > or ", and without spaces around it.',
            );
        }
        $reportPicture = $values['PROBLEM_REPORT_PICTURE'];
        if ($reportPicture !== '' && (strlen($reportPicture) > self::LONGEST_REPORT_PICTURE || preg_match(self::PICTURE_PATTERN, $reportPicture) !== 1)) {
            throw new InvalidSiteChoices(
                'PROBLEM_REPORT_PICTURE must be empty, or the path of a picture (gif, jpg, png or webp) among the site\'s files, such as images/helper.jpg.',
            );
        }

        return new self(
            self::yesOrNo('ALLOW_USER_THEMES', $values['ALLOW_USER_THEMES']),
            self::yesOrNo('ALLOW_CHANGE_GEDCOM', $values['ALLOW_CHANGE_GEDCOM']),
            (int) $seconds,
            $values['LOGFILE_CREATE'],
            self::yesOrNo('PGV_STORE_MESSAGES', $values['PGV_STORE_MESSAGES']),
            self::yesOrNo('PGV_SIMPLE_MAIL', $values['PGV_SIMPLE_MAIL']),
            $sender,
            self::yesOrNo('REQUIRE_ADMIN_TWO_STEP', $values['REQUIRE_ADMIN_TWO_STEP']),
            self::yesOrNo('PROBLEM_REPORTS', $values['PROBLEM_REPORTS']),
            $reportName,
            $reportPicture,
        );
    }

    /**
     * What is kept in the database: one short text for each choice.
     *
     * @return array<string, string>
     */
    public function toStored(): array
    {
        return [
            'ALLOW_USER_THEMES' => $this->membersChooseTheme ? '1' : '0',
            'ALLOW_CHANGE_GEDCOM' => $this->visitorsSwitchTree ? '1' : '0',
            'PGV_SESSION_TIME' => (string) $this->sessionSeconds,
            'LOGFILE_CREATE' => $this->logRhythm,
            'PGV_STORE_MESSAGES' => $this->messagesAreKept ? '1' : '0',
            'PGV_SIMPLE_MAIL' => $this->mailShowsAddressOnly ? '1' : '0',
            'PGV_SMTP_FROM_NAME' => $this->senderName,
            'REQUIRE_ADMIN_TWO_STEP' => $this->administratorsNeedTwoStep ? '1' : '0',
            'PROBLEM_REPORTS' => $this->problemsAreReported ? '1' : '0',
            'PROBLEM_REPORT_NAME' => $this->problemReportName,
            'PROBLEM_REPORT_PICTURE' => $this->problemReportPicture,
        ];
    }

    /**
     * The variables the inherited pages read, under the names they have always had.
     *
     * @return array<string, bool|int|string>
     */
    public function variables(): array
    {
        return [
            'ALLOW_USER_THEMES' => $this->membersChooseTheme,
            'ALLOW_CHANGE_GEDCOM' => $this->visitorsSwitchTree,
            'PGV_SESSION_TIME' => $this->sessionSeconds,
            'LOGFILE_CREATE' => $this->logRhythm,
            'PGV_STORE_MESSAGES' => $this->messagesAreKept,
            'PGV_SIMPLE_MAIL' => $this->mailShowsAddressOnly,
            'PGV_SMTP_FROM_NAME' => $this->senderName,
            'REQUIRE_ADMIN_TWO_STEP' => $this->administratorsNeedTwoStep,
            'PROBLEM_REPORTS' => $this->problemsAreReported,
            'PROBLEM_REPORT_NAME' => $this->problemReportName,
            'PROBLEM_REPORT_PICTURE' => $this->problemReportPicture,
        ];
    }

    private static function yesOrNo(string $name, string $value): bool
    {
        if ($value !== '0' && $value !== '1') {
            throw new InvalidSiteChoices($name . ' must be 1 (yes) or 0 (no).');
        }

        return $value === '1';
    }
}
