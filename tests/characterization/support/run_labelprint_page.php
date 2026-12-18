<?php
// tests/characterization/support/run_labelprint_page.php
//
// Child-process runner for lager/labelprint.php, the label print page the item card links to
// (lager/varekort.php: ?id=<item>&stregkode=<item number>&src=...). The page includes connect/online/std_func at top
// level, writes the label to ../temp/<db>/label<n>html and prints it, so it cannot be included in the PHPUnit
// process. This runner fills $_GET the way the browser does and includes the page with a session that
// CharacterizationEnv has seeded in the `online` table.
//
// argv: 1 = session id (must match the seeded online row)
//       2 = query string, e.g. "id=12&stregkode=kbsil10000&src=local.png&labelName=Test&single=1"
//
// Prints one JSON line on stdout:
//   html        - what the page printed
//   diagnostics - every PHP warning, notice and deprecation the run raised, as "<type> <message> at <file>:<line>"
//
// History:
// 20261217 CL/MMR Created for LabelprintCustomerNumberTest (SST-1020, Codex round 2).

if ($argc < 3 || $argv[1] === '') {
    fwrite(STDERR, "usage: php run_labelprint_page.php <session id> <query string>\n");
    exit(2);
}
$chartestSessionId = $argv[1];
$chartestQuery = $argv[2];

error_reporting(E_ALL);
$chartestDiagnostics = [];
set_error_handler(static function (int $type, string $message, string $file = '', int $line = 0) use (&$chartestDiagnostics): bool {
    $chartestDiagnostics[] = $type . ' ' . $message . ' at ' . $file . ':' . $line;
    return true; // reported in the JSON instead of on the page output
});

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/saldi/lager/labelprint.php?' . $chartestQuery;
$_SERVER['PHP_SELF'] = '/saldi/lager/labelprint.php';
$_SERVER['SCRIPT_NAME'] = '/saldi/lager/labelprint.php';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'chartest';
parse_str($chartestQuery, $_GET);
$_POST = [];
$_REQUEST = $_GET;
session_id($chartestSessionId); // the page's own session_start() opens this session

chdir(dirname(__DIR__, 3) . '/lager'); // the page uses ../includes/... and ../temp/... relative paths

ob_start();
$chartestLevel = ob_get_level();
$chartestReport = static function () use ($chartestLevel, &$chartestDiagnostics): void {
    while (ob_get_level() > $chartestLevel) {
        ob_end_flush();
    }
    $html = (string) ob_get_clean();
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy(); // leave no session file behind
    }
    fwrite(STDOUT, "\n" . json_encode(['html' => $html, 'diagnostics' => $chartestDiagnostics], JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
};
// Registered from a shutdown function, so it runs after any the page's includes register.
register_shutdown_function(static function () use ($chartestReport): void {
    register_shutdown_function($chartestReport);
});
include __DIR__ . '/../../../lager/labelprint.php';
