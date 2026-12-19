<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- debitor/orderIncludes/orderCustomerActions.php --- ver 5.1.1 --- 2026-12-08 ---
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
// 20261201 CL/MMR MB-178 The three customer actions of debitor/ordre.php's customer links, moved out of the page as named handlers (Codex round 18).
//                 They take the order id and customer id as whole numbers (orderGetPositiveInt()) and whether the request was admitted for write.
// 20261201 CL/MMR MB-178 Codex round 19: orderSetDeliveryCustomer() documents the shape of the array it returns.
// 20261201 CL/MMR MB-178 Codex round 23: orderCustomerSqlValue() documents its return value.
// 20261208 CL/MMR MB-178 Merge with SST-967: orderFillInCustomer() takes the page's case check as $beforeFill and runs it before the update, where master checks the case.

/**
 * The page variables the customer move and the fill-in write onto the order. The text values among them are already
 * prepared for SQL by debitor/ordre.php when it reads the customer card, except the ones orderCustomerSqlValue() lists.
 *
 * @return array<int, string> The variable names, in the order the update statements use them.
 */
function orderCustomerValueNames(): array
{
	return array(
		'kontonr', 'kundeordnr', 'firmanavn', 'addr1', 'addr2', 'postnr', 'bynavn', 'land', 'kontakt',
		'lev_navn', 'lev_addr1', 'lev_addr2', 'lev_postnr', 'lev_bynavn', 'lev_email', 'lev_land', 'lev_kontakt', 'vis_lev_addr',
		'betalingsdage', 'betalingsbet', 'cvrnr', 'ean', 'momssats', 'institution', 'email', 'mail_fakt', 'phone',
		'udskriv_til', 'notes', 'tidspkt', 'pbs', 'afd', 'restordre', 'felt_1', 'felt_2', 'felt_3', 'felt_4', 'felt_5',
	);
}

/**
 * The customer values from the page's variables (get_defined_vars() in debitor/ordre.php). A variable the page has not set
 * is left out and written as an empty value, as the page wrote it before.
 *
 * @param array<string, mixed> $scope The page's variables.
 * @return array<string, mixed> The page's customer variables that are set, by name.
 */
function orderPickCustomerValues(array $scope): array
{
	return array_intersect_key($scope, array_flip(orderCustomerValueNames()));
}

/**
 * One customer value as SQL text. The customer card values the page reads without preparing them for SQL (kontonr,
 * kundeordnr, betalingsdage, betalingsbet, mail_fakt, phone, pbs) are passed through db_escape_string() here; the others
 * were prepared when the page read them, so they are used as they are.
 *
 * @param array<string, mixed> $values orderPickCustomerValues() of the page.
 * @param string $name The variable name, one of orderCustomerValueNames().
 * @return string The value as text for the SQL statement (passed through db_escape_string() for the raw card values).
 */
function orderCustomerSqlValue(array $values, string $name): string
{
	$value = (string) ifset($values, $name, '');
	return in_array($name, array('kontonr', 'kundeordnr', 'betalingsdage', 'betalingsbet', 'mail_fakt', 'phone', 'pbs'), true)
		? db_escape_string($value)
		: $value;
}

/**
 * The customer move of a customer link: when the order has another customer than $kontoId, the customer card's values are
 * written onto the order. Only for a request the permission gate admitted for write (a POST, or a GET whose permission level
 * became 'write', which orderGetMovesCustomer() decides inside online.php), so a request admitted for view never moves it.
 *
 * @param int $orderId The order, as orderGetPositiveInt() read it (0 = none).
 * @param int $kontoId The customer, as orderGetPositiveInt() read it (0 = none).
 * @param bool $writeAdmitted Whether the request was admitted for write.
 * @param array<string, mixed> $values orderPickCustomerValues() of the page.
 * @return bool True when the order was moved.
 */
