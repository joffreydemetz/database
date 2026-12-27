<?php

declare(strict_types=1);

namespace JDZ\Database\Tests\Unit;

use JDZ\Database\Contract\DatabaseInterface;
use JDZ\Database\Mysqli\MysqliDatabase;
use JDZ\Database\Pdo\PdoDatabase;
use JDZ\Database\Pdo\PdoPostgresqlDatabase;
use JDZ\Database\Pdo\PdoSqliteDatabase;
use JDZ\Database\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * quoteName() on every driver, without a connection: an identifier quote
 * inside a name is doubled (standard SQL), so the name cannot end early and
 * let the rest of it run as SQL. Valid identifiers come out unchanged.
 */
class QuoteNameTest extends TestCase
{
    public static function drivers(): array
    {
        return [
            'mysqli' => [static fn() => MysqliDatabase::createFromDsn('mysqli://root@db.example/app'), '`'],
            'pdo mysql' => [static fn() => PdoDatabase::createFromDsn('mysql://root@db.example/app'), '`'],
            'pdo pgsql' => [static fn() => PdoPostgresqlDatabase::createFromDsn('postgres://app@db.example/app'), '"'],
            'pdo sqlite' => [static fn() => PdoSqliteDatabase::createFromDsn('sqlite://:memory:'), null],
        ];
    }

    private static function quote(DatabaseInterface $db, ?string $expected): string
    {
        $q = $db->nameQuote;

        if (null !== $expected) {
            self::assertSame($expected, $q);
        }

        return $q;
    }

    #[DataProvider('drivers')]
    public function testAValidIdentifierIsUnchanged(\Closure $make, ?string $expected): void
    {
        $db = $make();
        $q = self::quote($db, $expected);

        $this->assertSame($q . 'users' . $q, $db->quoteName('users'));
        $this->assertSame($q . 'u' . $q . '.' . $q . 'name' . $q . ' AS ' . $q . 'n' . $q, $db->quoteName('u.name', 'n'));
    }

    #[DataProvider('drivers')]
    public function testAnEmbeddedQuoteIsDoubled(\Closure $make, ?string $expected): void
    {
        $db = $make();
        $q = self::quote($db, $expected);

        $this->assertSame($q . 'a' . $q . $q . 'b' . $q, $db->quoteName('a' . $q . 'b'));
        $this->assertSame(
            $q . 'id' . $q . $q . ' FROM x; --' . $q . ' AS ' . $q . 'y' . $q . $q . $q,
            $db->quoteName('id' . $q . ' FROM x; --', 'y' . $q),
        );
    }
}
