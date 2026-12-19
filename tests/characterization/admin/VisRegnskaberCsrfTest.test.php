<?php
// tests/characterization/admin/VisRegnskaberCsrfTest.test.php
//
// History:
// 20261217 CL/MMR SST-1058 Created.
// 20261217 CL/MMR SST-1058 Codex round 1: the token comes from the session of the request's own cookie (it took the last session file of any test), and the restricted user's POSTs must answer 200 with the restricted list, not only write nothing.

use PHPUnit\Framework\TestCase;

/**
 * Admin «Vis regnskaber» (admin/vis_regnskaber.php) writes to the registry (table regnskab in the master database) in two
 * places: saving the edit form (submit) and «Genberegn» (beregn). SST-1058: both ran without proof that the request came
 * from the page itself, the recalculation ran on a plain GET with beregn=1 (a reload repeated it), and every page load
 * without submit wrote "update regnskab set lukket='' where lukket is NULL".
 *
 * The page is served by PHP's built-in server from a fixture folder: a copy of the page in admin/ and stub includes that
 * stand in for the database (db_modify() and db_create() append each statement to writes.log; db_select() logs to
 * selects.log and answers from a fixed registry of two made-up regnskaber). permissions.php and std_func.php are the
 * real ones, so perm_require_post_csrf() is what runs. psql is a stub on PATH that lists no databases.
 *
 * Pins:
 * - a plain GET, and a GET with beregn=1, write nothing;
 * - a POST (save or recalculation) without the session's csrf_token, or with a wrong one, is answered 403 and writes nothing;
 * - with the token an admin's recalculation writes and then redirects to a GET of the list with the same state, which shows
 *   the summary once; a reload of that GET writes nothing;
 * - with the token an admin's save writes only the changed row;
 * - a user without admin rights writes nothing, even with the token;
 * - the list reads lukket NULL as open.
 */
final class VisRegnskaberCsrfTest extends TestCase
{
	private static string $fixture = '';
	private static string $base = '';
	/** @var resource|null */
	private static $server = null;

