<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/stdFunc/customerNotes.php --- ver 5.1.1 --- 2026-12-14 ---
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
// 20261214 CL/MMR SST-1100 Created: the customer card's Bemærkning (adresser.notes) as HTML text and as an overlib hover.
//                 The order pages and Ret abonnementsordrer show it as typed instead of as part of the page.
//                 On a LATIN9 installation the characters ISO-8859-1 lacks (€ Š š Ž ž Œ œ Ÿ) are written as character references.
//                 Codex round 3: only on PostgreSQL LATIN9; MySQL's latin1 is Windows-1252, which the page shows as is.
//                 The hover text is turned into ASCII from the database's own charset (customerNotesDbEncoding()).

include_once(__DIR__ . '/jsString.php');

if (!function_exists('customerNotesDbEncoding')) {
	/**
	 * The charset of the text the database hands this request (includes/db_query.php, db_connect()): UTF-8 on a UTF8
	 * installation, Windows-1252 for MySQL's latin1 (SET NAMES 'latin1') and ISO-8859-15 for PostgreSQL's LATIN9.
	 *
	 * @return string 'UTF-8', 'Windows-1252' or 'ISO-8859-15'.
	 */
	function customerNotesDbEncoding() {
		global $db_encode, $db_type;
		if ($db_encode == 'UTF8') return 'UTF-8';
		$type = strtolower((string)$db_type);
		return ($type == 'mysql' || $type == 'mysqli') ? 'Windows-1252' : 'ISO-8859-15';
	}
}

if (!function_exists('customerNotesHtml')) {
	/**
	 * The customer card's Bemærkning as HTML text: every character shows as typed, a line break becomes <br>.
	 *
	 * A non-UTF8 page declares ISO-8859-1 (includes/online.php), which a browser reads as Windows-1252. That is what
	 * MySQL's latin1 is, so its bytes show as stored. PostgreSQL's LATIN9 is ISO-8859-15: the eight characters where
	 * it differs (€ Š š Ž ž Œ œ Ÿ) are written as character references, so € does not show as ¤.
	 * Only for text that is shown, never for a form field that is posted back: a browser would post the reference's
	 * character in the page charset, not the stored byte.
	 *
	 * @param string|null $notes   adresser.notes as stored.
	 * @param string      $charset The page charset ($charset from includes/online.php).
	 * @return string HTML text, safe inside an element or a quoted attribute.
	 */
	function customerNotesHtml($notes, $charset) {
		$html = htmlspecialchars((string)$notes, ENT_QUOTES | ENT_SUBSTITUTE, $charset);
		if (customerNotesDbEncoding() == 'ISO-8859-15') {
			$html = strtr($html, array(
				"\xA4" => '&#8364;', "\xA6" => '&#352;', "\xA8" => '&#353;', "\xB4" => '&#381;',
				"\xB8" => '&#382;', "\xBC" => '&#338;', "\xBD" => '&#339;', "\xBE" => '&#376;',
			));
		}
		return str_replace(array("\r\n", "\r", "\n"), '<br>', $html);
	}
}

if (!function_exists('customerNotesOverlib')) {
	/**
	 * An onmouseover value that shows the customer card's Bemærkning in an overlib box, ready to put inside
	 * a double-quoted attribute. overlib writes its text as HTML, so the note is first made HTML text
	 * (customerNotesHtml()); on a non-UTF8 installation every other non-ASCII character is then written as a
	 * character reference from the database's own charset (customerNotesDbEncoding()), so the text is ASCII and
	 * jsString() hands it on unchanged; jsString() makes it a JavaScript string, and the whole value is escaped
	 * for the attribute.
	 *
	 * @param string|null $notes   adresser.notes as stored.
	 * @param string      $charset The page charset ($charset from includes/online.php).
	 * @return string The escaped attribute value, e.g. return overlib(&quot;...&quot;, WIDTH=800);
	 */
	function customerNotesOverlib($notes, $charset) {
		$html = customerNotesHtml($notes, $charset);
		$encoding = customerNotesDbEncoding();
		if ($encoding != 'UTF-8') {
			$html = mb_encode_numericentity(mb_convert_encoding($html, 'UTF-8', $encoding), array(0x80, 0x10FFFF, 0, 0x1FFFFF), 'UTF-8');
		}
		$js = 'return overlib(' . jsString(array($html)) . ', WIDTH=800);';
		return htmlspecialchars($js, ENT_QUOTES, 'UTF-8');
	}
}
