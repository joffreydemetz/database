<?php

/**
 * @author    Joffrey Demetz <joffrey.demetz@gmail.com>
 * @license   MIT License; <https://opensource.org/licenses/MIT>
 */

declare(strict_types=1);

namespace JDZ\Database\Contract;

/**
 * Limit Query Interface
 *
 * Defines the contract for query objects carrying a LIMIT / OFFSET clause. The servers
 * do not write "every row after the first n" the same way: the driver gives its own form.
 */
interface LimitQueryInterface extends QueryInterface
{
    /**
     * "No limit" in front of an OFFSET, as MySQL writes it (what a string cast gives)
     */
    public const string NO_LIMIT = 'LIMIT 18446744073709551615';

    /**
     * Set query limit and offset
     *
     * @param int $limit Maximum number of rows to return (0 for no limit)
     * @param int $offset Number of rows to skip
     * @return static
     */
    public function setLimit(int $limit = 0, int $offset = 0): static;

    /**
     * Convert the query to a SQL string
     *
     * @param string $noLimit What goes in front of an OFFSET without a limit ('' for nothing)
     * @return string The SQL query string
     */
    public function toString(string $noLimit = self::NO_LIMIT): string;
}
