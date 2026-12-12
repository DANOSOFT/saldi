<?php
// 20261209 CL/ASR Created: the finance exports (includes/stdFunc/finansExport.php, finans/tempDownload.php) are named per user, guarded in their folder and served to their own logged-in user only.
//                 No finance page links a file in temp/ by its address.
// 20261209 CL/ASR finans_csv_cell(): a text cell keeps its columns and never runs as a formula; every export's free texts go through it.
// 20261210 CL/ASR A file goes to who may open a page that writes it, in either enforcement mode (SOL-B1, SOL-B2); each export's pages are held to what they declare.
//                 The download runs without a server buffer, and its answer is the file alone (SOL-B3).
// 20261210 CL/ASR Merge with the reports' area: a kind that several reports write takes the report as a part of its name (rapport-kontokort_7.csv), served under the kind's old name; Emballage's texts go through one helper (emballage_csv_field()), so the file calls the cell once.
// 20261210 CL/ASR The help finds Kontokort's and Regnskab Basis's CSV links by their download address (KKS3, RB3).
// 20261210 CL/ASR A user's export carries the login's secret in its name and goes to that login only; the SAF-T file a random secret; the names without one go once at login (KNOWN-export-names).
//                 A CSV is sent with the charset it is written in (ISO-8859-1, Regnskab Basis UTF-8).
// 20261210 CL/ASR The help finds Budget's CSV link by its download address too (BU5, help661r-01).
// 20261210 CL/ASR The login's clean-up is read up to the next block of includes/betweenUpdates.php, as more blocks follow it.
// 20261210 CL/ASR (review) The secret is the login's random one for the company and the user (finans_export_login_secret(), finans_export_token()).
//                 The next login of a browser that keeps its session id gets a new one and none of the earlier login's files, and logout removes the login's exports.
//                 The clean-up at login takes the names of the session's secret too, and a LATIN9 company's CSV is ISO-8859-15.
// 20261210 CL/ASR (review) Two revisors (both user -1) write the same report and each fetches their own; another login's file stays until no login has written it for a day.
//                 Logout removes the login's files of every user and company it wrote them for (the cash register's change of user, a revisor's next company).
// 20261210 CL/ASR Every login removes the company's exports that no login has written for a day, not only a page that writes one (SEC661-F4-02).
// 20261211 CL/ASR Merge with master (SST-1073): Kontrolspor writes every field of a line through master's $csvField, which calls finans_csv_cell() once for all of them (numbers, dates and times come out as before).
// 20261211 CL/ASR Merge with master (SST-967): an empty rights string gives no right, as includes/online.php has refused it since #1067.

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/stdFunc/finansExport.php';

final class finansExport extends TestCase
{
	private string $root = '';
	private string $cwd = '';
	/** The secret part of this process's export names (finans_export_login_token(): no session, the secret of the run). */
	private string $t = '';

	protected function setUp(): void
	{
		// the pages run in finans/ and reach the company's folder as ../temp/<db>/
		$this->cwd = (string) getcwd();
		$this->root = sys_get_temp_dir() . '/finans_export_' . bin2hex(random_bytes(6));
		mkdir($this->root . '/finans', 0700, true);
		mkdir($this->root . '/temp/stubdb', 0700, true);
		chdir($this->root . '/finans');
		$GLOBALS['db'] = 'stubdb';
		$GLOBALS['bruger_id'] = 7;
		$this->t = finans_export_login_token();
	}

	protected function tearDown(): void
	{
		chdir($this->cwd);
		$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
		foreach ($it as $entry) {
			$entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
		}
		rmdir($this->root);
		unset($GLOBALS['db'], $GLOBALS['bruger_id']);
	}

	/** The pattern of the folder's .htaccess, as PHP reads it. */
	private static function guardPattern(string $htaccess): string
	{
		self::assertSame(1, preg_match('/^<FilesMatch "(.+)">$/m', $htaccess, $m), $htaccess);
		return '~' . $m[1] . '~';
	}

	public function testAnExportIsNamedForItsUserAndItsFolderIsGuardedOnce(): void
	{
		file_put_contents('../temp/stubdb/rapport.csv', 'an old statement under the fixed name');
		$path = finans_export_path('rapport');
		self::assertSame('../temp/stubdb/rapport_7_' . $this->t . '.csv', $path);
		self::assertFileDoesNotExist('../temp/stubdb/rapport.csv', 'the file under the fixed name is removed');
		self::assertSame('tempDownload.php?f=rapport_7_' . $this->t . '.csv', finans_export_url($path));
		// the budget keeps the name it had, with the secret at its end
		self::assertSame('../temp/stubdb/budget_20261-202612_7_' . $this->t . '.csv', finans_export_path('budget_20261-202612'));

		$htaccess = (string) file_get_contents('../temp/stubdb/.htaccess');
		self::assertStringStartsWith(FINANS_EXPORT_GUARD_MARK, $htaccess);
		self::assertSame(1, substr_count($htaccess, 'Require all denied'));
		self::assertStringContainsString('<IfModule mod_authz_core.c>', $htaccess, 'an older Apache does not fail on the rule');
		$GLOBALS['bruger_id'] = 8;
		finans_export_path('regnskab');
		self::assertSame($htaccess, file_get_contents('../temp/stubdb/.htaccess'), 'written once');
	}

