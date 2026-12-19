<?php
// tests/characterization/sager/SagerBilagRequestTest.test.php
//
// The voucher pages under Sager: sager/bilag_sager.php (a case's vouchers), sager/bilag_mappe.php (the employee
// handbook folders) and sager/bilag_ansatmappe.php (an employee's own folders), requested the way the browser
// requests them, on a fresh test tenant with made-up data.
//
// What is pinned (SST-1076):
// - a file name in the address starts no program and writes nothing in temp/<db>;
// - the ids from the request are used as numbers: in the upload folder, in the rows written and in the lookups;
// - a category with an apostrophe is saved;
// - values from the request are escaped where the page writes them back into its form;
// - with enforcement 'deny', the pages follow the Sager rights like the rest of Sager (master only: live has no
//   includes/permissions.php);
// - the ordinary use still works: the upload form, an upload and a save of a voucher's description and category.
// - an auditor (revisor) session, for which includes/online.php sets no $ansat_id, uploads without a PHP diagnostic.
// - SST-1134 in the handlers: a file type not on the list stores nothing (also not the allowed files of the same post);
//   two uploads at the same time each keep their own file, named after their own row's id.
// - a file name with a byte that is not valid UTF-8 is stored (the byte replaced), or named in the refusal message; it is
//   never skipped behind a redirect that looks like success. On the case page a text field sent as a list stops the
//   upload with a message, as it stops the voucher form's save.
//
// Same as master, not part of SST-1076 (SST-941): the plain "Nyt bilag" view of sager/bilag_ansatmappe.php calls
// upload(), the function that draws the upload form, with too few arguments, so that page stops with an
// ArgumentCountError there. request() accepts exactly that error on that page for a request without files; the tests
// that look at the form itself run on the two pages that draw it.
//
// The pages are run by support/run_sager_bilag_page.php, which puts stand-ins for mv, cp, rm and ncftp first on PATH
// that only log their arguments.
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261207 CL/MMR SST-1076 Created.
// 20261208 CL/MMR SST-1076 The save must draw nothing at all; an invalid byte in a request value is replaced, not dropped.
//                 A value sent as a list is neither an id nor a text; the folder pages save before drawing anything.
//                 The upload: an employee name with an apostrophe, the field checks and the numbering of several files.
//                 A file named «0» is no file, as on master; temporary files are removed without hiding errors.
//                 Every request fails on a PHP diagnostic from sager/sagerIncludes/bilagRequest.php.
//                 Keys are read with ifset(); a page run's stderr is kept in a log that the class reports at its end.
//                 Page diagnostics go to that log too, and any not in KNOWN_PAGE_DIAGNOSTICS (master's own code) fails the test.
//                 Review: the known upload() error is accepted only on the employee page without files; uploader without employee.
// 20261211 CL/MMR SST-1076 Review: an auditor (revisor) session uploads on all three pages without a PHP diagnostic.
// 20261211 CL/MMR SST-1076 Merged with SST-1134: a type not on the list stores nothing; two uploads at once keep their own files.
//                 Uploads with real files run through php -S (the runner), so the files are really stored.
//                 Review: the two uploads use two sessions (one session serialises them) and a test-only trigger proves the overlap.
// 20261218 CL/MMR SST-1076 Review: a file name with an invalid UTF-8 byte is stored or named in the message; a list as category or phase stops the upload.
// 20261219 CL/MMR SST-1107 A description, category and phase from the database with " ' and < are shown in the voucher forms as they are and saved unchanged.
//                 Review: the phase lists keep their one empty option, and a missing-key warning from the phase loops is no longer allowed.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';
require_once __DIR__ . '/../../../includes/std_func.php'; // ifset()

use PHPUnit\Framework\Attributes\DataProvider;

final class SagerBilagRequestTest extends CharacterizationTestCase
{
	/** The error the pages stop with where upload() is called with too few arguments (see the header). */
	private const ANSATMAPPE_FORM_ERROR = 'Uncaught ArgumentCountError: Too few arguments to function upload()';

	/** @var array{sag:int, sagsnr:string, bilag:int, mappe:int, ansatmappe:int, ansat:int, gruppe:int, mappebilag:int, ansatmappebilag:int} */
	private static array $ids;

	/**
	 * The diagnostics master's own code in the three pages raises in these tests, each tied to the code line it comes
	 * from (not to a line number): [page, message pattern, source line pattern]. Any other diagnostic from a page fails.
	 */
	private const KNOWN_PAGE_DIAGNOSTICS = [
		// the phase lists read tjekliste.sub_id, which the table does not have
		['bilag_sager.php', '/^Undefined array key "sub_id"$/', '/\$tjek_sub_id\[\$x\]=\$r\[\'sub_id\'\];/'],
		// the category loops stop on the first missing key
		['bilag_sager.php', '/^Undefined array key \d+$/', '/while \(\$sags_kat\[\$x\]\)/'],
		// no category stored yet: $sags_kat is never set
		['bilag_sager.php', '/^(Undefined variable \$sags_kat|Trying to access array offset on null)$/', '/if \(\$sags_kat\[1\]\)/'],
		// a voucher without attached forms: $tjekskema_id is never set
		['bilag_sager.php', '/^Undefined variable \$tjekskema_id$/', '/if \(\$tjekskema_id\)/'],
		// a user without an employee has no Sager rights string: the folder pages' breadcrumb reads it anyway
		['bilag_mappe.php', '/^substr\(\): Passing null to parameter #1 \(\$string\) of type string is deprecated$/', '/substr\(\$sag_rettigheder,2,1\)/'],
		['bilag_ansatmappe.php', '/^substr\(\): Passing null to parameter #1 \(\$string\) of type string is deprecated$/', '/substr\(\$sag_rettigheder,2,1\)/'],
		// without an employee the employee page's upload form never sets the name and initials it prints
		['bilag_ansatmappe.php', '/^Undefined variable \$ans_(ini|navn)$/', '/\(\$ans_ini\) \$ans_navn/'],
		// the folder lookup of a request without a folder id finds no row
		['bilag_mappe.php', '/^(Trying to access array offset on false|htmlspecialchars\(\): Passing null to parameter #1 \(\$string\) of type string is deprecated)$/', '/htmlspecialchars\(\$r\[\'beskrivelse\'\]\)/'],
		['bilag_ansatmappe.php', '/^(Trying to access array offset on false|htmlspecialchars\(\): Passing null to parameter #1 \(\$string\) of type string is deprecated)$/', '/htmlspecialchars\(\$r\[\'beskrivelse\'\]\)/'],
	];

	/** File that collects the stderr of every page run of this class (diagnostics outside the watched files). */
	private static string $childLog = '';

	/** The tenant user's rights and role as the tenant was created with them. */
	private static string $rettigheder;
	private static ?string $roleId;

