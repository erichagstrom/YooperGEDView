<?php

declare(strict_types=1);

namespace YooperGEDView\Checks;

use InvalidArgumentException;
use PDO;

/**
 * Looks through one tree for what is most likely a mistake: dates in an impossible order, parents too young or
 * too old, a person entered twice, and what is missing. It reads what the program already keeps about every
 * record (dates as day numbers, links between people and families) and changes nothing.
 *
 * Nothing leaves the site, and nothing here decides: each finding is for an editor to look at.
 */
final readonly class ConsistencyChecks
{
    /** Every check, in the order findings are given. */
    public const array CHECKS = [
        'died_before_birth',
        'age_over_110',
        'no_death_over_120',
        'future_event',
        'mother_too_young',
        'mother_too_old',
        'father_too_young',
        'father_too_old',
        'born_after_mother_died',
        'born_after_father_died',
        'married_too_young',
        'married_after_death',
        'husband_female',
        'wife_male',
        'possible_duplicate',
        'no_birth_date',
        'no_sex',
        'no_family',
        'empty_family',
    ];

    private const float YEAR = 365.25;
    private const int OLDEST_AGE = 110;
    private const int SURELY_DEAD_AFTER = 120;
    private const int YOUNGEST_PARENT = 13;
    private const int OLDEST_MOTHER = 55;
    private const int OLDEST_FATHER = 80;
    private const int YOUNGEST_SPOUSE = 13;
    /** A child can be born this many days after the father died. */
    private const int AFTER_FATHER = 365;

    private string $prefix;

    /**
     * @param string $tablePrefix the site's table prefix, from its settings; never from a request
     */
    public function __construct(private PDO $database, string $tablePrefix)
    {
        if (preg_match('/^[A-Za-z0-9_]*$/', $tablePrefix) !== 1) {
            throw new InvalidArgumentException('A table prefix may hold only letters, digits and underscores.');
        }
        $this->prefix = $tablePrefix;
    }

    /**
     * @param int $today today as a Julian day number, which is how the program keeps dates
     *
     * @return list<Finding> in the order of CHECKS, and within a check by record
     */
    public function find(int $treeId, int $today): array
    {
        $dates = $this->prefix . 'dates';
        $born = $this->numbers("SELECT d_gid, MIN(d_julianday1) FROM {$dates} WHERE d_file = ? AND d_fact = 'BIRT' AND d_julianday1 > 0 GROUP BY d_gid", [$treeId]);
        $diedLatest = $this->numbers("SELECT d_gid, MAX(d_julianday2) FROM {$dates} WHERE d_file = ? AND d_fact = 'DEAT' AND d_julianday2 > 0 GROUP BY d_gid", [$treeId]);
        $diedEarliest = $this->numbers("SELECT d_gid, MIN(d_julianday1) FROM {$dates} WHERE d_file = ? AND d_fact = 'DEAT' AND d_julianday1 > 0 GROUP BY d_gid", [$treeId]);
        $married = $this->numbers("SELECT d_gid, MIN(d_julianday1) FROM {$dates} WHERE d_file = ? AND d_fact = 'MARR' AND d_julianday1 > 0 GROUP BY d_gid", [$treeId]);
        $birthYear = $this->numbers("SELECT d_gid, MIN(d_year) FROM {$dates} WHERE d_file = ? AND d_fact = 'BIRT' AND d_year <> 0 GROUP BY d_gid", [$treeId]);
        $deathDated = $this->numbers("SELECT d_gid, 1 FROM {$dates} WHERE d_file = ? AND d_fact IN ('DEAT', 'BURI', 'CREM') GROUP BY d_gid", [$treeId]);
        $birthDated = $this->numbers("SELECT d_gid, 1 FROM {$dates} WHERE d_file = ? AND d_fact IN ('BIRT', 'CHR', 'BAPM') AND d_julianday1 > 0 GROUP BY d_gid", [$treeId]);
        $inAFamily = $this->numbers("SELECT l_from, 1 FROM {$this->prefix}link WHERE l_file = ? AND l_type IN ('FAMC', 'FAMS') GROUP BY l_from", [$treeId]);
        $people = $this->rows(
            "SELECT i_id, i_sex, CASE WHEN i_gedcom LIKE ? OR i_gedcom LIKE ? THEN 1 ELSE 0 END FROM {$this->prefix}individuals WHERE i_file = ?",
            ["%\n1 DEAT%", "%\n1 BURI%", $treeId],
        );
        $families = $this->rows("SELECT f_id, f_husb, f_wife, f_chil FROM {$this->prefix}families WHERE f_file = ?", [$treeId]);
        $children = $this->rows("SELECT l_from, l_to FROM {$this->prefix}link WHERE l_file = ? AND l_type = 'FAMC'", [$treeId]);
        $future = $this->rows("SELECT d_gid, d_fact FROM {$dates} WHERE d_file = ? AND d_julianday1 > ?", [$treeId, $today]);
        $names = $this->rows("SELECT n_id, n_sort FROM {$this->prefix}name WHERE n_file = ? AND n_type = 'NAME' AND n_num = 0", [$treeId]);

        $found = array_fill_keys(self::CHECKS, []);
        $sex = [];
        foreach ($people as [$id, $personSex, $deathRecorded]) {
            $sex[$id] = $personSex;
            if (isset($born[$id], $diedLatest[$id]) && $diedLatest[$id] < $born[$id]) {
                $found['died_before_birth'][] = new Finding('died_before_birth', $id, '', $born[$id] - $diedLatest[$id]);
            }
            if (isset($born[$id], $diedEarliest[$id]) && $diedEarliest[$id] - $born[$id] > self::OLDEST_AGE * self::YEAR) {
                $found['age_over_110'][] = new Finding('age_over_110', $id, '', $this->years($diedEarliest[$id] - $born[$id]));
            }
            if (isset($born[$id]) && $today - $born[$id] > self::SURELY_DEAD_AFTER * self::YEAR && !isset($deathDated[$id]) && $deathRecorded !== '1') {
                $found['no_death_over_120'][] = new Finding('no_death_over_120', $id, '', $this->years($today - $born[$id]));
            }
            if (!isset($birthDated[$id])) {
                $found['no_birth_date'][] = new Finding('no_birth_date', $id);
            }
            if ($personSex !== 'M' && $personSex !== 'F') {
                $found['no_sex'][] = new Finding('no_sex', $id);
            }
            if (!isset($inAFamily[$id])) {
                $found['no_family'][] = new Finding('no_family', $id);
            }
        }
        foreach ($future as [$id, $fact]) {
            $found['future_event'][] = new Finding('future_event', $id, $fact);
        }

        $parents = [];
        foreach ($families as [$family, $husband, $wife, $childList]) {
            $parents[$family] = [$husband, $wife];
            if ($husband === '' && $wife === '' && $childList === '') {
                $found['empty_family'][] = new Finding('empty_family', $family);
            }
            if (($sex[$husband] ?? '') === 'F') {
                $found['husband_female'][] = new Finding('husband_female', $husband, $family);
            }
            if (($sex[$wife] ?? '') === 'M') {
                $found['wife_male'][] = new Finding('wife_male', $wife, $family);
            }
            foreach ([$husband, $wife] as $spouse) {
                if (!isset($married[$family]) || $spouse === '') {
                    continue;
                }
                if (isset($born[$spouse]) && $married[$family] - $born[$spouse] < self::YOUNGEST_SPOUSE * self::YEAR) {
                    $found['married_too_young'][] = new Finding('married_too_young', $spouse, $family, $this->years($married[$family] - $born[$spouse]));
                }
                if (isset($diedLatest[$spouse]) && $married[$family] > $diedLatest[$spouse]) {
                    $found['married_after_death'][] = new Finding('married_after_death', $spouse, $family, $married[$family] - $diedLatest[$spouse]);
                }
            }
        }
        foreach ($children as [$child, $family]) {
            if (!isset($born[$child], $parents[$family])) {
                continue;
            }
            [$father, $mother] = $parents[$family];
            foreach ([['mother', $mother, self::OLDEST_MOTHER, 0], ['father', $father, self::OLDEST_FATHER, self::AFTER_FATHER]] as [$which, $parent, $oldest, $daysAfter]) {
                if (isset($born[$parent])) {
                    $age = $born[$child] - $born[$parent];
                    if ($age < self::YOUNGEST_PARENT * self::YEAR) {
                        $found[$which . '_too_young'][] = new Finding($which . '_too_young', $child, $parent, $this->years($age));
                    } elseif ($age > $oldest * self::YEAR) {
                        $found[$which . '_too_old'][] = new Finding($which . '_too_old', $child, $parent, $this->years($age));
                    }
                }
                if (isset($diedLatest[$parent]) && $born[$child] > $diedLatest[$parent] + $daysAfter) {
                    $found['born_after_' . $which . '_died'][] = new Finding('born_after_' . $which . '_died', $child, $parent, $born[$child] - $diedLatest[$parent]);
                }
            }
        }

        // The same person entered twice: the same name as it is sorted, and the same year of birth.
        $alike = [];
        foreach ($names as [$id, $name]) {
            if (isset($birthYear[$id]) && $name !== '') {
                $alike[$name . "\n" . $birthYear[$id]][] = $id;
            }
        }
        foreach ($alike as $ids) {
            if (count($ids) > 1) {
                usort($ids, strnatcmp(...));
                $found['possible_duplicate'][] = new Finding('possible_duplicate', $ids[0], $ids[1], count($ids));
            }
        }

        $findings = [];
        foreach ($found as $ofOneCheck) {
            usort($ofOneCheck, static function (Finding $a, Finding $b): int {
                $byRecord = strnatcmp($a->record, $b->record);

                return $byRecord !== 0 ? $byRecord : strnatcmp($a->other, $b->other);
            });
            $findings = array_merge($findings, $ofOneCheck);
        }

        return $findings;
    }

    private function years(int $days): int
    {
        return (int) round($days / self::YEAR);
    }

    /**
     * @param list<int|string> $values
     *
     * @return list<list<string>> every row's columns in order, each as text; nothing for NULL
     */
    private function rows(string $query, array $values): array
    {
        $statement = $this->database->prepare($query);
        $statement->execute($values);
        $rows = [];
        foreach ($statement->fetchAll(PDO::FETCH_NUM) as $row) {
            $rows[] = array_map(static fn(mixed $value): string => is_scalar($value) ? (string) $value : '', is_array($row) ? array_values($row) : []);
        }

        return $rows;
    }

    /**
     * @param list<int|string> $values
     *
     * @return array<string, int> the second column by the first
     */
    private function numbers(string $query, array $values): array
    {
        $numbers = [];
        foreach ($this->rows($query, $values) as $row) {
            $numbers[$row[0] ?? ''] = (int) ($row[1] ?? 0);
        }

        return $numbers;
    }
}
