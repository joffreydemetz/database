<?php

declare(strict_types=1);

namespace JDZ\Database\Tests\Integration;

use JDZ\Database\Contract\QueryInterface;
use JDZ\Database\Pdo\PdoSqliteDatabase;
use JDZ\Database\Query\SelectQuery;
use JDZ\Database\Query\StringQuery;
use JDZ\Database\Tests\Fixtures\TypedRow;
use JDZ\Database\Tests\Fixtures\UserRow;
use JDZ\Database\Tests\TestCase;

/**
 * The Database base class as the consumers use it, on an in-memory SQLite database
 * (tblprefix "test_"): table prefix, quoting, bound parameters, null dates and the
 * load*() family. Quoted values are run through SQLite, so they are valid SQL, not
 * just the expected strings.
 */
class DatabaseBehaviourTest extends TestCase
{
    private PdoSqliteDatabase $db;

    protected function setUp(): void
    {
        if (!$this->isSqliteAvailable()) {
            $this->markTestSkipped('SQLite PDO driver not available');
        }

        $this->db = new PdoSqliteDatabase($this->getSqliteOptions());
        $this->db->setQuery('CREATE TABLE #__users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, email TEXT, age INTEGER)');
        $this->db->execute();
        $this->db->setQuery("INSERT INTO #__users (name, email, age) VALUES ('Ann', 'ann@example.com', 30), ('Bob', 'bob@example.com', 25), ('Cid', NULL, 41)");
        $this->db->execute();
    }

    protected function tearDown(): void
    {
        $this->db->disconnect();
    }

    private function scalar(string $sql): mixed
    {
        $this->db->setQuery($sql);

        return $this->db->loadResult();
    }

    // ------------------------------------------------------------ table prefix

    public function testThePrefixIsReplacedInTableNames(): void
    {
        $this->assertSame(3, $this->scalar('SELECT COUNT(*) FROM #__users'));
        $this->assertSame(3, $this->scalar('SELECT COUNT(*) FROM test_users'));
    }

    public function testThePrefixIsKeptInsideQuotedStrings(): void
    {
        $this->assertSame('#__kept', $this->scalar("SELECT '#__kept' FROM #__users LIMIT 1"));
        $this->assertSame('#__kept', $this->scalar('SELECT "#__kept" FROM #__users LIMIT 1'));
        $this->assertSame("it's #__kept", $this->scalar("SELECT 'it''s #__kept' FROM #__users LIMIT 1"));
    }

    // ----------------------------------------------------------------- quoting

    public function testQuoteEscapesAndWraps(): void
    {
        $this->assertSame("'O''Reilly'", $this->db->q("O'Reilly"));
        $this->assertSame("'007'", $this->db->q('007'), 'a leading zero is kept as text');
        // 2.3.0 (D6): the PHP type decides, not the content — a digit string is a string
        $this->assertSame("'123'", $this->db->q('123'));
        $this->assertSame("'0'", $this->db->q('0'));
        $this->assertSame("''", $this->db->q(''));
        $this->assertSame("'it's'", $this->db->q("it's", false), 'escape=false wraps only');
        $this->assertSame("O'Reilly", $this->scalar('SELECT ' . $this->db->q("O'Reilly")));
    }

    public function testQuoteNameQuotesEachPart(): void
    {
        $this->assertSame('"users"', $this->db->qn('users'));
        $this->assertSame('"u"."name" AS "n"', $this->db->qn('u.name', 'n'));
        $this->assertSame('Ann', $this->scalar('SELECT ' . $this->db->qn('u.name') . ' FROM #__users AS u ORDER BY u.id LIMIT 1'));
    }

    public function testEscapeWithExtraEscapesLikeWildcards(): void
    {
        $this->assertSame("a''b", $this->db->e("a'b"));
        $this->assertSame('50\%\_off', $this->db->e('50%_off', true));
        $this->assertSame('50%_off', $this->db->e('50%_off'));
    }

    public function testValuesToStringQuotesAList(): void
    {
        $this->assertSame("'Ann', 'O''Reilly'", $this->db->valuesToString(['Ann', "O'Reilly"]));
        $this->assertSame(1, $this->scalar('SELECT COUNT(*) FROM #__users WHERE name IN (' . $this->db->valuesToString(['Ann', "O'Reilly"]) . ')'));
    }

    public function testConcatenateAndCharLengthAreValidSql(): void
    {
        $this->assertSame('Ann-ann@example.com', $this->scalar('SELECT ' . $this->db->concatenate(['name', 'email'], '-') . ' FROM #__users ORDER BY id LIMIT 1'));
        $this->assertSame(3, $this->scalar('SELECT ' . $this->db->charLength('name') . ' FROM #__users ORDER BY id LIMIT 1'));
    }

    // -------------------------------------------------------- bound parameters

