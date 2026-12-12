<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- finans/tempDownload.php --- ver 5.1.1 --- 2026-12-11 ---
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
// 20261209 CL/ASR Created: hands a finance export (a report's csv file, the SAF-T file) to a logged-in user of the company it belongs to.
//                 The exports lay in temp/<db>/ under fixed names and were fetched by their own address, which needs no login.
//                 The company comes from the session, never from the request, and only the names the module writes are served.
// 20261210 CL/ASR The file goes to a user who may open one of the pages that write it, judged as online.php judges those pages, in either enforcement mode.
//                 online.php only refused the right in 'deny', and Kontokort opened on its own (finans.regnskab) could not fetch its CSV there.
//                 What the includes print (online.php's button style) is kept in a buffer of this page and thrown away, also where the server buffers nothing.
// 20261210 CL/ASR A user's export is handed out only to the login whose secret its name carries (finans_export_token() of this request's session id).
//                 The names were guessable from the company, the report and a small user id, and a server that does not read .htaccess served them to anyone.
// 20261210 CL/ASR (review) The secret is the login's own random one for the company and the user (finans_export_login_token()), not one of the session id, which the browser's next login kept.
//                 A CSV's charset follows the installation's encoding ($db_encode): a LATIN9 company's file is ISO-8859-15.
// 20261211 CL/ASR Merge with master (SD-706): the download sets $skipPageInit, so online.php writes no user settings row, navigation entry or opening balances for a file.
//
// Request: f=<kind>_<user id>_<secret>.csv  or  f=financial/<SAF-T file>.xml
// Build the address with finans_export_url() / finans_export_saft_url() (includes/stdFunc/finansExport.php), not by hand.

ob_start(); // online.php prints a style block even without a header: an answer must carry nothing but the file or the reason
@session_start();
$s_id = session_id();

$header = 'nix';
$bg = 'nix';
$title = 'tempDownload';
// A file, not a page: online.php writes no user settings row, navigation entry or opening balances for it (SD-706)
$skipPageInit = true;
include_once(__DIR__ . '/../includes/stdFunc/finansExport.php');
$requested = is_string($_GET['f'] ?? null) ? $_GET['f'] : '';
// online.php asks for the login only; the right to the pages that write the file is judged below, in either enforcement mode
$permission_key = 'any';

// online.php ends the request with its "session expired" box when there is no login
include(__DIR__ . '/../includes/connect.php');
include(__DIR__ . '/../includes/online.php');

/**
 * Injected by ../includes/connect.php and ../includes/online.php, included above:
 * @var string      $db
 * @var string      $sqdb
 * @var string      $db_encode   UTF8, or LATIN9: the charset a CSV export is written in follows it
 * @var int         $db_id       set when the company is open; online.php then loaded includes/permissions.php
 * @var int         $bruger_id
 * @var string|null $rettigheder the user's rights string, which online.php's own module gate reads
 */
$export = finans_export_request($requested, (string) ($db_encode ?? 'UTF8'));

/** Throws away what the includes printed, so an answer carries nothing else. */
function tempDownloadDiscard() {
	while (ob_get_level()) {
		ob_end_clean();
	}
}

/**
 * Ends the request with a plain-text error status.
 *
 * @param int    $status HTTP status code.
 * @param string $text   Short reason.
 * @return never
 */
function tempDownloadFail($status, $text) {
	tempDownloadDiscard();
	http_response_code($status);
	header('Content-Type: text/plain; charset=utf-8');
	header('X-Content-Type-Options: nosniff');
	echo $text;
	exit;
}

if (!$db || $db == $sqdb || empty($db_id) || !preg_match('/^[A-Za-z0-9_]+$/', $db)) {
	tempDownloadFail(403, 'No company open');
}
// A user's export is that user's, of this login: the links on the pages always point to one's own file, whose name ends in
// the secret of the login that wrote it (includes/stdFunc/finansExport.php). A login that has written no export has none.
$loginToken = finans_export_login_token(false);
if ($export === null || ($export['user'] !== null && ($export['user'] !== (int) $bruger_id || $loginToken === ''
	|| !hash_equals($loginToken, (string) $export['token'])))) {
	tempDownloadFail(404, 'Not found');
}
// The right to fetch a file is the right to open a page that writes it (includes/stdFunc/finansExport.php).
$keys = implode('|', array_unique(array_column($export['pages'], 1)));
$script = isset($_SERVER['SCRIPT_NAME']) ? (string) $_SERVER['SCRIPT_NAME'] : '';
$access = finans_export_access($export['pages'], (string) ($rettigheder ?? ''), perm_enforcement_mode() === 'deny', function ($key) {
	return perm_can($key, 'read');
});
if ($access === 'refused') {
	include_once(__DIR__ . '/../includes/std_func.php'); // findtekst() for the refusal's text, as online.php's own gate does
	tempDownloadDiscard();
	perm_refuse($keys . ' (read)', $script);
}
if ($access === 'logged') {
	perm_log_once('permission.would_deny', $keys . ' (read) ' . $script);
}
$dir = realpath(__DIR__ . '/../temp/' . $db);
$file = $dir === false ? false : realpath($dir . '/' . $export['file']);
if ($file === false || strpos($file, $dir . DIRECTORY_SEPARATOR) !== 0 || !is_file($file)) {
	tempDownloadFail(404, 'Not found');
}

tempDownloadDiscard();
header('Content-Type: ' . $export['type']);
header('Content-Length: ' . filesize($file));
header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9 ._-]/', '_', $export['name']) . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($file);
exit;
