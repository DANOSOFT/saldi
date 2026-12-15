<?php
// tests/characterization/support/run_kassekladde_print_page.php
//
// Child-process runner that renders finans/kassekladde.php the way a browser GET does.
//
// The page is a legacy page script: it starts a session, includes connect/online/std_func at top level and
// may exit(). It cannot be included inside the PHPUnit process. This runner fabricates the session (seeded in
// the `online` table by the test database helper), sets $_GET and includes the page. The page's HTML goes to
// stdout as it is printed.
//
// argv: 1 = kladde_id (kladdeliste.id, fixture created by the test)
//       2 = session id (must match the seeded online row)
//       3 = optional extra query string, e.g. "udskriv=1"
//
// History:
// 20261130 CL/LH Created for the cash journal print checks.
// 20261208 CL/LH Release merge into live: renamed from run_kassekladde_page.php, whose name #1199 uses for its runner (query string, HTML file).

if ($argc < 3) {
    fwrite(STDERR, "usage: php run_kassekladde_print_page.php <kladde_id> <session_id> [query]\n");
    exit(2);
}
$kladdeId = (int)$argv[1];
$sessionId = $argv[2];
$query = $argv[3] ?? '';

error_reporting(E_ERROR | E_PARSE); // the legacy page is warning-noisy; keep child output usable

$_GET['kladde_id'] = (string)$kladdeId;
parse_str($query, $extra);
foreach ($extra as $key => $value) {
    $_GET[$key] = $value;
}
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['QUERY_STRING'] = http_build_query($_GET);
$_SERVER['REQUEST_URI'] = '/saldi/finans/kassekladde.php?' . $_SERVER['QUERY_STRING'];
$_SERVER['PHP_SELF'] = '/saldi/finans/kassekladde.php';
$_SERVER['SCRIPT_NAME'] = '/saldi/finans/kassekladde.php';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'chartest';

ini_set('session.save_path', sys_get_temp_dir());
session_id($sessionId); // the page's @session_start() picks this id up -> online row matches

chdir(dirname(__DIR__, 3) . '/finans'); // the page uses ../includes/... relative includes

include __DIR__ . '/../../../finans/kassekladde.php';
