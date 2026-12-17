<?php
// tests/characterization/support/run_api_logon.php
//
// Child-process runner for the public sign-up and card payment pages in api/
// (api/pbs_tilmelding.php, api/kortbetaling.php and the shared logon() in
// api/bet_func.php). They take the account name (?regnskab=) and an order id
// (?ordre_id=) from the address.
//
// argv: 1 = mode
//           bet_func       call logon() from api/bet_func.php
//           pbs_tilmelding call the logon() defined in api/pbs_tilmelding.php
//           kortbetaling   log on to the account in argv 3, then call kortbetaling()
//                          from api/kortbetaling.php, which writes the payment file
//                          "<merchant>.<ordernumber>_ok.php" in api/
//           page           run the whole page api/kortbetaling.php with $_GET
//       2 = JSON arguments
//           bet_func / pbs_tilmelding: [regnskab, brugernavn]
//           kortbetaling:              [regnskab written into the payment file, ordernumber]
//           page:                      the $_GET array
//       3 = kortbetaling only: the account name to log on to first
//
// Prints one JSON line on stdout:
//   returned  - what logon() returned (bet_func / pbs_tilmelding), else null
//   output    - what was printed on the way
//   warnings  - the PHP warnings and notices raised on the way
//   thrown    - an exception or error that ended the call, "Class: message", else null
//   generated - kortbetaling only: the payment file's content; the file is removed again
//
// History:
// 20261216 CL/MMR SST-1155 Created for ApiLogonEscapeTest.
// 20261217 CL/MMR SST-1155 Review: the eval'ed functions get the page's own __DIR__ and __FILE__.

if ($argc < 3) {
	fwrite(STDERR, "usage: php run_api_logon.php <mode> <json> [account]\n");
	exit(2);
}
$chartestMode = $argv[1];
$chartestArgs = json_decode($argv[2], true);
$chartestAccount = $argc > 3 ? $argv[3] : '';
if (!in_array($chartestMode, array('bet_func', 'pbs_tilmelding', 'kortbetaling', 'page'), true) || !is_array($chartestArgs)) {
	fwrite(STDERR, "unknown mode or argument 2 is not a JSON array\n");
	exit(2);
}
$chartestApi = dirname(__DIR__, 3) . '/api';

$GLOBALS['chartestWarnings'] = array();
$GLOBALS['chartestReturned'] = null;
$GLOBALS['chartestThrown'] = null;
$GLOBALS['chartestGenerated'] = null;
error_reporting(E_ALL);
set_error_handler(static function (int $errno, string $errstr, string $errfile = '', int $errline = 0): bool {
	$GLOBALS['chartestWarnings'][] = $errstr . ' (' . basename($errfile) . ':' . $errline . ')';
	return true; // keep the legacy code's warnings off stdout
});

$chartestPage = $chartestMode === 'page' ? 'kortbetaling.php' : 'pbs_tilmelding.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/saldi/api/' . $chartestPage;
$_SERVER['PHP_SELF'] = '/saldi/api/' . $chartestPage;
$_SERVER['SCRIPT_NAME'] = '/saldi/api/' . $chartestPage;
$_SERVER['SCRIPT_FILENAME'] = $chartestApi . '/' . $chartestPage;
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['SERVER_NAME'] = 'localhost';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'chartest';
$_GET = $chartestMode === 'page' ? array_map('strval', $chartestArgs) : array();
$_POST = array();
$_REQUEST = $_GET;

ini_set('session.save_path', sys_get_temp_dir());
ini_set('session.use_cookies', '0');
session_id('apilogon' . bin2hex(random_bytes(10)));

chdir($chartestApi); // the pages use ../includes/... relative includes

