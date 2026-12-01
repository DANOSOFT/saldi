<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- debitor/orderIncludes/orderGetMovesCustomer.php --- ver 5.1.1 --- 2026-12-01 ---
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
// Copyright (c) 2026-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20261130 CL/MMR MB-178 Tells whether a debitor/ordre.php link with konto_id and no fokus moves an order to another customer.
//                 The page asks online.php's permission gate for write when it does.
//                 Codex round 2: only the order the page itself resolves (kundeordnr, else id, else ordre_id) is compared.
// 20261201 CL/MMR MB-178 Codex round 10: request values are read with ifset(); the docblock names the page's blocks, not line numbers.

/**
 * The order debitor/ordre.php works on for a GET link, resolved the way the page does it before the customer move:
 * id, else ordre_id (the page's first id read and its sag_id block); a kundeordnr replaces it with the newest order
 * carrying that number, or none (the kundeordnr lookup); with no order then, ordre_id is used (the ordre_id fallback just
 * before the customer move). Raw values, as the page uses them: an id that is not a whole positive number names no order
 * the page can move.
 *
 * @param array<string, mixed> $get The request's query values ($_GET).
 * @return int The order id, or 0 when the link names no order the page could move.
 */
function orderGetLinkOrderId(array $get): int
{
	// A falsey value ('', '0', 0) counts as missing, as with the page's empty() checks.
	$id = ifset($get, 'id') ?: null;
	if (!$id) {
		$id = ifset($get, 'ordre_id') ?: null;
	}
	$kundeordnr = ifset($get, 'kundeordnr');
	if ($kundeordnr) {
		if (!is_scalar($kundeordnr)) {
			return 0;
		}
		$qtxt = "select max(id) as id from ordrer where kundeordnr = '" . db_escape_string((string) $kundeordnr) . "'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		$id = $r ? $r['id'] : null;
	}
	if (!$id) {
		$id = ifset($get, 'ordre_id') ?: null;
	}
	return (is_scalar($id) && ctype_digit(trim((string) $id)) && (int) $id > 0) ? (int) $id : 0;
}

/**
 * True when a GET link to debitor/ordre.php with konto_id and an order id, but no fokus, would move the order to another
 * customer. The page then writes the new customer onto the order, so the link needs write. The case pages (Sager) open an
 * order with its own customer, which changes nothing, so those links stay read.
 *
 * Called from online.php, once the company database is open and before any output (see $permission_level_check in
 * debitor/ordre.php).
 *
 * @param array<string, mixed> $get The request's query values ($_GET).
 * @return bool True when the order the page works on exists and has another customer than konto_id.
 */
function orderGetMovesCustomer(array $get): bool
{
	$kontoId = ifset($get, 'konto_id');
	// debitor/ordre.php only moves the order for a numeric, non-zero konto_id.
	if (!is_scalar($kontoId) || !is_numeric($kontoId) || !$kontoId) {
		return false;
	}
	// A text lookup link (ret_tekst with an id) shows the lookup and stops (tekstopslag() exits) before the move.
	if (ifset($get, 'ret_tekst') && ifset($get, 'id')) {
		return false;
	}
	$orderId = orderGetLinkOrderId($get);
	if (!$orderId) {
		return false;
	}
	$r = db_fetch_array(db_select("select konto_id from ordrer where id = '$orderId'", __FILE__ . " linje " . __LINE__));
	// The same loose comparison as the move in debitor/ordre.php, so both agree on «another customer».
	return $r && $r['konto_id'] != $kontoId;
}
