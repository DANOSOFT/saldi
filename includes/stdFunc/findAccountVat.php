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
//
/**
 * Finds the VAT account of a ledger account in the posting year: its VAT code (kontoplan.moms, e.g. 'S1') in that
 * year's chart, then that code's VAT group (art SM/KM/EM/YM) for the same year.
 *
 * @param int|string $accountNo The ledger account number.
 * @return string|null The VAT account (grupper.box1), or null when the account has no VAT code or the code no group.
 */
function findAccountVat($accountNo) {
	global $regnaar;
	$vatAccount = NULL;
	$year = (int)$regnaar;
	$qtxt="select moms from kontoplan where kontonr = '$accountNo' and regnskabsaar = '$regnaar'";
	$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
	if ($r['moms']) {
		$vatType = substr($r['moms'],0,1).'M';
		$vatNo   = substr($r['moms'],1);
		$qtxt = "select box1,box2 from grupper where art = '$vatType' and kodenr = '$vatNo' ";
		$qtxt .= "and (fiscal_year = '$year' or coalesce(fiscal_year, 0) = 0) ";
		$qtxt .= "order by case when fiscal_year = '$year' then 0 else 1 end, id limit 1";
		if($r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) $vatAccount=$r['box1'];
	}
	return $vatAccount;
}
?>
