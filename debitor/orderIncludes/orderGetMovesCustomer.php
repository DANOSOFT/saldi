<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- debitor/orderIncludes/orderGetMovesCustomer.php --- ver 5.1.1 --- 2026-12-10 ---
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
// 20261201 CL/MMR MB-178 Codex round 13: orderGetPositiveInt() reads an order or customer id as a whole number the way PostgreSQL does (spaces, a plus sign, leading zeros).
//                 debitor/ordre.php's customer move uses it too, so the gate and the move agree.
// 20261201 CL/MMR MB-178 Codex round 15: the query rows are read with ifset().
// 20261201 CL/MMR MB-178 Codex round 16: orderGetFillsInCustomer() tells whether the link would fill in the customer details of an incomplete order.
// 20261204 CL/MMR MB-178 PR review: orderGetCreatesOrder() tells whether the link leaves the page without an order, so the page creates one for konto_id.
//                 orderGetLinkRawOrderId() gives the page's id before it is read as a whole number.
// 20261208 CL/MMR MB-178 Merge with SST-967: the page now reads its id with (int) (in its sag_id block only without a sag_id), so orderGetLinkRawOrderId() does the same and returns an int.
// 20261210 CL/MMR MB-178 Review (Greptile): the text lookup counts as stopping the page only when the id reads as a whole number other than 0 with (int), as the page reads it (orderGetTextLookupExits()).

/**
 * An order or customer id from a request or the database as a whole number, read the way PostgreSQL reads it for an integer
 * column in decimal: surrounding white space, an optional plus sign and leading zeros are allowed ('+7001', ' 7001', '007001'
 * are all 7001). Anything else gives 0: an empty value, zero, a negative number, a decimal ('7001.0', an error in PostgreSQL),
 * a value above the integer range, and the hex / underscore forms PostgreSQL 16 also reads ('0x1B59', '7_001'), which no
 * Saldi link produces. The permission check below and the customer move in debitor/ordre.php both use this, so they always
 * agree on the order and the customer.
 *
 * @param mixed $value The raw id.
 * @return int The id, or 0 when the value is not a positive whole number.
 */
function orderGetPositiveInt($value): int
{
	if (is_int($value)) {
		return ($value > 0 && $value <= 2147483647) ? $value : 0;
	}
	if (!is_string($value) || !preg_match('/^\s*\+?0*([1-9][0-9]{0,9})\s*$/', $value, $m)) {
		return 0;
	}
	$number = (int) ifset($m, 1, 0);
	return $number <= 2147483647 ? $number : 0;
}

/**
 * True when debitor/ordre.php shows the text lookup for this GET link and stops there (tekstopslag() exits): ret_tekst is set
 * and the id reads as a whole number other than 0 with (int), as the page reads it. An id such as '0.0' or 'abc' is 0 for the
 * page, which then skips the lookup and goes on.
 *
 * @param array<string, mixed> $get The request's query values ($_GET).
 * @return bool True when the page stops at the text lookup.
 */
function orderGetTextLookupExits(array $get): bool
{
	$id = ifset($get, 'id');
	return ifset($get, 'ret_tekst') && is_scalar($id) && (int) $id !== 0;
}

/**
 * The order debitor/ordre.php works on for a GET link, resolved the way the page does it before the customer move:
 * id, else ordre_id (the page's first id read and its sag_id block); a kundeordnr replaces it with the newest order
 * carrying that number, or none (the kundeordnr lookup); with no order then, ordre_id is used (the ordre_id fallback just
 * before the customer move). The page's raw value is then read with orderGetPositiveInt(), as the move does.
 *
 * @param array<string, mixed> $get The request's query values ($_GET).
 * @return int The order id, or 0 when the link names no order the page could move.
 */
function orderGetLinkOrderId(array $get): int
{
	return orderGetPositiveInt(orderGetLinkRawOrderId($get));
}

/**
 * The page's own $id for a GET link after its id lines (see orderGetLinkOrderId()). Since SST-967 the page reads the id with
 * (int) in its sag_id block, which runs only without a sag_id, in the kundeordnr lookup and after the last ordre_id fallback,
 * so this does the same: '7001abc' is 7001, and 'abc' is 0 (without a sag_id the ordre_id fallback then applies).
 * A request the case exception admits gets the case's sag_id on the page; the role gate does not check such a request.
 *
 * @param array<string, mixed> $get The request's query values ($_GET).
 * @return int The page's id as (int) reads it; 0 when the link leaves the page without an order (it may be negative).
 */
