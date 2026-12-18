<?php
// ---- includes/restoreLogKept.php --- ver 5.1.1 --- 2026.12.18 ---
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
// 20261218 CL/MMR SST-1113 Created: putting the replaced database's activity log rows back after a restore (moved from admin/restore.php restore_log_putback()), and the import of the rows a restore kept in temp/<db>/audit_log_kept_*.json because the restored ledger had no audit_log yet.
//                 The kept rows go into audit_log at the next login, once includes/betweenUpdates.php has made the table (index/login.php).
//                 A row already there is not put in twice, so a file can be read again after a stop half way; a read file is renamed *.imported, one that is not a list of rows *.unreadable, and two logins at the same time do not both read the same file.

if (!function_exists('restore_log_insert_rows')) {
	/**
	 * Activity log rows of a replaced database into the current ledger's audit_log, with their own time. A row with the same
	 * id, time and action is already there. A row whose id another row has gets a new one, after the rows that keep theirs,
	 * unless a row with the same content (every column but the id) was there before this call: that is the same entry, put
	 * back with a new id by an earlier call. Columns the table lacks are left out.
	 *
	 * @param array<int, array<string, string|null>> $rows the rows as restore_log_snapshot() read them
	 * @return int the rows put in
	 */
	function restore_log_insert_rows(array $rows) {
		if (!$rows) return 0;
		global $db_type;
		$cols = array();
		$q = db_select("select column_name from information_schema.columns where table_name = 'audit_log' " . saldi_schema_filter(), __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) $cols[(string) $r['column_name']] = true;
		if (!$cols) return 0;
		$have = array();
		$q = db_select("select id, tidspunkt, handling from audit_log", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) $have[(int) $r['id']] = substr((string) $r['tidspunkt'], 0, 19) . '|' . (string) $r['handling'];
		$insert = function (array $row, bool $withId) use ($cols) {
			$names = array();
			$values = array();
			foreach ($row as $col => $value) {
				if (!isset($cols[$col]) || ($col === 'id' && !$withId)) continue;
				$names[] = $col;
				$values[] = ($value === null) ? 'NULL' : "'" . db_escape_string((string) $value) . "'";
			}
			if (!$names) return 0;
			db_modify("insert into audit_log (" . implode(', ', $names) . ") values (" . implode(', ', $values) . ")", __FILE__ . " linje " . __LINE__);
			return 1;
		};
		// The same entry, put back with a new id before: every column of the row but the id has the same value.
		$present = function (array $row) use ($cols) {
			$where = array();
			foreach ($row as $col => $value) {
				if (!isset($cols[$col]) || $col === 'id') continue;
				$where[] = ($value === null) ? "$col is null" : "$col = '" . db_escape_string((string) $value) . "'";
			}
			if (!$where) return false;
			return (bool) db_fetch_array(db_select("select 1 as found from audit_log where " . implode(' and ', $where), __FILE__ . " linje " . __LINE__));
		};
		$sequencePastMax = function () use ($db_type) {
			// MySQL/MariaDB's AUTO_INCREMENT moves past the rows put back by itself. PostgreSQL is every other $db_type:
			// includes/online.php sets 'postgres' where connect.php names none.
			if (!in_array($db_type, array('mysql', 'mysqli'), true)) {
				db_modify("select setval(pg_get_serial_sequence('audit_log', 'id'), greatest((select max(id) from audit_log), 1))", __FILE__ . " linje " . __LINE__);
			}
		};
		// Which rows keep their id and which need a new one is settled first; whether one that needs a new one is there
		// already is asked before anything is put in, so two equal entries of $rows both go in the first time.
		$keepId = array();
		$newId = array();
		foreach ($rows as $row) {
			if (!is_array($row)) continue;
			$id = (int) ifset($row, 'id', 0);
			$sig = substr((string) ifset($row, 'tidspunkt', ''), 0, 19) . '|' . (string) ifset($row, 'handling', '');
			if ($id > 0 && isset($have[$id]) && $have[$id] === $sig) continue;   // already there
			if ($id <= 0 || isset($have[$id])) {
				$newId[] = $row;
				continue;
			}
			$keepId[] = $row;
			$have[$id] = $sig;
		}
		$newId = array_values(array_filter($newId, function ($row) use ($present) {
			return !$present($row);
		}));
		// The rows whose id is free go back with it first. A row whose id another row has gets a new one after that, once the
		// sequence is past them all: drawn before, it could take the id of a row still to come.
		$n = 0;
		foreach ($keepId as $row) $n += $insert($row, true);
		if ($newId) {
			$sequencePastMax();
			foreach ($newId as $row) $n += $insert($row, false);
		}
		$sequencePastMax();
		return $n;
	}
}

