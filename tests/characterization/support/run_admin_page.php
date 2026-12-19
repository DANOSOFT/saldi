<?php
// tests/characterization/support/run_admin_page.php
//
// Child-process runner for two admin panel pages, admin/aaben_regnskab.php
// (open a ledger from Vis regnskaber) and admin/restore.php (Indlæs
// sikkerhedskopi). Same contract as run_chart_of_accounts_page.php: the pages
// start a session and include connect/online at top level, so they run as a
// child process with a session the test seeded in the master database's
// `online` table. The query string and the body are parsed with parse_str(),
// the way PHP builds $_GET and $_POST, so "db[]=x" gives an array. A refusal
// ends the page with exit(), so the result is printed from a shutdown function.
//
// argv: 1 = page, aaben_regnskab.php or restore.php
//       2 = query string, e.g. "db_id=-3"
//       3 = form-urlencoded body to POST, or "" for a GET
//       4 = session id (must match the seeded online row)
//
// Prints one JSON line on stdout: status, html and warnings (every PHP warning,
// notice and deprecation the request raised, as "path:line: message").
//
// History:
// 20261218 CL/MMR Created for AdminRestoreLinkTest (SST-1061).

if ($argc < 5) {
    fwrite(STDERR, "usage: php run_admin_page.php <aaben_regnskab.php|restore.php> <query string> <body or \"\"> <session_id>\n");
    exit(2);
}
$chartestPage = $argv[1];
$chartestQuery = $argv[2];
$chartestBody = $argv[3];
$chartestSessionId = $argv[4];
if (!in_array($chartestPage, ['aaben_regnskab.php', 'restore.php'], true)) {
    fwrite(STDERR, "page must be aaben_regnskab.php or restore.php\n");
    exit(2);
}

error_reporting(E_ALL);
$chartestRoot = dirname(__DIR__, 3) . '/';
$chartestWarnings = [];
set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline) use (&$chartestWarnings, $chartestRoot): bool {
    // @-suppressed calls arrive with error_reporting() masked.
    if (error_reporting() & $errno) {
        $file = str_starts_with($errfile, $chartestRoot) ? substr($errfile, strlen($chartestRoot)) : $errfile;
        $chartestWarnings[] = "$file:$errline: $errstr";
    }
    return true; // reported in the JSON line, not in the page's HTML
});

$_SERVER['REQUEST_METHOD'] = $chartestBody === '' ? 'GET' : 'POST';
$_SERVER['REQUEST_URI'] = '/saldi/admin/' . $chartestPage . '?' . $chartestQuery;
$_SERVER['PHP_SELF'] = '/saldi/admin/' . $chartestPage;
$_SERVER['SCRIPT_NAME'] = '/saldi/admin/' . $chartestPage;
$_SERVER['SCRIPT_FILENAME'] = dirname(__DIR__, 3) . '/admin/' . $chartestPage;
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['SERVER_NAME'] = 'localhost';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'chartest';
parse_str($chartestQuery, $_GET);
$_POST = [];
if ($chartestBody !== '') {
    parse_str($chartestBody, $_POST);
}
$_REQUEST = $_GET + $_POST;

ini_set('session.save_path', sys_get_temp_dir());
session_id($chartestSessionId);

chdir(dirname(__DIR__, 3) . '/admin'); // the pages use ../includes/... relative includes

ob_start();
$chartestLevel = ob_get_level();
$chartestReport = static function () use ($chartestLevel, &$chartestWarnings): void {
    // The page's own buffer is still open when it simply ends; closing it runs its output handler.
    while (ob_get_level() > $chartestLevel) {
        ob_end_flush();
    }
    $html = (string) ob_get_clean();
    if (getenv('SALDI_CHAR_DEBUG')) {
        fwrite(STDERR, $html . "\n" . implode("\n", $chartestWarnings) . "\n");
    }
    fwrite(STDOUT, "\n" . json_encode(['status' => http_response_code() ?: 200, 'html' => $html, 'warnings' => $chartestWarnings], JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
};
// Registered from a shutdown function, so it runs after the ones the page registers (includes/errorReport.php).
register_shutdown_function(static function () use ($chartestReport): void {
    register_shutdown_function($chartestReport);
});
include __DIR__ . '/../../../admin/' . $chartestPage;
