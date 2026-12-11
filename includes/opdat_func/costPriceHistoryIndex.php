<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/opdat_func/costPriceHistoryIndex.php --- ver 5.1.1 --- 2026-12-11 ---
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
// 20261211 CL/MMR SST-1088 Review (PR #1275): kostpriser_vare_id_transdate_idx added once, called from betweenUpdates.php.

require_once __DIR__ . '/databaseDialect.php';

if (!function_exists('addCostPriceHistoryIndex')) {
	/**
	 * Adds kostpriser_vare_id_transdate_idx on kostpriser (vare_id, transdate). The cost price history is read by item
	 * and date (lager/productsIncludes/updateProductPrice.php on every cost change, lager/rapport.php per item).
	 * includes/opdat_5.0.php made the index, but a company created at 5.1.0 or later never runs that file, and
	 * includes/opretfunc.php only creates it for companies made after this change.
	 *
	 * Runs at every login until the index is there (one lookup when it is). Two first logins at once: one creates
	 * it under a per-database lock, the other finds it once it holds the lock.
	 *
	 * @param string $dbType $db_type from includes/connect.php ('postgresql', 'mysql' or 'mysqli').
	 * @return string 'present', 'added' or 'busy' (the MySQL lock was not granted; the next login tries again).
	 */
	function addCostPriceHistoryIndex($dbType) {
		$dbType = (string) $dbType;
		$index = 'kostpriser_vare_id_transdate_idx';
		$present = function () use ($dbType, $index) {
			return (bool) db_fetch_array(db_select(opdat_index_query($dbType, 'kostpriser', $index), __FILE__ . " linje " . __LINE__));
		};
		if ($present()) {
			return 'present';
		}
		if (opdat_is_mysql($dbType)) {
			// GET_LOCK is server-wide, so the name carries the database.
			$lockName = "CONCAT('saldi:kostpriser_idx:', MD5(DATABASE()))";
			$locked = db_fetch_array(db_select("SELECT GET_LOCK($lockName, 30) AS acquired", __FILE__ . " linje " . __LINE__));
			if ((int) ifset($locked, 'acquired', 0) !== 1) {
				return 'busy';
			}
			$unlock = "SELECT RELEASE_LOCK($lockName)";
		} else {
			// Advisory locks are per database. Two logins creating the same index at once would collide in the catalog.
			db_select("SELECT pg_advisory_lock(hashtext('saldi_kostpriser_idx'))", __FILE__ . " linje " . __LINE__);
			$unlock = "SELECT pg_advisory_unlock(hashtext('saldi_kostpriser_idx'))";
		}
		try {
			// Another login may have created it while this one waited for the lock.
			if ($present()) {
				return 'present';
			}
			// MySQL has no CREATE INDEX IF NOT EXISTS; the lock and the lookup above stand in for it.
			db_modify("CREATE INDEX $index ON kostpriser (vare_id, transdate)", __FILE__ . " linje " . __LINE__);
			return 'added';
		} finally {
			db_select($unlock, __FILE__ . " linje " . __LINE__);
		}
	}
}
