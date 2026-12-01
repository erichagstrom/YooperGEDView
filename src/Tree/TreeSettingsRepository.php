<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

use InvalidArgumentException;
use JsonException;
use PDO;

/**
 * Keeps each tree's settings in the database, as data. PhpGedView kept them as a PHP file that the settings
 * page wrote and every page then ran.
 */
final readonly class TreeSettingsRepository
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
        $this->table = $tablePrefix . 'tree_settings';
    }

    /**
     * The tree's settings; null when none have been saved for it.
     *
     * @param array<string, bool|int|string> $defaults the settings the program ships
     *
     * @throws UnreadableTreeSettings when what is stored is not a set of settings
     */
    public function find(int $treeId, array $defaults): ?TreeSettings
    {
        $statement = $this->database->prepare('SELECT settings FROM ' . $this->table . ' WHERE gedcom_id = ?');
        $statement->execute([$treeId]);
        $stored = $statement->fetchColumn();
        $statement->closeCursor();
        if (!is_string($stored)) {
            return null;
        }
        try {
            $data = json_decode($stored, true, 8, JSON_THROW_ON_ERROR);
            if (!is_array($data)) {
                throw new InvalidArgumentException('It is not a list of settings.');
            }

            return TreeSettings::fromArray($data, $defaults);
        } catch (JsonException|InvalidArgumentException $exception) {
            throw new UnreadableTreeSettings('The settings stored for tree ' . $treeId . ' cannot be read: ' . $exception->getMessage(), 0, $exception);
        }
    }

    public function save(int $treeId, TreeSettings $settings): void
    {
        $json = json_encode($settings->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->delete($treeId);
        $this->database
            ->prepare('INSERT INTO ' . $this->table . ' (gedcom_id, settings) VALUES (?, ?)')
            ->execute([$treeId, $json]);
    }

    public function delete(int $treeId): void
    {
        $this->database->prepare('DELETE FROM ' . $this->table . ' WHERE gedcom_id = ?')->execute([$treeId]);
    }
}
