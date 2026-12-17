<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/formFuncIncludes/mailRepeatCheck.php --- ver 5.1.1 --- 2026-12-17 ---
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
// http://www.saldi.dk/dok/GNU_GPL_v2.html
//
// Copyright (c) 2003-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20261217 CL/SZ MB-250 Created: the 30-second repeat-send check of sendMail.php and oldSendMail.php, kept as data.
//                The old check wrote the last mail into temp/<db>/mailchk.php as PHP source and included it on the next send.
//                The file keeps a hash of the mail, not its text, so the bytes compare alike in any charset (LATIN9 too).

if (!function_exists('mailRepeatKey')) {
	/**
	 * A hash of the order, address, subject and file of a mail, compared byte for byte whatever their charset.
	 *
	 * @param mixed $ordreId the order id
	 * @param string $email the recipient address
	 * @param string $subjekt the subject
	 * @param string $filnavn the attached file
	 * @return string the hash, as 64 hex characters
	 */
	function mailRepeatKey($ordreId, $email, $subjekt, $filnavn)
	{
		return hash('sha256', serialize(array((string)$ordreId, (string)$email, (string)$subjekt, (string)$filnavn)));
	}
}

if (!function_exists('mailRepeatTooSoon')) {
	/**
	 * Whether the same mail (order, address, subject and file) was sent less than 30 seconds ago.
	 *
	 * Reads the last sent mail from <tempDir>/mailchk.json as data. A mailchk.php left by the old check is deleted
	 * unread, so it is never included.
	 *
	 * @param string $tempDir the tenant's temp folder, e.g. "../temp/$db"
	 * @param mixed $ordreId the order id
	 * @param string $email the recipient address
	 * @param string $subjekt the subject
	 * @param string $filnavn the attached file
	 * @param int $now the time now, as a Unix timestamp
	 * @return bool true when the same mail went out less than 30 seconds ago
	 */
	function mailRepeatTooSoon($tempDir, $ordreId, $email, $subjekt, $filnavn, $now)
	{
		if (is_file("$tempDir/mailchk.php")) {
			@unlink("$tempDir/mailchk.php");
		}
		$raw = is_file("$tempDir/mailchk.json") ? @file_get_contents("$tempDir/mailchk.json") : false;
		$last = is_string($raw) ? json_decode($raw, true) : null;
		if (!is_array($last)) {
			return false;
		}
		return ($last['key'] ?? '') === mailRepeatKey($ordreId, $email, $subjekt, $filnavn)
			&& (int)$now < (int)($last['tid'] ?? 0) + 30;
	}
}

if (!function_exists('mailRepeatRemember')) {
	/**
	 * Notes the mail about to be sent, for mailRepeatTooSoon() on the next send.
	 *
	 * @param string $tempDir the tenant's temp folder, e.g. "../temp/$db"
	 * @param mixed $ordreId the order id
	 * @param string $email the recipient address
	 * @param string $subjekt the subject
	 * @param string $filnavn the attached file
	 * @param int $now the time now, as a Unix timestamp
	 * @return void
	 */
	function mailRepeatRemember($tempDir, $ordreId, $email, $subjekt, $filnavn, $now)
	{
		$data = json_encode(array('key' => mailRepeatKey($ordreId, $email, $subjekt, $filnavn), 'tid' => (int)$now));
		@file_put_contents("$tempDir/mailchk.json", $data, LOCK_EX);
	}
}
