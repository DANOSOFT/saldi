<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/structure/poolScanSchema.php --- ver 5.1.1 --- 2026-12-02 ---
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
// 20261130 CL/LH New. The pool_files columns of the automatic AI scan (includes/docsIncludes/poolAutoScan.php).
//                Called at the end of includes/betweenUpdates.php, so an account gets them on its next login.
//                scan_queued is added without a default and gets its default (1) afterwards.
//                The documents already in the pool keep NULL and are not read automatically: they are read with "Opdatér alle" or "Aflæs nu" in Bilagsmatch, as before.
//                Every row any writer adds from then on gets 1 from the database, so no writer has to remember to queue its document.
//                The default is checked on its own, so a login that stopped after adding the column is completed by the next; MySQL/MariaDB logins are serialised with GET_LOCK().
//                The column check reads information_schema case-insensitively, since MySQL 8 answers in capitals.
// 20261201 CDX/NTR Move this schema helper to includes/structure.
// 20261202 CL/LH Also adds pool_files.norm_amount and manually_edited when missing (companies made by opretfunc.php or at 5.1): the folder check and the scan write both.

if (!function_exists('pool_scan_schema')) {
	/**
	 * Adds the four columns the automatic AI scan keeps on pool_files, and norm_amount and manually_edited it writes, each only when it is missing.
	 * scan_queued (1 = read this document automatically), scan_attempts, scan_after (no new try before) and scan_lease (being read until).
	 * Does nothing while the account has no pool_files table: poolUploadEnsureSchema() creates it on the first upload, and the next login adds these.
	 *
	 * @return void
	 */
	function pool_scan_schema() {
		global $db_type;
		$mysql = ($db_type == 'mysql' || $db_type == 'mysqli');
		$schema = $mysql ? " AND table_schema = DATABASE()" : " AND table_schema = current_schema()";
		if (!db_fetch_array(db_select("SELECT table_name FROM information_schema.tables WHERE table_name = 'pool_files'$schema", __FILE__ . " linje " . __LINE__))) {
			return;
		}
		if ($mysql) {
			// MySQL/MariaDB has no ADD COLUMN IF NOT EXISTS: two logins at once are serialised, and the columns checked again under the lock
			$lock = "CONCAT('saldi:pool_files_scan:', MD5(DATABASE()))";
			$got = db_fetch_array(db_select("SELECT GET_LOCK($lock, 30) AS acquired", __FILE__ . " linje " . __LINE__));
			if ((int)($got['acquired'] ?? 0) !== 1) {
				return; # the next login tries again
			}
			try {
				pool_scan_schema_columns(true, $schema);
			} finally {
				db_select("SELECT RELEASE_LOCK($lock)", __FILE__ . " linje " . __LINE__);
			}
		} else {
			pool_scan_schema_columns(false, $schema);
		}
	}
}

if (!function_exists('pool_scan_schema_columns')) {
	/**
	 * The ALTERs of pool_scan_schema(), each only when its column is missing. scan_queued's default is checked on its own,
	 * so a login that stopped between adding the column and setting the default is completed by the next one.
	 *
	 * @param bool   $mysql  MySQL/MariaDB.
	 * @param string $schema The information_schema filter for the tenant's schema.
	 * @return void
	 */
	function pool_scan_schema_columns($mysql, $schema) {
		$present = array();
		// MySQL 8 returns information_schema's labels in capitals (COLUMN_NAME): the keys and names are compared in lower case
		$q = db_select("SELECT column_name AS col, column_default AS def FROM information_schema.columns WHERE table_name = 'pool_files' AND column_name IN ('scan_queued', 'scan_attempts', 'scan_after', 'scan_lease', 'norm_amount', 'manually_edited')$schema", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			$r = array_change_key_case($r, CASE_LOWER);
			$present[strtolower((string)$r['col'])] = trim((string)($r['def'] ?? ''), " '()");
		}
		$time = $mysql ? 'datetime NULL' : 'timestamp NULL';
		// PostgreSQL: a second login at the same moment makes the ALTER a no-op instead of an error
		$add = $mysql ? 'ADD COLUMN' : 'ADD COLUMN IF NOT EXISTS';
		if (!isset($present['norm_amount'])) {
			db_modify("ALTER TABLE pool_files $add norm_amount numeric(15,3)", __FILE__ . " linje " . __LINE__);
		}
		if (!isset($present['manually_edited'])) {
			db_modify("ALTER TABLE pool_files $add manually_edited " . ($mysql ? 'tinyint(1)' : 'boolean') . " NOT NULL DEFAULT false", __FILE__ . " linje " . __LINE__);
		}
		if (!isset($present['scan_attempts'])) {
			db_modify("ALTER TABLE pool_files $add scan_attempts smallint NOT NULL DEFAULT 0", __FILE__ . " linje " . __LINE__);
		}
		if (!isset($present['scan_after'])) {
			db_modify("ALTER TABLE pool_files $add scan_after $time", __FILE__ . " linje " . __LINE__);
		}
		if (!isset($present['scan_lease'])) {
			db_modify("ALTER TABLE pool_files $add scan_lease $time", __FILE__ . " linje " . __LINE__);
		}
		// Added without a default, so the documents already in the pool keep NULL; then the default every new row gets
		if (!isset($present['scan_queued'])) {
			db_modify("ALTER TABLE pool_files $add scan_queued smallint NULL", __FILE__ . " linje " . __LINE__);
		}
		if (($present['scan_queued'] ?? '') !== '1') {
			db_modify("ALTER TABLE pool_files ALTER COLUMN scan_queued SET DEFAULT 1", __FILE__ . " linje " . __LINE__);
		}
	}
}
