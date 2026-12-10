<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/poolFolderSync.php --- ver 5.1.1 --- 2026-11-30 ---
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
// but WITHOUT ANY KIND OF CLAIM OR WARRANTY.
// See GNU General Public License for more details.
// http://www.saldi.dk/dok/GNU_GPL_v2.html
//
// Copyright (c) 2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20261003 CL/SZ SD-718 Created: the pool folder sync, called by the pool page in the background once the page is shown, so the page never waits on the folder.
//                Runs docPool.php's poolFolderSync() (full sync at most every 10 minutes, otherwise only when the folder's mtime changed).
//                Answers {"changed": true} when documents were added or removed, and the page then fetches the list again.
// 20261003 CL/SZ SD-722 After the answer is sent, e-mails the "Rapportér fejl i aflæsning" reports that are due (a failed send is retried here).
// 20261021 CL/SZ SD-722 (CodeRabbit) ignore_user_abort() before the answer is sent, so a closed connection can't stop the delivery,
//                and set_time_limit(300) for the sends.
// 20261118 CL/MMR SST-930 The answer also lists the documents the sync gave a row ("added"), so the page can read a bilag that came by mail.
// 20261130 CL/LH After the answer, the documents that are due are read by AI scan on the server (poolAutoScan.php), however they came into the pool.
//                The kassekladde calls this too, so a bilag that came by mail is read without anyone opening the pool.
//                The pool page says arrivalRead=1 when it reads its new arrivals itself; those are then left to it.
//                wait=1 (Bilagsmatch) reads up to five documents before the answer and also answers how many are still unread ("unread").
//                manual=1 ("Aflæs nu" in Bilagsmatch) reads every unread document, as "Opdatér alle", ten per call.
//                Nothing is read automatically in a browser with "AI scan" switched off.
//                Only one background reading runs per company at a time (poolAutoScanLock()); wait=1 also answers how many documents are being read now ("reading").
//                On MySQL/MariaDB the company's database is selected after connecting, as online.php does.
//                After "Aflæs nu" the background reading runs too, so a document its 20 seconds were too short for is read with the service's full time.

ob_start(); // nothing from the includes may end up in the JSON answer

@session_start();
$s_id = session_id();
$header = 'nix';
$bg = 'nix';
$title = 'poolFolderSync';

include_once(__DIR__ . "/connect.php");
include_once(__DIR__ . "/std_func.php");

// The company comes from the session's online row, as in _docPoolData.php
$r = db_fetch_array(db_select("select db, regnskabsaar from online where session_id = '" . db_escape_string($s_id) . "' order by logtime desc limit 1", __FILE__ . " line " . __LINE__));
$db = $r['db'] ?? '';
$regnaar = (int)($r['regnskabsaar'] ?? 0);
// The folder can be slow (owncloud); the session isn't written below, so the user's other requests don't wait for it
session_write_close();

if (!$db) {
	while (ob_get_level()) ob_end_clean();
	http_response_code(403);
	header('Content-Type: application/json');
	print json_encode(array('error' => 'not authenticated'));
	exit;
}
$connection = db_connect($sqhost, $squser, $sqpass, $db, __FILE__ . " line " . __LINE__);
// MySQL/MariaDB: db_connect() connects to the server; the company's database is selected here, as online.php does
if (!$connection || !db_select_database($connection, $db)) {
	while (ob_get_level()) ob_end_clean();
	http_response_code(503);
	header('Content-Type: application/json');
	print json_encode(array('error' => 'no database'));
	exit;
}

// The same documents root as includes/documents.php
if (file_exists('../owncloud')) $docFolder = '../owncloud';
elseif (file_exists('../bilag')) $docFolder = '../bilag';
elseif (file_exists('../documents')) $docFolder = '../documents';
else $docFolder = '../bilag';

include_once(__DIR__ . "/docsIncludes/docPool.php");
$changed = poolFolderSync($docFolder, $db);

include_once(__DIR__ . "/docsIncludes/poolAutoScan.php");
$scanWait = ($_POST['wait'] ?? '') === '1';
$scanManual = ($_POST['manual'] ?? '') === '1';
$scanAllowed = $scanManual || poolAutoScanAllowed();
$puljePath = "$docFolder/$db/pulje";
$added = poolFolderSyncAdded();
// The pool page reads the arrivals it is told about itself (SST-930); the server leaves those to it
$scanSkip = (($_POST['arrivalRead'] ?? '') === '1' && poolAutoScanAllowed()) ? $added : array();
$answer = array('changed' => $changed, 'added' => $added);
if ($scanWait) {
	if ($scanAllowed) {
		set_time_limit(120);
		$scanned = poolAutoScanRun($puljePath, array('limit' => $scanManual ? 10 : 5, 'seconds' => 20, 'manual' => $scanManual, 'skip' => $scanSkip, 'year' => $regnaar));
		$answer['read'] = $scanned['read'];
		$answer['failed'] = $scanned['failed'];
		if ($scanned['read'] > 0) $answer['changed'] = true;
	}
	$answer['unread'] = poolAutoScanUnreadCount();
	// Documents another request is reading now: Bilagsmatch asks again until they are done
	$reading = poolAutoScanReady() ? db_fetch_array(db_select("SELECT COUNT(*) AS n FROM pool_files WHERE scan_lease >= CURRENT_TIMESTAMP", __FILE__ . " line " . __LINE__)) : null;
	$answer['reading'] = $reading ? (int)$reading['n'] : 0;
}

while (ob_get_level()) ob_end_clean();
// SD-722: from here on a browser that closes the connection doesn't end the script, or the report delivery below never ran
// (mod_php has no fastcgi_finish_request(), and the flush is where PHP notices the closed connection)
ignore_user_abort(true);
$answer = json_encode($answer);
header('Content-Type: application/json');
header('Cache-Control: no-cache, no-store, must-revalidate');
// The page has its answer before any mail is sent: the length tells the browser the answer is complete.
// Not with PHP's own compression on, where the length sent would not be the length of the body.
if (!ini_get('zlib.output_compression')) {
	header('Content-Length: ' . strlen($answer));
	header('Connection: close');
}
print $answer;
flush();
if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();

// SD-722: reports to support that are due, e.g. after the mail server was down
// Up to three SMTP sends (PHPMailer waits 10 s per step) get their own time, still well inside the 600 s claim on a report
set_time_limit(300);
try {
	include_once(__DIR__ . "/docsIncludes/poolCapture.php");
	ob_start();
	poolCaptureReportDeliver(3);
	ob_end_clean();
} catch (Throwable $e) {
	error_log("poolFolderSync report delivery failed: " . $e->getMessage());
}

// The documents that are due are read now, so Bilagsmatch has their amount and date. After "Aflæs nu" this also reads
// a document its 20 seconds were too short for, with the service's full time (poolAutoScanRun() queues it).
// One such run per company at a time, however many pages call this; the others leave it to that one.
$scanLock = $scanAllowed ? poolAutoScanLock($db) : null;
if ($scanLock) {
	set_time_limit(300);
	ob_start();
	try {
		poolAutoScanRun($puljePath, array('limit' => 20, 'seconds' => 240, 'skip' => $scanSkip, 'year' => $regnaar));
	} catch (Throwable $e) {
		error_log("poolFolderSync automatic scan failed: " . $e->getMessage());
	}
	ob_end_clean();
	fclose($scanLock);
}
?>
