<?php

declare(strict_types=1);

namespace JDZ\Database\Tests\Unit;

use JDZ\Database\Contract\DatabaseInterface;
use JDZ\Database\Database;
use JDZ\Database\DatabaseFactory;
use JDZ\Database\Exception\DatabaseException;
use JDZ\Database\Mysqli\MysqliDatabase;
use JDZ\Database\Pdo\PdoDatabase;
use JDZ\Database\Pdo\PdoSqliteDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Options read from an environment variable, a YAML file or a DSN arrive as strings or
 * as numbers: the driver takes both.
 */
final class ConnectionOptionsTest extends TestCase
{
    private static function options(DatabaseInterface $db): array
    {
        return (new \ReflectionProperty(Database::class, 'options'))->getValue($db);
    }

    public function testThePortOfADsnQueryStringIsAnInt(): void
    {
        $this->assertSame(3307, self::options(DatabaseFactory::createFromDsn('mysql://u:p@h/d?port=3307'))['port']);
        $this->assertSame(3307, self::options(MysqliDatabase::createFromDsn('mysqli://u:p@h/d?port=3307'))['port']);
    }

    public function testNumericCredentialsAreStrings(): void
    {
        $options = self::options(new PdoDatabase(['host' => 'h', 'dbname' => 2026, 'user' => 12, 'pass' => 1234, 'port' => '3307', 'tblprefix' => 7]));

        $this->assertSame(['2026', '12', '1234', 3307], [$options['dbname'], $options['user'], $options['pass'], $options['port']]);
        $this->assertSame('7', (new PdoDatabase(['dbname' => 'd', 'tblprefix' => 7]))->tablePrefix);
    }

    public static function invalidPortProvider(): array
    {
        return ['a word' => ['abc'], 'a fraction' => ['33.5'], 'an array' => [[3306]]];
    }

    #[DataProvider('invalidPortProvider')]
    public function testAPortThatIsNotANumberIsRefused(mixed $port): void
    {
        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessage('Invalid port');
        new PdoDatabase(['dbname' => 'd', 'port' => $port]);
    }

    public function testAnEmptyPortIsTheDefaultOne(): void
    {
        $this->assertSame(3306, self::options(new PdoDatabase(['dbname' => 'd', 'port' => '']))['port']);
    }

    public function testAMissingDbnameIsADatabaseException(): void
    {
        foreach ([new PdoDatabase([]), new MysqliDatabase([])] as $db) {
            try {
                $db->connect();
                $this->fail('DatabaseException expected');
            } catch (DatabaseException $e) {
                $this->assertSame('Missing dbname', $e->getMessage());
            }
        }

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessage('Missing database file path');
        (new PdoSqliteDatabase([]))->connect();
    }
}