	public static function setUpBeforeClass(): void
	{
		parent::setUpBeforeClass();
		self::$childLog = sys_get_temp_dir() . '/sager-bilag-child-stderr-' . getmypid() . '.log';
		self::removeFile(self::$childLog);
		$db = CharacterizationEnv::testDb();
		self::removeFolders($db);
		mkdir(CharacterizationEnv::repoRoot() . "/temp/$db", 0700, true);

		$sag = CharacterizationEnv::nextId(self::$tenant, 'sager');
		self::rows(
			"INSERT INTO sager (id, konto_id, firmanavn, beskrivelse, udf_addr1, udf_postnr, udf_bynavn, sagsnr, status)
			 VALUES ($1, 0, 'Testkunde ApS', 'Testsag 1', 'Testvej 1', '1234', 'Testby', $2, 'Ordre modtaget')",
			[$sag, (string)(7000 + $sag)]
		);
		$bilag = CharacterizationEnv::nextId(self::$tenant, 'bilag');
		self::rows(
			"INSERT INTO bilag (id, navn, beskrivelse, datotid, hvem, assign_to, assign_id, fase, kategori, filtype, bilag_fase)
			 VALUES ($1, 'tegning.pdf', 'Tegning af stillads', '1700000000', 'Test', 'sager', $2, 0, '', 'pdf', '')",
			[$bilag, $sag]
		);
		$mappe = CharacterizationEnv::nextId(self::$tenant, 'mappe');
		self::rows("INSERT INTO mappe (id, beskrivelse, sort) VALUES ($1, 'Testmappe haandbog', 1)", [$mappe]);
		$gruppe = CharacterizationEnv::nextId(self::$tenant, 'grupper');
		self::rows(
			"INSERT INTO grupper (id, beskrivelse, kode, kodenr, art, box2) VALUES ($1, 'Testgruppe sager', '', 1, 'SAG', '11111111111111111111')",
			[$gruppe]
		);
		$ansat = CharacterizationEnv::nextId(self::$tenant, 'ansatte');
		self::rows(
			"INSERT INTO ansatte (id, konto_id, navn, initialer, gruppe, lukket) VALUES ($1, 1, 'Test O''Brien', 'TO', $2, '')",
			[$ansat, $gruppe]
		);
		$ansatmappe = CharacterizationEnv::nextId(self::$tenant, 'ansatmappe');
		self::rows("INSERT INTO ansatmappe (id, beskrivelse, ans_id, sort) VALUES ($1, 'Testmappe medarbejder', $2, 1)", [$ansatmappe, $ansat]);
		$mappebilag = CharacterizationEnv::nextId(self::$tenant, 'mappebilag');
		self::rows(
			"INSERT INTO mappebilag (id, navn, beskrivelse, datotid, hvem, assign_to, assign_id, filtype) VALUES ($1, 'regler.pdf', 'Regler for test', '1700000000', 'Test', 'sager', $2, 'pdf')",
			[$mappebilag, $mappe]
		);
		$ansatmappebilag = CharacterizationEnv::nextId(self::$tenant, 'ansatmappebilag');
		self::rows(
			"INSERT INTO ansatmappebilag (id, navn, beskrivelse, datotid, hvem, assign_to, assign_id, filtype) VALUES ($1, 'kontrakt.pdf', 'Kontrakt for test', '1700000000', 'Test', 'sager', $2, 'pdf')",
			[$ansatmappebilag, $ansatmappe]
		);
		// The phases a Sager installation has (the voucher forms list them).
		foreach ([1 => 'Opstilling', 2 => 'Nedtagning'] as $fase => $tjekpunkt) {
			self::rows(
				"INSERT INTO tjekliste (id, tjekpunkt, fase, assign_to, assign_id) VALUES ($1, $2, $3, 'sager', 0)",
				[CharacterizationEnv::nextId(self::$tenant, 'tjekliste'), $tjekpunkt, $fase]
			);
		}
		// The pages add their own rows with the column default, so the sequences must be past the rows above.
		CharacterizationEnv::resyncSequences(self::$tenant);
		// The seeded session row says revisor = false, which PHP reads as the string 'f', a true value: online.php would
		// then treat every request as an auditor's. A normal login leaves the column empty, so this session does too.
		$master = CharacterizationEnv::connect(CharacterizationEnv::masterDb());
		try {
			CharacterizationEnv::rows($master, 'UPDATE online SET revisor = NULL WHERE session_id = $1 AND db = $2',
				[CharacterizationEnv::sessionId(), CharacterizationEnv::testDb()]);
		} finally {
			pg_close($master);
		}
		self::$rettigheder = (string)ifset(self::one("SELECT rettigheder FROM brugere WHERE brugernavn = 'chartest'"), 'rettigheder');
		$hasRole = self::one("SELECT 1 AS x FROM information_schema.columns WHERE table_name = 'brugere' AND column_name = 'role_id'");
		self::$roleId = $hasRole ? ifset(self::one("SELECT role_id FROM brugere WHERE brugernavn = 'chartest'"), 'role_id') : null;

		self::$ids = [
			'sag' => $sag, 'sagsnr' => (string)(7000 + $sag), 'bilag' => $bilag, 'mappe' => $mappe,
			'ansatmappe' => $ansatmappe, 'ansat' => $ansat, 'gruppe' => $gruppe,
			'mappebilag' => $mappebilag, 'ansatmappebilag' => $ansatmappebilag,
		];
	}

	public static function tearDownAfterClass(): void
	{
		if (self::$childLog !== '' && is_file(self::$childLog)) {
			$logged = (array)file(self::$childLog);
			fwrite(STDERR, 'SagerBilagRequestTest: ' . count($logged) . ' lines of page-run stderr kept in ' . self::$childLog . "\n"
				. implode('', array_slice($logged, 0, 20)));
		}
		if (isset(self::$tenant) && self::$tenant) {
			self::removeFolders(CharacterizationEnv::testDb());
		}
		parent::tearDownAfterClass();
	}

	protected function setUp(): void
	{
		// Every test starts as the tenant's own user with the admin rights it was created with, in 'log' mode.
		self::rows("DELETE FROM settings WHERE var_grp = 'permissions' AND var_name = 'enforce'");
		self::rows("UPDATE brugere SET ansat_id = NULL WHERE brugernavn = 'chartest'");
		$db = CharacterizationEnv::testDb();
		self::removeFolders($db);
		mkdir(CharacterizationEnv::repoRoot() . "/temp/$db", 0700, true);
	}

	/** Removes a temporary file the test made; a file that cannot be removed fails the test. */
	private static function removeFile(string $path): void
	{
		if (is_file($path) && !unlink($path)) {
			throw new RuntimeException("cannot remove $path");
		}
	}

