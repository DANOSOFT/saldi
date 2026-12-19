<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/commissionShopCode.php --- ver 5.1.1 --- 2026-12-18 ---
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
// 20261218 CL/MMR SST-1164 Created: the part of a kommission item number after the 2-character prefix and the 3-character shop code.
//                 The 5 characters are counted in characters, so a shop code with æ, ø or å (2 bytes in UTF-8) is 3 characters, as the SQL pattern 'kb___' counts it.
//                 The offset is CommissionItemNo::ACCOUNT_OFFSET (includes/constants, Codex).

require_once __DIR__ . '/constants/CommissionItemNo.php';

if (!function_exists('commissionItemNoAfterShopCode')) {
	/**
	 * The part of a kommission item number after its 2-character prefix («kb», «kn», or the prefix Loppeafregning is
	 * given) and its 3-character shop code: the customer's account number, e.g. kbsil10000 -> '10000',
	 * kbsøl10000 -> '10000'.
	 *
	 * The 5 characters are counted in characters when the item number is valid UTF-8 (an UTF8 installation), otherwise
	 * in bytes (a LATIN9 installation, where æ, ø and å are one byte each). The result is not checked: the caller
	 * decides what to do with a part that is empty or not a number.
	 *
	 * @param string|null $itemNo Item number (varer.varenr).
	 * @return string Everything from the 6th character on, or '' when the item number is 5 characters or shorter.
	 */
	function commissionItemNoAfterShopCode($itemNo) {
		$itemNo = (string)$itemNo;
		if (preg_match('//u', $itemNo) === 1) {
			return (string)mb_substr($itemNo, CommissionItemNo::ACCOUNT_OFFSET, null, 'UTF-8');
		}
		return (string)substr($itemNo, CommissionItemNo::ACCOUNT_OFFSET);
	}
}
