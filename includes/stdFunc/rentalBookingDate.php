<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/stdFunc/rentalBookingDate.php --- ver 5.1.1 --- 2026-12-19 ---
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
// 20261219 CL/MMR SST-1122 Created. The day a public booking (remoteBooking/api.php, mysale/api.php ?createBooking) starts or ends, read strictly as YYYY-MM-DD.
//                 strtotime() took anything it could read, so 2026-02-30 became 2 March, 10/12/2026 became 12 October and a time of day was stored with the hold.
//                 Year 0000 is no day either: PostgreSQL does not take it in the order's dates (Codex round 1).

if (!function_exists('rental_booking_day')) {
	/**
	 * A booking day from the public booking pages, as unix time at local midnight (PHP's timezone, includes/settings.php),
	 * the way remoteBooking/index.js and mysale/remote.js send it (localDay(): YYYY-MM-DD) and strtotime() read it before.
	 * Anything else is no day: another format, a time of day, a date that does not exist (2026-02-30), year 0000, or a
	 * value that is not a string.
	 *
	 * @param mixed $text start_date or end_date from the createBooking request.
	 * @return int|false Unix time of the day at local midnight, or false when $text is not a day written as YYYY-MM-DD.
	 */
	function rental_booking_day($text) {
		if (!is_string($text) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})\z/', $text, $m)) return false;
		// checkdate() refuses a day that does not exist (2026-02-30), and year 0000, which PHP reads but PostgreSQL does
		// not take in the order's dates, so the hold would be saved and its order would fail
		if ((int)$m[1] < 1 || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) return false;
		$day = DateTime::createFromFormat('!Y-m-d', $text);
		if ($day === false || $day->format('Y-m-d') !== $text) return false;
		return $day->getTimestamp();
	}
}