	public function testTheNameCarriesASecretOfTheLoginAndAnotherLoginsFileStaysWhileItMayBeFetched(): void
	{
		// 32 hex of the login's secret for the company and the user, not the secret itself; another login, company or user has another
		$secret = str_repeat('ab', 16);
		$token = finans_export_token($secret, 'stubdb', 7);
		self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/D', $token);
		self::assertSame($token, finans_export_token($secret, 'stubdb', 7), 'the same in every request of the login');
		self::assertNotSame($token, finans_export_token(str_repeat('ac', 16), 'stubdb', 7), 'another login');
		self::assertNotSame($token, finans_export_token($secret, 'stubdb2', 7), 'another company of the login (a revisor)');
		self::assertNotSame($token, finans_export_token($secret, 'stubdb', 8), 'another user');
		self::assertStringNotContainsString(substr($secret, 0, 8), $token);
		self::assertSame('', finans_export_token('', 'stubdb', 7), 'no secret, no name');
		self::assertSame($this->t, finans_export_token(finans_export_login_secret(false), 'stubdb', 7), 'the name of this login');
		$other = finans_export_token(str_repeat('cd', 16), 'stubdb', 7);
		$ended = finans_export_token(str_repeat('ef', 16), 'stubdb', 7);
		// the user's file of the name without a secret goes; so does every login's export that no login has written for a day
		$earlier = array('rapport-kontokort_7.csv');
		$stale = array("rapport-kontokort_7_$ended.csv", "rapport_8_$ended.csv", "kontrolspor_-1_$ended.csv", "budget_20261-202612_7_$ended.csv");
		// another login's file of the name (the same user in another browser, every revisor is user -1) stays while it may be fetched
		$kept = array("rapport-kontokort_7_$other.csv", "rapport-kontokort_8_$other.csv", 'rapport-kontokort_8.csv', "rapport-kontokort_moms_7_$other.csv",
			"rapport_7_$other.csv", "rapport-kontokort_7_$other.csv.bak", 'rapport-kontokort_7_notes.csv', 'salgsrapport.csv');
		// an old file that is not a user's export of the module stays however old it is
		$keptOld = array('salgsrapport_7.csv', "salgsrapport_7_$ended.csv", 'rapport.pdf', 'rapport-kontokort_8.csv.old');
		foreach (array_merge($earlier, $stale, $kept, $keptOld) as $name) {
			file_put_contents('../temp/stubdb/' . $name, 'x');
		}
		$dayAgo = time() - FINANS_EXPORT_STALE;
		foreach (array_merge($stale, $keptOld) as $name) {
			touch('../temp/stubdb/' . $name, $dayAgo - 60);
		}
		// written just under a day ago: its login may still fetch it
		touch("../temp/stubdb/rapport-kontokort_7_$other.csv", $dayAgo + 600);
		file_put_contents('../temp/stubdb/rapport-kontokort_7_' . $this->t . '.csv', 'this login\'s file');
		touch('../temp/stubdb/rapport-kontokort_7_' . $this->t . '.csv', $dayAgo - 60);
		$path = finans_export_path('rapport', 'kontokort');
		self::assertSame('../temp/stubdb/rapport-kontokort_7_' . $this->t . '.csv', $path);
		self::assertFileExists($path, 'this login\'s own file is the one the page writes again, however old');
		foreach (array_merge($earlier, $stale) as $name) {
			self::assertFileDoesNotExist('../temp/stubdb/' . $name, $name . ': without a secret, or no login has written it for a day');
		}
		foreach (array_merge($kept, $keptOld) as $name) {
			self::assertFileExists('../temp/stubdb/' . $name, $name . ': another login\'s, another user\'s, another report\'s or not an export');
		}
	}

