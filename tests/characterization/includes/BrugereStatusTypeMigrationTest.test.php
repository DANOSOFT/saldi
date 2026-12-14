<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * The brugere.status type migration in includes/betweenUpdates.php on PostgreSQL.
 *
 * Older ledgers have brugere.status as smallint or varchar. Closing a user (includes/userFunctions.php,
 * "update brugere set status = false") then stopped with "column status is of type smallint but expression is of type
 * boolean"; in varchar it stored the text 'false', which index/login.php does not read as closed. The block turns the
 * column into boolean once and keeps which users are closed.
 *
 * Runs the block as it stands in betweenUpdates.php (from its dated comment to the next blank line) on a real Postgres
 * with search_path set to pg_temp: brugere is a TEMP table of this session, and nothing in the shared SQL fixture
 * database (TestDatabase::sqlFixture()) is read or changed.
 *
 * History:
 * 20261214 CL/MMR SST-1141 Created.
 */
#[RunTestsInSeparateProcesses]
final class BrugereStatusTypeMigrationTest extends TestCase
{
    /** @var \PgSql\Connection|null */
    private static $conn = null;

    protected function setUp(): void
    {
        if (!extension_loaded('pgsql')) {
            self::markTestSkipped('the pgsql extension is required to change a PostgreSQL column type.');
        }
        require_once __DIR__ . '/../support/database/TestDatabase.php';
        $reason = TestDatabase::unavailableReason();
        if ($reason !== null) {
            self::markTestSkipped($reason);
        }
        self::$conn = TestDatabase::connect(TestDatabase::sqlFixture(static::class)->name());
        $GLOBALS['__bst_conn'] = self::$conn;
        // The database layer of includes/db_query.php on this connection; a failed statement fails the test.
        eval('
            function db_select($q, $where = "", $global = false) {
                $r = pg_query($GLOBALS["__bst_conn"], $q);
                if ($r === false) {
                    throw new \RuntimeException(pg_last_error($GLOBALS["__bst_conn"]) . " in: " . $q);
                }
                return $r;
            }
            function db_modify($q, $where = "", $global = false) { return db_select($q, $where); }
            function db_fetch_array($r) { return pg_fetch_array($r); }
        ');
        require_once dirname(__DIR__, 3) . '/includes/opdat_func/databaseDialect.php';
        self::exec('SET search_path TO pg_temp');
        self::assertStringStartsWith('pg_temp', (string) pg_fetch_result(pg_query(self::$conn, 'SELECT current_schema()'), 0, 0));
    }

    private static function exec(string $sql): void
    {
        if (pg_query(self::$conn, $sql) === false) {
            throw new \RuntimeException(pg_last_error(self::$conn) . ' in: ' . $sql);
        }
    }

    /** Runs the migration block of includes/betweenUpdates.php with the variables that file sets before it. */
    private static function runBlock(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 3) . '/includes/betweenUpdates.php');
        $start = strpos($src, '// 20261214 CL/MMR SST-1141 Older PostgreSQL ledgers');
        self::assertNotFalse($start, 'the brugere.status block is missing from includes/betweenUpdates.php');
        $end = strpos($src, "\n\n", $start);
        $block = substr($src, $start, $end - $start);
        $db_type = 'postgresql';
        $sawanehSchema = opdat_schema_filter($db_type);
        $sawanehMysql = opdat_is_mysql($db_type);
        eval($block);
    }

    private static function columnType(): string
    {
        return (string) pg_fetch_result(pg_query(self::$conn, "SELECT format_type(atttypid, null) FROM pg_attribute WHERE attrelid = 'brugere'::regclass AND attname = 'status'"), 0, 0);
    }

    /** @return array<string, string> brugernavn => status as text, 'NULL' for null */
    private static function statuses(): array
    {
        $out = array();
        $r = pg_query(self::$conn, "SELECT brugernavn, coalesce(status::text, 'NULL') AS s FROM brugere ORDER BY id");
        while ($row = pg_fetch_assoc($r)) {
            $out[$row['brugernavn']] = $row['s'];
        }
        return $out;
    }

    private static function assertCloseAndReopenWork(): void
    {
        self::exec('UPDATE brugere SET status = false WHERE id = 1');
        self::exec('UPDATE brugere SET status = true WHERE id = 1');
        self::exec('SELECT id FROM brugere WHERE (status IS NULL OR status = true)');
        self::exec("INSERT INTO brugere (id, brugernavn, status) VALUES (99, 'new', true)");
    }

    public function testSmallintBecomesBooleanAndZeroStaysClosed(): void
    {
        self::exec('CREATE TEMP TABLE brugere (id integer PRIMARY KEY, brugernavn text, status smallint DEFAULT 1)');
        self::exec("INSERT INTO brugere (id, brugernavn, status) VALUES (1, 'never', NULL), (2, 'closed', 0), (3, 'open', 1), (4, 'other', 2)");

        self::runBlock();

        self::assertSame('boolean', self::columnType());
        self::assertSame(array('never' => 'NULL', 'closed' => 'false', 'open' => 'true', 'other' => 'NULL'), self::statuses());
        self::assertCloseAndReopenWork();
    }

    public function testVarcharKeepsClosedUsersIncludingTheTextFalse(): void
    {
        self::exec("CREATE TEMP TABLE brugere (id integer PRIMARY KEY, brugernavn text, status varchar DEFAULT '1')");
        self::exec("INSERT INTO brugere (id, brugernavn, status) VALUES (1, 'never', NULL), (2, 'f', 'f'), (3, 'zero', '0'),
            (4, 'false', 'false'), (5, 't', 't'), (6, 'on', 'on'), (7, 'blank', ''), (8, 'word', 'aktiv')");

        self::runBlock();

        self::assertSame('boolean', self::columnType());
        self::assertSame(array('never' => 'NULL', 'f' => 'false', 'zero' => 'false', 'false' => 'false', 't' => 'true',
            'on' => 'true', 'blank' => 'NULL', 'word' => 'NULL'), self::statuses());
        self::assertNull(pg_fetch_result(pg_query(self::$conn, "SELECT column_default FROM information_schema.columns WHERE table_name = 'brugere' AND column_name = 'status' AND table_schema = current_schema()"), 0, 0));
        // Unknown legacy values ('', 'aktiv') stay able to log in and are now active everywhere: the boolean user count of
        // includes/entitlements.php (status is true or status is null) counts every user the login lets in.
        self::assertSame('5', (string) pg_fetch_result(pg_query(self::$conn, 'SELECT count(*) FROM brugere WHERE (status IS TRUE OR status IS NULL)'), 0, 0));
        self::assertCloseAndReopenWork();
    }

    public function testABooleanColumnIsLeftAsItIsAndASecondRunChangesNothing(): void
    {
        self::exec('CREATE TEMP TABLE brugere (id integer PRIMARY KEY, brugernavn text, status boolean)');
        self::exec("INSERT INTO brugere (id, brugernavn, status) VALUES (1, 'never', NULL), (2, 'closed', false), (3, 'open', true)");

        self::runBlock();
        self::runBlock();

        self::assertSame('boolean', self::columnType());
        self::assertSame(array('never' => 'NULL', 'closed' => 'false', 'open' => 'true'), self::statuses());
        self::assertCloseAndReopenWork();
    }
}
