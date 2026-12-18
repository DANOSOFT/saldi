<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/stdFunc/jsString.php --- ver 5.1.1 --- 2026-12-18 ---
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
// 20260930 CL/NTR Created from serialnumber.php so other pages can replace addslashes() in JavaScript strings.
// 20261218 CL/MMR SST-1163 New optional $legacyEncoding: a caller whose LATIN9 text was typed in the browser (Windows-1252, € – ’ as 0x80 0x96 0x92) passes 'Windows-1252', so those characters no longer become invisible control characters.
//                 The default stays ISO-8859-15, because catalogue text is stored that way (€ as 0xA4) and reaches many dialogs (Codex r2).

if (!function_exists('jsString')) {
	/**
	 * Turns text into a quoted JavaScript string literal, including the surrounding double quotes.
	 *
	 * Legacy (non-UTF8) databases return single-byte text, which json_encode() rejects, so each part is
	 * converted to UTF-8 on its own before the parts are concatenated. A LATIN9 database holds text in two
	 * single-byte charsets: what the browser typed is Windows-1252 (the pages say ISO-8859-1; € is 0x80,
	 * – 0x96, ’ 0x92), while catalogue and price-list text is stored as ISO-8859-15 (€ is 0xA4). The bytes
	 * cannot tell them apart, so the caller says which: the default is ISO-8859-15, and a caller whose parts
	 * are browser text (with findtekst() translations, ISO-8859-1, which reads the same) passes 'Windows-1252'.
	 * Non-ASCII characters are
	 * emitted as \uXXXX escapes, so the output is ASCII and valid in either page charset.
	 * < > & ' " are escaped too, so the literal cannot break out of a <script> block. Inside an
	 * HTML attribute (e.g. onclick="...") also wrap the result in htmlspecialchars($js, ENT_QUOTES, 'UTF-8').
	 *
	 * @param string[] $parts          Text pieces, concatenated in order (translations, user data, separators).
	 * @param string   $legacyEncoding The charset of the pieces on a non-UTF8 database ('ISO-8859-15' or 'Windows-1252'); ignored on UTF8.
	 * @return string The JavaScript string literal.
	 */
	function jsString(array $parts, $legacyEncoding = "ISO-8859-15") {
		global $db_encode;
		$text = "";
		foreach ($parts as $part) {
			$text .= ($db_encode == "UTF8") ? $part : mb_convert_encoding($part, "UTF-8", $legacyEncoding);
		}
		return json_encode($text, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
	}
}
