<?php
// tests/characterization/support/run_mylabel_page.php
//
// Child-process runner for «Mine labels», mysale/mylabel.php, as the customer's browser opens it from the Mit salg
// link: a GET with ?id=<hex of id|kontonr@db@host> and a session cookie. The page ends with exit() on several
// branches, so the result is printed from a shutdown function, and the session is removed again after that.
//
// argv: 1 = query string, e.g. "id=<hex>&condition=used"
//       2 = the session id, sent as the session cookie
//
// Prints one JSON line on stdout:
//   html        - what the page printed
//   diagnostics - every PHP warning, notice and deprecation the run raised, as "<type> <message> at <file>:<line>"
//                 (kept off the page output, so the test can tell new ones from the legacy page's own)
//
// History:
// 20261217 CL/MMR Created for MySaleFiveDigitAccountTest (SST-1020).

if ($argc < 3 || $argv[2] === '') {
    fwrite(STDERR, "usage: php run_mylabel_page.php <query string> <session id>\n");
    exit(2);
}
$chartestQuery = $argv[1];
$chartestSessionId = $argv[2];

error_reporting(E_ALL);
$chartestDiagnostics = [];
set_error_handler(static function (int $type, string $message, string $file = '', int $line = 0) use (&$chartestDiagnostics): bool {
    $chartestDiagnostics[] = $type . ' ' . $message . ' at ' . $file . ':' . $line;
    return true; // reported in the JSON instead of on the page output
});

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/saldi/mysale/mylabel.php?' . $chartestQuery;
$_SERVER['PHP_SELF'] = '/saldi/mysale/mylabel.php';
$_SERVER['SCRIPT_NAME'] = '/saldi/mysale/mylabel.php';
$_SERVER['SCRIPT_FILENAME'] = dirname(__DIR__, 3) . '/mysale/mylabel.php';
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['SERVER_NAME'] = 'localhost';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'chartest';
parse_str($chartestQuery, $_GET);
$_POST = [];
$_REQUEST = $_GET;
session_id($chartestSessionId); // the page's own session_start() opens this session
$_COOKIE[session_name()] = $chartestSessionId;

chdir(dirname(__DIR__, 3) . '/mysale'); // the page uses ../includes/... relative paths

ob_start();
$chartestLevel = ob_get_level();
$chartestReport = static function () use ($chartestLevel, $chartestSessionId, &$chartestDiagnostics): void {
    while (ob_get_level() > $chartestLevel) {
        ob_end_flush();
    }
    $html = (string) ob_get_clean();
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_id($chartestSessionId);
        session_start();
    }
    session_destroy(); // leave no session file behind
    fwrite(STDOUT, "\n" . json_encode(['html' => $html, 'diagnostics' => $chartestDiagnostics], JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
};
// Registered from a shutdown function, so it runs after any the page's includes register.
register_shutdown_function(static function () use ($chartestReport): void {
    register_shutdown_function($chartestReport);
});
include __DIR__ . '/../../../mysale/mylabel.php';
