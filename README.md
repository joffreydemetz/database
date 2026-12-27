# JDZ Database

A developer-friendly database abstraction layer for PHP 8.5+ applications.

**Unified Interface** - Write once, run anywhere. Switch between MySQL, PostgreSQL, and SQLite without changing your code.

**Type-Safe** - Strict types, typed properties and return types everywhere, enums for the fetch modes and the parameter types.

**Developer-Friendly** - Fluent query builder, intuitive methods, and comprehensive error handling make database operations straightforward.

**Production-Ready** - Thoroughly tested with 200+ unit and integration tests covering all drivers and features.

**Flexible** - Use query builders for type safety or raw SQL when you need full control. Mix and match as needed.

## Installation

```bash
composer require jdz/database
```

## Requirements
- PHP 8.5 or higher, tested on 8.5 and 8.6. On PHP 8.2 to 8.4, use the 2.4 line (`^2.4`), which still gets fixes: see [UPGRADE.md](UPGRADE.md).

**Required Extensions (install as needed)**
- `ext-pdo` - PDO extension (core requirement for PDO-based drivers)
- `ext-pdo_mysql` - For MySQL/MariaDB via PDO
- `ext-pdo_pgsql` - For PostgreSQL support
- `ext-pdo_sqlite` - For SQLite support (usually built-in)
- `ext-mysqli` - For MySQL/MariaDB via MySQLi native driver

**Check Available Drivers:**
The library includes methods to detect which drivers are available on your system.

## Configuration Options

### DSN String (recommended)

Instead of spelling out every connection field, pass a single Doctrine-style DSN
string via the `dsn` key (or `DatabaseFactory::createFromDsn()`):

```php
use JDZ\Database\DatabaseFactory;

// Inline via create()
$db = DatabaseFactory::create([
    'dsn'       => 'mysql://user:password@localhost:3306/mydb?charset=utf8mb4',
    'tblprefix' => 'app_',
]);

// Or the dedicated helper
$db = DatabaseFactory::createFromDsn('pgsql://user:password@localhost:5432/mydb');

// Or as a named constructor on a concrete driver class (returns that class,
// so it also works on your own driver subclasses)
$db = PdoDatabase::createFromDsn('mysql://user:password@localhost:3306/mydb', ['tblprefix' => 'app_']);
```

**DSN format:** `driver://user:pass@host:port/dbname?charset=...&socket=...`

Supported schemes (and aliases):

| Scheme(s) | Resolves to |
|---|---|
| `mysql`, `pdo-mysql`, `pdo_mysql`, `mysql2` | MySQL (PDO) |
| `mysqli`, `mariadb` | MySQL/MariaDB (native MySQLi) |
| `pgsql`, `pdo-pgsql`, `postgresql`, `postgres` | PostgreSQL (PDO) |
| `sqlite`, `sqlite3`, `pdo-sqlite` | SQLite (PDO) |

```text
mysql://root:secret@localhost:3306/app?charset=utf8mb4
pgsql://user:secret@db.example.com:5432/app
sqlite:///var/data/app.sqlite     # absolute file path
sqlite:///:memory:                # in-memory database
```

Notes:
- Explicit options passed alongside a DSN **override** the parsed values.
- Credentials are URL-decoded — percent-encode reserved characters in passwords
  (e.g. `p@ss` → `p%40ss`).
- Query-string parameters (`?charset=...`, `?socket=...`) are merged into the config.

In `config.php`, setting `database.dsn` makes it win over the per-driver blocks;
leave it empty to fall back to the explicit `driver` + nested config.

### Common Options
- **dsn** - Doctrine-style DSN string (see above); when set it supplies the other options
- **driver** - Database type: mysql, mysqli, pgsql, sqlite, mariadb
- **tblprefix** - Table prefix for `#__` replacement (default: empty string)
- **driverOptions** - PDO-specific options array

### Connection Options (MySQL, PostgreSQL)
- **host** - Database server hostname (default: localhost)
- **port** - Server port (default: 3306 for MySQL, 5432 for PostgreSQL). A string holding a number is accepted (environment variable, DSN query string)
- **dbname** - Database name to connect to
- **user** - Database username
- **pass** - Database password
- **charset** - Character encoding (default: utf8mb4 for MySQL, utf8 for others)
- **socket** - Unix socket path (alternative to host/port)

### SQLite Options
- **dbname** - Database file path or `:memory:` for in-memory database

