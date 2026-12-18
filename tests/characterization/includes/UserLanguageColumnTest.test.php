<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * brugere.language_id, the language a user chose (includes/opdat_func/userLanguageColumn.php, called at the end of
 * includes/betweenUpdates.php).
 *
 * Only the 4.0.3 update step added the column, so a ledger created on a later version before admin/opret.php made it
 * never got it, and switching the language in the top bar (index/topbarAction.php) and under Personlige indstillinger
 * (systemdata/personalSettings.php) stopped on "column language_id of relation brugere does not exist". The migration
 * adds the column once and gives the existing users Danish (1), leaves a ledger that has the column (and its values)
 * and a database without brugere alone, and runs at every login, so a second run adds nothing and raises no error.
 *
 * Runs on a real Postgres with search_path set to pg_temp, so current_schema() is this session's temporary schema and
 * every table is a TEMP table: nothing in the shared SQL fixture database (TestDatabase::sqlFixture()) is read or
 * changed. A query that fails fails the test.
 *
 * History:
 * 20261216 CL/MMR SST-1150 Created.
 * 20261216 CL/MMR SST-1150 Codex round 1: no error suppression; the failing switch is checked by its SQLSTATE (42703, undefined_column).
 */
#[RunTestsInSeparateProcesses]
final class UserLanguageColumnTest extends TestCase
{
    private const INCLUDES = __DIR__ . '/../../../includes';
    private const TOPBAR_UPDATE = "update brugere set language_id = 2 where id = 1";

    /** @var \PgSql\Connection|null */
    private static $conn = null;

