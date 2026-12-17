<?php
// --- includes/docsIncludes/poolAmountNormalizer.php ---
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
//
// Copyright (c) 2003-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20260721 CL/SZ Added normalizePoolAmount() for the Bilagsmatch scoring engine, shared
//                  between extractInvoiceHandler.php's save path and the pool_files.norm_amount
//                  backfill in opdat_4.3.php.
// 20260909 CDX/MJ SST-775 normalizePoolAmount(): read an accounting credit "(1.234,56)" as
//                  negative. Only a literal '-' set the sign, so a parenthesised credit was
//                  normalized to a positive norm_amount and could only ever match a debit.
//                  NB: rows written before this change keep their positive norm_amount until
//                  the pool file is saved again.
// 20261130 CL/LH poolRowAmountDate(): the amount, norm_amount and file_date every pool_files writer stores, from one place.
//                norm_amount is what Bilagsmatch scores on, and file_date must be a date it can read.
//                poolNormAmountSql(): norm_amount written with three decimals and only when it fits NUMERIC(15,3); a date is kept only when it is a whole, real date.
//                poolParseDate(): the document date is read from an allow-list of shapes (yyyy-mm-dd, dd-mm-yyyy and dd-mm-yy day first as usdate(), month names) with an optional time in range, without strtotime().
//                Anything else is no date, so 2026-02-31 08:00:00 is not rolled over to 2026-03-03 and 2026-11-30 99:99:99 is not kept.

require_once __DIR__ . '/poolDateNormalizer.php';

if (!function_exists('normalizePoolAmount')) {
	/**
	 * Parses a free-form amount string (as extracted from an invoice PDF/image) into a
	 * plain numeric value, handling the Danish/EU and US thousands/decimal conventions:
	 *   "1.234,56" -> 1234.56   (dot = thousands, comma = decimal)
	 *   "1,234.56" -> 1234.56   (comma = thousands, dot = decimal)
	 *   "1234.56"  -> 1234.56
	 *   "1.234"    -> 1234      (single separator + exactly 3 trailing digits = thousands
	 *                            grouping, not a fractional amount - Danish amounts are
	 *                            never written with 3 decimals, so this case is unambiguous
	 *                            enough in practice even though it's not logically provable)
	 *   "1 234,56" -> 1234.56   (space is always a thousands separator)
	 *
	 * @param string|null $raw
	 * @return float|null Null when $raw is empty or not parseable as a number.
	 */
	function normalizePoolAmount($raw) {
		if ($raw === null) return null;
		$raw = trim((string) $raw);
		if ($raw === '') return null;

		$negative = (strpos($raw, '-') !== false);

		// Accounting notation wraps a credit in parentheses instead of signing it:
		// "(1.234,56)" is -1234.56. The strip below removes the parentheses, so the sign has
		// to be read while they are still there. Anchored to the whole value so that a
		// parenthetical elsewhere in the string - "1.234,56 (faktura 123)" - is not read as
		// a sign.
		if (!$negative && preg_match('/^\(.*\d.*\)$/', $raw)) {
			$negative = true;
		}

		// Drop currency symbols/letters/parentheses etc, keep only digits and separators.
		$clean = preg_replace('/[^0-9,.\s]/', '', $raw);
		$clean = str_replace(' ', '', $clean); // spaces are always thousands separators
		if ($clean === '') return null;

		$lastDot   = strrpos($clean, '.');
		$lastComma = strrpos($clean, ',');
		$decimalPos = false;

		if ($lastDot !== false && $lastComma !== false) {
			// Both kinds present: whichever occurs later in the string is the decimal point.
			$decimalPos = max($lastDot, $lastComma);
		} elseif ($lastComma !== false && substr_count($clean, ',') === 1) {
			// Single comma: decimal separator, unless followed by exactly 3 digits.
			if ((strlen($clean) - $lastComma - 1) !== 3) $decimalPos = $lastComma;
		} elseif ($lastDot !== false && substr_count($clean, '.') === 1) {
			if ((strlen($clean) - $lastDot - 1) !== 3) $decimalPos = $lastDot;
		}
		// Repeated occurrences of a single separator (e.g. "1.234.567") are always
		// thousands grouping, so $decimalPos stays false and everything gets stripped below.

		if ($decimalPos !== false) {
			$intPart  = preg_replace('/[.,]/', '', substr($clean, 0, $decimalPos));
			$fracPart = preg_replace('/[.,]/', '', substr($clean, $decimalPos + 1));
			$clean = $intPart . '.' . $fracPart;
		} else {
			$clean = preg_replace('/[.,]/', '', $clean);
		}

		if ($clean === '' || !is_numeric($clean)) return null;
		$value = (float) $clean;
		if ($negative) $value = -abs($value);
		return round($value, 3);
	}
}

