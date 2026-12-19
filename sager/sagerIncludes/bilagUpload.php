<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- sager/sagerIncludes/bilagUpload.php --- ver 5.1.1 --- 2026-12-18 ---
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
// Copyright (c) 2026-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20261211 CL/MMR SST-1134 Created.
//                 The upload on the voucher pages under Sager (bilag_sager.php, bilag_mappe.php, bilag_ansatmappe.php) accept only the file types on one list.
//                 The pages read the new row's id from db_insert_id(), which this file loads.
//                 sagerBilagUploader() gives the uploader's name unescaped, so the pages escape it once in the insert.
//                 sagerBilagIndsaet() returns the id of the page's own insert, or 0 when the insert failed (db_with_exceptions()).
// 20261218 CL/MMR SST-1076 Review: the refusal message escapes the names with ENT_SUBSTITUTE, so a name with an invalid byte is shown, not dropped.

include_once(__DIR__ . '/../../includes/database/compatibility.php');

if (!function_exists('sagerBilagFiltype')) {
	/**
	 * The file types a voucher on a case, a folder or an employee folder may have: documents, images, mails,
	 * archives and videos, the types these pages are used for. A type a web server runs or shows as a page
	 * (php, html, svg, xml, js, ...) is never on the list.
	 *
	 * @return string[] Lower-case extensions without the dot.
	 */
	function sagerBilagTilladteFiltyper() {
		return array(
			'pdf', 'jpg', 'jpeg', 'jfif', 'png', 'gif',
			'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'rtf', 'txt',
			'msg', 'eml', 'zip', 'mp4', 'mov'
		);
	}

	/**
	 * The file type a voucher is stored with: the extension of the uploaded file's name in lower case when it is
	 * on the list, else ''.
	 *
	 * @param string $filnavn The uploaded file's name.
	 * @return string The extension without the dot, or '' when the type is not allowed.
	 */
	function sagerBilagFiltype($filnavn) {
		$filtype = strtolower((string)pathinfo((string)$filnavn, PATHINFO_EXTENSION));
		return in_array($filtype, sagerBilagTilladteFiltyper(), true) ? $filtype : '';
	}

	/**
	 * The posted files whose type is not allowed. Empty names (no file chosen in that field) are skipped.
	 *
	 * @param mixed $navne The names PHP received for uploadedfile[] ($_FILES['uploadedfile']['name']).
	 * @return string[] The refused names, without any path.
	 */
	function sagerBilagAfvisteFiler($navne) {
		$afviste = array();
		foreach ((array)$navne as $navn) {
			$navn = basename((string)$navn);
			if ($navn !== '' && sagerBilagFiltype($navn) === '') {
				$afviste[] = $navn;
			}
		}
		return $afviste;
	}

	/**
	 * The message on the upload form when one or more files have a type that is not allowed.
	 *
	 * @param string[] $afviste The refused names.
	 * @param string $charset The page's charset.
	 * @param int $sprogId The user's language.
	 * @return string HTML-safe text.
	 */
	function sagerBilagAfvistBesked(array $afviste, $charset, $sprogId) {
		$navne = htmlspecialchars(implode(', ', $afviste), ENT_QUOTES | ENT_SUBSTITUTE, $charset); // ENT_SUBSTITUTE replaces a byte that is invalid in the charset, so no name is dropped
		return sprintf(findtekst('9503|Filtypen er ikke tilladt: %s. Tilladte filtyper: %s.', $sprogId), $navne, implode(', ', sagerBilagTilladteFiltyper()));
	}

	/**
	 * Who uploads, unescaped, for the voucher row's hvem: the employee's name when the user has an employee, else the
	 * user name. includes/online.php sets $ansat_navn to the already escaped $brugernavn for a user without an employee,
	 * so that one is not used here; for an auditor (revisor) session it sets neither $ansat_id nor $ansat_navn.
	 *
	 * @param int|null $ansatId The user's employee ($ansat_id), 0 or null for none.
	 * @param string|null $ansatNavn The employee's name ($ansat_navn).
	 * @param string|null $brugernavnRaw The user name, unescaped ($brugernavn_raw).
	 * @return string The name to escape into the insert.
	 */
	function sagerBilagUploader($ansatId, $ansatNavn, $brugernavnRaw) {
		return ((int)$ansatId > 0) ? (string)$ansatNavn : (string)$brugernavnRaw;
	}

	/**
	 * Inserts one voucher row and returns the id this insert created. The insert runs inside db_with_exceptions(), so a
	 * failed insert throws before any id is read (on MySQL/MariaDB no LAST_INSERT_ID() of an earlier insert) and is
	 * logged in temp/<db>/.ht_modify.log or .ht_select.log by the database layer.
	 *
	 * @param string $qtxt The INSERT, without RETURNING.
	 * @param string $spor The caller's trace (__FILE__ . " linje " . __LINE__).
	 * @return int The new row's id, 0 when the insert failed or returned no id (then nothing may be stored).
	 */
	function sagerBilagIndsaet($qtxt, $spor) {
		try {
			$id = (int)db_with_exceptions(function () use ($qtxt, $spor) {
				return db_insert_id($qtxt, $spor);
			});
		} catch (RuntimeException $fejl) {
			return 0;
		}
		return ($id > 0) ? $id : 0;
	}
}
