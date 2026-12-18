<?php
// tests/characterization/support/run_sager_bilag_page.php
//
// Child-process runner for the voucher pages under Sager (sager/bilag_sager.php,
// sager/bilag_mappe.php, sager/bilag_ansatmappe.php), requested the way the browser requests them.
//
// The pages start a session and include connect/online/std_func at top level, so they run as a child
// process with the session CharacterizationEnv seeded in `online`. The query string and form fields are
// parsed with parse_str(), the same way PHP builds $_GET and $_POST.
//
// External programs: the runner puts a folder first on PATH (and in $exec_path, the folder the pages take
// ncftp from) whose mv, cp, rm and ncftp only write their arguments to a log and change nothing. The log
// is reported as "programs", so a test can check that a request starts no program.
//
// argv: 1 = page file name in sager/ (one of the three above)
//       2 = query string for $_GET, e.g. "kilde=sager&ny=ja&kilde_id=12"
//       3 = form fields for $_POST as a query string; empty for a GET request
//       4 = session id (must match the seeded online row)
//       5 = optional JSON list of files for uploadedfile[]: [{"name": "a.pdf", "tmp_name": "/path"}]; a name that is not
//           valid UTF-8 (JSON cannot carry it) is sent as "name_base64" instead of "name"
//
// Uploads: move_uploaded_file() refuses every file in the CLI, because PHP did not receive it as an upload. When at
// least one listed file exists, the runner therefore starts PHP's built-in server (php -S) with itself as the router
// and posts the query, the fields and the files as multipart/form-data, the way a browser does. The router part runs
// the page exactly as below (same stand-ins, same JSON line, which is then the response body); the CLI part prints
// that line and the server's stderr, and exits 255 when the page ended in a fatal error. A list without an existing
// file (no file chosen, or a file PHP never received) runs in the CLI as before.
//
// Prints one JSON line on stdout:
//   status   - the HTTP status the page set (200 when it set none)
//   html     - the page's output
//   programs - one entry per program started: "<program> <arguments>"
//   warnings - PHP diagnostics raised in the page file and in sager/sagerIncludes/bilagRequest.php, as
//              "<file name> line <n>: <message>"; every other one is written to stderr
//   fatal    - the message of a fatal error that ended the page, '' when there was none
//
// History:
// 20261207 CL/MMR SST-1076 Created for SagerBilagRequestTest.
// 20261208 CL/MMR SST-1076 The page is included by its full path; set-up and clean-up errors end the run instead of being hidden.
//                 Diagnostics from bilagRequest.php are recorded too (sagerBilagWarnings.php); others go to stderr.
//                 SST1076_RUNNER_PROBE=1 raises one notice from the runner itself, so a test can see that stderr is kept.
//                 The file fixtures and error_get_last() get defaults for every field before they are read.
//                 A stand-in that cannot be written or made executable ends the run (exit 2).
// 20261211 CL/MMR SST-1076 Uploads with real files go through php -S, since move_uploaded_file() works only there.
//                 SST-1134 deletes a row whose file was not stored, and diagnostics in sagerIncludes/bilagUpload.php are recorded too.
//                 The readiness probe's empty connection is not reported as server stderr.
// 20261218 CL/MMR SST-1076 Review: a file name may come as name_base64, so a test can post a name with an invalid UTF-8 byte.

