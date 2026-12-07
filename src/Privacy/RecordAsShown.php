<?php

declare(strict_types=1);

namespace YooperGEDView\Privacy;

/**
 * Turns a record into what one viewer is given of it: GEDCOM in, GEDCOM out.
 *
 * The rules are PhpGedView 4.3.0's. A record that is shown keeps every fact the viewer is shown, by the
 * tree's rules for kinds of fact and by restrictions written in the facts. A record that is not shown is
 * cut down to what leads on from it:
 *
 * - a person: the names, where the name may be shown, or else the word for "private"; the families the
 *   person belongs to, each only if it is shown or the tree shows how private people are related; the sex;
 * - a family: its parents and children, each only if shown, or all where the tree shows how private people
 *   are related;
 * - a source, a media item and any other: nothing but a line that says it is private.
 */
final readonly class RecordAsShown
{
    private const string ID = '[A-Za-z0-9:_-]+';

    private const string TAG = '[_A-Z][_A-Z0-9]*';

    /**
     * @param \Closure(string): bool                                                $knownFact whether a word is a kind of fact the program knows, for a fact or event that names its kind in a TYPE line
     * @param array{private: string, person: string, family: string, media: string} $words     what to say in place of a name or title, and of a person, a family and a media item
     */
    public function __construct(
        private PrivacySettings $settings,
        private RecordPrivacy $records,
        private FactPrivacy $facts,
        private \Closure $knownFact,
        private array $words,
    ) {}

    public function of(string $record): ShownRecord
    {
        if (preg_match('/^0 @(' . self::ID . ')@ (' . self::TAG . ')(.*)/', $record, $match) !== 1) {
            // Not a record: nothing to hold back.
            return new ShownRecord($record);
        }
        [, $id, $type, $rest] = $match;

        if (!$this->records->showsDetails($id, $type)) {
            return new ShownRecord($this->cutDown($record, $id, $type), $id);
        }
        if (!$this->mayHoldPrivateFacts($record, $id)) {
            return new ShownRecord($record, $id);
        }

        $shown = '0 @' . $id . '@ ' . $type . $rest;
        $heldBack = '';
        preg_match_all('/\n1 (' . self::TAG . ').*(?:\n[2-9].*)*/', $record, $facts, PREG_SET_ORDER);
        foreach ($facts as [$fact, $tag]) {
            // A fact or event of a kind the program knows by name is that kind of fact.
            if (($tag === 'FACT' || $tag === 'EVEN') && preg_match('/\n2 TYPE (\w+)/', $fact, $named) === 1 && ($this->knownFact)($named[1])) {
                $tag = $named[1];
            }
            if (!$this->facts->keptFromViewing($id, $fact) && $this->facts->showsFact($tag, $id) && $this->facts->showsFactDetails($tag, $id)) {
                $shown .= $fact;
            } else {
                $heldBack .= $fact;
            }
        }

        return new ShownRecord($shown, $id, $heldBack);
    }

    /** Whether anything says a fact of this record could be private; most records are handed on as they are. */
    private function mayHoldPrivateFacts(string $record, string $id): bool
    {
        $kinds = implode('|', $this->settings->factsWithRules());

        return str_contains($record, "\n2 RESN")
            || $this->settings->hasFactRulesFor($id)
            || preg_match('/\n1 (?:' . $kinds . ')/', $record) === 1
            || preg_match('/\n2 TYPE (?:' . $kinds . ')/', $record) === 1;
    }

    private function cutDown(string $record, string $id, string $type): string
    {
        $relationships = $this->settings->isOn('SHOW_PRIVATE_RELATIONSHIPS');

        switch ($type) {
            case 'INDI':
                $shown = '0 @' . $id . '@ INDI';
                if ($this->records->showsName($id)) {
                    // Every name, with what belongs to it.
                    preg_match_all('/\n1 (?:NAME|_HNM).*(?:\n[2-9].*)*/', $record, $names);
                    $shown .= implode('', $names[0]);
                } else {
                    $shown .= "\n1 NAME " . $this->words['private'];
                }
                // The line that names a family, and nothing under it.
                preg_match_all('/\n1 FAM[CS] @(' . self::ID . ')@/', $record, $families, PREG_SET_ORDER);
                foreach ($families as [$line, $family]) {
                    if ($relationships || $this->records->showsDetails($family, 'FAM')) {
                        $shown .= $line;
                    }
                }
                if (preg_match('/\n1 SEX [MFU]/', $record, $sex) === 1) {
                    $shown .= $sex[0];
                }

                return $shown . "\n1 NOTE " . $this->words['person'];
            case 'FAM':
                $shown = '0 @' . $id . '@ FAM';
                // The line that names a parent or a child, and nothing under it.
                preg_match_all('/\n1 (?:CHIL|HUSB|WIFE) @(' . self::ID . ')@/', $record, $people, PREG_SET_ORDER);
                foreach ($people as [$line, $person]) {
                    if ($relationships || $this->records->showsDetails($person, 'INDI')) {
                        $shown .= $line;
                    }
                }

                return $shown . "\n1 NOTE " . $this->words['family'];
            case 'SOUR':
                return '0 @' . $id . "@ SOUR\n1 TITL " . $this->words['private'];
            case 'OBJE':
                return '0 @' . $id . "@ OBJE\n1 NOTE " . $this->words['media'];
            default:
                return '0 @' . $id . '@ ' . $type . "\n1 NOTE " . $this->words['private'];
        }
    }
}
