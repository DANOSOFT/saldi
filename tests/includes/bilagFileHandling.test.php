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
	}

	// Shell calls are recorded, never run.
	function system($command, &$code = null) { State::$shell[] = (string) $command; $code = 0; return ''; }
	function exec($command, &$output = null, &$code = null) { State::$shell[] = (string) $command; $output = array(); $code = 0; return ''; }
	function shell_exec($command) { State::$shell[] = (string) $command; return ''; }
	function passthru($command, &$code = null) { State::$shell[] = (string) $command; $code = 0; return null; }

	function db_select($sql, $where) { return (string) $sql; }
	function db_fetch_array($sql)
	{
		if (strpos((string) $sql, "from grupper where art='bilag'") !== false) {
			return array('box1' => 'ftp.example.invalid', 'box2' => 'ftpuser', 'box3' => 'ftpsecret', 'box4' => 'kassebilag', 'box5' => 'dokumenter', 'box6' => State::$box6, 'box7' => '');
		}
		if (strpos((string) $sql, 'max(bilag)') !== false) return array('bilag' => 0);
		if (strpos((string) $sql, 'select bogfort') !== false) return array('bogfort' => '-');
		if (strpos((string) $sql, 'select dokument') !== false) return array('dokument' => '');
		if (strpos((string) $sql, 'select id from kassekladde') !== false) return array('id' => 3);
		return array('bilag' => 0, 'transdate' => '2026-12-04', 'beskrivelse' => '', 'd_type' => 'F', 'debet' => 0, 'k_type' => 'F', 'kredit' => 0, 'faktura' => '', 'amount' => 0, 'kladde_id' => 9);
	}
	function db_modify($sql, $where) { State::$writes[] = (string) $sql; return true; }
	function db_escape_string($value) { return str_replace("'", "''", (string) $value); }
	function findtekst($key, $language) { return 'tekst ' . $key; }
	function dkdato($date) { return (string) $date; }
	function usdate($date) { return (string) $date; }
	function dkdecimal($value) { return (string) $value; }
	function usdecimal($value) { return (string) $value; }
	function alert($text) {}
	function tekstboks($text) { return ''; }

	/**
	 * Loads the named functions of includes/bilag.php into this namespace, with exit turned into Finished.
	 *
	 * @param string $file The page file.
	 * @param string[] $names The functions to load.
	 * @return void
	 */
	function load(string $file, array $names): void
	{
		$tokens = token_get_all((string) file_get_contents($file));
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
	 */
	final class bilagFileHandling extends TestCase
	{
		private const DB = 'bilagtest';

		private static bool $loaded = false;
		private string $root = '';
		private string $cwd = '';
		/** @var array<string, mixed> */
		private array $savedGlobals = array();

		public static function setUpBeforeClass(): void
		{
			if (!self::$loaded) {
				\BilagFileHandlingFixture\load(__DIR__ . '/../../includes/bilag.php', array('upload', 'upload_bilag', 'vis_bilag', 'gennemse'));
				self::$loaded = true;
			}
		}

		protected function setUp(): void
		{
			State::$shell = State::$writes = array();
			State::$box6 = 'on';
			$this->root = sys_get_temp_dir() . '/bilagFileHandling_' . bin2hex(random_bytes(4));
			foreach (array('includes', 'documents/' . self::DB . '/pulje', 'documents/naboregnskab/pulje', 'temp/' . self::DB, 'outside') as $dir) {
				mkdir($this->root . '/' . $dir, 0777, true);
			}
			file_put_contents($this->root . '/outside/keep.txt', 'not part of any pool');
			// Fake mogrify/convert: write their arguments (one per line) next to themselves. convert copies a complete
			// one-page pdf (bin/valid.pdf) and ends with 0 when the file "convert-works" is there, writes the first half
			// of it and ends with 0 when "convert-truncated" is there, writes part of a pdf and ends with 1 when
			// "convert-partial" is there, copies a pdf whose page tree points at a missing object (bin/badtree.pdf) and
			// ends with 0 when "convert-badtree" is there, and otherwise writes nothing and ends with 1. mogrify ends with 1 when
			// "mogrify-fails" is there.
			mkdir($this->root . '/bin');
			file_put_contents($this->root . '/bin/valid.pdf', self::onePagePdf());
			file_put_contents($this->root . '/bin/badtree.pdf', self::onePagePdf('<< /Type /Catalog /Pages 9 0 R >>'));
			foreach (array('mogrify', 'convert') as $tool) {
				$script = "#!/bin/sh\ndir=\$(dirname \"\$0\")\nfor a in \"\$@\"; do printf '%s\\n' \"\$a\"; done >> \"\$dir/$tool.args\"\n";
				if ($tool === 'convert') {
					$script .= "if [ -f \"\$dir/convert-works\" ]; then cat \"\$dir/valid.pdf\" > \"\$2\"; exit 0; fi\n";
					$script .= "if [ -f \"\$dir/convert-truncated\" ]; then head -c 200 \"\$dir/valid.pdf\" > \"\$2\"; exit 0; fi\n";
					$script .= "if [ -f \"\$dir/convert-badtree\" ]; then cat \"\$dir/badtree.pdf\" > \"\$2\"; exit 0; fi\n";
					$script .= "if [ -f \"\$dir/convert-partial\" ]; then printf '%%PDF-1.4 partial output' > \"\$2\"; fi\nexit 1\n";
				} else {
					$script .= "[ -f \"\$dir/mogrify-fails\" ] && exit 1\nexit 0\n";
				}
				file_put_contents($this->root . '/bin/' . $tool, $script);
				chmod($this->root . '/bin/' . $tool, 0755);
			}
			file_put_contents($this->root . '/documents/naboregnskab/pulje/nabo.pdf', '%PDF-1.4 other regnskab');
			$this->cwd = (string) getcwd();
			chdir($this->root . '/includes');
			foreach (array('db', 'exec_path', 'bruger_id', 'sprog_id', 'charset') as $name) {
				$this->savedGlobals[$name] = $GLOBALS[$name] ?? null;
			}
			$GLOBALS['db'] = self::DB;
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
				\BilagFileHandlingFixture\gennemse(9, 'kassekladde', 0, '', '', '', $puljefil, 'documents');
			});
		}

		/**
		 * The gennemse form's hidden puljefil and the puljefil in its action, as the browser sends them back.
		 *
		 * @return array{field: string, action: string}
		 */
		private function formSelection(string $output): array
		{
			$field = preg_match('/name="puljefil" value="([^"]*)"/', $output, $m) ? html_entity_decode($m[1], ENT_QUOTES) : '(none)';
			$action = preg_match('/action="bilag\.php\?funktion=gennemse&puljefil=([^"]*)"/', $output, $m) ? rawurldecode($m[1]) : '(none)';
			return array('field' => $field, 'action' => $action);
		}

		/**
		 * A small pdf with one page and a correct cross-reference table; the three objects can be replaced to build
		 * a damaged one whose table is still correct.
		 */
		private static function onePagePdf(string $catalog = '<< /Type /Catalog /Pages 2 0 R >>', string $pages = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>', string $page = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 200 200] >>'): string
		{
			$objects = array($catalog, $pages, $page);
			$pdf = "%PDF-1.4\n";
			$offsets = array();
			foreach ($objects as $i => $object) {
				$offsets[] = strlen($pdf);
				$pdf .= ($i + 1) . " 0 obj\n$object\nendobj\n";
			}
			$xref = strlen($pdf);
			$pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
			foreach ($offsets as $offset) {
				$pdf .= sprintf("%010d 00000 n \n", $offset);
			}
			return $pdf . "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
		}

		/** @return string[] The pool's entries, dot files included, in name order. */
		private function poolFiles(): array
		{
			$files = array_values(array_diff(scandir($this->pool()), array('.', '..')));
			sort($files);
			return $files;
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
			file_put_contents($this->pool("foto 'a'.desc"), "bilag: 5\n");
			$output = $this->browse("foto 'a'.jpg");
			$this->assertNoShell();
			$pool = preg_quote('../documents/' . self::DB . '/pulje', '#');
			$this->assertMatchesRegularExpression("#^$pool/\\.bilagconvert_[0-9a-f]{12}\\.jpg\n$pool/\\.bilagconvert_[0-9a-f]{12}\\.pdf\n\$#", (string) file_get_contents($this->root . '/bin/convert.args'));
			$this->assertSame(array("foto_'a'.desc", "foto_'a'.pdf"), $this->poolFiles());
			$this->assertFileExists($this->pool("foto_'a'.pdf"));
			$this->assertFileDoesNotExist($this->pool("foto_'a'.jpg"));
			$this->assertFileExists($this->pool("foto_'a'.desc"));
			$this->assertSame(array('field' => "foto_'a'.pdf", 'action' => "foto_'a'.pdf"), $this->formSelection($output));
		}

		public function testAFailedConversionKeepsTheImageSelected(): void
		{
			file_put_contents($this->pool('foto.jpg'), 'jpeg bytes');
			$output = $this->browse('foto.jpg');
			$this->assertFileExists($this->root . '/bin/convert.args');
			$this->assertFileExists($this->pool('foto.jpg'));
			$this->assertFileDoesNotExist($this->pool('foto.pdf'));
			$this->assertSame(array('field' => 'foto.jpg', 'action' => 'foto.jpg'), $this->formSelection($output));
			$this->assertFileExists($this->root . '/temp/' . self::DB . '/pulje/foto.jpg');
		}

		/** @return array<string, array{string, int}> */
		public static function failedConversions(): array
		{
			return array(
				'convert writes part of a pdf and ends with 1' => array('convert-partial', 1000),
				'convert ends with 0 but the pdf is cut off' => array('convert-truncated', 1000),
				'convert ends with 0 but the page tree is broken' => array('convert-badtree', 1000),
				'convert writes nothing' => array('', 1000),
				'mogrify ends with 1 on a large image' => array('mogrify-fails', 600000),
			);
		}

		#[DataProvider('failedConversions')]
		public function testAFailedConversionLeavesTheImageAsItWas(string $flag, int $size): void
		{
			if ($flag !== '') touch($this->root . '/bin/' . $flag);
			if ($flag === 'mogrify-fails') touch($this->root . '/bin/convert-works');
			$bytes = str_repeat('jpeg bytes ', intdiv($size, 11) + 1);
			file_put_contents($this->pool('scan.jpg'), $bytes);
			$output = $this->browse('scan.jpg');
			$this->assertSame($bytes, file_get_contents($this->pool('scan.jpg')));
			$this->assertSame(array('scan.jpg'), $this->poolFiles(), 'no pdf and no temporary file is left');
			$this->assertSame(array('field' => 'scan.jpg', 'action' => 'scan.jpg'), $this->formSelection($output));
		}

		public function testALargeImageIsShrunkAsACopy(): void
		{
			touch($this->root . '/bin/convert-works');
			$bytes = str_repeat('jpeg bytes ', 60000);
			file_put_contents($this->pool('stor.jpg'), $bytes);
			$this->browse('stor.jpg');
			$args = file($this->root . '/bin/mogrify.args', FILE_IGNORE_NEW_LINES);
			$this->assertSame(array('-resize', '76%'), array_slice($args, 0, 2));
			$this->assertMatchesRegularExpression('#/\.bilagconvert_[0-9a-f]{12}\.jpg$#', $args[2]);
			$this->assertSame(array('stor.pdf'), $this->poolFiles());
		}

		public function testAVoucherAndItsDescMoveAsAPair(): void
		{
			file_put_contents($this->pool('invoice scan.pdf'), '%PDF-1.4');
			file_put_contents($this->pool('invoice scan.desc'), "bilag: 4\n");
			file_put_contents($this->pool('invoice_scan.desc'), "bilag: unrelated\n");
			$output = $this->browse('invoice scan.pdf');
			$this->assertSame(array('invoice scan.desc', 'invoice scan.pdf', 'invoice_scan.desc'), $this->poolFiles());
			$selection = $this->formSelection($output);
			$this->assertSame(array('field' => 'invoice scan.pdf', 'action' => 'invoice scan.pdf'), $selection);
			$_POST = array('unlink' => 'Slet', 'puljefil' => $selection['field'], 'csrf_token' => 'synthetic-token');
			$this->browse($selection['action']);
			$this->assertSame(array('invoice_scan.desc'), $this->poolFiles());
			$this->assertSame("bilag: unrelated\n", file_get_contents($this->pool('invoice_scan.desc')));
		}

		public function testAFileWithoutDescNeverTakesAnotherFilesDesc(): void
		{
			file_put_contents($this->pool('invoice scan.pdf'), '%PDF-1.4');
			file_put_contents($this->pool('invoice_scan.desc'), "bilag: unrelated\n");
			file_put_contents($this->pool('faktura_1.pdf'), '%PDF-1.4');
			file_put_contents($this->pool('andet.desc'), "bilag: unrelated too\n");
			$output = $this->browse('invoice scan.pdf');
			$this->assertSame(array('andet.desc', 'faktura_1.pdf', 'invoice scan.pdf', 'invoice_scan.desc'), $this->poolFiles());
			$selection = $this->formSelection($output);
			$this->assertSame(array('field' => 'invoice scan.pdf', 'action' => 'invoice scan.pdf'), $selection);
			$_POST = array('rename' => 'Ret filnavn', 'newFileName' => 'andet', 'puljefil' => 'faktura_1.pdf', 'csrf_token' => 'synthetic-token');
			$this->browse('faktura_1.pdf');
			$this->assertSame(array('andet.desc', 'faktura_1.pdf', 'invoice scan.pdf', 'invoice_scan.desc'), $this->poolFiles());
			$_POST = array('unlink' => 'Slet', 'puljefil' => $selection['field'], 'csrf_token' => 'synthetic-token');
			$this->browse($selection['action']);
			$this->assertSame(array('andet.desc', 'faktura_1.pdf', 'invoice_scan.desc'), $this->poolFiles());
			$this->assertSame("bilag: unrelated\n", file_get_contents($this->pool('invoice_scan.desc')));
			$this->assertSame("bilag: unrelated too\n", file_get_contents($this->pool('andet.desc')));
		}

		public function testBilagPdfIsCompleteAcceptsOnlyAWholePdfWithAPage(): void
		{
			$this->assertTrue(function_exists('bilagPdfIsComplete'), 'includes/bilagFileFunc.php defines bilagPdfIsComplete()');
			$pdf = self::onePagePdf();
			$cases = array(
				'complete' => array($pdf, true),
				'cut off' => array(substr($pdf, 0, 200), false),
				'header only' => array("%PDF-1.4\n" . str_repeat('x', 100), false),
				'trailer points outside' => array(preg_replace('/startxref\n\d+/', "startxref\n999999", $pdf), false),
				'no page' => array(str_replace('/Type /Page ', '/Type /Pagex ', $pdf), false),
				'catalog points at a missing page tree' => array(self::onePagePdf('<< /Type /Catalog /Pages 9 0 R >>'), false),
				'page tree with no pages' => array(self::onePagePdf('<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [] /Count 0 >>'), false),
				'kids point at a missing page' => array(self::onePagePdf('<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [7 0 R] /Count 1 >>'), false),
				'kid is not a page' => array(self::onePagePdf('<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>', '<< /Type /Font >>'), false),
				'table offset is wrong' => array(preg_replace('/0000000009 00000 n/', '0000000010 00000 n', $pdf), false),
				'not a pdf' => array(str_replace('%PDF-', '%XYZ-', $pdf), false),
			);
			foreach ($cases as $label => $case) {
				file_put_contents($this->root . '/check.pdf', $case[0]);
				$this->assertSame($case[1], bilagPdfIsComplete($this->root . '/check.pdf'), $label);
			}
			$this->assertFalse(bilagPdfIsComplete($this->root . '/missing.pdf'));
			// Cross-check with poppler's pdfinfo where it is installed: it reads the complete one and refuses the cut one
			// and the broken page tree. (pdfinfo repairs some other damage, which this check refuses all the same.)
			if (is_executable('/usr/bin/pdfinfo')) {
				foreach (array_intersect_key($cases, array_flip(array('complete', 'cut off', 'catalog points at a missing page tree'))) as $label => $case) {
					file_put_contents($this->root . '/check.pdf', $case[0]);
					$this->assertSame($case[1], bilagRunProgram(array('/usr/bin/pdfinfo', $this->root . '/check.pdf')) === 0, "pdfinfo: $label");
				}
			}
		}

		public function testRetFilnavnLeavesThePairWhenTheNewDescNameIsTaken(): void
		{
			file_put_contents($this->pool('faktura_1.pdf'), '%PDF-1.4');
			file_put_contents($this->pool('faktura_1.desc'), "bilag: 4\n");
			file_put_contents($this->pool('andet.desc'), "bilag: unrelated\n");
			$_POST = array('rename' => 'Ret filnavn', 'newFileName' => 'andet', 'puljefil' => 'faktura_1.pdf', 'csrf_token' => 'synthetic-token');
			$this->browse('faktura_1.pdf');
			$this->assertSame(array('andet.desc', 'faktura_1.desc', 'faktura_1.pdf'), $this->poolFiles());
			$this->assertSame("bilag: unrelated\n", file_get_contents($this->pool('andet.desc')));
		}

		public function testANameThatIsTakenIsNotOverwritten(): void
		{
			file_put_contents($this->pool('a b.pdf'), '%PDF-1.4 first');
			file_put_contents($this->pool('a_b.pdf'), '%PDF-1.4 second');
			file_put_contents($this->pool('kvittering_æ.pdf'), '%PDF-1.4 third');
			file_put_contents($this->pool('kvittering_ae.pdf'), '%PDF-1.4 fourth');
			$output = $this->browse('a b.pdf');
			$this->assertSame('%PDF-1.4 first', file_get_contents($this->pool('a b.pdf')));
			$this->assertSame('%PDF-1.4 second', file_get_contents($this->pool('a_b.pdf')));
			$this->assertSame(array('field' => 'a b.pdf', 'action' => 'a b.pdf'), $this->formSelection($output));
			$output = $this->browse('kvittering_æ.pdf');
			$this->assertSame('%PDF-1.4 third', file_get_contents($this->pool('kvittering_æ.pdf')));
			$this->assertSame('%PDF-1.4 fourth', file_get_contents($this->pool('kvittering_ae.pdf')));
			$this->assertSame(array('field' => 'kvittering_æ.pdf', 'action' => 'kvittering_æ.pdf'), $this->formSelection($output));
		}

		/** @return array<string, array{string}> */
		public static function actionsAfterARename(): array
		{
			return array('Slet' => array('unlink'), 'Ret filnavn' => array('rename'), 'Indsæt' => array('indsaet_bilag'));
		}

		/**
		 * A name the page settles while drawing (here a space) is the name its form sends back, so each action
		 * works on the next request without reloading the page first.
		 */
		#[DataProvider('actionsAfterARename')]
		public function testTheFormNamesTheFileAsItIsOnDisk(string $action): void
		{
			file_put_contents($this->pool('invoice scan.pdf'), '%PDF-1.4');
			file_put_contents($this->pool('invoice scan.desc'), "bilag: 4\n");
			$output = $this->browse('invoice scan.pdf');
			$selection = $this->formSelection($output);
			$this->assertSame(array('field' => 'invoice_scan.pdf', 'action' => 'invoice_scan.pdf'), $selection);
			$this->assertFileExists($this->pool('invoice_scan.desc'));
			$this->assertFileExists($this->root . '/temp/' . self::DB . '/pulje/invoice_scan.pdf');
			$this->assertStringContainsString('<a href=../includes/bilag.php?funktion=gennemse&kilde_id=9&kilde=kassekladde&bilag=&bilag_id=0&dato=', $output);
			$_POST = array($action => 'x', 'puljefil' => $selection['field'], 'newFileName' => 'renamed', 'csrf_token' => 'synthetic-token');
			if ($action === 'indsaet_bilag') {
				$this->runPage(function () {
					\BilagFileHandlingFixture\upload_bilag(9, 'kassekladde', 3, '4', '', '', 'gennemse', 'documents');
				});
				$this->assertCount(1, glob($this->root . '/documents/' . self::DB . '/bilag/kladde_9/bilag_3_*') ?: array());
				$this->assertFileDoesNotExist($this->pool('invoice_scan.desc'));
			} else {
				$this->browse($selection['action']);
				if ($action === 'unlink') {
					$this->assertSame(array(), array_values(array_diff(scandir($this->pool()), array('.', '..'))));
				} else {
					$this->assertFileExists($this->pool('renamed.pdf'));
					$this->assertFileExists($this->pool('renamed.desc'));
				}
			}
			$this->assertNoShell();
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
			$this->runPage(function () use ($filnavn) {
				\BilagFileHandlingFixture\vis_bilag(5, 'historik', 7, '', $filnavn, 'documents');
			});
			foreach (State::$shell as $command) {
				$this->assertStringNotContainsString($filnavn, $command);
			}
			$this->assertFileDoesNotExist($this->root . '/temp/' . self::DB . '/' . $filnavn);
			if ($box6 === 'on') {
				$this->assertNoShell();
				$this->assertFileExists($this->root . '/temp/' . self::DB . '/faktura_2.pdf');
			}
		}

		public function testIndsaetFromThePoolCopiesTheFileAndRemovesItsDesc(): void
		{
			file_put_contents($this->pool('faktura_2.pdf'), '%PDF-1.4');
			file_put_contents($this->pool('faktura_2.desc'), "bilag: 4\n");
			$_POST = array('indsaet_bilag' => 'Indsæt', 'puljefil' => 'faktura_2.pdf', 'bilag' => '4', 'dato' => '04-12-2026', 'debet' => '1000', 'kredit' => '2000', 'csrf_token' => 'synthetic-token');
			$this->runPage(function () {
				\BilagFileHandlingFixture\upload_bilag(9, 'kassekladde', 3, '4', '', '', 'gennemse', 'documents');
			});
			$this->assertNoShell();
			$copies = glob($this->root . '/documents/' . self::DB . '/bilag/kladde_9/bilag_3_*') ?: array();
			$this->assertCount(1, $copies);
			$this->assertSame('%PDF-1.4', file_get_contents($copies[0]));
			$this->assertFileDoesNotExist($this->pool('faktura_2.desc'));
		}

		public function testIndsaetRefusesAPuljefilOutsideThePool(): void
		{
			$_POST = array('indsaet_bilag' => 'Indsæt', 'puljefil' => '../../outside/keep.txt', 'csrf_token' => 'synthetic-token');
			$this->runPage(function () {
				\BilagFileHandlingFixture\upload_bilag(9, 'kassekladde', 3, '4', '', '', 'gennemse', 'documents');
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
			$source = (string) file_get_contents(__DIR__ . '/../../includes/bilag.php');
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

		/** @return array<string, array{mixed, string}> */
		public static function fileNames(): array
		{
			return array(
				'plain' => array('faktura_1.pdf', 'faktura_1.pdf'),
				'spaces and quote' => array(" kunde's bilag.pdf ", "kunde's bilag.pdf"),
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
