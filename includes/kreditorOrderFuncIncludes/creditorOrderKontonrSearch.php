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
//                 A range compares the numbers digit by digit, so long account numbers are not rounded (Codex r1).
//                 A range rounds a stored decimal or exponent account to a whole number first, as round(kontonr::numeric, 0) did, and the order codes come from SupplierOrderArt (Codex r2).
//                 An exponent with leading zeros (1e00003) counts as its value in a range (Codex r3).

require_once __DIR__ . '/../constants/SupplierOrderArt.php';

if (!function_exists('creditorOrderKontonrNumber')) {
	/**
	 * Reads a kontonr as an exact decimal number without float, or null when it is not a number.
	 *
	 * Accepts what PostgreSQL's numeric accepted for the old search: optional spaces, a sign, digits with a
	 * decimal point and an exponent (1500.5, -5, 1e3, 1e00003; exponents up to 5 digits). Bounds typed in the search use Danish number format
	 * like the old usdecimal(): '.' groups thousands and ',' is the decimal sign.
	 *
	 * @param string $text          The account number or search bound.
	 * @param bool   $danishDecimal True for a typed search bound, false for a stored kontonr.
	 * @return array{negative: bool, integer: string, fraction: string}|null The number with no leading zeros in
	 *               'integer' ('0' for none) and no trailing zeros in 'fraction', or null.
	 */
	function creditorOrderKontonrNumber($text, $danishDecimal) {
		$text = trim((string) $text);
		if ($danishDecimal) {
			$text = str_replace(',', '.', str_replace('.', '', $text));
		}
		if (!preg_match('/^([+-]?)(\d*)(?:\.(\d*))?(?:[eE]([+-]?)(\d+))?$/', $text, $parts) || $parts[2] . ($parts[3] ?? '') === '') {
			return null;
		}
		// Leading zeros of the exponent do not count (1e00003 is 1000); a longer exponent than 5 digits is refused, so
		// the zeros added below stay bounded.
		$exponent = ltrim($parts[5] ?? '', '0');
		if (strlen($exponent) > 5) {
			return null;
		}
		$digits = $parts[2] . ($parts[3] ?? '');
		$point = strlen($parts[2]) + (($parts[4] ?? '') === '-' ? -1 : 1) * (int) $exponent;
		if ($point <= 0) {
			$integer = '';
			$fraction = str_repeat('0', -$point) . $digits;
		} elseif ($point >= strlen($digits)) {
			$integer = $digits . str_repeat('0', $point - strlen($digits));
			$fraction = '';
		} else {
			$integer = substr($digits, 0, $point);
			$fraction = substr($digits, $point);
		}
		$integer = ltrim($integer, '0');
		$fraction = rtrim($fraction, '0');
		$integer = ($integer === '') ? '0' : $integer;
		return array('negative' => $parts[1] === '-' && ($integer !== '0' || $fraction !== ''), 'integer' => $integer, 'fraction' => $fraction);
	}
}

if (!function_exists('creditorOrderKontonrRound')) {
	/**
	 * Rounds a number from creditorOrderKontonrNumber() to a whole number, half away from zero, as
	 * PostgreSQL's round(numeric, 0) does.
	 *
	 * @param array{negative: bool, integer: string, fraction: string} $number The number.
	 * @return array{negative: bool, integer: string, fraction: string} The whole number ('fraction' is '').
	 */
	function creditorOrderKontonrRound(array $number) {
		$integer = $number['integer'];
		if ($number['fraction'] !== '' && $number['fraction'][0] >= '5') {
			$position = strlen($integer) - 1;
			while ($position >= 0 && $integer[$position] === '9') {
				$integer[$position] = '0';
				$position--;
			}
			$integer = ($position < 0) ? '1' . $integer : substr_replace($integer, (string) ((int) $integer[$position] + 1), $position, 1);
		}
		return array('negative' => $number['negative'] && $integer !== '0', 'integer' => $integer, 'fraction' => '');
	}
}

if (!function_exists('creditorOrderKontonrCompare')) {
	/**
	 * Compares two numbers from creditorOrderKontonrNumber() exactly: sign, then the whole part by length and
	 * digits, then the decimals.
	 *
	 * @param array{negative: bool, integer: string, fraction: string} $leftNumber  The first number.
	 * @param array{negative: bool, integer: string, fraction: string} $rightNumber The second number.
	 * @return int Below 0, 0 or above 0, like strcmp().
	 */
	function creditorOrderKontonrCompare(array $leftNumber, array $rightNumber) {
		if ($leftNumber['negative'] != $rightNumber['negative']) {
			return $leftNumber['negative'] ? -1 : 1;
		}
		if (strlen($leftNumber['integer']) != strlen($rightNumber['integer'])) {
			$magnitude = strlen($leftNumber['integer']) - strlen($rightNumber['integer']);
		} else {
			$magnitude = strcmp($leftNumber['integer'], $rightNumber['integer']);
			if ($magnitude == 0) {
				$fractionLength = max(strlen($leftNumber['fraction']), strlen($rightNumber['fraction']));
				$magnitude = strcmp(str_pad($leftNumber['fraction'], $fractionLength, '0'), str_pad($rightNumber['fraction'], $fractionLength, '0'));
			}
		}
		$magnitude = ($magnitude > 0) - ($magnitude < 0);
		return $leftNumber['negative'] ? -$magnitude : $magnitude;
	}
}

if (!function_exists('creditorOrderKontonrSearch')) {
	/**
	 * The WHERE condition for a search in the Kontonr column of Kreditor > Ordrer (kreditor/ordreliste.php).
	 *
	 * ordrer.kontonr is text, and one supplier order with an empty kontonr or letters in it made the old
	 * `round(ordrer.kontonr::numeric, 0)` search fail for the whole list. A single term is matched exactly
	 * (as the creditor card's link pre-fills it, so 2000 does not also find 12000 or 20001). A range
	 * «1000:2000» (or «1000;2000») of two numbers is compared in PHP over the supplier orders' kontonr values,
	 * each rounded to a whole number as the old search did, so SQL never casts; values that are not numbers
	 * (empty, letters) are left out of a range.
	 *
	 * @param string $term The search term as the grid passes it (already through addslashes()).
	 * @return string SQL condition on ordrer.kontonr.
	 */
	function creditorOrderKontonrSearch($term) {
		$term = trim(stripslashes((string) $term));
		$range = explode(':', str_replace(';', ':', $term), 2);
		$from = (count($range) == 2) ? creditorOrderKontonrNumber($range[0], true) : null;
		$to = (count($range) == 2) ? creditorOrderKontonrNumber($range[1], true) : null;
		if ($from !== null && $to !== null) {
			$matches = array();
			$qtxt = "SELECT DISTINCT kontonr FROM ordrer WHERE (art = '" . \SupplierOrderArt::ORDER . "' OR art = '" . \SupplierOrderArt::CREDIT_NOTE . "') AND kontonr IS NOT NULL";
			$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
			while ($r = db_fetch_array($q)) {
				$kontonr = creditorOrderKontonrNumber($r['kontonr'], false);
				if ($kontonr === null) {
					continue;
				}
				$kontonr = creditorOrderKontonrRound($kontonr);
				if (creditorOrderKontonrCompare($kontonr, $from) >= 0 && creditorOrderKontonrCompare($kontonr, $to) <= 0) {
					$matches[] = db_escape_string($r['kontonr']);
				}
			}
			return $matches ? "ordrer.kontonr IN ('" . implode("','", $matches) . "')" : "1=0";
		}
		return "ordrer.kontonr = '" . db_escape_string($term) . "'";
	}
}
