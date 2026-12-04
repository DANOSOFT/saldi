<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
//--- includes/stdFunc/findAccountVat.php --- ver 5.1.1 --- 2026-12-04 ---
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
// Copyright (c) 2003-2026 Danosoft ApS
// ----------------------------------------------------------------------
// This function finds the Vat account belonging to an account in ledger.
//
// 20261204 CL/MMR MB-80 (Codex round 17): the VAT group is read for the posting year, as bogfor_nu() reads its VAT groups.
//                 A VAT code used in several fiscal years can point at another account in each; the first row of any year was taken before.
//                 A group without a year (fiscal_year 0 or NULL, from before VAT groups had one) is used only when the year has none.
//                 The account number and the VAT code's group number must be whole digits and the VAT type is escaped (SQL convention); otherwise no VAT account.
//                 The group number must also fit grupper.kodenr (32-bit integer), so an out-of-range code gives no VAT account instead of a query error.
//
/**
 * Finds the VAT account of a ledger account in the posting year: its VAT code (kontoplan.moms, e.g. 'S1') in that
 * year's chart, then that code's VAT group (art SM/KM/EM/YM) for the same year.
 *
 * @param int|string $accountNo The ledger account number (whole digits).
 * @return string|null The VAT account (grupper.box1), or null when the account number or its VAT code is malformed,
 *                     the account has no VAT code, or the code has no group.
 */
function findAccountVat($accountNo) {
	global $regnaar;
	$vatAccount = NULL;
	$year = (int)$regnaar;
	# an account number is whole digits; anything else has no VAT account
	$account = trim((string)$accountNo);
	if (!ctype_digit($account)) {
		return NULL;
	}
	$qtxt="select moms from kontoplan where kontonr = '$account' and regnskabsaar = '$year'";
	$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
	$vatCode = trim((string)($r['moms'] ?? ''));
	if ($vatCode) {
		$vatType = substr($vatCode,0,1).'M';
		$vatNo   = substr($vatCode,1);
		# a VAT code is a letter and a group number (e.g. S1); a malformed one has no VAT account
		if (!ctype_alpha(substr($vatCode,0,1)) || !ctype_digit($vatNo)) {
			return NULL;
		}
		# the group number must fit grupper.kodenr (a 32-bit integer); leading zeroes are ignored, as the column does
		$groupNo = ltrim($vatNo, '0');
		if ($groupNo === '') {
			$groupNo = '0';
		}
		if (strlen($groupNo) > 10 || (strlen($groupNo) == 10 && strcmp($groupNo, '2147483647') > 0)) {
			return NULL;
		}
		$groupNo = (int)$groupNo;
		$qtxt = "select box1,box2 from grupper where art = '" . db_escape_string($vatType) . "' and kodenr = '$groupNo' ";
		$qtxt .= "and (fiscal_year = '$year' or coalesce(fiscal_year, 0) = 0) ";
		$qtxt .= "order by case when fiscal_year = '$year' then 0 else 1 end, id limit 1";
		if($r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) $vatAccount=$r['box1'];
	}
	return $vatAccount;
}
?>
