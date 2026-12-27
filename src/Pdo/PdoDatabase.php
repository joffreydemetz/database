<?php

/**
 * @author    Joffrey Demetz <joffrey.demetz@gmail.com>
 * @license   MIT License; <https://opensource.org/licenses/MIT>
 */

declare(strict_types=1);

namespace JDZ\Database\Pdo;

use JDZ\Database\Exception\DatabaseException;
use JDZ\Database\Database;
use JDZ\Database\Pdo\PdoStatement;
use JDZ\Database\Exception\PrepareStatementFailureException;

class PdoDatabase extends Database
{
    public protected(set) string $nullDate = '1000-01-01 00:00:00';
    public protected(set) string $nameQuote = '`';

    /**
     * @var    \PDO|null
     */
    protected mixed $sqlConn;

    /**
     * PDO driver. `driver` defaults to `mysql` and `port` to 3306.
     *
     * @param  array  $options  See Database::__construct() and the README (driver, host, port, socket,
     *                          dbname, user, pass, charset)
     */
    public function __construct(array $options)
    {
        if (empty($options['driver'])) {
            $options['driver'] = 'mysql';
        }

        if (empty($options['port'])) {
            $options['port'] = $options['driver'] === 'sqlite' ? 0 : 3306;
        }

        $options['host'] = $options['host'] ?? '';
        $options['user'] = $options['user'] ?? '';
        $options['pass'] = $options['pass'] ?? '';

        if ($options['driver'] === 'sqlite') {
            $this->nameQuote = '"';
        }

        // the same defaults as MysqliDatabase (2.3.0, D24: PDO ignored sqlModes)
        if (empty($options['sqlModes']) && 'mysql' === $options['driver']) {
            $options['sqlModes'] = self::DEFAULT_SQL_MODES;
        }

        parent::__construct($options);
    }

    /** What MysqliDatabase applies too */
    public const array DEFAULT_SQL_MODES = [
        'STRICT_TRANS_TABLES',
        'ERROR_FOR_DIVISION_BY_ZERO',
        'NO_ENGINE_SUBSTITUTION',
    ];

    /**
     * {@inheritDoc}
     */
    public function connect(): void
    {
        if (!$this->sqlConn) {
            $this->connection = new PdoConnection(
                $this->options['host'] ?? '',
                $this->options['dbname'] ?? '',
                $this->options['user'] ?? '',
                $this->options['pass'] ?? '',
            );
            $this->connection->charset = $this->options['charset'] ?? 'utf8';

            if ($this->options['driver']) {
                $this->connection->driver = $this->options['driver'];
            }

            if ($this->options['port']) {
                $this->connection->port = $this->options['port'];
            }

            if (!empty($this->options['socket'])) {
                $this->connection->socket = $this->options['socket'];
            }

            $this->sqlConn = $this->connection->connect($this->options['driverOptions']);

            if ('mysql' === $this->connection->driver && !empty($this->options['sqlModes'])) {
                $this->setQuery('SET @@SESSION.sql_mode = \'' . implode(',', $this->options['sqlModes']) . '\';');
                $this->execute();
            }
        }
    }

    /**
     * {@inheritDoc}
     */
    protected function noLimit(): string
    {
        return match ($this->options['driver']) {
            'sqlite' => 'LIMIT -1',
            'pgsql' => '',
            default => parent::noLimit(),
        };
    }

    /**
     * {@inheritDoc}
     */
    public function connected(): bool
    {
        if (!$this->sqlConn) {
            return false;
        }

        try {
            // Simple query to test connection
            $this->sqlConn->query('SELECT 1');
            return true;
        } catch (\PDOException $e) {
            return false;
        }
    }

    /**
     * {@inheritDoc}
     */
    public function insertid(): int
    {
        $this->connect();
        return (int) $this->sqlConn->lastInsertId();
    }

    /**
     * {@inheritDoc}
     */
    public function escape(string $text, bool $extra = false): string
    {
        $text = str_replace("'", "''", $text);
        // MySQL's escape sequences (addcslashes() wrote NUL and Ctrl-Z as octal, which MySQL misreads)
        $text = strtr($text, ["\0" => '\\0', "\n" => '\\n', "\r" => '\\r', '\\' => '\\\\', "\x1a" => '\\Z']);

        // LIKE wildcards, as the other drivers do
        if ($extra) {
            $text = addcslashes($text, '%_');
        }

        return $text;
    }

    // Database Information Methods

    /**
     * {@inheritDoc}
     */
    public function getVersion(): string
    {
        $this->setQuery('SELECT VERSION()');
        return (string) $this->loadResult();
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
        $results = [];

        if ($fields) {
            foreach ($fields as $field) {
                $field->Type = preg_replace("/^([^\\(]+).*$/", "$1", $field->Type);
                $results[$field->Field] = $field;
            }
        }

        return $results;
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
     * Turn MySQL query profiling on for the session (`SET profiling = 1`). MySQL only.
     */
    public function startProfiling(): void
    {
        $this->profiling = true;
        $this->setQuery('SET profiling = 1');
        $this->execute();
    }

    /**
     * The profiles of the queries run since startProfiling(). MySQL only.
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
                // objects, like MysqliDatabase (2.3.0, D24)
                $profiles[] = (object) $row;
            }
        }

        return $profiles;
    }

    /**
     * Turn MySQL query profiling off, if it was on. MySQL only.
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
     * Lock a table for writing (`LOCK TABLES … WRITE`). MySQL only.
     *
     * @param  string  $table  The table name, `#__` allowed
     */
    public function lockTable(string $table): void
    {
        $table = str_replace('#__', $this->tablePrefix, $table);
        $this->setQuery('LOCK TABLES ' . $this->quoteName($table) . ' WRITE');
        $this->execute();
    }

    /**
     * Release every table lock of the session (`UNLOCK TABLES`). MySQL only.
     */
    public function unlockTables(): void
    {
        $this->setQuery('UNLOCK TABLES');
        $this->execute();
    }

    // Transaction Methods

    /**
     * {@inheritDoc}
     */
    public function transactionStart(): void
    {
        $this->setQuery('START TRANSACTION');
        $this->execute();
    }

    /**
     * {@inheritDoc}
     */
    public function transactionCommit(): void
    {
        $this->setQuery('COMMIT');
        $this->execute();
    }

    /**
     * {@inheritDoc}
     */
    public function transactionRollback(): void
    {
        $this->setQuery('ROLLBACK');
        $this->execute();
    }

    /**
     * {@inheritDoc}
     */
    public function prepareStatement(string $query): PdoStatement
    {
        try {
            return new PdoStatement($this->sqlConn->prepare($query, $this->options['driverOptions']));
        } catch (\PDOException $e) {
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
