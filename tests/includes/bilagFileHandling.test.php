<?php

declare(strict_types=1);

namespace BilagFileHandlingFixture {

	/** Thrown where the page ends the request (exit), so the test can go on. */
	final class Finished extends \RuntimeException {}

	/** What the page functions did that the test checks afterwards. */
	final class State
	{
		/** @var string[] Every command line the page handed to system()/exec()/shell_exec()/passthru(). */
		public static array $shell = array();
		/** @var string[] Every write query. */
		public static array $writes = array();
		/** grupper.box6 for art='bilag': 'on' = vouchers kept by Saldi, '' = the customer's own FTP. */
		public static string $box6 = 'on';
		/** @var array<int, string[]> The command lists handed to ncftpRun(); no FTP server is contacted. */
		public static array $ftp = array();
		/** SST-1086: link() and rename() to a path matching this pattern fail (the copies of bilagPoolMove() loaded here). */
		public static ?string $refuseMove = null;
	}

	function link($from, $to)
	{
		if (State::$refuseMove !== null && preg_match(State::$refuseMove, (string) $to)) return false;
		return \link($from, $to);
	}
	function rename($from, $to)
	{
		if (State::$refuseMove !== null && preg_match(State::$refuseMove, (string) $to)) return false;
		return \rename($from, $to);
	}

	// Shell calls are recorded, never run.
	function system($command, &$code = null)
	{
		State::$shell[] = (string) $command;
		$code = 0;
		return '';
	}
	function exec($command, &$output = null, &$code = null)
	{
		State::$shell[] = (string) $command;
		$output = array();
		$code = 0;
		return '';
	}
	function shell_exec($command)
	{
		State::$shell[] = (string) $command;
		return '';
	}
	function passthru($command, &$code = null)
	{
		State::$shell[] = (string) $command;
		$code = 0;
		return null;
	}
	// Image tools are recorded, never run.
	// External FTP: the commands are recorded and the file a «get» asks for is written into the work folder.
	function ncftpRun($host, $user, $pass, $commands, $workDir, $logFile, $appendLog = false)
	{
		State::$ftp[] = $commands;
		foreach ($commands as $command) {
			if (strpos($command, 'get ') === 0) file_put_contents($workDir . '/' . substr($command, 4), '%PDF-1.4 from ftp');
		}
		return true;
	}

	function db_select($sql, $where) { return (string) $sql; }
	function db_fetch_array($sql)
	{
		if (strpos((string) $sql, "from grupper where art='bilag'") !== false) {
			return array('box1' => 'ftp.example.invalid', 'box2' => 'ftpuser', 'box3' => 'ftpsecret', 'box4' => 'kassebilag', 'box5' => 'dokumenter', 'box6' => State::$box6, 'box7' => '');
		}
		if (strpos((string) $sql, 'max(bilag)') !== false) return array('bilag' => 0);
		if (strpos((string) $sql, 'select bogfort') !== false) return array('bogfort' => '-');
		if (strpos((string) $sql, 'select dokument') !== false) return array('dokument' => '');
		if (strpos((string) $sql, 'select id from kassekladde') !== false) {
			// Row 3 is found only by a lookup with the voucher number, timestamp and journal of the last insert.
			$inserts = preg_grep('/^insert into kassekladde \\(bilag,beskrivelse,kladde_id\\)/', State::$writes);
			if (!$inserts || !preg_match("/values \\('([^']*)','([^']*)','([^']*)'\\)/", (string) end($inserts), $v)) return false;
			$match = strpos((string) $sql, "bilag='$v[1]'") !== false && strpos((string) $sql, "beskrivelse='$v[2]'") !== false && strpos((string) $sql, "kladde_id='$v[3]'") !== false;
			return $match ? array('id' => 3) : false;
		}
		return array('bilag' => 0, 'transdate' => '2026-12-04', 'beskrivelse' => '', 'd_type' => 'F', 'debet' => 0, 'k_type' => 'F', 'kredit' => 0, 'faktura' => '', 'amount' => 0, 'kladde_id' => 9);
	}
	function db_modify($sql, $where)
	{
		State::$writes[] = (string) $sql;
		return true;
	}
	function db_escape_string($value) { return str_replace("'", "''", (string) $value); }
	function findtekst($key, $language) { return 'tekst ' . $key; }
	function dkdato($date) { return (string) $date; }
	function usdate($date) { return (string) $date; }
	function dkdecimal($value) { return (string) $value; }
	function usdecimal($value) { return (string) $value; }
	function alert($text) {}
	function tekstboks($text) { return ''; }

	/**
	 * Loads the named functions of includes/bilag.php into this namespace, with exit turned into Finished and
	 * __DIR__ turned into the page's own folder.
	 *
	 * @param string $file The page file.
	 * @param string[] $names The functions to load.
	 * @return void
	 */
	function load(string $file, array $names): void
	{
		$tokens = token_get_all((string) file_get_contents($file));
		$dir = var_export(dirname((string) realpath($file)), true);
		$count = count($tokens);
		for ($i = 0; $i < $count; $i++) {
			if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_FUNCTION) continue;
			$j = $i + 1;
			while ($j < $count && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) $j++;
			if (!is_array($tokens[$j]) || $tokens[$j][0] !== T_STRING || !in_array($tokens[$j][1], $names, true)) continue;
			$source = '';
			$depth = 0;
			$opened = false;
			for ($k = $i; $k < $count; $k++) {
				$text = is_array($tokens[$k]) ? $tokens[$k][1] : $tokens[$k];
				if (is_array($tokens[$k]) && $tokens[$k][0] === T_EXIT) $text = 'throw new Finished()';
				if (is_array($tokens[$k]) && $tokens[$k][0] === T_DIR) $text = $dir;
				$source .= $text;
				if ($text === '{' || (is_array($tokens[$k]) && in_array($tokens[$k][0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true))) {
					$depth++;
					$opened = true;
				} elseif ($text === '}') {
					$depth--;
					if ($opened && $depth === 0) break;
				}
			}
			eval('namespace ' . __NAMESPACE__ . '; ' . $source);
			$i = $k;
		}
	}
}

namespace {

	use BilagFileHandlingFixture\Finished;
	use BilagFileHandlingFixture\State;
	use PHPUnit\Framework\Attributes\DataProvider;
	use PHPUnit\Framework\TestCase;

	require_once __DIR__ . '/../../includes/std_func.php';
	if (is_file(__DIR__ . '/../../includes/bilagFileFunc.php')) {
		require_once __DIR__ . '/../../includes/bilagFileFunc.php';
	}

	/**
	 * SST-1080: the old voucher pool page (includes/bilag.php, «Kassebilag») handles the pool folder with PHP
	 * file functions only. Its functions run here against a synthetic folder tree in a temp folder, with every
	 * shell call recorded instead of run: a file name from the request never reaches a command line, «Slet»
	 * only removes a file of this regnskab's pool (and its .desc), and the other pool actions work as before.
	 *
	 * History:
	 * 20261204 CL/MMR Created (SST-1080).
	 * 20261207 CL/MMR Slet and Ret filnavn with a different name in the address than in the form; a refused Ret filnavn.
	 *                 Indsæt and its own .desc; the new-line lookup must match the insert; the CSRF check is read from code only (SST-1080).
	 *                 An image is not converted onto an existing pdf or a name taken by a link (SST-1080).
	 * 20261210 CL/MMR vis_bilag keeps a name with ", $ or ` for the copy, also from external FTP (stub ncftpRun()); __DIR__ in the loaded functions is includes/ (SST-1080).
	 * 20261211 CL/MMR A pool request for another kilde is refused (bilagPoolRefused()) before any action; the temp copy removes a dangling link (SST-1080).
	 *                 The temp copy also clears hidden names and is not written when its name cannot be cleared or the folder is a link (SST-1080).
	 *                 A read-only temp folder: no copy, nothing changed, no PHP warning (checked with a scoped handler, no @) (SST-1080).
	 * 20261214 CL/MMR The read-only temp folder part runs only where chmod 0555 makes the folder unwritable; root in the CI container still writes there (SST-1080).
	 * 20261219 CL/MMR No pool rename replaces another file, and a file's own .desc goes along; Ret filnavn onto a taken name changes nothing and says so (SST-1086).
	 *                 The one-line stubs with several statements are split, one statement per line (php-statements guardrail from master).
	 *                 A move onto a taken name is silent, a move into a missing folder shows its warning (SST-1086).
	 *                 Codex round 1: the own .desc never goes to a base name another file has; a kept name with ? is encoded in the frame; a failed move is not called a taken name (SST-1086).
	 */
	final class bilagFileHandling extends TestCase
	{
		private const DB = 'bilagtest';

		private static bool $loaded = false;
		/** Voucher number and focus field the page passes on in its links (bilag and fokus from the request). */
		private string $bilag = '';
		private string $fokus = '';
		private string $root = '';
		private string $cwd = '';
		/** @var array<string, mixed> */
		private array $savedGlobals = array();

		public static function setUpBeforeClass(): void
		{
			if (!self::$loaded) {
				\BilagFileHandlingFixture\load(__DIR__ . '/../../includes/bilag.php', array('upload', 'upload_bilag', 'vis_bilag', 'gennemse'));
				// SST-1086: copies of the move helpers whose link()/rename() can be made to fail (State::$refuseMove).
				if (is_file(__DIR__ . '/../../includes/bilagFileFunc.php')) {
					\BilagFileHandlingFixture\load(__DIR__ . '/../../includes/bilagFileFunc.php', array('bilagPoolMove', 'bilagPoolMoveEntry'));
				}
				self::$loaded = true;
			}
		}

