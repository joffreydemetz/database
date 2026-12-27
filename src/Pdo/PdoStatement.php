<?php

/**
 * @author    Joffrey Demetz <joffrey.demetz@gmail.com>
 * @license   MIT License; <https://opensource.org/licenses/MIT>
 */

declare(strict_types=1);

namespace JDZ\Database\Pdo;

use JDZ\Database\ParamType;
use JDZ\Database\Contract\StatementInterface;
use JDZ\Database\Exception\ExecutionFailureException;

class PdoStatement implements StatementInterface
{
    protected \PDOStatement $pdoStatement;

    /**
     * @param  \PDOStatement  $pdoStatement  The prepared statement to wrap
     */
    public function __construct(\PDOStatement $pdoStatement)
    {
        $this->pdoStatement = $pdoStatement;
    }

    /**
     * {@inheritDoc}
     */
    public function bindParam(string|int $parameter, mixed &$variable, string|int|ParamType $dataType = ParamType::STR, ?int $maxLength = null, ?array $driverOptions = null): bool
    {
        $type = $this->convertParameterType($dataType);
        $extraParameters = \array_slice(\func_get_args(), 3);

        if (count($extraParameters) !== 0) {
            $extraParameters[0] = $extraParameters[0] ?? 0;
        }

        return $this->pdoStatement->bindParam($parameter, $variable, $type, ...$extraParameters);
    }

    /**
     * Bind a value to a parameter.
     *
     * @param  string|int            $parameter  The parameter name (`:name`) or 1-based position
     * @param  mixed                 $value      The value
     * @param  string|int|ParamType  $dataType   The bind type
     * @return bool  True on success
     */
    public function bindValue(string|int $parameter, mixed $value, string|int|ParamType $dataType = ParamType::STR): bool
    {
        $type = $this->convertParameterType($dataType);

        return $this->pdoStatement->bindValue($parameter, $value, $type);
    }

    /**
     * {@inheritDoc}
     */
    public function closeCursor(): void
    {
        $this->pdoStatement->closeCursor();
    }

    /**
     * {@inheritDoc}
     */
    public function errorCode(): int
    {
        return (int) $this->pdoStatement->errorCode();
    }

    /**
     * {@inheritDoc}
     */
    public function errorInfo(): string
    {
        $error = $this->pdoStatement->errorInfo();

        list($sqlState, $errorCode, $errorMessage) = $error;

        if ($errorMessage) {
            return (string) $errorMessage;
        }

        return (string) $sqlState;
    }

    /**
     * The SQL the statement was prepared from.
     */
    public function queryString(): string
    {
        return $this->pdoStatement->queryString;
    }

    /**
     * Print the prepared SQL and its bound parameters (\PDOStatement::debugDumpParams()).
     *
     * @return void
     */
    public function debugDumpParams(): void
    {
        $this->pdoStatement->debugDumpParams();
    }

    /**
     * {@inheritDoc}
     */
    public function execute(?array $parameters = null): bool
    {
        try {
            return $this->pdoStatement->execute($parameters);
        } catch (\PDOException $e) {
            throw new ExecutionFailureException(
                $e->getMessage(),
                (int) $e->getCode(),
                $e,
            );
        }
    }

    /**
     * {@inheritDoc}
     */
    public function fetch(?int $fetchStyle = null, int $cursorOffset = 0): mixed
    {
        if (null === $fetchStyle) {
            return $this->pdoStatement->fetch();
        }

        return $this->pdoStatement->fetch($fetchStyle, $cursorOffset);
    }

    /**
     * {@inheritDoc}
     */
    public function rowCount(): int
    {
        return $this->pdoStatement->rowCount();
    }

    /**
     * {@inheritDoc}
     */
    public function setFetchMode(int $fetchMode, mixed ...$args): void
    {
        $this->pdoStatement->setFetchMode($fetchMode, ...$args);
    }

    private function convertParameterType(string|int|ParamType $type): int
    {
        if ($type instanceof ParamType) {
            return $type->value;
        }

        if (is_int($type)) {
            return $type;
        }

        // Convert string to ParamType enum
        return ParamType::fromString($type)->value;
    }
}