### MySQL Options (PDO and MySQLi)
- **sqlModes** - Array of SQL modes set on the session at connect time. Default on both drivers:
  `STRICT_TRANS_TABLES, ERROR_FOR_DIVISION_BY_ZERO, NO_ENGINE_SUBSTITUTION` (an empty array means the
  default; since 2.3.0 the PDO driver applies them too — it used to leave the server's own modes).

The options are read once, by the constructor. `tablePrefix`, `nullDate`, `nameQuote`, `dateFormat` and
`lastQueryStr` can be read on the driver, not written.

## Supported Database Drivers

### PDO-Based Drivers
- **MySQL 5.7+** - Via PDO MySQL driver with full MySQL 8.0 support
- **MariaDB 10.3+** - Via PDO MySQL driver (the MySQLi driver detects MariaDB: `MysqliDatabase::$mariadb`)
- **PostgreSQL 12+** - Via PDO PostgreSQL driver with PostgreSQL-specific features
- **SQLite 3+** - Via PDO SQLite driver for file-based and in-memory databases

### Native Drivers
- **MySQLi** - Native MySQL/MariaDB driver offering MySQL-specific optimizations like profiling and table locking

All drivers share the same interface, making it easy to switch between them or support multiple databases in the same application.

## Core Features

### Database Operations
- **Connection Management** - Lazy connection, one reconnection when the server dropped it; one connection per instance  
- **CRUD Operations** - Full support for Create, Read, Update, Delete with intuitive methods  
- **Transaction Support** - BEGIN, COMMIT, ROLLBACK  
- **Prepared Statements** - Automatic SQL injection protection through parameter binding  
- **Multiple Result Formats** - Load as objects, arrays, single values, or custom classes  

### Query Building
- **SelectQuery** - Build SELECT statements with WHERE, JOIN, GROUP BY, HAVING, ORDER BY, LIMIT  
- **InsertQuery** - INSERT with VALUES or SET syntax, INSERT IGNORE, multiple row insertion  
- **UpdateQuery** - UPDATE with SET, WHERE, JOIN, ORDER BY, LIMIT  
- **DeleteQuery** - DELETE with WHERE, JOIN, ORDER BY, LIMIT  
- **UnionQuery** - Combine queries with UNION ALL (the default) or UNION DISTINCT  
- **StringQuery** - Use raw SQL with parameter binding when needed  

### Advanced Features
- **Table Prefix Replacement** - Automatically replace `#__` placeholder with configured prefix  
- **Driver Factory** - Create database instances from arrays or DSN strings  
- **Database Introspection** - List tables, get columns, check existence  
- **Type-Safe Enums** - FetchMode and ParamType enums for better IDE support  
- **Error Handling** - Comprehensive exceptions for debugging  
- **Metadata Access** - Database version, collation, table structures

## How It Works

### Database Factory Pattern
The library uses a factory pattern to create database instances. You can instantiate databases from configuration arrays or DSN strings, with automatic driver selection based on your environment. The factory also provides methods to check available drivers on your system.

### Query Builder Architecture
Instead of writing raw SQL strings, you can use dedicated query builder classes. Each query type (SELECT, INSERT, UPDATE, DELETE, UNION) has its own builder with methods corresponding to SQL clauses. Builders use method chaining for a fluent interface and maintain type safety through PHP's type system.

Two contracts sit under this. `QueryInterface` is the executable-statement contract — SQL text plus parameter bindings, and `Stringable` — which is exactly what `setQuery()` consumes; every builder satisfies it. `WhereQueryInterface` narrows that to the builders carrying a WHERE clause (`SelectQuery`, `UpdateQuery`, `DeleteQuery`), and is the hint to use for helpers that only append conditions to a statement they were handed. The remaining fluent verbs (`select`, `from`, `join`, `order`, `setLimit`, …) stay class-level on purpose — the contracts describe what a statement *is*, not the whole builder surface.

### Connection Management
Database connections are lazy-loaded and managed automatically. The library handles connection state, automatic reconnection on failure, and proper resource cleanup. You can check connection status, manually connect/disconnect, and manage multiple database connections simultaneously.

### Parameter Binding
All queries support parameter binding to prevent SQL injection. Named parameters (`:name`) and typed parameters are supported. The ParamType enum provides type hints (INT, STR, BOOL, NULL, LOB) for proper data handling across different database engines.

### Data Loading Methods
Results can be loaded in various formats:
- **loadObject()** - Single row as standard object or custom class instance
- **loadObjectList()** - Multiple rows as array of objects, optionally keyed by column
- **loadAssoc()** - Single row as associative array
- **loadAssocList()** - Multiple rows as associative arrays
- **loadRowList()** - Multiple rows as numeric arrays
- **loadColumn()** - Single column values as array
- **loadResult()** - Single scalar value (useful for COUNT, SUM, etc.)

The lists take an optional key column (`loadAssocList('id')`): each row is stored under its value in
that column, so rows sharing a value overwrite each other, and a NULL value gives the key `''`.
`loadObject()` and `loadObjectList()` take a class name and fill it on every driver (MySQLi since
2.4.0), as `PDO::FETCH_CLASS` does: the columns first, then the constructor.

### Table Prefix System
Use `#__` as a placeholder in table names, which gets replaced with your configured prefix. This allows writing portable code that works across different installations with different prefixes.

## Query Builders

***SelectQuery*** Builds SELECT statements with full SQL feature support. Chain methods to add columns, specify tables, add WHERE conditions, JOIN other tables, group results, filter groups with HAVING, order results, and limit/offset for pagination. Supports complex nested queries and all JOIN types (INNER, LEFT, RIGHT, CROSS).

***InsertQuery*** Constructs INSERT statements supporting two syntaxes: VALUES (traditional column/value pairs) and SET (key=value pairs). Handles single or multiple row insertion, INSERT IGNORE for duplicate handling, and parameter binding for all values. Returns insert ID after execution.

***UpdateQuery*** Builds UPDATE statements with SET clause for field updates. Supports WHERE conditions for targeting specific rows, JOIN for updating based on related tables, ORDER BY for controlling update order, and LIMIT for restricting update count. All values support parameter binding.

***DeleteQuery*** Creates DELETE statements with WHERE conditions for row targeting, JOIN support for deleting based on related tables, ORDER BY for deletion order control, and LIMIT for restricting deletion count. Ensures safe deletions through parameter binding.

***Offset without a limit*** `setLimit(0, 20)` skips the first 20 rows. The driver writes it for its server:
`LIMIT 18446744073709551615 OFFSET 20` on MySQL and MariaDB, `LIMIT -1 OFFSET 20` on SQLite, `OFFSET 20` on
PostgreSQL. A query cast to a string (a sub-query you place yourself) has the MySQL form.

***UnionQuery*** Combines multiple SELECT queries using UNION (remove duplicates) or UNION ALL (keep duplicates). Each subquery can be a SelectQuery object or raw SQL string. Supports ORDER BY and LIMIT on the combined result set. Useful for merging data from multiple tables or queries.

***StringQuery*** Wraps raw SQL strings when you need full control. Still supports parameter binding for security. Useful for complex queries, database-specific features, or when query builders don't cover your use case. Integrates seamlessly with the database instance.

## Database Introspection

The library provides methods to inspect database structure and metadata:

**Table Operations**
- List all tables in the database
- Check if a table exists before operations
- Drop tables with CASCADE support (PostgreSQL)
- Truncate tables to remove all data
- Rename tables (driver-dependent)
- Get CREATE TABLE statement (MySQL/MariaDB)

**Column Information**
- List all columns in a table
- Get column data types and properties
- Check for specific columns before queries

**Database Metadata**
- Database version (MySQL 8.0.34, PostgreSQL 15.2, etc.)
- Character set and collation information
- Database name and connection details

## Transaction Handling

Transactions ensure data consistency across multiple operations. Start a transaction with `transactionStart()`, execute your queries, then either `transactionCommit()` to save changes or `transactionRollback()` to undo them.

## Examples

The `examples/` directory contains comprehensive, runnable examples demonstrating all library features.

### Run examples

```bash
# Run all examples (requires the configured databases to be reachable)
composer examples

# Or run directly
php examples/run.php

# Run individual examples
php examples/query_builder_example.php
php examples/factory_example.php
php examples/mysql_example.php
php examples/postgresql_example.php
php examples/sqlite_example.php
```

### Notes

- All examples use `#__` table prefix (replaced with `app_` by default)
- Examples automatically clean up created tables
- SQLite files are created in examples/ directory
- SQLite examples run out of the box; MySQL/PostgreSQL examples need a reachable server with the credentials in `config.php`

## Testing

The library includes a comprehensive test suite with 200+ unit and integration tests covering all drivers and features.

### Running Tests

```bash
# Run the full test suite
composer test
# Or
composer phpunit
# Or
vendor/bin/phpunit --colors=always

# Run unit tests only (fast, no database needed)
vendor/bin/phpunit --testsuite Unit

# Run integration tests (requires databases)
vendor/bin/phpunit --testsuite Integration

# Run specific test file
vendor/bin/phpunit tests/Unit/DatabaseFactoryTest.php
vendor/bin/phpunit tests/Integration/PdoSqliteDatabaseTest.php
```

Unit tests and the SQLite integration tests run with no setup. MySQL and PostgreSQL integration tests are skipped automatically unless a server with the configured credentials is reachable.

### Test Coverage

**Unit Tests** (no database required)
- **DatabaseFactoryTest** - Factory pattern and driver creation
- **FetchModeTest** - FetchMode enum validation
- **ParamTypeTest** - ParamType enum with fromString() conversion

**Query Builder Tests**
- **SelectQueryTest** - SELECT with WHERE, JOIN, GROUP BY, HAVING, ORDER BY, LIMIT
- **InsertQueryTest** - INSERT with columns/values, SET syntax, IGNORE modifier
- **UpdateQueryTest** - UPDATE with SET, WHERE, JOIN, ORDER BY, LIMIT
- **DeleteQueryTest** - DELETE with WHERE, JOIN, ORDER BY, LIMIT
- **UnionQueryTest** - UNION ALL, UNION DISTINCT, ORDER BY, LIMIT
- **StringQueryTest** - Raw SQL with parameter binding
**Integration Tests** (automatically skip if driver unavailable)
- **PdoDatabaseTest** - MySQL/MariaDB via PDO driver
- **MysqliDatabaseTest** - MySQL/MariaDB via MySQLi native driver
- **PdoPostgresqlDatabaseTest** - PostgreSQL-specific features
- **PdoSqliteDatabaseTest** - SQLite in-memory and file databases

### What's Tested

**Core Database Functionality**
- Connection management (connect, disconnect, reconnect)  
- Query execution (SQL queries, prepared statements)  
- Data operations (INSERT, UPDATE, DELETE, SELECT)  
- Data retrieval (loadObject, loadObjectList, loadAssoc, loadColumn, loadResult)  
- Transaction handling (start, commit, rollback)  
- Parameter binding (named parameters, type hints)  
- Table operations (create, drop, truncate, rename, exists)  
- Table introspection (columns, metadata)  
- Quote/escape functions (`quote()`, `quoteName()`, `escape()` + the `q()`, `qn()`, `e()` shortcuts)  

**Driver-Specific Features**
- **MySQL PDO**: Profiling, collation, standard operations  
- **MySQLi**: Table locking, profiling, prepared statements  
- **PostgreSQL**: Double-quoted identifiers, SERIAL primary keys, ALTER TABLE  
- **SQLite**: In-memory databases, backtick identifiers, limited ALTER TABLE  

**Factory & Configuration**
- DatabaseFactory creation from arrays  
- DatabaseFactory creation from DSN strings  
- Driver availability detection  
- Environment variable configuration  
- Error handling for unsupported drivers  

## Upgrading to 2.3.0

The generated SQL changes; every consumer runs it. In order of impact:

- **`sqlModes` on PDO MySQL.** The session now runs with `STRICT_TRANS_TABLES, ERROR_FOR_DIVISION_BY_ZERO,
  NO_ENGINE_SUBSTITUTION` (or your `sqlModes`), as it always did with MySQLi. Strict mode refuses an
  out-of-range or truncated write instead of adjusting it: run a staging day before production.
- **`LIMIT` on its own line** (`PHP_EOL`, like every clause) — byte-different SQL, same result.
  `setLimit(0, 20)` (an offset without a limit) now renders `LIMIT 18446744073709551615 OFFSET 20`
  (since 3.0.0 only on MySQL: each driver writes its own form)
  (MySQL's idiom for "every row after"); it used to be dropped. That form is MySQL only: SQLite rejects
  it, so outside MySQL pass a limit with the offset. In 3.0.0 each driver renders its own.
- **A changed WHERE glue throws** (`QueryException`): `->where('a', 'OR')->where('b', 'AND')` used to glue
  everything with AND, silently. One glue per statement; group with parentheses inside a condition instead.
- **`quote()` / `q()` quotes every string**: `q('123')` is `'123'` (it was a bare `123`). The PHP type
  decides; pass an int where you mean a number.
- **Union sub-queries keep their lines**: a `-- comment` no longer eats what followed it.
- **PostgreSQL `escape()`** no longer doubles backslashes (`standard_conforming_strings = on`).
- **`getTableCreate()` throws** on a missing table on every driver (SQLite used to skip it), and always on
  PostgreSQL (unsupported; it answered `[]`).
- `showProfiles()` returns objects on PDO as on MySQLi; `isDriverAvailable()` knows the aliases
  `create()` accepts (`postgres`, `sqlite3`, `pdo_mysql`, …); a PostgreSQL `socket` goes in the DSN as
  `host=/path` (`PdoConnection::dsn()` is public).

## Changelog

See [CHANGELOG.md](CHANGELOG.md). Upgrading to 3.0.0: [UPGRADE.md](UPGRADE.md).

## License

MIT License - Free for personal and commercial use. See [LICENSE](LICENSE) file for full text.