    public function testBoundParametersReachTheStatementWithTheirType(): void
    {
        $insert = (new StringQuery('INSERT INTO #__users (name, email, age) VALUES (:name, :email, :age)'))
            ->bindValue(':name', 'Zoé')
            ->bindValue(':email', null, 'null')
            ->bindValue(':age', 42, 'int');
        $this->db->setQuery($insert);
        $this->db->execute();

        $select = (new SelectQuery())->select(['name', 'email', 'age'])->from('#__users')->where('id = :id')->bindValue(':id', $this->db->insertid(), 'int');
        $this->db->setQuery($select);

        $this->assertSame(['name' => 'Zoé', 'email' => null, 'age' => 42], $this->db->loadAssoc());
    }

    // -------------------------------------------------------------- null dates

    public function testNullDates(): void
    {
        $this->assertSame('1970-01-01 00:00:00', $this->db->getNullDate());
        $this->assertSame('1970-01-01', $this->db->getNullDate(false));
        $this->assertTrue($this->db->isNullDate(''));
        $this->assertTrue($this->db->isNullDate('1970-01-01 12:30:00'), 'the date part decides');
        $this->assertFalse($this->db->isNullDate('2024-01-01 00:00:00'));
    }

    // ------------------------------------------------------------- load*()

    public function testLoadAssocAndLoadRowReturnTheFirstRowOrNull(): void
    {
        $this->db->setQuery('SELECT id, name FROM #__users ORDER BY id');
        $this->assertSame(['id' => 1, 'name' => 'Ann'], $this->db->loadAssoc());

        $this->db->setQuery('SELECT id, name FROM #__users ORDER BY id');
        $this->assertSame([1, 'Ann'], $this->db->loadRow());

        $this->db->setQuery('SELECT id FROM #__users WHERE id = 99');
        $this->assertNull($this->db->loadAssoc());
    }

    public function testLoadColumnByIndexOrName(): void
    {
        $this->db->setQuery('SELECT id, name FROM #__users ORDER BY id');
        $this->assertSame([1, 2, 3], $this->db->loadColumn());

        $this->db->setQuery('SELECT id, name FROM #__users ORDER BY id');
        $this->assertSame(['Ann', 'Bob', 'Cid'], $this->db->loadColumn('name'));
    }

    public function testLoadAssocListKeysAndColumns(): void
    {
        $this->db->setQuery('SELECT id, name FROM #__users ORDER BY id');
        $this->assertSame([['id' => 1, 'name' => 'Ann'], ['id' => 2, 'name' => 'Bob'], ['id' => 3, 'name' => 'Cid']], $this->db->loadAssocList());

        $this->db->setQuery('SELECT id, name FROM #__users ORDER BY id');
        $this->assertSame([1 => 'Ann', 2 => 'Bob', 3 => 'Cid'], $this->db->loadAssocList('id', 'name'));

        $this->db->setQuery('SELECT id, name FROM #__users ORDER BY id');
        $this->assertSame(['Ann', 'Bob', 'Cid'], $this->db->loadAssocList('', 'name'));
    }

    public function testLoadRowListIsNumeric(): void
    {
        $this->db->setQuery('SELECT id, name FROM #__users ORDER BY id');
        $this->assertSame([[1, 'Ann'], [2, 'Bob'], [3, 'Cid']], $this->db->loadRowList());
    }

    public function testLoadObjectAndLoadObjectList(): void
    {
        $this->db->setQuery('SELECT id, name, email, age FROM #__users ORDER BY id');
        $row = $this->db->loadObject();
        $this->assertInstanceOf(\stdClass::class, $row);
        $this->assertSame('Ann', $row->name);

        $this->db->setQuery('SELECT id, name, email, age FROM #__users ORDER BY id');
        $row = $this->db->loadObject(UserRow::class);
        $this->assertSame('Ann <ann@example.com>', $row->label());

        $this->db->setQuery('SELECT id, name, email, age FROM #__users ORDER BY id');
        $list = $this->db->loadObjectList('name', UserRow::class);
        $this->assertSame(['Ann', 'Bob', 'Cid'], array_keys($list));
        $this->assertSame('Bob <bob@example.com>', $list['Bob']->label());
    }

    public function testLoadResultIsTheFirstColumnOfTheFirstRow(): void
    {
        $this->assertSame('Ann', $this->scalar('SELECT name, email FROM #__users ORDER BY id'));
        $this->assertNull($this->scalar('SELECT name FROM #__users WHERE id = 99'));
    }

    // ------------------------------------------------- rows and existence

    public function testAffectedRowsAfterAnUpdate(): void
    {
        $this->db->setQuery('UPDATE #__users SET age = age + 1 WHERE age < 35');
        $this->db->execute();

        $this->assertSame(2, $this->db->getAffectedRows());
    }

    public function testRecordExists(): void
    {
        $this->assertTrue($this->db->recordExists('#__users', ['name' => 'Ann']));
        $this->assertTrue($this->db->recordExists('#__users', ['name' => 'Bob', 'age' => '25']));
        $this->assertFalse($this->db->recordExists('#__users', ['name' => "O'Reilly"]));
        $this->assertFalse($this->db->recordExists('#__users', []));
    }

