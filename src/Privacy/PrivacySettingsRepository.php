<?php

declare(strict_types=1);

namespace YooperGEDView\Privacy;

use InvalidArgumentException;
use JsonException;
use PDO;

/**
 * Keeps each tree's privacy settings in the database, as data. PhpGedView kept them as a PHP file that the
 * settings page wrote and every page then ran.
 */
final readonly class PrivacySettingsRepository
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
        $this->table = $tablePrefix . 'privacy_settings';
    }

    /**
     * The tree's settings; null when none have been saved for it.
     *
     * @throws UnreadableSettings when what is stored is not a set of settings
     */
    public function find(int $treeId): ?PrivacySettings
    {
        $statement = $this->database->prepare('SELECT settings FROM ' . $this->table . ' WHERE gedcom_id = ?');
        $statement->execute([$treeId]);
        $stored = $statement->fetchColumn();
        $statement->closeCursor();
        if (!is_string($stored)) {
            return null;
        }
        try {
            $data = json_decode($stored, true, 16, JSON_THROW_ON_ERROR);

            return PrivacySettings::fromArray(is_array($data) ? $data : ['' => null]);
        } catch (JsonException|InvalidArgumentException $exception) {
            throw new UnreadableSettings('The privacy settings stored for tree ' . $treeId . ' cannot be read: ' . $exception->getMessage(), 0, $exception);
        }
    }

    public function save(int $treeId, PrivacySettings $settings): void
    {
        $this->delete($treeId);
        $this->database
            ->prepare('INSERT INTO ' . $this->table . ' (gedcom_id, settings) VALUES (?, ?)')
            ->execute([$treeId, json_encode($settings->toArray(), JSON_THROW_ON_ERROR)]);
    }

    public function delete(int $treeId): void
    {
        $this->database->prepare('DELETE FROM ' . $this->table . ' WHERE gedcom_id = ?')->execute([$treeId]);
    }
}
