<?php

declare(strict_types=1);

namespace YooperGEDView\Database;

use PDO;
use Throwable;

/**
 * Runs a piece of work all or nothing. When no transaction is open it starts one, commits it when the work is
 * done, and rolls it back when the work fails. When one is open already it joins it and leaves the commit or
 * rollback to whoever opened it, so that the pieces of a larger save nest: accepting an edit writes the record
 * and takes the pending edit away, each of which is all or nothing on its own.
 *
 * The inherited code says that a save failed by returning false more often than by throwing; runUnlessFalse()
 * undoes such a save too.
 */
final readonly class Transaction
{
    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T what the work returned
     *
     * @throws Throwable what the work threw, after the transaction this started is rolled back
     */
    public static function run(PDO $database, callable $work): mixed
    {
        if ($database->inTransaction()) {
            return $work();
        }

        $database->beginTransaction();
        try {
            $result = $work();
        } catch (Throwable $problem) {
            $database->rollBack();
            throw $problem;
        }
        $database->commit();

        return $result;
    }

    /**
     * As run(), and when the work returns false, what it did is rolled back as well. In a transaction that was
     * open already that is left to whoever opened it, who is given the false.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T what the work returned
     *
     * @throws Throwable what the work threw, after the transaction this started is rolled back
     */
    public static function runUnlessFalse(PDO $database, callable $work): mixed
    {
        if ($database->inTransaction()) {
            return $work();
        }

        $database->beginTransaction();
        try {
            $result = $work();
        } catch (Throwable $problem) {
            $database->rollBack();
            throw $problem;
        }
        if ($result === false) {
            $database->rollBack();
        } else {
            $database->commit();
        }

        return $result;
    }
}
