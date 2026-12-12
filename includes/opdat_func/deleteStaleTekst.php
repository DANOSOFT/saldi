<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/opdat_func/deleteStaleTekst.php --- ver 5.1.1 --- 2026-12-11 ---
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
// 20260930 CL/NTR Created from the repeated tekster clean-ups in betweenUpdates.php.
// 20261029 CDX/NTR Accept tekst_key values so reworded keyed TSV rows can purge stale cached translations.
// 20261210 CL/ASR On a LATIN9 installation an old text is also matched as findtekst() stores it there, converted to ISO-8859-1.
//                 So a stale text with æ, ø, å or another letter outside ASCII is removed there too; on UTF-8 the query is the same as before.
// 20261211 CL/ASR Merge with master (MB-135): each form of an old text is escaped with db_escape_string($form, false).
//                 On a LATIN9 connection db_escape_string() now converts UTF-8 to Windows-1252, which made the UTF-8 form the same as the ISO-8859-1 one, so a stale text stored as UTF-8 bytes was no longer removed.

if (!function_exists('deleteStaleTekst')) {
	/**
	 * Deletes tekster rows that still hold an old text, so findtekst() re-seeds them from
	 * importfiler/tekster.csv on the next call.
	 *
	 * findtekst() always prefers an existing database row over tekster.csv, so a reworded text in
	 * the csv never reaches a tenant that already has the old row. Only rows whose text matches an
	 * old value are deleted; texts a customer has edited are left alone. That guard matters because
	 * betweenUpdates.php runs at every login.
	 *
	 * The old texts are UTF-8, as the files that call this are. On a LATIN9 installation ($db_encode
	 * is not 'UTF8', includes/connect.php) the connection speaks LATIN9 (db_connect() in
	 * includes/db_query.php) and findtekst() stores a text converted to ISO-8859-1
	 * (includes/stdFunc/findTxt.php), so there each old text is matched in that form too; its UTF-8
	 * form stays in the match for a row that was stored without the conversion.
	 *
	 * @param int|string|array{0: int, 1: int} $tekstId One tekst_id, one tekst_key, or [from, to] for an inclusive id range.
	 * @param string|string[]           $oldTexts   One old text or a list of them. Matched exactly, or as a
	 *                                              start-of-text match when $prefix is true.
	 * @param int|null                  $sprogId    Language (1 = da, 2 = en, 3 = no). Null matches every language.
	 * @param bool                      $prefix     True to match rows whose text starts with one of $oldTexts.
	 * @return void
	 */
	function deleteStaleTekst($tekstId, $oldTexts, $sprogId = null, $prefix = false) {
		global $db_encode;
		if (is_string($oldTexts)) {
			$oldTexts = array($oldTexts);
		}
		if (!is_array($oldTexts) || !$oldTexts) {
			return;
		}
		if (is_array($tekstId)) {
			$where = "tekst_id between '" . intval($tekstId[0]) . "' and '" . intval($tekstId[1]) . "'";
		} elseif (ctype_digit((string)$tekstId)) {
			$where = "tekst_id = '" . intval($tekstId) . "'";
		} else {
			$where = "tekst_key = '" . db_escape_string((string)$tekstId) . "'";
		}
		if ($sprogId !== null) {
			$where .= " and sprog_id = '" . intval($sprogId) . "'";
		}
		// findtekst() converts with the same test ($db_encode != "UTF8"); a text that is plain ASCII is the same in both forms.
		$latin = ($db_encode != 'UTF8');
		$matches = array();
		foreach ($oldTexts as $oldText) {
			$oldText = (string)$oldText;
			$forms = $latin ? array(mb_convert_encoding($oldText, 'ISO-8859-1', 'UTF-8'), $oldText) : array($oldText);
			foreach (array_unique($forms) as $form) {
				$escaped = db_escape_string($form, false); // both byte forms as they are: master's MB-135 would turn the UTF-8 form into the LATIN9 one
				// left() compares a fixed number of characters, so the text needs no LIKE-wildcard escaping.
				// A LATIN9 connection reads one character per byte.
				$length = $latin ? strlen($form) : mb_strlen($form, 'UTF-8');
				$matches[] = $prefix ? "left(tekst, " . $length . ") = '$escaped'" : "tekst = '$escaped'";
			}
		}
		db_modify("delete from tekster where $where and (" . implode(" or ", $matches) . ")", __FILE__ . " linje " . __LINE__);
	}
}