	public static function setUpBeforeClass(): void
	{
		$repo = dirname(__DIR__, 3);
		self::$fixture = sys_get_temp_dir() . '/saldi-vr-csrf-' . bin2hex(random_bytes(8));
		foreach (['admin', 'includes/stdFunc', 'includes/structure', 'temp/vrt_master', 'bin', 'sess'] as $dir) {
			mkdir(self::$fixture . '/' . $dir, 0700, true);
		}
		copy($repo . '/admin/vis_regnskaber.php', self::$fixture . '/admin/vis_regnskaber.php');
		$fx = var_export(self::$fixture, true);
		$req = fn(string $path) => '<?php require_once ' . var_export($repo . '/' . $path, true) . ';';
		$stubs = [
			// Included again after each database the recalculation visits, so everything is guarded.
			'includes/connect.php' => '<?php
				$sqdb = "vrt_master"; $sqhost = "127.0.0.1"; $squser = "vrt"; $sqpass = "x"; $db_type = "postgresql"; $db_encode = "UTF8";
				if (!function_exists("db_modify")) {
					function vrt_log($kind, $q) { file_put_contents(' . $fx . ' . "/$kind.log", preg_replace("/\s+/", " ", trim((string) $q)) . "\n", FILE_APPEND); }
					function db_modify($q, $where = "") { vrt_log("writes", $q); return true; }
					function db_create($name) { vrt_log("writes", "create database $name"); }
					function db_connect(...$args) { return true; }
					function db_escape_string($s) { return str_replace("\'", "\'\'", (string) $s); }
					function db_fetch_array($it) { if (!($it instanceof ArrayIterator) || !$it->valid()) return false; $r = $it->current(); $it->next(); return $r; }
					function db_num_rows($it) { return ($it instanceof ArrayIterator) ? count($it) : 0; }
					function db_select($q, $where = "", $quiet = false) {
						vrt_log("selects", $q);
						$regnskaber = array(
							array("id" => 1, "regnskab" => "Demo Alfa", "db" => "vrt_1", "posteringer" => 1000, "posteret" => 10, "brugerantal" => 2, "sidst" => 0, "email" => "", "booking" => "on", "lukket" => ""),
							array("id" => 2, "regnskab" => "Demo Beta", "db" => "vrt_2", "posteringer" => 500, "posteret" => 5, "brugerantal" => 1, "sidst" => 0, "email" => "", "booking" => "on", "lukket" => null),
						);
						if (stripos($q, "from brugere") !== false) return new ArrayIterator(array(array("rettigheder" => trim((string) @file_get_contents(' . $fx . ' . "/role.txt")))));
						if (preg_match("/from regnskab\b/i", $q) && stripos($q, "information_schema") === false) return new ArrayIterator($regnskaber);
						return new ArrayIterator(array());
					}
				}',
			'includes/online.php' => '<?php $db = $sqdb; $brugernavn = "vrtadmin"; $brugernavn_raw = "vrtadmin"; $sprog_id = 1; $bruger_id = 1;',
			'includes/std_func.php' => $req('includes/std_func.php'),
			'includes/permissions.php' => $req('includes/permissions.php'),
			'includes/stdFunc/lastActivityDate.php' => $req('includes/stdFunc/lastActivityDate.php'),
			'includes/stdFunc/masterAdminRight.php' => '<?php if (!function_exists("masterUserHasAdminRights")) { function masterUserHasAdminRights(string $u): bool { return false; } }',
			'includes/partnerScope.php' => '<?php function partner_tables_ensure() {} function partner_current_user() { return array("partner" => false); }',
			'includes/structure/partnerPanelSchema.php' => '<?php function partner_panel_ready() { return false; }',
			'includes/topline_settings.php' => '<?php $buttonColor = "#114488"; $buttonTxtColor = "#ffffff";',
			'router.php' => '<?php chdir(__DIR__ . "/admin"); require __DIR__ . "/admin/vis_regnskaber.php";',
			'bin/psql' => "#!/bin/sh\nexit 0\n", # no database is listed, so the recalculation creates each one (db_create stub)
		];
		foreach ($stubs as $path => $code) {
			file_put_contents(self::$fixture . '/' . $path, $code);
		}
		chmod(self::$fixture . '/bin/psql', 0700);

		$probe = stream_socket_server('tcp://127.0.0.1:0');
		if (!$probe) {
			return;
		}
		$port = (int) substr((string) strrchr((string) stream_socket_get_name($probe, false), ':'), 1);
		fclose($probe);
		self::$server = proc_open(
			[PHP_BINARY, '-d', 'session.save_path=' . self::$fixture . '/sess', '-d', 'display_errors=0', '-d', 'log_errors=1',
				'-d', 'error_log=' . self::$fixture . '/php.log', '-d', 'sendmail_path=/bin/true',
				'-S', '127.0.0.1:' . $port, self::$fixture . '/router.php'],
			[0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
			$pipes,
			self::$fixture,
			array_merge(getenv(), ['PATH' => self::$fixture . '/bin:/usr/bin:/bin'])
		) ?: null;
		self::$base = 'http://127.0.0.1:' . $port;
		for ($i = 0; $i < 50; $i++) {
			$socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
			if ($socket) {
				fclose($socket);
				return;
			}
			usleep(100000);
		}
	}

	public static function tearDownAfterClass(): void
	{
		if (self::$server) {
			proc_terminate(self::$server);
			proc_close(self::$server);
			self::$server = null;
		}
		if (self::$fixture === '' || !is_dir(self::$fixture)) {
			return;
		}
		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::$fixture, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
		foreach ($files as $file) {
			$file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
		}
		rmdir(self::$fixture);
	}

	protected function setUp(): void
	{
		self::assertNotNull(self::$server, 'php -S could not be started');
		$this->setRole(true);
		@unlink(self::$fixture . '/writes.log');
		@unlink(self::$fixture . '/selects.log');
	}

	public function testAPlainPageLoadWritesNothing(): void
	{
		[$status] = $this->request('GET', '/vis_regnskaber.php');
		self::assertSame(200, $status);
		self::assertSame([], $this->writes(), 'opening the list does not write to regnskab');
	}

	public function testAGetWithBeregnDoesNotRecalculate(): void
	{
		[$status, , $body] = $this->request('GET', '/vis_regnskaber.php?beregn=1');
		self::assertSame(200, $status);
		self::assertSame([], $this->writes(), 'beregn=1 in the address starts nothing');
		self::assertStringNotContainsString('genberegnet', $body);
	}

	public function testPostsWithoutOrWithAWrongTokenAreRefusedBeforeAnyWrite(): void
	{
		[, $cookie] = $this->request('GET', '/vis_regnskaber.php');
		$save = ['submit' => 'Opdatér', 'db_antal' => '1', 'id' => ['1' => '1'], 'gl_brugerantal' => ['1' => '2'], 'brugerantal' => ['1' => '9'],
			'gl_posteringer' => ['1' => '1000'], 'posteringer' => ['1' => '1000'], 'gl_lukket' => ['1' => '']];
		foreach (['save without token' => $save, 'recalculation without token' => ['beregn' => '1'],
			'save with a wrong token' => $save + ['csrf_token' => 'forged'], 'recalculation with a wrong token' => ['beregn' => '1', 'csrf_token' => 'forged']] as $case => $fields) {
			[$status] = $this->request('POST', '/vis_regnskaber.php', $fields, $cookie);
			self::assertSame(403, $status, $case);
			self::assertSame([], $this->writes(), "$case writes nothing");
		}
	}

	public function testRecalculationWithTheTokenWritesThenRedirectsToTheListOnce(): void
	{
		[, $cookie, $page] = $this->request('GET', '/vis_regnskaber.php?sort=id&showClosed=on');
		$token = $this->token($page, $cookie);
		self::assertMatchesRegularExpression('/<form class="vr-bs" method="post" action="vis_regnskaber\.php\?sort=id&amp;sort2=id&amp;showClosed=on">/', $page, 'Genberegn is a form that keeps the view');
		self::assertStringNotContainsString('beregn=1', $page, 'no link starts the recalculation');

		[$status, , , $headers] = $this->request('POST', '/vis_regnskaber.php?sort=id&showClosed=on', ['beregn' => '1', 'csrf_token' => $token], $cookie);
		self::assertSame(303, $status);
		self::assertSame('vis_regnskaber.php?sort=id&showClosed=on', $headers['location'] ?? null, 'back to the same view by GET');
		self::assertSame([
			'create database vrt_1',
			"update regnskab set posteret='10',sidst='0' where id='1'",
			'create database vrt_2',
			"update regnskab set posteret='5',sidst='0' where id='2'",
		], $this->writes());

		@unlink(self::$fixture . '/writes.log');
		[$status, , $body] = $this->request('GET', '/vis_regnskaber.php?sort=id&showClosed=on', [], $cookie);
		self::assertSame(200, $status);
		self::assertStringContainsString('Posteringer og seneste aktivitet er genberegnet for 2 regnskaber', $body, 'the list shows the summary');
		self::assertSame([], $this->writes(), 'the GET after the redirect does not recalculate');
		[, , $again] = $this->request('GET', '/vis_regnskaber.php?sort=id&showClosed=on', [], $cookie);
		self::assertStringNotContainsString('genberegnet', $again, 'a reload shows the summary no more');
		self::assertSame([], $this->writes());
	}

	public function testSaveWithTheTokenWritesOnlyTheChangedRow(): void
	{
		[, $cookie, $page] = $this->request('GET', '/vis_regnskaber.php?rediger=on');
		$token = $this->token($page, $cookie);
		self::assertMatchesRegularExpression('/<form name="regnskaber" id="vrForm"[^>]*method="post"><input type="hidden" name="csrf_token" value="[0-9a-f]{64}">/', $page);
		[$status, , $body] = $this->request('POST', '/vis_regnskaber.php', ['submit' => 'Opdatér', 'csrf_token' => $token, 'db_antal' => '2',
			'id' => ['1' => '1', '2' => '2'], 'gl_brugerantal' => ['1' => '2', '2' => '1'], 'brugerantal' => ['1' => '9', '2' => '1'],
			'gl_posteringer' => ['1' => '1000', '2' => '500'], 'posteringer' => ['1' => '1.000', '2' => '500'], 'gl_lukket' => ['1' => '', '2' => '']], $cookie);
		self::assertSame(200, $status, $body);
		self::assertSame(["update regnskab set brugerantal='9',posteringer='1000',lukket='' where id = '1'"], $this->writes());
		self::assertStringContainsString('1 regnskab opdateret', $body);
	}

	public function testAUserWithoutAdminRightsWritesNothingEvenWithTheToken(): void
	{
		$this->setRole(false);
		[, $cookie, $page] = $this->request('GET', '/vis_regnskaber.php');
		self::assertStringNotContainsString('id="vrDlgRecalc"', $page, 'no Genberegn for a non-admin');
		self::assertStringContainsString('Demo Alfa', $page);
		self::assertStringNotContainsString('Demo Beta', $page, 'the restricted user sees only the regnskab in adgang_til');
		self::assertStringNotContainsString('name="csrf_token"', $page, 'no form on the read-only list');
		$token = $this->token($page, $cookie);
		$posts = [
			'recalculation' => ['beregn' => '1', 'csrf_token' => $token],
			'save' => ['submit' => 'Opdatér', 'csrf_token' => $token, 'db_antal' => '1', 'id' => ['1' => '1'], 'gl_brugerantal' => ['1' => '2'],
				'brugerantal' => ['1' => '9'], 'gl_posteringer' => ['1' => '1000'], 'posteringer' => ['1' => '1000']],
		];
		foreach ($posts as $case => $fields) {
			[$status, , $body] = $this->request('POST', '/vis_regnskaber.php', $fields, $cookie);
			self::assertSame(200, $status, "$case: the token is accepted, so the refusal is the admin check, not the token");
			self::assertStringContainsString('Demo Alfa', $body, $case);
			self::assertStringNotContainsString('Demo Beta', $body, $case);
			self::assertStringNotContainsString('genberegnet', $body, $case);
			self::assertStringNotContainsString('opdateret', $body, $case);
		}
		self::assertSame([], $this->writes());
	}

	public function testTheListReadsLukketNullAsOpen(): void
	{
		$this->request('GET', '/vis_regnskaber.php');
		$list = array_values(array_filter($this->lines('selects'), fn($q) => str_starts_with($q, 'select regnskab.*')));
		self::assertCount(1, $list);
		self::assertStringContainsString("and coalesce(lukket, '') != 'on'", $list[0], 'a regnskab whose lukket is NULL stays in the list of open ones');
	}

	private function setRole(bool $admin): void
	{
		// rettigheder: admin,oprette,slette,adgang_til...
		file_put_contents(self::$fixture . '/role.txt', $admin ? '1,1,1,' : '0,0,0,1'); # not admin, adgang_til = regnskab 1 only
	}

	/** @return list<string> */
	private function writes(): array
	{
		return $this->lines('writes');
	}

	/** @return list<string> */
	private function lines(string $kind): array
	{
		$file = self::$fixture . "/$kind.log";
		return is_file($file) ? array_values(array_filter(explode("\n", (string) file_get_contents($file)), 'strlen')) : [];
	}

	/**
	 * The csrf_token stored in the session of this cookie. When the page has a form (edit mode or the Genberegn dialog),
	 * the token in the form must be that same token.
	 */
	private function token(string $page, string $cookie): string
	{
		self::assertSame(1, preg_match('/^PHPSESSID=([A-Za-z0-9,-]+)$/', $cookie, $c), 'the page started a session');
		$file = self::$fixture . '/sess/sess_' . $c[1];
		self::assertFileExists($file);
		self::assertSame(1, preg_match('/csrf_token\|s:64:"([0-9a-f]{64})"/', (string) file_get_contents($file), $m), 'the page put a csrf_token in the session');
		if (preg_match('/name="csrf_token" value="([0-9a-f]{64})"/', $page, $f)) {
			self::assertSame($m[1], $f[1], 'the form carries the session token');
		}
		return $m[1];
	}

	/**
	 * @param array<string, mixed> $fields
	 * @return array{0: int, 1: string, 2: string, 3: array<string, string>} status, session cookie, body, lower-cased headers
	 */
	private function request(string $method, string $path, array $fields = [], string $cookie = ''): array
	{
		$headers = $cookie !== '' ? "Cookie: $cookie\r\n" : '';
		$content = '';
		if ($method === 'POST') {
			$content = http_build_query($fields);
			$headers .= "Content-Type: application/x-www-form-urlencoded\r\n";
		}
		$context = stream_context_create(['http' => ['method' => $method, 'header' => $headers, 'content' => $content,
			'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 30]]);
		$body = (string) file_get_contents(self::$base . $path, false, $context);
		$status = 0;
		$out = [];
		foreach ($http_response_header ?? [] as $line) {
			if (preg_match('#^HTTP/\S+ (\d{3})#', $line, $m)) {
				$status = (int) $m[1];
			} elseif (strpos($line, ':') !== false) {
				[$k, $v] = explode(':', $line, 2);
				$out[strtolower(trim($k))] = trim($v);
				if (strtolower(trim($k)) === 'set-cookie' && preg_match('/^(PHPSESSID=[^;]+)/', trim($v), $c)) {
					$cookie = $c[1];
				}
			}
		}
		return [$status, $cookie, $body, $out];
	}
}
