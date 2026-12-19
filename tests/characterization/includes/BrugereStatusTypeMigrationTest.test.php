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
 *                 Codex round 4: a failed conversion leaves type and default as they were; a login that waited for the lock converts nothing.
 *                 Review (PR #1344): 'False', 'FALSE' and ' f' stay closed; the closed values are read without case and spaces too.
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
        // The database layer of includes/db_query.php on this connection with db_throw_errors set: a failed statement throws
        // (pg_send_query/pg_get_result report the error without a PHP warning, as the deliberate failure test expects one).
        eval('
            function db_select($q, $where = "", $global = false) {
                if (str_contains($q, "pg_advisory_lock(") && isset($GLOBALS["__bst_on_lock"])) {
                    ($GLOBALS["__bst_on_lock"])();
                }
                pg_send_query($GLOBALS["__bst_conn"], $q);
                $r = pg_get_result($GLOBALS["__bst_conn"]);
                $error = $r === false ? "no result" : pg_result_error($r);
                if ($error !== "") {
                    throw new \RuntimeException($error . " in: " . $q);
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
        // __DIR__ in eval()'d code is this test's directory; the block means includes/.
        $block = str_replace('__DIR__', var_export(dirname(__DIR__, 3) . '/includes', true), $block);
        $db_type = 'postgresql';
        $GLOBALS['connection'] = self::$conn; // the company connection the block sends its ALTER on
        $sawanehSchema = opdat_schema_filter($db_type);
        $sawanehMysql = opdat_is_mysql($db_type);
        eval($block);
    }

    private static function columnDefault(): ?string
    {
        $v = pg_fetch_result(pg_query(self::$conn, "SELECT column_default FROM information_schema.columns WHERE table_name = 'brugere' AND column_name = 'status' AND table_schema = current_schema()"), 0, 0);
        return $v === null ? null : (string) $v;
    }

    private static function advisoryLocksHeld(): int
    {
        return (int) pg_fetch_result(pg_query(self::$conn, "SELECT count(*) FROM pg_locks WHERE locktype = 'advisory' AND pid = pg_backend_pid()"), 0, 0);
    }

    private static function relfilenode(): string
    {
        return (string) pg_fetch_result(pg_query(self::$conn, "SELECT relfilenode FROM pg_class WHERE oid = 'brugere'::regclass"), 0, 0);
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
            (4, 'false', 'false'), (5, 't', 't'), (6, 'on', 'on'), (7, 'blank', ''), (8, 'word', 'aktiv'),
            (9, 'False', 'False'), (10, 'FALSE', 'FALSE'), (11, 'space f', ' f'), (12, 'TRUE', ' TRUE ')");

        self::runBlock();

        self::assertSame('boolean', self::columnType());
        self::assertSame(array('never' => 'NULL', 'f' => 'false', 'zero' => 'false', 'false' => 'false', 't' => 'true',
            'on' => 'true', 'blank' => 'NULL', 'word' => 'NULL', 'False' => 'false', 'FALSE' => 'false', 'space f' => 'false',
            'TRUE' => 'true'), self::statuses());
        self::assertNull(pg_fetch_result(pg_query(self::$conn, "SELECT column_default FROM information_schema.columns WHERE table_name = 'brugere' AND column_name = 'status' AND table_schema = current_schema()"), 0, 0));
        // Unknown legacy values ('', 'aktiv') stay able to log in and are now active everywhere: the boolean user count of
        // includes/entitlements.php (status is true or status is null) counts every user the login lets in.
        self::assertSame('6', (string) pg_fetch_result(pg_query(self::$conn, 'SELECT count(*) FROM brugere WHERE (status IS TRUE OR status IS NULL)'), 0, 0));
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
    public function testAFailedConversionLeavesTypeAndDefaultAsTheyWereAndTheLoginGoesOn(): void
    {
        self::exec('CREATE TEMP TABLE brugere (id integer PRIMARY KEY, brugernavn text, status smallint DEFAULT 1)');
        self::exec("INSERT INTO brugere (id, brugernavn, status) VALUES (1, 'closed', 0), (2, 'open', 1)");
        // A view on the column makes ALTER TYPE fail ("cannot alter type of a column used by a view or rule").
        self::exec('CREATE TEMP VIEW brugere_status AS SELECT id, status FROM brugere');
        // The block's own error log line goes to a file of this test; any PHP warning or notice is collected, not hidden.
        $logFile = (string) tempnam(sys_get_temp_dir(), 'bst-log-');
        $previousLog = ini_set('error_log', $logFile);
        $warnings = array();
        set_error_handler(function (int $no, string $text) use (&$warnings): bool {
            $warnings[] = $text;
            return true;
        });
        try {
            self::runBlock(); // must not throw: the failure is logged and the next login tries again
        } finally {
            restore_error_handler();
            ini_set('error_log', (string) $previousLog);
        }
        $logged = (string) file_get_contents($logFile);
        unlink($logFile);
        self::assertSame(array(), $warnings, 'a rejected conversion gives no PHP warning');
        self::assertStringContainsString('SST-1141 brugere.status was not made boolean (the next login tries again)', $logged);
        self::assertStringContainsString('cannot alter type of a column used by a view or rule', $logged, 'the log has PostgreSQL\'s reason');

        self::assertSame('smallint', self::columnType());
        self::assertSame('1', self::columnDefault(), 'the default is not dropped without the type change');
        self::assertSame(array('closed' => '0', 'open' => '1'), self::statuses());
        self::assertSame(0, self::advisoryLocksHeld(), 'the conversion lock is released after the failure');

        self::exec('DROP VIEW brugere_status');
        self::runBlock();
        self::assertSame('boolean', self::columnType());
        self::assertNull(self::columnDefault());
        self::assertSame(array('closed' => 'false', 'open' => 'true'), self::statuses());
    }

    public function testALoginThatWaitedForTheLockFindsTheColumnConvertedAndDoesNotConvertAgain(): void
    {
        self::exec("CREATE TEMP TABLE brugere (id integer PRIMARY KEY, brugernavn text, status varchar DEFAULT '1')");
        self::exec("INSERT INTO brugere (id, brugernavn, status) VALUES (1, 'closed', 'false'), (2, 'open', 't')");
        // While this login waits for the lock, another login converts the column (as the block does) and releases the lock.
        $GLOBALS['__bst_on_lock'] = function (): void {
            unset($GLOBALS['__bst_on_lock']);
            self::exec("ALTER TABLE brugere ALTER COLUMN status DROP DEFAULT, ALTER COLUMN status TYPE boolean USING CASE WHEN status::text IN ('f', '0', 'false') THEN false WHEN lower(trim(status::text)) IN ('t', 'true', '1', 'on') THEN true END");
        };
        $GLOBALS['__bst_relfilenode'] = '';
        $other = $GLOBALS['__bst_on_lock'];
        $GLOBALS['__bst_on_lock'] = function () use ($other): void {
            $other();
            $GLOBALS['__bst_relfilenode'] = self::relfilenode(); // the table as the other login's rewrite left it
        };

        self::runBlock();

        self::assertArrayNotHasKey('__bst_on_lock', $GLOBALS, 'the block took the conversion lock');
        self::assertNotSame('', $GLOBALS['__bst_relfilenode']);
        self::assertSame($GLOBALS['__bst_relfilenode'], self::relfilenode(), 'no second rewrite once the type is read again under the lock');
        self::assertSame('boolean', self::columnType());
        self::assertSame(array('closed' => 'false', 'open' => 'true'), self::statuses());
        self::assertSame(0, self::advisoryLocksHeld());
    }
}
