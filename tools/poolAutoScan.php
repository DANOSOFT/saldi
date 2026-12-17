<?php
// ---- tools/poolAutoScan.php --- ver 5.1.1 --- 2026.11.30 ---
// LICENSE
//
// This program is free software. You can redistribute it and / or
// modify it under the terms of the GNU General Public License (GPL)
// which is published by The Free Software Foundation; either in version 2
// of this license or later version of your choice.
// However, respect the following:
//
// It is forbidden to use this program in competition with Saldi.DK ApS
// or other proprietor of the program without prior written agreement.
//
// The program is published with the hope that it will be beneficial,
// but WITHOUT ANY KIND OF CLAIM OR WARRANTY. See
// GNU General Public License for more details.
//
// Copyright (c) 2026-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20261130 CL/LH New. Reads the documents that came into every open company's pool by AI scan (includes/docsIncludes/poolAutoScan.php), with no page open.
//                Run by cron, e.g. every five minutes (crontab line: */5 * * * * php /var/www/html/saldi/tools/poolAutoScan.php).
//                For each company it brings pool_files in line with the pool folder (a bilag sent by mail gets its row) and reads up to 20 due documents.
//                A company whose documents a page's background run is reading is skipped (poolAutoScanLock()), and so is one not logged in to since the update (no scan columns yet).
//                Each company runs in its own process (this script with --db), so one company's error does not stop the others.
//                Options: --db=<database> one company only, --limit=<n> documents per company.
if (php_sapi_name() !== 'cli') {
	header('HTTP/1.1 403 Forbidden');
	print 'CLI only';
	exit;
}
// db_query.php's get_relative()/logging read these; a depth-3 URI keeps temp/ at the install root.
if (!isset($_SERVER['REQUEST_URI'])) $_SERVER['REQUEST_URI'] = '/install/tools/poolAutoScan.php';
if (!isset($_SERVER['REMOTE_ADDR'])) $_SERVER['REMOTE_ADDR'] = 'cli';

$poolScanOnlyDb = '';
$poolScanLimit = 20;
foreach (array_slice($argv ?? array(), 1) as $poolScanArg) {
	if (strpos($poolScanArg, '--db=') === 0) $poolScanOnlyDb = substr($poolScanArg, 5);
	if (strpos($poolScanArg, '--limit=') === 0) $poolScanLimit = max(1, (int)substr($poolScanArg, 8));
}

// The pool code reads the documents root relative to includes/, as the pages do
chdir(__DIR__ . '/../includes');
$header = 'nix';
$bg = 'nix';
$title = 'poolAutoScan';
$brugernavn = 'cron';
ob_start();
include(__DIR__ . '/../includes/connect.php');
include_once(__DIR__ . '/../includes/std_func.php');
ob_end_clean();
if (file_exists('../owncloud')) $docFolder = '../owncloud';
elseif (file_exists('../bilag')) $docFolder = '../bilag';
elseif (file_exists('../documents')) $docFolder = '../documents';
else $docFolder = '../bilag';

$poolScanCompanies = array();
$q = db_select("select id, db, lukket from regnskab order by id", __FILE__ . " linje " . __LINE__);
while ($r = db_fetch_array($q)) {
	$name = trim((string) $r['db']);
	if ($name === '' || $name === $sqdb || trim((string) $r['lukket']) !== '' || ($poolScanOnlyDb !== '' && $name !== $poolScanOnlyDb)) {
		continue;
	}
	// Only a company with a pool folder can have documents to read
	if (is_dir("$docFolder/$name/pulje")) {
		$poolScanCompanies[] = $name;
	}
}

// Without --db every company runs in its own process: the pool code caches what a company's tables have, and a failed
// query ends the process, so one company can neither mislead nor stop the next
if ($poolScanOnlyDb === '') {
	$poolScanExit = 0;
	foreach ($poolScanCompanies as $name) {
		$out = array();
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg("--db=$name") . ' ' . escapeshellarg("--limit=$poolScanLimit") . ' 2>&1', $out, $status);
		if ($status !== 0) {
			$poolScanExit = 1;
			fwrite(STDERR, "$name: " . implode(' ', $out) . "\n");
		} elseif ($out && !preg_match('/^1 companies, 0 documents read, 0 /', end($out))) {
			print "$name: " . end($out) . "\n";
		}
	}
	printf("%d companies checked\n", count($poolScanCompanies));
	exit($poolScanExit);
}

$poolScanTotals = array('companies' => 0, 'read' => 0, 'failed' => 0);
ob_start();
include_once(__DIR__ . '/../includes/docsIncludes/docPool.php');
include_once(__DIR__ . '/../includes/docsIncludes/poolAutoScan.php');
ob_end_clean();
foreach ($poolScanCompanies as $db) {
	$connection = db_connect($sqhost, $squser, $sqpass, $db);
	if ($connection && ($db_type === 'mysqli' || $db_type === 'mysql') && !mysqli_select_db($connection, $db)) {
		$connection = false;
	}
	if (!$connection) {
		fwrite(STDERR, "$db: no connection\n");
		continue;
	}
	// Before the company's first login after the update its rows would not be queued: it is left until the login has added the columns
	if (!poolAutoScanReady()) {
		continue;
	}
	$lock = poolAutoScanLock($db);
	if (!$lock) {
		continue;
	}
	try {
		ob_start();
		poolFolderSync($docFolder, $db);
		$counts = poolAutoScanRun("$docFolder/$db/pulje", array('limit' => $poolScanLimit, 'seconds' => 240));
		ob_end_clean();
		$poolScanTotals['companies']++;
		$poolScanTotals['read'] += $counts['read'];
		$poolScanTotals['failed'] += $counts['failed'];
	} catch (Throwable $e) {
		while (ob_get_level() > 0) ob_end_clean();
		fwrite(STDERR, "$db: " . $e->getMessage() . "\n");
	} finally {
		fclose($lock);
	}
}
printf("%d companies, %d documents read, %d could not be read\n", $poolScanTotals['companies'], $poolScanTotals['read'], $poolScanTotals['failed']);
exit(0);