$chartestServer = (PHP_SAPI === 'cli-server');
$chartestErr = $chartestServer ? fopen('php://stderr', 'w') : STDERR; // STDERR/STDOUT exist only in the CLI
$chartestOut = $chartestServer ? fopen('php://output', 'w') : STDOUT;
if ($chartestServer) {
	// The router part: the request the CLI part below sent. Page and session come from the environment.
	$chartestPage = (string) getenv('SST1076_RUNNER_PAGE');
	$chartestSessionId = (string) getenv('SST1076_RUNNER_SESSION');
	$chartestQuery = (string) ($_SERVER['QUERY_STRING'] ?? '');
	$chartestFields = null; // $_POST and $_FILES are PHP's own
	$chartestFiles = array();
} else {
	if ($argc < 5) {
		fwrite(STDERR, "usage: php run_sager_bilag_page.php <page> <query> <form fields> <session_id> [files json]\n");
		exit(2);
	}
	$chartestPage = $argv[1];
	$chartestQuery = $argv[2];
	$chartestFields = $argv[3];
	$chartestSessionId = $argv[4];
	$chartestFiles = ($argc > 5 && $argv[5] !== '') ? json_decode($argv[5], true) : array();
	if (!is_array($chartestFiles)) $chartestFiles = array();
}
if (!in_array($chartestPage, array('bilag_sager.php', 'bilag_mappe.php', 'bilag_ansatmappe.php'), true)) {
	fwrite($chartestErr, "unknown page: $chartestPage\n");
	exit(2);
}

if (!$chartestServer) {
	$chartestUpload = false;
	foreach ($chartestFiles as $chartestFile) {
		$chartestTmp = is_array($chartestFile) ? (string) ($chartestFile['tmp_name'] ?? '') : '';
		if ($chartestTmp !== '' && is_file($chartestTmp)) $chartestUpload = true;
	}
	if ($chartestUpload) {
		exit(chartestPostUpload($chartestPage, $chartestQuery, (string) $chartestFields, $chartestSessionId, $chartestFiles));
	}
}

/**
 * The name of a file in the files list: "name_base64" decoded when it is there (a name JSON cannot carry), else "name".
 *
 * @param mixed $file One entry of the files list.
 * @return string The name, '' when the entry has none.
 */
function chartestFileName($file): string {
	if (!is_array($file)) return '';
	if (isset($file['name_base64'])) return (string) base64_decode((string) $file['name_base64'], true);
	return (string) ($file['name'] ?? '');
}

/**
 * Posts the request as multipart/form-data to php -S running this file as router, prints the router's JSON line on
 * stdout and the server's stderr (without its access log) on stderr.
 *
 * @param list<mixed> $files [{"name": ..., "tmp_name": ...}]; a file without an existing tmp_name is sent empty.
 * @return int 0, 255 when the page ended in a fatal error, 2 when the server or the request failed.
 */
