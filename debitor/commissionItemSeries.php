<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- debitor/commissionItemSeries.php --- ver 5.1.1 --- 2026-12-14 ---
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
// 20261116 CL/MMR SD-831 Created. The debitor card posts here after it is drawn; the next block of kommission items is created for the highest stored customer number (includes/commissionItemSeries.php) and the answer is JSON.
//                 Only customers already saved count, nothing from the request is used. Needs a logged-in user with debitor rights (online.php, module 6, as the card).
// 20261130 CL/MMR SD-831 Review (PR #1139): the card's CSRF token is required, and the roles gate checks write access to debitors where includes/permissions.php exists.
//                 The answer is ok: false when the lock was not taken or an insert failed.
// 20261201 CL/MMR SD-831 Review round 22: everything printed before the answer (e.g. a warning from the roles gate) is kept out of the JSON, and the session is started without @.
// 20261201 CL/MMR SD-831 Review round 22: when the request ends before the endpoint answers (e.g. live's online.php refuses a user without debitor rights with an HTML box), the answer is still JSON.
// 20261201 CL/MMR SD-831 Review round 23: the shutdown handler leaves a refusal the roles gate has already sent (perm_refuse() empties the buffers and answers itself) as the only answer.
// 20261214 CL/MMR SD-831 Review round 33: the session is closed after the CSRF and permission checks, so another request from the same browser does not wait for the series run.

/**
 * Injected by ../includes/connect.php, included below:
 * @var string $sqdb
 *
 * Injected by ../includes/online.php, included below:
 * @var string $db
 * @var string $brugernavn
 */

ob_start(); // online.php, the roles gate or a warning may print; only the JSON from commissionItemSeriesAnswer() is sent
register_shutdown_function('commissionItemSeriesAnswerOnShutdown');

if (session_status() === PHP_SESSION_NONE) {
	session_start();
}
$s_id = session_id();
$title = "commissionItemSeries";
$modulnr = 6;
$bg = "nix";
$header = "nix";
$webservice = true;

include(__DIR__ . "/../includes/connect.php");
include(__DIR__ . "/../includes/online.php");
include(__DIR__ . "/../includes/std_func.php");
include_once(__DIR__ . "/../includes/commissionItemSeries.php");

/**
 * Send the JSON answer and end the request. Whatever was printed before (online.php, a warning) is thrown away, so the
 * body is only the JSON; warnings still go to the PHP log.
 *
 * @param int                  $status HTTP status code.
 * @param array<string, mixed> $answer The JSON object.
 * @return never
 */
function commissionItemSeriesAnswer($status, $answer) {
	$GLOBALS['commissionItemSeriesAnswered'] = true;
	while (ob_get_level() > 0) {
		ob_end_clean();
	}
	header('Content-Type: application/json; charset=utf-8');
	header('Cache-Control: no-store');
	http_response_code($status);
	print json_encode($answer);
	exit;
}

/**
 * Shutdown: when the request ended before commissionItemSeriesAnswer() (online.php refused or ended it, or a fatal
 * error), the answer is still JSON: 403 for a refusal, 500 after a fatal error. An answer already sent (headers out,
 * e.g. perm_refuse() for a script) is left as the only answer, and buffered JSON is sent as it is.
 *
 * @return void
 */
function commissionItemSeriesAnswerOnShutdown() {
	if (!empty($GLOBALS['commissionItemSeriesAnswered']) || headers_sent()) {
		// Answered: by the endpoint, or by someone who sent the answer straight out (perm_refuse() on master)
		return;
	}
	$parts = array();
	while (ob_get_level() > 0) {
		array_unshift($parts, (string)ob_get_clean());
	}
	$output = implode('', $parts);
	if (is_array(json_decode(trim($output), true))) {
		print $output;
		return;
	}
	$error = error_get_last();
	$fatal = $error && in_array($error['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR), true);
	if (!headers_sent()) {
		header('Content-Type: application/json; charset=utf-8');
		header('Cache-Control: no-store');
		http_response_code($fatal ? 500 : 403);
	}
	print json_encode(array('ok' => false, 'error' => $fatal ? 'internal' : 'refused'));
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
	commissionItemSeriesAnswer(405, array('ok' => false, 'error' => 'method'));
}
if (empty($brugernavn) || empty($db) || $db == $sqdb) {
	commissionItemSeriesAnswer(401, array('ok' => false, 'error' => 'session'));
}
// The token the card sends (debitorkort.php), so another site cannot make a logged-in browser post here
$csrfToken = isset($_SERVER['HTTP_X_CSRF_TOKEN']) ? (string)$_SERVER['HTTP_X_CSRF_TOKEN'] : '';
if ($csrfToken === '' || empty($_SESSION['csrf_token']) || !hash_equals((string)$_SESSION['csrf_token'], $csrfToken)) {
	commissionItemSeriesAnswer(403, array('ok' => false, 'error' => 'csrf'));
}
// $webservice skips the roles gate in online.php; this post creates items, so it needs write access to debitors.
// A refusal answers and ends the request itself (perm_refuse(), JSON for a script); throw away anything printed before it.
if (function_exists('perm_enforce_request')) {
	while (ob_get_level() > 0) {
		ob_end_clean();
	}
	ob_start();
	perm_enforce_request(null, 'write', false, (int)$modulnr);
}
// The checks are done and the run does not use the session: release it, so the user's next page does not wait for the run
session_write_close();
$created = commissionItemSeriesEnsureForDebitors();
if (!empty($GLOBALS['commissionItemSeriesFailed'])) {
	commissionItemSeriesAnswer(500, array('ok' => false, 'error' => 'series', 'created' => $created));
}
commissionItemSeriesAnswer(200, array('ok' => true, 'created' => $created));
