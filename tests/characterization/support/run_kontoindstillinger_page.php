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
//   warnings - PHP warnings/notices raised in the code this check depends on (systemdata/sys_div_func.php,
//              includes/settings/integrations.php, systemdata/settingsRegistry.php and
//              includes/settings/SettingsService.php for the hosted check)
//
// Every other unsuppressed diagnostic (the legacy includes' known noise) is written to stderr, so it stays
// visible without failing the test and without breaking the JSON line on stdout.
//
// History:
// 20261204 CL/MMR SST-1075 Created for KontoindstillingerPostingsCountTest.
//                 Codex round 1: the hosted check's files are asserted too, other diagnostics go to stderr.

if ($argc < 2) {
    fwrite(STDERR, "usage: php run_kontoindstillinger_page.php <session_id>\n");
    exit(2);
}
$chartestSessionId = $argv[1];

error_reporting(E_ALL);
$chartestWarnings = [];
$chartestWatched = [
    '/systemdata/sys_div_func.php',
    '/includes/settings/integrations.php',
    '/systemdata/settingsRegistry.php',
    '/includes/settings/SettingsService.php',
];
set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline) use (&$chartestWarnings, $chartestWatched): bool {
    // @-suppressed calls (the page's @session_start()) arrive with error_reporting() masked.
    if (!(error_reporting() & $errno)) {
        return true;
    }
    foreach ($chartestWatched as $chartestFile) {
        if (str_ends_with($errfile, $chartestFile)) {
            $chartestWarnings[] = basename($errfile) . " line $errline: $errstr";
            return true;
        }
    }
    fwrite(STDERR, "PHP diagnostic (not asserted) $errfile:$errline: $errstr\n");
    return true; // keep stdout for the JSON line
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
