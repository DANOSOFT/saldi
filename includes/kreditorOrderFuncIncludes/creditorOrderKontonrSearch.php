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

if (!function_exists('creditorOrderKontonrSearch')) {
	/**
	 * The WHERE condition for a search in the Kontonr column of Kreditor > Ordrer (kreditor/ordreliste.php).
	 *
	 * ordrer.kontonr is text, and one supplier order with an empty kontonr or letters in it made the old
	 * `round(ordrer.kontonr::numeric, 0)` search fail for the whole list. A single term is matched exactly
	 * (as the creditor card's link pre-fills it, so 2000 does not also find 12000 or 20001). A range
	 * «1000:2000» (or «1000;2000») of two numbers is compared as numbers in PHP over the supplier orders'
	 * kontonr values, so SQL never casts; kontonr values that are not numbers are left out of a range.
	 *
	 * @param string $term The search term as the grid passes it (already through addslashes()).
	 * @return string SQL condition on ordrer.kontonr.
	 */
	function creditorOrderKontonrSearch($term) {
		$term = trim(stripslashes((string) $term));
		$range = explode(':', str_replace(';', ':', $term), 2);
		if (count($range) == 2 && is_numeric(trim($range[0])) && is_numeric(trim($range[1]))) {
			$from = (float) trim($range[0]);
			$to = (float) trim($range[1]);
			$matches = array();
			$qtxt = "SELECT DISTINCT kontonr FROM ordrer WHERE (art = 'KO' OR art = 'KK') AND kontonr IS NOT NULL";
			$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
			while ($r = db_fetch_array($q)) {
				$kontonr = trim((string) $r['kontonr']);
				if (is_numeric($kontonr) && (float) $kontonr >= $from && (float) $kontonr <= $to) {
					$matches[] = db_escape_string($r['kontonr']);
				}
			}
			return $matches ? "ordrer.kontonr IN ('" . implode("','", $matches) . "')" : "1=0";
		}
		return "ordrer.kontonr = '" . db_escape_string($term) . "'";
	}
}
