<?php
//
// strict_types is off on purpose: the functions run as on the page.

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * SST-1113: a restore whose backup is older than the activity log keeps the replaced database's log rows in
 * temp/<db>/audit_log_kept_*.json (admin/restore.php restore_log_putback()). Before, nothing read the file back. Now the
 * next login imports it once includes/betweenUpdates.php has made audit_log (includes/restoreLogKept.php
 * restore_log_import_kept(), called from index/login.php).
 *
 * Pins, on a real Postgres (a TEMP audit_log, so nothing in the shared SQL fixture database is read or changed):
 * no table, nothing happens and the file stays; with the table the rows go in with their own ids and the file is renamed
 * *.imported; a second import of the same rows (a stop before the rename) puts nothing in twice; a file that is not a list
 * of rows is renamed *.unreadable; a file another request has locked is left to it; a failed insert leaves the file for the
 * next login and does not end the request.
 *
 * Also: a file with a row that is no activity log row (no action, or a value that is a list) is set aside whole; and a
 * stop half way between two equal entries puts the second in at the next login, not the first twice.
 *
 * History:
 * 20261218 CL/MMR SST-1113 Created.
 */
#[RunTestsInSeparateProcesses]
final class RestoreLogKeptImportTest extends TestCase
{
    /** @var \PgSql\Connection|null */
    private static $conn = null;

    private string $dir = '';

