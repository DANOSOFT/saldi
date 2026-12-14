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

include_once(__DIR__ . '/jsString.php');

if (!function_exists('customerNotesHtml')) {
	/**
	 * The customer card's Bemærkning as HTML text: every character shows as typed, a line break becomes <br>.
	 *
	 * @param string|null $notes   adresser.notes as stored.
	 * @param string      $charset The page charset ($charset from includes/online.php).
	 * @return string HTML text, safe inside an element or a quoted attribute.
	 */
	function customerNotesHtml($notes, $charset) {
		$html = htmlspecialchars((string)$notes, ENT_QUOTES | ENT_SUBSTITUTE, $charset);
		return str_replace(array("\r\n", "\r", "\n"), '<br>', $html);
	}
}

if (!function_exists('customerNotesOverlib')) {
	/**
	 * An onmouseover value that shows the customer card's Bemærkning in an overlib box, ready to put inside
	 * a double-quoted attribute. overlib writes its text as HTML, so the note is first made HTML text
	 * (customerNotesHtml()), then a JavaScript string (jsString(), which also converts LATIN9 to UTF-8),
	 * and the whole value is escaped for the attribute.
	 *
	 * @param string|null $notes   adresser.notes as stored.
	 * @param string      $charset The page charset ($charset from includes/online.php).
	 * @return string The escaped attribute value, e.g. return overlib(&quot;...&quot;, WIDTH=800);
	 */
	function customerNotesOverlib($notes, $charset) {
		$js = 'return overlib(' . jsString(array(customerNotesHtml($notes, $charset))) . ', WIDTH=800);';
		return htmlspecialchars($js, ENT_QUOTES, 'UTF-8');
	}
}
