<?php
// tests/characterization/finans/support/run_pbsm602import_page.php
//
// Child-process runner for finans/pbsm602import.php (Betalingsservice/PBS import to the cash journal). The page is a
// session-driven page script (session_start + includes/online.php, exit() in vis_data()), so it runs in its own PHP
// process with the session seeded by CharacterizationEnv::bootstrapTenant(). The test puts its made-up PBS files in
// temp/<test db>/m602/ first, the folder the page reads after an upload.
//
// argv: 1 = session id (must match the seeded online row)
//       2 = action: 'vis' (the «Vis» button, shows the file) or 'flyt' (the «Flyt» button, moves payments)
//       3 = kladde_id
//       4 = modkonto (offset account)
//       5 = first voucher number (bilag)
//
// Prints the page's HTML, with PHP errors and warnings shown inline, so the test can assert on both.
//
// History:
// 20261215 CL/MMR SST-1147: created.

if ($argc < 6) {
    fwrite(STDERR, "usage: php run_pbsm602import_page.php <session_id> <vis|flyt> <kladde_id> <modkonto> <bilag>\n");
    exit(2);
}
[, $sessionId, $action, $kladdeId, $modkonto, $bilag] = $argv;
if ($action !== 'vis' && $action !== 'flyt') {
    fwrite(STDERR, "action must be vis or flyt\n");
    exit(2);
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

$_SERVER['REQUEST_URI'] = '/saldi/finans/pbsm602import.php';
$_SERVER['PHP_SELF'] = '/saldi/finans/pbsm602import.php';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'pbsm602test';
$_SERVER['REQUEST_METHOD'] = 'POST';

$_POST = array(
    'kladde_id' => (string)(int)$kladdeId,
    'modkonto'  => (string)(int)$modkonto,
    'bilag'     => (string)(int)$bilag,
    'fileName'  => '',
    'submit'    => $action === 'flyt' ? 'Flyt' : '',
    'show'      => $action === 'vis' ? 'Vis' : '',
);

ini_set('session.save_path', sys_get_temp_dir());
session_id($sessionId); // the page's own @session_start() picks this id up -> online row matches

chdir(dirname(__DIR__, 4) . '/finans'); // the page uses ../includes/... and ../temp/... relative paths

include __DIR__ . '/../../../../finans/pbsm602import.php';
