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
//       5 = optional JSON list of files for uploadedfile[]: [{"name": "a.pdf", "tmp_name": "/path"}]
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

if ($argc < 5) {
	fwrite(STDERR, "usage: php run_sager_bilag_page.php <page> <query> <form fields> <session_id> [files json]\n");
	exit(2);
}
$chartestPage = $argv[1];
if (!in_array($chartestPage, array('bilag_sager.php', 'bilag_mappe.php', 'bilag_ansatmappe.php'), true)) {
	fwrite(STDERR, "unknown page: $chartestPage\n");
	exit(2);
}
$chartestQuery = $argv[2];
$chartestFields = $argv[3];
$chartestSessionId = $argv[4];
$chartestFiles = ($argc > 5 && $argv[5] !== '') ? json_decode($argv[5], true) : array();

// Stand-in programs: each writes its name and arguments to the log and exits 0.
$chartestBin = sys_get_temp_dir() . '/sst1076-bin-' . getmypid();
if (!is_dir($chartestBin) && !mkdir($chartestBin, 0700, true)) {
	fwrite(STDERR, "cannot create $chartestBin\n");
	exit(2);
}
$chartestLog = "$chartestBin/programs.log";
if (is_file($chartestLog) && !unlink($chartestLog)) {
	fwrite(STDERR, "cannot remove $chartestLog\n");
	exit(2);
}
foreach (array('mv', 'cp', 'rm', 'ncftp') as $chartestProgram) {
	$chartestScript = "#!/bin/sh\nprintf '%s %s\\n' '$chartestProgram' \"\$*\" >> '$chartestLog'\nexit 0\n";
	if (file_put_contents("$chartestBin/$chartestProgram", $chartestScript) !== strlen($chartestScript) || !chmod("$chartestBin/$chartestProgram", 0700)) {
		fwrite(STDERR, "cannot install the stand-in $chartestBin/$chartestProgram\n");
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
	array('/sager/' . $chartestPage, '/sager/sagerIncludes/bilagRequest.php'),
	$chartestWarnings,
	STDERR
));
if (getenv('SST1076_RUNNER_PROBE') === '1') {
	// For SagerBilagRequestTest: a diagnostic from a file that is not watched (this runner) must reach stderr.
	trigger_error('runner probe: a diagnostic outside the page and the request helper', E_USER_NOTICE);
}

$_SERVER['REQUEST_METHOD'] = ($chartestFields === '' && !$chartestFiles) ? 'GET' : 'POST';
$_SERVER['SCRIPT_NAME'] = '/saldi/sager/' . $chartestPage;
$_SERVER['PHP_SELF'] = '/saldi/sager/' . $chartestPage;
$_SERVER['REQUEST_URI'] = '/saldi/sager/' . $chartestPage . ($chartestQuery !== '' ? '?' . $chartestQuery : '');
$_SERVER['QUERY_STRING'] = $chartestQuery;
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'chartest';
parse_str($chartestQuery, $_GET);
parse_str($chartestFields, $_POST);
$_REQUEST = array_merge($_GET, $_POST);
if ($chartestFiles) {
	$_FILES['uploadedfile'] = array('name' => array(), 'type' => array(), 'tmp_name' => array(), 'error' => array(), 'size' => array());
	foreach ($chartestFiles as $chartestFile) {
		// Every field gets a default first, so a fixture without one raises nothing here (ifset() cannot be loaded yet).
		list('name' => $chartestName, 'tmp_name' => $chartestTmp) = array_replace(array('name' => '', 'tmp_name' => ''), is_array($chartestFile) ? $chartestFile : array());
		$_FILES['uploadedfile']['name'][] = (string) $chartestName;
		$_FILES['uploadedfile']['type'][] = 'application/pdf';
		$_FILES['uploadedfile']['tmp_name'][] = (string) $chartestTmp;
		$_FILES['uploadedfile']['error'][] = 0;
		$_FILES['uploadedfile']['size'][] = is_file((string) $chartestTmp) ? (int) filesize((string) $chartestTmp) : 0;
	}
}

ini_set('session.save_path', sys_get_temp_dir());
session_id($chartestSessionId);

chdir(dirname(__DIR__, 3) . '/sager'); // the pages use ../includes/... relative includes

// The pages may exit (a refusal), so the result is printed on shutdown.
register_shutdown_function(static function () use (&$chartestWarnings, $chartestLog, $chartestBin): void {
	$chartestOutput = '';
	while (ob_get_level() > 0) {
		$chartestOutput = (string) ob_get_clean() . $chartestOutput;
	}
	if (getenv('SALDI_CHAR_DEBUG')) {
		fwrite(STDERR, $chartestOutput . "\n");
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
	fwrite(STDOUT, json_encode(array(
		'status' => $chartestStatus ? (int) $chartestStatus : 200,
		'html' => $chartestOutput,
		'programs' => $chartestPrograms,
		'warnings' => $chartestWarnings,
		'fatal' => $chartestFatal,
	), JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
	if (!$chartestCleanup) {
		fwrite(STDERR, "cannot remove the stand-in folder $chartestBin\n");
		exit(3);
	}
});

ob_start();
include dirname(__DIR__, 3) . '/sager/' . $chartestPage; // the page's own ../includes/ paths rely on the chdir() above
