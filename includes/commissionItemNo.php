<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/commissionItemNo.php --- ver 5.1.1 --- 2026-11-16 ---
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
// 20261116 CL/MMR SST-1020 Created: reads the customer number from a kommission item number with any number of digits (kbsil4999, kbsil10000), so 5-digit customers work.

if (!function_exists('commissionItemNoAccount')) {
	/**
	 * The customer account number in a kommission item number: «kb» (used) or «kn» (new), a 3-character shop code and
	 * the account number, e.g. kbsil4999 -> '4999', kbsil10000 -> '10000'.
	 *
	 * @param string $itemNo Item number (varer.varenr).
	 * @return string The account number, or '' when $itemNo is not a kommission item number.
	 */
	function commissionItemNoAccount($itemNo) {
		if (preg_match('/^k[bn][^0-9]{3}([1-9][0-9]*)$/i', (string)$itemNo, $m)) {
			return $m[1];
		}
		return '';
	}
}