function orderMoveToCustomer(int $orderId, int $kontoId, bool $writeAdmitted, array $values): bool
{
	if (!$orderId || !$kontoId || !$writeAdmitted) {
		return false;
	}
	$r = db_fetch_array(db_select("select konto_id from ordrer where id = '$orderId'", __FILE__ . " linje " . __LINE__));
	// The same comparison as orderGetMovesCustomer(), so the gate and the move agree on «another customer».
	if (!$r || (int) ifset($r, 'konto_id') === $kontoId) {
		return false;
	}
	$v = function (string $name) use ($values): string {
		return orderCustomerSqlValue($values, $name);
	};
	$qtxt = "update ordrer set konto_id='$kontoId',kontonr='" . $v('kontonr') . "',kundeordnr='" . $v('kundeordnr') . "',";
	$qtxt .= "firmanavn='" . $v('firmanavn') . "',addr1='" . $v('addr1') . "',addr2='" . $v('addr2') . "',postnr='" . $v('postnr') . "',bynavn='" . $v('bynavn') . "',";
	$qtxt .= "land='" . $v('land') . "',kontakt='" . $v('kontakt') . "',lev_navn='" . $v('lev_navn') . "',lev_addr1='" . $v('lev_addr1') . "',";
	$qtxt .= "lev_addr2='" . $v('lev_addr2') . "',lev_postnr='" . $v('lev_postnr') . "',lev_bynavn='" . $v('lev_bynavn') . "',lev_email='" . $v('lev_email') . "',lev_land='" . $v('lev_land') . "',";
	$qtxt .= "lev_kontakt='" . $v('lev_kontakt') . "',vis_lev_addr='" . $v('vis_lev_addr') . "',betalingsdage='" . $v('betalingsdage') . "',";
	$qtxt .= "betalingsbet='" . $v('betalingsbet') . "',cvrnr='" . $v('cvrnr') . "',ean='" . $v('ean') . "',momssats='" . $v('momssats') . "',";
	$qtxt .= "institution='" . $v('institution') . "',email='" . $v('email') . "',mail_fakt='" . $v('mail_fakt') . "',phone='" . $v('phone') . "',";
	$qtxt .= "udskriv_til='" . $v('udskriv_til') . "',notes='" . $v('notes') . "',tidspkt='" . $v('tidspkt') . "',pbs='" . $v('pbs') . "',afd='" . $v('afd') . "',restordre='0' ";
	$qtxt .= "where id='$orderId'";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__); #20140112
	foreach (array('felt_1', 'felt_2', 'felt_3', 'felt_4', 'felt_5') as $felt) {
		if ($v($felt)) {
			db_modify("update ordrer set $felt='" . $v($felt) . "' where id = '$orderId'", __FILE__ . " linje " . __LINE__);
		}
	}
	return true;
}

/**
 * The delivery-address lookup of a customer link (fokus lev_...): the customer card of $kontoId becomes the order's delivery
 * address. The page only reaches it for a request that needs write (fokus with konto_id and an order).
 *
 * @param int $orderId The order, as orderGetPositiveInt() read it (0 = none: nothing is written).
 * @param int $kontoId The customer, as orderGetPositiveInt() read it.
 * @return array{
 *   lev_navn: string,     The customer card's firmanavn.
 *   lev_addr1: string,    The card's addr1.
 *   lev_addr2: string,    The card's addr2.
 *   lev_postnr: string,   The card's postnr.
 *   lev_bynavn: string,   The card's bynavn, or the town for its postnr when the card has none.
 *   lev_kontakt: string,  The card's kontakt.
 *   lev_land: string,     The card's land.
 * }|null  The delivery values written, prepared for SQL as the page keeps them in its lev_ variables, or null when nothing was written.
 */
function orderSetDeliveryCustomer(int $orderId, int $kontoId): ?array
{
	$q = db_select("select * from adresser where id = '$kontoId'", __FILE__ . " linje " . __LINE__);
	$r = $orderId ? db_fetch_array($q) : false;
	if (!$r) {
		return null;
	}
	$levNavn = db_escape_string((string) ifset($r, 'firmanavn', ''));
	$levAddr1 = db_escape_string((string) ifset($r, 'addr1', ''));
	$levAddr2 = db_escape_string((string) ifset($r, 'addr2', ''));
	$postnr = trim((string) ifset($r, 'postnr', ''));
	$bynavn = trim((string) ifset($r, 'bynavn', ''));
	if ($postnr && !$bynavn) {
		$bynavn = bynavn($postnr);
	}
	$levPostnr = db_escape_string($postnr);
	$levBynavn = db_escape_string((string) $bynavn);
	$levKontakt = db_escape_string((string) ifset($r, 'kontakt', ''));
	$levLand = db_escape_string((string) ifset($r, 'land', ''));
	$qtxt = "update ordrer set lev_navn='$levNavn',lev_addr1='$levAddr1',lev_addr2='$levAddr2',lev_postnr='$levPostnr',";
	$qtxt .= "lev_bynavn='$levBynavn',lev_kontakt='$levKontakt', lev_land='$levLand' where id = '$orderId'";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	$lev = array('lev_navn' => $levNavn, 'lev_addr1' => $levAddr1, 'lev_addr2' => $levAddr2, 'lev_postnr' => $levPostnr,
		'lev_bynavn' => $levBynavn, 'lev_kontakt' => $levKontakt, 'lev_land' => $levLand);
	return $lev;
}

