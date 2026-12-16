<?php
// tests/characterization/support/run_csv2ordre_import.php
//
// Child-process runner for the order import (debitor/csv2ordre.php, Debitor » Ordrer » Importér ordrer).
//
// The page starts a session and includes connect/online/std_func at top level, and the import ends in exit, so it runs
// as a child process with the session CharacterizationEnv seeded. The page's POST branch takes the file through
// move_uploaded_file(), which only accepts a real HTTP upload, so the runner opens the page as a GET (which draws the
// upload form and defines the page's functions) and then calls overfoer_data() with the file, the Debitorgruppe chosen
// in the form and the session's fiscal year, the way the POST branch does after the upload.
//
// A failed statement throws (db_throw_errors) instead of alerting and mailing, and is reported as one
// CHARTEST_DB_ERROR line, so the test sees it and no error mail is sent.
//
// argv: 1 = CSV file path
//       2 = session id (must match the seeded online row)
//       3 = Debitorgruppe chosen in the form (used for customers the file creates)
//
// Prints the page's HTML, then CHARTEST_PAGE_DONE; PHP warnings go to stderr. The test asserts on the database.
//
// History:
// 20261216 CL/MMR Created for SST-1118 (an order import for a debitor whose group has no VAT stopped with a database error).
if ($argc < 4) {
	fwrite(STDERR, "usage: php run_csv2ordre_import.php <csv> <session_id> <gruppe>\n");
	exit(2);
}
$chartestCsv = $argv[1];
error_reporting(E_ALL);
ini_set('display_errors', 'stderr');
ini_set('log_errors', '0');
$_SERVER['REQUEST_URI'] = '/saldi/debitor/csv2ordre.php';
$_SERVER['PHP_SELF'] = '/saldi/debitor/csv2ordre.php';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'chartest';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = array();
$_POST = array();
$GLOBALS['db_throw_errors'] = true;
ini_set('session.save_path', sys_get_temp_dir());
session_id($argv[2]);
register_shutdown_function(function () {
	while (ob_get_level()) {
		ob_end_flush();
	}
	fwrite(STDOUT, "\nCHARTEST_PAGE_DONE\n");
});
chdir(dirname(__DIR__, 3) . '/debitor'); // the page uses ../includes/... relative includes
include __DIR__ . '/../../../debitor/csv2ordre.php';

$gruppe = $argv[3];
try {
	overfoer_data($chartestCsv, $regnaar);
} catch (RuntimeException $e) {
	fwrite(STDOUT, "\nCHARTEST_DB_ERROR " . $e->getMessage() . "\n");
}
