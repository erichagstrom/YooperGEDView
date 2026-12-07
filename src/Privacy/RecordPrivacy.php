<?php

declare(strict_types=1);

namespace YooperGEDView\Privacy;

/**
 * Whether one viewer may be shown a record of one tree, and whether the name of a person who is kept
 * private may still be shown.
 *
 * The rules are PhpGedView 4.3.0's, in its order, and what they decide is held to that release by
 * tests/fixtures/privacy.txt. For the details of a record the first of these that answers decides:
 *
 * 1. the tree does not hide the living at all: shown;
 * 2. for a user who is signed in: the tree's rule for that user and every record, the rule for that user and
 *    this record, the rule for this record; then an administrator of the tree is shown it; then a restriction
 *    written in the record ("confidential", or "privacy" unless it is the user's own) hides it;
 * 3. for a member of the tree asking about a person: the dead by the level for the dead, the living by the
 *    level for the names of the living, or, where members are shown only relatives, the living if related;
 * 4. the tree's rule for this record;
 * 5. a restriction written in the record: "none" shows it, any other hides it;
 * 6. by the kind of record: a person by being dead or alive, a family by both its parents, a source by the
 *    level for sources and by its repository, a media item and a shared note by every record they hang on.
 *
 * A level is compared with the viewer's: the lower the viewer's, the more that viewer is shown.
 *
 * An answer is remembered by the record's ID, so one of these is for one viewer, one tree and one set of
 * settings.
 */
final class RecordPrivacy
{
    /** @var array<string, bool> */
    private array $answers = [];

    private int $decided = 0;

    /**
     * @param PrivacySettings $settings   the tree's settings
     * @param bool            $hideLiving whether the tree hides the living at all
     * @param Viewer          $viewer     who is asking
     * @param Tree            $tree       where the records are
     * @param int             $year       the year it is
     */
    public function __construct(
        private readonly PrivacySettings $settings,
        private readonly bool $hideLiving,
        private readonly Viewer $viewer,
        private readonly Tree $tree,
        private readonly int $year,
    ) {}

    /** Whether this was made for these settings, so that what it remembers still holds. */
    public function isFor(PrivacySettings $settings, bool $hideLiving): bool
    {
        return $this->settings === $settings && $this->hideLiving === $hideLiving;
    }

    /** How many answers were worked out, not remembered: a page says so in its footer. */
    public function decided(): int
    {
        return $this->decided;
    }

    /**
     * Whether the details of a record may be shown.
     *
     * @param string $id      the record's ID
     * @param string $type    the kind of record: INDI, FAM, SOUR, REPO, OBJE, NOTE or any other
     * @param bool   $forSitemap whether a sitemap asks, which must not keep who is dead with the person
     */
    public function showsDetails(string $id, string $type = 'INDI', bool $forSitemap = false): bool
    {
        if (!$this->hideLiving || self::blank($id)) {
            return true;
        }
        // By the ID alone, as PhpGedView does: what a record was first asked as decides.
        if (!isset($this->answers[$id])) {
            ++$this->decided;
            $this->answers[$id] = $this->decide($id, $type, $forSitemap);
        }

        return $this->answers[$id];
    }

    /**
     * Whether the name of a person may be shown. Where it may not, the person is a dead end: nothing that
     * leads on from there is shown either.
     */
    public function showsName(string $id): bool
    {
        if ($this->showsDetails($id)) {
            return true;
        }
        $level = $this->viewer->accessLevel;
        if (!self::blank($this->viewer->name)) {
            $rule = $this->settings->ruleForUser($this->viewer->name, 'all') ?? $this->settings->ruleForUser($this->viewer->name, $id);
            if ($rule !== null) {
                return $rule >= $level;
            }
        }
        $rule = $this->settings->ruleForRecord($id);
        if ($rule !== null) {
            return $rule >= $level;
        }

        return $this->settings->levelOf('SHOW_LIVING_NAMES') >= $level;
    }

    private function decide(string $id, string $type, bool $forSitemap): bool
    {
        $level = $this->viewer->accessLevel;
        $signedIn = !self::blank($this->viewer->name);

        if ($signedIn) {
            $answer = $this->forUser($id, $type);
            if ($answer !== null) {
                return $answer;
            }
        }

        $rule = $this->settings->ruleForRecord($id);
        if ($rule !== null) {
            return $rule >= $level;
        }

        if ($this->settings->isOn('PRIVACY_BY_RESN')) {
            $restriction = self::value($this->tree->record($id), 'RESN');
            if ($restriction === 'none') {
                return true;
            }
            if (!self::blank($restriction)) {
                return false;
            }
        }

        return match ($type) {
            'INDI' => $this->person($id, $signedIn, $forSitemap),
            'FAM' => $this->family($id),
            'SOUR' => $this->source($id),
            'REPO' => $this->settings->levelOf('SHOW_SOURCES') >= $level,
            'OBJE' => $this->media($id),
            'NOTE' => $this->note($id),
            default => true,
        };
    }

