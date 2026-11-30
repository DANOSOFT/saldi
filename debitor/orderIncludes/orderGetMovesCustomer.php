<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- debitor/orderIncludes/orderGetMovesCustomer.php --- ver 5.1.1 --- 2026-11-30 ---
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

/**
 * True when a GET link to debitor/ordre.php with konto_id and an order id, but no fokus, would move an order to another
 * customer. The page then writes the new customer onto the order, so the link needs write. The case pages (Sager) open an
 * order with its own customer, which changes nothing, so those links stay read.
 *
 * The page finds the order from id, ordre_id or kundeordnr, so every one of them is checked. Called from online.php, once
 * the company database is open and before any output (see $permission_level_check in debitor/ordre.php).
 *
 * @param array<string, mixed> $get The request's query values ($_GET).
 * @return bool True when at least one order the link can name has another customer than konto_id.
 */
function orderGetMovesCustomer(array $get): bool
{
	$kontoId = isset($get['konto_id']) ? $get['konto_id'] : null;
	// debitor/ordre.php only moves the order for a numeric, non-zero konto_id.
	if (!is_scalar($kontoId) || !is_numeric($kontoId) || !$kontoId) {
		return false;
	}
	$orderIds = array();
	foreach (array('id', 'ordre_id') as $key) {
		if (isset($get[$key]) && is_scalar($get[$key]) && is_numeric($get[$key]) && (int) $get[$key] > 0) {
			$orderIds[] = (int) $get[$key];
		}
	}
	if (!empty($get['kundeordnr']) && is_scalar($get['kundeordnr'])) {
		$qtxt = "select max(id) as id from ordrer where kundeordnr = '" . db_escape_string((string) $get['kundeordnr']) . "'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		if ($r && (int) $r['id'] > 0) {
			$orderIds[] = (int) $r['id'];
		}
	}
	foreach ($orderIds as $orderId) {
		$r = db_fetch_array(db_select("select konto_id from ordrer where id = '$orderId'", __FILE__ . " linje " . __LINE__));
		// The same loose comparison as the move in debitor/ordre.php, so both agree on «another customer».
		if ($r && $r['konto_id'] != $kontoId) {
			return true;
		}
	}
	return false;
}
