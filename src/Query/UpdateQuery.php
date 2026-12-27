<?php

/**
 * @author    Joffrey Demetz <joffrey.demetz@gmail.com>
 * @license   MIT License; <https://opensource.org/licenses/MIT>
 */

declare(strict_types=1);

namespace JDZ\Database\Query;

use JDZ\Database\Contract\LimitQueryInterface;
use JDZ\Database\Contract\WhereQueryInterface;
use JDZ\Database\Query\Query;
use JDZ\Database\Query\JoinClause;
use JDZ\Database\Query\WhereClause;
use JDZ\Database\Query\OrderClause;
use JDZ\Database\Query\LimitClause;

/**
 * UPDATE Query Builder
 *
 * Builds UPDATE queries with support for:
 * - UPDATE table
 * - SET assignments
 * - JOIN operations (for UPDATE with JOIN)
 * - WHERE conditions
 * - ORDER BY
 * - LIMIT
 */
class UpdateQuery extends Query implements WhereQueryInterface, LimitQueryInterface
{
    use WhereClause;
    use JoinClause;
    use OrderClause;
    use LimitClause;

    protected array $tables = [];
    protected bool $ignore = false;
    protected array $set = [];
    /**
     * {@inheritDoc}
     */
    public function toString(string $noLimit = self::NO_LIMIT): string
    {
        $query = 'UPDATE' . ($this->ignore ? ' IGNORE' : '') . ' ' . implode(', ', $this->tables);

        $query .= $this->buildJoinClause();

        if (!empty($this->set)) {
            $query .= PHP_EOL . 'SET ' . implode(", ", $this->set);
        }

        $query .= $this->buildWhereClause();
        $query .= $this->buildOrderClause();
        $query .= $this->buildLimitClause($noLimit);

        return $query;
    }

    /**
     * Set the table(s) to update
     *
     * @param array|string $tables Single table name or array of table names (for UPDATE with JOIN)
     * @param bool $ignore Whether to use UPDATE IGNORE
     */
    public function update(array|string $tables, bool $ignore = false): static
    {
        $this->tables = is_array($tables) ? $tables : [$tables];
        $this->ignore = $ignore;
        return $this;
    }

    /**
     * Set the column assignments
     *
     * @param  array|string  $conditions  One assignment (`a = 1`) or a list of them
     */
    public function set(array|string $conditions): static
    {
        $this->set = array_merge($this->set, is_array($conditions) ? $conditions : [$conditions]);
        return $this;
    }
}
