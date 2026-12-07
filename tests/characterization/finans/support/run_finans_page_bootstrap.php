<?php
// tests/characterization/finans/support/run_finans_page_bootstrap.php
//
// Child-process runner for the start of an ordinary page in finans/ (SD-706): session, connect.php and online.php,
// without $skipPageInit, as every page runs them before its own work. Used to check what a normal page does after
// a CSV download in the same session.
//
// argv: 1 = session id (must match the seeded online row)
//
// Prints the page head online.php writes and, last, a line REGNAAR=<the fiscal year the page uses>.
//
// History:
// 20261203 CL/MMR SD-706 Created (CodeRabbit on PR #1268).

if ($argc < 2) {
	fwrite(STDERR, "usage: php run_finans_page_bootstrap.php <session_id>\n");
	exit(2);
}

$_SERVER['REQUEST_URI'] = '/saldi/finans/sd706page.php';
$_SERVER['SCRIPT_NAME'] = '/saldi/finans/sd706page.php';
$_SERVER['PHP_SELF'] = $_SERVER['SCRIPT_NAME'];
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'sd706test';
$_SERVER['REQUEST_METHOD'] = 'GET';
ini_set('display_errors', 'stderr');
ini_set('session.save_path', sys_get_temp_dir());
session_id($argv[1]);

chdir(dirname(__DIR__, 4) . '/finans'); // a page in finans/, like the cash journal

session_start();
$s_id = session_id();
$title = 'Kassekladde';
$modulnr = 2;
$css = '../css/standard.css';

include dirname(__DIR__, 4) . '/includes/connect.php';
include dirname(__DIR__, 4) . '/includes/online.php';

echo "\nREGNAAR=" . $regnaar . "\n";
