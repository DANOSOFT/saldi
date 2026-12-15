<?php
// tests/characterization/systemdata/support/run_regnskabskort_page.php
//
// Child-process runner for systemdata/regnskabskort.php (a legacy page script: it includes connect/online at top level,
// prints and cannot be included in the PHPUnit process). It posts «Gem/opdatér» on the fiscal-year card with the
// fields of a JSON file.
//
// argv: 1 = session id (seeded online row), 2 = JSON file with the $_POST array
// stdout: the page output, then CHARTEST_PAGE_DONE when the page did not exit first.
//
// History:
// 20261130 CL/LH Created for FiscalYearCardPrimoTransferTest.

if ($argc < 3) {
    fwrite(STDERR, "usage: php run_regnskabskort_page.php <session_id> <post.json>\n");
    exit(2);
}
$post = json_decode((string)file_get_contents($argv[2]), true);
if (!is_array($post)) {
    fwrite(STDERR, "post.json must hold an object\n");
    exit(2);
}

error_reporting(E_ERROR | E_PARSE); // the legacy page is warning-noisy; keep child output usable

$_SERVER['REQUEST_URI'] = '/saldi/systemdata/regnskabskort.php';
$_SERVER['PHP_SELF'] = '/saldi/systemdata/regnskabskort.php';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'chartest';
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = $post;

ini_set('session.save_path', sys_get_temp_dir());
session_id($argv[1]);

chdir(dirname(__DIR__, 4) . '/systemdata'); // the page uses ../includes/... relative includes

ob_start();
include __DIR__ . '/../../../../systemdata/regnskabskort.php';
fwrite(STDOUT, (string)ob_get_clean());
fwrite(STDOUT, "\nCHARTEST_PAGE_DONE\n");
