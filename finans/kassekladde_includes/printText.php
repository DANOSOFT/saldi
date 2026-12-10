<?php
// --- finans/kassekladde_includes/printText.php --- 2026-11-30 ---
// Copyright (c) 2026 Danosoft ApS
// Licensed under the GNU General Public License, version 2 or later.
// 20261130 CL/LH A journal text field prints as wrapping text; an input is cut at its width on paper.

/**
 * Print-only copy of a journal text field, shown instead of the input when the journal is printed.
 *
 * The page's beforeprint handler refreshes it from the input, so text typed after the page loaded prints too.
 *
 * @param string|null $value The field's value as the page writes it into the input.
 * @param string $charset Page character encoding.
 * @return string A span, hidden on screen, holding the value as text.
 */
function kkPrintText(?string $value, string $charset): string {
	return "<span class='kk-print-text'>" . htmlspecialchars((string)$value, ENT_QUOTES, $charset, false) . "</span>";
}