function chartestPostUpload(string $page, string $query, string $fields, string $sessionId, array $files): int {
	$probe = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
	if (!$probe) {
		fwrite(STDERR, "no free port: $errstr\n");
		return 2;
	}
	$port = (int) substr(strrchr((string) stream_socket_get_name($probe, false), ':'), 1);
	fclose($probe);
	$env = getenv();
	$env['SST1076_RUNNER_PAGE'] = $page;
	$env['SST1076_RUNNER_SESSION'] = $sessionId;
	$errFile = tmpfile();
	$server = proc_open(array(PHP_BINARY, '-S', "127.0.0.1:$port", __FILE__), array(0 => array('pipe', 'r'), 1 => $errFile, 2 => $errFile), $pipes, __DIR__, $env);
	if (!is_resource($server)) {
		fwrite(STDERR, "cannot start php -S\n");
		return 2;
	}
	fclose($pipes[0]);
	$ready = false;
	for ($i = 0; $i < 100 && !$ready; $i++) {
		$socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
		if ($socket) {
			fclose($socket);
			$ready = true;
		} else {
			usleep(50000);
		}
	}
	$boundary = 'sst1076' . bin2hex(random_bytes(8));
	$body = '';
	foreach (array_filter(explode('&', $fields), 'strlen') as $pair) {
		list($key, $value) = array_pad(explode('=', $pair, 2), 2, '');
		$body .= "--$boundary\r\nContent-Disposition: form-data; name=\"" . urldecode($key) . "\"\r\n\r\n" . urldecode($value) . "\r\n";
	}
	foreach ($files as $file) {
		$name = chartestFileName($file);
		$tmp = is_array($file) ? (string) ($file['tmp_name'] ?? '') : '';
		$content = ($tmp !== '' && is_file($tmp)) ? (string) file_get_contents($tmp) : '';
		$body .= "--$boundary\r\nContent-Disposition: form-data; name=\"uploadedfile[]\"; filename=\"" . str_replace('"', '%22', $name) . "\"\r\n"
			. "Content-Type: application/pdf\r\n\r\n$content\r\n";
	}
	$body .= "--$boundary--\r\n";
	$response = $ready ? @file_get_contents("http://127.0.0.1:$port/saldi/sager/$page" . ($query !== '' ? "?$query" : ''), false, stream_context_create(array('http' => array(
		'method' => 'POST',
		'header' => "Content-Type: multipart/form-data; boundary=$boundary\r\nConnection: close\r\n",
		'content' => $body,
		'ignore_errors' => true,
		'follow_location' => 0,
		'timeout' => 120,
	)))) : false;
	proc_terminate($server);
	proc_close($server);
	rewind($errFile);
	foreach (explode("\n", (string) stream_get_contents($errFile)) as $line) {
		// the server's own lines: start-up, one access line per connection, and the readiness probe's empty connection
		if ($line === '' || preg_match('/^\[[^\]]+\] (PHP [\d.]+ Development Server|127\.0\.0\.1:\d+ (Accepted|Closing|Closed without sending a request|\[\d+\]:))/', $line)) continue;
		fwrite(STDERR, preg_replace('/^\[[^\]]+\] /', '', $line) . "\n");
	}
	fclose($errFile);
	$out = is_string($response) ? json_decode(trim($response), true) : null;
	if (!is_array($out)) {
		fwrite(STDERR, "php -S gave no JSON line: " . var_export($response, true) . "\n");
		return 2;
	}
	fwrite(STDOUT, trim((string) $response) . "\n");
	return ((string) ($out['fatal'] ?? '') !== '') ? 255 : 0;
}

$chartestBin = sys_get_temp_dir() . '/sst1076-bin-' . getmypid();
if (!is_dir($chartestBin) && !mkdir($chartestBin, 0700, true)) {
	fwrite($chartestErr, "cannot create $chartestBin\n");
	exit(2);
}
$chartestLog = "$chartestBin/programs.log";
if (is_file($chartestLog) && !unlink($chartestLog)) {
	fwrite($chartestErr, "cannot remove $chartestLog\n");
	exit(2);
}
foreach (array('mv', 'cp', 'rm', 'ncftp') as $chartestProgram) {
	$chartestScript = "#!/bin/sh\nprintf '%s %s\\n' '$chartestProgram' \"\$*\" >> '$chartestLog'\nexit 0\n";
	if (file_put_contents("$chartestBin/$chartestProgram", $chartestScript) !== strlen($chartestScript) || !chmod("$chartestBin/$chartestProgram", 0700)) {
		fwrite($chartestErr, "cannot install the stand-in $chartestBin/$chartestProgram\n");
		foreach (glob("$chartestBin/*") ?: array() as $chartestEntry) {
			unlink($chartestEntry);
		}
		rmdir($chartestBin);
		exit(2);
	}
}
putenv('PATH=' . $chartestBin . ':' . (getenv('PATH') ?: '/usr/bin:/bin'));
$exec_path = $chartestBin;

error_reporting(E_ALL);
$chartestWarnings = array();
require_once __DIR__ . '/sagerBilagWarnings.php';
// The page's and the request helper's diagnostics are recorded in the JSON; every other one goes to stderr.
set_error_handler(sagerBilagWarningHandler(
	array('/sager/' . $chartestPage, '/sager/sagerIncludes/bilagRequest.php', '/sager/sagerIncludes/bilagUpload.php'),
	$chartestWarnings,
	$chartestErr
));
if (getenv('SST1076_RUNNER_PROBE') === '1') {
	// For SagerBilagRequestTest: a diagnostic from a file that is not watched (this runner) must reach stderr.
	trigger_error('runner probe: a diagnostic outside the page and the request helper', E_USER_NOTICE);
}

