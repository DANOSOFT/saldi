<?php
// tests/characterization/finans/support/run_journal_csv_export.php
//
// Child-process runner for finans/kassekladde_includes/journalCsvExport.php (SD-706). The page starts a session,
// includes connect.php and online.php and exits, so it runs in its own process, as a browser request would.
//
// argv: 1 = session id (must match the seeded online row)
//       2 = kladde_id
//       3 = thisDb, the regnskab the link was made for (the journal page puts its own in the link)
//
// Prints what the page sends: the CSV file, or nothing for a journal that does not exist.
//
// History:
// 20261203 CL/MMR SD-706 Created.
// 20261203 CL/MMR SD-706 The link's regnskab (thisDb) as the third argument (CodeRabbit on PR #1268).

if ($argc < 4) {
	fwrite(STDERR, "usage: php run_journal_csv_export.php <session_id> <kladde_id> <thisDb>\n");
	exit(2);
}
$sessionId = $argv[1];
$kladdeId = $argv[2];
$thisDb = $argv[3];

$_SERVER['REQUEST_URI'] = '/saldi/finans/kassekladde_includes/journalCsvExport.php?kladde_id=' . rawurlencode($kladdeId) . '&thisDb=' . rawurlencode($thisDb);
$_SERVER['SCRIPT_NAME'] = '/saldi/finans/kassekladde_includes/journalCsvExport.php';
$_SERVER['PHP_SELF'] = $_SERVER['SCRIPT_NAME'];
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'sd706test';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET['kladde_id'] = $kladdeId;
$_GET['thisDb'] = $thisDb;

ini_set('session.save_path', sys_get_temp_dir());
session_id($sessionId); // the page's own session_start() picks this id up, so the online row matches

// PHP's own warnings (a failed include in the bootstrap, say) go to stderr, where the test can see them; the page
// buffers and drops its output before the file
ini_set('display_errors', 'stderr');

$pageDir = dirname(__DIR__, 4) . '/finans/kassekladde_includes';
chdir($pageDir); // the page's directory, as under a web server; the page itself moves to finans/ for online.php

include $pageDir . '/journalCsvExport.php';
