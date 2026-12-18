<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/kreditorOrderFuncIncludes/creditorOrderKontonrSearch.php --- ver 5.1.1 --- 2026-12-18 ---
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
// 20261218 CL/MMR SST-1190 Created: the Kontonr search of Kreditor > Ordrer without a ::numeric cast on ordrer.kontonr.
//                 A range compares whole numbers digit by digit, so long account numbers are not rounded (Codex r1).

if (!function_exists('creditorOrderKontonrDigits')) {
	/**
	 * A kontonr as a plain whole number for comparing, or null when it is not one (empty, letters, a sign or decimals).
	 * Leading zeros are dropped and no float is used, so long account numbers keep every digit.
	 *
	 * @param string $kontonr The account number.
	 * @return string|null Its digits without leading zeros ('0' for zero), or null.
	 */
	function creditorOrderKontonrDigits($kontonr) {
		$kontonr = trim((string) $kontonr);
		if ($kontonr === '' || !ctype_digit($kontonr)) {
			return null;
		}
		$digits = ltrim($kontonr, '0');
		return $digits === '' ? '0' : $digits;
	}
}

if (!function_exists('creditorOrderKontonrCompare')) {
	/**
	 * Compares two results of creditorOrderKontonrDigits() as whole numbers: first by length, then digit by digit.
	 *
	 * @param string $a Digits without leading zeros.
	 * @param string $b Digits without leading zeros.
	 * @return int Below 0, 0 or above 0, like strcmp().
	 */
	function creditorOrderKontonrCompare($a, $b) {
		return (strlen($a) == strlen($b)) ? strcmp($a, $b) : strlen($a) - strlen($b);
	}
}

if (!function_exists('creditorOrderKontonrSearch')) {
	/**
	 * The WHERE condition for a search in the Kontonr column of Kreditor > Ordrer (kreditor/ordreliste.php).
	 *
	 * ordrer.kontonr is text, and one supplier order with an empty kontonr or letters in it made the old
	 * `round(ordrer.kontonr::numeric, 0)` search fail for the whole list. A single term is matched exactly
	 * (as the creditor card's link pre-fills it, so 2000 does not also find 12000 or 20001). A range
	 * «1000:2000» (or «1000;2000») of two whole numbers is compared digit by digit in PHP over the supplier
	 * orders' kontonr values, so SQL never casts; kontonr values that are not whole numbers are left out of a range.
	 *
	 * @param string $term The search term as the grid passes it (already through addslashes()).
	 * @return string SQL condition on ordrer.kontonr.
	 */
	function creditorOrderKontonrSearch($term) {
		$term = trim(stripslashes((string) $term));
		$range = explode(':', str_replace(';', ':', $term), 2);
		$from = (count($range) == 2) ? creditorOrderKontonrDigits($range[0]) : null;
		$to = (count($range) == 2) ? creditorOrderKontonrDigits($range[1]) : null;
		if ($from !== null && $to !== null) {
			$matches = array();
			$qtxt = "SELECT DISTINCT kontonr FROM ordrer WHERE (art = 'KO' OR art = 'KK') AND kontonr IS NOT NULL";
			$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
			while ($r = db_fetch_array($q)) {
				$kontonr = creditorOrderKontonrDigits($r['kontonr']);
				if ($kontonr !== null && creditorOrderKontonrCompare($kontonr, $from) >= 0 && creditorOrderKontonrCompare($kontonr, $to) <= 0) {
					$matches[] = db_escape_string($r['kontonr']);
				}
			}
			return $matches ? "ordrer.kontonr IN ('" . implode("','", $matches) . "')" : "1=0";
		}
		return "ordrer.kontonr = '" . db_escape_string($term) . "'";
	}
}
