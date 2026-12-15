<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- lager/udlobsrapportHelper.php --- ver 5.1.1 --- 2026-12-06 ---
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
// 20261206 GEM/LH Extracted expiry cutoff and per-row preparation helpers from lager/udlobsrapport.php.

if (!function_exists('udlobsrapport_cutoff_dates')) {
	/**
	 * Compute cutoff and warning dates using the legacy strtotime expressions.
	 *
	 * @param int $filter_days Positive day window for end_date, or <= 0 for none.
	 * @param int $warning_days Near-expiry warning horizon in days.
	 * @param int|null $now Optional Unix reference timestamp (defaults to time()).
	 * @return array{
	 *   today: string,         Reference local date (Y-m-d).
	 *   end_date: string|null, Inclusive expiry cutoff (Y-m-d), or null.
	 *   warning_date: string,  Inclusive warning cutoff (Y-m-d).
	 * }
	 */
	function udlobsrapport_cutoff_dates(int $filter_days, int $warning_days = 30, ?int $now = null): array {
		$ts = $now ?? time();
		return array(
			'today' => date('Y-m-d', $ts),
			'end_date' => $filter_days > 0 ? date('Y-m-d', strtotime("+$filter_days days", $ts)) : null,
			'warning_date' => date('Y-m-d', strtotime("+$warning_days days", $ts)),
		);
	}
}

if (!function_exists('udlobsrapport_prepare_row')) {
	/**
	 * Prepare one expiry-report row for streaming HTML or CSV output.
	 *
	 * @param array<string, mixed> $row Single batch_kob + varer row.
	 * @param array<int|string, string> $lagernavn Map of warehouse code to label.
	 * @param int $warning_days Near-expiry warning horizon in days.
	 * @param int|null $now Optional Unix reference timestamp (null delegates to live FEFO helpers).
	 * @return array{
	 *   days: int|null,         Days until expiry, or null without due_date.
	 *   status: string,         'expired', 'warning', 'ok', or 'none'.
	 *   bg: string,             Inline row background style attribute, or empty string.
	 *   value: float|int,       Stock value (rest * kostpris).
	 *   lager_name: int|string, Resolved warehouse label or code fallback.
	 *   due_date_dk: mixed,     Danish-formatted expiry date from dkdato().
	 *   rest_dk: mixed,         Danish-formatted remaining stock from dkdecimal().
	 *   value_dk: mixed,        Danish-formatted stock value from dkdecimal($value, 2).
	 *   csv: array<int, mixed>, Semicolon CSV column values.
	 * }
	 */
	function udlobsrapport_prepare_row(array $row, array $lagernavn, int $warning_days = 30, ?int $now = null): array {
		$due_date = $row['due_date'] ?? null;
		if ($now === null) {
			$days = days_until_expiry($due_date);
			$status = batch_expiry_status($due_date, $warning_days);
		} elseif (!$due_date) {
			$days = null;
			$status = 'none';
		} else {
			$cutoffs = udlobsrapport_cutoff_dates(0, $warning_days, $now);
			$diff = (new DateTime($cutoffs['today']))->diff(new DateTime($due_date));
			$days = $diff->invert ? -$diff->days : $diff->days;
			if ($due_date < $cutoffs['today']) $status = 'expired';
			elseif ($due_date <= $cutoffs['warning_date']) $status = 'warning';
			else $status = 'ok';
		}

		$rest = $row['rest'];
		$value = $rest * $row['kostpris'];
		$bg = '';
		if ($status == 'expired') $bg = "style='background-color:#ffcccc;'";
		elseif ($status == 'warning') $bg = "style='background-color:#ffffcc;'";
		elseif ($status == 'ok') $bg = "style='background-color:#ccffcc;'";

		$lager_nr = $row['lager'] ? $row['lager'] : 1;
		$lager_name = isset($lagernavn[$lager_nr]) ? $lagernavn[$lager_nr] : $lager_nr;
		$csv = array($row['varenr'], $row['beskrivelse'], $row['batch_no'], $due_date, $days, $rest, number_format($value, 2, ',', '.'), $lager_name);

		return array(
			'days' => $days, 'status' => $status, 'bg' => $bg, 'value' => $value, 'lager_name' => $lager_name,
			'due_date_dk' => dkdato($due_date), 'rest_dk' => dkdecimal($rest), 'value_dk' => dkdecimal($value, 2), 'csv' => $csv,
		);
	}
}
