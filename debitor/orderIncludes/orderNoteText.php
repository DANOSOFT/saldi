<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- debitor/orderIncludes/orderNoteText.php --- ver 5.1.1 --- 2026-12-07 ---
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
// 20261207 CL/MMR SST-1095 Created. The order page (debitor/ordre.php) prints "Bemærkning til ordre" (ordrer.notes) through orderNoteTextareaValue().
//                 It uses the HTML5 entity table, so a stored entity the browser shows, such as &apos;, is not escaped a second time (Codex).

if (!function_exists('orderNoteTextareaValue')) {
	/**
	 * "Bemærkning til ordre" (ordrer.notes) escaped for the orderNoteText textarea on the order page.
	 *
	 * The note can come from a webshop (api/rest_api.php, the Shopify import), so it is printed as
	 * text, never as markup. The page's own charset is used, so æøå stay as they are on LATIN9
	 * installs. An entity already in the stored note (the shop API stores &#39; for an apostrophe,
	 * or a named HTML5 entity such as &apos;) is left as it is, so the user sees the same text as
	 * before. The HTML5 entity table is used, as that is what the browser decodes the textarea with.
	 * A byte that is not valid in the charset is replaced instead of emptying the field, as the field
	 * is saved again on submit.
	 * The stored value is not changed.
	 *
	 * @param string|null $text    ordrer.notes
	 * @param string      $charset The page charset from includes/online.php (UTF-8 or ISO-8859-1)
	 * @return string The textarea content
	 */
	function orderNoteTextareaValue($text, $charset) {
		return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, $charset, false);
	}
}