/**
 * The fill-in of a customer link on an incomplete order: when the order has no firmanavn yet, the customer card's values are
 * written onto it. Only for a request admitted for write (orderGetFillsInCustomer() decides that for a customer link inside
 * online.php), so a request admitted for view never writes them.
 *
 * @param int $orderId The order, as orderGetPositiveInt() read it.
 * @param bool $writeAdmitted Whether the request was admitted for write.
 * @param array<string, mixed> $values orderPickCustomerValues() of the page.
 * @param callable|null $beforeFill Called once the order is found without a firmanavn, before the write-admission check and
 *                                  the update (the page passes its case check, which refuses the request itself).
 * @return bool|null True when the details were filled in, false when the order already has a firmanavn or the request was not
 *                   admitted for write, null when the order does not exist (the page then tells who has taken it over).
 */
function orderFillInCustomer(int $orderId, bool $writeAdmitted, array $values, ?callable $beforeFill = null): ?bool
{
	// The selected employee is independent of order ownership. Match on id only.
	$row = db_fetch_array(db_select("select tidspkt,firmanavn from ordrer where id = '$orderId'", __FILE__ . " linje " . __LINE__));
	if (!$row) {
		return null;
	}
	if (ifset($row, 'firmanavn')) { # <- 2009.05.13 Eller overskrives v. kontaktopslag.
		return false;
	}
	if ($beforeFill) {
		$beforeFill();
	}
	if (!$writeAdmitted) {
		return false;
	}
	$v = function (string $name) use ($values): string {
		return orderCustomerSqlValue($values, $name);
	};
	$restordre = (int) ifset($values, 'restordre', 0); # 20201215
	$qtxt = "update ordrer set kontonr='" . $v('kontonr') . "',kundeordnr='" . $v('kundeordnr') . "',firmanavn='" . $v('firmanavn') . "',addr1='" . $v('addr1') . "',addr2='" . $v('addr2') . "',";
	$qtxt .= "postnr='" . $v('postnr') . "',bynavn='" . $v('bynavn') . "',land='" . $v('land') . "',lev_navn='" . $v('lev_navn') . "',lev_addr1='" . $v('lev_addr1') . "',lev_addr2='" . $v('lev_addr2') . "',";
	$qtxt .= "lev_postnr='" . $v('lev_postnr') . "',lev_bynavn='" . $v('lev_bynavn') . "',lev_kontakt='" . $v('lev_kontakt') . "',lev_land='" . $v('lev_land') . "',lev_email='" . $v('lev_email') . "',vis_lev_addr='" . $v('vis_lev_addr') . "',";
	$qtxt .= "felt_1='" . $v('felt_1') . "',felt_2='" . $v('felt_2') . "',felt_3='" . $v('felt_3') . "',felt_4='" . $v('felt_4') . "',felt_5='" . $v('felt_5') . "',betalingsdage='" . $v('betalingsdage') . "',";
	$qtxt .= "betalingsbet='" . $v('betalingsbet') . "',cvrnr='" . $v('cvrnr') . "',ean='" . $v('ean') . "',momssats='" . $v('momssats') . "',institution='" . $v('institution') . "',email='" . $v('email') . "',";
	$qtxt .= "mail_fakt='" . $v('mail_fakt') . "',phone='" . $v('phone') . "',udskriv_til='" . $v('udskriv_til') . "',notes='" . $v('notes') . "',tidspkt='" . $v('tidspkt') . "',";
	$qtxt .= "pbs='" . $v('pbs') . "',afd='" . $v('afd') . "',restordre='$restordre' where id = '$orderId'";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	return true;
}