if (!function_exists('normalizePoolCurrency')) {
	/**
	 * Maps a free-form currency string (as extracted from an invoice PDF/image, or typed
	 * by a user) to an ISO 4217 code. fetchbilagsmatch.php's currency hard gate compares
	 * pf.currency to the journal line's currency with a plain UPPER(TRIM(...)) - that
	 * catches whitespace/case but not aliases like "kr" or "kr." for DKK, so an invoice
	 * extracted with a non-ISO currency string would silently never match anything,
	 * regardless of how well amount/date/text otherwise line up.
	 *
	 * @param string|null $raw
	 * @return string|null Null when $raw is empty. Falls back to the trimmed/uppercased
	 *   input unchanged when it isn't a recognized alias (better than discarding it).
	 */
	function normalizePoolCurrency($raw) {
		if ($raw === null) return null;
		$raw = trim((string) $raw);
		if ($raw === '') return null;

		$symbolAliases = ['€' => 'EUR', '$' => 'USD', '£' => 'GBP'];
		if (isset($symbolAliases[$raw])) return $symbolAliases[$raw];

		$upper = rtrim(strtoupper($raw), '.');
		$wordAliases = [
			'KR' => 'DKK', 'DKR' => 'DKK', 'KRONER' => 'DKK', 'DANSKE KRONER' => 'DKK',
			'EURO' => 'EUR',
			'DOLLAR' => 'USD', 'DOLLARS' => 'USD',
			'PUND' => 'GBP',
			'NKR' => 'NOK', 'NORSKE KRONER' => 'NOK',
			'SKR' => 'SEK', 'SVENSKE KRONER' => 'SEK',
		];
		return $wordAliases[$upper] ?? $upper;
	}
}

if (!function_exists('poolNormAmountSql')) {
	/**
	 * norm_amount as an SQL number: three decimals, never PHP's float notation ("1.0E+12"), and only within the column's
	 * NUMERIC(15,3), so a misread amount can't fail the statement it is written in.
	 *
	 * @param float|null $norm normalizePoolAmount()'s result.
	 * @return string|null The number, or null when there is none or it does not fit.
	 */
	function poolNormAmountSql($norm) {
		if ($norm === null || !is_finite((float)$norm)) {
			return null;
		}
		$text = number_format((float)$norm, 3, '.', '');
		return (strlen(ltrim(strstr($text, '.', true), '-')) > 12) ? null : $text;
	}
}

