<?php

declare(strict_types=1);

namespace YooperGEDView\Site;

use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Keeps the site's choices in the table PhpGedView already had for the site's own values, one row for each.
 */
final readonly class SiteChoicesRepository
{
    private string $table;

    /**
     * @param string $tablePrefix the site's table prefix, from its settings; never from a request
     */
    public function __construct(private PDO $database, string $tablePrefix)
    {
        if (preg_match('/^[A-Za-z0-9_]*$/', $tablePrefix) !== 1) {
            throw new InvalidArgumentException('A table prefix may hold only letters, digits and underscores.');
        }
        $this->table = $tablePrefix . 'site_setting';
    }

    /**
     * The site's choices; the defaults for whatever it has not chosen.
     *
     * @throws InvalidSiteChoices when a stored choice is not one the program can use
     */
    public function find(): SiteChoices
    {
        $names = SiteChoices::names();
        $statement = $this->database->prepare(
            'SELECT site_setting_name, site_setting_value FROM ' . $this->table
            . ' WHERE site_setting_name IN (' . implode(', ', array_fill(0, count($names), '?')) . ')',
        );
        $statement->execute($names);
        $stored = [];
        foreach ($statement->fetchAll(PDO::FETCH_NUM) as $row) {
            if (is_array($row) && is_string($row[0] ?? null) && is_string($row[1] ?? null)) {
                $stored[$row[0]] = $row[1];
            }
        }

        return SiteChoices::fromStored($stored);
    }

    /**
     * Replaces all the stored choices together: all of them are saved, or none.
     */
    public function save(SiteChoices $choices): void
    {
        $this->database->beginTransaction();
        try {
            $delete = $this->database->prepare('DELETE FROM ' . $this->table . ' WHERE site_setting_name = ?');
            $insert = $this->database->prepare('INSERT INTO ' . $this->table . ' (site_setting_name, site_setting_value) VALUES (?, ?)');
            foreach ($choices->toStored() as $name => $value) {
                $delete->execute([$name]);
                $insert->execute([$name, $value]);
            }
            $this->database->commit();
        } catch (Throwable $problem) {
            $this->database->rollBack();
            throw $problem;
        }
    }
}