ob_start();
$chartestLevel = ob_get_level();
$chartestReport = static function () use ($chartestLevel, $chartestApi, $chartestMode, $chartestArgs): void {
	if ($chartestMode === 'kortbetaling') {
		// the payment file is named "<merchant>.<ordernumber>_ok.php"; read it and remove it again
		$suffix = '.' . (string)$chartestArgs[1] . '_ok.php';
		foreach ((array)scandir($chartestApi) as $name) {
			if (is_string($name) && substr($name, -strlen($suffix)) === $suffix) {
				$GLOBALS['chartestGenerated'] = (string)file_get_contents($chartestApi . '/' . $name);
				unlink($chartestApi . '/' . $name);
			}
		}
	}
	while (ob_get_level() > $chartestLevel) {
		ob_end_flush();
	}
	$output = (string)ob_get_clean();
	if (session_status() === PHP_SESSION_ACTIVE) {
		session_destroy(); // leaves no session file behind in the temp directory
	}
	fwrite(STDOUT, "\n" . json_encode(array(
		'returned' => $GLOBALS['chartestReturned'],
		'output' => $output,
		'warnings' => $GLOBALS['chartestWarnings'],
		'thrown' => $GLOBALS['chartestThrown'],
		'generated' => $GLOBALS['chartestGenerated'],
	), JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
};
// Registered from a shutdown function, so it runs after any the includes register.
register_shutdown_function(static function () use ($chartestReport): void {
	register_shutdown_function($chartestReport);
});

/**
 * Define one function from a page's source without running the page.
 *
 * @param string $file  The page in api/.
 * @param string $start The text the function starts with, e.g. "function logon(".
 * @param string|null $end The text after the function (the next function), or null for the rest of the file.
 */
function chartest_define(string $file, string $start, ?string $end): void {
	$source = (string)file_get_contents($file);
	$from = strpos($source, $start);
	$to = $end === null ? false : strpos($source, $end, (int)$from);
	if ($from === false || ($end !== null && $to === false)) {
		fwrite(STDERR, basename($file) . " no longer has $start\n");
		exit(2);
	}
	$code = $to === false ? substr($source, $from) : substr($source, $from, $to - $from);
	$code = (string)preg_replace('/\?>\s*$/', '', $code);
	// eval() code has the runner's __DIR__ and __FILE__; give it the page's own, as when the page runs it.
	$code = str_replace(array('__DIR__', '__FILE__'), array(var_export(dirname($file), true), var_export($file, true)), $code);
	eval($code);
}

try {
	if ($chartestMode === 'page') {
		include $chartestApi . '/kortbetaling.php';
	} else {
		include __DIR__ . '/../../../includes/connect.php';
		include __DIR__ . '/../../../includes/std_func.php';
		/**
		 * Set by includes/connect.php above.
		 * @var string $sqhost
		 * @var string $squser
		 * @var string $sqpass
		 * @var string $sqdb
		 */
		$chartestSid = session_id();
		if ($chartestMode === 'pbs_tilmelding') {
			chartest_define($chartestApi . '/pbs_tilmelding.php', 'function logon(', 'function tjek(');
			$GLOBALS['chartestReturned'] = logon($chartestSid, (string)$chartestArgs[0], (string)$chartestArgs[1], '', $sqhost, $squser, $sqpass, $sqdb);
		} else {
			include $chartestApi . '/bet_func.php';
			if ($chartestMode === 'bet_func') {
				$GLOBALS['chartestReturned'] = logon($chartestSid, (string)$chartestArgs[0], (string)$chartestArgs[1], '', $sqhost, $squser, $sqpass, $sqdb);
			} else {
				logon($chartestSid, $chartestAccount, '', '', $sqhost, $squser, $sqpass, $sqdb); // connects to the account's database
				chartest_define($chartestApi . '/kortbetaling.php', 'function kortbetaling(', null);
				kortbetaling((string)$chartestArgs[0], (string)$chartestArgs[1], 0, 100, '', '', 'Test', '', '', '', '', '', 'Test');
			}
		}
	}
} catch (\Throwable $e) {
	$GLOBALS['chartestThrown'] = get_class($e) . ': ' . $e->getMessage();
}