    private static function boot(): void
    {
        if (!extension_loaded('pgsql')) {
            self::markTestSkipped('the pgsql extension is required to run the migration.');
        }
        require_once __DIR__ . '/../support/database/TestDatabase.php';
        $reason = TestDatabase::unavailableReason();
        if ($reason !== null) {
            self::markTestSkipped($reason);
        }
        $conn = TestDatabase::connect(TestDatabase::sqlFixture(static::class)->name());
        self::$conn = $conn;
        $GLOBALS['__ulc_conn'] = $conn;
        eval('
            function db_select($q, $where = "", $global = false) {
                $r = pg_query($GLOBALS["__ulc_conn"], $q);
                if ($r === false) {
                    throw new \RuntimeException(pg_last_error($GLOBALS["__ulc_conn"]) . " in: " . $q);
                }
                return $r;
            }
            function db_modify($q, $where = "", $global = false) { return db_select($q, $where); }
            function db_fetch_array($r) { return pg_fetch_array($r); }
        ');
        require_once self::INCLUDES . '/opdat_func/userLanguageColumn.php';

        // Every table this session creates is a TEMP table, and current_schema() names the temporary schema once it exists.
        self::exec("SET search_path TO pg_temp");
        self::exec("CREATE TEMP TABLE openpost (id serial, PRIMARY KEY (id))");
        self::assertStringStartsWith('pg_temp', (string) pg_fetch_result(pg_query($conn, "SELECT current_schema()"), 0, 0));
    }

    private static function exec(string $sql): void
    {
        if (pg_query(self::$conn, $sql) === false) {
            throw new \RuntimeException(pg_last_error(self::$conn) . ' in: ' . $sql);
        }
    }

    /**
     * Runs one statement that is expected to fail, without a PHP warning, and drains its results.
     *
     * @return string|null The statement's SQLSTATE, or null when it succeeded.
     */
    private static function sqlstate(string $sql): ?string
    {
        self::assertTrue(pg_send_query(self::$conn, $sql), 'the statement is sent');
        $state = null;
        while ($r = pg_get_result(self::$conn)) {
            if (pg_result_status($r) === PGSQL_FATAL_ERROR) {
                $state = (string) pg_result_error_field($r, PGSQL_DIAG_SQLSTATE);
            }
        }
        return $state;
    }

    /**
     * @return array<string, string> brugere's columns in the temporary schema, name => data type.
     */
    private static function columns(): array
    {
        $q = pg_query(self::$conn, "SELECT column_name, data_type FROM information_schema.columns
            WHERE table_name = 'brugere' AND table_schema = current_schema() ORDER BY ordinal_position");
        $columns = [];
        while ($r = pg_fetch_assoc($q)) {
            $columns[$r['column_name']] = $r['data_type'];
        }
        return $columns;
    }

    /**
     * @return list<array{id: string, language_id: string|null}> The users and their language, by id.
     */
    private static function languages(): array
    {
        return pg_fetch_all(pg_query(self::$conn, "SELECT id, language_id FROM brugere ORDER BY id")) ?: [];
    }

    public function test_a_ledger_without_the_column_gets_it_and_the_language_switch_works(): void
    {
        self::boot();
        // brugere as admin/opret.php created it before 20260128: no language_id.
        self::exec("CREATE TABLE brugere (id SERIAL NOT NULL, brugernavn text, kode text, status boolean, regnskabsaar integer,
            rettigheder text, ansat_id integer, sprog_id integer, PRIMARY KEY (id))");
        self::exec("INSERT INTO brugere (brugernavn, rettigheder) VALUES ('Testbruger', '11111111111111111111'), ('Bogholder', '11111111111111111111')");
        self::assertSame('42703', self::sqlstate(self::TOPBAR_UPDATE), 'the language switch writes a column the ledger does not have (undefined_column)');

        self::assertSame('added', addUserLanguageColumn('postgresql'));
        self::assertSame('integer', self::columns()['language_id'] ?? null, 'brugere has language_id');
        self::assertSame([['id' => '1', 'language_id' => '1'], ['id' => '2', 'language_id' => '1']], self::languages(), 'the existing users get Danish');

        self::exec(self::TOPBAR_UPDATE);
        self::assertSame([['id' => '1', 'language_id' => '2'], ['id' => '2', 'language_id' => '1']], self::languages(), 'the choice is saved on the user');

        self::assertSame('present', addUserLanguageColumn('postgresql'), 'the next login adds nothing');
        self::assertSame([['id' => '1', 'language_id' => '2'], ['id' => '2', 'language_id' => '1']], self::languages(), 'and changes no choice');
    }

    public function test_a_ledger_with_the_column_is_left_as_it_is(): void
    {
        self::boot();
        self::exec("CREATE TABLE brugere (id SERIAL NOT NULL, brugernavn text, language_id integer, PRIMARY KEY (id))");
        self::exec("INSERT INTO brugere (brugernavn, language_id) VALUES ('Testbruger', 3), ('Bogholder', NULL)");

        self::assertSame('present', addUserLanguageColumn('postgresql'));
        self::assertSame([['id' => '1', 'language_id' => '3'], ['id' => '2', 'language_id' => null]], self::languages());
    }

    public function test_a_new_ledger_is_created_with_the_column(): void
    {
        self::boot();
        $source = (string) file_get_contents(self::INCLUDES . '/opretfunc.php');
        self::assertSame(1, preg_match('/"(CREATE TABLE brugere\(\$id_column,[^"]*)"/', $source, $m), 'includes/opretfunc.php creates brugere');
        self::exec(str_replace(['$id_column', '$boolean_type'], ['id SERIAL NOT NULL', 'boolean'], $m[1]));

        self::assertSame('integer', self::columns()['language_id'] ?? null, 'a new ledger has language_id');
        self::assertSame('present', addUserLanguageColumn('postgresql'));
    }

    public function test_a_database_without_brugere_is_left_alone(): void
    {
        self::boot();

        self::assertSame('no table', addUserLanguageColumn('postgresql'));
        self::assertSame([], self::columns());
    }

    public function test_the_update_chain_runs_it(): void
    {
        $source = (string) file_get_contents(self::INCLUDES . '/betweenUpdates.php');
        $load = strpos($source, "\nrequire_once __DIR__ . '/opdat_func/userLanguageColumn.php';");
        $call = strpos($source, "\naddUserLanguageColumn(\$db_type);");
        self::assertNotFalse($load, 'includes/betweenUpdates.php loads includes/opdat_func/userLanguageColumn.php');
        self::assertNotFalse($call, 'includes/betweenUpdates.php calls addUserLanguageColumn($db_type) at every login');
        self::assertLessThan($call, $load);
    }
}