    protected function setUp(): void
    {
        if (!extension_loaded('pgsql')) {
            self::markTestSkipped('the pgsql extension is required to run the activity log SQL.');
        }
        require_once __DIR__ . '/../support/database/TestDatabase.php';
        $reason = TestDatabase::unavailableReason();
        if ($reason !== null) {
            self::markTestSkipped($reason);
        }
        self::$conn = TestDatabase::connect(TestDatabase::sqlFixture(static::class)->name());
        $GLOBALS['__rlk_conn'] = self::$conn;
        $GLOBALS['db_type'] = 'postgresql';
        $GLOBALS['db'] = 'chartest';
        eval('
            function db_escape_string($s) { return pg_escape_string($GLOBALS["__rlk_conn"], (string) $s); }
            function db_select($q, $where = "") {
                pg_send_query($GLOBALS["__rlk_conn"], $q);
                $r = pg_get_result($GLOBALS["__rlk_conn"]);
                if (in_array(pg_result_status($r), [PGSQL_BAD_RESPONSE, PGSQL_NONFATAL_ERROR, PGSQL_FATAL_ERROR], true)) {
                    // On the page a failed statement shows the error box and ends the request, unless db_throw_errors is set.
                    if (empty($GLOBALS["db_throw_errors"])) {
                        $GLOBALS["__rlk_request_ended"] = true;
                    }
                    throw new \RuntimeException(pg_result_error($r) . " in: " . $q);
                }
                return $r;
            }
            function db_fetch_array($r) { return pg_fetch_assoc($r); }
            function db_modify($q, $where = "") { db_select($q, $where); return "0"; }
            function saldi_schema_filter() { return " and table_schema = (select nspname from pg_namespace where oid = pg_my_temp_schema())"; }
        ');
        require_once __DIR__ . '/../../../includes/std_func.php';
        require_once __DIR__ . '/../../../includes/restoreLogKept.php';
        self::exec("SET search_path TO pg_temp, public");

        $this->dir = sys_get_temp_dir() . '/sst1113_' . bin2hex(random_bytes(6));
        mkdir($this->dir, 0700);
        ini_set('error_log', $this->dir . '/php-error.log');   // the server log lines, read by the tests
    }

    private function serverLog(): string
    {
        $log = $this->dir . '/php-error.log';
        return is_file($log) ? (string) file_get_contents($log) : '';
    }

    protected function tearDown(): void
    {
        if ($this->dir !== '' && is_dir($this->dir)) {
            foreach (glob($this->dir . '/*') ?: [] as $f) {
                unlink($f);
            }
            rmdir($this->dir);
        }
    }

    private static function exec(string $sql): void
    {
        db_select($sql);
    }

    /** audit_log as includes/betweenUpdates.php makes it at the login after the restore: empty. */
    private static function tableMadeByUpdate(): void
    {
        self::exec("CREATE TEMP TABLE audit_log (id serial PRIMARY KEY, tidspunkt timestamp NOT NULL DEFAULT now(), bruger_id integer, "
            . "brugernavn varchar(80), handling varchar(60) NOT NULL, objekt_type varchar(30), objekt_id varchar(60), detaljer text, ip varchar(45), kilde varchar(30))");
    }

    private static function row(int $id, string $time, ?string $handling): array
    {
        return ['id' => (string) $id, 'tidspunkt' => $time, 'bruger_id' => '1', 'brugernavn' => 'kept', 'handling' => $handling,
            'objekt_type' => 'indstilling', 'objekt_id' => 'x', 'detaljer' => '{"a":1}', 'ip' => '10.0.0.1', 'kilde' => 'ui'];
    }

    /** A file as restore_log_putback() writes it. */
    private function keptFile(array $rows, string $stamp = '20261201_100000_0a0b0c0d'): string
    {
        $file = $this->dir . "/audit_log_kept_$stamp.json";
        file_put_contents($file, json_encode($rows));
        return $file;
    }

    /** @return array<int, string> handling by id */
    private static function log(): array
    {
        $out = [];
        $q = pg_query(self::$conn, "SELECT id, handling FROM audit_log ORDER BY id");
        while ($r = pg_fetch_assoc($q)) {
            $out[(int) $r['id']] = $r['handling'];
        }
        return $out;
    }

    public function test_without_the_table_nothing_happens_and_the_file_stays(): void
    {
        $file = $this->keptFile([self::row(1, '2026-11-20 09:00:00', 'kept.1')]);

        self::assertSame(0, restore_log_import_kept($this->dir));
        self::assertFileExists($file);
    }

    public function test_the_kept_rows_go_in_once_the_table_is_there_and_the_file_is_marked(): void
    {
        $file = $this->keptFile([
            self::row(1, '2026-11-20 09:00:00', 'kept.1'),
            self::row(2, '2026-11-20 09:00:01', 'kept.2'),
            self::row(7, '2026-11-20 09:00:02', 'kept.7'),
        ]);
        self::tableMadeByUpdate();

        self::assertSame(3, restore_log_import_kept($this->dir));
        self::assertSame([1 => 'kept.1', 2 => 'kept.2', 7 => 'kept.7'], self::log(), 'every row with its own id');
        self::assertFileDoesNotExist($file);
        self::assertFileExists($file . '.imported');
        $next = (int) pg_fetch_result(pg_query(self::$conn, "SELECT nextval(pg_get_serial_sequence('audit_log', 'id'))"), 0, 0);
        self::assertSame(8, $next, 'the next activity log row comes after the imported ones');

        self::assertStringContainsString('3 of 3 kept activity log rows imported', $this->serverLog());
        self::assertSame(0, restore_log_import_kept($this->dir), 'a marked file is not read again');
        self::assertSame(3, count(self::log()));
    }

    public function test_reading_the_same_rows_again_puts_nothing_in_twice(): void
    {
        // The login wrote a row before the import (id 1), so row 1 of the file needs a new id. Then the request stopped
        // before the file was renamed: the next login reads the same file again.
        self::tableMadeByUpdate();
        self::exec("INSERT INTO audit_log (tidspunkt, brugernavn, handling) VALUES ('2026-12-18 08:00:00', 'login', 'login.ok')");
        $rows = [self::row(1, '2026-11-20 09:00:00', 'kept.1'), self::row(2, '2026-11-20 09:00:01', 'kept.2')];
        $file = $this->keptFile($rows);

        self::assertSame(2, restore_log_import_kept($this->dir));
        rename($file . '.imported', $file);
        self::assertSame(0, restore_log_import_kept($this->dir), 'every row is there already');
        self::assertSame([1 => 'login.ok', 2 => 'kept.2', 3 => 'kept.1'], self::log());
        self::assertFileExists($file . '.imported');
    }

    public function test_a_stop_half_way_between_two_equal_entries_is_made_good_at_the_next_login(): void
    {
        self::tableMadeByUpdate();
        // the login wrote rows 1 and 2 before the import: the file's ids 1 and 2 are taken
        self::exec("INSERT INTO audit_log (tidspunkt, brugernavn, handling) VALUES ('2026-12-18 08:00:00', 'login', 'login.ok'), ('2026-12-18 08:00:01', 'login', 'login.ok')");
        $file = $this->keptFile([self::row(1, '2026-11-20 09:00:00', 'same'), self::row(2, '2026-11-20 09:00:00', 'same')]);
        self::exec("ALTER TABLE audit_log ADD CONSTRAINT stop_at_4 CHECK (id <> 4)");

        self::assertSame(0, restore_log_import_kept($this->dir));
        self::assertFileExists($file, 'the file stays');
        self::assertSame([1 => 'login.ok', 2 => 'login.ok', 3 => 'same'], self::log());

        self::exec("ALTER TABLE audit_log DROP CONSTRAINT stop_at_4");
        self::assertSame(1, restore_log_import_kept($this->dir));
        self::assertSame([1 => 'login.ok', 2 => 'login.ok', 3 => 'same', 4 => 'same'], self::log(), 'both entries, once each');
        rename($file . '.imported', $file);
        self::assertSame(0, restore_log_import_kept($this->dir), 'a third read puts nothing in');
    }

    public function test_values_that_would_run_into_the_next_column_are_another_entry(): void
    {
        // Codex SST-1113 r2: with the content joined with byte 0x1F the kept row read as the one the login table has.
        self::tableMadeByUpdate();
        self::exec("INSERT INTO audit_log (id, tidspunkt, bruger_id, brugernavn, handling, objekt_type, objekt_id, detaljer, ip, kilde) "
            . "VALUES (1, '2026-11-20 09:00:00', 1, 'kept', 'kept.1', 'indstilling', 'x', '{\"a\":1}', E'u\\x1fkilde=vb', 'c')");
        self::exec("SELECT setval(pg_get_serial_sequence('audit_log', 'id'), 1)");
        $row = self::row(1, '2026-11-20 09:00:00', 'kept.1');
        $row['ip'] = 'u';
        $row['kilde'] = "b\x1fkilde=vc";
        $file = $this->keptFile([$row]);

        self::assertSame(1, restore_log_import_kept($this->dir));
        self::assertSame([1 => 'kept.1', 2 => 'kept.1'], self::log(), 'the kept row goes in with a new id');
        rename($file . '.imported', $file);
        self::assertSame(0, restore_log_import_kept($this->dir), 'and once');
    }

    public function test_a_valid_list_still_goes_in(): void
    {
        self::tableMadeByUpdate();
        file_put_contents($this->dir . '/audit_log_kept_20261201_100000_77777777.json', '[{"handling":"only.action"}]');

        self::assertSame(1, restore_log_import_kept($this->dir));
        self::assertSame([2 => 'only.action'], self::log(), 'a row without an id gets one after setval(max or 1)');
    }

    public function test_a_file_that_is_not_a_list_of_rows_is_set_aside(): void
    {
        self::tableMadeByUpdate();
        $file = $this->dir . '/audit_log_kept_20261201_100000_00000000.json';
        file_put_contents($file, '{"broken"');
        $file2 = $this->keptFile(['not a row']);
        $file3 = $this->keptFile([['bogus' => 1]], '20261201_100000_11111111');   // Codex SST-1113 r1: was marked .imported with nothing in
        $file4 = $this->keptFile([self::row(1, '2026-11-20 09:00:00', 'kept.1'), ['handling' => 'x', 'detaljer' => ['a list']]], '20261201_100000_22222222');

        // Codex SST-1113 r2: a JSON object is no list, also when its values are rows or it is empty
        $objects = [
            '{"entry":{"handling":"object.event"}}' => '33333333',
            '{}' => '44444444',
            '{"0":{"handling":"numeric.key"}}' => '55555555',
            '[{"handling":"fine"},["handling"]]' => '66666666',
        ];
        foreach ($objects as $json => $stamp) {
            $f = $this->dir . "/audit_log_kept_20261201_100000_$stamp.json";
            file_put_contents($f, $json);
        }
        self::assertSame(0, restore_log_import_kept($this->dir));
        self::assertFileExists($file . '.unreadable');
        self::assertFileExists($file2 . '.unreadable');
        self::assertFileExists($file3 . '.unreadable');
        self::assertFileExists($file4 . '.unreadable', 'one unusable row: nothing of the file goes in');
        foreach ($objects as $json => $stamp) {
            self::assertFileExists($this->dir . "/audit_log_kept_20261201_100000_$stamp.json.unreadable", $json);
        }
        self::assertSame([], self::log());
        self::assertStringContainsString('is not a list of activity log rows', $this->serverLog());
    }

    public function test_a_file_another_request_reads_is_left_to_it(): void
    {
        self::tableMadeByUpdate();
        $file = $this->keptFile([self::row(1, '2026-11-20 09:00:00', 'kept.1')]);
        $other = fopen($file, 'r');
        self::assertTrue(flock($other, LOCK_EX | LOCK_NB));

        self::assertSame(0, restore_log_import_kept($this->dir));
        self::assertFileExists($file);
        self::assertSame([], self::log());

        flock($other, LOCK_UN);
        fclose($other);
        self::assertSame(1, restore_log_import_kept($this->dir));
    }

    public function test_a_failed_insert_leaves_the_file_for_the_next_login_and_does_not_end_the_request(): void
    {
        self::tableMadeByUpdate();
        // a constraint the second row breaks: its insert fails
        self::exec("ALTER TABLE audit_log ADD CONSTRAINT stop_at_2 CHECK (id <> 2)");
        $file = $this->keptFile([self::row(1, '2026-11-20 09:00:00', 'kept.1'), self::row(2, '2026-11-20 09:00:01', 'kept.2')]);
        $GLOBALS['db_throw_errors'] = null;

        self::assertSame(0, restore_log_import_kept($this->dir));
        self::assertFalse(!empty($GLOBALS['__rlk_request_ended']), 'the failure did not reach the error box that ends the login');
        self::assertNull($GLOBALS['db_throw_errors'], 'db_throw_errors is set back');
        self::assertFileExists($file, 'the file stays and is read again');
        self::assertStringContainsString('it is read again at the next login', $this->serverLog());
        self::assertSame([1 => 'kept.1'], self::log(), 'the row before the failure is in; the next read does not put it in twice');
    }
}
