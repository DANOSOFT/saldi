<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * SST-1062: on a LATIN9 regnskab findtekst() converted its UTF-8 texts with ISO-8859-1, so € Š š Ž ž Œ œ Ÿ
 * (and signs such as – and ’) were stored in tekster and shown as "?". Pages there say charset ISO-8859-1,
 * which browsers read as Windows-1252, and db_escape_string() converts UTF-8 to Windows-1252 on a LATIN9
 * connection (MB-135), so the text is converted to Windows-1252: € is byte 0x80. findtekst_utf8() reads it back
 * the same way.
 *
 * The database layer is stubbed and locateDir() points at a small fixture tekster.csv, so findtekst() runs its
 * real code paths without a database. Each test runs in a process of its own (findtekst() keeps a static).
 *
 * History:
 * 20261217 CL/MMR Created (SST-1062).
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class FindtekstLatin9EncodingTest extends TestCase
{
	/** The text of the fixture, UTF-8 as in tekster.csv. */
	private const TEXT = 'Sats € Œ Š Ž Ÿ š ž œ – æøå';

	/** The same text in Windows-1252, as the browser reads a page that says ISO-8859-1. */
	private const STORED = "Sats \x80 \x8C \x8A \x8E \x9F \x9A \x9E \x9C \x96 \xE6\xF8\xE5";

	private string $cwd = '';

	protected function setUp(): void
	{
		$this->cwd = (string) getcwd();
	}

	protected function tearDown(): void
	{
		chdir($this->cwd);
	}

	/**
	 * @param string            $dbEncode  $db_encode of the installation.
	 * @param bool              $keyColumn Whether tekster has the tekst_key column.
	 * @param array<string,mixed>|false $keyRow    The tekster row found for a tekst_key, or false.
	 * @param array<string,mixed>|false $idRow     The tekster row found for a tekst_id, or false.
	 */
	private static function boot(string $dbEncode, bool $keyColumn = false, $keyRow = false, $idRow = false): void
	{
		$dir = sys_get_temp_dir() . '/findtekst-sst1062-' . getmypid();
		@mkdir($dir . '/importfiler', 0777, true);
		@mkdir($dir . '/page', 0777, true);
		file_put_contents($dir . '/importfiler/tekster.csv', implode("\n", [
			"1\tDansk\tEnglish\tNorsk",
			"995\t" . self::TEXT . "\tRate\tSats",
			"",
		]));
		$GLOBALS['__fixtureDir'] = $dir;
		$GLOBALS['__keyColumn'] = $keyColumn;
		$GLOBALS['__keyRow'] = $keyRow;
		$GLOBALS['__idRow'] = $idRow;
		$GLOBALS['__writes'] = [];
		$GLOBALS['db'] = 'tenant_db';
		$GLOBALS['sqdb'] = 'master_db';
		$GLOBALS['db_encode'] = $dbEncode;
		$GLOBALS['db_type'] = 'pgsql';
		$GLOBALS['bruger_id'] = 1;
		$GLOBALS['webservice'] = null;
		$_SESSION = [];
		eval('
			function db_select($q, $where = "") { return $q; }
			function db_fetch_array($q) {
				if (strpos($q, "column_name=\'tekst_key\'") !== false) return $GLOBALS["__keyColumn"] ? ["column_name" => "tekst_key"] : false;
				if (strpos($q, "information_schema") !== false) return ["column_name" => "tekst"];
				if (strpos($q, "where tekst_key=") !== false) return $GLOBALS["__keyRow"];
				if (strpos($q, "from tekster where tekst_id") !== false) return $GLOBALS["__idRow"];
				return false;
			}
			function db_modify($q, $where = "") { $GLOBALS["__writes"][] = $q; return true; }
			function db_escape_string($s) { return addslashes((string) $s); }
			function locateDir($d) { return $GLOBALS["__fixtureDir"] . "/" . $d; }
		');
		require dirname(__DIR__, 3) . '/includes/stdFunc/findTxt.php';
		require dirname(__DIR__, 3) . '/includes/stdFunc/findTxtUtf8.php';
		// Run as a page one folder down, so findtekst()'s "../importfiler/..." paths are the fixture's files
		chdir($dir . '/page');
	}

	/** The 'id|default' argument; built here so guardrails do not compare a fixture text with the real tekster.csv. */
	private static function call(string $id, string $default): string
	{
		return $id . '|' . $default;
	}

	public function testCsvTextIsStoredAndShownInWindows1252(): void
	{
		self::boot('LATIN9');
		self::assertSame(bin2hex(self::STORED), bin2hex(findtekst('995', 1)));
		self::assertCount(1, $GLOBALS['__writes']);
		self::assertStringContainsString("values ('1','995','" . self::STORED . "')", $GLOBALS['__writes'][0], 'the row in tekster must keep the signs, not "?"');
	}

	public function testStoredTextIsReturnedAsItIs(): void
	{
		// A later lookup reads the row back: no conversion on the way out
		self::boot('LATIN9', false, false, ['id' => 7, 'tekst' => self::STORED]);
		self::assertSame(bin2hex(self::STORED), bin2hex(findtekst('995', 1)));
		self::assertSame([], $GLOBALS['__writes']);
	}

	public function testNumericDefaultTextIsWindows1252(): void
	{
		// No row and no csv line: the call's default text is shown (findTxt.php, after the csv files)
		self::boot('LATIN9');
		self::assertSame(bin2hex(self::STORED), bin2hex(findtekst(self::call('4981', self::TEXT), 1)));
		self::assertSame([], $GLOBALS['__writes']);
	}

	public function testKeyFallbackWithoutKeyColumnIsWindows1252(): void
	{
		self::boot('LATIN9');
		self::assertSame(bin2hex(self::STORED), bin2hex(findtekst(self::call('sst1062.rate', self::TEXT), 1)));
	}

	public function testKeyWithDashRowReturnsItsFallbackInWindows1252(): void
	{
		self::boot('LATIN9', true, ['id' => 3, 'tekst' => '-']);
		self::assertSame(bin2hex(self::STORED), bin2hex(findtekst(self::call('sst1062.rate', self::TEXT), 1)));
	}

	public function testSelfHealedKeyIsStoredInWindows1252(): void
	{
		self::boot('LATIN9', true);
		self::assertSame(bin2hex(self::STORED), bin2hex(findtekst(self::call('sst1062.rate', self::TEXT), 1)));
		self::assertCount(1, $GLOBALS['__writes']);
		self::assertStringContainsString("'" . self::STORED . "')", $GLOBALS['__writes'][0]);
	}

	public function testFindtekstUtf8ReadsTheStoredBytesBack(): void
	{
		// Both ways: a csv text and a row stored earlier come out as the UTF-8 text
		self::boot('LATIN9');
		self::assertSame(self::TEXT, findtekst_utf8('995', 1));
		self::serveFromRow();
		self::assertSame(self::TEXT, findtekst_utf8('995', 1));
	}

	/** Same process as the boot() before it: serve 995 from a stored row instead of the csv. */
	private static function serveFromRow(): void
	{
		$_SESSION = [];
		$GLOBALS['__idRow'] = ['id' => 7, 'tekst' => self::STORED];
		unlink($GLOBALS['__fixtureDir'] . '/importfiler/tekster.csv');
	}

	public function testUtf8InstallationIsUnchanged(): void
	{
		self::boot('UTF8');
		self::assertSame(self::TEXT, findtekst('995', 1));
		self::assertStringContainsString("values ('1','995','" . self::TEXT . "')", $GLOBALS['__writes'][0]);
		$_SESSION = [];
		self::assertSame(self::TEXT, findtekst(self::call('4981', self::TEXT), 1));
		self::assertSame(self::TEXT, findtekst_utf8('995', 1));
	}

	public function testMasterDatabaseLookupIsUnchanged(): void
	{
		// In the master database (no regnskab) findtekst() returns the csv text as it is, also on LATIN9
		self::boot('LATIN9');
		$GLOBALS['db'] = 'master_db';
		self::assertSame(self::TEXT, findtekst('995', 1));
		self::assertSame([], $GLOBALS['__writes']);
	}
}
