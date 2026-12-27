# Changelog

All notable changes to `jdz/database`. Versions follow [semantic versioning](https://semver.org/).

## 3.0.0 (2026-12-27)

PHP >= 8.5, tested on 8.5 and 8.6. The 2.4 line stays open for fixes on PHP 8.2 to 8.4. How to move: [UPGRADE.md](UPGRADE.md).

- **Changed**: an offset without a limit is written for the server: `LIMIT -1 OFFSET n` on SQLite, `OFFSET n` on PostgreSQL, unchanged on MySQL. 2.x sent the MySQL form everywhere, and SQLite refused it. New `Contract\LimitQueryInterface`.
- **Changed**: return types on every method, in the interfaces too. `execute()` returns `true` (it returned nothing, so `if (!$db->execute())` was always true); a failure is still a `DatabaseException`.
- **Changed**: `tablePrefix`, `nullDate`, `nameQuote`, `dateFormat` and `lastQueryStr` (and `mariadb` on MySQLi) are read-only outside the driver.
- **Removed**: `Database::$limit`, `$offset`, `$errorNum`, `$errorMsg`; the `$glue` argument of `InsertQuery::set()` and `UpdateQuery::set()`, and `$setGlue`.
- **Fixed**: `disconnect()` closes the connection after a query; the last statement kept it open (on Windows a SQLite file could not be deleted).
- **Fixed**: `loadRowList('0')` keys the rows by their first column; the key was ignored.
- **Fixed**: a connection without `dbname` throws the `DatabaseException` it announces; it was a warning and a `TypeError`. A port that is not a number throws a `DatabaseException`.
- `recordExists()` and `valuesToString()` take numbers and booleans explicitly.
- `declare(strict_types=1)` in every file. The options still accept a number for a string (a numeric password) and a string for the port.
- Examples repaired: they printed the result of `execute()` as a row count, and two of them stopped on an error.
- Development: PHPUnit 13, PER-CS formatting.

## 2.4.0 (2026-12-19)

PHP 8.2 to 8.6 compatibility; still `php >=8.2`. Read [UPGRADE.md](UPGRADE.md) for what 3.0.0 changes.

- **Fixed**: `loadAssocList($key)`, `loadRowList($key)` and `loadObjectList($key)` key a row whose key column is NULL with `''` explicitly, as PHP did silently before; PHP 8.5 deprecates `null` as an array offset.
- **Fixed**: `recordExists()` quotes the table and the selected column (`#__` is replaced first), so a reserved word such as `group` works.
- **Fixed**: `loadObject($class)` and `loadObjectList($key, $class)` fill the given class on MySQLi too, as `PDO::FETCH_CLASS` does (columns first, then the constructor); they threw `InvalidArgumentException` before. An unknown fetch mode is reported by name.
- **Fixed**: a `ParamType::LOB` parameter on MySQLi is sent as a string; it was bound as `b` and reached the server empty.
- **Fixed**: a driver built without `tblprefix` uses `''` (it raised a warning, then a `TypeError`).
- **Fixed**: `setQuery()` keeps any `QueryInterface`; the property was typed with the `Query` base class.
- **Fixed**: connection and prepare errors cast the driver's error code to int before wrapping it in a `DatabaseException`.
- `PdoDatabase::insertid()` casts the last insert id to int itself (the other drivers already did).
- `escape()` loses its `is_int()` / `is_float()` branches, dead since `$text` is typed `string`.
- Deprecated (removed in 3.0.0): `Database::$limit`, `$offset`, `$errorNum`, `$errorMsg` (never read); the `$glue` argument of `InsertQuery::set()` and `UpdateQuery::set()` (never used).
- Docblocks on every public and protected method; README corrected (no strict types yet, no connection pooling, no savepoints, MariaDB detection on MySQLi only, `UNION ALL` by default, offset-only `LIMIT` on MySQL only).
- Tests fail on any PHP deprecation (`failOnDeprecation`); run on PHP 8.2 to 8.6.

## 2.3.1 (2026-12-18)

- **Security**: `quoteName()` / `qn()` double the identifier quote character inside a name (`` ` `` on MySQL, `"` on PostgreSQL and SQLite), so a name built from input can no longer close its quotes and run the rest as SQL; every valid identifier comes out unchanged.

## 2.3.0 (2026-10-11)

See *Upgrading to 2.3.0* in the README. LIMIT on its own line and offset-only kept; a changed WHERE glue throws; `quote()` quotes every string; union sub-queries keep their lines; PostgreSQL escaping without backslash doubling; `getTableCreate()` throws on a missing table (and on PostgreSQL); `sqlModes` applied by the PDO MySQL driver; profiles as objects on both drivers; alias-aware `isDriverAvailable()`; PostgreSQL socket as `host=`.

## 2.2.2 (2026-10-10)

- The factory reads `pdo_mysql://` and `pdo_pgsql://` DSNs, SQLite DSN query options and an upper-case driver name.
- MySQLi wraps connection failures, defaults host and port, binds positional values by position, connects before locking, runs transactions on the connection; a named parameter may be used twice; NULL and BOOL parameter types map correctly.
- `PdoDatabase::escape()` writes NUL and Ctrl-Z as `\0` and `\Z`, and honours `$extra`.
- A query on a connection the server dropped reconnects once and runs again (it recursed until memory ran out).
- `loadResult()` runs its query once.

## 2.2.1 (2026-08-05)

- `e()`, `q()`, `qn()` shortcuts; `createFromDsn()` named constructor on the drivers.

## 2.2.0 (2026-08-03)

- `WhereQueryInterface`; contract tests.

## 2.1.0 (2026-06-19)

- Doctrine-style DSN string configuration (`dsn` option, `DatabaseFactory::createFromDsn()`).

## 2.0.5 (2026-04-09)

- PHPUnit 11; bug fixes.

## 2.0.4 (2026-02-27)

- Contracts (`DatabaseInterface`, `ConnectionInterface`, `StatementInterface`, `QueryInterface`).

## 2.0.2 (2026-02-10), 2.0.3 (2026-02-10)

- Test bootstrap; SQLite without user or password; fixes.

## 2.0.1 (2026-01-01)

- `Query::__toString()`.

## 2.0.0 (2025-12-30)

- Rewrite: one query builder per statement (`SelectQuery`, `InsertQuery`, `UpdateQuery`, `DeleteQuery`, `UnionQuery`, `StringQuery`), PDO MySQL / PostgreSQL / SQLite and MySQLi drivers behind one interface.

## 1.0.0 to 1.0.4 (2024-12-13 to 2025-07-08)

- First releases: `INSERT IGNORE`, `bindValue()` on statements, fixes.
