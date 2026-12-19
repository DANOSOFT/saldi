<?php
// tests/characterization/support/run_notat_page.php
//
// Child-process runner for sager/notat.php, the Stillads Dagbog page.
//
// notat.php is a legacy page script: it starts a session, includes
// connect/online/std_func at top level and prints as it goes, so it cannot be
// included inside the PHPUnit process. This runner fills $_GET from the query
// string, and $_POST from the post string when there is one, and includes the
// page with the fabricated session CharacterizationEnv seeded in the `online`
// table. The page's HTML goes to stdout.
//
// argv: 1 = session id (must match the seeded online row)
//       2 = query string, e.g. "funktion=find_person&id=12&sag_id=3"
//       3 = post string (optional)
//
// Every PHP diagnostic the page raises is collected (E_ALL) and printed on the last stderr line as
// `CHARTEST_DIAGNOSTICS <json list of "message at file:line">`, so a test can fail on the ones that
// concern its own lines while the legacy page's other notices stay out of the way.
//
// History:
// 20261218 CL/MMR SST-1186 Created for DagbogFindPersonTest.

if ($argc < 3) {
    fwrite(STDERR, "usage: php run_notat_page.php <session_id> <query string> [post string]\n");
    exit(2);
}
$sessionId = $argv[1];
$post = $argv[3] ?? null;

error_reporting(E_ALL);
$chartestDiagnostics = array();
set_error_handler(static function ($no, $message, $file, $line) use (&$chartestDiagnostics) {
    $chartestDiagnostics[] = "$message at " . basename($file) . ":$line";
    return true; // collected, not printed: the legacy page is warning-noisy
});
register_shutdown_function(static function () use (&$chartestDiagnostics) {
    $last = error_get_last();
    if ($last !== null && in_array($last['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR), true)) {
        $chartestDiagnostics[] = $last['message'] . ' at ' . basename($last['file']) . ':' . $last['line'];
    }
    fwrite(STDERR, "\nCHARTEST_DIAGNOSTICS " . json_encode($chartestDiagnostics) . "\n");
});

$_SERVER['REQUEST_METHOD'] = $post === null ? 'GET' : 'POST';
$_SERVER['REQUEST_URI'] = '/saldi/sager/notat.php' . ($argv[2] === '' ? '' : '?' . $argv[2]);
$_SERVER['PHP_SELF'] = '/saldi/sager/notat.php';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'chartest';

parse_str($argv[2], $_GET);
$_POST = array();
if ($post !== null) {
    parse_str($post, $_POST);
}
$_REQUEST = array_merge($_GET, $_POST);

ini_set('session.save_path', sys_get_temp_dir());
session_id($sessionId); // the page's @session_start() picks this id up -> online row matches

chdir(dirname(__DIR__, 3) . '/sager'); // the page includes ../includes/... relative paths

include __DIR__ . '/../../../sager/notat.php';
