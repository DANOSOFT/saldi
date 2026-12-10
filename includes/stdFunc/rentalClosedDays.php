<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/stdFunc/rentalClosedDays.php --- ver 5.1.1 --- 2026-12-10 ---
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
// 20261111 CL/MMR SST-999 Created. The end of a booking from the public booking page or mysale, moved one day on for every closed day in the period.
//                 The bookings used strtotime() on rentalclosed.day, which is a unix time, so every closed day read as false and was never counted.
// 20261210 CL/MMR SST-999 rental_extend_for_closed_days() compares calendar dates, so a closed first day counts also when the booking starts later that day (Codex round 13).

if (!function_exists('rental_extend_for_closed_days')) {
	/**
	 * The end of a booking moved one day on for every closed day from the start to the end, both included.
	 *
	 * $closedDays are rentalclosed.day values: the unix time of the day at local midnight, as rental.php
	 * insertClosedDay stores them. Days are compared, not times (PHP's timezone, includes/settings.php): a
	 * closed day counts when its date is from the start's date to the end's date, also when the request
	 * carries a time of day, and two values on the same day count once. The days are taken in date order and
	 * compared with the end as moved so far, so a closed day the move reaches is counted too.
	 *
	 * @param int|false $from Start of the booking, unix time (strtotime of start_date; may carry a time of day).
	 * @param int|false $to End of the booking, unix time (strtotime of end_date; may carry a time of day).
	 * @param array<int, int|string|null> $closedDays rentalclosed.day values; values that are not numbers are skipped.
	 * @return int|false $to moved one calendar day on per closed day, at the same time of day.
	 *                   $to unchanged when $from or $to is not an int (a date that could not be read).
	 */
	function rental_extend_for_closed_days($from, $to, array $closedDays) {
		if (!is_int($from) || !is_int($to)) return $to;
		$days = array();
		foreach ($closedDays as $day) {
			if (!is_numeric($day)) continue;
			$days[date('Y-m-d', (int)$day)] = true;
		}
		ksort($days);
		$firstDay = date('Y-m-d', $from);
		foreach (array_keys($days) as $ymd) {
			if ($ymd >= $firstDay && $ymd <= date('Y-m-d', $to)) {
				$to = strtotime('+1 day', $to);
			}
		}
		return $to;
	}
}

if (!function_exists('rental_closed_days')) {
	/**
	 * Every closed day of the connected account, in date order.
	 *
	 * @return list<string> rentalclosed.day values as the database returns them: the unix time of the day
	 *                      at local midnight, as a string. Empty when no day is closed.
	 */
	function rental_closed_days() {
		$days = array();
		$query = db_select("SELECT day FROM rentalclosed ORDER BY day", __FILE__ . " linje " . __LINE__);
		while ($row = db_fetch_array($query)) {
			$days[] = $row["day"];
		}
		return $days;
	}
}
