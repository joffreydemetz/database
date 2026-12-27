<?php

declare(strict_types=1);

namespace JDZ\Database\Tests\Fixtures;

use JDZ\Database\Contract\QueryInterface;
use JDZ\Database\Pdo\PdoDatabase;

/**
 * Shows the SQL a PDO driver would send, without a connection.
 */
class GenericPdoDatabase extends PdoDatabase
{
    public function sql(QueryInterface $query): string
    {
        return $this->renderQuery($query);
    }
}
