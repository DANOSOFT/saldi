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
//                 It escapes only < and >, so the browser decodes every stored character reference and byte as before, also &eacute or &#39 without a semicolon (Codex round 2).

if (!function_exists('orderNoteTextareaValue')) {
	/**
	 * "Bemærkning til ordre" (ordrer.notes) escaped for the orderNoteText textarea on the order page.
	 *
	 * The note can come from a webshop (api/rest_api.php, the Shopify import), so it must not be able to
	 * end the textarea and add markup to the page. Inside a textarea the browser treats nothing but
	 * </textarea as markup and decodes character references in the rest, so escaping < and > is enough,
	 * and & is left alone on purpose: every reference already in a stored note (the shop API stores &#39;,
	 * also &apos;, or &eacute without a semicolon) is decoded by the browser exactly as before the fix.
	 * htmlspecialchars() with double_encode false would escape the & of a reference without a semicolon
	 * and change what the user sees and saves. The bytes are not changed either, so æøå stay as they are
	 * on UTF-8 and LATIN9 installs and an invalid byte never empties the field, which is saved again on
	 * submit. The stored value is not changed.
	 *
	 * @param string|null $text ordrer.notes
	 * @return string The textarea content
	 */
	function orderNoteTextareaValue($text) {
		return str_replace(array('<', '>'), array('&lt;', '&gt;'), (string) $text);
	}
}
