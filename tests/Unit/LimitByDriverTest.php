<?php

declare(strict_types=1);

namespace JDZ\Database\Tests\Unit;

use JDZ\Database\Contract\LimitQueryInterface;
use JDZ\Database\Contract\QueryInterface;
use JDZ\Database\Query\DeleteQuery;
use JDZ\Database\Query\SelectQuery;
use JDZ\Database\Query\StringQuery;
use JDZ\Database\Query\UnionQuery;
use JDZ\Database\Query\UpdateQuery;
use JDZ\Database\Tests\Fixtures\GenericPdoDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * 3.0.0: an offset without a limit is written the way each server reads it.
 */
final class LimitByDriverTest extends TestCase
{
    public static function driverProvider(): array
    {
        return [
            'mysql' => ['mysql', 'LIMIT 18446744073709551615 OFFSET 20'],
            'pgsql' => ['pgsql', 'OFFSET 20'],
            'sqlite' => ['sqlite', 'LIMIT -1 OFFSET 20'],
        ];
    }

    #[DataProvider('driverProvider')]
    public function testAnOffsetWithoutALimit(string $driver, string $expected): void
    {
        $db = new GenericPdoDatabase(['driver' => $driver, 'dbname' => 'x', 'tblprefix' => 'p_']);
        $query = (new SelectQuery())->select('*')->from('#__t')->order('id')->setLimit(0, 20);

        $this->assertSame(implode(PHP_EOL, ['SELECT *', 'FROM p_t', 'ORDER BY id', $expected]), $db->sql($query));
    }

    #[TestWith(['mysql'])]
    #[TestWith(['pgsql'])]
    #[TestWith(['sqlite'])]
    public function testALimitIsTheSameEverywhere(string $driver): void
    {
        $db = new GenericPdoDatabase(['driver' => $driver, 'dbname' => 'x']);

        $this->assertSame(
            implode(PHP_EOL, ['SELECT *', 'FROM t', 'LIMIT 10 OFFSET 20']),
            $db->sql((new SelectQuery())->select('*')->from('t')->setLimit(10, 20)),
        );
        $this->assertSame(
            implode(PHP_EOL, ['SELECT *', 'FROM t']),
            $db->sql((new SelectQuery())->select('*')->from('t')),
        );
    }

    public static function limitQueryProvider(): array
    {
        return [
            'select' => [(new SelectQuery())->select('*')->from('t')->setLimit(0, 5)],
            'delete' => [(new DeleteQuery())->delete('t')->setLimit(0, 5)],
            'update' => [(new UpdateQuery())->update('t')->set('a = 1')->setLimit(0, 5)],
            'union' => [(new UnionQuery())->addQuery('SELECT 1')->addQuery('SELECT 2')->setLimit(0, 5)],
        ];
    }

    #[DataProvider('limitQueryProvider')]
    public function testEveryBuilderWithALimitFollowsTheDriver(LimitQueryInterface $query): void
    {
        $db = new GenericPdoDatabase(['driver' => 'sqlite', 'dbname' => 'x']);

        $this->assertStringEndsWith(PHP_EOL . 'LIMIT -1 OFFSET 5', $db->sql($query));
        $this->assertStringEndsWith(PHP_EOL . 'LIMIT 18446744073709551615 OFFSET 5', (string) $query);
    }

    public function testAnotherQueryIsSentAsItIs(): void
    {
        $db = new GenericPdoDatabase(['driver' => 'sqlite', 'dbname' => 'x', 'tblprefix' => 'p_']);
        $sql = 'SELECT * FROM #__t LIMIT 18446744073709551615 OFFSET 5';

        $this->assertInstanceOf(QueryInterface::class, new StringQuery($sql));
        $this->assertSame('SELECT * FROM p_t LIMIT 18446744073709551615 OFFSET 5', $db->sql(new StringQuery($sql)));
    }
}
