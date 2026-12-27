<?php

declare(strict_types=1);

namespace JDZ\Database\Tests\Unit;

use JDZ\Database\Contract\ConnectionInterface;
use JDZ\Database\Contract\DatabaseInterface;
use JDZ\Database\Contract\StatementInterface;
use JDZ\Database\Database;
use JDZ\Database\Mysqli\MysqliConnection;
use JDZ\Database\Mysqli\MysqliDatabase;
use JDZ\Database\Mysqli\MysqliStatement;
use JDZ\Database\Pdo\PdoConnection;
use JDZ\Database\Pdo\PdoDatabase;
use JDZ\Database\Pdo\PdoPostgresqlDatabase;
use JDZ\Database\Pdo\PdoSqliteConnection;
use JDZ\Database\Pdo\PdoSqliteDatabase;
use JDZ\Database\Pdo\PdoStatement;
use JDZ\Database\Query\InsertQuery;
use JDZ\Database\Query\UpdateQuery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What 3.0.0 changed in the declarations.
 */
final class ApiTypesTest extends TestCase
{
    public static function classProvider(): array
    {
        $classes = [
            DatabaseInterface::class, StatementInterface::class, ConnectionInterface::class,
            Database::class, PdoDatabase::class, PdoPostgresqlDatabase::class, PdoSqliteDatabase::class, MysqliDatabase::class,
            PdoConnection::class, PdoSqliteConnection::class, MysqliConnection::class, PdoStatement::class, MysqliStatement::class,
        ];

        return array_combine($classes, array_map(static fn(string $class): array => [$class], $classes));
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('classProvider')]
    public function testEveryMethodDeclaresItsTypes(string $class): void
    {
        $missing = [];
        foreach ((new \ReflectionClass($class))->getMethods() as $method) {
            if (!in_array($method->getName(), ['__construct', '__destruct'], true) && !$method->hasReturnType()) {
                $missing[] = $method->getName() . '()';
            }
            foreach ($method->getParameters() as $parameter) {
                if (!$parameter->hasType()) {
                    $missing[] = $method->getName() . '($' . $parameter->getName() . ')';
                }
            }
        }
        foreach ((new \ReflectionClass($class))->getProperties() as $property) {
            if (!$property->hasType()) {
                $missing[] = '$' . $property->getName();
            }
        }

        $this->assertSame([], $missing);
    }

    public function testTheDeadStateIsGone(): void
    {
        foreach (['limit', 'offset', 'errorNum', 'errorMsg'] as $property) {
            $this->assertFalse(property_exists(Database::class, $property), $property);
        }
        foreach ([InsertQuery::class, UpdateQuery::class] as $class) {
            $this->assertFalse(property_exists($class, 'setGlue'), $class);
            $this->assertCount(1, (new \ReflectionMethod($class, 'set'))->getParameters(), $class);
        }
    }

    public static function readOnlyOutsideProvider(): array
    {
        return [
            ['tablePrefix', 'p_'],
            ['nullDate', '1970-01-01 00:00:00'],
            ['nameQuote', '"'],
            ['dateFormat', 'Y-m-d H:i:s'],
            ['lastQueryStr', ''],
        ];
    }

    #[DataProvider('readOnlyOutsideProvider')]
    public function testThePublicPropertiesAreReadOnlyOutsideTheDriver(string $property, string $value): void
    {
        $db = new PdoSqliteDatabase(['dbname' => ':memory:', 'tblprefix' => 'p_']);

        $this->assertSame($value, $db->$property);
        $this->expectException(\Error::class);
        $this->expectExceptionMessage('Cannot modify protected(set) property');
        $db->$property = 'x';
    }
}
