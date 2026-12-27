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
 * DELETE Query Builder
 *
 * Builds DELETE queries with support for:
 * - DELETE FROM table
 * - JOIN operations (for DELETE with JOIN)
 * - WHERE conditions
 * - ORDER BY
 * - LIMIT
 */
class DeleteQuery extends Query implements WhereQueryInterface, LimitQueryInterface
{
    use WhereClause;
    use JoinClause;
    use OrderClause;
    use LimitClause;

    protected array $from = [];

    /**
     * {@inheritDoc}
     */
    public function toString(string $noLimit = self::NO_LIMIT): string
    {
        $query = 'DELETE';

        if (!empty($this->from)) {
            $query .= PHP_EOL . 'FROM ' . implode(', ', $this->from);
        }

        $query .= $this->buildJoinClause();
        $query .= $this->buildWhereClause();
        $query .= $this->buildOrderClause();
        $query .= $this->buildLimitClause($noLimit);

        return $query;
    }

    /**
     * Set the table to delete from
     */
    public function delete(string $table): static
    {
        $this->from($table);
        return $this;
    }

    /**
     * Set the FROM table
     */
    public function from(array|string $tables): static
    {
        $this->from = array_merge($this->from, is_array($tables) ? $tables : [$tables]);
        return $this;
    }
}
