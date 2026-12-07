<?php

declare(strict_types=1);

namespace YooperGEDView\Privacy;

/**
 * Whether one viewer may be shown a fact of a record, and whether a fact is kept from them, or from being
 * changed by them, by a restriction written in the fact itself.
 *
 * The rules are PhpGedView 4.3.0's. A fact is shown if no rule of the tree for that kind of fact hides it,
 * and the record it is in is shown; a name also where only the name of the person is. A level is compared
 * with the viewer's: the lower the viewer's, the more that viewer is shown.
 *
 * A restriction is the fact's "2 RESN" line. "confidential" is for administrators of the tree alone;
 * "privacy" is for them and for the person the record is of, or the two parents of the family it is of;
 * "locked" can be read by anyone the fact is shown to, and changed by the same few as "privacy".
 */
final readonly class FactPrivacy
{
    private const string ID = '[A-Za-z0-9:_-]+';

    public function __construct(
        private PrivacySettings $settings,
        private Viewer $viewer,
        private RecordPrivacy $records,
        private Tree $tree,
    ) {}

    /**
     * Whether a kind of fact may be shown at all in a record.
     *
     * @param string $fact the kind of fact: its GEDCOM tag
     * @param string $id   the record's ID
     * @param string $type the kind of record, as RecordPrivacy takes it
     */
    public function showsFact(string $fact, string $id, string $type = 'INDI'): bool
    {
        if ($this->hiddenByRule($fact, $id, 'show')) {
            return false;
        }
        if ($fact === 'SOUR' && $this->settings->levelOf('SHOW_SOURCES') < $this->viewer->accessLevel) {
            return false;
        }

        return $this->records->showsDetails($id, $type) || ($fact === 'NAME' && $this->records->showsName($id));
    }

    /**
     * Whether what a kind of fact says may be shown, and not only that there is one. The record is asked
     * about as a person whatever it is, as PhpGedView does: for a family that was not asked about before,
     * that is a person nobody knows, who is taken to be alive.
     */
    public function showsFactDetails(string $fact, string $id): bool
    {
        return !$this->hiddenByRule($fact, $id, 'details') && $this->showsFact($fact, $id);
    }

    /**
     * Whether a restriction written in a fact keeps it from the viewer.
     *
     * @param string $id   the ID of the record the fact is in
     * @param string $fact the fact, as GEDCOM
     */
    public function keptFromViewing(string $id, string $fact): bool
    {
        return match ($this->restriction($fact)) {
            'confidential' => true,
            'privacy' => !$this->isTheirs($id),
            default => false,
        };
    }

    /** Whether a restriction written in a fact keeps the viewer from changing it. */
    public function keptFromChanging(string $id, string $fact): bool
    {
        return match ($this->restriction($fact)) {
            'privacy', 'locked' => !$this->isTheirs($id),
            default => false,
        };
    }

    private function hiddenByRule(string $fact, string $id, string $part): bool
    {
        $level = $this->viewer->accessLevel;
        $everywhere = $this->settings->ruleForFact($fact, $part);
        $here = $this->settings->ruleForFactOf($id, $fact, $part);

        return ($everywhere !== null && $level > $everywhere) || ($here !== null && $level > $here);
    }

    /** What the first restriction in a fact says, in small letters; nothing for an administrator of the tree. */
    private function restriction(string $fact): string
    {
        if ($this->viewer->treeAdministrator || preg_match('/2 RESN (.*)/', $fact, $match) !== 1) {
            return '';
        }

        return strtolower(trim($match[1]));
    }

    /** Whether a record is the viewer's own, or a family the viewer is a parent of. A viewer who is nobody in the tree has neither. */
    private function isTheirs(string $id): bool
    {
        $own = $this->viewer->ownRecord;
        if ($own === '' || $own === '0') {
            return false;
        }
        if ($own === $id) {
            return true;
        }
        if ($this->tree->kindOf($id) !== 'FAM') {
            return false;
        }
        $family = $this->tree->family($id);
        foreach (['HUSB', 'WIFE'] as $parent) {
            if (preg_match('/1 ' . $parent . ' @(' . self::ID . ')@/', $family, $match) === 1 && $match[1] === $own) {
                return true;
            }
        }

        return false;
    }
}
