<?php
// tests/characterization/support/run_budget_report_page.php
//
// Child-process runner for finans/budget.php and finans/rapport.php (SD-838):
// the budget page and the report Resultat/budget, whose buttons lead to each
// other. Both are legacy page scripts (session, includes/online.php, output,
// exit()), so they run here with the fabricated session TestDatabase seeded in
// the `online` table, and with $_GET/$_POST filled the way the browser sends them.
// Both pages write a CSV file in temp/<db>/, which this runner creates when missing.
// The page HTML goes to stdout, PHP's diagnostics to stderr.
//
// argv: 1 = session id (must match the seeded online row)
//       2 = tenant database name (for temp/<db>/)
//       3 = page: budget.php or rapport.php
//       4 = JSON object {"get": {...}, "post": {...}}
//
// History:
// 20261203 CL/MMR SD-838: created.
// 20261203 CL/MMR SD-838 Codex round 1: full error reporting to stderr instead of hiding warnings.

if ($argc < 5) {
    fwrite(STDERR, "usage: php run_budget_report_page.php <session_id> <tenant_db> <budget.php|rapport.php> <request json>\n");
    exit(2);
}
$sessionId = $argv[1];
$tenantDb = $argv[2];
$page = $argv[3];
$request = json_decode($argv[4], true);
if (!in_array($page, array('budget.php', 'rapport.php'), true) || !preg_match('/^[a-z0-9_]+$/', $tenantDb)) {
    fwrite(STDERR, "unknown page or tenant name\n");
    exit(2);
}
if (!is_array($request)) {
    fwrite(STDERR, "the request must be a JSON object\n");
    exit(2);
}

// Every warning, notice and deprecation is reported, but to stderr (the CLI log), not into the HTML on stdout:
// the test reads them there and fails on any from the pages this change touches.
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

$tempDir = dirname(__DIR__, 3) . '/temp/' . $tenantDb;
if (!is_dir($tempDir)) {
    mkdir($tempDir, 0700, true);
}

$_SERVER['REQUEST_URI'] = '/saldi/finans/' . $page;
$_SERVER['PHP_SELF'] = '/saldi/finans/' . $page;
$_SERVER['REQUEST_METHOD'] = isset($request['post']) && $request['post'] ? 'POST' : 'GET';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'sd838test';

$_GET = isset($request['get']) && is_array($request['get']) ? $request['get'] : array();
$_POST = isset($request['post']) && is_array($request['post']) ? $request['post'] : array();
$_REQUEST = array_merge($_GET, $_POST);

ini_set('session.save_path', sys_get_temp_dir());
session_id($sessionId); // the page's @session_start() picks this id up -> online row matches

chdir(dirname(__DIR__, 3) . '/finans'); // the pages use ../includes/... relative includes

include $page;
