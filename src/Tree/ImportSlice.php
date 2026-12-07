<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

use PDO;
use Throwable;

/**
 * One request's share of a tree's import, all or nothing. A large tree is imported over several requests, a
 * slice of its file each, and the next request starts where the last one stopped, as the session remembers.
 * The rows of a slice are one transaction, committed only when the slice ends, so a request that stops
 * halfway leaves the database where the session says the import is, and the next request does not import
 * those records twice. Each record is a savepoint inside it: a record the database refuses leaves none of its
 * rows behind, and the records around it are kept.
 */
final class ImportSlice
{
    private const string SAVEPOINT = 'import_record';

    public function __construct(private readonly PDO $database) {}

    /** Starts the slice's transaction, unless one is open already. */
    public function begin(): void
    {
        if (!$this->database->inTransaction()) {
            $this->database->beginTransaction();
        }
    }

    /**
     * Imports one record: all its rows, or none of them.
     *
     * @template T
     *
     * @param callable(): T $import
     *
     * @return T what the import returned
     *
     * @throws Throwable what the import threw, after its rows are taken back
     */
    public function record(callable $import): mixed
    {
        $this->begin();
        $this->database->exec('SAVEPOINT ' . self::SAVEPOINT);
        try {
            $result = $import();
        } catch (Throwable $problem) {
            $this->database->exec('ROLLBACK TO SAVEPOINT ' . self::SAVEPOINT);
            $this->database->exec('RELEASE SAVEPOINT ' . self::SAVEPOINT);
            throw $problem;
        }
        $this->database->exec('RELEASE SAVEPOINT ' . self::SAVEPOINT);

        return $result;
    }

    /** Keeps what the slice imported. */
    public function commit(): void
    {
        if ($this->database->inTransaction()) {
            $this->database->commit();
        }
    }
}
