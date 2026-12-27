<?php

/**
 * @author    Joffrey Demetz <joffrey.demetz@gmail.com>
 * @license   MIT License; <https://opensource.org/licenses/MIT>
 */

declare(strict_types=1);

namespace JDZ\Database;

use JDZ\Database\Contract\ConnectionInterface;
use JDZ\Database\Exception\DatabaseException;

abstract class Connection implements ConnectionInterface
{
    public string $host = 'localhost';
    public string $dbname;
    public string $user;
    public string $pass;
    public int $port = 0;
    public string $socket = '';
    public string $charset = 'utf8';

    protected mixed $connection = null;

    /**
     * @param  string  $host    Server host (or socket path, driver-dependent)
     * @param  string  $dbname  Database name (the file path for SQLite)
     * @param  string  $user    User name
     * @param  string  $pass    Password
     */
    public function __construct(string $host, string $dbname, string $user = '', string $pass = '')
    {
        $this->checkIfDriverAvailable();

        $this->host = $host;
        $this->dbname = $dbname;
        $this->user = $user;
        $this->pass = $pass;

        if ('' === $this->dbname) {
            throw new DatabaseException('Missing dbname');
        }
    }
}
