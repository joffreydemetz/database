<?php

/**
 * @author    Joffrey Demetz <joffrey.demetz@gmail.com>
 * @license   MIT License; <https://opensource.org/licenses/MIT>
 */

declare(strict_types=1);

namespace JDZ\Database;

use JDZ\Database\Exception\DatabaseException;
use JDZ\Database\Exception\ExecutionFailureException;
use JDZ\Database\Contract\DatabaseInterface;
use JDZ\Database\Contract\ConnectionInterface;
use JDZ\Database\Contract\LimitQueryInterface;
use JDZ\Database\Contract\StatementInterface;
use JDZ\Database\Contract\QueryInterface;
use JDZ\Database\FetchMode;
use JDZ\Database\Query\StringQuery;
use JDZ\Database\Query\SelectQuery;

/**
 * What the drivers share: the current query, the load*() family, the quoting and the table prefix.
 *
 * @phpstan-consistent-constructor
 */
abstract class Database implements DatabaseInterface
{
    public protected(set) string $tablePrefix;
    public protected(set) string $nullDate;
    public protected(set) string $nameQuote;
    public protected(set) string $dateFormat = 'Y-m-d H:i:s';
    public protected(set) string $lastQueryStr = '';

    protected ?ConnectionInterface $connection;
    protected ?StatementInterface $statement = null;

    protected array $options;
    protected mixed $sqlConn;

    protected ?QueryInterface $query = null;

    protected bool $executed = false;
    protected int $count = 0;
    protected bool $reconnecting = false;

    /**
     * Named constructor: build this driver from a Doctrine-style DSN string.
     * Explicit $options override values parsed from the DSN.
     * Call on a concrete driver class (or a subclass facade) — returns static.
     */
    public static function createFromDsn(string $dsn, array $options = []): static
    {
        $config = array_merge(DatabaseFactory::parseDsn($dsn), $options);
        $config['tblprefix'] = $config['tblprefix'] ?? '';

        if (empty($config['charset'])) {
            $config['charset'] = \in_array($config['driver'] ?? '', ['mysql', 'mysqli', 'mariadb']) ? 'utf8mb4' : 'utf8';
        }

        return new static($config);
    }

    /**
     * Build the driver from its options. Nothing connects until the first query.
     *
     * @param  array  $options  Driver options (see the README): `tblprefix` (default ''), `sqlModes`,
     *                          `driverOptions`, and the connection keys of the driver. A number is
     *                          taken where a string is expected, and the port can be a string
     * @throws DatabaseException  When the port is not a number
     */
    public function __construct(array $options)
    {
        // options come from environment variables, YAML files and DSN strings: a password can
        // be a number, a port a string
        foreach (['tblprefix', 'driver', 'host', 'dbname', 'user', 'pass', 'socket', 'charset'] as $key) {
            if (isset($options[$key]) && is_scalar($options[$key])) {
                $options[$key] = (string) $options[$key];
            }
        }

        if (!empty($options['port'])) {
            $port = filter_var($options['port'], FILTER_VALIDATE_INT);
            if (false === $port) {
                throw new DatabaseException('Invalid port: a number is expected');
            }
            $options['port'] = $port;
        }

        $this->tablePrefix = $options['tblprefix'] ?? '';
        unset($options['tblprefix']);

        $options['sqlModes'] = $options['sqlModes'] ?? [];
        $options['driverOptions'] = $options['driverOptions'] ?? [];

        $this->options = $options;

        $this->sqlConn = null;
        $this->connection = null;
    }

    /**
     * Drop the connection handle.
     */
    public function __destruct()
    {
        $this->disconnect();
    }

    /**
     * {@inheritDoc}
     */
    public function disconnect(): void
    {
        // a statement holds the handle it was prepared on
        $this->statement = null;
        $this->sqlConn = null;
        $this->connection = null;
    }

