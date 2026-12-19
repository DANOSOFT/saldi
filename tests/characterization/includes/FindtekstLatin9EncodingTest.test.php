<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * SST-1062: on a LATIN9 regnskab findtekst() converted its UTF-8 texts with ISO-8859-1, so € Š š Ž ž Œ œ Ÿ
 * (and signs such as – and ’) were stored in tekster and shown as "?". Pages there say charset ISO-8859-1,
 * which browsers read as Windows-1252, and db_escape_string() converts UTF-8 to Windows-1252 on a LATIN9
 * connection (MB-135), so the text is converted to Windows-1252: € is byte 0x80. findtekst_utf8() reads it back
 * the same way. A converted text that happens to be valid UTF-8 (ÅŠ is C5 8A) is stored as it is, not converted
 * a second time by db_escape_string().
 *
 * The database layer is stubbed: db_escape_string() normalizes like includes/db_query.php does for the
 * connection's encoding, and locateDir() points at a small fixture tekster.csv, so findtekst() runs its real
 * code paths without a database. Each test runs in a process of its own (findtekst() keeps a static).
 *
 * History:
 * 20261217 CL/MMR Created (SST-1062).
 * 20261217 CL/MMR Review (Codex): a stub that normalizes like db_escape_string(), ÅŠ and Å–Z stored and read back, own fixture folder per test.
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

	private string $dir = '';

	protected function setUp(): void
	{
		$this->cwd = (string) getcwd();
		$this->dir = sys_get_temp_dir() . '/findtekst-sst1062-' . bin2hex(random_bytes(8));
		foreach (array($this->dir . '/importfiler', $this->dir . '/page') as $folder) {
			if (!mkdir($folder, 0777, true)) {
				self::fail("Could not create the fixture folder $folder");
			}
		}
	}

	protected function tearDown(): void
	{
		chdir($this->cwd);
		self::removeTree($this->dir);
	}

	private static function removeTree(string $path): void
	{
		if (is_dir($path) && !is_link($path)) {
			foreach ((array) scandir($path) as $entry) {
				if ($entry !== '.' && $entry !== '..') {
					self::removeTree($path . '/' . $entry);
				}
			}
			rmdir($path);
		} elseif (file_exists($path) || is_link($path)) {
			unlink($path);
		}
	}

	/**
	 * @param string                    $dbEncode  $db_encode of the installation ('' when it is not set).
	 * @param bool                      $keyColumn Whether tekster has the tekst_key column.
	 * @param array<string,mixed>|false $keyRow    The tekster row found for a tekst_key, or false.
	 * @param array<string,mixed>|false $idRow     The tekster row found for a tekst_id, or false.
	 * @param bool|null                 $utf8Conn  Whether the connection is UTF8; null: as db_connect() sets it from $db_encode.
	 */
	private function boot(string $dbEncode, bool $keyColumn = false, $keyRow = false, $idRow = false, ?bool $utf8Conn = null): void
	{
		if (file_put_contents($this->dir . '/importfiler/tekster.csv', implode("\n", [
			"1\tDansk\tEnglish\tNorsk",
			"995\t" . self::TEXT . "\tRate\tSats",
			"996\tÅŠ\tÅŠ\tÅŠ",
			"997\tÅ–Z\tÅ–Z\tÅ–Z",
			"",
		])) === false) {
			self::fail('Could not write the fixture tekster.csv');
		}
		$GLOBALS['__fixtureDir'] = $this->dir;
		$GLOBALS['__keyColumn'] = $keyColumn;
		$GLOBALS['__keyRow'] = $keyRow;
		$GLOBALS['__idRow'] = $idRow;
		$GLOBALS['__writes'] = [];
		$GLOBALS['__connUtf8'] = $utf8Conn ?? ($dbEncode === 'UTF8');
		$GLOBALS['db'] = 'tenant_db';
		$GLOBALS['sqdb'] = 'master_db';
		if ($dbEncode === '') {
			unset($GLOBALS['db_encode']);
		} else {
			$GLOBALS['db_encode'] = $dbEncode;
		}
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
			function locateDir($d) { return $GLOBALS["__fixtureDir"] . "/" . $d; }
		');
		if (!function_exists('db_escape_string')) {
			/** The normalization of db_escape_string() in includes/db_query.php for the connection encoding, then the quoting. */
			function db_escape_string($s, bool $normalizeEncoding = true)
			{
				$s = (string) $s;
				if ($normalizeEncoding) {
					if ($GLOBALS['__connUtf8']) {
						if (!mb_check_encoding($s, 'UTF-8')) {
							$s = mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
						}
					} elseif (preg_match('/[\x80-\xFF]/', $s) && mb_check_encoding($s, 'UTF-8')) {
						$s = mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
					}
				}
				return addslashes($s);
			}
		}
		require dirname(__DIR__, 3) . '/includes/stdFunc/findTxt.php';
		require dirname(__DIR__, 3) . '/includes/stdFunc/findTxtUtf8.php';
		// Run as a page one folder down, so findtekst()'s "../importfiler/..." paths are the fixture's files
		chdir($this->dir . '/page');
	}

	/** The 'id|default' argument; built here so guardrails do not compare a fixture text with the real tekster.csv. */
	private static function call(string $id, string $default): string
	{
		return $id . '|' . $default;
	}

	/** The text the last write stored, as the database gets it (the quoting of the stub undone). */
	private static function lastStored(): string
	{
		$q = (string) end($GLOBALS['__writes']);
		if (preg_match("/^update tekster set tekst='((?:[^'\\\\]|\\\\.)*)' where id=/s", $q, $m)
			|| preg_match("/,'((?:[^'\\\\]|\\\\.)*)'\\)$/s", $q, $m)) {
			return stripslashes($m[1]);
		}
		self::fail("No stored text in the write: $q");
	}

	public function testCsvTextIsStoredAndShownInWindows1252(): void
	{
		$this->boot('LATIN9');
		self::assertSame(bin2hex(self::STORED), bin2hex(findtekst('995', 1)));
		self::assertCount(1, $GLOBALS['__writes']);
		self::assertStringContainsString("values ('1','995',", $GLOBALS['__writes'][0]);
		self::assertSame(bin2hex(self::STORED), bin2hex(self::lastStored()), 'the row in tekster must keep the signs, not "?"');
	}

	public function testStoredTextIsReturnedAsItIs(): void
	{
		// A later lookup reads the row back: no conversion on the way out
		$this->boot('LATIN9', false, false, ['id' => 7, 'tekst' => self::STORED]);
		self::assertSame(bin2hex(self::STORED), bin2hex(findtekst('995', 1)));
		self::assertSame([], $GLOBALS['__writes']);
	}

	public function testNumericDefaultTextIsWindows1252(): void
	{
		// No row and no csv line: the call's default text is shown (findTxt.php, after the csv files)
		$this->boot('LATIN9');
		self::assertSame(bin2hex(self::STORED), bin2hex(findtekst(self::call('4981', self::TEXT), 1)));
		self::assertSame([], $GLOBALS['__writes']);
	}

	public function testKeyFallbackWithoutKeyColumnIsWindows1252(): void
	{
		$this->boot('LATIN9');
		self::assertSame(bin2hex(self::STORED), bin2hex(findtekst(self::call('sst1062.rate', self::TEXT), 1)));
	}

	public function testKeyWithDashRowReturnsItsFallbackInWindows1252(): void
	{
		$this->boot('LATIN9', true, ['id' => 3, 'tekst' => '-']);
		self::assertSame(bin2hex(self::STORED), bin2hex(findtekst(self::call('sst1062.rate', self::TEXT), 1)));
	}

	public function testSelfHealedKeyIsStoredInWindows1252(): void
	{
		$this->boot('LATIN9', true);
		self::assertSame(bin2hex(self::STORED), bin2hex(findtekst(self::call('sst1062.rate', self::TEXT), 1)));
		self::assertCount(1, $GLOBALS['__writes']);
		self::assertStringContainsString("insert into tekster(sprog_id,tekst_key,tekst) values ('1','sst1062.rate',", $GLOBALS['__writes'][0]);
		self::assertSame(bin2hex(self::STORED), bin2hex(self::lastStored()));
	}

	/** @return array<string, array{string, string}> csv id, the text in Windows-1252 (which is also valid UTF-8) */
	public static function textsThatLookLikeUtf8(): array
	{
		return ['Å Š (C5 8A)' => ['996', "\xC5\x8A"], 'Å – Z (C5 96 5A)' => ['997', "\xC5\x96Z"]];
	}

	/** Codex review: db_escape_string() read C5 8A as "Ŋ" and converted it again, so the row got "?" for both letters. */
	#[DataProvider('textsThatLookLikeUtf8')]
	public function testAConvertedTextThatIsValidUtf8IsStoredAsItIs(string $id, string $stored): void
	{
		$this->boot('LATIN9');
		self::assertSame(bin2hex($stored), bin2hex(findtekst($id, 1)));
		self::assertSame(bin2hex($stored), bin2hex(self::lastStored()), 'csv insert');
		$utf8 = mb_convert_encoding($stored, 'UTF-8', 'Windows-1252');
		// Read back from the stored row, also as UTF-8
		$_SESSION = [];
		$GLOBALS['__idRow'] = ['id' => 7, 'tekst' => self::lastStored()];
		self::assertSame(bin2hex($stored), bin2hex(findtekst($id, 1)));
		$_SESSION = [];
		self::assertSame($utf8, findtekst_utf8($id, 1));
	}

	#[DataProvider('textsThatLookLikeUtf8')]
	public function testAKeyTextThatIsValidUtf8IsStoredAsItIs(string $id, string $stored): void
	{
		$utf8 = mb_convert_encoding($stored, 'UTF-8', 'Windows-1252');
		// Self-heal insert
		$this->boot('LATIN9', true);
		self::assertSame(bin2hex($stored), bin2hex(findtekst(self::call('sst1062.demo', $utf8), 1)));
		self::assertStringContainsString('insert into tekster', (string) end($GLOBALS['__writes']));
		self::assertSame(bin2hex($stored), bin2hex(self::lastStored()), 'key insert');
		// Placeholder update (the row's tekst is the key itself)
		$_SESSION = [];
		$GLOBALS['__writes'] = [];
		$GLOBALS['__keyRow'] = ['id' => 9, 'tekst' => 'sst1062.other'];
		self::assertSame(bin2hex($stored), bin2hex(findtekst(self::call('sst1062.other', $utf8), 1)));
		self::assertStringContainsString('update tekster set tekst=', (string) end($GLOBALS['__writes']));
		self::assertSame(bin2hex($stored), bin2hex(self::lastStored()), 'placeholder update');
	}

	public function testATextThatIsNotUtf8KeepsTheNormalEscaping(): void
	{
		// $db_encode not set but a UTF8 connection: db_escape_string() still reads the Windows-1252 text into UTF-8
		$this->boot('', false, false, false, true);
		self::assertSame(bin2hex(self::STORED), bin2hex(findtekst('995', 1)));
		self::assertSame(self::TEXT, self::lastStored());
	}

	public function testFindtekstUtf8ReadsTheStoredBytesBack(): void
	{
		// Both ways: a csv text and a row stored earlier come out as the UTF-8 text
		$this->boot('LATIN9');
		self::assertSame(self::TEXT, findtekst_utf8('995', 1));
		$_SESSION = [];
		$GLOBALS['__idRow'] = ['id' => 7, 'tekst' => self::STORED];
		if (!unlink($this->dir . '/importfiler/tekster.csv')) {
			self::fail('Could not remove the fixture tekster.csv');
		}
		self::assertSame(self::TEXT, findtekst_utf8('995', 1));
	}

	public function testUtf8InstallationIsUnchanged(): void
	{
		$this->boot('UTF8');
		self::assertSame(self::TEXT, findtekst('995', 1));
		self::assertSame(self::TEXT, self::lastStored());
		$_SESSION = [];
		self::assertSame(self::TEXT, findtekst(self::call('4981', self::TEXT), 1));
		self::assertSame(self::TEXT, findtekst_utf8('995', 1));
		$_SESSION = [];
		self::assertSame('ÅŠ', findtekst('996', 1));
		self::assertSame('ÅŠ', self::lastStored());
	}

	public function testMasterDatabaseLookupIsUnchanged(): void
	{
		// In the master database (no regnskab) findtekst() returns the csv text as it is, also on LATIN9
		$this->boot('LATIN9');
		$GLOBALS['db'] = 'master_db';
		self::assertSame(self::TEXT, findtekst('995', 1));
		self::assertSame([], $GLOBALS['__writes']);
	}
}
