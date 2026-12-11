<?php

namespace Kanboard\Model;

use PDO;
use PDOException;
use Throwable;

/**
 * Serialize position writes that affect the same board column.
 *
 * Position updates rewrite an ordered column, so two concurrent requests must
 * not read the same order and then overwrite each other's normalization.
 * The lock is taken on the column row for database engines that support row
 * locks. SQLite gets an immediate write transaction because its deferred
 * transactions can otherwise upgrade after another writer has committed.
 */
trait ColumnPositionLock
{
    /**
     * Begin a transaction and acquire locks for all affected columns.
     *
     * @param array<int> $columnIds
     */
    protected function lockColumnPositionTransaction(array $columnIds): void
    {
        $columnIds = array_values(array_unique(array_map(
            static fn ($columnId): int => (int) $columnId,
            $columnIds
        )));
        sort($columnIds);

        $pdo = $this->db->getConnection();
        $driverName = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        if ($driverName === 'sqlite') {
            $pdo->exec('PRAGMA busy_timeout = 30000');
            $attempt = 0;

            while (true) {
                try {
                    if (! $pdo->inTransaction()) {
                        $pdo->exec('BEGIN IMMEDIATE');
                    }

                    return;
                } catch (PDOException $e) {
                    ++$attempt;

                    if ($attempt >= 20 || ! $this->isSqliteLockBusy($e)) {
                        throw $e;
                    }

                    usleep($attempt * 10000);
                }
            }
        }

        $this->db->startTransaction();

        foreach ($columnIds as $columnId) {
            if ($columnId <= 0) {
                continue;
            }

            $sql = match ($driverName) {
                'mysql', 'pgsql' => 'SELECT id FROM '.ColumnModel::TABLE.' WHERE id = ? FOR UPDATE',
                'sqlsrv', 'dblib', 'mssql' => 'SELECT id FROM '.ColumnModel::TABLE.' WITH (UPDLOCK, HOLDLOCK) WHERE id = ?',
                default => 'SELECT id FROM '.ColumnModel::TABLE.' WHERE id = ?',
            };

            $statement = $pdo->prepare($sql);
            $statement->execute([$columnId]);
            $statement->fetchColumn();
        }
    }

    protected function commitColumnPositionTransaction(): void
    {
        $this->db->closeTransaction();
    }

    protected function rollbackColumnPositionTransaction(): void
    {
        $this->db->cancelTransaction();
    }

    /**
     * Run a column-position write inside the serialized transaction.
     *
     * @param array<int> $columnIds
     * @return mixed
     */
    protected function withColumnPositionLock(array $columnIds, callable $callback)
    {
        $this->lockColumnPositionTransaction($columnIds);

        try {
            $result = $callback();
            $this->commitColumnPositionTransaction();

            return $result;
        } catch (Throwable $e) {
            $this->rollbackColumnPositionTransaction();
            throw $e;
        }
    }

    private function isSqliteLockBusy(PDOException $e): bool
    {
        $message = strtolower($e->getMessage());

        return str_contains($message, 'database is locked')
            || str_contains($message, 'database table is locked')
            || str_contains($message, 'busy');
    }
}
