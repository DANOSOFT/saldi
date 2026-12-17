<?php
// tests/characterization/support/run_kassespor_page.php
//
// Child-process runner for Debitor > Debitorrapporter > Kassespor (debitor/kassespor.php).
//
// The page is a legacy page script: it starts a session, includes connect/online/std_func at top
// level and prints as it goes, so it cannot be included inside the PHPUnit process. This runner fills
// $_GET from the query string the way the browser's GET does, sets the page's saldi_kassespor cookie
// when one is given, and includes the page with the fabricated session CharacterizationEnv seeded in
// the `online` table. The page's HTML goes to stdout.
//
// argv: 1 = session id (must match the seeded online row)
//       2 = query string, e.g. "nysort=fakturadate&sort=fakturadate"
//       3 = the saldi_kassespor cookie value, or '-' for no cookie
//
// History:
// 20261218 CL/MMR SST-1149 Created for KassesporSortLayoutTest.

if ($argc < 4) {
    fwrite(STDERR, "usage: php run_kassespor_page.php <session_id> <query string> <cookie|->\n");
    exit(2);
}
$chartestSessionId = $argv[1];
$chartestQuery = $argv[2];
$chartestCookie = $argv[3];
$chartestPage = 'debitor/kassespor.php';

error_reporting(E_ALL);
// Diagnostics go to stderr, one line each ("chartest-diagnostic: <message> in <file>:<line>"), so they stay out of the
// page's HTML but the test still sees them; a fatal error does not come here (it ends the child with exit 255).
set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline): bool {
    fwrite(STDERR, "chartest-diagnostic: $errstr in " . basename($errfile) . ":$errline\n");
    return true;
});

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = "/saldi/$chartestPage" . ($chartestQuery === '' ? '' : '?' . $chartestQuery);
$_SERVER['PHP_SELF'] = "/saldi/$chartestPage";
$_SERVER['SCRIPT_NAME'] = "/saldi/$chartestPage";
$_SERVER['SCRIPT_FILENAME'] = dirname(__DIR__, 3) . "/$chartestPage";
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['SERVER_NAME'] = 'localhost';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'chartest';
parse_str($chartestQuery, $_GET);
$_POST = [];
$_REQUEST = $_GET;
$_COOKIE = ($chartestCookie === '-') ? [] : ['saldi_kassespor' => $chartestCookie];

ini_set('session.save_path', sys_get_temp_dir());
session_id($chartestSessionId); // the page's @session_start() picks this id up -> online row matches

chdir(dirname(__DIR__, 3) . '/debitor'); // the page uses ../includes/... relative includes

include __DIR__ . '/../../../' . $chartestPage;
