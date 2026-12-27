<?php

/**
 * @author    Joffrey Demetz <joffrey.demetz@gmail.com>
 * @license   MIT License; <https://opensource.org/licenses/MIT>
 */

declare(strict_types=1);

namespace JDZ\Database\Mysqli;

use JDZ\Database\Exception\ExecutionFailureException;
use JDZ\Database\Exception\PrepareStatementFailureException;
use JDZ\Database\FetchMode;
use JDZ\Database\ParamType;
use JDZ\Database\Contract\StatementInterface;

class MysqliStatement implements StatementInterface
{
    /**
     * Values which have been bound to the statement.
     */
    protected array $bindedValues = [];

    /**
     * Mapping between named parameters and position in query.
     */
    protected array $parameterKeyMapping = [];

    protected array $parameterTypeMapping = [
        'bool'    => 'i',
        'boolean' => 'i',
        'int'     => 'i',
        'integer' => 'i',
        'lob'     => 's',
        'null'    => 's',
        'string'  => 's',
        // PDO constants
        '1'       => 'i',  // PDO::PARAM_INT
        '2'       => 's',  // PDO::PARAM_STR
        '3'       => 's',  // PDO::PARAM_LOB ('b' sends nothing without send_long_data())
        '0'       => 's',  // PDO::PARAM_NULL (bound as a null string)
        '5'       => 'i',  // PDO::PARAM_BOOL
    ];

    /**
     * Column names from the executed statement.
 (false for a query without a result set).
     */
    protected array|false|null $columnNames = null;

    /**
     * The database connection resource.
     */
    protected \mysqli $connection;

    /**
     * The default fetch mode for the statement.
 (a FetchMode value).
     */
    protected int $defaultFetchStyle = FetchMode::MIXED->value;

    /**
     * The SQL as given, with its named parameters.
     */
    protected string $query;

    /**
     * The row class of FetchMode::CUSTOM_OBJECT.
     */
    private string $fetchClass = \stdClass::class;

    /**
     * The constructor arguments of the row class.
     */
    private array $fetchClassArgs = [];

    /**
     * Internal tracking flag to set whether there is a result set available for processing
     */
    private bool $result = false;

    /**
     * Values which have been bound to the rows of each result set.
     */
    protected array $rowBindedValues = [];

    /**
     * The prepared statement.
     */
    protected \mysqli_stmt $statement;

    /**
     * Bound parameter types.
     */
    protected array $typesKeyMapping = [];

    /**
     * @throws  PrepareStatementFailureException
     */
    public function __construct(\mysqli $connection, string $query)
    {
        $this->connection = $connection;
        $this->query = $query;

        $query = $this->prepareParameterKeyMapping($query);

        $statement = $connection->prepare($query);

        if (!$statement) {
            throw new PrepareStatementFailureException($this->connection->error, $this->connection->errno);
        }

        $this->statement = $statement;
    }