	/**
	 * $code run in the session of the login whose session id is $login, in a PHP of its own (the session's files are the ones
	 * download() and login() use), with the company $db open for user $user, from finans/: as a page that writes an export.
	 * $code returns what is printed back.
	 */
	private function inSession(string $login, string $db, int $user, string $code)
	{
		@mkdir($this->root . '/sessions', 0700);
		$php = 'require ' . var_export(dirname(__DIR__, 2) . '/includes/stdFunc/finansExport.php', true) . ';'
			. ' session_id(' . var_export($login, true) . '); session_start();'
			. ' $GLOBALS["db"] = ' . var_export($db, true) . '; $GLOBALS["sqdb"] = "master"; $GLOBALS["bruger_id"] = ' . $user . ';'
			. ' chdir(' . var_export($this->root . '/finans', true) . ');'
			. ' $answer = (function () { ' . $code . ' })(); session_write_close(); echo "@@", json_encode($answer);';
		$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -d session.use_strict_mode=0 -d session.use_cookies=0 -d session.save_path='
			. escapeshellarg($this->root . '/sessions') . ' -r ' . escapeshellarg($php) . ' 2>&1');
		$at = strrpos($out, '@@');
		self::assertNotFalse($at, $out);
		self::assertSame('', substr($out, 0, (int) $at), 'nothing printed');
		return json_decode(substr($out, (int) $at + 2), true);
	}

	public function testTwoRevisorsWriteTheSameReportAndEachFetchesTheirOwn(): void
	{
		// the review's case: online.php makes every revisor user -1, and the second one's report removed the first one's file
		$write = '$path = finans_export_path("rapport", "kontokort"); file_put_contents($path, %s); return basename($path);';
		$a = (string) $this->inSession('revisorA', 'stubdb', -1, sprintf($write, '"A\'s statement"'));
		$b = (string) $this->inSession('revisorB', 'stubdb', -1, sprintf($write, '"B\'s statement"'));
		self::assertMatchesRegularExpression('/^rapport-kontokort_-1_[0-9a-f]{32}\.csv$/D', $a);
		self::assertNotSame($a, $b, 'each login its own name');
		self::assertFileExists('../temp/stubdb/' . $a, 'the second revisor\'s report leaves the first one\'s');
		$asA = array(-1, 'stubdb', '1111100000000000', 'log', array('finans.kassekladde', 'finans.regnskab', 'finans.rapporter'));
		self::assertSame(array(200, 'A\'s statement'), array_slice(array_values($this->download($a, ...array_merge($asA, array('revisorA')))), 0, 2));
		self::assertSame(array(200, 'B\'s statement'), array_slice(array_values($this->download($b, ...array_merge($asA, array('revisorB')))), 0, 2));
		self::assertSame(404, $this->download($a, ...array_merge($asA, array('revisorB')))['status'], 'not the other revisor\'s');
		// the first one writes it again: the second one's stays too
		self::assertSame($a, $this->inSession('revisorA', 'stubdb', -1, sprintf($write, '"A again"')));
		self::assertFileExists('../temp/stubdb/' . $b);
		// a revisor's logout removes that revisor's files only
		$this->inSession('revisorA', 'stubdb', -1, 'finans_export_forget_login(); return null;');
		self::assertFileDoesNotExist('../temp/stubdb/' . $a);
		self::assertSame(array(200, 'B\'s statement'), array_slice(array_values($this->download($b, ...array_merge($asA, array('revisorB')))), 0, 2));
	}

	public function testLogoutRemovesTheExportsOfEveryUserAndCompanyOfTheLogin(): void
	{
		// the review's case: the cash register changes the login's user (debitor/pos_ordre.php keeps the session), and a revisor
		// opens one company after another in one login (admin/aaben_regnskab.php); logout knew the user and company of the moment only
		mkdir($this->root . '/temp/other');
		$write = 'file_put_contents($p = finans_export_path(%s), "x"); return $p;';
		$files = array(
			$this->inSession('till', 'stubdb', 7, sprintf($write, '"rapport", "kontokort"')),
			$this->inSession('till', 'stubdb', 8, sprintf($write, '"kontrolspor"')),
			$this->inSession('till', 'other', 8, sprintf($write, '"regnskab", "balance"')),
			$this->inSession('till', 'stubdb', 8, sprintf($write, '"budget_20261-202612"')),
		);
		// another login of user 7 and of user 8, which the logout leaves alone
		$others = array(
			$this->inSession('another7', 'stubdb', 7, sprintf($write, '"rapport", "kontokort"')),
			$this->inSession('another8', 'other', 8, sprintf($write, '"regnskab", "balance"')),
		);
		self::assertCount(6, array_unique(array_merge($files, $others)));
		foreach (array_merge($files, $others) as $file) {
			self::assertFileExists($file);
		}
		// user 7 is back at the till, in company stubdb, and logs out
		$this->inSession('till', 'stubdb', 7, 'finans_export_forget_login(); return null;');
		foreach ($files as $file) {
			self::assertFileDoesNotExist($file, $file . ': the login\'s, whichever user and company wrote it');
		}
		foreach ($others as $file) {
			self::assertFileExists($file, $file . ': another login\'s');
		}
		self::assertSame(array(), $this->inSession('till', 'stubdb', 7, 'return array_keys($_SESSION["finans_export_companies"] ?? array());'), 'the note goes with them');
		// logged out from the admin pages (the master database open): the companies the login noted are still looked through
		$again = $this->inSession('another8', 'other', 8, sprintf($write, '"regnskab", "balance"'));
		self::assertSame($others[1], $again);
		$this->inSession('another8', 'master', 0, 'finans_export_forget_login(); return null;');
		self::assertFileDoesNotExist($again);
		self::assertFileExists($others[0]);
	}

	public function testRulesAlreadyInTheFolderAreKept(): void
	{
		file_put_contents('../temp/stubdb/.htaccess', 'Options -Indexes');
		finans_export_path('rapport');
		$htaccess = (string) file_get_contents('../temp/stubdb/.htaccess');
		self::assertStringStartsWith("Options -Indexes\n" . FINANS_EXPORT_GUARD_MARK, $htaccess);
	}

	public function testTheGuardRefusesTheFinanceFilesAndLeavesOtherModulesFilesAlone(): void
	{
		finans_export_path('rapport');
		$pattern = self::guardPattern((string) file_get_contents('../temp/stubdb/.htaccess'));
		$refused = array('rapport_7.csv', 'rapport_-1.csv', 'regnskab_12.csv', 'moms_rubrik_3.csv', 'moms_oss_3.csv', 'moms_afstemning_3.csv',
			'moms_transaktioner_3.csv', 'kontrolspor_1.csv', 'regnskabbasis_1.csv', 'budget_20261-202612_7.csv', 'listeangivelse_2.csv',
			// the fixed names of before 9 Dec 2026, still lying in the folder on a server
			'rapport.csv', 'regnskab.csv', 'moms_rubrik.csv', 'kontrolspor.csv', 'regnskabbasis.csv',
			// failed SQL with user names (includes/db_query.php)
			'lasterror.txt', 'selectfejl.txt');
		foreach ($refused as $name) {
			self::assertSame(1, preg_match($pattern, $name), $name . ' is refused');
		}
		// files other modules link by their address (lager, debitor, systemdata, api)
		$open = array('salgsrapport.csv', 'lagerstatus.csv', 'multiroute.csv', 'pricelist.csv', 'vareliste.csv', 'varer.csv', 'kontoplan.csv',
			'minmax7.csv', 'shop_products.csv', 'DocuBizz2Erp.csv', 'faktura_1001.pdf', 'oioubl_1001.xml', 'rapport.pdf', 'lasterror.txt.bak');
		foreach ($open as $name) {
			self::assertSame(0, preg_match($pattern, $name), $name . ' stays open');
		}
	}

	public function testTheSaftFolderRefusesEverything(): void
	{
		self::assertSame('../temp/stubdb/financial/', finans_export_saft_dir());
		self::assertFileDoesNotExist('../temp/stubdb/financial/.htaccess', 'no folder, no rule; saftCreator.php makes the folder first');
		mkdir('../temp/stubdb/financial');
		finans_export_saft_dir();
		$htaccess = (string) file_get_contents('../temp/stubdb/financial/.htaccess');
		self::assertStringStartsWith(FINANS_EXPORT_GUARD_MARK, $htaccess);
		self::assertStringNotContainsString('FilesMatch', $htaccess);
		self::assertStringContainsString('Require all denied', $htaccess);
		self::assertSame('tempDownload.php?f=financial%2FSAF-T%20Financial_12345678_20261209101500.xml',
			finans_export_saft_url('../temp/stubdb/financial/SAF-T Financial_12345678_20261209101500.xml'));
	}

	public function testOnlyTheModulesOwnNamesAreServed(): void
	{
		$t = $this->t;
		self::assertSame(array('file' => "rapport_7_$t.csv", 'pages' => finans_export_kinds()['rapport'], 'user' => 7, 'token' => $t, 'name' => 'rapport.csv',
			'type' => 'text/csv; charset=ISO-8859-1'), finans_export_request("rapport_7_$t.csv"));
		self::assertSame(array('finans/regnskab.php', 'finans/rapport.php'), array_keys(finans_export_request("regnskab_7_$t.csv")['pages']));
		self::assertSame(array('moms_rubrik.csv', 7), array(finans_export_request("moms_rubrik_7_$t.csv")['name'], finans_export_request("moms_rubrik_7_$t.csv")['user']));
		self::assertSame(array(-1, $t), array(finans_export_request("kontrolspor_-1_$t.csv")['user'], finans_export_request("kontrolspor_-1_$t.csv")['token']));
		$budget = finans_export_request("budget_20261-202612_7_$t.csv");
		self::assertSame(array('budget_20261-202612_7.csv', 7), array($budget['name'], $budget['user']), 'saved under the name it had, without the secret');
		$saft = finans_export_request('financial/SAF-T Financial_12345678_20261209101500.xml');
		self::assertSame(array('financial/SAF-T Financial_12345678_20261209101500.xml', finans_export_saft_pages(), null, null, 'application/xml'),
			array($saft['file'], $saft['pages'], $saft['user'], $saft['token'], $saft['type']));
		// the charset the file is written in: rapportCsvText() leaves a LATIN9 company's bytes as they are (€ is 0xA4 in ISO-8859-15,
		// ¤ in ISO-8859-1), Regnskab Basis is UTF-8 with its BOM in either
		foreach (array("rapport-kontokort_7_$t.csv", "regnskab-balance_7_$t.csv", "kontrolspor_7_$t.csv", "budget_20261-202612_7_$t.csv", "moms_rubrik_7_$t.csv") as $name) {
			self::assertSame('text/csv; charset=ISO-8859-1', finans_export_request($name, 'UTF8')['type'], $name);
			self::assertSame('text/csv; charset=ISO-8859-15', finans_export_request($name, 'LATIN9')['type'], $name);
		}
		self::assertSame('text/csv; charset=UTF-8', finans_export_request("regnskabbasis_7_$t.csv", 'LATIN9')['type']);
		self::assertSame('text/csv; charset=UTF-8', finans_export_request("regnskabbasis_7_$t.csv")['type']);
		self::assertSame('application/xml', finans_export_request('financial/SAF-T Financial_12345678_20261209101500.xml', 'LATIN9')['type']);
		// a LATIN9 company's € as rapportCsvText() writes it, read by the declared charset
		require_once dirname(__DIR__, 2) . '/finans/rapport_includes/rapportHelpers.php';
		$GLOBALS['db_encode'] = 'LATIN9';
		$bytes = rapportCsvText("Service \xA4");
		unset($GLOBALS['db_encode']);
		self::assertSame('Service €', mb_convert_encoding($bytes, 'UTF-8', 'ISO-8859-15'));
		self::assertSame('Service ¤', mb_convert_encoding($bytes, 'UTF-8', 'ISO-8859-1'), 'the charset declared before');
		// tempDownload.php names the charset once the installation's encoding is known (includes/connect.php)
		$download = self::code(dirname(__DIR__, 2) . '/finans/tempDownload.php');
		self::assertStringContainsString('$export = finans_export_request($requested, (string) ($db_encode ?? \'UTF8\'));', $download);
		self::assertGreaterThan(strpos($download, "include(__DIR__ . '/../includes/online.php');"), strpos($download, '$export = finans_export_request('));
		// every name a page writes is a name that is served
		foreach (array_keys(finans_export_kinds()) as $kind) {
			self::assertNotNull(finans_export_request(basename(finans_export_path($kind === 'budget' ? 'budget_20261-202612' : $kind))), $kind);
		}

		$refused = array('', 'rapport.csv', 'rapport_7', 'rapport_7.csv/', '../stubdb/rapport_7.csv', '/etc/passwd', 'rapport_7.csv%00', "rapport_7.csv\0", "rapport_7.csv\n", "financial/x.xml\n",
			'salgsrapport_7.csv', 'lasterror.txt', 'nav_abc.json', '.htaccess', 'rapport_x.csv', 'rapport_20261-202612_7.csv', 'budget_7.csv',
			'financial/../rapport_7.csv', 'financial/../../connect.xml', 'financial/.htaccess', 'financial/.x.xml', 'financial/a/b.xml',
			'financial\\..\\x.xml', "financial/a\nb.xml", 'financial/a"b.xml', 'financial/x.php', 'Financial/x.xml',
			// a user's export without the login's secret, or with one that is not 32 lower-case hex
			'rapport_7.csv', 'rapport-kontokort_7.csv', 'budget_20261-202612_7.csv', 'kontrolspor_-1.csv', 'rapport_7_' . substr($t, 1) . '.csv',
			'rapport_7_' . strtoupper($t) . '.csv', 'rapport_7_' . $t . 'a.csv', 'rapport_7_' . str_repeat('g', 32) . '.csv', "rapport_7_{$t}_$t.csv",
			"rapport_{$t}.csv", "rapport_20261-202612_7_$t.csv", "budget_7_$t.csv", "salgsrapport_7_$t.csv");
		foreach ($refused as $name) {
			self::assertNull(finans_export_request($name), var_export($name, true) . ' is not served');
		}
	}

	public function testEachReportOfASharedKindWritesAFileOfItsOwn(): void
	{
		// Kontokort, Kontokort med moms and Emballage write the kind rapport, the statements and the Regnskab page the kind regnskab:
		// each its own file, so two tabs of one user do not overwrite each other's
		$t = $this->t;
		self::assertSame("../temp/stubdb/rapport-kontokort_7_$t.csv", finans_export_path('rapport', 'kontokort'));
		self::assertSame("../temp/stubdb/rapport-kontokort_moms_7_$t.csv", finans_export_path('rapport', 'kontokort_moms'));
		self::assertSame("../temp/stubdb/regnskab-balance_7_$t.csv", finans_export_path('regnskab', 'Balance'));
		self::assertSame("../temp/stubdb/regnskab-lastyear_7_$t.csv", finans_export_path('regnskab', 'lastYear'));
		self::assertSame("../temp/stubdb/regnskab_7_$t.csv", finans_export_path('regnskab', ''), 'no part, the kind alone');
		self::assertSame("../temp/stubdb/rapport-xphp_7_$t.csv", finans_export_path('rapport', '../x.php'), 'the part is letters and _ only');
		// served under the kind's old name, to who may open a page that writes the kind
		$kontokort = finans_export_request("rapport-kontokort_moms_7_$t.csv");
		self::assertSame(array("rapport-kontokort_moms_7_$t.csv", 'rapport.csv', 7, finans_export_kinds()['rapport']),
			array($kontokort['file'], $kontokort['name'], $kontokort['user'], $kontokort['pages']));
		self::assertSame('regnskab.csv', finans_export_request("regnskab-oversigt_12_$t.csv")['name']);
		// the folder's rule refuses them by their address
		$pattern = self::guardPattern((string) file_get_contents('../temp/stubdb/.htaccess'));
		foreach (array("rapport-kontokort_7_$t.csv", "rapport-emballage_7_$t.csv", "regnskab-balance_12_$t.csv") as $name) {
			self::assertSame(1, preg_match($pattern, $name), $name . ' is refused');
		}
		// only the shared kinds have a part, and a part is never a path or a period
		foreach (array('kontrolspor-x_7', 'budget-x_20261-202612_7', 'moms_rubrik-x_7', 'rapport-_7', 'rapport-Kontokort_7',
			'rapport-kontokort-x_7', 'rapport-../x_7', 'rapport-kontokort_20261-202612_7', 'rapport-1_7') as $name) {
			self::assertNull(finans_export_request("{$name}_$t.csv"), $name . ' is not served');
		}
	}

	/** A file's code without its comments, so a line that tells what was does not count. */
	private static function code(string $file): string
	{
		$code = '';
		foreach (token_get_all((string) file_get_contents($file)) as $token) {
			$code .= is_array($token) ? (in_array($token[0], array(T_COMMENT, T_DOC_COMMENT), true) ? '' : $token[1]) : $token;
		}
		return $code;
	}

	public function testAFileGoesToWhoMayOpenAPageThatWritesIt(): void
	{
		$kinds = finans_export_kinds();
		$saft = finans_export_saft_pages();
		$can = static function (string ...$keys): callable {
			return static function (string $key) use ($keys): bool {
				return in_array($key, $keys, true);
			};
		};
		$all = $can('finans.kassekladde', 'finans.regnskab', 'finans.rapporter');
		$none = $can();
		$byKeyOnly = array('rapport', 'regnskabbasis'); // a page of it declares only a key (Kontokort opened on its own, Regnskab Basis)
		// a bookkeeper with Kassekladde, Regnskab and Finansrapport opens every page, in either mode
		foreach ($kinds + array('financial' => $saft) as $kind => $pages) {
			self::assertSame('open', finans_export_access($pages, '1111100000000000', false, $all), $kind);
			self::assertSame('open', finans_export_access($pages, '1111100000000000', true, $all), $kind);
		}
		// SOL-B1: in 'log' a user who lost Regnskab and Finansrapport is refused by the old module gate of the pages, and now by the download
		foreach ($kinds as $kind => $pages) {
			self::assertSame(in_array($kind, $byKeyOnly, true) ? 'logged' : 'refused', finans_export_access($pages, '1110000000000000', false, $none), $kind);
			self::assertSame('refused', finans_export_access($pages, '1110000000000000', true, $none), $kind);
		}
		// a page that declares only a key lets that user in in 'log' (online.php writes it to the audit log); its file the same
		self::assertSame('logged', finans_export_access($saft, '1110000000000000', false, $none));
		self::assertSame('refused', finans_export_access($saft, '1110000000000000', true, $none));
		// Regnskab alone opens finans/regnskab.php, Finansrapport alone Rapporter: either gets the statements' file
		self::assertSame('open', finans_export_access($kinds['regnskab'], '0001000000000000', false, $can('finans.regnskab')));
		self::assertSame('open', finans_export_access($kinds['regnskab'], '0000100000000000', true, $can('finans.rapporter')));
		self::assertSame('refused', finans_export_access($kinds['kontrolspor'], '0001000000000000', false, $can('finans.regnskab')));
		// SOL-B2: in 'deny' Regnskab without Finansrapport opens Kontokort on its own, so it fetches the CSV that page wrote;
		// the files only Rapporter writes stay refused
		foreach ($kinds as $kind => $pages) {
			$open = in_array($kind, array('regnskab', 'rapport', 'regnskabbasis'), true);
			self::assertSame($open ? 'open' : 'refused', finans_export_access($pages, '0001000000000000', true, $can('finans.regnskab')), $kind);
		}
		// in 'deny' both gates count: the position without the key, or the key without the position, opens nothing
		self::assertSame('refused', finans_export_access($kinds['kontrolspor'], '0000100000000000', true, $none));
		self::assertSame('refused', finans_export_access($kinds['kontrolspor'], '0000000000000000', true, $can('finans.rapporter')));
		self::assertSame('logged', finans_export_access($kinds['kontrolspor'], '0000100000000000', false, $none));
		// a position is read as the old gate reads it: '2' (read, from a role) and any sign from '1' up open it, a missing one does not
		self::assertSame('open', finans_export_access($kinds['kontrolspor'], '0000200000000000', true, $can('finans.rapporter')));
		self::assertSame('open', finans_export_access($kinds['kontrolspor'], '0000300000000000', false, $all));
		self::assertSame('refused', finans_export_access($kinds['kontrolspor'], '111', false, $all));
		// an empty rights string gives no right, as on the pages since SST-967 (#1067)
		self::assertSame('refused', finans_export_access($kinds['kontrolspor'], '', false, $none));
		self::assertSame('refused', finans_export_access($kinds['kontrolspor'], '', true, $can('finans.rapporter')));
		self::assertSame('refused', finans_export_access($kinds['kontrolspor'], '', true, $none));
	}

	/**
	 * finans/tempDownload.php run on its own against a copy of the tree's two files, with a login that says who asks and what
	 * that user may open. The child PHP buffers nothing (output_buffering=0, as a server may be set up), and both connect.php
	 * and online.php print something, as online.php's button style does: the answer must be the file or the reason alone.
	 *
	 * @param string      $rights the user's rights string
	 * @param string      $mode   the company's enforcement: log or deny
	 * @param string[]    $keys   the keys the user may read
	 * @param string      $login  the login's session id (the request's cookie); its session is the one login() wrote
	 * @return array{status: int, body: string, key: string, refused: string, logged: string[]}
	 */
	private function download(string $f, int $user = 7, string $db = 'stubdb', string $rights = '1111100000000000', string $mode = 'log',
		array $keys = array('finans.kassekladde', 'finans.regnskab', 'finans.rapporter'), string $login = 'loginA'): array
	{
		$repo = dirname(__DIR__, 2);
		@mkdir($this->root . '/includes/stdFunc', 0700, true);
		copy($repo . '/finans/tempDownload.php', $this->root . '/finans/tempDownload.php');
		copy($repo . '/includes/stdFunc/finansExport.php', $this->root . '/includes/stdFunc/finansExport.php');
		file_put_contents($this->root . '/includes/connect.php', '<?php $sqdb = "master"; $db = ' . var_export($db, true) . '; print "connect noise ";');
		file_put_contents($this->root . '/includes/std_func.php', '<?php print "std_func noise ";');
		// the login: who is logged in, the right the page asked online.php for, and includes/permissions.php's answers
		file_put_contents($this->root . '/includes/online.php', '<?php $bruger_id = ' . $user . '; $db_id = 1; $rettigheder = ' . var_export($rights, true) . ';'
			. ' $GLOBALS["askedKey"] = $permission_key; $GLOBALS["logged"] = array();'
			. ' function perm_enforcement_mode(): string { return ' . var_export($mode, true) . '; }'
			. ' function perm_can(string $key, string $level = "read"): bool { return $level === "read" && in_array($key, ' . var_export($keys, true) . ', true); }'
			. ' function perm_log_once(string $handling, string $detaljer): void { $GLOBALS["logged"][] = "$handling $detaljer"; }'
			. ' function perm_refuse(string $what, string $page): void { $GLOBALS["refused"] = $what; http_response_code(403); print "refused"; exit; }'
			. ' print "<style>noise a page must not send</style>";');
		// What reaches the browser is what the page prints: the body, and here a last line with the status.
		$runner = $this->root . '/run.php';
		@mkdir($this->root . '/sessions', 0700);
		file_put_contents($runner, '<?php $_GET = array("f" => $argv[1]); $_SERVER["SCRIPT_NAME"] = "/finans/tempDownload.php"; session_id($argv[2]); '
			. 'register_shutdown_function(function () { while (ob_get_level()) { ob_end_flush(); } '
			. 'echo "\n--status--", json_encode(array("status" => http_response_code() ?: 200, "key" => $GLOBALS["askedKey"] ?? "", '
			. '"refused" => $GLOBALS["refused"] ?? "", "logged" => $GLOBALS["logged"] ?? array())); }); '
			. 'chdir(__DIR__ . "/finans"); include __DIR__ . "/finans/tempDownload.php";');
		$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -d output_buffering=0 -d display_errors=1 -d session.save_path=' . escapeshellarg($this->root . '/sessions')
			. ' ' . escapeshellarg($runner) . ' ' . escapeshellarg($f) . ' ' . escapeshellarg($login) . ' 2>&1');
		$at = strrpos($out, "\n--status--");
		self::assertNotFalse($at, $out);
		$result = json_decode(substr($out, $at + 11), true);
		self::assertIsArray($result, $out);
		return array('status' => $result['status'], 'body' => substr($out, 0, $at), 'key' => $result['key'], 'refused' => $result['refused'], 'logged' => $result['logged']);
	}

	/**
	 * The session of the login whose session id is $login, as the pages leave it (session.save_path of download()): with
	 * the login's secret (finans_export_login_secret()), or without one, as login.php leaves a new login.
	 *
	 * @param bool|string $secret true: a new random one; false: none; a string: that one
	 * @return string the secret, or '' for none
	 */
	private function login(string $login, $secret = true): string
	{
		@mkdir($this->root . '/sessions', 0700);
		$value = is_string($secret) ? $secret : ($secret ? bin2hex(random_bytes(16)) : '');
		file_put_contents($this->root . '/sessions/sess_' . $login, $value !== '' ? 'finans_export_secret|s:32:"' . $value . '";' : '');
		return $value;
	}

	public function testTheDownloadHandsAUserTheirOwnFileAndNothingElse(): void
	{
		// loginA is user 7's login; its files end in its secret for the company and the user
		$secretA = $this->login('loginA');
		$a = finans_export_token($secretA, 'stubdb', 7);
		$b = finans_export_token($this->login('loginB'), 'stubdb', 7);
		file_put_contents("../temp/stubdb/rapport_7_$a.csv", "Kontonr;Saldo\n1000;12,50\n");
		file_put_contents("../temp/stubdb/rapport_8_$a.csv", 'another user');
		file_put_contents("../temp/stubdb/rapport_7_$b.csv", 'user 7 in another login');
		file_put_contents('../temp/stubdb/rapport_7.csv', 'a name of before 10 Dec 2026');
		file_put_contents('../temp/stubdb/lasterror.txt', 'failed SQL');
		file_put_contents($this->root . "/temp/secret_7_$a.csv", 'outside the company folder');
		mkdir('../temp/stubdb/financial');
		file_put_contents('../temp/stubdb/financial/SAF-T Financial_1_20261209101500_' . str_repeat('ab', 16) . '.xml', '<AuditFile/>');
		mkdir($this->root . '/temp/other');
		file_put_contents($this->root . "/temp/other/rapport_7_$a.csv", 'another company');

		// SOL-B3: nothing printed before the file, though the server buffers nothing; online.php asks for the login only
		$own = $this->download("rapport_7_$a.csv");
		self::assertSame(array(200, "Kontonr;Saldo\n1000;12,50\n", 'any', '', array()), array($own['status'], $own['body'], $own['key'], $own['refused'], $own['logged']), 'the file alone, nothing printed before it');
		$saft = $this->download('financial/SAF-T Financial_1_20261209101500_' . str_repeat('ab', 16) . '.xml');
		self::assertSame(array(200, '<AuditFile/>', 'any'), array($saft['status'], $saft['body'], $saft['key']));

		foreach (array("rapport_8_$a.csv", "rapport_9_$a.csv", 'rapport_7.csv', 'lasterror.txt', "../secret_7_$a.csv", "../other/rapport_7_$a.csv",
			"financial/../rapport_7_$a.csv", 'financial/missing.xml', '') as $f) {
			$answer = $this->download($f);
			self::assertSame(array(404, 'Not found'), array($answer['status'], $answer['body']), var_export($f, true));
		}
		// KNOWN-export-names: a file goes only to the login whose secret it carries, not to the same user in another login
		self::assertSame(array(404, 'Not found'), array_slice(array_values($this->download("rapport_7_$b.csv")), 0, 2), 'loginA asks for loginB\'s file');
		self::assertSame(array(200, 'user 7 in another login'), array_slice(array_values($this->download("rapport_7_$b.csv", 7, 'stubdb', '1111100000000000', 'log',
			array('finans.kassekladde', 'finans.regnskab', 'finans.rapporter'), 'loginB')), 0, 2));
		self::assertSame(404, $this->download("rapport_7_$a.csv", 7, 'stubdb', '1111100000000000', 'log', array('finans.kassekladde', 'finans.regnskab', 'finans.rapporter'), 'loginB')['status']);
		// the review's case: the browser keeps its session id through logout and the next login (session.use_strict_mode off), and
		// login.php leaves the new login's session empty: the next user does not get loginA's file, before or after a secret of their own
		$this->login('loginA', false);
		self::assertSame(array(404, 'Not found'), array_slice(array_values($this->download("rapport_7_$a.csv")), 0, 2), 'the next login, no export yet');
		$next = finans_export_token($this->login('loginA'), 'stubdb', 7);
		self::assertNotSame($a, $next);
		file_put_contents("../temp/stubdb/rapport_7_$next.csv", 'the next login\'s own');
		self::assertSame(array(200, 'the next login\'s own'), array_slice(array_values($this->download("rapport_7_$next.csv")), 0, 2));
		self::assertSame(array(404, 'Not found'), array_slice(array_values($this->download("rapport_7_$a.csv")), 0, 2), 'the next login, with its own secret');
		$this->login('loginA', $secretA);
		// another user of the same company does not get user 7's file, and no company open gets nothing
		self::assertSame(404, $this->download("rapport_7_$a.csv", 8)['status']);
		self::assertSame(array(403, 'No company open'), array_slice(array_values($this->download("rapport_7_$a.csv", 7, 'master')), 0, 2));
		self::assertSame(403, $this->download("rapport_7_$a.csv", 7, '../stubdb')['status']);
		// a link out of the folder is not followed
		symlink($this->root . "/temp/secret_7_$a.csv", $this->root . "/temp/stubdb/kontrolspor_7_$a.csv");
		self::assertSame(404, $this->download("kontrolspor_7_$a.csv")['status']);

		// SOL-B1: in 'log' a user who lost Regnskab and Finansrapport is refused, as online.php refuses Regnskab and Rapporter,
		// and is not told whether the file is there
		file_put_contents("../temp/stubdb/regnskab_7_$a.csv", 'a statement');
		file_put_contents("../temp/stubdb/moms_rubrik_7_$a.csv", 'VAT boxes');
		$lost = array('1110000000000000', 'log', array('finans.kassekladde'));
		$answer = $this->download("regnskab_7_$a.csv", 7, 'stubdb', ...$lost);
		self::assertSame(array(403, 'refused', 'finans.regnskab|finans.rapporter (read)'), array($answer['status'], $answer['body'], $answer['refused']));
		self::assertSame(array(403, 'refused'), array_slice(array_values($this->download("budget_20261-202612_7_$a.csv", 7, 'stubdb', ...$lost)), 0, 2));
		// Kontokort opened on its own declares only its key, so online.php lets that user in in 'log' and writes it to the audit
		// log: the file it wrote the same
		$answer = $this->download("rapport_7_$a.csv", 7, 'stubdb', ...$lost);
		self::assertSame(array(200, "Kontonr;Saldo\n1000;12,50\n", array('permission.would_deny finans.rapporter|finans.regnskab (read) /finans/tempDownload.php')),
			array($answer['status'], $answer['body'], $answer['logged']));
		self::assertSame(403, $this->download("rapport_7_$a.csv", 7, 'stubdb', '1110000000000000', 'deny', array('finans.kassekladde'))['status']);
		// SOL-B2: in 'deny' Regnskab without Finansrapport opens Kontokort on its own and fetches the CSV it wrote, not Momsrubrikker's
		$regnskab = array('0001000000000000', 'deny', array('finans.regnskab'));
		$answer = $this->download("rapport_7_$a.csv", 7, 'stubdb', ...$regnskab);
		self::assertSame(array(200, "Kontonr;Saldo\n1000;12,50\n", array()), array($answer['status'], $answer['body'], $answer['logged']));
		self::assertSame(array(200, 'a statement'), array_slice(array_values($this->download("regnskab_7_$a.csv", 7, 'stubdb', ...$regnskab)), 0, 2));
		self::assertSame(array(403, 'refused'), array_slice(array_values($this->download("moms_rubrik_7_$a.csv", 7, 'stubdb', ...$regnskab)), 0, 2));
		self::assertSame(array(200, 'VAT boxes'), array_slice(array_values($this->download("moms_rubrik_7_$a.csv", 7, 'stubdb', '0000100000000000', 'deny', array('finans.rapporter'))), 0, 2));
	}

	/**
	 * The login's clean-up of the company's exports: the block at the end of includes/betweenUpdates.php, run with the
	 * company's $db and __DIR__ at the tree's includes/.
	 */
	private function loginCleanUp(): Closure
	{
		$repo = dirname(__DIR__, 2);
		$src = (string) file_get_contents($repo . '/includes/betweenUpdates.php');
		$at = strpos($src, '// 20261210 CL/ASR The finance exports carry a secret of the login in their name');
		self::assertNotFalse($at);
		// up to the next block (a blank line, then its comment), or the end of the file
		$stop = (int) strpos($src, '?>', (int) $at);
		$next = strpos($src, "\n\n// ", (int) $at);
		if ($next !== false && $next < $stop) $stop = $next;
		$block = substr($src, (int) $at, $stop - (int) $at);
		@mkdir($this->root . '/includes/stdFunc', 0700, true);
		copy($repo . '/includes/stdFunc/finansExport.php', $this->root . '/includes/stdFunc/finansExport.php');
		return function (string $db) use ($block): void {
			eval(str_replace('__DIR__', var_export($this->root . '/includes', true), $block));
		};
	}

	public function testACsvTextCellKeepsItsColumnsAndNeverRunsAsAFormula(): void
	{
		// an ordinary text: in quotes where the export quotes its texts, bare where it wrote them bare (unchanged files)
		self::assertSame('"Husleje"', finans_csv_cell('Husleje'));
		self::assertSame('Husleje', finans_csv_cell('Husleje', false));
		self::assertSame('1000 : Kasse : S25', finans_csv_cell('1000 : Kasse : S25', false));
		self::assertSame('""', finans_csv_cell(''));
		self::assertSame('', finans_csv_cell('', false));
		self::assertSame('""', finans_csv_cell(null));
		// a " is doubled; a ; " or line break gets the quotes even where the texts are bare
		self::assertSame('"Firma ""Nord"" ApS"', finans_csv_cell('Firma "Nord" ApS'));
		self::assertSame('"Firma ""Nord"" ApS"', finans_csv_cell('Firma "Nord" ApS', false));
		self::assertSame('"Leje; marts"', finans_csv_cell('Leje; marts', false));
		self::assertSame("\"to\nlinjer\"", finans_csv_cell("to\nlinjer", false));
		// a text that starts like a formula is shown, not run
		self::assertSame('"\'=HYPERLINK(""http://x.test"",""Klik"")"', finans_csv_cell('=HYPERLINK("http://x.test","Klik")'));
		self::assertSame("'=1+1", finans_csv_cell('=1+1', false));
		self::assertSame("'+45 12 34 56 78", finans_csv_cell('+45 12 34 56 78', false));
		self::assertSame("'-Rabat", finans_csv_cell('-Rabat', false));
		self::assertSame("'@SUM(A1:A9)", finans_csv_cell('@SUM(A1:A9)', false));
		self::assertSame("\"'\tcmd\"", finans_csv_cell("\tcmd"));
		self::assertSame("\"'\r=1\"", finans_csv_cell("\r=1", false));
		// a number is a number
		foreach (array('-1.234,56', '+5', '-5', '-0,50', '12.500') as $number) {
			self::assertSame($number, finans_csv_cell($number, false), $number);
			self::assertSame('"' . $number . '"', finans_csv_cell($number), $number);
		}
		// the ' and the quotes are ASCII: a LATIN9 text keeps its bytes
		self::assertSame("\"'=\xC6blegade \"\"7\"\"\"", finans_csv_cell("=\xC6blegade \"7\""));
	}

	public function testEachLoginGetsASecretOfItsOwnThoughTheBrowserKeepsItsSessionId(): void
	{
		// The pages' session as login.php and logud.php treat it, in a PHP of its own with PHP's default session.use_strict_mode (off):
		// the browser sends the same session id (its cookie) to the logout and the next login
		$sessions = $this->root . '/sessions';
		@mkdir($sessions, 0700);
		$code = 'require ' . var_export(dirname(__DIR__, 2) . '/includes/stdFunc/finansExport.php', true) . ';' . <<<'PHP'
			$out = array();
			session_id('samebrowser');
			session_start();
			$out['none'] = finans_export_login_secret(false);
			$out['first'] = finans_export_login_secret();
			$out['again'] = finans_export_login_secret();
			session_write_close();
			// the next request of the login reads it from the session
			session_id('samebrowser');
			session_start();
			$out['nextRequest'] = finans_export_login_secret(false);
			// logud.php, then login.php: the session's data go, the browser keeps its id
			session_unset();
			session_destroy();
			session_id('samebrowser');
			session_start();
			$out['id'] = session_id();
			$out['newLogin'] = finans_export_login_secret(false);
			$out['second'] = finans_export_login_secret();
			echo json_encode($out);
PHP;
		$json = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -d session.use_strict_mode=0 -d session.use_cookies=0 -d session.save_path=' . escapeshellarg($sessions)
			. ' -r ' . escapeshellarg($code) . ' 2>&1');
		$out = json_decode($json, true);
		self::assertIsArray($out, $json);
		self::assertSame('samebrowser', $out['id'], 'the next login has the session id of the earlier one');
		self::assertSame('', $out['none'], 'a login has no secret before its first export');
		self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/D', $out['first']);
		self::assertSame($out['first'], $out['again']);
		self::assertSame($out['first'], $out['nextRequest'], 'the same in every request of the login');
		self::assertSame('', $out['newLogin'], 'the next login does not inherit it');
		self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/D', $out['second']);
		self::assertNotSame($out['first'], $out['second'], 'the next login gets a secret of its own');
		// without a session the secret is one of the run, random, never the empty key
		self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/D', finans_export_login_secret(false));
		self::assertNotSame(finans_export_token('', 'stubdb', 7), $this->t);
	}

}
