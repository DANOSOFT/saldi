<?php
//
// strict_types is off on purpose: eval'd code inherits the calling file's setting, and the lifted function runs as on the page.

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * After a restore, the activity log rows the backup lacks go back into the restored ledger (admin/restore.php
 * restore_log_putback(), pre-check on #1199, 2026-11-24).
 *
 * A row whose id the backup already has, for another entry, goes back with a new id from the sequence. The sequence
 * stands at the backup's highest id after the restore, so the first such row drew the id after it. When a later row
 * kept its own id and that was the same one, its insert failed: on the page, db_modify() showed the error box and ended
 * the request before the sequence was set and before the restore was logged as done. That happens when the replaced
 * database's log and the backup's went different ways: another ledger's backup, or one from before a reset.
 *
 * Pins: on a real Postgres (a TEMP audit_log, so nothing in the shared SQL fixture database, TestDatabase::sqlFixture(),
 * is read or changed), the rows that keep their id go back with it, a row whose id is taken gets a new one after the
 * highest, nothing fails, and the sequence ends past every row. So does a second row with an id the first one took back.
 * A row the backup has (same id, time and action) is not put back twice. The sequence is set on PostgreSQL whatever the
 * $db_type calls it ('postgres' where connect.php names none).
 *
 * History:
 * 20261124 CL/ASR Created.
 * 20261125 CL/ASR $db_type 'postgres'.
 * 20261218 CL/MMR SST-1113 The rows go in through restore_log_insert_rows() (includes/restoreLogKept.php); a second putback of
 *                 the same rows puts nothing in twice, also a row that got a new id the first time. A row counts as one the
 *                 backup has only with the same content: the same id, second and action with other details goes back with a
 *                 new id. The real ifset() (includes/std_func.php); the SQL stub reads errors without a suppressed warning.
 */
#[RunTestsInSeparateProcesses]
final class RestoreLogPutbackTest extends TestCase
{
    private const PAGE = __DIR__ . '/../../../admin/restore.php';

    /** @var \PgSql\Connection|null */
    private static $conn = null;

    private static function boot(string $dbType = 'postgresql'): void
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
        $GLOBALS['__rlp_conn'] = self::$conn;
        $GLOBALS['db_type'] = $dbType;
        $GLOBALS['db'] = 'chartest';
        eval('
            function db_escape_string($s) { return pg_escape_string($GLOBALS["__rlp_conn"], (string) $s); }
            function db_select($q, $where = "") {
                pg_send_query($GLOBALS["__rlp_conn"], $q);
                $r = pg_get_result($GLOBALS["__rlp_conn"]);
                if (in_array(pg_result_status($r), [PGSQL_BAD_RESPONSE, PGSQL_NONFATAL_ERROR, PGSQL_FATAL_ERROR], true)) {
                    throw new \RuntimeException(pg_result_error($r) . " in: " . $q);
                }
                return $r;
            }
            function db_fetch_array($r) { return pg_fetch_assoc($r); }
            // On the page a failed write shows the error box and ends the request; here it fails the test.
            function db_modify($q, $where = "") { db_select($q, $where); return "0"; }
            // This session\'s TEMP schema only, as saldi_schema_filter() names the ledger\'s schema on the page.
            function saldi_schema_filter() { return " and table_schema = (select nspname from pg_namespace where oid = pg_my_temp_schema())"; }
        ');
        require_once __DIR__ . '/../../../includes/std_func.php';
        require_once __DIR__ . '/../../../includes/restoreLogKept.php';
        eval(self::functionSource('restore_log_putback'));

        // audit_log as includes/permissions.php creates it, in this session's TEMP schema; pg_temp comes first in the search path.
        self::exec("SET search_path TO pg_temp, public");
        self::exec("CREATE TEMP TABLE audit_log (id serial PRIMARY KEY, tidspunkt timestamp NOT NULL DEFAULT now(), bruger_id integer, "
            . "brugernavn varchar(80), handling varchar(60), detaljer text, ip varchar(45))");
    }

    private static function exec(string $sql): void
    {
        db_select($sql);
    }

    /** A row of the restored backup's log, as restore_log_snapshot() reads it: the same entry as the backup has. */
    private static function backupRow(int $id): array
    {
        return pg_fetch_assoc(pg_query(self::$conn, "SELECT * FROM audit_log WHERE id = $id"));
    }

    /** The restored backup's log: rows 1 to $max with their own ids, and the sequence where pg_dump leaves it. */
    private static function restoredBackup(int $max): void
    {
        for ($id = 1; $id <= $max; $id++) {
            self::exec("INSERT INTO audit_log (id, tidspunkt, brugernavn, handling) VALUES ($id, '2026-11-01 10:00:0$id', 'backup', 'backup.$id')");
        }
        self::exec("SELECT setval(pg_get_serial_sequence('audit_log', 'id'), $max)");
    }

    /** A row of the replaced database's log, as restore_log_snapshot() reads it. */
    private static function kept(int $id, string $time, string $handling): array
    {
        return ['id' => (string) $id, 'tidspunkt' => $time, 'bruger_id' => '0', 'brugernavn' => 'kept', 'handling' => $handling, 'detaljer' => '', 'ip' => ''];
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

    public function test_a_row_whose_id_is_taken_gets_a_new_id_after_the_rows_that_keep_theirs(): void
    {
        self::boot();
        self::restoredBackup(3);

        // The replaced log went another way: its row 2 is another entry than the backup's, and rows 4 and 5 came later.
        $n = restore_log_putback([
            self::kept(2, '2026-11-20 09:00:00', 'other.2'),
            self::kept(4, '2026-11-20 09:00:01', 'kept.4'),
            self::kept(5, '2026-11-20 09:00:02', 'kept.5'),
        ]);

        self::assertSame(3, $n, 'every row the backup lacks goes back');
        self::assertSame([1 => 'backup.1', 2 => 'backup.2', 3 => 'backup.3', 4 => 'kept.4', 5 => 'kept.5', 6 => 'other.2'], self::log(),
            'rows 4 and 5 keep their ids, and the row whose id 2 is taken gets the next one after them');
        $next = (int) pg_fetch_result(pg_query(self::$conn, "SELECT nextval(pg_get_serial_sequence('audit_log', 'id'))"), 0, 0);
        self::assertSame(7, $next, 'the sequence ends past every row');
    }

    public function test_the_sequence_is_moved_on_postgresql_named_postgres_too(): void
    {
        // includes/online.php sets $db_type 'postgres' where connect.php names none
        self::boot('postgres');
        self::restoredBackup(3);

        $n = restore_log_putback([
            self::kept(2, '2026-11-20 09:00:00', 'other.2'),
            self::kept(4, '2026-11-20 09:00:01', 'kept.4'),
        ]);

        self::assertSame(2, $n);
        self::assertSame([1 => 'backup.1', 2 => 'backup.2', 3 => 'backup.3', 4 => 'kept.4', 5 => 'other.2'], self::log());
    }

    public function test_a_row_whose_id_a_row_just_put_back_took_gets_a_new_id_too(): void
    {
        self::boot();
        self::restoredBackup(3);

        $n = restore_log_putback([
            self::kept(4, '2026-11-20 09:00:00', 'kept.4a'),
            self::kept(4, '2026-11-20 09:00:01', 'kept.4b'),
        ]);

        self::assertSame(2, $n);
        self::assertSame([1 => 'backup.1', 2 => 'backup.2', 3 => 'backup.3', 4 => 'kept.4a', 5 => 'kept.4b'], self::log());
    }

    public function test_a_row_the_backup_has_is_not_put_back_twice(): void
    {
        self::boot();
        self::restoredBackup(3);

        $n = restore_log_putback([
            self::backupRow(2),
            self::backupRow(3),
            self::kept(4, '2026-11-20 09:00:00', 'kept.4'),
        ]);

        self::assertSame(1, $n);
        self::assertSame([1 => 'backup.1', 2 => 'backup.2', 3 => 'backup.3', 4 => 'kept.4'], self::log());
    }

    public function test_putting_the_same_rows_back_twice_puts_nothing_in_twice(): void
    {
        // SST-1113: the kept rows of a restore can be read again (a stop half way); a row that got a new id is there already.
        self::boot();
        self::restoredBackup(3);
        $rows = [
            self::kept(2, '2026-11-20 09:00:00', 'other.2'),
            self::kept(4, '2026-11-20 09:00:01', 'kept.4'),
        ];

        self::assertSame(2, restore_log_putback($rows));
        self::assertSame(0, restore_log_putback($rows), 'the second time every row is there');
        self::assertSame([1 => 'backup.1', 2 => 'backup.2', 3 => 'backup.3', 4 => 'kept.4', 5 => 'other.2'], self::log());
    }

    public function test_two_equal_rows_that_both_need_a_new_id_both_go_in_the_first_time(): void
    {
        self::boot();
        self::restoredBackup(3);
        $rows = [
            self::kept(2, '2026-11-20 09:00:00', 'same'),
            self::kept(3, '2026-11-20 09:00:00', 'same'),
        ];

        self::assertSame(2, restore_log_putback($rows), 'two entries of the replaced log, not one twice');
        self::assertSame(0, restore_log_putback($rows));
        self::assertSame([1 => 'backup.1', 2 => 'backup.2', 3 => 'backup.3', 4 => 'same', 5 => 'same'], self::log());
    }

    public function test_the_same_id_second_and_action_with_other_details_is_another_entry(): void
    {
        // Codex SST-1113 r1: only id, second and action were compared, so this entry was taken for the backup's and lost.
        self::boot();
        self::restoredBackup(3);
        $other = self::backupRow(2);
        $other['detaljer'] = 'another entry';

        self::assertSame(1, restore_log_putback([$other]));
        self::assertSame([1 => 'backup.1', 2 => 'backup.2', 3 => 'backup.3', 4 => 'backup.2'], self::log(), 'it goes back with a new id');
        self::assertSame(0, restore_log_putback([$other]), 'and only once');
    }

    public function test_values_that_would_run_into_the_next_column_are_another_entry(): void
    {
        // Codex SST-1113 r2: the content was one text joined with byte 0x1F, so these two rows read the same.
        self::boot();
        self::restoredBackup(3);
        self::exec("UPDATE audit_log SET detaljer = E'a\\x1fip=vb', ip = 'c' WHERE id = 2");
        $kept = self::backupRow(2);
        $kept['detaljer'] = 'a';
        $kept['ip'] = "b\x1fip=vc";

        self::assertSame(1, restore_log_putback([$kept]), 'another entry: it goes back with a new id');
        self::assertSame(0, restore_log_putback([$kept]));
        $q = pg_query(self::$conn, "SELECT detaljer, ip FROM audit_log WHERE id IN (2, 4) ORDER BY id");
        self::assertSame([['detaljer' => "a\x1fip=vb", 'ip' => 'c'], ['detaljer' => 'a', 'ip' => "b\x1fip=vc"]], pg_fetch_all($q), 'both intact');
    }

    public function test_a_stop_half_way_puts_equal_entries_back_one_for_one(): void
    {
        // Codex SST-1113 r1: two equal entries whose ids are taken; the second insert fails, the rows are put back again.
        self::boot();
        self::restoredBackup(2);
        $rows = [
            self::kept(1, '2026-11-20 09:00:00', 'same'),
            self::kept(2, '2026-11-20 09:00:00', 'same'),
        ];
        self::exec("ALTER TABLE audit_log ADD CONSTRAINT stop_at_4 CHECK (id <> 4)");
        try {
            restore_log_putback($rows);
            self::fail('the second insert should fail');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('stop_at_4', $e->getMessage());
        }
        self::assertSame([1 => 'backup.1', 2 => 'backup.2', 3 => 'same'], self::log(), 'one of the two is in');
        self::exec("ALTER TABLE audit_log DROP CONSTRAINT stop_at_4");

        self::assertSame(1, restore_log_putback($rows), 'the second one goes in now');
        self::assertSame(0, restore_log_putback($rows), 'and a third time nothing');
        self::assertSame([1 => 'backup.1', 2 => 'backup.2', 3 => 'same', 4 => 'same'], self::log());
    }

    /**
     * The source of one function in admin/restore.php, from `function` to its closing brace. restore.php is a page script
     * (session, includes, output), so the function is lifted out of its source rather than loaded with it.
     */
    private static function functionSource(string $name): string
    {
        $source = file_get_contents(self::PAGE);
        self::assertNotFalse($source, 'could not read admin/restore.php');
        $tokens = token_get_all($source);
        foreach ($tokens as $i => $token) {
            if (!is_array($token) || $token[0] !== T_FUNCTION) {
                continue;
            }
            $j = $i + 1;
            while (is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
                $j++;
            }
            if (!is_array($tokens[$j]) || $tokens[$j][0] !== T_STRING || $tokens[$j][1] !== $name) {
                continue;
            }
            $depth = 0;
            for ($k = $j; $k < count($tokens); $k++) {
                $text = is_array($tokens[$k]) ? $tokens[$k][1] : $tokens[$k];
                if ($text === '{' || (is_array($tokens[$k]) && in_array($tokens[$k][0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                    $depth++;
                } elseif ($text === '}') {
                    $depth--;
                    if ($depth === 0) {
                        return implode('', array_map(static fn($t) => is_array($t) ? $t[1] : $t, array_slice($tokens, $i, $k - $i + 1)));
                    }
                }
            }
        }
        self::fail("function $name() is gone from admin/restore.php");
    }
}
