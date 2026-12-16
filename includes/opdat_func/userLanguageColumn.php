<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/opdat_func/userLanguageColumn.php --- ver 5.1.1 --- 2026-12-16 ---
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
// 20261216 CL/MMR SST-1150: brugere.language_id, the language a user chose, added once where it is missing, called from betweenUpdates.php.

require_once __DIR__ . '/databaseDialect.php';

if (!function_exists('addUserLanguageColumn')) {
	/**
	 * Adds brugere.language_id where it is missing and gives the existing users Danish (1), as the 4.0.3 update step
	 * (includes/opdat_4.0.php) did. A ledger created on a later version before admin/opret.php made the column skipped
	 * that step and never got it, so switching the language in the top bar (index/topbarAction.php) and under
	 * Personlige indstillinger (systemdata/personalSettings.php) stopped with a database error.
	 * A ledger that has the column is left as it is, values included.
	 *
	 * Runs at every login until the column is there; two first logins at once both get through without an error.
	 *
	 * @param string $dbType $db_type from includes/connect.php ('postgresql', 'mysql' or 'mysqli').
	 * @return string 'added', 'present', 'no table' (a database without brugere) or 'busy' (the MySQL lock was
	 *                not granted; the next login tries again).
	 */
	function addUserLanguageColumn($dbType) {
		$columns = function () use ($dbType) {
			$qtxt = "SELECT column_name AS col FROM information_schema.columns WHERE table_name = 'brugere'" . opdat_schema_filter($dbType);
			$found = array();
			$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
			while ($r = db_fetch_array($q)) {
				$found[] = strtolower((string) $r['col']);
			}
			return $found;
		};
		$found = $columns();
		if (!$found) {
			return 'no table';
		}
		if (in_array('language_id', $found, true)) {
			return 'present';
		}
		if (!opdat_is_mysql($dbType)) {
			// A second login waits for the first one's ALTER and then finds the column; it only fills users still without a language.
			db_modify("ALTER TABLE brugere ADD COLUMN IF NOT EXISTS language_id INTEGER", __FILE__ . " linje " . __LINE__);
			db_modify("UPDATE brugere SET language_id = 1 WHERE language_id IS NULL", __FILE__ . " linje " . __LINE__);
			return 'added';
		}
		// MySQL has no ADD COLUMN IF NOT EXISTS. GET_LOCK is server-wide, so the name carries the database.
		$lockName = "CONCAT('saldi:userlanguage:', MD5(DATABASE()))";
		$locked = db_fetch_array(db_select("SELECT GET_LOCK($lockName, 30) AS acquired", __FILE__ . " linje " . __LINE__));
		if ((int) ($locked['acquired'] ?? 0) !== 1) {
			return 'busy';
		}
		try {
			// Another login may have added it while this one waited for the lock.
			if (in_array('language_id', $columns(), true)) {
				return 'present';
			}
			db_modify("ALTER TABLE brugere ADD COLUMN language_id INTEGER", __FILE__ . " linje " . __LINE__);
			db_modify("UPDATE brugere SET language_id = 1 WHERE language_id IS NULL", __FILE__ . " linje " . __LINE__);
			return 'added';
		} finally {
			db_select("SELECT RELEASE_LOCK($lockName)", __FILE__ . " linje " . __LINE__);
		}
	}
}
