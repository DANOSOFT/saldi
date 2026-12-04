<?php
// tests/characterization/support/run_kontoindstillinger_page.php
//
// Child-process runner for Kontoindstillinger
// (systemdata/diverse.php?sektion=kontoindstillinger), opened the way the browser opens it.
//
// The page starts a session and includes connect/online/std_func at top
// level, so it runs as a child process with a fabricated session that
// CharacterizationEnv seeded in `online`.
//
// argv: 1 = session id (must match the seeded online row)
//
// Prints one JSON line on stdout:
//   html     - the rendered page
//   warnings - PHP warnings/notices raised in the changed code (systemdata/sys_div_func.php,
//              includes/settings/integrations.php); the legacy includes' own noise is ignored
//
// History:
// 20261204 CL/MMR SST-1075 Created for KontoindstillingerPostingsCountTest.

if ($argc < 2) {
    fwrite(STDERR, "usage: php run_kontoindstillinger_page.php <session_id>\n");
    exit(2);
}
$chartestSessionId = $argv[1];

error_reporting(E_ALL);
$chartestWarnings = [];
set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline) use (&$chartestWarnings): bool {
    // @-suppressed calls (the page's @session_start()) arrive with error_reporting() masked.
    if ((error_reporting() & $errno) && (str_ends_with($errfile, '/systemdata/sys_div_func.php') || str_ends_with($errfile, '/includes/settings/integrations.php'))) {
        $chartestWarnings[] = basename($errfile) . " line $errline: $errstr";
    }
    return true; // keep the legacy includes' warnings off stdout
});

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/saldi/systemdata/diverse.php?sektion=kontoindstillinger';
$_SERVER['PHP_SELF'] = '/saldi/systemdata/diverse.php';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'chartest';
$_GET = ['sektion' => 'kontoindstillinger'];

ini_set('session.save_path', sys_get_temp_dir());
session_id($chartestSessionId);

chdir(dirname(__DIR__, 3) . '/systemdata'); // the page uses ../includes/... relative includes

register_shutdown_function(static function () use (&$chartestWarnings): void {
    $chartestOutput = (string)ob_get_clean();
    if (getenv('SALDI_CHAR_DEBUG')) {
        fwrite(STDERR, $chartestOutput . "\n");
    }
    fwrite(STDOUT, json_encode(['html' => $chartestOutput, 'warnings' => $chartestWarnings], JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
});

ob_start();
include 'diverse.php';
