<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/commissionAccountNo.php --- ver 5.1.1 --- 2026-12-18 ---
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
// 20261217 CL/MMR SST-1020 Created: reads the customer account number from a kommission item number (kbsil10000) and from a kommission settlement text («Afr: 10000 ...») with any number of digits.
//                 5-digit customers work, and customer 1000 is never read from kbsil10000 or «Afr: 10000».
// 20261218 CL/MMR SST-1020 commissionSettlementDebtor(): a bank line «Afr: N - Name» goes to debtor N only when that debtor exists and no creditor N could have been paid with it (CodeRabbit).
//                 Only a whole settlement period (both dates) counts as written for debtors alone (Codex).

if (!function_exists('commissionItemNoAccount')) {
	/**
	 * The customer account number in a kommission item number: «kb» (used) or «kn» (new), a 3-character shop code and
	 * the account number, e.g. kbsil4999 -> '4999', kbsil10000 -> '10000'.
	 *
	 * The shop code is counted in characters when the item number is valid UTF-8 (so a shop code such as «søl» is
	 * 3 characters, as in the SQL pattern 'kb___'), otherwise in bytes.
	 *
	 * @param string|null $itemNo Item number (varer.varenr).
	 * @return string The account number (digits only), or '' when $itemNo is not a kommission item number.
	 */
	function commissionItemNoAccount($itemNo) {
		$itemNo = (string)$itemNo;
		$utf8 = (preg_match('//u', $itemNo) === 1) ? 'u' : '';
		if (preg_match('/^k[bn].{3}([0-9]+)$/s' . $utf8, $itemNo, $m)) {
			return $m[1];
		}
		return '';
	}
}

if (!function_exists('commissionSettlementAccount')) {
	/**
	 * The customer account number in a kommission settlement text, as debitor/betalinger.php («Afr: 10000 - Name») and
	 * the kommission settlement («Afr: 10000 01-11-26 - 30-11-26») write it in the payment reference. The bank statement
	 * line and the payment list's own reference repeat that text.
	 *
	 * Reads all digits after «Afr:», e.g. «Afr: 4999 - Name» -> '4999', «Afr: 10000 - Name» -> '10000'.
	 *
	 * @param string|null $text Bank text or payment reference.
	 * @return string The account number (digits only), or '' when $text is not a settlement text with a number.
	 */
	function commissionSettlementAccount($text) {
		if (preg_match('/^Afr:\s*([0-9]+)/', (string)$text, $m)) {
			return $m[1];
		}
		return '';
	}
}

if (!function_exists('commissionSettlementDebtor')) {
	/**
	 * The debtor a bank line with a kommission settlement text pays, for the bank import's automatic match.
	 *
	 * kreditor/betalinger.php writes the same «Afr: <account> - <name>» reference for a creditor payment as
	 * debitor/betalinger.php does for a debtor, and the account numbers of debtors and creditors can be the same.
	 * Only the settlement's own period form («Afr: 10000 01112026 - 30112026» from Afregn kommission, «Afr: 10000
	 * 01-11-26 - 30-11-26») is written for debtors alone; it must have both dates. So the line goes to debtor
	 * <account> when that debtor exists and either the text has the period form or no creditor has the same account
	 * number; otherwise it is left unmatched for the user, rather than saved on a debtor it may not belong to.
	 *
	 * @param string|null $text Bank text.
	 * @return string The debtor's account number, or '' when the line is not matched to a debtor.
	 */
	function commissionSettlementDebtor($text) {
		$account = commissionSettlementAccount($text);
		if ($account === '') {
			return '';
		}
		$accountSql = db_escape_string($account);
		$qtxt = "select id from adresser where art = 'D' and kontonr = '$accountSql'";
		if (!db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
			return '';
		}
		// A whole settlement period after the number (01-11-26 - 30-11-26, 01-11-2026 - 30-11-2026, or 01112026 - 30112026
		// as Afregn kommission writes it): only debtors get it. A single digit or a year alone is not a period.
		$date = '(?:[0-9]{1,2}-[0-9]{1,2}-(?:[0-9]{4}|[0-9]{2})|[0-9]{8}|[0-9]{6})';
		if (preg_match('/^Afr:\s*[0-9]+\s+' . $date . '\s+-\s+' . $date . '(?:\s|\(|$)/', (string)$text)) {
			return $account;
		}
		$qtxt = "select id from adresser where art = 'K' and kontonr = '$accountSql'";
		if (db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
			return ''; # a creditor payment from kreditor/betalinger.php reads the same
		}
		return $account;
	}
}
