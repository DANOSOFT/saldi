<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- finans/kassekladde_includes/journalCsvExport.php --- ver 5.1.1 --- 2026-12-03 ---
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
// Copyright (c) 2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20261203 CL/MMR SD-706 Created: downloads a cash journal as CSV, every saved line of an open or posted journal.
//                 Read-only, also in includes/online.php ($skipPageInit: no user settings row, navigation entry or opening balances).
//                 Opened from the CSV link in the journal's header row (journalCsvExportCell()).
//                 No file for another regnskab than the link's (thisDb, 409), an unknown journal (404) or a file not written whole (500).

/**
 * Injected by ../../includes/connect.php and ../../includes/online.php, included below:
 * @var string $db
 * @var string $db_encode
 * @var string $db_type
 * @var int    $bruger_id
 * @var int    $regnaar
 * @var int    $sprog_id
 * @var string $baseCurrency
 */

// Request: kladde_id=<kladdeliste id>  thisDb=<the regnskab the journal page showed>

ob_start();

session_start();
$s_id = session_id();
$title = "Kassekladde";
$modulnr = 2;
$css = "../css/standard.css"; // not printed ($header), but online.php reads it
$bg = "nix";
$header = "nix";
// A file, not a page: online.php writes no user settings row, navigation entry or opening balances for it
$skipPageInit = true;

// online.php and the database update it may run (tjek4opdat.php, opdat_*.php) include "../includes/..." from the
// working directory, so the page runs from finans/ like the cash journal itself (as openAccountCard.php does)
chdir(dirname(__DIR__));

include(__DIR__ . '/../../includes/connect.php');
include(__DIR__ . '/../../includes/online.php');
include_once(__DIR__ . '/../../includes/std_func.php');
require_once __DIR__ . '/journalCsv.php';

if ((string)ifset($_GET, 'thisDb', '') !== (string)$db) {
	// A tab opened before the user switched to another regnskab must not get that regnskab's journal with the same
	// number (online.php refuses a form's thisDb the same way)
	$status = 409;
} else {
	$export = journalCsvExport((int)ifset($_GET, 'kladde_id', 0), $bruger_id, $regnaar, $sprog_id, $baseCurrency, $db_encode, $db_type);
	$status = ($export === null) ? 404 : (($export === false) ? 500 : 200);
}

while (ob_get_level() > 0) {
	ob_end_clean();
}
if ($status != 200) {
	http_response_code($status);
	exit;
}
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $export['filename'] . '"');
header('Cache-Control: no-store');
echo $export['content'];
exit;
