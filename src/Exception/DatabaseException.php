<?php

/**
 * @author    Joffrey Demetz <joffrey.demetz@gmail.com>
 * @license   MIT License; <https://opensource.org/licenses/MIT>
 */

declare(strict_types=1);

namespace JDZ\Database\Exception;

class DatabaseException extends \RuntimeException
{
    protected string $sql = '';

    /**
     * Attach the SQL that failed.
     *
     * @param  string  $sql  The SQL text
     * @return $this
     */
    public function setSql(string $sql): static
    {
        $this->sql = $sql;
        return $this;
    }

    /**
     * The SQL that failed, or '' when none was attached.
     */
    public function getSql(): string
    {
        return $this->sql;
    }
}
