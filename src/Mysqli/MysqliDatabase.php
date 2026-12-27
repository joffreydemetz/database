<?php

/**
 * @author    Joffrey Demetz <joffrey.demetz@gmail.com>
 * @license   MIT License; <https://opensource.org/licenses/MIT>
 */

declare(strict_types=1);

namespace JDZ\Database\Mysqli;

use JDZ\Database\Database;
use JDZ\Database\Mysqli\MysqliStatement;
use JDZ\Database\Exception\PrepareStatementFailureException;
use JDZ\Database\Exception\DatabaseException;
use JDZ\Database\Exception\ExecutionFailureException;

class MysqliDatabase extends Database
{
    public protected(set) string $nullDate = '1000-01-01 00:00:00';
    public protected(set) string $nameQuote = '`';
    public protected(set) bool $mariadb = false;

    /**
     * @var    \mysqli|null
     */
    protected mixed $sqlConn;

    /**
     * MySQLi driver. Without `sqlModes`, the session runs with STRICT_TRANS_TABLES,
     * ERROR_FOR_DIVISION_BY_ZERO and NO_ENGINE_SUBSTITUTION.
     *
     * @param  array  $options  See Database::__construct() and the README (host, port, socket, dbname,
     *                          user, pass, charset)
     */
    public function __construct(array $options)
    {
        if (empty($options['sqlModes'])) {
            $options['sqlModes'] = [
                // 'ONLY_FULL_GROUP_BY',
                'STRICT_TRANS_TABLES',
                // 'NO_ZERO_IN_DATE',
                // 'NO_ZERO_DATE',
                'ERROR_FOR_DIVISION_BY_ZERO',
                'NO_ENGINE_SUBSTITUTION',
            ];
        }

        parent::__construct($options);
    }

    /**
     * {@inheritDoc}
     */
    public function connect(): void
    {
        if (!$this->sqlConn) {
            $this->connection = new MysqliConnection(
                $this->options['host'] ?? 'localhost',
                $this->options['dbname'] ?? '',
                $this->options['user'] ?? '',
                $this->options['pass'] ?? '',
            );
            $this->connection->charset = $this->options['charset'] ?? 'utf8mb4';

            if (!empty($this->options['port'])) {
                $this->connection->port = $this->options['port'];
            }

            if (!empty($this->options['socket'])) {
                $this->connection->socket = $this->options['socket'];
            }

            $this->sqlConn = $this->connection->connect($this->options['driverOptions']);

            if (!empty($this->options['sqlModes'])) {
                $this->setQuery('SET @@SESSION.sql_mode = \'' . implode(',', $this->options['sqlModes']) . '\';');
                $this->execute();
            }

            $this->mariadb = stripos($this->sqlConn->server_info, 'mariadb') !== false;
        }
    }

    /**
     * {@inheritDoc}
     */
    public function connected(): bool
    {
        if (!$this->sqlConn) {
            return false;
        }

        // mysqli::ping() is deprecated since PHP 8.4: probe with a trivial query
        try {
            return false !== $this->sqlConn->query('SELECT 1');
        } catch (\mysqli_sql_exception $e) {
            return false;
        }
    }

    /**
     * {@inheritDoc}
     */
    public function disconnect(): void
    {
        $this->statement = null;

        if ($this->sqlConn) {
            $this->sqlConn->close();
        }

        parent::disconnect();
    }

    /**
     * {@inheritDoc}
     */
    public function insertid(): int
    {
        $this->connect();

        // a string above PHP_INT_MAX
        return (int) $this->sqlConn->insert_id;
    }

    /**
     * {@inheritDoc}
     */
    public function escape(string $text, bool $extra = false): string
    {
        $this->connect();

        $result = $this->sqlConn->real_escape_string($text);

        if (true === $extra) {
            $result = \addcslashes($result, '%_');
        }

        return $result;
    }

    // Database Information Methods

    /**
     * {@inheritDoc}
     */
    public function getVersion(): string
    {
        $this->connect();
        return $this->sqlConn->server_info;
    }

    /**
     * {@inheritDoc}
     */
    public function getCollation(): ?string
    {
        $this->setQuery('SELECT @@collation_database');
        $result = $this->loadResult();
        return $result ? (string) $result : null;
    }

    /**
     * {@inheritDoc}
     */
    public function getDatabaseName(): string
    {
        $this->setQuery('SELECT DATABASE()');
        return (string) $this->loadResult();
    }

    // Table Query Methods

    /**
     * {@inheritDoc}
     */
    public function getTableList(): array
    {
        $this->setQuery('SHOW TABLES');
        return $this->loadColumn() ?: [];
    }

    /**
     * {@inheritDoc}
     */
    public function getTableColumns(string $table, bool $full = false): array
    {
        $table = str_replace('#__', $this->tablePrefix, $table);

        $this->setQuery('SHOW ' . ($full ? 'FULL ' : '') . 'COLUMNS FROM ' . $this->quoteName($table));

        $fields = $this->loadObjectList();
        $result = [];

        if ($fields) {
            foreach ($fields as $field) {
                $field->Type = preg_replace("/^([^\\(]+).*$/", "$1", $field->Type);
                $result[$field->Field] = $field;
            }
        }

        return $result;
    }

    /**
     * {@inheritDoc}
     */
    public function getTableKeys(string $table): array
    {
        $table = str_replace('#__', $this->tablePrefix, $table);

        $this->setQuery('SHOW KEYS FROM ' . $this->quoteName($table));
        return $this->loadObjectList() ?: [];
    }

