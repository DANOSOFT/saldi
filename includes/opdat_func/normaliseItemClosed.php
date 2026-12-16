<?php
// --- includes/opdat_func/normaliseItemClosed.php --- ver 5.1.1 --- 2026-12-16 ---
// Copyright (c) 2026 Danosoft ApS
// SPDX-License-Identifier: GPL-2.0-or-later
// 20261214 CL/SS MB-222 Created: varer.lukket holds '0' or '1', and defaults to '0'.
// 20261215 CL/SS MB-222 'on' is left as it is: about a dozen readers still treat only lukket = 'on' as closed.
//                The default is set first, so an item inserted during the step gets '0'; a failed update drops it again, so the next login runs the step.
//                The updates skip only a value that is exactly '0' or '1', length included: with a PAD SPACE collation (MySQL/MariaDB) '0 ' equals '0' and was left as it was.
// 20261216 CL/SS MB-222 The default is set after the updates, then one more update catches an item inserted in between.
//                A failed or stopped update no longer leaves the default (the step's done mark) behind, and nothing needs dropping.

require_once __DIR__ . '/../database/compatibility.php';

/**
 * varer.lukket, the item's Udgået flag, gets DEFAULT '0', so items inserted without it are no longer NULL, and:
 * - NULL, '' and zero-like values ('00', '0' with spaces) become '0';
 * - '1' with spaces becomes '1'.
 * The old checkbox value 'on' stays: readers that check only lukket != 'on' would show those items again. Any other
 * value, such as one an import sheet's own Lukket column wrote, is left as it is too.
 *
 * The default marks the step done: once it is there, a login runs one catalog lookup. So it is set only after the
 * updates went through, and one more update then catches an item inserted without lukket in between; the ALTER waits
 * for transactions that already inserted into varer, so that update sees them all. When anything fails, or the request
 * stops, before the default is set, the next login runs the step again. db_with_exceptions() makes a failure throw;
 * in the update chain db_modify() would otherwise report it as accepted. The updates change nothing a second time, so
 * two logins at once do no harm. MariaDB reports a missing default as the text 'NULL', as for ordrelinjer.leveret (MB-73).
 * The updates skip only a value that is exactly '0' or '1', length included: with a PAD SPACE collation '0 ' compares
 * equal to '0'.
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
	try {
		db_with_exceptions(function () {
			db_modify("UPDATE varer SET lukket = '0' WHERE lukket IS NULL OR ((LENGTH(lukket) <> 1 OR lukket <> '0') AND trim(lukket) IN ('', '0', '00'))", __FILE__ . " linje " . __LINE__);
			db_modify("UPDATE varer SET lukket = '1' WHERE (LENGTH(lukket) <> 1 OR lukket <> '1') AND trim(lukket) = '1'", __FILE__ . " linje " . __LINE__);
			db_modify("ALTER TABLE varer ALTER COLUMN lukket SET DEFAULT '0'", __FILE__ . " linje " . __LINE__);
			// an item inserted between the updates and the default
			db_modify("UPDATE varer SET lukket = '0' WHERE lukket IS NULL", __FILE__ . " linje " . __LINE__);
		});
	} catch (RuntimeException $e) {
		error_log('normaliseItemClosed: ' . $e->getMessage());
		return false;
	}
	return true;
}
