<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

use InvalidArgumentException;
use PDO;

/**
 * Looks through a tree's tables for rows that do not fit together: a link to a record that has no row, an
 * index row whose record is gone, a record whose text is not its own, pending edits for a tree that is gone.
 * Decision 173 left a person with no row while three families still named them, and nothing said so.
 *
 * Plain SQL, read only; it needs none of the program in app/. What it finds is given as IDs (of records and
 * trees) only, never names or record text: a site's keeper may pass it on.
 *
 * IDs are compared without regard to case, as MariaDB compares them, so that what the site itself finds is
 * not reported as missing.
 */
final readonly class TreeCheck
{
    /** Every kind of problem, in the order they are given, with what each means. */
    public const array KINDS = [
        'link_to_nothing' => 'a link to a record that has no row',
        'husband_missing' => 'a family whose husband has no row',
        'wife_missing' => 'a family whose wife has no row',
        'child_missing' => 'a family whose child has no row',
        'link_from_nothing' => 'a link from a record that has no row',
        'name_without_record' => 'a name whose record has no row',
        'date_without_record' => 'a date whose record has no row',
        'place_without_record' => 'a place link whose record has no row',
        'media_link_without_record' => 'a media link whose record has no row',
        'media_link_to_nothing' => 'a media link to a media object that has no row',
        'text_not_its_own' => 'a record whose text does not start with its own ID',
        'pending_for_no_tree' => 'pending edits for a tree that is gone',
    ];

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
     * The site's trees, by number.
     *
     * @return array<int, string> tree number => the tree's name, as the site knows it
     */
    public function trees(): array
    {
        $trees = [];
        foreach ($this->rows("SELECT gedcom_id, gedcom_name FROM {$this->prefix}gedcom ORDER BY gedcom_id") as [$id, $name]) {
            $trees[(int) $id] = $name;
        }

        return $trees;
    }

    /**
     * @param list<int> $treeIds the trees to look through
     *
     * @return list<TreeProblem> in the order of KINDS, and within a kind by tree and record
     */
    public function find(array $treeIds): array
    {
        $problems = [];
        foreach ($treeIds as $treeId) {
            array_push($problems, ...$this->inTree($treeId));
        }
        $trees = array_map(strtoupper(...), $this->trees());
        foreach ($this->rows("SELECT change_id, change_data FROM {$this->prefix}pending_change ORDER BY change_id") as [$id, $data]) {
            $change = json_decode($data, true);
            $tree = is_array($change) && is_string($change['gedcom'] ?? null) ? $change['gedcom'] : '';
            if (!in_array(strtoupper($tree), $trees, true)) {
                $problems[] = new TreeProblem('pending_for_no_tree', 0, is_array($change) && is_string($change['gid'] ?? null) ? $change['gid'] : '#' . $id);
            }
        }
        usort($problems, static fn(TreeProblem $a, TreeProblem $b): int => [array_search($a->kind, array_keys(self::KINDS), true), $a->tree, $a->record, $a->other]
            <=> [array_search($b->kind, array_keys(self::KINDS), true), $b->tree, $b->record, $b->other]);

        return $problems;
    }

    /**
     * @return list<TreeProblem>
     */
    private function inTree(int $tree): array
    {
        $people = $this->ids("SELECT i_id FROM {$this->prefix}individuals WHERE i_file = ?", $tree);
        $media = $this->ids("SELECT m_media FROM {$this->prefix}media WHERE m_gedfile = ?", $tree);
        $records = $people
            + $this->ids("SELECT f_id FROM {$this->prefix}families WHERE f_file = ?", $tree)
            + $this->ids("SELECT s_id FROM {$this->prefix}sources WHERE s_file = ?", $tree)
            + $this->ids("SELECT o_id FROM {$this->prefix}other WHERE o_file = ?", $tree)
            + $media;
        $missing = static fn(string $id, array $among): bool => !isset($among[strtoupper($id)]);

        $problems = [];
        foreach ($this->rows("SELECT l_from, l_to FROM {$this->prefix}link WHERE l_file = ?", $tree) as [$from, $to]) {
            if ($missing($to, $records)) {
                $problems[] = new TreeProblem('link_to_nothing', $tree, $from, $to);
            }
            if ($missing($from, $records)) {
                $problems[] = new TreeProblem('link_from_nothing', $tree, $from, $to);
            }
        }
        foreach ($this->rows("SELECT f_id, f_husb, f_wife, f_chil FROM {$this->prefix}families WHERE f_file = ?", $tree) as [$family, $husband, $wife, $children]) {
            if ($husband !== '' && $missing($husband, $people)) {
                $problems[] = new TreeProblem('husband_missing', $tree, $family, $husband);
            }
            if ($wife !== '' && $missing($wife, $people)) {
                $problems[] = new TreeProblem('wife_missing', $tree, $family, $wife);
            }
            foreach (array_filter(explode(';', $children), static fn(string $child): bool => $child !== '') as $child) {
                if ($missing($child, $people)) {
                    $problems[] = new TreeProblem('child_missing', $tree, $family, $child);
                }
            }
        }
        $indexes = [
            'name_without_record' => "SELECT DISTINCT n_id FROM {$this->prefix}name WHERE n_file = ?",
            'date_without_record' => "SELECT DISTINCT d_gid FROM {$this->prefix}dates WHERE d_file = ?",
            'place_without_record' => "SELECT DISTINCT pl_gid FROM {$this->prefix}placelinks WHERE pl_file = ?",
            'media_link_without_record' => "SELECT DISTINCT mm_gid FROM {$this->prefix}media_mapping WHERE mm_gedfile = ?",
        ];
        foreach ($indexes as $kind => $query) {
            foreach ($this->rows($query, $tree) as [$record]) {
                if ($missing($record, $records)) {
                    $problems[] = new TreeProblem($kind, $tree, $record);
                }
            }
        }
        foreach ($this->rows("SELECT mm_gid, mm_media FROM {$this->prefix}media_mapping WHERE mm_gedfile = ?", $tree) as [$record, $object]) {
            if ($missing($object, $media)) {
                $problems[] = new TreeProblem('media_link_to_nothing', $tree, $record, $object);
            }
        }
        $texts = [
            "SELECT i_id, i_gedcom FROM {$this->prefix}individuals WHERE i_file = ?",
            "SELECT f_id, f_gedcom FROM {$this->prefix}families WHERE f_file = ?",
            "SELECT s_id, s_gedcom FROM {$this->prefix}sources WHERE s_file = ?",
        ];
        foreach ($texts as $query) {
            foreach ($this->rows($query, $tree) as [$record, $text]) {
                if (stripos($text, '0 @' . $record . '@ ') !== 0) {
                    $problems[] = new TreeProblem('text_not_its_own', $tree, $record);
                }
            }
        }

        return $problems;
    }

    /**
     * @return array<string, true> the IDs found, in capitals
     */
    private function ids(string $query, int $tree): array
    {
        $ids = [];
        foreach ($this->rows($query, $tree) as [$id]) {
            $ids[strtoupper($id)] = true;
        }

        return $ids;
    }

    /**
     * @return list<list<string>> each row's columns as text; a column that is NULL as ''
     */
    private function rows(string $query, ?int $tree = null): array
    {
        $statement = $this->database->prepare($query);
        $statement->execute($tree === null ? [] : [$tree]);

        $rows = [];
        foreach ($statement->fetchAll(PDO::FETCH_NUM) as $row) {
            $columns = [];
            foreach (is_array($row) ? $row : [] as $value) {
                $columns[] = is_scalar($value) ? (string) $value : '';
            }
            $rows[] = $columns;
        }

        return $rows;
    }
}