    public function testLoadResultRunsTheQueryOnce(): void
    {
        $id = $this->scalar("INSERT INTO #__users (name) VALUES ('Dan') RETURNING id");

        $this->assertSame(4, $id);
        $this->assertSame(4, $this->scalar('SELECT COUNT(*) FROM #__users'), 'one row inserted, not two');
    }

    // ------------------------------------------------------- 2.4.0 fixes

    public function testKeyedListsKeepARowWhoseKeyIsNull(): void
    {
        $this->db->setQuery('SELECT id, name, email FROM #__users ORDER BY id');
        $this->assertSame(['ann@example.com' => 'Ann', 'bob@example.com' => 'Bob', '' => 'Cid'], $this->db->loadAssocList('email', 'name'));

        $this->db->setQuery('SELECT id, name, email FROM #__users ORDER BY id');
        $this->assertSame(['ann@example.com', 'bob@example.com', ''], array_keys($this->db->loadRowList('2')));

        $this->db->setQuery('SELECT id, name, email FROM #__users ORDER BY id');
        $this->assertSame(['ann@example.com', 'bob@example.com', ''], array_keys($this->db->loadObjectList('email')));
    }

    public function testRecordExistsQuotesTheTableAndTheSelectedColumn(): void
    {
        $this->db->setQuery('CREATE TABLE #__order ("group" INTEGER NOT NULL, name TEXT)');
        $this->db->execute();
        $this->db->setQuery('INSERT INTO #__order ("group", name) VALUES (7, \'Ann\')');
        $this->db->execute();

        $this->assertTrue($this->db->recordExists('#__order', ['name' => 'Ann'], 'group'));
        $this->assertFalse($this->db->recordExists('#__order', ['name' => 'Bob'], 'group'));
    }

    public function testTheTablePrefixDefaultsToEmpty(): void
    {
        $options = $this->getSqliteOptions();
        unset($options['tblprefix']);

        $db = new PdoSqliteDatabase($options);

        $this->assertSame('', $db->tablePrefix);
        $db->disconnect();
    }

    public function testAnyQueryInterfaceCanBeSet(): void
    {
        $query = new class implements QueryInterface {
            public function __toString(): string
            {
                return $this->toString();
            }
            public function toString(): string
            {
                return 'SELECT COUNT(*) FROM #__users';
            }
            public function bindParam(string|int $key, mixed $value, string|int $dataType = 'string', int $maxLength = 0, array $driverOptions = []): static
            {
                return $this;
            }
            public function bindValue(string|int $key, mixed $value, string|int $dataType = 'string'): static
            {
                return $this;
            }
            public function unbind(string|int|array $key): static
            {
                return $this;
            }
            public function bindArray(array $data, string $dataType = 'string'): static
            {
                return $this;
            }
            public function getBounded(): array
            {
                return [];
            }
        };

        $this->db->setQuery($query);

        $this->assertSame($query, $this->db->getQuery());
        $this->assertSame(3, $this->db->loadResult());
    }

    // ------------------------------------------------------------ 3.0.0

    public function testExecuteAnswersTrue(): void
    {
        $this->db->setQuery("UPDATE #__users SET age = 31 WHERE name = 'Ann'");

        $this->assertTrue($this->db->execute());
    }

    public function testNumbersAndBooleansAreQuotedAsText(): void
    {
        $this->assertSame("'1', '2.5', 'x', '1', ''", $this->db->valuesToString([1, 2.5, 'x', true, false]));
        $this->assertTrue($this->db->recordExists('#__users', ['age' => 25, 'name' => 'Bob']));
        $this->assertFalse($this->db->recordExists('#__users', ['age' => 26]));
    }

    public function testAnOffsetWithoutALimitSkipsTheFirstRows(): void
    {
        $this->db->setQuery((new SelectQuery())->select('name')->from('#__users')->order('id')->setLimit(0, 1));

        $this->assertSame(['Bob', 'Cid'], $this->db->loadColumn());
        $this->assertStringEndsWith('LIMIT -1 OFFSET 1', $this->db->lastQueryStr);
    }

    public function testRowsKeyedByTheFirstColumn(): void
    {
        $this->db->setQuery('SELECT id, name FROM #__users ORDER BY id DESC');

        $this->assertSame([3 => [3, 'Cid'], 2 => [2, 'Bob'], 1 => [1, 'Ann']], $this->db->loadRowList('0'));
    }

    public function testATypedRowClassIsFilled(): void
    {
        $this->db->setQuery("SELECT '7' AS id, '12.50' AS price, 1 AS active, 99 AS code, 'n' AS note");

        $this->assertSame([7, 12.5, true, '99', 'n'], $this->db->loadObject(TypedRow::class)->values());
    }

    public function testDisconnectClosesTheConnectionAfterAQuery(): void
    {
        $this->assertSame(3, $this->scalar('SELECT COUNT(*) FROM #__users'));
        $handle = \WeakReference::create((new \ReflectionProperty($this->db, 'sqlConn'))->getValue($this->db));

        $this->db->disconnect();

        $this->assertNull($handle->get(), 'the PDO handle is still held');
        $this->assertFalse($this->db->connected());
        $this->assertSame(0, $this->db->getNumRows());
    }
}
