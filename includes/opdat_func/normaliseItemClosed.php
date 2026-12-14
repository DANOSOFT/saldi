<?php
// --- includes/opdat_func/normaliseItemClosed.php --- ver 5.1.1 --- 2026-12-14 ---
// Copyright (c) 2026 Danosoft ApS
// SPDX-License-Identifier: GPL-2.0-or-later
// 20261214 CL/SS MB-222 Created: varer.lukket holds '0' or '1', and defaults to '0'.

/**
 * varer.lukket, the item's Udgået flag, is made to hold '0' (active) or '1' (udgået) for every value whose meaning is
 * known, and gets DEFAULT '0', so items inserted without it are no longer NULL:
 * - NULL, '' and zero-like values ('00', '0' with spaces) become '0';
 * - the old checkbox value 'on' (any case) and '1' with spaces become '1'.
 * Any other value, such as one an import sheet's own Lukket column wrote, is left as it is.
 *
 * The default is set last and is what marks the step done. While it is missing, a login runs the two updates, which
 * change nothing a second time, so two logins at once or a login that stops half-way do no harm; once it is there, a
 * login runs one catalog lookup. MariaDB reports a missing default as the text 'NULL', as for ordrelinjer.leveret (MB-73).
 *
 * @param string $dbType $db_type from connect.php
 * @return bool true when this call ran the step
 */
function normaliseItemClosed(string $dbType): bool
{
	$qtxt = "SELECT column_name AS column_name FROM information_schema.columns WHERE table_name = 'varer' AND column_name = 'lukket'";
	$qtxt .= " AND (column_default IS NULL OR column_default = 'NULL')" . opdat_schema_filter($dbType);
	if (!db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
		return false;
	}
	db_modify("UPDATE varer SET lukket = '0' WHERE lukket IS NULL OR (lukket <> '0' AND trim(lukket) IN ('', '0', '00'))", __FILE__ . " linje " . __LINE__);
	db_modify("UPDATE varer SET lukket = '1' WHERE lukket <> '1' AND (trim(lukket) = '1' OR lower(trim(lukket)) = 'on')", __FILE__ . " linje " . __LINE__);
	db_modify("ALTER TABLE varer ALTER COLUMN lukket SET DEFAULT '0'", __FILE__ . " linje " . __LINE__);
	return true;
}