function orderGetLinkRawOrderId(array $get): int
{
	// A falsey value ('', '0', 0) counts as missing, as with the page's empty() checks.
	$id = ifset($get, 'id') ?: null;
	if (!$id) {
		$id = ifset($get, 'ordre_id') ?: null;
	}
	if (empty(ifset($get, 'sag_id'))) {
		$id = (int) $id;
	}
	$kundeordnr = ifset($get, 'kundeordnr');
	if ($kundeordnr) {
		if (!is_scalar($kundeordnr)) {
			return 0;
		}
		$qtxt = "select max(id) as id from ordrer where kundeordnr = '" . db_escape_string((string) $kundeordnr) . "'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		$id = (int) ifset($r, 'id');
	}
	if (!$id) {
		$id = ifset($get, 'ordre_id') ?: null;
	}
	return (int) $id;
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
	// debitor/ordre.php only moves the order for a customer id that orderGetPositiveInt() reads as a whole number.
	$kontoId = orderGetPositiveInt(ifset($get, 'konto_id'));
	if (!$kontoId) {
		return false;
	}
	// A text lookup link (ret_tekst with an id other than 0) shows the lookup and stops (tekstopslag() exits) before the move.
	if (orderGetTextLookupExits($get)) {
		return false;
	}
	$orderId = orderGetLinkOrderId($get);
	if (!$orderId) {
		return false;
	}
	$r = db_fetch_array(db_select("select konto_id from ordrer where id = '$orderId'", __FILE__ . " linje " . __LINE__));
	// The same comparison as the move in debitor/ordre.php, so both agree on «another customer».
	return $r && (int) ifset($r, 'konto_id') !== $kontoId;
}

/**
 * True when a GET link to debitor/ordre.php with konto_id and an order id, but no fokus, would fill in the customer details
 * of an incomplete order: the page then copies the customer card onto the order (the update after the customer block, for
 * an order whose stored firmanavn is empty), so the link needs write. It mirrors the page's condition: the customer card
 * konto_id names has a firmanavn, the order the page works on has none, and the order's status as the page reads it is
 * below 3 (the page reads ordrer.status joined with the order's own customer card, and 0 when that card is missing).
 *
 * Called from online.php through the page's $permission_level_check, like orderGetMovesCustomer().
 *
 * @param array<string, mixed> $get The request's query values ($_GET).
 * @return bool True when opening the link would write the customer details onto the order.
 */
function orderGetFillsInCustomer(array $get): bool
{
	$kontoId = orderGetPositiveInt(ifset($get, 'konto_id'));
	if (!$kontoId || orderGetTextLookupExits($get)) {
		return false;
	}
	$orderId = orderGetLinkOrderId($get);
	if (!$orderId) {
		return false;
	}
	$card = db_fetch_array(db_select("select firmanavn from adresser where id = '$kontoId'", __FILE__ . " linje " . __LINE__));
	if (!ifset($card, 'firmanavn')) {
		return false;
	}
	$qtxt = "select ordrer.firmanavn, ordrer.status, adresser.id as adresse_id from ordrer left join adresser on adresser.id = ordrer.konto_id";
	$order = db_fetch_array(db_select("$qtxt where ordrer.id = '$orderId'", __FILE__ . " linje " . __LINE__));
	if (!$order || ifset($order, 'firmanavn')) {
		return false;
	}
	$status = ifset($order, 'adresse_id') ? ifset($order, 'status') : 0;
	return $status < 3;
}

/**
 * True when a GET link to debitor/ordre.php with konto_id and an order id, but no fokus, leaves the page without an order:
 * a kundeordnr that matches no order replaces the id with none, and with no ordre_id to fall back on the page then creates
 * a new order for konto_id (the insert after the customer block). That needs write, as a link without an order id does.
 * The text lookup (ret_tekst with an id other than 0, orderGetTextLookupExits()) stops before that.
 *
 * Called from online.php through the page's $permission_level_check, like orderGetMovesCustomer().
 *
 * @param array<string, mixed> $get The request's query values ($_GET).
 * @return bool True when opening the link would create an order.
 */
function orderGetCreatesOrder(array $get): bool
{
	if (!orderGetPositiveInt(ifset($get, 'konto_id')) || orderGetTextLookupExits($get)) {
		return false;
	}
	return !orderGetLinkRawOrderId($get);
}
