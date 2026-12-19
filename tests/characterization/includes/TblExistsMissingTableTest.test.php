<?php
// tests/characterization/includes/TblExistsMissingTableTest.test.php
//
// History:
// 20261217 CL/MMR SST-1058 Created.

declare(strict_types=1);

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * tbl_exists() (includes/db_query.php) on PostgreSQL, and the activity log that depends on it (audit_ready() and
 * audit_log() in includes/permissions.php).
 *
 * A refused POST (perm_require_post_csrf(), SST-1058 on admin/vis_regnskaber.php) writes an audit entry. audit_ready()
 * asks tbl_exists('audit_log'), and on an administration database without that table (index/install.php does not create
 * it) tbl_exists() read 'tablename' from the false of an empty result: "Trying to access array offset on false" on every
 * refused request. A missing table is now 0 without a warning; a present one is 1, and the entry is written.
 *
 * Runs the real includes/db_query.php on the owned SQL fixture database. The tables live in a private schema of this test
 * and are dropped with it; every PHP warning fails the test.
 */
#[RunTestsInSeparateProcesses]
final class TblExistsMissingTableTest extends TestCase
{
	/** @var \PgSql\Connection|null */
	private $connection = null;
	private string $schema = '';
	private string $runtimeDir = '';
	private string $originalDirectory = '';

	protected function setUp(): void
	{
		require_once __DIR__ . '/../support/database/TestDatabase.php';
		$reason = TestDatabase::unavailableReason();
		if ($reason !== null) {
			self::markTestSkipped($reason);
		}
		// Query logging gets private runtime storage, as in DatabaseCompatibilityTest.
		$this->originalDirectory = (string) getcwd();
		putenv('SALDI_SHARED_FILE_GROUP=' . posix_getgrgid(posix_getegid())['name']);
		$this->runtimeDir = sys_get_temp_dir() . '/saldi_tblexists_' . bin2hex(random_bytes(8));
		mkdir($this->runtimeDir . '/temp', 0700, true);
		chdir($this->runtimeDir);

		$database = TestDatabase::sqlFixture(static::class)->name();
		$this->connection = TestDatabase::connect($database);
		$GLOBALS['connection'] = $this->connection;
		$GLOBALS['db_type'] = 'postgresql';
		$GLOBALS['db_encode'] = 'UTF8';
		$GLOBALS['db'] = $database;
		$GLOBALS['sqdb'] = $database;
		$GLOBALS['db_skriv_id'] = 1;
		$GLOBALS['brugernavn'] = 'sst1058';
		$GLOBALS['bruger_id'] = 0;
		$GLOBALS['s_id'] = '';
		$GLOBALS['db_transaktion_depth'] = 0;
		$_SERVER['REQUEST_URI'] = '/tests';
		$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
		require_once __DIR__ . '/../../../includes/db_query.php';
		require_once __DIR__ . '/../../../includes/permissions.php';

		$this->schema = 'tblx_' . bin2hex(random_bytes(6));
		$this->sql("CREATE SCHEMA {$this->schema}");
		$this->sql("SET search_path TO {$this->schema}");
		set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
			throw new ErrorException($message, 0, $severity, $file, $line);
		});
	}

	protected function tearDown(): void
	{
		restore_error_handler();
		if ($this->connection !== null && $this->schema !== '') {
			@pg_query($this->connection, "DROP SCHEMA IF EXISTS {$this->schema} CASCADE");
		}
		if ($this->originalDirectory !== '') {
			chdir($this->originalDirectory);
		}
		if ($this->runtimeDir !== '' && is_dir($this->runtimeDir)) {
			$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->runtimeDir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
			foreach ($files as $file) {
				$file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
			}
			rmdir($this->runtimeDir);
		}
	}

	private function sql(string $query): \PgSql\Result
	{
		$result = pg_query($this->connection, $query);
		self::assertNotFalse($result, (string) pg_last_error($this->connection));
		return $result;
	}

	public function testAMissingTableIsZeroWithoutAWarningAndAPresentOneIsOne(): void
	{
		$name = $this->schema . '_t'; # unique, so no other schema of the fixture database has it
		self::assertSame(0, tbl_exists($name));
		$this->sql("CREATE TABLE $name (id int)");
		self::assertSame(1, tbl_exists($name));
	}

	public function testTheActivityLogIsSkippedWithoutAuditLogAndWrittenWithIt(): void
	{
		$present = pg_fetch_row($this->sql("SELECT count(*) FROM pg_tables WHERE tablename = 'audit_log'"));
		if ((int) $present[0] > 0) {
			self::markTestSkipped('the fixture database already has an audit_log table outside this test schema');
		}
		self::assertFalse(audit_ready(), 'no audit_log: not ready, and no warning');
		audit_log('csrf', 'token /admin/vis_regnskaber.php');

		// As includes/betweenUpdates.php creates it on PostgreSQL.
		$this->sql("CREATE TABLE audit_log (id serial PRIMARY KEY, tidspunkt timestamp DEFAULT now(), bruger_id integer,
			brugernavn varchar(80), handling varchar(60) NOT NULL, objekt_type varchar(30), objekt_id varchar(60), detaljer text,
			ip varchar(45), kilde varchar(30))");
		self::assertTrue(audit_ready(), 'a missing table is asked again, so the table is found once it exists');
		audit_log('csrf', 'token /admin/vis_regnskaber.php');
		$rows = pg_fetch_all($this->sql('SELECT handling, detaljer FROM audit_log'));
		self::assertSame([['handling' => 'csrf', 'detaljer' => 'token /admin/vis_regnskaber.php']], $rows);
	}
}
