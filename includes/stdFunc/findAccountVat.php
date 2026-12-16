<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
//--- includes/stdFunc/findAccountVat.php --- ver 5.1.1 --- 20261216 ---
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
// 20261216 CL/MMR SST-1089 The VAT group is read for the fiscal year being posted, a group without a year only when the year has none.
//                 The VAT code and the group's account are validated before use (a group number up to 2147483647, a signed account of at most 15 digits).

/**
 * Find the VAT account of a ledger account from the account's VAT code (kontoplan.moms, e.g. S1 -> grupper art SM,
 * kodenr 1), for the fiscal year being posted ($regnaar).
 *
 * The year's own VAT group is used; a group without a year (fiscal_year 0 or NULL, from before groups had one) only
 * when the year has none.
 *
 * @param int|string $accountNo the ledger account (kontoplan.kontonr)
 * @return string|null the VAT group's account (grupper.box1 as a whole account number: an optional minus and 1-15
 *                     digits without leading zeros), or NULL when the account has no valid VAT code or its VAT group
 *                     has no valid account (empty, 0, not a whole number or more than 15 digits)
 */
function findAccountVat($accountNo) {
	global $regnaar;
	$vatAccount = NULL;
	$fiscalYear = (int)$regnaar;
	$qtxt = "select moms from kontoplan where kontonr = '" . db_escape_string((string)$accountNo) . "' and regnskabsaar = '$fiscalYear'";
	$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	# A VAT code: a letter and the group number, which must fit grupper.kodenr (integer, at most 2147483647).
	$vatNo = NULL;
	if ($r && preg_match('/^([A-Z])([0-9]+)$/', trim((string)$r['moms']), $vatCode)) {
		$digits = ltrim($vatCode[2], '0');
		if ($digits === '') $digits = '0';
		if (strlen($digits) < 10 || (strlen($digits) == 10 && strcmp($digits, '2147483647') <= 0)) {
			$vatType = $vatCode[1] . 'M';
			$vatNo = (int)$digits;
		}
	}
	if ($vatNo !== NULL) {
		$qtxt = "select box1 from grupper where art = '$vatType' and kodenr = '$vatNo'";
		$qtxt .= " and (fiscal_year = '$fiscalYear' or coalesce(fiscal_year, 0) = 0)";
		$qtxt .= " order by coalesce(fiscal_year, 0) desc, id";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		# An account number: an optional minus and at most 15 significant digits (transaktioner.kontonr is
		# numeric(15,0)), leading zeros dropped; 0 is no account.
		if ($r && preg_match('/^(-?)0*([1-9][0-9]{0,14})$/', trim((string)$r['box1']), $account)) {
			$vatAccount = $account[1] . $account[2];
		}
	}
	return $vatAccount;
}
?>