    /** What is asked only for a user who is signed in; null where none of it answers. */
    private function forUser(string $id, string $type): ?bool
    {
        $level = $this->viewer->accessLevel;
        $name = $this->viewer->name;

        $rule = $this->settings->ruleForUser($name, 'all') ?? $this->settings->ruleForUser($name, $id) ?? $this->settings->ruleForRecord($id);
        if ($rule !== null) {
            return $rule >= $level;
        }
        if ($this->viewer->treeAdministrator) {
            return true;
        }

        if ($this->settings->isOn('PRIVACY_BY_RESN')) {
            $restriction = self::value($this->tree->record($id), 'RESN');
            if ($restriction === 'confidential' || ($restriction === 'privacy' && $this->viewer->ownRecord !== $id)) {
                return false;
            }
        }

        if (!$this->viewer->mayAccess || $type !== 'INDI') {
            return null;
        }

        $dead = $this->tree->isDead($this->tree->person($id), true);
        $deadLevel = $this->settings->levelOf('SHOW_DEAD_PEOPLE');
        if (!$this->settings->isOn('USE_RELATIONSHIP_PRIVACY') && $this->tree->relationChoice('relationship_privacy') !== 'Y') {
            return ($dead ? $deadLevel : $this->settings->levelOf('SHOW_LIVING_NAMES')) >= $level;
        }

        // Members are shown only their relatives among the living.
        if ($dead) {
            if ($deadLevel < $level) {
                return false;
            }

            return !$this->settings->isOn('PRIVACY_BY_YEAR') || $deadLevel !== $level || $this->longAgo($id);
        }
        $own = $this->viewer->ownRecord;
        if (self::blank($own)) {
            return false;
        }
        if ($own === $id) {
            return true;
        }
        $steps = (int) $this->tree->relationChoice('max_relation_path');

        return $this->tree->related($own, $id, $this->settings->isOn('CHECK_MARRIAGE_RELATIONS'), $steps > 0 ? $steps : $this->settings->maxRelationPath());
    }

    private function person(string $id, bool $signedIn, bool $forSitemap): bool
    {
        $level = $this->viewer->accessLevel;
        if ($this->settings->isOn('PRIVACY_BY_YEAR') && !$this->longAgo($id)) {
            return false;
        }
        if ($this->tree->isDead($this->tree->person($id), !$forSitemap)) {
            return $this->settings->levelOf('SHOW_DEAD_PEOPLE') >= $level;
        }

        // The living are for nobody who has not signed in, and then for a level above the one for their names:
        // PhpGedView compares with "more than" here, and with "at least" everywhere else.
        return $signedIn && $this->settings->levelOf('SHOW_LIVING_NAMES') > $level;
    }

    /** A family is shown if both its parents are. */
    private function family(string $id): bool
    {
        $parents = $this->tree->parents($id);

        return $parents === null || ($this->showsDetails($parents['HUSB']) && $this->showsDetails($parents['WIFE']));
    }

    /** A source is shown by the level for sources, and then only if its repository is. */
    private function source(string $id): bool
    {
        if ($this->settings->levelOf('SHOW_SOURCES') < $this->viewer->accessLevel) {
            return false;
        }
        $repository = self::value($this->tree->source($id), 'REPO');
        if (preg_match('/@(.*)@/', $repository, $match) === 1) {
            $repository = $match[1];
        }

        return $this->showsDetails($repository, 'REPO');
    }

    /** A media item is shown if every record it is attached to is. */
    private function media(string $id): bool
    {
        foreach ($this->tree->recordsWithMedia($id) as $record => $type) {
            if (!$this->showsDetails((string) $record, $type)) {
                return false;
            }
        }

        return true;
    }

    /** A shared note is shown if every record that points to it is, each asked about as a person. */
    private function note(string $id): bool
    {
        foreach ($this->tree->recordsWithNote($id) as $record) {
            if (!$this->showsDetails($record)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether a person's death, marriage and birth are all long enough ago, for a tree that keeps the
     * recently dead private: a death more than the oldest age less 25 years ago, a marriage more than the
     * oldest age less 15, a birth more than the oldest age. An event without a year does not count.
     *
     * The marriage is looked for in the person's own record, and only for a person who is a spouse in some
     * family, as PhpGedView does, though GEDCOM keeps a marriage in the family's record.
     */
    private function longAgo(string $id): bool
    {
        $record = $this->tree->person($id);
        $oldest = $this->settings->maxAliveAge();

        $death = self::yearOf($record, 'DEAT');
        if ($death !== null && $this->year - $death <= $oldest - 25) {
            return false;
        }
        if (preg_match('/\n1 FAMS @[A-Za-z0-9:_-]+@/', $record) === 1) {
            $marriage = self::yearOf($record, 'MARR');
            if ($marriage !== null && $this->year - $marriage <= $oldest - 15) {
                return false;
            }
        }
        $birth = self::yearOf($record, 'BIRT');

        return $birth === null || $this->year - $birth > $oldest;
    }

    /** The year of the first event of a kind in a record: the last four digits in a row of its date. */
    private static function yearOf(string $record, string $event): ?int
    {
        $record = "\n" . $record . "\n";
        if (preg_match('/[\r\n]1 ' . $event . '\s/', $record, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }
        $from = $match[0][1];
        $to = strpos($record, "\n1", $from + 1);
        $lines = $to === false ? substr($record, $from) : substr($record, $from, $to - $from);

        return preg_match('/2 DATE .*(\d\d\d\d).*/', $lines, $match) === 1 ? (int) $match[1] : null;
    }

    /** What the first line of a kind at the first level of a record says; empty if there is none. */
    private static function value(string $record, string $tag): string
    {
        return preg_match('/[\r\n]1 ' . $tag . '(?=\s)(.*)/', "\n" . $record . "\n", $match) === 1 ? trim($match[1]) : '';
    }

    /** Empty as PhpGedView takes it: nothing, or the text "0". */
    private static function blank(string $text): bool
    {
        return $text === '' || $text === '0';
    }
}