    /**
     * {@inheritDoc}
     */
    public function execute(): bool
    {
        $this->connect();

        $this->count++;

        $bounded = $this->query->getBounded();

        $this->executed = false;

        foreach ($bounded as $obj) {
            $this->statement->bindParam($obj->param, $obj->value, $obj->dataType);
        }

        try {
            $sql = $this->renderQuery($this->query);
            $this->lastQueryStr = $sql;

            $this->executed = $this->statement->execute();
        } catch (ExecutionFailureException $e) {
            // the server dropped the connection (wait_timeout, restart, KILL): drop the
            // dead handle, reconnect, prepare the query again and run it once more
            if (false === $this->reconnecting && false === $this->connected()) {
                $this->reconnecting = true;
                // connect() may run queries of its own (MySQLi sets the sql_mode)
                $query = $this->query;

                try {
                    $this->disconnect();
                    $this->connect();
                    $this->setQuery($query);
                    $this->execute();
                } catch (DatabaseException $e2) {
                    throw new DatabaseException($e->getMessage(), $e->getCode(), $e);
                } finally {
                    $this->reconnecting = false;
                }

                return true;
            }

            throw new DatabaseException($e->getMessage(), $e->getCode(), $e);
        }

        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function getQuery(): ?QueryInterface
    {
        return $this->query;
    }

    /**
     * {@inheritDoc}
     */
    public function setQuery(QueryInterface|string $query): QueryInterface
    {
        $this->connect();
        $this->freeResult();

        if (\is_string($query)) {
            $sQuery = new StringQuery();
            $sQuery->setQuery($query);
            $query = $sQuery;
        }

        $this->query = $query;

        $sql = $this->renderQuery($this->query);

        $this->statement = $this->prepareStatement($sql);

        return $this->query;
    }

    /**
     * The SQL of a query as this driver sends it: the table prefix in place, and the server's
     * own form for an offset without a limit.
     */
    protected function renderQuery(QueryInterface $query): string
    {
        return $this->replacePrefix(
            $query instanceof LimitQueryInterface ? $query->toString($this->noLimit()) : (string) $query,
        );
    }

    /**
     * What the server expects in front of an OFFSET without a limit ('' for nothing).
     */
    protected function noLimit(): string
    {
        return LimitQueryInterface::NO_LIMIT;
    }

    /**
     * Replace the `#__` placeholder with the table prefix, outside '…' and "…" literals.
     *
     * @param  string  $sql  The SQL text
     * @return string  The SQL with the prefix in place
     */
    protected function replacePrefix(string $sql): string
    {
        $escaped   = false;
        $startPos  = 0;
        $quoteChar = '';
        $literal   = '';

        $sql = trim($sql);
        $n = strlen($sql);

        while ($startPos < $n) {
            $ip = strpos($sql, '#__', $startPos);
            if ($ip === false) {
                break;
            }

            $j = strpos($sql, "'", $startPos);
            $k = strpos($sql, '"', $startPos);
            if (($k !== false) && (($k < $j) || ($j === false))) {
                $quoteChar = '"';
                $j = $k;
            } else {
                $quoteChar = "'";
            }

            if ($j === false) {
                $j = $n;
            }

            $literal .= str_replace('#__', $this->tablePrefix, substr($sql, $startPos, $j - $startPos));
            $startPos = $j;

            $j = $startPos + 1;

            if ($j >= $n) {
                break;
            }

            // quote comes first, find end of quote
            while (true) {
                $k = strpos($sql, $quoteChar, $j);
                $escaped = false;
                if ($k === false) {
                    break;
                }
                $l = $k - 1;
                while ($l >= 0 && $sql[$l] == '\\') {
                    $l--;
                    $escaped = !$escaped;
                }
                if ($escaped) {
                    $j = $k + 1;
                    continue;
                }
                break;
            }

            if ($k === false) {
                // error in the query - no end quote; ignore it
                break;
            }

            $literal .= substr($sql, $startPos, $k - $startPos + 1);
            $startPos = $k + 1;
        }

        if ($startPos < $n) {
            $literal .= substr($sql, $startPos, $n - $startPos);
        }

        return $literal;
    }

    /*******************************
     * FETCH
     *******************************/

    /**
     * Fetch the next row as an array indexed both by column name and by number.
     *
     * @return array|null|false  The row, false when there is none left, null without a statement
     */
    protected function fetchRow(): array|false|null
    {
        if ($this->statement) {
            return $this->statement->fetch(FetchMode::MIXED->value);
        }
        return null;
    }

    /**
     * Fetch the next row as a numerically indexed array.
     *
     * @return array|null|false  The row, false when there is none left, null without a statement
     */
    protected function fetchArray(): array|false|null
    {
        if ($this->statement) {
            return $this->statement->fetch(FetchMode::NUMERIC->value);
        }
        return null;
    }

    /**
     * Fetch the next row as an array indexed by column name.
     *
     * @return array|null|false  The row, false when there is none left, null without a statement
     */
    protected function fetchAssoc(): array|false|null
    {
        if ($this->statement) {
            return $this->statement->fetch(FetchMode::ASSOCIATIVE->value);
        }
        return null;
    }

    /**
     * Fetch the next row with the statement's fetch mode (an object of the class set by
     * loadObject() or loadObjectList()).
     *
     * @return object|null|false  The row, false when there is none left, null without a statement
     */
    protected function fetchObject(): object|false|null
    {
        if ($this->statement) {
            return $this->statement->fetch();
        }
        return null;
    }

    /*******************************
     * LOAD QUERY RESULTS
     *******************************/

    /**
     * {@inheritDoc}
     */
    public function loadAssoc(): ?array
    {
        $this->execute();

        $result = null;
        if ($row = $this->fetchAssoc()) {
            $result = $row;
        }

        $this->freeResult();

        return $result;
    }

    /**
     * {@inheritDoc}
     */
    public function loadRow(): ?array
    {
        $this->execute();

        $result = null;
        if ($row = $this->fetchArray()) {
            $result = $row;
        }

        $this->freeResult();

        return $result;
    }

    /**
     * {@inheritDoc}
     */
    public function loadColumn(string|int $column = 0): array
    {
        $this->execute();

        $results = [];
        while ($row = $this->fetchRow()) {
            $results[] = $row[$column];
        }

        $this->freeResult();

        return $results;
    }

    /**
     * {@inheritDoc}
     */
    public function loadResult(): mixed
    {
        $this->execute();

        $result = null;

        // read this execution: loadColumn() would execute the query a second time
        if ($row = $this->fetchRow()) {
            $result = $row[0];
        }

        $this->freeResult();

        return $result;
    }

    /**
     * {@inheritDoc}
     */
    public function loadObject(string $class = \stdClass::class): ?object
    {
        if ($this->statement) {
            $fetchMode = $class === \stdClass::class ? FetchMode::STANDARD_OBJECT->value : FetchMode::CUSTOM_OBJECT->value;

            if ($fetchMode === FetchMode::STANDARD_OBJECT->value) {
                $this->statement->setFetchMode($fetchMode);
            } else {
                $this->statement->setFetchMode($fetchMode, $class);
            }
        }

        $this->execute();

        $result = null;
        if ($object = $this->fetchObject()) {
            $result = $object;
        }

        $this->freeResult();

        return $result;
    }

    /**
     * {@inheritDoc}
     */
    public function loadAssocList(string $key = '', string $column = ''): array
    {
        $this->execute();

        $results = [];
        while ($row = $this->fetchAssoc()) {
            $value = '' !== $column ? ($row[$column] ?? $row) : $row;

            if ('' !== $key) {
                // a NULL key becomes '' (what PHP did silently before 8.5)
                $results[$row[$key] ?? ''] = $value;
            } else {
                $results[] = $value;
            }
        }

        $this->freeResult();

        return $results;
    }

    /**
     * {@inheritDoc}
     */
    public function loadRowList(string $key = ''): array
    {
        $this->execute();

        $results = [];
        while ($row = $this->fetchArray()) {
            if ('' !== $key) {
                $results[$row[$key] ?? ''] = $row;
            } else {
                $results[] = $row;
            }
        }

        $this->freeResult();

        return $results;
    }

    /**
     * {@inheritDoc}
     */
    public function loadObjectList(string $key = '', string $class = \stdClass::class): array
    {
        if ($this->statement) {
            $fetchMode = $class === \stdClass::class ? FetchMode::STANDARD_OBJECT->value : FetchMode::CUSTOM_OBJECT->value;

            if ($fetchMode === FetchMode::STANDARD_OBJECT->value) {
                $this->statement->setFetchMode($fetchMode);
            } else {
                $this->statement->setFetchMode($fetchMode, $class);
            }
        }

        $this->execute();

        $results = [];
        while ($row = $this->fetchObject()) {
            if ('' !== $key) {
                $results[$row->$key ?? ''] = $row;
            } else {
                $results[] = $row;
            }
        }

        $this->freeResult();

        return $results;
    }

    /**
     * {@inheritDoc}
     */
    public function getNumRows(): int
    {
        $this->connect();

        if ($this->statement) {
            return $this->statement->rowCount();
        }

        return 0;
    }

    /**
     * {@inheritDoc}
     */
    public function getAffectedRows(): int
    {
        $this->connect();

        if ($this->statement) {
            return $this->statement->rowCount();
        }

        return 0;
    }

    /**
     * Close the cursor of the current statement so the next query can run.
     *
     * @return void
     */
    protected function freeResult(): void
    {
        $this->executed = false;

        if ($this->statement) {
            $this->statement->closeCursor();
        }
    }

    /*******************************
     * RECORDS QUERY SHORTCUTS
     *******************************/

    /**
     * {@inheritDoc}
     */
    public function recordExists(string $tblName, array $properties, string $selectField = 'id'): bool
    {
        if (empty($properties)) {
            return false;
        }

        $where = [];
        foreach ($properties as $key => $value) {
            $where[] = $this->quoteName((string) $key) . '=' . $this->quoteValue($value);
        }

        // the prefix is swapped before quoting: replacePrefix() leaves "…" alone
        $this->setQuery(
            'SELECT ' . $this->quoteName($selectField)
            . ' FROM ' . $this->quoteName($this->replacePrefix($tblName))
            . ' WHERE ' . implode(' AND ', $where),
        );

        $id = (int) $this->loadResult();

        return $id > 0;
    }

    /*******************************
     * QUOTES
     *******************************/

    /**
     * A quoted string literal. Every string is quoted (2.3.0): the PHP type
     * decides, not the content — a digit string used to go out bare.
     */
    public function quote(string $text, bool $escape = true): string
    {
        if (true === $escape) {
            $text = $this->escape($text);
        }

        return '\'' . $text . '\'';
    }

    /**
     * quote() for a value of any scalar type: a number or a boolean is quoted as its text.
     */
    private function quoteValue(mixed $value): string
    {
        return $this->quote(is_scalar($value) ? (string) $value : $value);
    }

    /**
     * {@inheritDoc}
     */
    public function quoteName(string $name, ?string $as = null): string
    {
        $quotedName = $this->quoteNameStr(explode('.', $name));
        $quotedAs = null !== $as && '' !== $as ? ' AS ' . $this->quoteNameStr([$as]) : '';

        return $quotedName . $quotedAs;
    }

    /**
     * Quote each part of a dotted name, doubling the quote character inside a part.
     *
     * @param  array<string|null>  $strArr  The parts (`['db', 'table']`); a null part is skipped
     * @return string    The quoted parts joined with a dot
     */
    protected function quoteNameStr(array $strArr): string
    {
        $parts = [];
        foreach ($strArr as $part) {
            if (is_null($part)) {
                continue;
            }

            // the quote character inside a name is doubled (standard SQL), so the
            // name cannot close its quotes early; a valid identifier is unchanged
            $parts[] = $this->nameQuote . str_replace($this->nameQuote, $this->nameQuote . $this->nameQuote, $part) . $this->nameQuote;
        }

        return implode('.', $parts);
    }

    /**
     * Shorthand for escape()
     */
    public function e(string $text, bool $extra = false): string
    {
        return $this->escape($text, $extra);
    }

    /**
     * Shorthand for quote()
     */
    public function q(string $text, bool $escape = true): string
    {
        return $this->quote($text, $escape);
    }

    /**
     * Shorthand for quoteName()
     */
    public function qn(string $name, ?string $as = null): string
    {
        return $this->quoteName($name, $as);
    }

    /*******************************
     * SANITIZE
     *******************************/

    /**
     * {@inheritDoc}
     */
    public function escape(string $text, bool $extra = false): string
    {
        // Note: Driver-specific implementations should override this
        // This base implementation provides basic escaping
        if (true === $extra) {
            $text = \addcslashes($text, '%_');
        }

        return $text;
    }

    /**
     * {@inheritDoc}
     */
    public function getNullDate(bool $dateTime = true): string
    {
        return true === $dateTime ? $this->nullDate : substr($this->nullDate, 0, 10);
    }

    /**
     * {@inheritDoc}
     */
    public function isNullDate(string $testDate): bool
    {
        return '' === $testDate || substr($this->nullDate, 0, 10) === substr($testDate, 0, 10);
    }

    /**
     * {@inheritDoc}
     */
    public function valuesToString(array $values): string
    {
        $in = [];
        foreach ($values as $value) {
            $in[] = $this->quoteValue($value);
        }
        return implode(', ', $in);
    }

    /**
     * {@inheritDoc}
     */
    public function currentTimestamp(): string
    {
        return 'CURRENT_TIMESTAMP';
    }

    /**
     * {@inheritDoc}
     */
    public function charLength(string $field): string
    {
        return 'CHAR_LENGTH(' . $field . ')';
    }

    /**
     * {@inheritDoc}
     */
    public function concatenate(array $values, string $separator = ''): string
    {
        if ($separator) {
            return 'CONCAT_WS(' . $this->quote($separator) . ', ' . implode(', ', $values) . ')';
        }
        return 'CONCAT(' . implode(', ', $values) . ')';
    }
}