if (!function_exists('poolParseDate')) {
	/**
	 * A document date as typed or read, as yyyy-mm-dd, or null. An allow-list: only these shapes are read, and never with
	 * strtotime(), which guesses at anything and rolls an impossible day over (2026-02-31 became 2026-03-03).
	 *   yyyy-mm-dd (also with . or /)
	 *   dd-mm-yyyy and dd-mm-yy, day first, separated by -, ., / or a space ("21 11 26"); a two-digit year is 20yy, as usdate() reads it.
	 *     Always day first: 01-13-2026 is no date (no month 13), not 13 January.
	 *   a Danish or English month name: "17. oktober 2025", "17-okt-25", "October 17, 2025"
	 * Each may end in a time (hh:mm or hh:mm:ss, after spaces or a T), which must be 00-23:00-59:00-59; the time is not kept.
	 * The day must exist in its month (checkdate()). Anything else is null.
	 *
	 * @param string|null $raw
	 * @return string|null
	 */
	function poolParseDate($raw) {
		$text = trim(preg_replace('/\s+/u', ' ', (string)$raw));
		if ($text === '') {
			return null;
		}
		// The whitespace is one space now: a time follows after it, after a T, or both
		$time = '(?:(?: ?T ?| )(\d{1,2}):(\d{2})(?::(\d{2}))?)?';
		$months = array(
			'januar' => 1, 'january' => 1, 'jan' => 1, 'februar' => 2, 'february' => 2, 'feb' => 2, 'marts' => 3, 'march' => 3, 'mar' => 3,
			'april' => 4, 'apr' => 4, 'maj' => 5, 'may' => 5, 'juni' => 6, 'june' => 6, 'jun' => 6, 'juli' => 7, 'july' => 7, 'jul' => 7,
			'august' => 8, 'aug' => 8, 'september' => 9, 'sept' => 9, 'sep' => 9, 'oktober' => 10, 'october' => 10, 'okt' => 10, 'oct' => 10,
			'november' => 11, 'nov' => 11, 'december' => 12, 'dec' => 12,
		);
		$monthNames = implode('|', array_map(function ($name) {
			return preg_quote($name, '/');
		}, array_keys($months)));
		$tail = null;
		if (preg_match('/^(\d{4})([-.\/])(\d{1,2})\2(\d{1,2})' . $time . '$/', $text, $m)) {
			list($year, $month, $day, $tail) = array((int)$m[1], (int)$m[3], (int)$m[4], array_slice($m, 5));
		} elseif (preg_match('/^(\d{1,2})([-.\/ ])(\d{1,2})\2(\d{4}|\d{2})' . $time . '$/', $text, $m)) {
			list($day, $month, $year, $tail) = array((int)$m[1], (int)$m[3], (int)$m[4], array_slice($m, 5));
			if (strlen($m[4]) === 2) {
				$year += 2000;
			}
		} elseif (preg_match('/^(\d{1,2})\.? ?[-.\/]? ?(' . $monthNames . ')\.? ?[-.\/]? ?(\d{4}|\d{2})' . $time . '$/i', $text, $m)) {
			list($day, $month, $year, $tail) = array((int)$m[1], $months[strtolower($m[2])], (int)$m[3], array_slice($m, 4));
			if (strlen($m[3]) === 2) {
				$year += 2000;
			}
		} elseif (preg_match('/^(' . $monthNames . ')\.? (\d{1,2}),? (\d{4})' . $time . '$/i', $text, $m)) {
			list($month, $day, $year, $tail) = array($months[strtolower($m[1])], (int)$m[2], (int)$m[3], array_slice($m, 4));
		} else {
			return null;
		}
		if (!checkdate($month, $day, $year)) {
			return null;
		}
		if (isset($tail[0]) && $tail[0] !== '' && ((int)$tail[0] > 23 || (int)$tail[1] > 59 || (int)($tail[2] ?? 0) > 59)) {
			return null;
		}
		return sprintf('%04d-%02d-%02d', $year, $month, $day);
	}
}

if (!function_exists('poolRowAmountDate')) {
	/**
	 * The amount, norm_amount and file_date a pool_files writer stores. Bilagsmatch (fetchbilagsmatch.php) scores on norm_amount,
	 * never on the amount text, and on a file_date that starts with yyyy-mm-dd, so every writer derives them here.
	 * An empty date, or one that is not a real date, falls back to $fallbackTime (e.g. the file's mtime), or to none.
	 *
	 * @param string|null $amount       The amount as read or typed, e.g. "1.234,56".
	 * @param string|null $date         The document date as read or typed.
	 * @param int|null    $fallbackTime Unix time for an empty date, or null for none.
	 * @return array{amount: string, norm_amount_sql: string, file_date: string}
	 *   amount and file_date as plain strings (escape them), norm_amount_sql ready for SQL: a number or NULL.
	 */
	function poolRowAmountDate($amount, $date, $fallbackTime = null) {
		$amount = trim((string)$amount);
		$normSql = poolNormAmountSql(normalizePoolAmount($amount));
		// Only a real date is stored (poolParseDate()): Bilagsmatch casts a value that looks like yyyy-mm-dd to a date, and 2026-02-31 would fail its whole query
		$parsed = poolParseDate($date);
		if ($parsed !== null) {
			$fileDate = $parsed;
		} else {
			$fileDate = ($fallbackTime === null) ? '' : date('Y-m-d H:i:s', (int)$fallbackTime);
		}
		return array(
			'amount' => $amount,
			'norm_amount_sql' => ($normSql === null) ? 'NULL' : $normSql,
			'file_date' => $fileDate,
		);
	}
}