    /**
     * {@inheritDoc}
     */
    public function getTableCreate(array $tables): array
    {
        $results = [];

        foreach ($tables as $table) {
            // 2.3.0 (D24): a missing table is an error on every driver, not a silent gap
            if (!$this->tableExists($table)) {
                throw new DatabaseException("Table '" . $table . "' does not exist.");
            }

            $this->setQuery('SHOW CREATE table ' . $this->quoteName($this->escape($table)));
            $row = $this->loadRow();
            if ($row) {
                $results[$table] = $row[1];
            }
        }

        return $results;
    }

    /**
     * {@inheritDoc}
     */
    public function tableExists(string $table): bool
    {
        $table = str_replace('#__', $this->tablePrefix, $table);
        return in_array($table, $this->getTableList());
    }

    /**
     * {@inheritDoc}
     */
    public function dropTable(string $table): void
    {
        if (!$this->tableExists($table)) {
            return;
        }

        $table = str_replace('#__', $this->tablePrefix, $table);
        $this->setQuery('DROP TABLE ' . $this->quoteName($table));
        $this->execute();
    }

    /**
     * {@inheritDoc}
     */
    public function renameTable(string $oldTable, string $newTable): void
    {
        if (!$this->tableExists($oldTable) || $this->tableExists($newTable)) {
            return;
        }

        $oldTable = str_replace('#__', $this->tablePrefix, $oldTable);
        $newTable = str_replace('#__', $this->tablePrefix, $newTable);
        $this->setQuery('RENAME TABLE ' . $this->quoteName($oldTable) . ' TO ' . $this->quoteName($newTable));
        $this->execute();
    }

    /**
     * {@inheritDoc}
     */
    public function truncateTable(string $table): void
    {
        if (!$this->tableExists($table)) {
            return;
        }

        $table = str_replace('#__', $this->tablePrefix, $table);
        $this->setQuery('TRUNCATE TABLE ' . $this->quoteName($table));
        $this->execute();
    }

    // MySQL-specific Methods

    protected bool $profiling = false;

    /**
     * Turn MySQL query profiling on for the session (`SET profiling = 1`).
     */
    public function startProfiling(): void
    {
        $this->profiling = true;
        $this->setQuery('SET profiling = 1');
        $this->execute();
    }

    /**
     * The profiles of the queries run since startProfiling().
     *
     * @return object[]|null  One object per query (the SHOW PROFILES columns, plus `infos`: its
     *                        SHOW PROFILE rows), or null when profiling is off
     */
    public function showProfiles(): ?array
    {
        if (!$this->profiling) {
            return null;
        }

        $profiles = [];
        $this->setQuery('SHOW PROFILES');

        $rows = $this->loadAssocList();
        if ($rows) {
            foreach ($rows as $row) {
                $this->setQuery('SHOW PROFILE FOR QUERY ' . $row['Query_ID']);
                $row['infos'] = $this->loadAssocList();
                $profiles[] = (object) $row;
            }
        }

        return $profiles;
    }

    /**
     * Turn MySQL query profiling off, if it was on.
     */
    public function stopProfiling(): void
    {
        if ($this->profiling) {
            $this->setQuery('SET profiling = 0');
            $this->execute();
            $this->profiling = false;
        }
    }

    /**
     * Lock a table for writing (`LOCK TABLES … WRITE`), run outside a prepared statement.
     *
     * @param  string  $table  The table name, `#__` allowed
     * @throws ExecutionFailureException
     */
    public function lockTable(string $table): void
    {
        $this->connect();

        $table = str_replace('#__', $this->tablePrefix, $table);
        $sql = 'LOCK TABLES ' . $this->quoteName($table) . ' WRITE';

        // LOCK TABLES cannot be used in prepared statements
        if (!$this->sqlConn->query($sql)) {
            throw new ExecutionFailureException($this->sqlConn->error);
        }
    }

    /**
     * Release every table lock of the session (`UNLOCK TABLES`).
     *
     * @throws ExecutionFailureException
     */
    public function unlockTables(): void
    {
        $this->connect();

        // UNLOCK TABLES cannot be used in prepared statements
        if (!$this->sqlConn->query('UNLOCK TABLES')) {
            throw new ExecutionFailureException($this->sqlConn->error);
        }
    }

    // Transaction Methods

    // START TRANSACTION / COMMIT / ROLLBACK cannot go through a prepared statement
    // ("not supported in the prepared statement protocol"): use the connection's own calls

    /**
     * {@inheritDoc}
     */
    public function transactionStart(): void
    {
        $this->connect();

        if (!$this->sqlConn->begin_transaction()) {
            throw new ExecutionFailureException($this->sqlConn->error);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function transactionCommit(): void
    {
        $this->connect();

        if (!$this->sqlConn->commit()) {
            throw new ExecutionFailureException($this->sqlConn->error);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function transactionRollback(): void
    {
        $this->connect();

        if (!$this->sqlConn->rollback()) {
            throw new ExecutionFailureException($this->sqlConn->error);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function prepareStatement(string $query): MysqliStatement
    {
        try {
            return new MysqliStatement($this->sqlConn, $query);
        } catch (\mysqli_sql_exception $e) {
            throw new PrepareStatementFailureException($e->getMessage(), (int) $e->getCode(), $e);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function currentTimestamp(): string
    {
        return 'NOW()';
    }
}