if (!function_exists('restore_log_import_kept')) {
	/**
	 * The activity log rows a restore kept in $dir/audit_log_kept_*.json, because the restored ledger had no audit_log, go
	 * into audit_log once the table is there (restore_log_insert_rows(), so a row already there is not put in twice).
	 * A file read in full is renamed *.imported. A file that is not a list of rows is renamed *.unreadable and written to the
	 * server log; it is not read again. A file whose rows could not all go in stays and is read again at the next call.
	 * A file another request is reading (flock) is left to it. A failed statement does not end the request (login).
	 *
	 * @param string $dir the ledger's folder in temp (temp/<db>)
	 * @return int the rows put in
	 */
	function restore_log_import_kept($dir) {
		$files = glob(rtrim((string) $dir, '/') . '/audit_log_kept_*.json');
		if (!$files) return 0;
		// the table is looked up as restore_log_putback() does (tbl_exists() warns on PostgreSQL when it is missing)
		if (!db_fetch_array(db_select("select 1 as found from information_schema.tables where table_name = 'audit_log' " . saldi_schema_filter(), __FILE__ . " linje " . __LINE__))) return 0;
		sort($files);
		$n = 0;
		foreach ($files as $file) {
			if (is_link($file) || !is_file($file)) continue;
			$fh = @fopen($file, 'r');
			if (!$fh) continue;
			if (!flock($fh, LOCK_EX | LOCK_NB)) {
				fclose($fh);   // another login reads it now
				continue;
			}
			clearstatcache(true, $file);
			if (!is_file($file)) {
				// the request that held the lock has read it and renamed it
				flock($fh, LOCK_UN);
				fclose($fh);
				continue;
			}
			$rows = json_decode((string) stream_get_contents($fh), true);
			$valid = is_array($rows);
			if ($valid) {
				foreach ($rows as $row) {
					if (!is_array($row)) {
						$valid = false;
						break;
					}
				}
			}
			if (!$valid) {
				@rename($file, $file . '.unreadable');
				error_log("restoreLogKept.php: $file is not a list of activity log rows; renamed .unreadable, nothing imported");
			} else {
				// A failed statement throws here (caught below) instead of the error box that would end the login.
				$throwBefore = isset($GLOBALS['db_throw_errors']) ? $GLOBALS['db_throw_errors'] : null;
				$GLOBALS['db_throw_errors'] = true;
				try {
					$put = restore_log_insert_rows(array_values($rows));
					$n += $put;
					if (@rename($file, $file . '.imported')) {
						error_log("restoreLogKept.php: $put of " . count($rows) . " kept activity log rows imported from $file (the rest were there)");
					} else {
						error_log("restoreLogKept.php: $put rows imported from $file, but it could not be renamed .imported; it is read again next time (nothing twice)");
					}
				} catch (\Throwable $e) {
					error_log("restoreLogKept.php: the kept activity log rows in $file could not be imported, tried again at the next login: " . $e->getMessage());
				}
				$GLOBALS['db_throw_errors'] = $throwBefore;
			}
			flock($fh, LOCK_UN);
			fclose($fh);
		}
		return $n;
	}
}