if (!$chartestServer) $_SERVER['REQUEST_METHOD'] = ($chartestFields === '' && !$chartestFiles) ? 'GET' : 'POST';
$_SERVER['SCRIPT_NAME'] = '/saldi/sager/' . $chartestPage;
$_SERVER['PHP_SELF'] = '/saldi/sager/' . $chartestPage;
$_SERVER['REQUEST_URI'] = '/saldi/sager/' . $chartestPage . ($chartestQuery !== '' ? '?' . $chartestQuery : '');
$_SERVER['QUERY_STRING'] = $chartestQuery;
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'chartest';
if (!$chartestServer) { // under php -S PHP has built $_GET, $_POST and $_FILES from the request itself
	parse_str($chartestQuery, $_GET);
	parse_str($chartestFields, $_POST);
	$_REQUEST = array_merge($_GET, $_POST);
	if ($chartestFiles) {
		$_FILES['uploadedfile'] = array('name' => array(), 'type' => array(), 'tmp_name' => array(), 'error' => array(), 'size' => array());
		foreach ($chartestFiles as $chartestFile) {
			// Every field gets a default first, so a fixture without one raises nothing here (ifset() cannot be loaded yet).
			list('tmp_name' => $chartestTmp) = array_replace(array('tmp_name' => ''), is_array($chartestFile) ? $chartestFile : array());
			$_FILES['uploadedfile']['name'][] = chartestFileName($chartestFile);
			$_FILES['uploadedfile']['type'][] = 'application/pdf';
			$_FILES['uploadedfile']['tmp_name'][] = (string) $chartestTmp;
			$_FILES['uploadedfile']['error'][] = 0;
			$_FILES['uploadedfile']['size'][] = is_file((string) $chartestTmp) ? (int) filesize((string) $chartestTmp) : 0;
		}
	}
}

ini_set('session.save_path', sys_get_temp_dir());
session_id($chartestSessionId);

chdir(dirname(__DIR__, 3) . '/sager'); // the pages use ../includes/... relative includes

// The pages may exit (a refusal), so the result is printed on shutdown.
register_shutdown_function(static function () use (&$chartestWarnings, $chartestLog, $chartestBin, $chartestErr, $chartestOut): void {
	$chartestOutput = '';
	while (ob_get_level() > 0) {
		$chartestOutput = (string) ob_get_clean() . $chartestOutput;
	}
	if (getenv('SALDI_CHAR_DEBUG')) {
		fwrite($chartestErr, $chartestOutput . "\n");
	}
	$chartestPrograms = is_file($chartestLog) ? array_values(array_filter(explode("\n", (string) file_get_contents($chartestLog)))) : array();
	$chartestCleanup = true;
	foreach (glob("$chartestBin/*") ?: array() as $chartestEntry) {
		$chartestCleanup = unlink($chartestEntry) && $chartestCleanup;
	}
	$chartestCleanup = rmdir($chartestBin) && $chartestCleanup;
	$chartestStatus = http_response_code();
	$chartestLastError = error_get_last();
	list('type' => $chartestErrorType, 'message' => $chartestErrorMessage) = array_replace(array('type' => 0, 'message' => ''), is_array($chartestLastError) ? $chartestLastError : array());
	$chartestFatal = in_array($chartestErrorType, array(E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR), true) ? (string) $chartestErrorMessage : '';
	fwrite($chartestOut, json_encode(array(
		'status' => $chartestStatus ? (int) $chartestStatus : 200,
		'html' => $chartestOutput,
		'programs' => $chartestPrograms,
		'warnings' => $chartestWarnings,
		'fatal' => $chartestFatal,
	), JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
	if (!$chartestCleanup) {
		fwrite($chartestErr, "cannot remove the stand-in folder $chartestBin\n");
		exit(3);
	}
});

ob_start();
include dirname(__DIR__, 3) . '/sager/' . $chartestPage; // the page's own ../includes/ paths rely on the chdir() above