	/** Removes the test tenant's folders under temp/, bilag/, mappe/ and ansatmappe/ in the repository. */
	private static function removeFolders(string $db): void
	{
		if (!preg_match('/^[a-z0-9_]+$/', $db)) {
			throw new RuntimeException('unexpected test database name');
		}
		foreach (['temp', 'bilag', 'mappe', 'ansatmappe'] as $root) {
			$path = CharacterizationEnv::repoRoot() . "/$root/$db";
			if (!is_dir($path)) {
				continue;
			}
			$entries = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
				RecursiveIteratorIterator::CHILD_FIRST
			);
			foreach ($entries as $entry) {
				$entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
			}
			rmdir($path);
		}
	}

	/**
	 * Requests a page and fails when the child did not end cleanly.
	 *
	 * @param array<string, string|int> $query
	 * @param array<string, mixed> $fields
	 * @param list<array{name:string, tmp_name:string}> $files
	 * @return array{status:int, html:string, programs:list<string>, warnings:list<string>, fatal:string, stderr:string}
	 */
	private function request(string $page, array $query, array $fields = [], array $files = []): array
	{
		$res = CharacterizationEnv::runChild(__DIR__ . '/../support/run_sager_bilag_page.php', [
			$page, http_build_query($query), http_build_query($fields), CharacterizationEnv::sessionId(),
			$files ? json_encode($files) : '',
		]);
		$stderr = (string)ifset($res, 'stderr', '');
		if ($stderr !== '') {
			// Kept for every run, also when it succeeds: the class reports the log at its end.
			file_put_contents(self::$childLog, "== $page " . http_build_query($query) . "\n" . $stderr, FILE_APPEND);
		}
		$lines = array_values(array_filter(explode("\n", trim((string)ifset($res, 'stdout', '')))));
		$out = $lines !== [] ? json_decode(end($lines), true) : null;
		$this->assertIsArray($out, "the runner must end with a JSON line.\nexit: " . ifset($res, 'exit') . "\nstdout: " . ifset($res, 'stdout') . "\nstderr: $stderr");
		$out = [
			'status' => (int)ifset($out, 'status', 0),
			'html' => (string)ifset($out, 'html', ''),
			'programs' => if_array($out, 'programs'),
			'warnings' => if_array($out, 'warnings'),
			'fatal' => (string)ifset($out, 'fatal', ''),
			'stderr' => $stderr,
		];
		$exit = (int)ifset($res, 'exit', -1);
		$known = str_starts_with(ifset($out, 'fatal'), self::ANSATMAPPE_FORM_ERROR)
			&& $page === 'bilag_ansatmappe.php' && $files === [];
		if ($exit !== 0 || ifset($out, 'fatal') !== '') {
			$this->assertTrue($known, "the page run ended with exit $exit: " . ifset($out, 'fatal') . "\nstderr: $stderr");
			$this->assertSame(255, $exit, 'the known error ends the run as a fatal error');
		}
		// The page's own diagnostics go to the class log as well (with the run's stderr).
		$pageWarnings = array_values(array_filter(ifset($out, 'warnings'), static fn(string $w): bool => !str_starts_with($w, 'bilagRequest.php ')));
		if ($pageWarnings !== []) {
			file_put_contents(self::$childLog, "== page warnings $page " . http_build_query($query) . "\n" . implode("\n", $pageWarnings) . "\n", FILE_APPEND);
		}
		$this->assertSame([], self::unexpectedPageDiagnostics($pageWarnings), 'a page raised a PHP diagnostic master\'s code does not raise');
		// The request helper is new code: it must run without a single PHP diagnostic.
		$helper = array_values(array_filter(ifset($out, 'warnings'), static fn(string $w): bool => str_starts_with($w, 'bilagRequest.php ')));
		$this->assertSame([], $helper, 'sager/sagerIncludes/bilagRequest.php raised a PHP diagnostic');
		// db_modify()/db_select() answer a failed query with this alert.
		$this->assertStringNotContainsString('Uforudset hændelse', ifset($out, 'html'), 'the page ran without a database error');
		return $out;
	}

	/**
	 * The page diagnostics that are not in KNOWN_PAGE_DIAGNOSTICS.
	 *
	 * @param list<string> $warnings Entries "<page> line <n>: <message>" as the runner records them.
	 * @return list<string> The entries no known diagnostic matches (message and source line).
	 */
	private static function unexpectedPageDiagnostics(array $warnings): array
	{
		$unexpected = [];
		foreach ($warnings as $warning) {
			if (!preg_match('/^(bilag_\w+\.php) line (\d+): (.*)$/s', $warning, $m)) {
				$unexpected[] = $warning;
				continue;
			}
			$source = (array)file(CharacterizationEnv::repoRoot() . '/sager/' . $m[1]);
			$line = (string)ifset($source, (int)$m[2] - 1, '');
			$known = false;
			foreach (self::KNOWN_PAGE_DIAGNOSTICS as [$knownPage, $message, $code]) {
				if ($knownPage === $m[1] && preg_match($message, $m[3]) && preg_match($code, $line)) {
					$known = true;
					break;
				}
			}
			if (!$known) {
				$unexpected[] = $warning;
			}
		}
		return $unexpected;
	}

	/**
	 * The three pages with the id their "Nyt bilag" link names and where an upload goes.
	 *
	 * @return array<string, array{string, string, string, string}> page, id field, folder root, table
	 */
	public static function pages(): array
	{
		return [
			'case'            => ['bilag_sager.php', 'sag_id', 'bilag', 'bilag'],
			'handbook folder' => ['bilag_mappe.php', 'mappe_id', 'mappe', 'mappebilag'],
			'employee folder' => ['bilag_ansatmappe.php', 'ansatmappe_id', 'ansatmappe', 'ansatmappebilag'],
		];
	}

	/**
	 * The two pages whose upload form is drawn (bilag_ansatmappe.php stops before it, see the header).
	 *
	 * @return array<string, array{string, string, string, string}> page, id field, folder root, table
	 */
	public static function pagesWithForm(): array
	{
		$pages = self::pages();
		unset($pages['employee folder']);
		return $pages;
	}

	/** The id the page's own link sends for the page. */
	private static function idFor(string $page): int
	{
		$ids = [
			'bilag_sager.php' => ifset(self::$ids, 'sag'),
			'bilag_mappe.php' => ifset(self::$ids, 'mappe'),
			'bilag_ansatmappe.php' => ifset(self::$ids, 'ansatmappe'),
		];
		return (int)ifset($ids, $page, 0);
	}

	/** @return list<string> the entries of a folder in the repository, sorted; [] when it is not there */
	private static function entries(string $relative): array
	{
		$path = CharacterizationEnv::repoRoot() . '/' . $relative;
		if (!is_dir($path)) {
			return [];
		}
		$list = array_values(array_diff(scandir($path), ['.', '..']));
		sort($list);
		return $list;
	}

	/** @return list<string> every path below a folder in the repository, relative to it */
	private static function tree(string $relative): array
	{
		$path = CharacterizationEnv::repoRoot() . '/' . $relative;
		if (!is_dir($path)) {
			return [];
		}
		$list = [];
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $entry) {
			$list[] = substr($entry->getPathname(), strlen($path) + 1);
		}
		sort($list);
		return $list;
	}

	/** The folder an upload on the page goes to, below the tenant's folder (the employee folder adds the employee). */
	private static function uploadParent(string $page, string $root): string
	{
		$db = CharacterizationEnv::testDb();
		return $page === 'bilag_ansatmappe.php' ? "$root/$db/" . ifset(self::$ids, 'ansat') : "$root/$db";
	}

	/** Makes the tenant's user a Sager user through an employee in a group with Sager rights. */
	private static function asSagerUser(): void
	{
		self::rows("UPDATE brugere SET ansat_id = $1 WHERE brugernavn = 'chartest'", [ifset(self::$ids, 'ansat')]);
	}

	#[DataProvider('pages')]
	public function test_a_file_name_in_the_address_starts_no_program(string $page, string $idField): void
	{
		self::asSagerUser();
		$id = self::idFor($page);
		$db = CharacterizationEnv::testDb();
		$out = $this->request($page, ['kilde' => 'sager', 'kilde_id' => $id, $idField => $id, 'filnavn' => 'faktura.pdf']);

		$this->assertSame([], ifset($out, 'programs'), 'no program is started for a file name in the address');
		// The database layer keeps its own query logs there (.ht_*.log); nothing else may be written.
		$written = array_values(array_filter(self::entries("temp/$db"), static fn(string $name): bool => !preg_match('/^\.ht_\w+\.log$/', $name)));
		$this->assertSame([], $written, 'and nothing is written in temp/<db>');
		$this->assertSame(200, ifset($out, 'status'));
	}

	#[DataProvider('pages')]
	public function test_the_upload_goes_to_the_folder_of_the_numeric_id(string $page, string $idField, string $root, string $table): void
	{
		self::asSagerUser();
		$id = self::idFor($page);
		$tmp = tempnam(sys_get_temp_dir(), 'sst1076');
		file_put_contents($tmp, "%PDF-1.4 test\n");
		try {
			$out = $this->request(
				$page,
				[$idField => $id],
				['kilde_id' => "$id x", 'kilde' => 'sager', 'bilag_id' => '', 'beskrivelse' => 'Upload med tekst i id', 'fase' => '0'],
				[['name' => 'kvittering.pdf', 'tmp_name' => $tmp]]
			);
		} finally {
			self::removeFile($tmp);
		}

		$this->assertSame([(string)$id], self::entries(self::uploadParent($page, $root)),
			'the upload folder is the id as a number; found: ' . json_encode(self::tree("$root/" . CharacterizationEnv::testDb())));
		$row = self::one("SELECT assign_id FROM $table WHERE beskrivelse = 'Upload med tekst i id' ORDER BY id DESC LIMIT 1");
		$this->assertNotNull($row, 'the voucher row is written');
		$this->assertSame((string)$id, (string)ifset($row, 'assign_id'));
		$this->assertSame([], ifset($out, 'programs'));
	}

	#[DataProvider('pagesWithForm')]
	public function test_an_upload_with_the_pages_own_fields_still_works(string $page, string $idField, string $root, string $table): void
	{
		self::asSagerUser();
		$id = self::idFor($page);
		$form = $this->request($page, ['kilde' => 'sager', 'ny' => 'ja', 'kilde_id' => $id, $idField => $id]);
		$this->assertSame(200, ifset($form, 'status'));
		$this->assertStringContainsString('name="uploadedfile[]"', ifset($form, 'html'), 'the upload form is shown');
		$this->assertStringContainsString("name=\"kilde_id\" value=\"$id\"", ifset($form, 'html'));

		$tmp = tempnam(sys_get_temp_dir(), 'sst1076');
		file_put_contents($tmp, "%PDF-1.4 test\n");
		try {
			$this->request(
				$page,
				[$idField => $id],
				['kilde_id' => (string)$id, 'kilde' => 'sager', 'bilag_id' => '', 'beskrivelse' => 'Almindelig upload', 'fase' => '0'],
				[['name' => 'kvittering.pdf', 'tmp_name' => $tmp]]
			);
		} finally {
			self::removeFile($tmp);
		}
		$this->assertSame([(string)$id], self::entries(self::uploadParent($page, $root)));
		$row = self::one("SELECT assign_id, navn, filtype, hvem FROM $table WHERE beskrivelse = 'Almindelig upload' ORDER BY id DESC LIMIT 1");
		$this->assertNotNull($row, 'the row is written, also for an employee whose name has an apostrophe');
		$this->assertSame([(string)$id, 'kvittering.pdf', 'pdf', "Test O'Brien"], [(string)ifset($row, 'assign_id'), ifset($row, 'navn'), ifset($row, 'filtype'), ifset($row, 'hvem')]);
	}

	#[DataProvider('pages')]
	public function test_the_upload_checks_its_fields_and_numbers_several_files(string $page, string $idField, string $root, string $table): void
	{
		self::asSagerUser();
		$id = self::idFor($page);
		$fields = ['kilde_id' => (string)$id, 'kilde' => 'sager', 'bilag_id' => '', 'fase' => '0'];

		// No file chosen: the browser sends one empty name.
		$out = $this->request($page, [$idField => $id], $fields + ['beskrivelse' => 'Uden fil'], [['name' => '', 'tmp_name' => '']]);
		$this->assertStringContainsString('Vælg én eller flere filer der skal uploades', ifset($out, 'html'));
		$this->assertNull(self::one("SELECT id FROM $table WHERE beskrivelse = 'Uden fil'"), 'no row without a file');

		// As on master, a file named «0» counts as no file.
		$zero = tempnam(sys_get_temp_dir(), 'sst1076');
		$this->assertNotFalse($zero);
		file_put_contents($zero, "%PDF-1.4 0\n");
		try {
			$out = $this->request($page, [$idField => $id], $fields + ['beskrivelse' => 'Fil 0'], [['name' => '0', 'tmp_name' => $zero]]);
		} finally {
			self::removeFile($zero);
		}
		$this->assertStringContainsString('Vælg én eller flere filer der skal uploades', ifset($out, 'html'));
		$this->assertNull(self::one("SELECT id FROM $table WHERE beskrivelse = 'Fil 0'"), 'no row for a file named 0');

		$a = tempnam(sys_get_temp_dir(), 'sst1076');
		$b = tempnam(sys_get_temp_dir(), 'sst1076');
		file_put_contents($a, "%PDF-1.4 a\n");
		file_put_contents($b, "%PDF-1.4 b\n");
		try {
			$out = $this->request($page, [$idField => $id], $fields + ['beskrivelse' => ''], [['name' => 'a.pdf', 'tmp_name' => $a]]);
			$this->assertStringContainsString('Beskrivelse er ikke udfyldt', ifset($out, 'html'));

			$this->request($page, [$idField => $id], $fields + ['beskrivelse' => 'To filer'],
				[['name' => 'a.pdf', 'tmp_name' => $a], ['name' => 'b.pdf', 'tmp_name' => $b]]);
		} finally {
			self::removeFile($a);
			self::removeFile($b);
		}
		$names = array_column(self::rows("SELECT navn FROM $table WHERE beskrivelse = 'To filer' ORDER BY navn"), 'navn');
		$this->assertSame(['1_a.pdf', '2_b.pdf'], $names, 'several files get a number in front of the name');
	}

	#[DataProvider('pages')]
	public function test_a_user_without_an_employee_is_stored_as_the_uploader_once_escaped(string $page, string $idField, string $root, string $table): void
	{
		// The tenant user has no employee here (setUp) and a login name with an apostrophe.
		$master = CharacterizationEnv::connect(CharacterizationEnv::masterDb());
		$session = [CharacterizationEnv::sessionId(), CharacterizationEnv::testDb()];
		CharacterizationEnv::rows($master, "UPDATE online SET brugernavn = 'chart''est' WHERE session_id = $1 AND db = $2", $session);
		self::rows("UPDATE brugere SET brugernavn = 'chart''est' WHERE brugernavn = 'chartest'");
		$id = self::idFor($page);
		$tmp = tempnam(sys_get_temp_dir(), 'sst1076');
		$this->assertNotFalse($tmp);
		file_put_contents($tmp, "%PDF-1.4 test\n");
		try {
			$this->request($page, [$idField => $id],
				['kilde_id' => (string)$id, 'kilde' => 'sager', 'bilag_id' => '', 'beskrivelse' => 'Uden medarbejder', 'fase' => '0'],
				[['name' => 'kvittering.pdf', 'tmp_name' => $tmp]]);
		} finally {
			self::removeFile($tmp);
			self::rows("UPDATE brugere SET brugernavn = 'chartest' WHERE brugernavn = 'chart''est'");
			CharacterizationEnv::rows($master, "UPDATE online SET brugernavn = 'chartest' WHERE session_id = $1 AND db = $2", $session);
			pg_close($master);
		}
		$this->assertSame("chart'est", ifset(self::one("SELECT hvem FROM $table WHERE beskrivelse = 'Uden medarbejder' ORDER BY id DESC LIMIT 1"), 'hvem'),
			'the login name is stored as it is, not escaped twice');
	}

	#[DataProvider('pages')]
	public function test_an_auditor_session_uploads_without_a_diagnostic(string $page, string $idField, string $root, string $table): void
	{
		// An auditor (revisor) session: includes/online.php sets no $ansat_id and no $ansat_navn for it.
		// request() fails on any page diagnostic that is not in KNOWN_PAGE_DIAGNOSTICS, such as «Undefined variable $ansat_id».
		$master = CharacterizationEnv::connect(CharacterizationEnv::masterDb());
		$session = [CharacterizationEnv::sessionId(), CharacterizationEnv::testDb()];
		CharacterizationEnv::rows($master, 'UPDATE online SET revisor = TRUE WHERE session_id = $1 AND db = $2', $session);
		$id = self::idFor($page);
		$tmp = tempnam(sys_get_temp_dir(), 'sst1076');
		$this->assertNotFalse($tmp);
		file_put_contents($tmp, "%PDF-1.4 test\n");
		try {
			$this->request($page, [$idField => $id],
				['kilde_id' => (string)$id, 'kilde' => 'sager', 'bilag_id' => '', 'beskrivelse' => 'Som revisor', 'fase' => '0'],
				[['name' => 'kvittering.pdf', 'tmp_name' => $tmp]]);
		} finally {
			self::removeFile($tmp);
			CharacterizationEnv::rows($master, 'UPDATE online SET revisor = NULL WHERE session_id = $1 AND db = $2', $session);
			pg_close($master);
		}
		$this->assertSame('chartest', ifset(self::one("SELECT hvem FROM $table WHERE beskrivelse = 'Som revisor' ORDER BY id DESC LIMIT 1"), 'hvem'),
			'the auditor\'s login name is stored as the uploader');
	}

	#[DataProvider('pages')]
	public function test_a_file_type_not_on_the_list_stores_nothing(string $page, string $idField, string $root, string $table): void
	{
		self::asSagerUser();
		$id = self::idFor($page);
		$fields = ['kilde_id' => (string)$id, 'kilde' => 'sager', 'bilag_id' => '', 'fase' => '0'];
		$pdf = tempnam(sys_get_temp_dir(), 'sst1076');
		$php = tempnam(sys_get_temp_dir(), 'sst1076');
		$this->assertNotFalse($pdf);
		$this->assertNotFalse($php);
		file_put_contents($pdf, "%PDF-1.4 a\n");
		file_put_contents($php, "<?php echo 'x';\n");
		try {
			$alone = $this->request($page, [$idField => $id], $fields + ['beskrivelse' => 'Forbudt type'], [['name' => 'skript.php', 'tmp_name' => $php]]);
			$mixed = $this->request($page, [$idField => $id], $fields + ['beskrivelse' => 'Blandet post'],
				[['name' => 'a.pdf', 'tmp_name' => $pdf], ['name' => 'side.PHTML', 'tmp_name' => $php]]);
		} finally {
			self::removeFile($pdf);
			self::removeFile($php);
		}
		$this->assertStringContainsString('Filtypen er ikke tilladt: skript.php', ifset($alone, 'html'), 'the form names the refused file');
		$this->assertStringContainsString('Filtypen er ikke tilladt: side.PHTML', ifset($mixed, 'html'));
		$this->assertNull(self::one("SELECT id FROM $table WHERE beskrivelse IN ('Forbudt type', 'Blandet post')"), 'no row, also not for the allowed file of the same post');
		$this->assertSame([], self::tree("$root/" . CharacterizationEnv::testDb()), 'and no file or folder is stored');
	}

	#[DataProvider('pages')]
	public function test_a_file_name_with_an_invalid_byte_is_stored_or_named_in_the_message(string $page, string $idField, string $root, string $table): void
	{
		self::asSagerUser();
		$id = self::idFor($page);
		$fields = ['kilde_id' => (string)$id, 'kilde' => 'sager', 'bilag_id' => '', 'fase' => '0'];
		$pdf = tempnam(sys_get_temp_dir(), 'sst1076');
		$php = tempnam(sys_get_temp_dir(), 'sst1076');
		$this->assertNotFalse($pdf);
		$this->assertNotFalse($php);
		file_put_contents($pdf, "%PDF-1.4 ugyldigt tegn\n");
		file_put_contents($php, "<?php echo 'x';\n");
		try {
			// \xFF is not valid UTF-8; JSON cannot carry it, so the runner gets the name as name_base64.
			$stored = $this->request($page, [$idField => $id], $fields + ['beskrivelse' => 'Ugyldigt tegn'],
				[['name_base64' => base64_encode("bilag_\xFF.pdf"), 'tmp_name' => $pdf]]);
			$refused = $this->request($page, [$idField => $id], $fields + ['beskrivelse' => 'Ugyldigt tegn afvist'],
				[['name_base64' => base64_encode("skript_\xFF.php"), 'tmp_name' => $php]]);
		} finally {
			self::removeFile($pdf);
			self::removeFile($php);
		}
		$this->assertSame(302, ifset($stored, 'status'), 'the allowed file is stored and the page redirects');
		$row = self::one("SELECT id, navn, filtype FROM $table WHERE beskrivelse = 'Ugyldigt tegn' ORDER BY id DESC LIMIT 1");
		$this->assertNotNull($row, 'the redirect is no silent skip: the row is written');
		$this->assertSame(["bilag_\u{FFFD}.pdf", 'pdf'], [ifset($row, 'navn'), ifset($row, 'filtype')], 'the invalid byte is replaced in the stored name');
		$file = CharacterizationEnv::repoRoot() . '/' . self::uploadParent($page, $root) . "/$id/" . ifset($row, 'id') . '.pdf';
		$this->assertFileExists($file, 'and the file is stored under the row\'s id');
		$this->assertSame("%PDF-1.4 ugyldigt tegn\n", file_get_contents($file));

		$this->assertSame(200, ifset($refused, 'status'), 'a refused type is no redirect');
		$this->assertStringContainsString("Filtypen er ikke tilladt: skript_\u{FFFD}.php.", ifset($refused, 'html'), 'the message names the refused file, the byte replaced');
		$this->assertNull(self::one("SELECT id FROM $table WHERE beskrivelse = 'Ugyldigt tegn afvist'"), 'and nothing is stored for it');
	}

	public function test_a_list_as_category_or_phase_stops_the_upload_with_a_message(): void
	{
		self::asSagerUser();
		$id = self::idFor('bilag_sager.php');
		$fields = ['kilde_id' => (string)$id, 'kilde' => 'sager', 'bilag_id' => '', 'fase' => '0'];
		$pdf = tempnam(sys_get_temp_dir(), 'sst1076');
		$this->assertNotFalse($pdf);
		file_put_contents($pdf, "%PDF-1.4 liste\n");
		$out = [];
		try {
			foreach (['ny_kategori' => 'Liste som kategori', 'bilag_fase' => 'Liste som fase'] as $field => $beskrivelse) {
				$out[$field] = $this->request('bilag_sager.php', ['sag_id' => $id], $fields + ['beskrivelse' => $beskrivelse, $field => ['x']],
					[['name' => 'kvittering.pdf', 'tmp_name' => $pdf]]);
			}
		} finally {
			self::removeFile($pdf);
		}
		foreach ($out as $field => $res) {
			$this->assertSame(200, ifset($res, 'status'), "{$field}[] is no redirect");
			$this->assertStringContainsString('Der er sket en fejl under upload, prøv venligst igen', ifset($res, 'html'), "{$field}[] shows the upload error");
		}
		$this->assertNull(self::one("SELECT id FROM bilag WHERE beskrivelse IN ('Liste som kategori', 'Liste som fase')"), 'no row');
		$this->assertSame([], self::tree('bilag/' . CharacterizationEnv::testDb()), 'and no file or folder is stored');
	}

	#[DataProvider('pages')]
	public function test_two_uploads_at_the_same_time_each_keep_their_own_file(string $page, string $idField, string $root, string $table): void
	{
		self::asSagerUser();
		$id = self::idFor($page);
		// Two users saving in the same second. Each post has its own session: one session would make PHP's session lock
		// run them one after the other. A test-only trigger holds each insert for a moment and records when it started
		// and ended, so the test can prove that the two inserts overlapped.
		$session = CharacterizationEnv::sessionId();
		$secondSession = substr($session, 0, -6) . bin2hex(random_bytes(3));
		$master = CharacterizationEnv::connect(CharacterizationEnv::masterDb());
		CharacterizationEnv::rows($master,
			'INSERT INTO online (session_id,brugernavn,db,dbuser,rettigheder,regnskabsaar,logtime,revisor,language_id)
			 SELECT $1,brugernavn,db,dbuser,rettigheder,regnskabsaar,logtime,revisor,language_id FROM online WHERE session_id = $2 AND db = $3',
			[$secondSession, $session, CharacterizationEnv::testDb()]);
		self::rows('CREATE TABLE sst1076_overlap (beskrivelse text PRIMARY KEY, started timestamptz, ended timestamptz)');
		self::rows("CREATE FUNCTION sst1076_overlap_trg() RETURNS trigger LANGUAGE plpgsql AS \$\$
			BEGIN
				INSERT INTO sst1076_overlap VALUES (NEW.beskrivelse, clock_timestamp(), NULL);
				PERFORM pg_sleep(1.5);
				UPDATE sst1076_overlap SET ended = clock_timestamp() WHERE beskrivelse = NEW.beskrivelse;
				RETURN NEW;
			END \$\$");
		self::rows("CREATE TRIGGER sst1076_overlap BEFORE INSERT ON $table FOR EACH ROW WHEN (NEW.beskrivelse LIKE 'Samtidig %') EXECUTE FUNCTION sst1076_overlap_trg()");
		// The folder exists already: creating it the first time is master's check-then-create (not part of this test).
		$folder = CharacterizationEnv::repoRoot() . '/' . self::uploadParent($page, $root) . "/$id";
		$this->assertTrue(mkdir($folder, 0777, true), "cannot create $folder");
		$tmp = [];
		$runs = [];
		$pipes = [];
		try {
			foreach (['Samtidig A' => $session, 'Samtidig B' => $secondSession] as $beskrivelse => $sid) {
				$tmp[$beskrivelse] = tempnam(sys_get_temp_dir(), 'sst1076');
				$this->assertNotFalse($tmp[$beskrivelse]);
				file_put_contents($tmp[$beskrivelse], "%PDF-1.4 $beskrivelse\n");
				$runs[$beskrivelse] = proc_open([PHP_BINARY, __DIR__ . '/../support/run_sager_bilag_page.php', $page, http_build_query([$idField => $id]),
					http_build_query(['kilde_id' => (string)$id, 'kilde' => 'sager', 'bilag_id' => '', 'beskrivelse' => $beskrivelse, 'fase' => '0']),
					$sid, json_encode([['name' => 'kvittering.pdf', 'tmp_name' => $tmp[$beskrivelse]]])],
					[0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', self::$childLog, 'a']], $pipes[$beskrivelse]);
				$this->assertIsResource($runs[$beskrivelse]);
				fclose($pipes[$beskrivelse][0]);
			}
			foreach ($runs as $beskrivelse => $run) {
				$out = json_decode(trim((string)stream_get_contents($pipes[$beskrivelse][1])), true);
				fclose($pipes[$beskrivelse][1]);
				$this->assertSame(0, proc_close($run), 'the upload run ends cleanly');
				$this->assertIsArray($out);
				$this->assertSame([], self::unexpectedPageDiagnostics(if_array($out, 'warnings')), 'no PHP diagnostic');
			}
			$times = self::one('SELECT count(*) AS n, max(started) < min(ended) AS overlap FROM sst1076_overlap');
			$this->assertSame(['2', 't'], [(string)ifset($times, 'n'), (string)ifset($times, 'overlap')], 'the two inserts ran at the same time');
		} finally {
			foreach ($tmp as $path) {
				self::removeFile($path);
			}
			self::removeFile(sys_get_temp_dir() . "/sess_$secondSession");
			CharacterizationEnv::rows($master, 'DELETE FROM online WHERE session_id = $1 AND db = $2', [$secondSession, CharacterizationEnv::testDb()]);
			pg_close($master);
			self::rows("DROP TRIGGER IF EXISTS sst1076_overlap ON $table");
			self::rows('DROP FUNCTION IF EXISTS sst1076_overlap_trg()');
			self::rows('DROP TABLE IF EXISTS sst1076_overlap');
		}
		$rows = self::rows("SELECT id, beskrivelse FROM $table WHERE beskrivelse IN ('Samtidig A', 'Samtidig B') ORDER BY beskrivelse");
		$this->assertCount(2, $rows, 'one row per upload');
		$this->assertNotSame(ifset($rows, [0, 'id']), ifset($rows, [1, 'id']));
		foreach ($rows as $row) {
			$file = "$folder/" . ifset($row, 'id') . '.pdf';
			$this->assertFileExists($file, 'each row has its own file, named after its own id');
			$this->assertSame('%PDF-1.4 ' . ifset($row, 'beskrivelse') . "\n", file_get_contents($file), 'with its own content');
		}
	}

	public function test_a_category_with_an_apostrophe_is_saved(): void
	{
		self::asSagerUser();
		$sag = ifset(self::$ids, 'sag');
		$bilag = ifset(self::$ids, 'bilag');

		$out = $this->request(
			'bilag_sager.php',
			['sag_id' => $sag, 'bilag_id' => $bilag],
			['kilde_id' => (string)$sag, 'kilde' => 'sager', 'bilag_id' => (string)$bilag, 'beskrivelse' => 'Tegning af stillads',
			 'bilag_fase' => '', 'kategori' => '', 'ny_kategori' => "Tegning's", 'ret_bilag' => 'Gem']
		);
		$this->assertSame("Tegning's", ifset(self::one('SELECT kategori FROM bilag WHERE id = $1', [$bilag]), 'kategori'), 'saving a voucher');
		$this->assertSame('', trim(ifset($out, 'html')), 'the save runs before the page draws anything (it redirects to the case)');

		$tmp = tempnam(sys_get_temp_dir(), 'sst1076');
		file_put_contents($tmp, "%PDF-1.4 test\n");
		try {
			$this->request(
				'bilag_sager.php',
				['sag_id' => $sag],
				['kilde_id' => (string)$sag, 'kilde' => 'sager', 'bilag_id' => '', 'beskrivelse' => 'Upload med kategori', 'fase' => '0',
				 'kategori' => '', 'ny_kategori' => "Montør's billeder"],
				[['name' => 'billede.pdf', 'tmp_name' => $tmp]]
			);
		} finally {
			self::removeFile($tmp);
		}
		$row = self::one("SELECT kategori FROM bilag WHERE beskrivelse = 'Upload med kategori' ORDER BY id DESC LIMIT 1");
		$this->assertNotNull($row, 'uploading a voucher');
		$this->assertSame("Montør's billeder", ifset($row, 'kategori'));
	}

	public function test_the_ids_in_the_address_are_read_as_numbers(): void
	{
		self::asSagerUser();
		$sag = ifset(self::$ids, 'sag');

		$out = $this->request('bilag_sager.php', ['kilde' => 'sager', 'ny' => 'ja', 'kilde_id' => $sag, 'sag_id' => "{$sag}x"]);
		$this->assertStringContainsString(ifset(self::$ids, 'sagsnr'), ifset($out, 'html'), 'the case is found from sag_id');

		$out = $this->request('bilag_sager.php', ['kilde' => 'sager', 'kilde_id' => $sag, 'sag_id' => $sag, 'bilag_id' => ifset(self::$ids, 'bilag') . 'x']);
		$this->assertStringContainsString('value="Tegning af stillads"', ifset($out, 'html'), 'the voucher is found from bilag_id');

		$out = $this->request('bilag_mappe.php', ['kilde' => 'sager', 'ny' => 'ja', 'kilde_id' => ifset(self::$ids, 'mappe'), 'mappe_id' => ifset(self::$ids, 'mappe') . 'x']);
		$this->assertStringContainsString('Testmappe haandbog', ifset($out, 'html'), 'the folder is found from mappe_id');

		$out = $this->request('bilag_ansatmappe.php', ['kilde' => 'sager', 'ny' => 'ja', 'kilde_id' => ifset(self::$ids, 'ansatmappe'), 'ansatmappe_id' => ifset(self::$ids, 'ansatmappe') . 'x']);
		$this->assertStringContainsString('Testmappe medarbejder', ifset($out, 'html'), 'the folder is found from ansatmappe_id');
	}

	#[DataProvider('pagesWithForm')]
	public function test_request_values_are_escaped_in_the_form(string $page, string $idField): void
	{
		self::asSagerUser();
		$id = self::idFor($page);
		$out = $this->request($page, ['kilde' => 'sager', 'ny' => 'ja', 'kilde_id' => $id, $idField => $id, 'fokus' => 'a"b', 'bilag' => 'c<d', 'fase' => "Bl\xe5"]);

		$this->assertStringContainsString('name="fokus" value="a&quot;b"', ifset($out, 'html'));
		// A byte that is not valid in the page's charset (UTF-8 here) is replaced, not allowed to empty the field.
		$this->assertStringContainsString("name=\"fase\" value=\"Bl\u{FFFD}\"", ifset($out, 'html'));
		$this->assertStringContainsString('name="bilag" value="c&lt;d"', ifset($out, 'html'));
		$this->assertStringNotContainsString('value="a"b"', ifset($out, 'html'));
	}

	#[DataProvider('pagesWithForm')]
	public function test_a_list_is_neither_an_id_nor_a_text(string $page, string $idField): void
	{
		self::asSagerUser();
		$id = self::idFor($page);

		$out = $this->request($page, ['kilde' => 'sager', 'ny' => 'ja', 'kilde_id' => [$id], $idField => $id]);
		$this->assertStringNotContainsString('name="uploadedfile[]"', ifset($out, 'html'), 'kilde_id sent as a list is no id');

		$out = $this->request($page, ['kilde' => 'sager', 'ny' => 'ja', 'kilde_id' => $id, $idField => $id, 'fokus' => ['x'], 'bilag' => ['y']]);
		$this->assertStringContainsString('name="fokus" value=""', ifset($out, 'html'), 'a text sent as a list is no text');
		$this->assertStringContainsString('name="bilag" value=""', ifset($out, 'html'));
		$this->assertSame([], array_values(array_filter(ifset($out, 'warnings'), static fn(string $w): bool => str_contains($w, 'Array to string'))));
	}

	public function test_a_save_with_a_list_as_voucher_id_changes_nothing(): void
	{
		self::asSagerUser();
		$sag = ifset(self::$ids, 'sag');
		$bilag = ifset(self::$ids, 'bilag');
		$before = self::one('SELECT beskrivelse, kategori FROM bilag WHERE id = $1', [$bilag]);

		$this->request(
			'bilag_sager.php',
			['sag_id' => $sag],
			['kilde_id' => (string)$sag, 'kilde' => 'sager', 'bilag_id' => [(string)$bilag], 'beskrivelse' => 'Ikke gemt',
			 'bilag_fase' => '', 'kategori' => '', 'ny_kategori' => 'Ikke gemt', 'ret_bilag' => 'Gem']
		);
		$this->assertSame($before, self::one('SELECT beskrivelse, kategori FROM bilag WHERE id = $1', [$bilag]));
	}

	/**
	 * The fields of a drawn form as a browser reads them: the value of each named input and the options of each select.
	 *
	 * @return array{inputs: array<string, string>, selects: array<string, list<array{value: string, text: string}>>}
	 */
	private static function formFields(string $html): array
	{
		$doc = new DOMDocument();
		$previous = libxml_use_internal_errors(true);
		try {
			$doc->loadHTML('<?xml encoding="UTF-8">' . $html);
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors($previous);
		}
		$fields = ['inputs' => [], 'selects' => []];
		foreach ($doc->getElementsByTagName('input') as $input) {
			if ($input->getAttribute('name') !== '') {
				$fields['inputs'][$input->getAttribute('name')] = $input->getAttribute('value');
			}
		}
		foreach ($doc->getElementsByTagName('select') as $select) {
			$options = [];
			foreach ($select->getElementsByTagName('option') as $option) {
				$options[] = ['value' => $option->getAttribute('value'), 'text' => (string)preg_replace('/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', $option->textContent)];
			}
			$fields['selects'][$select->getAttribute('name')] = $options;
		}
		return $fields;
	}

	public function test_texts_from_the_database_are_shown_and_saved_unchanged_in_the_voucher_forms(): void
	{
		self::asSagerUser();
		$sag = ifset(self::$ids, 'sag');
		$mappe = ifset(self::$ids, 'mappe');
		$beskrivelse = 'Tegning 3" rør\'s <b>plan</b>';
		$kategori = 'Rør "standard" <i>';
		$fase = 'Fase "A" & <u>';
		$bilag = CharacterizationEnv::nextId(self::$tenant, 'bilag');
		$tjek = CharacterizationEnv::nextId(self::$tenant, 'tjekliste');
		$mappebilag = CharacterizationEnv::nextId(self::$tenant, 'mappebilag');
		self::rows(
			"INSERT INTO bilag (id, navn, beskrivelse, datotid, hvem, assign_to, assign_id, fase, kategori, filtype, bilag_fase)
			 VALUES ($1, 'plan.pdf', $2, '1700000000', 'Test', 'sager', $3, 0, $4, 'pdf', $5)",
			[$bilag, $beskrivelse, $sag, $kategori, $fase]
		);
		self::rows("INSERT INTO tjekliste (id, tjekpunkt, fase, assign_to, assign_id) VALUES ($1, $2, 3, 'sager', 0)", [$tjek, $fase]);
		self::rows(
			"INSERT INTO mappebilag (id, navn, beskrivelse, datotid, hvem, assign_to, assign_id, filtype) VALUES ($1, 'plan.pdf', $2, '1700000000', 'Test', 'sager', $3, 'pdf')",
			[$mappebilag, $beskrivelse, $mappe]
		);
		CharacterizationEnv::resyncSequences(self::$tenant);
		try {
			// The case's voucher form: the stored values come first in their lists, as the form draws them.
			$out = $this->request('bilag_sager.php', ['kilde' => 'sager', 'kilde_id' => $sag, 'sag_id' => $sag, 'bilag_id' => $bilag]);
			$form = self::formFields(ifset($out, 'html'));
			$this->assertSame($beskrivelse, ifset($form, ['inputs', 'beskrivelse']), 'the description field shows the whole text');
			$this->assertSame(['value' => $kategori, 'text' => $kategori], ifset($form, ['selects', 'kategori', 0]), 'the stored category, value and text');
			$this->assertSame(['value' => $fase, 'text' => $fase], ifset($form, ['selects', 'bilag_fase', 0]), 'the stored phase, value and text');
			// The phase loops run one past the last phase: that turn is the one empty option, after the other phases.
			$faser = if_array($form['selects'], 'bilag_fase');
			$this->assertSame(['value' => '', 'text' => ''], end($faser), 'the empty phase option comes last');
			$this->assertCount(1, array_keys(array_column($faser, 'value'), '', true), 'one empty phase option');

			// Saved as the browser sends the form back: nothing is cut off.
			$this->request(
				'bilag_sager.php',
				['sag_id' => $sag, 'bilag_id' => $bilag],
				['kilde_id' => (string)$sag, 'kilde' => 'sager', 'bilag_id' => (string)$bilag, 'beskrivelse' => ifset($form, ['inputs', 'beskrivelse']),
				 'bilag_fase' => ifset($form, ['selects', 'bilag_fase', 0, 'value']), 'kategori' => ifset($form, ['selects', 'kategori', 0, 'value']),
				 'ny_kategori' => '', 'ret_bilag' => 'Gem']
			);
			$this->assertSame(
				['beskrivelse' => $beskrivelse, 'kategori' => $kategori, 'bilag_fase' => $fase],
				self::one('SELECT beskrivelse, kategori, bilag_fase FROM bilag WHERE id = $1', [$bilag])
			);

			// The case's upload form lists the category and the phase whole too.
			$out = $this->request('bilag_sager.php', ['kilde' => 'sager', 'ny' => 'ja', 'kilde_id' => $sag, 'sag_id' => $sag]);
			$form = self::formFields(ifset($out, 'html'));
			$this->assertContains(['value' => $kategori, 'text' => $kategori], if_array($form['selects'], 'kategori'), 'the upload form\'s category');
			$this->assertContains(['value' => $fase, 'text' => $fase], if_array($form['selects'], 'bilag_fase'), 'the upload form\'s phase');
			$faser = if_array($form['selects'], 'bilag_fase');
			$this->assertSame(['value' => '', 'text' => ''], ifset($faser, 0), 'the upload form\'s empty phase option comes first');
			$this->assertCount(1, array_keys(array_column($faser, 'value'), '', true), 'the upload form has one empty phase option');

			// The handbook folder's voucher form shows the whole description.
			$out = $this->request('bilag_mappe.php', ['kilde' => 'sager', 'kilde_id' => $mappe, 'mappe_id' => $mappe, 'bilag_id' => $mappebilag]);
			$this->assertSame($beskrivelse, ifset(self::formFields(ifset($out, 'html')), ['inputs', 'beskrivelse']), 'the folder voucher\'s description field');
		} finally {
			self::rows('DELETE FROM bilag WHERE id = $1', [$bilag]);
			self::rows('DELETE FROM tjekliste WHERE id = $1', [$tjek]);
			self::rows('DELETE FROM mappebilag WHERE id = $1', [$mappebilag]);
		}
	}

	/**
	 * The two folder pages with the table their voucher form saves to.
	 *
	 * @return array<string, array{string, string, string}> page, table, key of the voucher in $ids
	 */
	public static function folderPages(): array
	{
		return [
			'handbook folder' => ['bilag_mappe.php', 'mappebilag', 'mappebilag'],
			'employee folder' => ['bilag_ansatmappe.php', 'ansatmappebilag', 'ansatmappebilag'],
		];
	}

	#[DataProvider('folderPages')]
	public function test_a_folder_voucher_description_is_saved_before_anything_is_drawn(string $page, string $table, string $key): void
	{
		self::asSagerUser();
		$id = self::idFor($page);
		$voucher = ifset(self::$ids, $key);
		$fields = ['kilde_id' => (string)$id, 'kilde' => 'sager', 'bilag_id' => (string)$voucher, 'ret_bilag' => 'Gem'];

		$out = $this->request($page, [], $fields + ['beskrivelse' => "Beskrivelse's nye \"udgave\""]);
		$this->assertSame('', trim(ifset($out, 'html')), 'the save draws nothing (it redirects to the folder)');
		$this->assertSame("Beskrivelse's nye \"udgave\"", ifset(self::one("SELECT beskrivelse FROM $table WHERE id = $1", [$voucher]), 'beskrivelse'));

		$this->request($page, [], $fields + ['beskrivelse' => ['x']]);
		$this->assertSame("Beskrivelse's nye \"udgave\"", ifset(self::one("SELECT beskrivelse FROM $table WHERE id = $1", [$voucher]), 'beskrivelse'),
			'a description sent as a list saves nothing');
	}

	#[DataProvider('pages')]
	public function test_with_enforcement_deny_the_pages_follow_the_sager_rights(string $page, string $idField): void
	{
		if (!is_file(CharacterizationEnv::repoRoot() . '/includes/permissions.php')) {
			$this->markTestSkipped('this tree has no roles and permissions system (includes/permissions.php)');
		}
		$id = self::idFor($page);
		$query = ['kilde' => 'sager', 'ny' => 'ja', 'kilde_id' => $id, $idField => $id];
		self::rows("INSERT INTO settings (var_grp, var_name, var_value, var_description) VALUES ('permissions', 'enforce', 'deny', 'test')");
		self::rows("UPDATE brugere SET rettigheder = '00000000000000000000' WHERE brugernavn = 'chartest'");
		if (self::$roleId !== null) {
			self::rows("UPDATE brugere SET role_id = NULL WHERE brugernavn = 'chartest'");
		}
		try {
			$out = $this->request($page, $query);
			$this->assertSame(403, ifset($out, 'status'), 'a user without Sager rights is refused');
			$this->assertStringNotContainsString('name="uploadedfile[]"', ifset($out, 'html'));

			self::asSagerUser();
			$out = $this->request($page, $query);
			$this->assertSame(200, ifset($out, 'status'), 'a Sager user gets the page');
			if ($page !== 'bilag_ansatmappe.php') {
				$this->assertStringContainsString('name="uploadedfile[]"', ifset($out, 'html'));
			}
		} finally {
			self::rows("UPDATE brugere SET rettigheder = $1 WHERE brugernavn = 'chartest'", [self::$rettigheder]);
			if (self::$roleId !== null) {
				self::rows("UPDATE brugere SET role_id = $1 WHERE brugernavn = 'chartest'", [self::$roleId]);
			}
		}
	}

	public function test_a_diagnostic_outside_the_watched_files_is_kept_when_the_page_run_succeeds(): void
	{
		self::asSagerUser();
		$id = (int)ifset(self::$ids, 'sag', 0);
		$before = is_file(self::$childLog) ? (string)file_get_contents(self::$childLog) : '';
		putenv('SST1076_RUNNER_PROBE=1');
		try {
			$out = $this->request('bilag_sager.php', ['kilde' => 'sager', 'ny' => 'ja', 'kilde_id' => $id, 'sag_id' => $id]);
		} finally {
			putenv('SST1076_RUNNER_PROBE');
		}
		$this->assertSame(200, ifset($out, 'status'), 'the page run succeeds');
		$after = is_file(self::$childLog) ? (string)file_get_contents(self::$childLog) : '';
		$this->assertStringContainsString('runner probe: a diagnostic outside the page and the request helper', substr($after, strlen($before)),
			'the run\'s stderr is kept in the class log');
	}

	public function test_a_page_diagnostic_is_kept_in_the_log_and_an_unknown_one_fails(): void
	{
		self::asSagerUser();
		$id = (int)ifset(self::$ids, 'sag', 0);
		$before = is_file(self::$childLog) ? (string)file_get_contents(self::$childLog) : '';
		// The case's upload form runs master's phase loop one past the last phase: a known page diagnostic.
		$out = $this->request('bilag_sager.php', ['kilde' => 'sager', 'ny' => 'ja', 'kilde_id' => $id, 'sag_id' => $id]);
		$pageWarnings = array_values(array_filter(ifset($out, 'warnings'), static fn(string $w): bool => str_starts_with($w, 'bilag_sager.php ')));
		$this->assertNotSame([], $pageWarnings, 'the page run records the page\'s own diagnostics');
		$after = is_file(self::$childLog) ? (string)file_get_contents(self::$childLog) : '';
		$this->assertStringContainsString("== page warnings bilag_sager.php", substr($after, strlen($before)), 'and they are kept in the class log');

		$this->assertSame([], self::unexpectedPageDiagnostics($pageWarnings), 'the known ones pass');
		$unknown = 'bilag_sager.php line 1: Undefined variable $somethingNew';
		$this->assertSame([$unknown], self::unexpectedPageDiagnostics([$unknown]), 'an unknown one is reported (request() fails on it)');
	}

	public function test_a_file_fixture_with_a_missing_field_raises_nothing_in_the_runner(): void
	{
		self::asSagerUser();
		$id = (int)ifset(self::$ids, 'sag', 0);
		// No tmp_name: the runner gives the field its default instead of reading a missing key.
		$out = $this->request('bilag_sager.php', ['sag_id' => $id],
			['kilde_id' => (string)$id, 'kilde' => 'sager', 'bilag_id' => '', 'beskrivelse' => 'Uden tmp_name', 'fase' => '0'],
			[['name' => 'a.pdf']]);
		$this->assertStringNotContainsString('run_sager_bilag_page.php', (string)ifset($out, 'stderr', ''), 'the runner itself raised a diagnostic');
		$this->assertStringContainsString('Der er sket en fejl under upload', ifset($out, 'html'), 'the upload of a file PHP never received fails as on a server');
	}

	/**
	 * Same as master: the employee folder's "Nyt bilag" stops where the page draws its upload form.
	 *
	 * Pinned so a change here is noticed; when the form is repaired, this test and ANSATMAPPE_FORM_ERROR go.
	 */
	public function test_the_employee_folder_form_stops_as_on_master(): void
	{
		self::asSagerUser();
		$id = ifset(self::$ids, 'ansatmappe');
		$out = $this->request('bilag_ansatmappe.php', ['kilde' => 'sager', 'ny' => 'ja', 'kilde_id' => $id, 'ansatmappe_id' => $id]);
		$this->assertStringStartsWith(self::ANSATMAPPE_FORM_ERROR, ifset($out, 'fatal'));
		$this->assertSame([], ifset($out, 'programs'));
	}
}
