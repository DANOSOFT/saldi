<?php
// tests/characterization/support/run_kreditor_bogfor_page.php
//
// Child-process runner for posting a purchase invoice (kreditor/bogfor.php), the page kreditor/ordre.php
// sends a received purchase order to. It sets batch_kob.pris on the purchase line's lots to the invoice price.
//
// Like run_modtag_page.php, the page starts a session and includes connect/online/std_func at top level,
// so it runs as a child process with the session CharacterizationEnv seeded in `online`.
// The order needs a levdate inside the fiscal year and a fakturanr, as on the order form.
//
// argv: 1 = ordre_id (art='KO')
//       2 = session id (must match the seeded online row)
//
// Prints CHARTEST_PAGE_DONE on stdout; the test asserts on database state.
// Error reporting is inherited, and PHP warnings and notices go to stderr, apart from the page output and the marker.
//
// History:
// 20261202 CL/MMR SST-1033 Created.
// 20261210 CL/MMR SST-1033 The page is included through __DIR__ (guardrail include-paths); the chdir stays for the page's own relative includes.

if ($argc < 3) {
    fwrite(STDERR, "usage: php run_kreditor_bogfor_page.php <ordre_id> <session_id>\n");
    exit(2);
}
$ordreId = (int)$argv[1];
$sessionId = $argv[2];

ini_set('display_errors', 'stderr');

$_SERVER['REQUEST_URI'] = '/saldi/kreditor/bogfor.php';
$_SERVER['PHP_SELF'] = '/saldi/kreditor/bogfor.php';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'chartest';
$_GET['id'] = (string)$ordreId;

ini_set('session.save_path', sys_get_temp_dir());
session_id($sessionId);

chdir(dirname(__DIR__, 3) . '/kreditor'); // the page uses ../includes/... relative includes

ob_start();
include __DIR__ . '/../../../kreditor/bogfor.php';
$pageOutput = ob_get_clean();
if (getenv('SALDI_CHAR_DEBUG')) {
    fwrite(STDERR, $pageOutput . "\n");
}

fwrite(STDOUT, "CHARTEST_PAGE_DONE\n");
