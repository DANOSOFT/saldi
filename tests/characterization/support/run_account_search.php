<?php
// tests/characterization/support/run_account_search.php
//
// Child-process runner for the account lookup endpoint
// (finans/kassekladde_includes/accountSearch.php), called with the query string
// accountAutocomplete.js sends.
//
// The endpoint starts a session and includes connect/online/std_func at top
// level, and exits after printing its JSON, so it runs as a child process with
// a fabricated session that CharacterizationEnv seeded in `online`. The query
// string is parsed with parse_str(), the same way PHP builds $_GET.
//
// argv: 1 = query string, e.g. "search=ew&type=kreditor&count=1&page=1"
//       2 = session id (must match the seeded online row)
//
// Prints one JSON line on stdout:
//   response - the endpoint's JSON answer, decoded (null when it printed something else)
//   output   - what the endpoint printed, when it was not JSON
//   warnings - PHP warnings/notices raised in accountSearch.php itself
//   included - every other warning/notice on the request, as "<path>:<line>: <message>" with the
//              path relative to the repository, so a caller can compare them with a baseline.
//              None is dropped: stdout carries the JSON, so they are reported in it.
//
// History:
// 20261203 CL/MMR SD-890 Created for AccountSearchPrefixTest.
//                 Reports the includes' warnings too (Codex round 2).

if ($argc < 3) {
    fwrite(STDERR, "usage: php run_account_search.php <query string> <session_id>\n");
    exit(2);
}
$chartestQuery = $argv[1];
$chartestSessionId = $argv[2];

error_reporting(E_ALL);
$chartestWarnings = [];
$chartestIncluded = [];
$chartestRoot = dirname(__DIR__, 3) . '/';
set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline) use (&$chartestWarnings, &$chartestIncluded, $chartestRoot): bool {
    // @-suppressed calls (the endpoint's @session_start()) arrive with error_reporting() masked.
    if (!(error_reporting() & $errno)) {
        return true;
    }
    if (str_ends_with($errfile, '/kassekladde_includes/accountSearch.php')) {
        $chartestWarnings[] = "line $errline: $errstr";
    } else {
        $chartestPath = str_starts_with($errfile, $chartestRoot) ? substr($errfile, strlen($chartestRoot)) : $errfile;
        $chartestIncluded[] = "$chartestPath:$errline: $errstr";
    }
    return true; // off stdout, which carries the JSON; they are reported in it instead
});

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/saldi/finans/kassekladde_includes/accountSearch.php?' . $chartestQuery;
$_SERVER['PHP_SELF'] = '/saldi/finans/kassekladde_includes/accountSearch.php';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'chartest';
parse_str($chartestQuery, $_GET);

ini_set('session.save_path', sys_get_temp_dir());
session_id($chartestSessionId);

// The endpoint prints its answer and exits, so the result is printed on shutdown.
register_shutdown_function(static function () use (&$chartestWarnings, &$chartestIncluded): void {
    $chartestOutput = '';
    while (ob_get_level() > 0) {
        $chartestOutput = (string)ob_get_clean() . $chartestOutput;
    }
    if (getenv('SALDI_CHAR_DEBUG')) {
        fwrite(STDERR, $chartestOutput . "\n");
    }
    $chartestResponse = json_decode($chartestOutput, true);
    fwrite(STDOUT, json_encode([
        'response' => is_array($chartestResponse) ? $chartestResponse : null,
        'output' => is_array($chartestResponse) ? '' : $chartestOutput,
        'warnings' => $chartestWarnings,
        'included' => $chartestIncluded,
    ]) . "\n");
});

ob_start();
// The endpoint changes to finans/ itself before its ../includes/ relative includes.
include dirname(__DIR__, 3) . '/finans/kassekladde_includes/accountSearch.php';
