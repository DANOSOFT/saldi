<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * kostpriser_vare_id_transdate_idx, the cost price history's index by item and date (includes/opdat_func/costPriceHistoryIndex.php,
 * called at the end of includes/betweenUpdates.php, and includes/opretfunc.php for a new ledger).
 *
 * lager/productsIncludes/updateProductPrice.php reads the history by vare_id and transdate on every cost change. The index came from
 * includes/opdat_5.0.php, which a ledger created at 5.1.0 or later never runs, so such a ledger had only the primary key.
 *
 * The PostgreSQL tests run on a real Postgres with search_path set to pg_temp, so every table is a TEMP table and nothing in the
 * shared SQL fixture database (TestDatabase::sqlFixture()) is read or changed. A query that fails fails the test.
 * The MySQL test answers the lookups with doubles, as there is no MySQL server in CI.
 *
 * History:
 * 20261211 CL/MMR Created (SST-1088, review on PR #1275).
 * 20261211 CL/MMR Codex round 14: pg_query() without @, so a failing query shows its warning as well as the exception.
 */
#[RunTestsInSeparateProcesses]
final class CostPriceHistoryIndexTest extends TestCase
{
	private const ROOT = __DIR__ . '/../../..';
	/** kostpriser as includes/opretfunc.php has always created it. */
	private const TABLE = "CREATE TABLE kostpriser (id SERIAL NOT NULL, vare_id integer, transdate date, kostpris numeric(15,3), PRIMARY KEY (id))";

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
		$GLOBALS['__cphi_conn'] = $conn;
		eval('
			function db_select($q, $where = "", $global = false) {
				$r = pg_query($GLOBALS["__cphi_conn"], $q);
				if ($r === false) {
					throw new \RuntimeException(pg_last_error($GLOBALS["__cphi_conn"]) . " in: " . $q);
				}
				return $r;
			}
			function db_modify($q, $where = "", $global = false) { return db_select($q, $where); }
			function db_fetch_array($r) { return pg_fetch_array($r); }
			function db_escape_string($s) { return pg_escape_string($GLOBALS["__cphi_conn"], (string) $s); }
		');
		require_once self::ROOT . '/includes/std_func.php';
		require_once self::ROOT . '/includes/opdat_func/costPriceHistoryIndex.php';

		self::exec("SET search_path TO pg_temp");
		self::exec("CREATE TEMP TABLE costpricehistoryindex_probe (id integer)");
		self::assertStringStartsWith('pg_temp', (string) pg_fetch_result(pg_query($conn, "SELECT current_schema()"), 0, 0));
	}

	private static function exec(string $sql): void
	{
		if (pg_query(self::$conn, $sql) === false) {
			throw new \RuntimeException(pg_last_error(self::$conn) . ' in: ' . $sql);
		}
	}

	/**
	 * @return array<string, string> kostpriser's indexes in the temporary schema, name => definition.
	 */
	private static function indexes(): array
	{
		$q = pg_query(self::$conn, "SELECT indexname, indexdef FROM pg_indexes WHERE tablename = 'kostpriser' AND schemaname = current_schema() ORDER BY indexname");
		$indexes = [];
		while ($r = pg_fetch_assoc($q)) {
			$indexes[$r['indexname']] = $r['indexdef'];
		}
		return $indexes;
	}

	/** Whether the advisory lock the migration takes is free again (tried and released on a second connection). */
	private static function lockIsFree(): bool
	{
		$other = TestDatabase::connect(TestDatabase::sqlFixture(static::class)->name());
		try {
			$free = pg_fetch_result(pg_query($other, "SELECT pg_try_advisory_lock(hashtext('saldi_kostpriser_idx'))"), 0, 0) === 't';
			if ($free) {
				pg_query($other, "SELECT pg_advisory_unlock(hashtext('saldi_kostpriser_idx'))");
			}
			return $free;
		} finally {
			pg_close($other);
		}
	}

	public function test_a_ledger_created_at_5_1_gets_the_index_once(): void
	{
		self::boot();
		self::exec(self::TABLE);
		self::exec("INSERT INTO kostpriser (vare_id, transdate, kostpris) VALUES (7, '2026-12-01', 110), (7, '2026-12-02', 120)");
		self::assertSame(['kostpriser_pkey'], array_keys(self::indexes()), 'only the primary key before the login');

		self::assertSame('added', addCostPriceHistoryIndex('postgresql'));
		self::assertStringEndsWith('USING btree (vare_id, transdate)', self::indexes()['kostpriser_vare_id_transdate_idx'] ?? '');
		self::assertTrue(self::lockIsFree(), 'the lock is released after the index is made');
		self::assertSame('2', (string) pg_fetch_result(pg_query(self::$conn, "SELECT count(*) FROM kostpriser WHERE vare_id = 7"), 0, 0), 'the history is kept');

		self::assertSame('present', addCostPriceHistoryIndex('postgresql'), 'the next login adds nothing');
		self::assertCount(2, self::indexes());
	}

	public function test_a_new_ledger_is_created_with_the_index(): void
	{
		self::boot();
		$source = (string) file_get_contents(self::ROOT . '/includes/opretfunc.php');
		self::assertSame(1, preg_match('/"(CREATE TABLE kostpriser \(\$id_column,[^"]*)"[^\n]*\n\s*db_modify\("(CREATE INDEX [^"]*)"/', $source, $m),
			'includes/opretfunc.php creates kostpriser and then its index');
		self::exec(str_replace('$id_column', 'id SERIAL NOT NULL', str_replace('$decimal_type', 'numeric', $m[1])));
		self::exec($m[2]);

		self::assertStringEndsWith('USING btree (vare_id, transdate)', self::indexes()['kostpriser_vare_id_transdate_idx'] ?? '');
		self::assertSame('present', addCostPriceHistoryIndex('postgresql'), 'its first login adds nothing');
		self::assertTrue(self::lockIsFree(), 'and takes no lock it keeps');
	}

	public function test_a_ledger_that_ran_opdat_5_0_keeps_its_index(): void
	{
		self::boot();
		self::exec(self::TABLE);
		self::exec("CREATE INDEX IF NOT EXISTS kostpriser_vare_id_transdate_idx ON kostpriser (vare_id, transdate)"); // includes/opdat_5.0.php

		self::assertSame('present', addCostPriceHistoryIndex('postgresql'));
		self::assertCount(2, self::indexes());
	}

	public function test_betweenUpdates_calls_the_migration(): void
	{
		$source = (string) file_get_contents(self::ROOT . '/includes/betweenUpdates.php');
		self::assertStringContainsString("require_once __DIR__ . '/opdat_func/costPriceHistoryIndex.php';\naddCostPriceHistoryIndex(\$db_type);", $source);
	}

	public function test_mysql_creates_the_index_under_the_lock_or_waits_for_the_next_login(): void
	{
		$GLOBALS['__cphi_log'] = [];
		$GLOBALS['__cphi_index'] = false;
		$GLOBALS['__cphi_lock'] = '1';
		eval('
			function db_select($q, $where = "", $global = false) {
				$GLOBALS["__cphi_log"][] = $q;
				if (strpos($q, "information_schema.statistics") !== false) {
					return new ArrayIterator($GLOBALS["__cphi_index"] ? [["index_name" => "kostpriser_vare_id_transdate_idx"]] : []);
				}
				if (strpos($q, "GET_LOCK(") !== false) {
					return new ArrayIterator([["acquired" => $GLOBALS["__cphi_lock"]]]);
				}
				return new ArrayIterator([]);
			}
			function db_modify($q, $where = "", $global = false) {
				$GLOBALS["__cphi_log"][] = $q;
				$GLOBALS["__cphi_index"] = true;
				return "0\t";
			}
			function db_fetch_array($rows) {
				if (!$rows instanceof ArrayIterator || !$rows->valid()) {
					return false;
				}
				$row = $rows->current();
				$rows->next();
				return $row;
			}
			function db_escape_string($s) { return addslashes((string) $s); }
		');
		require_once self::ROOT . '/includes/std_func.php';
		require_once self::ROOT . '/includes/opdat_func/costPriceHistoryIndex.php';

		// Another login holds the lock for 30 s: nothing is created, the next login tries again.
		$GLOBALS['__cphi_lock'] = '0';
		self::assertSame('busy', addCostPriceHistoryIndex('mysqli'));
		self::assertFalse($GLOBALS['__cphi_index']);

		$GLOBALS['__cphi_lock'] = '1';
		$GLOBALS['__cphi_log'] = [];
		self::assertSame('added', addCostPriceHistoryIndex('mysql'));
		$log = $GLOBALS['__cphi_log'];
		self::assertStringContainsString('table_schema = DATABASE()', $log[0], 'the lookup is limited to this database');
		self::assertStringContainsString('GET_LOCK(', $log[1]);
		self::assertStringContainsString('information_schema.statistics', $log[2], 'looked up again under the lock');
		self::assertSame('CREATE INDEX kostpriser_vare_id_transdate_idx ON kostpriser (vare_id, transdate)', $log[3], 'MySQL 8 has no IF NOT EXISTS here');
		self::assertStringContainsString('RELEASE_LOCK(', $log[4]);
		self::assertCount(5, $log);

		$GLOBALS['__cphi_log'] = [];
		self::assertSame('present', addCostPriceHistoryIndex('mysqli'), 'the next login adds nothing');
		self::assertCount(1, $GLOBALS['__cphi_log'], 'and takes no lock');
	}
}
