<?php
// tests/characterization/support/run_crm_legacy_route.php
//
// Child-process runner for the old CRM entry scripts that only redirect to the CRM through
// includes/crmLegacyRoute.php (debitor/historikkort.php, debitor/debitor.php?valg=historik, ...).
// It writes the session's navigation history (temp/nav_<session>.json) as given, runs the script like a browser GET
// and, when the script has exited with its redirect, records the CRM visit the browser makes next (nav_push) and
// asks page_came_from() for the topbar's came-from chip on the CRM. The last stdout line is JSON:
// {"after": <history after the redirect>, "crm": <history after the CRM visit>, "back": <chip or false>}.
//
// argv: 1 = session id (must match the seeded online row)
//       2 = the page from the repository root, e.g. debitor/historikkort.php
//       3 = its query string, e.g. "id=7&returside=debitorkort.php%3Fid%3D7"
//       4 = the navigation history before the request, as a JSON list of request URIs
//       5 = the CRM address the redirect leads to, from the repository root, e.g. debitor/crm.php?tab=cust&drawer=7
//       6 = optional JSON object of request headers as $_SERVER keys, e.g. {"HTTP_X_REQUESTED_WITH":"XMLHttpRequest"};
//           they stay set for the CRM request too (a background request follows the redirect with the same headers)
// PHP warnings and notices go to stderr (display_errors=stderr), so the JSON stays the last stdout line.
//
// History:
// 20261217 CL/MMR Created for CrmLegacyRouteBackChipTest (SST-1151).
// 20261217 CL/MMR Codex round 1: request headers (fetch/XHR), warnings on stderr instead of a blanket handler, checked cleanup.

if ($argc < 6) {
    fwrite(STDERR, "usage: php run_crm_legacy_route.php <session_id> <page> <query> <history json> <crm address>\n");
    exit(2);
}
[, $chartestSessionId, $chartestPage, $chartestQuery, $chartestStack, $chartestCrm] = $argv;
$chartestHeaders = isset($argv[6]) ? (array) json_decode($argv[6], true) : [];
if (!preg_match('#^debitor/[a-z_]+\.php$#', $chartestPage)) {
    fwrite(STDERR, "unknown page $chartestPage\n");
    exit(2);
}

error_reporting(E_ALL);
ini_set('display_errors', 'stderr'); // the legacy page's warnings stay visible on stderr, off the JSON on stdout

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = "/saldi/$chartestPage" . ($chartestQuery === '' ? '' : '?' . $chartestQuery);
$_SERVER['PHP_SELF'] = "/saldi/$chartestPage";
$_SERVER['SCRIPT_NAME'] = "/saldi/$chartestPage";
$_SERVER['SCRIPT_FILENAME'] = dirname(__DIR__, 3) . "/$chartestPage";
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['SERVER_NAME'] = 'localhost';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'chartest';
foreach ($chartestHeaders as $chartestKey => $chartestValue) {
    if (preg_match('/^HTTP_[A-Z_]+$/', (string) $chartestKey)) {
        $_SERVER[(string) $chartestKey] = (string) $chartestValue;
    }
}
parse_str($chartestQuery, $_GET);
$_POST = [];
$_REQUEST = $_GET;

ini_set('session.save_path', sys_get_temp_dir());
session_id($chartestSessionId); // the page's @session_start() picks this id up -> online row matches

require_once __DIR__ . '/../../../includes/stdFunc/navStack.php';
if (!is_dir(dirname(_nav_file()))) {
    mkdir(dirname(_nav_file()), 0777, true);
}
_nav_write((array) json_decode($chartestStack, true));

register_shutdown_function(static function () use ($chartestCrm): void {
    $after = _nav_read();
    // The browser follows the redirect: the CRM page records itself and asks for its came-from chip.
    $_SERVER['REQUEST_URI'] = '/saldi/' . $chartestCrm;
    $_SERVER['SCRIPT_FILENAME'] = dirname(__DIR__, 3) . '/' . (string) parse_url($chartestCrm, PHP_URL_PATH);
    nav_push();
    require_once __DIR__ . '/../../../includes/stdFunc/pageChrome.php';
    $back = page_came_from(array(array('label' => 'Debitor'), array('label' => 'CRM')));
    echo "\n" . json_encode(array('after' => $after, 'crm' => _nav_read(), 'back' => $back)) . "\n";
    if (is_file(_nav_file())) {
        unlink(_nav_file());
    }
});

chdir(dirname(__DIR__, 3) . '/debitor'); // the pages use ../includes/... relative includes

include __DIR__ . '/../../../' . $chartestPage;