    /**
     * Turn the named parameters (`:name`) of a query into `?` placeholders and remember
     * the position of each name; quoted literals are left alone.
     *
     * @param  string  $sql  The SQL with named parameters
     * @return string  The SQL with positional placeholders
     */
    public function prepareParameterKeyMapping(string $sql): string
    {
        $escaped   	= false;
        $startPos  	= 0;
        $quoteChar 	= '';
        $literal    = '';
        $mapping    = [];   // name => every position it takes (a name may be used twice)
        $position   = 0;
        $replace    = [];
        $matches    = [];
        $pattern    = '/([:][a-zA-Z0-9_]+)/';

        if (!preg_match($pattern, $sql, $matches)) {
            return $sql;
        }

        $sql = trim($sql);
        $n = \strlen($sql);

        while ($startPos < $n) {
            if (!preg_match($pattern, $sql, $matches, 0, $startPos)) {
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

            // Search for named prepared parameters and replace it with ? and save its position
            $substring = substr($sql, $startPos, $j - $startPos);

            if (preg_match_all($pattern, $substring, $matches, PREG_PATTERN_ORDER + PREG_OFFSET_CAPTURE)) {
                foreach ($matches[0] as $i => $match) {
                    if ($i === 0) {
                        $literal .= substr($substring, 0, $match[1]);
                    }

                    $mapping[$match[0]][]   = $position++;
                    $endOfPlaceholder       = $match[1] + strlen($match[0]);
                    $beginOfNextPlaceholder = $matches[0][$i + 1][1] ?? strlen($substring);
                    $beginOfNextPlaceholder -= $endOfPlaceholder;
                    $literal                .= '?' . substr($substring, $endOfPlaceholder, $beginOfNextPlaceholder);
                }
            } else {
                $literal .= $substring;
            }

            $startPos = $j;
            $j++;

            if ($j >= $n) {
                break;
            }

            // Quote comes first, find end of quote
            while (true) {
                $k = strpos($sql, $quoteChar, $j);
                $escaped = false;

                if ($k === false) {
                    break;
                }

                $l = $k - 1;

                while ($l >= 0 && $sql[$l] === '\\') {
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
                // Error in the query - no end quote; ignore it
                break;
            }

            $literal .= substr($sql, $startPos, $k - $startPos + 1);
            $startPos = $k + 1;
        }

        if ($startPos < $n) {
            $literal .= substr($sql, $startPos, $n - $startPos);
        }

        $this->parameterKeyMapping = $mapping;

        return $literal;
    }

    /**
     * {@inheritDoc}
     */
    public function bindParam(string|int $parameter, mixed &$variable, string|int|ParamType $dataType = ParamType::STR, ?int $length = null, array $driverOptions = []): bool
    {
        // Normalize parameter key - check if we need to add ':' prefix for named parameters
        $key = $parameter;
        if (is_string($parameter) && !empty($this->parameterKeyMapping)) {
            // If parameter doesn't start with ':' but exists with ':' prefix in mapping, add it
            if ($parameter[0] !== ':' && isset($this->parameterKeyMapping[':' . $parameter])) {
                $key = ':' . $parameter;
            }
        }

        $this->bindedValues[$key] = &$variable;
        $this->typesKeyMapping[$key] = $this->convertParameterType($dataType);

        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function closeCursor(): void
    {
        $this->statement->free_result();
        $this->result = false;
    }

    /**
     * {@inheritDoc}
     */
    public function errorCode(): int
    {
        return $this->statement->errno;
    }

    /**
     * {@inheritDoc}
     */
    public function errorInfo(): string
    {
        return $this->statement->error;
    }

    /**
     * {@inheritDoc}
     */
    public function execute(?array $parameters = null): bool
    {
        if (!empty($this->bindedValues)) {
            $params = [];
            $types  = [];

            if (!empty($this->parameterKeyMapping)) {
                foreach ($this->bindedValues as $key => &$value) {
                    foreach ($this->parameterKeyMapping[$key] as $pos) {
                        $params[$pos] = &$value;
                        $types[$pos]  = $this->typesKeyMapping[$key];
                    }
                }
            } else {
                // keyed by position like the types, so both are sorted alike below
                foreach ($this->bindedValues as $key => &$value) {
                    $params[$key] = &$value;
                    $types[$key] = $this->typesKeyMapping[$key];
                }
            }

            ksort($params);
            ksort($types);

            array_unshift($params, implode('', $types));

            if (!\call_user_func_array([$this->statement, 'bind_param'], $params)) {
                throw new PrepareStatementFailureException($this->statement->error, $this->statement->errno);
            }
        } elseif (null !== $parameters) {
            if (!$this->bindValues($parameters)) {
                throw new PrepareStatementFailureException($this->statement->error, $this->statement->errno);
            }
        }

        try {
            if (!$this->statement->execute()) {
                $e = new ExecutionFailureException($this->statement->error, $this->statement->errno);
                $e->setSql($this->query);
                throw $e;
            }
        } catch (\Throwable $e) {
            throw (new ExecutionFailureException($e->getMessage(), (int) $e->getCode(), $e))
                ->setSql($this->query);
        }

        if (null === $this->columnNames) {
            $meta = $this->statement->result_metadata();

            if ($meta !== false) {
                $columnNames = [];

                foreach ($meta->fetch_fields() as $col) {
                    $columnNames[] = $col->name;
                }

                $meta->free();

                $this->columnNames = $columnNames;
            } else {
                $this->columnNames = false;
            }
        }

        if ($this->columnNames !== false) {
            $this->statement->store_result();

            $this->rowBindedValues = array_fill(0, \count($this->columnNames), null);
            $refs = [];

            foreach ($this->rowBindedValues as $key => &$value) {
                $refs[$key] = &$value;
            }

            if (!\call_user_func_array([$this->statement, 'bind_result'], $refs)) {
                throw new \RuntimeException($this->statement->error, $this->statement->errno);
            }
        }

        $this->result = true;

        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function fetch(?int $fetchStyle = null, int $cursorOffset = 0): mixed
    {
        if (!$this->result) {
            return false;
        }

        $fetchStyle = $fetchStyle ?: $this->defaultFetchStyle;

        if ($fetchStyle === FetchMode::COLUMN->value) {
            return $this->fetchColumn();
        }

        $values = $this->fetchData();

        if ($values === null) {
            return false;
        }

        if ($values === false) {
            throw new \RuntimeException($this->statement->error, $this->statement->errno);
        }

        $mode = FetchMode::tryFrom($fetchStyle);

        switch ($mode) {
            case FetchMode::NUMERIC:
                return $values;

            case FetchMode::ASSOCIATIVE:
                return array_combine($this->columnNames, $values);

            case FetchMode::MIXED:
                $ret = array_combine($this->columnNames, $values);
                $ret += $values;

                return $ret;

            case FetchMode::STANDARD_OBJECT:
                return (object) array_combine($this->columnNames, $values);

            case FetchMode::CUSTOM_OBJECT:
                return $this->hydrate(array_combine($this->columnNames, $values));

            default:
                throw new \InvalidArgumentException(sprintf("Unknown fetch type '%s'", $mode->name ?? $fetchStyle));
        }
    }

    /**
     * One column of the next row.
     *
     * @param  int  $columnIndex  0-based column index
     * @return mixed  The value, null for a missing column, false when there is no row left
     */
    public function fetchColumn(int $columnIndex = 0): mixed
    {
        $row = $this->fetch(FetchMode::NUMERIC->value);

        if (false === $row) {
            return false;
        }

        return $row[$columnIndex] ?? null;
    }

    /**
     * {@inheritDoc}
     */
    public function rowCount(): int
    {
        if (false === $this->columnNames) {
            return (int) $this->statement->affected_rows;
        }

        return (int) $this->statement->num_rows;
    }

    /**
     * Set the default fetch mode.
     *
     * With FetchMode::CUSTOM_OBJECT, $args are the class name and its constructor
     * arguments, as for \PDOStatement::setFetchMode(\PDO::FETCH_CLASS, ...).
     */
    public function setFetchMode(int $fetchMode, mixed ...$args): void
    {
        $this->defaultFetchStyle = $fetchMode;

        if (FetchMode::CUSTOM_OBJECT->value === $fetchMode) {
            $this->fetchClass     = $args[0] ?? \stdClass::class;
            $this->fetchClassArgs = $args[1] ?? [];
        }
    }

    /**
     * Build a row object as \PDO::FETCH_CLASS does: the columns are assigned
     * first, in the class scope, then the constructor runs. The declared properties go
     * through reflection, which converts to the property's type as PDO does (a DECIMAL is
     * read as a string); assigning them here would be a TypeError under strict_types.
     */
    private function hydrate(array $row): object
    {
        $class  = new \ReflectionClass($this->fetchClass);
        $object = $class->newInstanceWithoutConstructor();

        foreach ($row as $name => $value) {
            if ($class->hasProperty($name)) {
                $class->getProperty($name)->setValue($object, $value);
            } else {
                $object->$name = $value;
            }
        }

        if ($constructor = $class->getConstructor()) {
            $constructor->invokeArgs($object, $this->fetchClassArgs);
        }

        return $object;
    }

    private function bindValues(array $values): bool
    {
        $params = [];

        if (!empty($this->parameterKeyMapping)) {
            foreach ($values as $key => &$value) {
                foreach ($this->parameterKeyMapping[$key] as $pos) {
                    $params[$pos] = &$value;
                }
            }

            ksort($params);
        } else {
            foreach ($values as $key => &$value) {
                $params[] = &$value;
            }
        }

        array_unshift($params, str_repeat('s', \count($params)));

        return \call_user_func_array([$this->statement, 'bind_param'], $params);
    }

    private function convertParameterType(string|int|ParamType $type): string
    {
        if ($type instanceof ParamType) {
            $typeValue = $type->value;
        } elseif (is_string($type)) {
            $typeValue = ParamType::fromString($type)->value;
        } else {
            $typeValue = $type;
        }

        // Convert PDO integer constant to MySQLi type string
        if (!isset($this->parameterTypeMapping[$typeValue])) {
            throw new \InvalidArgumentException(sprintf('Unsupported parameter type `%s`', $typeValue));
        }

        return $this->parameterTypeMapping[$typeValue];
    }

    private function fetchData(): array|bool|null
    {
        $return = $this->statement->fetch();

        if (true === $return) {
            $values = [];
            foreach ($this->rowBindedValues as $v) {
                $values[] = $v;
            }
            return $values;
        }

        return $return;
    }
}