		protected function setUp(): void
		{
			State::$shell = State::$writes = State::$ftp = array();
			State::$box6 = 'on';
			State::$refuseMove = null;
			if (function_exists('bilagPoolMoveErrors')) bilagPoolMoveErrors(null, true);
			$this->root = sys_get_temp_dir() . '/bilagFileHandling_' . bin2hex(random_bytes(4));
			foreach (array('includes', 'documents/' . self::DB . '/pulje', 'documents/naboregnskab/pulje', 'temp/' . self::DB, 'outside') as $dir) {
				mkdir($this->root . '/' . $dir, 0777, true);
			}
			file_put_contents($this->root . '/outside/keep.txt', 'not part of any pool');
			file_put_contents($this->root . '/documents/naboregnskab/pulje/nabo.pdf', '%PDF-1.4 other regnskab');
			$this->cwd = (string) getcwd();
			chdir($this->root . '/includes');
			foreach (array('db', 'exec_path', 'bruger_id', 'sprog_id', 'charset') as $name) {
				$this->savedGlobals[$name] = $GLOBALS[$name] ?? null;
			}
			$GLOBALS['db'] = self::DB;
			// Fake mogrify/convert: write their arguments (one per line) next to themselves; convert writes a small
			// pdf when the file "convert-works" is there.
			mkdir($this->root . '/bin');
			foreach (array('mogrify', 'convert') as $tool) {
				$script = "#!/bin/sh\ndir=\$(dirname \"\$0\")\nfor a in \"\$@\"; do printf '%s\\n' \"\$a\"; done >> \"\$dir/$tool.args\"\n";
				if ($tool === 'convert') $script .= "[ -f \"\$dir/convert-works\" ] && printf '%%PDF-1.4 converted image\\n' > \"\$2\"\nexit 0\n";
				file_put_contents($this->root . '/bin/' . $tool, $script);
				chmod($this->root . '/bin/' . $tool, 0755);
			}
			$GLOBALS['exec_path'] = $this->root . '/bin';
			$GLOBALS['bruger_id'] = 1;
			$GLOBALS['sprog_id'] = 1;
			$GLOBALS['charset'] = 'UTF-8';
			$_GET = $_POST = $_SESSION = array();
			$_SESSION['csrf_token'] = 'synthetic-token';
			$_SERVER['SERVER_NAME'] = 'localhost';
			$_SERVER['PHP_SELF'] = '/saldi/includes/bilag.php';
			$_SERVER['HTTPS'] = '';
		}

