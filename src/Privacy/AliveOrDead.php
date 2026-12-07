<?php

declare(strict_types=1);

namespace YooperGEDView\Privacy;

/**
 * Whether a person is taken for dead. Most of what the privacy rules decide starts here: the dead are shown
 * to more people than the living.
 *
 * The rule is PhpGedView 4.3.0's, line for line, and what it decides is held to that release by
 * tests/fixtures/privacy.txt. It asks, in this order, and the first that answers decides:
 *
 * 1. a death, burial or cremation that is only said to have happened ("Y") or has a place: dead;
 * 2. the first death, burial or cremation with a date that can be read: dead if that year has come;
 * 3. any date in the person's record that is the oldest age ago or more: dead;
 * 4. a date of a parent that is the oldest age and 40 years ago or more: dead;
 * 5. a marriage of the person the oldest age less 10 years ago or more: dead;
 * 6. a date of a spouse the oldest age and 40 years ago or more: dead;
 * 7. a date of a child the oldest age less 15 years ago or more: dead;
 * 8. a date of a grandchild the oldest age less 30 years ago or more: dead;
 *
 * and otherwise alive. It knows nothing of where records are kept or how a date is read: it is handed ways
 * to ask.
 */
final readonly class AliveOrDead
{
    private const string DEATH = 'DEAT|BURI|CREM';

    private const string MARRIAGE = 'MARR|MARB';

    private const string ID = '[A-Za-z0-9:_-]+';

    /**
     * @param \Closure(string): string                             $person    a person's record by ID; empty if there is none
     * @param \Closure(string): string                             $family    a family's record by ID; empty if there is none
     * @param \Closure(string): (array{HUSB: string, WIFE: string}|null) $parentsOf the IDs of a family's parents by the family's ID, each empty if not known; null if there is no such family
     * @param \Closure(string): (int|null)                         $yearOf    the year of a date as GEDCOM writes it; null if it cannot be read
     */
    public function __construct(
        private \Closure $person,
        private \Closure $family,
        private \Closure $parentsOf,
        private \Closure $yearOf,
    ) {}

    /**
     * @param string $record             the person's record
     * @param string $id                 the person's ID
     * @param int    $year               the year it is
     * @param int    $oldestAge          the age nobody is taken to live beyond
     * @param bool   $undatedDeathCounts whether rule 1 is asked; it is not when the year is set by the caller
     * @param bool   $ownRecordOnly      whether to stop after rule 3, as an import must: the relatives may not be there yet
     * @param bool   $askRelatives       whether rules 4 to 8 are asked at all: a setting of the tree
     *
     * @return bool|null null when only the person's own record was to be asked and it does not say
     */
    public function isDead(string $record, string $id, int $year, int $oldestAge, bool $undatedDeathCounts, bool $ownRecordOnly, bool $askRelatives): ?bool
    {
        if ($undatedDeathCounts && preg_match('/\n1 (?:' . self::DEATH . ')(?: Y|(?:\n[2-9].+)*\n2 PLAC )/', $record) === 1) {
            return true;
        }

        foreach ($this->years($record, '/\n1 (?:' . self::DEATH . ')(?:\n[2-9].+)*\n2 DATE (.+)/') as $death) {
            return $death <= $year;
        }

        if ($this->hasDateFrom($record, $year - $oldestAge)) {
            return true;
        }

        if ($ownRecordOnly) {
            return null;
        }

        return $askRelatives && $this->relativesSayDead($record, $id, $year, $oldestAge);
    }

    private function relativesSayDead(string $record, string $id, int $year, int $oldestAge): bool
    {
        // Parents, by birth and by adoption: taken to be no more than 40 years older than their children.
        foreach ($this->ids($record, '/\n1 FAMC @(' . self::ID . ')@/') as $childOf) {
            $parents = ($this->parentsOf)($childOf);
            foreach ($parents ?? [] as $parent) {
                if ($parent !== '' && $this->hasDateFrom(($this->person)($parent), $year - $oldestAge - 40)) {
                    return true;
                }
            }
        }

        foreach ($this->ids($record, '/\n1 FAMS @(' . self::ID . ')@/') as $spouseIn) {
            $family = ($this->family)($spouseIn);

            // A marriage: taken to be after the age of 10. It is looked for in the person's own record, as
            // PhpGedView does, though GEDCOM keeps a marriage in the family's.
            foreach ($this->years($record, '/\n1 (?:' . self::MARRIAGE . ')(?:\n[2-9].+)*\n2 DATE (.+)/') as $married) {
                if ($year - $married >= $oldestAge - 10) {
                    return true;
                }
            }

            // The spouse: taken to be no more than 40 years older.
            if ($family !== '') {
                $husband = $this->firstId($family, '/1 HUSB @(' . self::ID . ')@/');
                $spouse = $husband !== $id ? $husband : $this->firstId($family, '/1 WIFE @(' . self::ID . ')@/');
                if ($spouse !== '' && $this->hasDateFrom(($this->person)($spouse), $year - $oldestAge - 40)) {
                    return true;
                }
            }

            foreach ($this->ids($family, '/\n1 CHIL @(' . self::ID . ')@/') as $child) {
                // Children: taken to be born after the age of 15.
                $childRecord = ($this->person)($child);
                if ($this->hasDateFrom($childRecord, $year - $oldestAge + 15)) {
                    return true;
                }
                // Grandchildren: after the age of 30.
                foreach ($this->ids($childRecord, '/\n1 FAMS @(' . self::ID . ')@/') as $childSpouseIn) {
                    foreach ($this->ids(($this->family)($childSpouseIn), '/\n1 CHIL @(' . self::ID . ')@/') as $grandchild) {
                        if ($this->hasDateFrom(($this->person)($grandchild), $year - $oldestAge + 30)) {
                            return true;
                        }
                    }
                }
            }
        }

        return false;
    }

    /** Whether a record has a date that can be read, of any event, in that year or before it. */
    private function hasDateFrom(string $record, int $yearOrBefore): bool
    {
        foreach ($this->years($record, '/\n2 DATE (.+)/') as $year) {
            if ($year <= $yearOrBefore) {
                return true;
            }
        }

        return false;
    }

    /**
     * The years of the dates a pattern finds, in the record's order, leaving out those that cannot be read.
     *
     * @return iterable<int>
     */
    private function years(string $record, string $pattern): iterable
    {
        foreach ($this->ids($record, $pattern) as $date) {
            $year = ($this->yearOf)($date);
            if ($year !== null) {
                yield $year;
            }
        }
    }

    /**
     * What a pattern's first group finds in a record, every time.
     *
     * @return list<string>
     */
    private function ids(string $record, string $pattern): array
    {
        preg_match_all($pattern, $record, $matches);

        return $matches[1];
    }

    private function firstId(string $record, string $pattern): string
    {
        return preg_match($pattern, $record, $match) === 1 ? $match[1] : '';
    }
}