		protected function tearDown(): void
		{
			chdir($this->cwd);
			foreach ($this->savedGlobals as $name => $value) {
				$GLOBALS[$name] = $value;
			}
			$_GET = $_POST = $_SESSION = array();
			if ($this->root === '' || !is_dir($this->root)) return;
			$items = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS),
				RecursiveIteratorIterator::CHILD_FIRST
			);
			foreach ($items as $item) {
				($item->isDir() && !$item->isLink()) ? rmdir($item->getPathname()) : unlink($item->getPathname());
			}
			rmdir($this->root);
		}

		private function pool(string $name = ''): string
		{
			return $this->root . '/documents/' . self::DB . '/pulje' . ($name !== '' ? '/' . $name : '');
		}

		/** Runs a page function until it ends the request, and returns what it printed. */
		private function runPage(callable $call): string
		{
			ob_start();
			try {
				$call();
			} catch (Finished $e) {
			} finally {
				$output = (string) ob_get_clean();
			}
			return $output;
		}

		private function browse(string $puljefil = ''): string
		{
			return $this->runPage(function () use ($puljefil) {
				\BilagFileHandlingFixture\gennemse(9, 'kassekladde', 0, $this->bilag, $this->fokus, '', $puljefil, 'documents', bilagPostedFields($_POST));
			});
		}

		private function assertNoShell(): void
		{
			$this->assertSame(array(), State::$shell, 'no command line is built: ' . implode(' | ', State::$shell));
		}

		private function assertOutsideUntouched(): void
		{
			$this->assertFileExists($this->root . '/outside/keep.txt');
			$this->assertFileExists($this->root . '/documents/naboregnskab/pulje/nabo.pdf');
		}

		public function testSletRemovesThePoolFileAndItsDesc(): void
		{
			file_put_contents($this->pool('faktura_1.pdf'), '%PDF-1.4');
			file_put_contents($this->pool('faktura_1.desc'), "bilag: 4\n");
			file_put_contents($this->pool('faktura_2.pdf'), '%PDF-1.4');
			$_POST = array('unlink' => 'Slet', 'puljefil' => 'faktura_1.pdf', 'unlinkFile' => '../documents/' . self::DB . '/pulje/faktura_1.pdf', 'descfil' => '../documents/' . self::DB . '/pulje/faktura_1..desc', 'csrf_token' => 'synthetic-token');
			$this->browse('faktura_1.pdf');
			$this->assertNoShell();
			$this->assertFileDoesNotExist($this->pool('faktura_1.pdf'));
			$this->assertFileDoesNotExist($this->pool('faktura_1.desc'));
			$this->assertFileExists($this->pool('faktura_2.pdf'));
		}

		/** @return array<string, array{array<string, string>}> */
		public static function sletOutsideThePool(): array
		{
			return array(
				'relative path in every field' => array(array('puljefil' => '../outside/keep.txt', 'unlinkFile' => '../outside/keep.txt', 'descfil' => '../../outside/keep.txt')),
				'other regnskab' => array(array('puljefil' => '../naboregnskab/pulje/nabo.pdf', 'unlinkFile' => '../documents/naboregnskab/pulje/nabo.pdf', 'descfil' => '../../naboregnskab/pulje/nabo.pdf')),
				'absolute path, no puljefil' => array(array('unlinkFile' => '{root}/outside/keep.txt')),
			);
		}

		/**
		 * @param array<string, string> $fields
		 */
		#[DataProvider('sletOutsideThePool')]
		public function testSletOnlyReachesThisRegnskabsPool(array $fields): void
		{
			file_put_contents($this->pool('faktura_1.pdf'), '%PDF-1.4');
			foreach ($fields as $key => $value) {
				$fields[$key] = str_replace('{root}', $this->root, $value);
			}
			$_POST = array('unlink' => 'Slet', 'csrf_token' => 'synthetic-token') + $fields;
			$this->browse();
			$this->assertNoShell();
			$this->assertOutsideUntouched();
			$this->assertFileExists($this->pool('faktura_1.pdf'));
		}

		public function testGennemseCopiesTheChosenFileWithoutAShell(): void
		{
			file_put_contents($this->pool("kunde's_faktura;2.pdf"), '%PDF-1.4');
			$output = $this->browse("kunde's_faktura;2.pdf");
			$this->assertNoShell();
			$this->assertFileExists($this->root . '/temp/' . self::DB . "/pulje/kunde's_faktura;2.pdf");
			$this->assertStringContainsString('name="csrf_token" value="synthetic-token"', $output);
		}

		public function testGennemseRefusesAPuljefilOutsideThePool(): void
		{
			file_put_contents($this->pool('faktura_1.pdf'), '%PDF-1.4');
			$this->browse('../../../outside/keep.txt');
			$this->assertNoShell();
			$this->assertOutsideUntouched();
			$this->assertFileDoesNotExist($this->root . '/temp/' . self::DB . '/pulje/keep.txt');
		}

		public function testGennemseRenamesFileNamesWithoutAShell(): void
		{
			file_put_contents($this->pool('kvittering æ (1).pdf'), '%PDF-1.4');
			file_put_contents($this->pool('scan'), '%PDF-1.4');
			$this->browse('scan');
			$this->assertNoShell();
			$this->assertFileExists($this->pool('scan.pdf'));
			$this->assertFileExists($this->pool('kvittering_æ_(1).pdf'));
			$this->browse('kvittering_æ_(1).pdf');
			$this->assertNoShell();
			$this->assertFileExists($this->pool('kvittering_ae__1_.pdf'));
		}

		public function testGennemseConvertsImagesWithArgumentsNotACommandLine(): void
		{
			touch($this->root . '/bin/convert-works');
			file_put_contents($this->pool("foto 'a'.jpg"), 'jpeg bytes');
			$output = $this->browse("foto_'a'.jpg");
			$this->assertNoShell();
			$pool = '../documents/' . self::DB . '/pulje';
			$this->assertSame("$pool/foto_'a'.jpg\n$pool/foto_'a'.pdf\n", file_get_contents($this->root . '/bin/convert.args'));
			$this->assertFileExists($this->pool("foto_'a'.pdf"));
			$this->assertFileDoesNotExist($this->pool("foto_'a'.jpg"));
			$this->assertStringContainsString('name="puljefil" value="foto_&#039;a&#039;.pdf"', $output);
		}

		public function testAConversionWithoutOutputKeepsTheImage(): void
		{
			file_put_contents($this->pool('scan.jpg'), 'jpeg bytes');
			$output = $this->browse('scan.jpg');
			$this->assertFileExists($this->root . '/bin/convert.args');
			$this->assertFileExists($this->pool('scan.jpg'));
			$this->assertFileDoesNotExist($this->pool('scan.pdf'));
			$this->assertStringContainsString('name="puljefil" value="scan.jpg"', $output);
		}

		public function testALargeImageIsShrunkWithArguments(): void
		{
			touch($this->root . '/bin/convert-works');
			file_put_contents($this->pool('stor.jpg'), str_repeat('jpeg bytes ', 60000));
			$this->browse('stor.jpg');
			$pool = '../documents/' . self::DB . '/pulje';
			$this->assertSame("-resize\n76%\n$pool/stor.jpg\n", file_get_contents($this->root . '/bin/mogrify.args'));
			$this->assertFileExists($this->pool('stor.pdf'));
		}

		/** @return array<string, array{string[], string}> */
		public static function defaultChoices(): array
		{
			return array(
				'empty pool' => array(array(), ''),
				'only a folder' => array(array('mappe/'), ''),
				'folder, dot file and .desc beside a voucher' => array(array('mappe/', '.skjult.pdf', 'faktura_1.desc', 'faktura_1.pdf'), 'faktura_1.pdf'),
				'link to a file outside the pool beside a voucher' => array(array('@link.pdf', 'faktura_1.pdf'), 'faktura_1.pdf'),
			);
		}

		/**
		 * Without a valid choice the page shows a regular file of the pool, or none.
		 *
		 * @param string[] $entries Names to create: "x/" a folder, "@x" a link to outside/keep.txt, else a file.
		 */
		#[DataProvider('defaultChoices')]
		public function testTheDefaultChoiceIsARegularFileInThePool(array $entries, string $expected): void
		{
			foreach ($entries as $entry) {
				if (substr($entry, -1) === '/') mkdir($this->pool(rtrim($entry, '/')));
				elseif ($entry[0] === '@') symlink($this->root . '/outside/keep.txt', $this->pool(substr($entry, 1)));
				else file_put_contents($this->pool($entry), '%PDF-1.4');
			}
			$this->assertTrue(function_exists('bilagPoolSelect'), 'includes/bilagFileFunc.php defines bilagPoolSelect()');
			$this->assertSame($expected, bilagPoolSelect('../documents/' . self::DB . '/pulje', ''));
			$this->assertSame($expected, bilagPoolSelect('../documents/' . self::DB . '/pulje', '../../../outside/keep.txt'));
			$output = $this->browse('../../../outside/keep.txt');
			if ($expected === '') {
				$this->assertStringNotContainsString('name="gennemse"', $output);
			} else {
				$this->assertStringContainsString('name="puljefil" value="' . $expected . '"', $output);
				$this->assertSame(array($expected), array_values(array_diff(scandir($this->root . '/temp/' . self::DB . '/pulje'), array('.', '..'))));
			}
			$this->assertOutsideUntouched();
		}

		/** @return array<string, array{string, string, array<string, string>}> */
		public static function renamesOntoAnotherDesc(): array
		{
			return array(
				'space rename' => array('invoice scan.pdf', 'invoice_scan.desc', array()),
				'æ spelled out' => array('kvittering_æ.pdf', 'kvittering_ae.desc', array()),
				'Ret filnavn' => array('faktura_1.pdf', 'andet.desc', array('rename' => 'Ret filnavn', 'newFileName' => 'andet')),
			);
		}

		/**
		 * A file without a .desc of its own is never renamed onto another file's .desc, so Slet from the page's form
		 * removes the file and leaves that .desc as it was.
		 *
		 * @param array<string, string> $action
		 */
		#[DataProvider('renamesOntoAnotherDesc')]
		public function testARenameNeverLandsOnAnotherFilesDesc(string $file, string $otherDesc, array $action): void
		{
			file_put_contents($this->pool($file), '%PDF-1.4');
			file_put_contents($this->pool($otherDesc), "bilag: unrelated\n");
			if ($action) {
				$_POST = $action + array('puljefil' => $file, 'csrf_token' => 'synthetic-token');
			}
			$output = $this->browse($file);
			$this->assertFileExists($this->pool($file));
			$this->assertStringContainsString('name="puljefil" value="' . $file . '"', $output);
			$_POST = array('unlink' => 'Slet', 'puljefil' => $file, 'csrf_token' => 'synthetic-token');
			$this->browse($file);
			$this->assertSame(array($otherDesc), array_values(array_diff(scandir($this->pool()), array('.', '..'))));
			$this->assertSame("bilag: unrelated\n", file_get_contents($this->pool($otherDesc)));
			$this->assertNoShell();
		}

		/**
		 * A step that is left out (its new base name has a .desc already) changes nothing, so the page does not reload;
		 * a step that renames the file still reloads, as before.
		 */
		public function testOnlyARealRenameReloadsThePage(): void
		{
			$refresh = 'http-equiv="refresh"';
			file_put_contents($this->pool('ærinde.pdf'), '%PDF-1.4');
			file_put_contents($this->pool('aerinde.desc'), "bilag: unrelated\n");
			$output = $this->browse('ærinde.pdf');
			$this->assertFileExists($this->pool('ærinde.pdf'));
			$this->assertStringNotContainsString($refresh, $output);
			unlink($this->pool('aerinde.desc'));
			$output = $this->browse('ærinde.pdf');
			$this->assertFileExists($this->pool('aerinde.pdf'));
			$this->assertStringContainsString($refresh, $output);
		}

		/** @return array<string, array{string, string}> */
		public static function imagesWithATakenPdfName(): array
		{
			return array(
				'apostrophe (the shell used to stop it)' => array("O'Brien", 'file'),
				'plain name' => array('scan', 'file'),
				'pdf name taken by a dangling link' => array('scan', 'dangling link'),
			);
		}

		/** An image whose pdf name is already taken is not converted: both entries stay as they are, no tool runs, no reload. */
		#[DataProvider('imagesWithATakenPdfName')]
		public function testAConversionNeverReplacesAnExistingPdf(string $base, string $taken): void
		{
			touch($this->root . '/bin/convert-works');
			file_put_contents($this->pool("$base.jpg"), 'jpeg bytes');
			if ($taken === 'file') {
				file_put_contents($this->pool("$base.pdf"), '%PDF-1.4 the existing one');
			} else {
				symlink($this->root . '/outside/missing.pdf', $this->pool("$base.pdf"));
			}
			$output = $this->browse("$base.jpg");
			$this->assertFileDoesNotExist($this->root . '/bin/convert.args');
			$this->assertFileDoesNotExist($this->root . '/bin/mogrify.args');
			$this->assertSame('jpeg bytes', file_get_contents($this->pool("$base.jpg")));
			if ($taken === 'file') {
				$this->assertSame('%PDF-1.4 the existing one', file_get_contents($this->pool("$base.pdf")));
			} else {
				$this->assertTrue(is_link($this->pool("$base.pdf")));
				$this->assertFileDoesNotExist($this->root . '/outside/missing.pdf');
			}
			$this->assertStringNotContainsString('http-equiv="refresh"', $output);
			$this->assertNoShell();
		}

		/** The conversion's new name (extension text replaced anywhere in the name) gets the same .desc check. */
		public function testAConversionNeverLandsOnAnotherFilesDesc(): void
		{
			touch($this->root . '/bin/convert-works');
			file_put_contents($this->pool('jpgscan.jpg'), 'jpeg bytes');
			file_put_contents($this->pool('pdfscan.desc'), "bilag: unrelated\n");
			$output = $this->browse('jpgscan.jpg');
			$this->assertFileDoesNotExist($this->root . '/bin/convert.args');
			$this->assertFileExists($this->pool('jpgscan.jpg'));
			$this->assertStringNotContainsString('http-equiv="refresh"', $output);
			$_POST = array('unlink' => 'Slet', 'puljefil' => 'jpgscan.jpg', 'csrf_token' => 'synthetic-token');
			$this->browse('jpgscan.jpg');
			$this->assertSame(array('pdfscan.desc'), array_values(array_diff(scandir($this->pool()), array('.', '..'))));
			$this->assertSame("bilag: unrelated\n", file_get_contents($this->pool('pdfscan.desc')));
		}

		/** The form is drawn after the space rename, so it names the file as it is on disk. */
		public function testTheFormNamesTheFileAfterTheSpaceRename(): void
		{
			file_put_contents($this->pool('invoice scan.pdf'), '%PDF-1.4');
			$output = $this->browse('invoice scan.pdf');
			$this->assertStringContainsString('action="bilag.php?funktion=gennemse&puljefil=invoice_scan.pdf"', $output);
			$this->assertStringContainsString('name="puljefil" value="invoice_scan.pdf"', $output);
			$_POST = array('unlink' => 'Slet', 'puljefil' => 'invoice_scan.pdf', 'csrf_token' => 'synthetic-token');
			$this->browse('invoice_scan.pdf');
			$this->assertFileDoesNotExist($this->pool('invoice_scan.pdf'));
			$this->assertNoShell();
		}

		public function testSletKeepsADescAnotherFileShares(): void
		{
			file_put_contents($this->pool('invoice.jpg'), 'jpeg bytes');
			file_put_contents($this->pool('invoice.pdf'), '%PDF-1.4');
			file_put_contents($this->pool('invoice.desc'), "bilag: 4\n");
			$_POST = array('unlink' => 'Slet', 'puljefil' => 'invoice.jpg', 'csrf_token' => 'synthetic-token');
			$this->browse('invoice.jpg');
			$this->assertNoShell();
			$this->assertFileDoesNotExist($this->pool('invoice.jpg'));
			$this->assertFileExists($this->pool('invoice.pdf'));
			$this->assertFileExists($this->pool('invoice.desc'));
			$_POST = array('unlink' => 'Slet', 'puljefil' => 'invoice.pdf', 'csrf_token' => 'synthetic-token');
			$this->browse('invoice.pdf');
			$this->assertFileDoesNotExist($this->pool('invoice.pdf'));
			$this->assertFileDoesNotExist($this->pool('invoice.desc'));
		}

		public function testTheHelpersRunNoShell(): void
		{
			$this->assertFileExists(__DIR__ . '/../../includes/bilagFileFunc.php');
			$source = (string) file_get_contents(__DIR__ . '/../../includes/bilagFileFunc.php');
			foreach (array('system(', 'exec(', 'shell_exec(', 'passthru(', 'popen(', '`') as $call) {
				$this->assertStringNotContainsString($call, preg_replace('/^\s*(\/\/|\*|\/\*).*$/m', '', $source), $call);
			}
		}

		public function testRetFilnavnRenamesInsideThePool(): void
		{
			file_put_contents($this->pool('faktura_1.pdf'), '%PDF-1.4');
			$_POST = array('rename' => 'Ret filnavn', 'newFileName' => 'Leverandør faktura', 'puljefil' => 'faktura_1.pdf', 'csrf_token' => 'synthetic-token');
			$this->browse('faktura_1.pdf');
			$this->assertNoShell();
			$this->assertFileExists($this->pool('Leverandoer_faktura.pdf'));
		}

		public function testVisBilagCopiesTheVoucherWithoutAShell(): void
		{
			mkdir($this->root . '/documents/' . self::DB . '/dokumenter/debitor_5', 0777, true);
			file_put_contents($this->root . '/documents/' . self::DB . '/dokumenter/debitor_5/doc_7', '%PDF-1.4');
			$this->runPage(function () {
				\BilagFileHandlingFixture\vis_bilag(5, 'historik', 7, '', "kunde's faktura.pdf", 'documents');
			});
			$this->assertNoShell();
			$this->assertFileExists($this->root . '/temp/' . self::DB . "/kunde's faktura.pdf");
		}

		/** @return array<string, array{string, string}> */
		public static function visBilagNames(): array
		{
			return array(
				'quote, own storage' => array('on', 'faktura"2.pdf'),
				'dollar, own storage' => array('on', 'faktura$2.pdf'),
				'backtick, own storage' => array('on', 'faktura`2.pdf'),
				'quote, external FTP' => array('', 'faktura"2.pdf'),
				'dollar, external FTP' => array('', 'faktura$2.pdf'),
				'backtick, external FTP' => array('', 'faktura`2.pdf'),
			);
		}

		#[DataProvider('visBilagNames')]
		public function testVisBilagKeepsSpecialNamesOffACommandLine(string $box6, string $filnavn): void
		{
			State::$box6 = $box6;
			mkdir($this->root . '/documents/' . self::DB . '/dokumenter/debitor_5', 0777, true);
			file_put_contents($this->root . '/documents/' . self::DB . '/dokumenter/debitor_5/doc_7', '%PDF-1.4');
			$output = $this->runPage(function () use ($filnavn) {
				\BilagFileHandlingFixture\vis_bilag(5, 'historik', 7, '', $filnavn, 'documents');
			});
			$this->assertNoShell();
			foreach (State::$ftp as $commands) {
				$this->assertStringNotContainsString($filnavn, implode("\n", $commands));
			}
			$this->assertCount($box6 === 'on' ? 0 : 1, State::$ftp);
			// The copy keeps the voucher's own name, so the attachment list in vis_bilag.php finds it.
			$this->assertFileExists($this->root . '/temp/' . self::DB . '/' . $filnavn);
			$this->assertFileDoesNotExist($this->root . '/temp/' . self::DB . '/faktura_2.pdf');
			$this->assertStringContainsString('vis_bilag.php?filnavn=' . rawurlencode($filnavn) . '&', $output);
			$this->assertStringNotContainsString($filnavn, $output);
		}

		public function testIndsaetFromThePoolCopiesTheFileAndRemovesItsDesc(): void
		{
			file_put_contents($this->pool('faktura_2.pdf'), '%PDF-1.4');
			file_put_contents($this->pool('faktura_2.desc'), "bilag: 4\n");
			$_POST = array('indsaet_bilag' => 'Indsæt', 'puljefil' => 'faktura_2.pdf', 'bilag' => '4', 'dato' => '04-12-2026', 'debet' => '1000', 'kredit' => '2000', 'csrf_token' => 'synthetic-token');
			$this->runPage(function () {
				\BilagFileHandlingFixture\upload_bilag(9, 'kassekladde', 3, '4', '', '', 'gennemse', 'documents', bilagPostedFields($_POST));
			});
			$this->assertNoShell();
			$copies = glob($this->root . '/documents/' . self::DB . '/bilag/kladde_9/bilag_3_*') ?: array();
			$this->assertCount(1, $copies);
			$this->assertSame('%PDF-1.4', file_get_contents($copies[0]));
			$this->assertFileDoesNotExist($this->pool('faktura_2.desc'));
		}

		public function testIndsaetCastsAndEscapesTheJournalFields(): void
		{
			file_put_contents($this->pool('faktura_2.pdf'), '%PDF-1.4');
			$_POST = array('indsaet_bilag' => 'Indsæt', 'puljefil' => 'faktura_2.pdf', 'bilag' => '4x', 'dato' => '04-12-2026', 'beskrivelse' => "Kunde's køb", 'debet' => '1000', 'kredit' => '2000', 'fakturanr' => "O'Brien 12", 'sum' => '125,50', 'afd' => '2x', 'projekt' => "P'1", 'csrf_token' => 'synthetic-token');
			$this->runPage(function () {
				\BilagFileHandlingFixture\upload_bilag(9, 'kassekladde', 3, '4', '', '', 'gennemse', 'documents', bilagPostedFields($_POST));
			});
			$update = (string) end(State::$writes);
			$this->assertStringContainsString("bilag='4' ", $update);
			$this->assertStringContainsString("beskrivelse='Kunde''s køb'", $update);
			$this->assertStringContainsString("faktura='O''Brien 12'", $update);
			$this->assertStringContainsString("afd='2'", $update);
			$this->assertStringContainsString("projekt='P''1'", $update);
			$this->assertStringContainsString("d_type='',debet='1000',k_type='',kredit='2000'", $update);
			$this->assertStringContainsString("dokument='faktura_2.pdf' where id = '3'", $update);
		}

		/** @return array<string, array{array<string, string>}> */
		public static function newLineVoucherNumbers(): array
		{
			return array('no voucher number field' => array(array()), 'empty voucher number' => array(array('bilag' => '')));
		}

		/**
		 * Indsæt on a new journal line (bilag_id 0) without a voucher number inserts one line with voucher 0, as before.
		 *
		 * @param array<string, string> $field
		 */
		#[DataProvider('newLineVoucherNumbers')]
		public function testIndsaetOnANewLineWithoutVoucherNumber(array $field): void
		{
			file_put_contents($this->pool('faktura_2.pdf'), '%PDF-1.4');
			$_POST = array('indsaet_bilag' => 'Indsæt', 'puljefil' => 'faktura_2.pdf', 'dato' => '04-12-2026', 'csrf_token' => 'synthetic-token') + $field;
			$this->runPage(function () {
				\BilagFileHandlingFixture\upload_bilag(9, 'kassekladde', 0, '', '', '', 'gennemse', 'documents', bilagPostedFields($_POST));
			});
			$inserts = array_values(preg_grep('/^insert into kassekladde/', State::$writes));
			$this->assertCount(1, $inserts);
			$this->assertStringContainsString("values ('0','", $inserts[0]);
			$this->assertStringContainsString("','9')", $inserts[0]);
			$this->assertStringContainsString("dokument='faktura_2.pdf' where id = '3'", (string) end(State::$writes));
			$this->assertCount(1, glob($this->root . '/documents/' . self::DB . '/bilag/kladde_9/bilag_3_*') ?: array());
		}

		/** @return array<string, array{string[], string[]}> */
		public static function indsaetDescFiles(): array
		{
			return array(
				'own .desc and one whose name starts the same' => array(array('my.pdf', 'my.desc', 'mydesc.pdf', 'mydesc.desc'), array('mydesc.desc', 'mydesc.pdf', 'my.pdf')),
				'only another .desc starting the same' => array(array('my.pdf', 'mydesc.pdf', 'mydesc.desc'), array('mydesc.desc', 'mydesc.pdf', 'my.pdf')),
				'.desc shared with my.jpg' => array(array('my.pdf', 'my.jpg', 'my.desc'), array('my.desc', 'my.jpg', 'my.pdf')),
			);
		}

		/**
		 * Indsæt from the pool removes only the inserted file's own .desc.
		 *
		 * @param string[] $files In the pool before.
		 * @param string[] $expected In the pool after inserting my.pdf (the pool file itself stays, as before).
		 */
		#[DataProvider('indsaetDescFiles')]
		public function testIndsaetRemovesOnlyTheFilesOwnDesc(array $files, array $expected): void
		{
			foreach ($files as $file) file_put_contents($this->pool($file), $file);
			$_POST = array('indsaet_bilag' => 'Indsæt', 'puljefil' => 'my.pdf', 'csrf_token' => 'synthetic-token');
			$this->runPage(function () {
				\BilagFileHandlingFixture\upload_bilag(9, 'kassekladde', 3, '4', '', '', 'gennemse', 'documents', bilagPostedFields($_POST));
			});
			$after = array_values(array_diff(scandir($this->pool()), array('.', '..')));
			sort($after);
			sort($expected);
			$this->assertSame($expected, $after);
		}

		public function testIndsaetRefusesAPuljefilOutsideThePool(): void
		{
			$_POST = array('indsaet_bilag' => 'Indsæt', 'puljefil' => '../../outside/keep.txt', 'csrf_token' => 'synthetic-token');
			$this->runPage(function () {
				\BilagFileHandlingFixture\upload_bilag(9, 'kassekladde', 3, '4', '', '', 'gennemse', 'documents', bilagPostedFields($_POST));
			});
			$this->assertNoShell();
			$this->assertOutsideUntouched();
			$this->assertSame(array(), glob($this->root . '/documents/' . self::DB . '/bilag/kladde_9/*') ?: array());
			$this->assertSame(array(), State::$writes);
		}

		public function testUploadFormsCarryTheCsrfToken(): void
		{
			$output = $this->runPage(function () {
				\BilagFileHandlingFixture\upload(9, 'kassekladde', 3, '4', '', 'documents');
			});
			$this->assertSame(2, substr_count($output, 'name="csrf_token" value="synthetic-token"'));
		}

		public function testPageChecksTheCsrfTokenBeforeAnyAction(): void
		{
			// Code only: comments are left out, so a commented-out check does not count.
			$source = '';
			foreach (token_get_all((string) file_get_contents(__DIR__ . '/../../includes/bilag.php')) as $token) {
				if (is_array($token) && in_array($token[0], array(T_COMMENT, T_DOC_COMMENT), true)) continue;
				$source .= is_array($token) ? $token[1] : $token;
			}
			$check = strpos($source, 'perm_require_post_csrf(false)');
			$this->assertNotFalse($check, 'the page checks the token of every POST');
			foreach (array("isset(\$_POST['indsaet_bilag'])", "\$funktion=='gennemse'", 'move_uploaded_file(') as $action) {
				$at = strpos($source, $action);
				$this->assertNotFalse($at, $action);
				$this->assertLessThan($at, $check, $action . ' comes after the check');
			}
		}

		/** @return array<string, array{array<string, string>, array<string, string>, string}> */
		public static function permissionRequests(): array
		{
			return array(
				'Historik: view a voucher' => array(array('kilde' => 'historik', 'kilde_id' => '5', 'filnavn' => 'a.pdf'), array(), 'debitor.konti|kreditor.konti'),
				'Historik: attach a file' => array(array(), array('kilde' => 'historik', 'kilde_id' => '5'), 'debitor.konti|kreditor.konti'),
				'kassekladde' => array(array('kilde' => 'kassekladde', 'kilde_id' => '9'), array(), 'finans.kassekladde'),
				'ordrer' => array(array('kilde' => 'ordrer', 'kilde_id' => '9'), array(), 'debitor.ordre|kreditor.ordre'),
				'pool via GET, other kilde' => array(array('funktion' => 'gennemse', 'kilde' => 'historik', 'kilde_id' => '5'), array(), 'finans.kassekladde'),
				'pool button' => array(array('kilde' => 'historik'), array('pulje' => 'Gennemse', 'kilde' => 'historik', 'kilde_id' => '5'), 'finans.kassekladde'),
				'insert from the pool' => array(array(), array('indsaet_bilag' => 'Indsæt', 'puljefil' => 'a.pdf', 'kilde' => 'historik', 'kilde_id' => '5'), 'finans.kassekladde'),
				'Slet in the pool' => array(array(), array('unlink' => 'Slet', 'kilde' => 'historik', 'kilde_id' => '5'), 'finans.kassekladde'),
			);
		}

		/**
		 * @param array<string, string> $get
		 * @param array<string, string> $post
		 */
		#[DataProvider('permissionRequests')]
		public function testPoolActionsNeedTheCashJournalRight(array $get, array $post, string $key): void
		{
			$this->assertTrue(function_exists('bilagPermissionKey'), 'includes/bilagFileFunc.php defines bilagPermissionKey()');
			$this->assertSame($key, bilagPermissionKey($get, $post));
		}

		/** @return array<string, array{array<string, mixed>, array<string, mixed>, bool}> */
		public static function poolKildeRequests(): array
		{
			return array(
				'Indsæt from the pool onto an order' => array(array(), array('indsaet_bilag' => 'Indsæt', 'puljefil' => 'a.pdf', 'kilde' => 'ordrer', 'kilde_id' => '7', 'bilag_id' => '12'), true),
				'Indsæt from the pool onto Historik' => array(array(), array('indsaet_bilag' => 'Indsæt', 'puljefil' => 'a.pdf', 'kilde' => 'historik', 'kilde_id' => '5'), true),
				'pool button for an order' => array(array('kilde' => 'ordrer'), array('pulje' => 'Gennemse', 'kilde' => 'ordrer', 'kilde_id' => '7'), true),
				'Slet for Historik' => array(array(), array('unlink' => 'Slet', 'kilde' => 'historik', 'kilde_id' => '5'), true),
				'Ret filnavn for an order' => array(array(), array('rename' => 'Ret filnavn', 'kilde' => 'ordrer', 'kilde_id' => '7'), true),
				'Gennemse via the address for Historik' => array(array('funktion' => 'gennemse', 'kilde' => 'historik', 'kilde_id' => '5'), array(), true),
				'Gennemse without a kilde' => array(array('funktion' => 'gennemse'), array(), true),
				'posted kilde as a list' => array(array(), array('indsaet_bilag' => 'Indsæt', 'puljefil' => 'a.pdf', 'kilde' => array('kassekladde'), 'kilde_id' => '9'), true),
				'address says kassekladde, form says ordrer' => array(array('kilde' => 'kassekladde', 'kilde_id' => '9'), array('indsaet_bilag' => 'Indsæt', 'puljefil' => 'a.pdf', 'kilde' => 'ordrer', 'kilde_id' => '7'), true),
				'Indsæt from the pool onto a cash journal line' => array(array(), array('indsaet_bilag' => 'Indsæt', 'puljefil' => 'a.pdf', 'kilde' => 'kassekladde', 'kilde_id' => '9', 'bilag_id' => '3'), false),
				'pool button from the cash journal' => array(array('kilde' => 'kassekladde'), array('pulje' => 'Gennemse', 'kilde' => 'kassekladde', 'kilde_id' => '9'), false),
				'Gennemse via the address for the cash journal' => array(array('funktion' => 'gennemse', 'kilde' => 'kassekladde', 'kilde_id' => '9'), array(), false),
				'Slet in the cash journal pool' => array(array(), array('unlink' => 'Slet', 'puljefil' => 'a.pdf', 'kilde' => 'kassekladde', 'kilde_id' => '9'), false),
				'not the pool: view an order voucher' => array(array('kilde' => 'ordrer', 'kilde_id' => '7', 'filnavn' => 'a.pdf'), array(), false),
				'not the pool: attach to Historik' => array(array(), array('kilde' => 'historik', 'kilde_id' => '5'), false),
				'not the pool: Indsæt an upload onto an order' => array(array(), array('indsaet_bilag' => 'Indsæt', 'puljefil' => '', 'kilde' => 'ordrer', 'kilde_id' => '7'), false),
			);
		}

		/**
		 * @param array<string, mixed> $get
		 * @param array<string, mixed> $post
		 */
		#[DataProvider('poolKildeRequests')]
		public function testPoolRequestForAnotherKildeIsRefused(array $get, array $post, bool $refused): void
		{
			$this->assertTrue(function_exists('bilagPoolRefused'), 'includes/bilagFileFunc.php defines bilagPoolRefused()');
			$this->assertSame($refused, bilagPoolRefused($get, $post));
		}

		public function testPageRefusesAPoolRequestForAnotherKildeBeforeAnyAction(): void
		{
			// Code only: comments are left out, so a commented-out check does not count.
			$source = '';
			foreach (token_get_all((string) file_get_contents(__DIR__ . '/../../includes/bilag.php')) as $token) {
				if (is_array($token) && in_array($token[0], array(T_COMMENT, T_DOC_COMMENT), true)) continue;
				$source .= is_array($token) ? $token[1] : $token;
			}
			$check = strpos($source, 'if (bilagPoolRefused($_GET, $_POST)) {');
			$this->assertNotFalse($check, 'the page refuses a pool request for another kilde');
			$this->assertNotFalse(strpos($source, 'perm_refuse(', (int) $check), 'the refusal answers 403');
			$this->assertLessThan((int) strpos($source, 'perm_refuse(', (int) $check), $check);
			foreach (array("isset(\$_POST['indsaet_bilag'])", "\$funktion=='gennemse'", 'move_uploaded_file(') as $action) {
				$at = strpos($source, $action);
				$this->assertNotFalse($at, $action);
				$this->assertLessThan($at, $check, $action . ' comes after the check');
			}
		}

		public function testTempCopyRemovesADanglingLinkInsteadOfWritingThroughIt(): void
		{
			file_put_contents($this->pool('faktura_1.pdf'), '%PDF-1.4 pool');
			$temp = $this->root . '/temp/' . self::DB . '/pulje';
			mkdir($temp, 0777, true);
			// A dangling link with the shown file's name, and one with another name.
			symlink($this->root . '/outside/written-through.pdf', "$temp/faktura_1.pdf");
			symlink($this->root . '/outside/other-missing.pdf', "$temp/old.pdf");
			$this->assertTrue(bilagPoolTempCopy($this->pool(), $temp, 'faktura_1.pdf'));
			$this->assertFileDoesNotExist($this->root . '/outside/written-through.pdf');
			$this->assertFalse(is_link("$temp/faktura_1.pdf"));
			$this->assertSame('%PDF-1.4 pool', file_get_contents("$temp/faktura_1.pdf"));
			$this->assertFalse(is_link("$temp/old.pdf"));
			$this->assertSame(array('faktura_1.pdf'), array_values(array_diff(scandir($temp), array('.', '..'))));
		}

		public function testTempCopyClearsHiddenNamesToo(): void
		{
			file_put_contents($this->pool('.skjult.pdf'), '%PDF-1.4 hidden pool');
			$temp = $this->root . '/temp/' . self::DB . '/pulje';
			mkdir($temp, 0777, true);
			symlink($this->root . '/outside/written-through.pdf', "$temp/.skjult.pdf");
			file_put_contents("$temp/.old", 'old copy');
			$this->assertTrue(bilagPoolTempCopy($this->pool(), $temp, '.skjult.pdf'));
			$this->assertFileDoesNotExist($this->root . '/outside/written-through.pdf');
			$this->assertFalse(is_link("$temp/.skjult.pdf"));
			$this->assertSame('%PDF-1.4 hidden pool', file_get_contents("$temp/.skjult.pdf"));
			$this->assertSame(array('.skjult.pdf'), array_values(array_diff(scandir($temp), array('.', '..'))));
		}

		public function testTempCopyIsNotWrittenWhenItsNameCannotBeCleared(): void
		{
			file_put_contents($this->pool('faktura_1.pdf'), '%PDF-1.4 pool');
			$temp = $this->root . '/temp/' . self::DB . '/pulje';
			// A folder with the copy's name stays (as rm * left folders): no copy, the folder and its file unchanged.
			mkdir("$temp/faktura_1.pdf", 0777, true);
			file_put_contents("$temp/faktura_1.pdf/inside.txt", 'keep');
			$this->assertFalse(bilagPoolTempCopy($this->pool(), $temp, 'faktura_1.pdf'));
			$this->assertSame('keep', file_get_contents("$temp/faktura_1.pdf/inside.txt"));
			$this->assertSame(array('inside.txt'), array_values(array_diff(scandir("$temp/faktura_1.pdf"), array('.', '..'))));
			unlink("$temp/faktura_1.pdf/inside.txt");
			rmdir("$temp/faktura_1.pdf");
			// A read-only temp folder: a visible link and a hidden regular file with the copy's name stay as they are, no
			// copy, nothing written through the link, and no PHP warning. Root (the CI container) may write in a 0555
			// folder anyway, so this part runs only where chmod really makes the folder read-only.
			symlink($this->root . '/outside/written-through.pdf', "$temp/faktura_1.pdf");
			file_put_contents($this->pool('.skjult.pdf'), '%PDF-1.4 hidden pool');
			file_put_contents("$temp/.skjult.pdf", 'earlier copy');
			chmod($temp, 0555);
			if (is_writable($temp)) {
				chmod($temp, 0777);
			} else {
				$warnings = array();
				set_error_handler(function (int $errno, string $errstr) use (&$warnings): bool {
					$warnings[] = $errstr;
					return true;
				});
				try {
					$visible = bilagPoolTempCopy($this->pool(), $temp, 'faktura_1.pdf');
					$hidden = bilagPoolTempCopy($this->pool(), $temp, '.skjult.pdf');
				} finally {
					restore_error_handler();
					chmod($temp, 0777);
				}
				$this->assertSame(array(), $warnings, 'no PHP warning');
				$this->assertFalse($visible);
				$this->assertFalse($hidden);
				$this->assertTrue(is_link("$temp/faktura_1.pdf"));
				$this->assertFileDoesNotExist($this->root . '/outside/written-through.pdf');
				$this->assertSame('earlier copy', file_get_contents("$temp/.skjult.pdf"));
			}
			unlink("$temp/.skjult.pdf");
			// The temp folder itself is a link: no copy, nothing written where it points.
			unlink("$temp/faktura_1.pdf");
			rmdir($temp);
			mkdir($this->root . '/outside/elsewhere');
			symlink($this->root . '/outside/elsewhere', $temp);
			$this->assertFalse(bilagPoolTempCopy($this->pool(), $temp, 'faktura_1.pdf'));
			$this->assertSame(array(), array_values(array_diff(scandir($this->root . '/outside/elsewhere'), array('.', '..'))));
		}

		/** @return array<string, array{mixed, string}> */
		public static function fileNames(): array
		{
			return array(
				'plain' => array('faktura_1.pdf', 'faktura_1.pdf'),
				'spaces and quote kept exactly' => array(" kunde's bilag.pdf ", " kunde's bilag.pdf "),
				'empty' => array('', ''),
				'dot' => array('.', ''),
				'dot dot' => array('..', ''),
				'relative path' => array('../a.pdf', ''),
				'absolute path' => array('/etc/hosts', ''),
				'backslash' => array('a\\b.pdf', ''),
				'newline' => array("a\nb.pdf", ''),
				'nul' => array("a\0b.pdf", ''),
				'array' => array(array('a.pdf'), ''),
				'null' => array(null, ''),
			);
		}

		#[DataProvider('fileNames')]
		public function testBilagFileNameAcceptsOnlyABareName(mixed $name, string $expected): void
		{
			$this->assertTrue(function_exists('bilagFileName'), 'includes/bilagFileFunc.php defines bilagFileName()');
			$this->assertSame($expected, bilagFileName($name));
		}

		public function testBilagFileInFolderResolvesOnlyFilesInThatFolder(): void
		{
			$this->assertTrue(function_exists('bilagFileInFolder'), 'includes/bilagFileFunc.php defines bilagFileInFolder()');
			file_put_contents($this->pool('a.pdf'), '%PDF-1.4');
			mkdir($this->pool('mappe'));
			symlink($this->root . '/outside/keep.txt', $this->pool('link.pdf'));
			$this->assertSame(realpath($this->pool('a.pdf')), bilagFileInFolder('../documents/' . self::DB . '/pulje', 'a.pdf'));
			$this->assertSame('', bilagFileInFolder('../documents/' . self::DB . '/pulje', 'mangler.pdf'));
			$this->assertSame('', bilagFileInFolder('../documents/' . self::DB . '/pulje', 'mappe'));
			$this->assertSame('', bilagFileInFolder('../documents/' . self::DB . '/pulje', 'link.pdf'));
			$this->assertSame('', bilagFileInFolder('../documents/' . self::DB . '/pulje', '../../../outside/keep.txt'));
			$this->assertSame('', bilagFileInFolder('../documents/mangler/pulje', 'a.pdf'));
		}

		/** @return array<string, array{array<string, string>, string[]}> */
		public static function formAndAddressDiffer(): array
		{
			return array(
				'Slet: the form names a.pdf, the address b.pdf' => array(array('unlink' => 'Slet', 'puljefil' => 'a.pdf'), array('b.desc', 'b.pdf')),
				'Ret filnavn: the form names a.pdf, the address b.pdf' => array(array('rename' => 'Ret filnavn', 'puljefil' => 'a.pdf', 'newFileName' => 'c'), array('b.desc', 'b.pdf', 'c.desc', 'c.pdf')),
				'Slet without a posted name' => array(array('unlink' => 'Slet'), array('a.desc', 'a.pdf', 'b.desc', 'b.pdf')),
				'Ret filnavn without a posted name' => array(array('rename' => 'Ret filnavn', 'newFileName' => 'c'), array('a.desc', 'a.pdf', 'b.desc', 'b.pdf')),
			);
		}

		/**
		 * Slet and Ret filnavn change only the file the form posts; the address only chooses the file that is shown.
		 *
		 * @param array<string, string> $post
		 * @param string[] $expected The pool afterwards.
		 */
		#[DataProvider('formAndAddressDiffer')]
		public function testWriteActionsUseOnlyThePostedName(array $post, array $expected): void
		{
			file_put_contents($this->pool('a.pdf'), '%PDF-1.4 a');
			file_put_contents($this->pool('a.desc'), "bilag: 1\n");
			file_put_contents($this->pool('b.pdf'), '%PDF-1.4 b');
			file_put_contents($this->pool('b.desc'), "bilag: 2\n");
			$_POST = $post + array('csrf_token' => 'synthetic-token');
			$this->browse('b.pdf');
			$this->assertSame($expected, array_values(array_diff(scandir($this->pool()), array('.', '..'))));
			$this->assertSame('%PDF-1.4 b', file_get_contents($this->pool('b.pdf')));
			$this->assertSame("bilag: 2\n", file_get_contents($this->pool('b.desc')));
		}

		/** @return string[] The pool's entries, sorted. */
		private function poolEntries(): array
		{
			$entries = array_values(array_diff(scandir($this->pool()), array('.', '..')));
			sort($entries);
			return $entries;
		}

		/** SST-1086: the space rule never replaces a file that already has the new name. */
		public function testTheSpaceRuleNeverReplacesAnotherFile(): void
		{
			file_put_contents($this->pool('a b.pdf'), 'første');
			file_put_contents($this->pool('a_b.pdf'), 'anden');
			$this->browse('a_b.pdf');
			$this->assertSame(array('a b.pdf', 'a_b.pdf'), $this->poolEntries());
			$this->assertSame('første', file_get_contents($this->pool('a b.pdf')));
			$this->assertSame('anden', file_get_contents($this->pool('a_b.pdf')));
			$this->assertNoShell();
		}

		/** SST-1086: a name without an extension never gets .pdf on top of an existing file. */
		public function testANameWithoutExtensionNeverReplacesItsPdf(): void
		{
			file_put_contents($this->pool('x'), 'første');
			file_put_contents($this->pool('x.pdf'), 'anden');
			file_put_contents($this->pool('x.desc'), "bilag: 1\n");
			$this->browse('x');
			$this->assertSame(array('x', 'x.desc', 'x.pdf'), $this->poolEntries());
			$this->assertSame('første', file_get_contents($this->pool('x')));
			$this->assertSame('anden', file_get_contents($this->pool('x.pdf')));
		}

		/** SST-1086: Ret filnavn takes the file's own .desc along, and Indsæt then finds and removes it. */
		public function testRetFilnavnTakesTheOwnDescAlong(): void
		{
			file_put_contents($this->pool('faktura_1.pdf'), '%PDF-1.4 faktura');
			file_put_contents($this->pool('faktura_1.desc'), "bilag: 7\n");
			$_POST = array('rename' => 'Ret filnavn', 'puljefil' => 'faktura_1.pdf', 'newFileName' => 'andet', 'csrf_token' => 'synthetic-token');
			$output = $this->browse('faktura_1.pdf');
			$this->assertSame(array('andet.desc', 'andet.pdf'), $this->poolEntries());
			$this->assertSame("bilag: 7\n", file_get_contents($this->pool('andet.desc')));
			$this->assertStringContainsString('name="puljefil" value="andet.pdf"', $output);
			$this->assertStringNotContainsString('alert(', $output);
			$_POST = array('indsaet_bilag' => 'Indsæt', 'puljefil' => 'andet.pdf', 'csrf_token' => 'synthetic-token');
			$this->runPage(function () {
				\BilagFileHandlingFixture\upload_bilag(9, 'kassekladde', 3, '4', '', '', 'gennemse', 'documents', bilagPostedFields($_POST));
			});
			$this->assertSame(array('andet.pdf'), $this->poolEntries());
		}

		/** @return array<string, array{string[], string, string[]}> */
		public static function refusedRetFilnavn(): array
		{
			return array(
				'the new name is another file' => array(array('a.pdf', 'b.pdf'), 'b', array('a.pdf', 'b.pdf')),
				'the new name has a .desc, the file none' => array(array('a.pdf', 'b.desc'), 'b', array('a.pdf', 'b.desc')),
				'the new name has a .desc, the file its own' => array(array('a.pdf', 'a.desc', 'b.desc'), 'b', array('a.desc', 'a.pdf', 'b.desc')),
			);
		}

		/**
		 * SST-1086: Ret filnavn onto a taken name or onto another file's .desc changes nothing and tells the user.
		 *
		 * @param string[] $files In the pool before (content = name).
		 * @param string[] $expected In the pool after.
		 */
		#[DataProvider('refusedRetFilnavn')]
		public function testRetFilnavnOntoATakenNameChangesNothingAndSaysSo(array $files, string $newName, array $expected): void
		{
			foreach ($files as $file) file_put_contents($this->pool($file), $file);
			$_POST = array('rename' => 'Ret filnavn', 'puljefil' => 'a.pdf', 'newFileName' => $newName, 'csrf_token' => 'synthetic-token');
			$output = $this->browse('a.pdf');
			$this->assertSame($expected, $this->poolEntries());
			foreach ($files as $file) $this->assertSame($file, file_get_contents($this->pool($file)));
			$this->assertStringContainsString('name="puljefil" value="a.pdf"', $output);
			$this->assertStringContainsString('alert(&quot;a.pdf er ikke omd\\u00f8bt til b.pdf', $output);
		}

		/**
		 * SST-1086 (Codex round 1): a file's own .desc is not moved to a base name another file already has (b.jpg for
		 * b.pdf, or an extensionless b), by Ret filnavn or by an automatic rename: both pairs stay as they were and Ret
		 * filnavn says so. A file without its own .desc may still get that base name.
		 */
		public function testTheOwnDescNeverGoesToABaseNameAnotherFileHas(): void
		{
			foreach (array('a.pdf', 'a.desc', 'b.jpg') as $file) file_put_contents($this->pool($file), $file);
			$_POST = array('rename' => 'Ret filnavn', 'puljefil' => 'a.pdf', 'newFileName' => 'b', 'csrf_token' => 'synthetic-token');
			$output = $this->browse('a.pdf');
			$this->assertSame(array('a.desc', 'a.pdf', 'b.jpg'), $this->poolEntries());
			foreach (array('a.pdf', 'a.desc', 'b.jpg') as $file) $this->assertSame($file, file_get_contents($this->pool($file)));
			$this->assertStringContainsString('alert(&quot;a.pdf er ikke omd\\u00f8bt til b.pdf: navnet, dets .desc eller en anden fil med samme navn', $output);
			$pool = '../documents/' . self::DB . '/pulje';
			file_put_contents($this->pool('c'), 'c');
			$this->assertFalse(bilagPoolMove($pool, 'a.pdf', 'c.pdf'), 'an extensionless c is the base c');
			unlink($this->pool('a.desc'));
			$this->assertTrue(bilagPoolMove($pool, 'a.pdf', 'b.pdf'), 'without its own .desc the file may join b.jpg');
			$this->assertSame(array('b.jpg', 'b.pdf', 'c'), $this->poolEntries());
			foreach (array('x y.pdf', 'x y.desc', 'x_y.jpg') as $file) file_put_contents($this->pool($file), $file);
			$this->assertSame(array(), bilagPoolRenameSpaces($this->pool()));
			$this->assertSame('x y.desc', file_get_contents($this->pool('x y.desc')));
			$this->assertFileDoesNotExist($this->pool('x_y.desc'));
		}

		/**
		 * SST-1086 (Codex round 1): a name kept with ? (its _ name was taken) is shown in the frame with the name encoded,
		 * so the address does not end at the ?.
		 */
		public function testAKeptNameWithAQuestionMarkIsEncodedInTheFrame(): void
		{
			file_put_contents($this->pool('a?b.pdf'), 'question');
			file_put_contents($this->pool('a_b.pdf'), 'underscore');
			$output = $this->browse('a?b.pdf');
			$this->assertSame(array('a?b.pdf', 'a_b.pdf'), $this->poolEntries());
			$this->assertStringContainsString('src="../documents/' . self::DB . '/pulje/a%3Fb.pdf"', $output);
			$this->assertSame('question', file_get_contents($this->pool('a?b.pdf')));
			$this->assertSame('underscore', file_get_contents($this->pool('a_b.pdf')));
		}

		/**
		 * SST-1086 (Codex round 1): Ret filnavn that fails for another reason than a taken name (here the .desc's new name
		 * is too long for the file system) is rolled back and says the file could not be moved, not that the name is taken;
		 * the file system's own warning is still shown.
		 */
		public function testRetFilnavnThatFailsSaysSoAndNotThatTheNameIsTaken(): void
		{
			file_put_contents($this->pool('a.pdf'), 'a.pdf');
			file_put_contents($this->pool('a.desc'), 'a.desc');
			$warnings = array();
			set_error_handler(function (int $errno, string $message) use (&$warnings): bool {
				$warnings[] = $message;
				return true;
			});
			try {
				$_POST = array('rename' => 'Ret filnavn', 'puljefil' => 'a.pdf', 'newFileName' => str_repeat('b', 251), 'csrf_token' => 'synthetic-token');
				$output = $this->browse('a.pdf');
			} finally {
				restore_error_handler();
			}
			$this->assertSame(array('a.desc', 'a.pdf'), $this->poolEntries());
			$this->assertSame('a.pdf', file_get_contents($this->pool('a.pdf')));
			$this->assertStringContainsString(': filen kunne ikke flyttes.', $output);
			$this->assertStringNotContainsString('findes allerede', $output);
			$this->assertNotEmpty(array_filter($warnings, function (string $warning): bool {
				return stripos($warning, 'File name too long') !== false;
			}));
		}

		/** SST-1086: a .desc that another file with the same base name shares stays under that base name. */
		public function testASharedDescStaysForTheOtherFile(): void
		{
			file_put_contents($this->pool('x.jpg'), 'jpeg');
			file_put_contents($this->pool('x.pdf'), '%PDF-1.4 x');
			file_put_contents($this->pool('x.desc'), "bilag: 1\n");
			$_POST = array('rename' => 'Ret filnavn', 'puljefil' => 'x.pdf', 'newFileName' => 'y', 'csrf_token' => 'synthetic-token');
			$this->browse('x.pdf');
			$this->assertSame(array('x.desc', 'x.jpg', 'y.pdf'), $this->poolEntries());
			$this->assertSame("bilag: 1\n", file_get_contents($this->pool('x.desc')));
		}

		/** SST-1086: the automatic renames (space, æ) take the file's own .desc along. */
		public function testTheAutomaticRenamesTakeTheOwnDescAlong(): void
		{
			file_put_contents($this->pool('mit bilag.pdf'), '%PDF-1.4 a');
			file_put_contents($this->pool('mit bilag.desc'), "bilag: 1\n");
			file_put_contents($this->pool('kvittering_æ.pdf'), '%PDF-1.4 b');
			file_put_contents($this->pool('kvittering_æ.desc'), "bilag: 2\n");
			$this->browse('kvittering_æ.pdf');
			$this->assertSame(array('kvittering_ae.desc', 'kvittering_ae.pdf', 'mit_bilag.desc', 'mit_bilag.pdf'), $this->poolEntries());
			$this->assertSame("bilag: 1\n", file_get_contents($this->pool('mit_bilag.desc')));
			$this->assertSame("bilag: 2\n", file_get_contents($this->pool('kvittering_ae.desc')));
		}

		/**
		 * SST-1086: when the .desc cannot be moved, the file gets its old name back and nothing is lost; when even that
		 * fails, a message says so and nothing is deleted. link() and rename() to the named paths fail in the helper's copy.
		 */
		public function testADescThatCannotMoveRollsTheFileBack(): void
		{
			$this->assertTrue(function_exists('BilagFileHandlingFixture\\bilagPoolMove'), 'includes/bilagFileFunc.php defines bilagPoolMove()');
			$pool = '../documents/' . self::DB . '/pulje';
			file_put_contents($this->pool('a.pdf'), '%PDF-1.4 a');
			file_put_contents($this->pool('a.desc'), "bilag: 1\n");
			State::$refuseMove = '#/b\\.desc$#';
			$this->assertFalse(\BilagFileHandlingFixture\bilagPoolMove($pool, 'a.pdf', 'b.pdf'));
			$this->assertSame(array('a.desc', 'a.pdf'), $this->poolEntries());
			$this->assertSame(array(), bilagPoolMoveErrors());
			State::$refuseMove = '#/(b\\.desc|a\\.pdf)$#';
			$this->assertFalse(\BilagFileHandlingFixture\bilagPoolMove($pool, 'a.pdf', 'b.pdf'));
			$this->assertSame(array('a.desc', 'b.pdf'), $this->poolEntries());
			$this->assertSame('%PDF-1.4 a', file_get_contents($this->pool('b.pdf')));
			$this->assertSame("bilag: 1\n", file_get_contents($this->pool('a.desc')));
			$this->assertCount(1, bilagPoolMoveErrors());
			$this->assertStringContainsString('a.pdf er omdøbt til b.pdf, men a.desc kunne ikke flyttes med', bilagPoolMoveErrors()[0]);
			State::$refuseMove = null;
			$this->assertTrue(\BilagFileHandlingFixture\bilagPoolMove($pool, 'b.pdf', 'c.pdf'), 'b.pdf has no own .desc (a.desc is a.*), so it moves alone');
			$this->assertSame(array('a.desc', 'c.pdf'), $this->poolEntries());
		}

		/**
		 * SST-1086: a move onto a taken name is answered silently (another request was first), but any other failure of
		 * link(), such as a folder that does not exist, still shows its warning (the real helper, not the fixture copy).
		 */
		public function testAMoveIsSilentOnlyAboutATakenName(): void
		{
			$warnings = array();
			set_error_handler(function (int $errno, string $message) use (&$warnings): bool {
				$warnings[] = $message;
				return true;
			});
			try {
				file_put_contents($this->pool('a.pdf'), 'a');
				file_put_contents($this->pool('b.pdf'), 'b');
				$this->assertFalse(bilagPoolMoveEntry($this->pool('a.pdf'), $this->pool('b.pdf')));
				$this->assertFalse(bilagPoolMoveEntry($this->pool('a.pdf'), $this->pool('missing/c.pdf')));
				$this->assertTrue(bilagPoolMoveEntry($this->pool('a.pdf'), $this->pool('d.pdf')));
			} finally {
				restore_error_handler();
			}
			$this->assertSame(array('b.pdf', 'd.pdf'), $this->poolEntries());
			$this->assertSame('b', file_get_contents($this->pool('b.pdf')));
			$this->assertSame('a', file_get_contents($this->pool('d.pdf')));
			$this->assertCount(1, $warnings, 'only the missing folder gives a warning');
			$this->assertStringContainsString('No such file or directory', $warnings[0]);
		}

		/** @return array<string, array{array<string, string>}> */
		public static function refusedRenames(): array
		{
			return array(
				'posted file no longer in the pool' => array(array('puljefil' => 'gone.pdf')),
				'no posted name' => array(array()),
			);
		}

		/**
		 * A refused Ret filnavn changes nothing in the pool: not even the automatic steps of the pool page run.
		 *
		 * @param array<string, string> $post
		 */
		#[DataProvider('refusedRenames')]
		public function testARefusedRenameChangesNothing(array $post): void
		{
			file_put_contents($this->pool('x y.pdf'), '%PDF-1.4 x');
			file_put_contents($this->pool('kvittering æ.pdf'), '%PDF-1.4 k');
			file_put_contents($this->pool('foto.jpg'), 'jpeg bytes');
			touch($this->root . '/bin/convert-works');
			$before = array();
			foreach (array_diff(scandir($this->pool()), array('.', '..')) as $file) $before[$file] = file_get_contents($this->pool($file));
			$_POST = array('rename' => 'Ret filnavn', 'newFileName' => 'nyt', 'csrf_token' => 'synthetic-token') + $post;
			$this->bilag = '4&5';
			$this->fokus = 'Køb & salg "1"';
			$output = $this->browse('x y.pdf');
			$after = array();
			foreach (array_diff(scandir($this->pool()), array('.', '..')) as $file) $after[$file] = file_get_contents($this->pool($file));
			$this->assertSame($before, $after);
			$this->assertFileDoesNotExist($this->root . '/bin/convert.args');
			$this->assertStringNotContainsString('name="gennemse"', $output);
			$this->assertSame(1, preg_match('/<a href="([^"]*)">/', $output, $m));
			$query = array();
			parse_str((string) parse_url(html_entity_decode($m[1], ENT_QUOTES), PHP_URL_QUERY), $query);
			$this->assertSame('gennemse', $query['funktion']);
			$this->assertSame('Køb & salg "1"', $query['fokus']);
			$this->assertSame('4&5', $query['bilag']);
		}

		/** « invoice.pdf» and «invoice.pdf» are two files: choosing the first never reaches the second or its .desc. */
		public function testANameWithALeadingSpaceIsItsOwnFile(): void
		{
			file_put_contents($this->pool(' invoice.pdf'), '%PDF-1.4 first');
			file_put_contents($this->pool('invoice.pdf'), '%PDF-1.4 second');
			file_put_contents($this->pool('invoice.desc'), "bilag: 4\n");
			$output = $this->browse(' invoice.pdf');
			$this->assertStringContainsString('name="puljefil" value=" invoice.pdf"', $output);
			$this->assertStringContainsString('action="bilag.php?funktion=gennemse&puljefil=%20invoice.pdf"', $output);
			$this->assertSame('%PDF-1.4 first', file_get_contents($this->root . '/temp/' . self::DB . '/pulje/ invoice.pdf'));
			$_POST = array('unlink' => 'Slet', 'puljefil' => ' invoice.pdf', 'csrf_token' => 'synthetic-token');
			$this->browse(' invoice.pdf');
			$this->assertFileDoesNotExist($this->pool(' invoice.pdf'));
			$this->assertSame('%PDF-1.4 second', file_get_contents($this->pool('invoice.pdf')));
			$this->assertFileExists($this->pool('invoice.desc'));
		}

		/** Two pool names for one file (a link to another voucher in the pool): Slet of the link removes nothing. */
		public function testSletNeverFollowsALinkInThePool(): void
		{
			file_put_contents($this->pool('faktura_1.pdf'), '%PDF-1.4 first');
			file_put_contents($this->pool('faktura_1.desc'), "bilag: 4\n");
			symlink($this->pool('faktura_1.pdf'), $this->pool('genvej.pdf'));
			$_POST = array('unlink' => 'Slet', 'puljefil' => 'genvej.pdf', 'csrf_token' => 'synthetic-token');
			$this->browse('genvej.pdf');
			$this->assertSame('%PDF-1.4 first', file_get_contents($this->pool('faktura_1.pdf')));
			$this->assertFileExists($this->pool('faktura_1.desc'));
			$this->assertTrue(is_link($this->pool('genvej.pdf')));
			$this->assertSame('', bilagFileInFolder('../documents/' . self::DB . '/pulje', 'genvej.pdf'));
			$this->assertNoShell();
		}

		public function testBilagRunProgramPassesArgumentsUnchanged(): void
		{
			$this->assertTrue(function_exists('bilagRunProgram'), 'includes/bilagFileFunc.php defines bilagRunProgram()');
			if (!function_exists('proc_open')) {
				$this->markTestSkipped('proc_open is not available');
			}
			$recorder = $this->root . '/recorder';
			file_put_contents($recorder, "#!/bin/sh\nfor a in \"\$@\"; do printf '%s\\n' \"\$a\"; done > \"\$(dirname \"\$0\")/args\"\nexit 3\n");
			chmod($recorder, 0755);
			$args = array('a b.jpg', "kunde's;bilag.pdf", '$HOME', '50%');
			$this->assertSame(3, bilagRunProgram(array_merge(array($recorder), $args)));
			$this->assertSame(implode("\n", $args) . "\n", file_get_contents($this->root . '/args'));
			$this->assertSame(-1, bilagRunProgram(array()));
		}
	}
}
