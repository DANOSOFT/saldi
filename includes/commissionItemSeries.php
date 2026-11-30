<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/commissionItemSeries.php --- ver 5.1.1 --- 2026-11-30 ---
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
// 20261116 CL/MMR SD-831 Created: when a kommission customer gets the account number of the last item in the shop's kommission series (e.g. kbsil4999) or a higher one, the next block of 5000 items (kbsil5000-kbsil9999, then 10000-14999 and so on) is created as copies of that item.
//                 commissionItemSeriesEnsureForDebitors() runs it for the highest stored debitor number; debitor/commissionItemSeries.php calls it for the debitor card.
// 20261130 CL/MMR SD-831 Review (PR #1139): a customer number more than COMMISSION_ITEM_SERIES_MAX_JUMP (two blocks) past the series' last item never extends it, so a phone or CVR number used as account number cannot create millions of items.
//                 The card's run uses the highest saved customer within that reach instead.
//                 The items are copied in the database (insert ... select), so the text keeps its bytes on a LATIN9 regnskab, and a failed insert stops the run.
//                 The PostgreSQL lock waits at most 30 seconds, like MySQL.
// 20261130 CL/MMR SD-831 Review round 5: each series is filled in one transaction (a savepoint inside a caller's transaction), so a failed batch leaves the series as it was.
//                 Before, the batches already inserted moved the series' last item, and the next run stopped short of the block's end.
// 20261130 CL/MMR SD-831 Review round 6: begin, commit, savepoint and rollback are checked, so a commit the database refuses (e.g. a deferred constraint) counts as a failure, not as created items.
// 20261130 CL/MMR SD-831 Review round 7: inside a caller's open transaction nothing is created (no savepoint any more), because the lock would end before the caller's commit and a second run could create the same numbers.
//                 No caller does that today; the series is then filled on the next debitor card load.
// 20261130 CL/MMR SD-831 Review round 8: on MySQL/MariaDB the server is asked whether a transaction is open too (a plain START TRANSACTION), since our begin would commit the caller's work.
//                 When the server cannot tell, nothing is created. The check takes the connection, database type and transaktion() depth as parameters.

if (!defined('COMMISSION_ITEM_SERIES_BLOCK')) {
	// Morten 2026-11-16: at 4999 the shop gets 5000-9999, at 9999 10000-14999, at 14999 15000-19999, and so on.
	define('COMMISSION_ITEM_SERIES_BLOCK', 5000);
}
if (!defined('COMMISSION_ITEM_SERIES_MAX_JUMP')) {
	// SD-831 review (PR #1139): a customer number further past the series' last item than this is not a kommission
	// customer (e.g. a phone or CVR number used as account number) and never extends the series. Two blocks keep the
	// jumps Morten described (4999 with customer 12000 or 14999), and one run creates at most three blocks per series.
	define('COMMISSION_ITEM_SERIES_MAX_JUMP', 2 * COMMISSION_ITEM_SERIES_BLOCK);
}

if (!function_exists('commissionItemSeriesEnsure')) {
	/**
	 * Create the next block of the kommission item series when a customer reaches its end.
	 *
	 * Kommission shops have one item per kommission customer: «kb» (used goods) or «kn» (new goods), a 3-character shop
	 * code and the customer's account number, e.g. kbsil4999. The items are made in advance as a series. When a customer
	 * is created with the account number of the series' last item or a higher one, the items up to the end of the next
	 * block of COMMISSION_ITEM_SERIES_BLOCK numbers are created (4999 gives 5000-9999, 9999 gives 10000-14999) as copies
	 * of the last item, without stand number («Varemærke»), offer dates, barcode, alias, notes and picture, and with
	 * stock 0. Numbers that already exist are skipped and not changed. Does nothing when commission is not enabled
	 * (settings useCommission), the shop has no series for the prefix, or the number is more than
	 * COMMISSION_ITEM_SERIES_MAX_JUMP past the series' last item.
	 *
	 * @param int|string $accountNo The new customer's account number (adresser.kontonr).
	 * @return int Number of items created.
	 */
	function commissionItemSeriesEnsure($accountNo) {
		$accountNo = trim((string)$accountNo);
		if (!ctype_digit($accountNo) || strlen($accountNo) > 9 || (int)$accountNo < 1) {
			return 0;
		}
		if (!commissionItemSeriesEnabled()) {
			return 0;
		}
		return commissionItemSeriesRun((int)$accountNo, false);
	}
}

if (!function_exists('commissionItemSeriesRun')) {
	/**
	 * Fill the kb and kn series under the lock.
	 *
	 * @param int  $accountNo    The customer's account number; with $fromDebitors the highest saved debitor number.
	 * @param bool $fromDebitors True when the number is the highest saved debitor number (the card's run): a series it
	 *                           is out of reach for uses the highest saved customer within reach instead.
	 * @return int Number of items created. $GLOBALS['commissionItemSeriesFailed'] is true when the lock was not taken
	 *             within 30 seconds or an insert failed.
	 */
	function commissionItemSeriesRun($accountNo, $fromDebitors) {
		$GLOBALS['commissionItemSeriesFailed'] = false;
		$connection = db_query_connection(false);
		$dbType = isset($GLOBALS['db_type']) ? (string)$GLOBALS['db_type'] : '';
		$depth = isset($GLOBALS['db_transaktion_depth']) ? (int)$GLOBALS['db_transaktion_depth'] : 0;
		if (commissionItemSeriesInTransaction($connection, $dbType, $depth)) {
			// The lock ends with this call, before the caller's commit, and until then a second run cannot see the new
			// items and would create them again. So nothing here; the next debitor card load fills the series.
			return 0;
		}
		if (!commissionItemSeriesLock()) {
			$GLOBALS['commissionItemSeriesFailed'] = true;
			return 0;
		}
		$created = 0;
		foreach (array('kb', 'kn') as $prefix) {
			$created += commissionItemSeriesFill($prefix, (int)$accountNo, $fromDebitors);
			if ($GLOBALS['commissionItemSeriesFailed']) {
				break;
			}
		}
		commissionItemSeriesUnlock();
		return $created;
	}
}

if (!function_exists('commissionItemSeriesInTransaction')) {
	/**
	 * Whether a transaction is already open on the connection, or that cannot be told; either way the series is not
	 * filled now. Our own begin would otherwise commit the caller's work (MySQL/MariaDB) or end the lock before the
	 * caller's commit.
	 *
	 * @param PgSql\Connection|mysqli|resource|false|null $connection The connection db_modify() writes on (db_query_connection()).
	 * @param string $dbType 'postgresql', 'mysqli' or 'mysql' ($db_type from connect.php).
	 * @param int    $depth  transaktion()'s nesting depth ($db_transaktion_depth).
	 * @return bool True when a transaction is open or the state is unknown.
	 */
	function commissionItemSeriesInTransaction($connection, $dbType, $depth) {
		if ($depth > 0 || !$connection) {
			return true;
		}
		if ($dbType == 'mysqli') {
			return commissionItemSeriesMysqliInTransaction($connection);
		}
		if ($dbType == 'mysql' || !function_exists('pg_transaction_status')) {
			// The old mysql extension (not in PHP 7+) has no way to ask
			return true;
		}
		return pg_transaction_status($connection) !== PGSQL_TRANSACTION_IDLE;
	}
}

if (!function_exists('commissionItemSeriesMysqliInTransaction')) {
	/**
	 * Ask MySQL/MariaDB whether the connection has a transaction open (also one begun with a plain START TRANSACTION).
	 *
	 * MariaDB has @@in_transaction. MySQL does not; there a transaction shows in information_schema.innodb_trx once
	 * it has read or written, and one that has done neither has no work our begin could commit.
	 *
	 * @param mysqli $connection
	 * @return bool True when a transaction is open, or when neither query can be run (then nothing is created).
	 */
	function commissionItemSeriesMysqliInTransaction($connection) {
		$queries = array(
			'select @@in_transaction as open',
			'select count(*) as open from information_schema.innodb_trx where trx_mysql_thread_id = connection_id()',
		);
		foreach ($queries as $qtxt) {
			try {
				// Straight on the connection: db_select() would report the expected error on MySQL as a fault
				$q = @mysqli_query($connection, $qtxt);
				$r = $q ? mysqli_fetch_assoc($q) : null;
			} catch (Throwable $e) {
				$r = null;
			}
			if ($r && isset($r['open'])) {
				return (int)$r['open'] > 0;
			}
		}
		return true;
	}
}

if (!function_exists('commissionItemSeriesInReach')) {
	/**
	 * Whether a customer number may extend a series: at or after its last item and at most
	 * COMMISSION_ITEM_SERIES_MAX_JUMP past it.
	 *
	 * @param int $topNo     Number of the series' last item (e.g. 4999).
	 * @param int $accountNo The customer's account number.
	 * @return bool E.g. true for 4999 with 4999, 12000 or 14999; false for 4999 with 4998, 15000 or 12345678.
	 */
	function commissionItemSeriesInReach($topNo, $accountNo) {
		return $accountNo >= $topNo && $accountNo - $topNo <= COMMISSION_ITEM_SERIES_MAX_JUMP;
	}
}

if (!function_exists('commissionItemSeriesLastNo')) {
	/**
	 * The last number the series is filled up to: the end of the block of COMMISSION_ITEM_SERIES_BLOCK after the
	 * series' last item, and at least the end of the block that holds $accountNo; when $accountNo is itself the last
	 * number of a block, the block after it as well, as for the series' last item.
	 *
	 * @param int $topNo     Number of the series' last item (e.g. 4999).
	 * @param int $accountNo The new customer's account number.
	 * @return int E.g. 9999 for 4999, 14999 for 9999, 9999 for 4964, 14999 for 4999 with account 12000,
	 *             14999 for 4999 with account 9999, 19999 for 4999 with account 14999.
	 */
	function commissionItemSeriesLastNo($topNo, $accountNo) {
		$block = COMMISSION_ITEM_SERIES_BLOCK;
		$lastNo = (int)ceil(($topNo + 1) / $block) * $block + $block - 1;
		$accountBlockEnd = (int)ceil(($accountNo + 1) / $block) * $block - 1;
		if ($accountNo == $accountBlockEnd) {
			$accountBlockEnd += $block;
		}
		return max($lastNo, $accountBlockEnd);
	}
}

if (!function_exists('commissionItemSeriesFill')) {
	/**
	 * Create the missing items of one series (kb or kn) after its last item, when $accountNo has reached that item.
	 *
	 * The series' last item is the item with the highest number among the items named <prefix><3 characters><digits>;
	 * its shop code is used for the new items.
	 *
	 * @param string $prefix       'kb' or 'kn'.
	 * @param int    $accountNo    The new customer's account number, or with $fromDebitors the highest saved one.
	 * @param bool   $fromDebitors When $accountNo is out of reach of the series, use the highest saved debitor number
	 *                             within reach (commissionItemSeriesDebitorTop()) instead of creating nothing.
	 * @return int Number of items created.
	 */
	function commissionItemSeriesFill($prefix, $accountNo, $fromDebitors = false) {
		if ($prefix !== 'kb' && $prefix !== 'kn') {
			return 0;
		}
		// Quick way out: the series already goes past this customer, or the shop has no such series.
		$qtxt = "select id from varer where lower(varenr) like '{$prefix}___" . ((int)$accountNo + 1) . "'";
		if (db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
			return 0;
		}
		if (!db_fetch_array(db_select("select id from varer where lower(varenr) like '$prefix%'", __FILE__ . " linje " . __LINE__))) {
			return 0;
		}
		$existing = array();
		$topNo = 0;
		$topId = 0;
		$shopCode = '';
		$q = db_select("select id, varenr from varer where lower(varenr) like '$prefix%'", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			$itemNo = (string)$r['varenr'];
			$existing[strtolower($itemNo)] = true;
			if (preg_match('/^' . $prefix . '([^0-9]{3})([1-9][0-9]{0,8})$/i', $itemNo, $m) && (int)$m[2] > $topNo) {
				$topNo = (int)$m[2];
				$topId = (int)$r['id'];
				$shopCode = $m[1];
			}
		}
		if (!$topId) {
			return 0;
		}
		if ($fromDebitors && !commissionItemSeriesInReach($topNo, $accountNo)) {
			// The highest saved number is out of reach (e.g. a phone number): the highest saved customer within reach
			$accountNo = commissionItemSeriesDebitorTop($topNo);
		}
		if (!commissionItemSeriesInReach($topNo, $accountNo)) {
			return 0;
		}
		$template = db_fetch_array(db_select("select * from varer where id = '$topId'", __FILE__ . " linje " . __LINE__));
		if (!$template) {
			return 0;
		}
		// Per-item data that must not be copied to the other customers' items; varenr and beholdning are set below.
		$skip = array('id', 'varenr', 'beholdning', 'trademark', 'stregkode', 'varenr_alias', 'beskrivelse_alias', 'notes',
			'notesinternal', 'fotonavn', 'modtime', 'special_from_date', 'special_to_date', 'special_from_time', 'special_to_time');
		$columns = array();
		foreach ($template as $column => $value) {
			if (is_int($column) || in_array($column, $skip, true) || !preg_match('/^[a-z_][a-z0-9_]*$/i', $column)) {
				continue;
			}
			$columns[] = $column;
		}
		// The other columns are copied from the last item in the database, so the text keeps its bytes (LATIN9 too).
		$columnList = 'varenr, beholdning' . ($columns ? ', ' . implode(', ', $columns) : '');
		$copiedColumns = $columns ? ', t.' . implode(', t.', $columns) : '';
		$insert = "insert into varer ($columnList) select n.varenr, 0$copiedColumns from varer t, (%s) n where t.id = '$topId'";
		$lastNo = commissionItemSeriesLastNo($topNo, $accountNo);
		// All or nothing: inserted batches move the series' last item, so a part block would never be finished later
		if (!commissionItemSeriesTransaction('begin')) {
			$GLOBALS['commissionItemSeriesFailed'] = true;
			return 0;
		}
		$created = 0;
		$itemNos = array();
		for ($n = $topNo + 1; $n <= $lastNo; $n++) {
			$itemNo = $prefix . $shopCode . $n;
			if (isset($existing[strtolower($itemNo)])) {
				continue;
			}
			$itemNos[] = $itemNo;
			if (count($itemNos) == 250) {
				if (!commissionItemSeriesInsert($insert, $itemNos, $created)) {
					commissionItemSeriesTransaction('rollback');
					return 0;
				}
				$itemNos = array();
			}
		}
		if ($itemNos && !commissionItemSeriesInsert($insert, $itemNos, $created)) {
			commissionItemSeriesTransaction('rollback');
			return 0;
		}
		if (!commissionItemSeriesTransaction('commit')) {
			// The database refused the commit and has rolled the series back
			$GLOBALS['commissionItemSeriesFailed'] = true;
			commissionItemSeriesTransaction('rollback');
			return 0;
		}
		return $created;
	}
}

if (!function_exists('commissionItemSeriesTransaction')) {
	/**
	 * Begin, commit or roll back the transaction one series is filled in.
	 *
	 * Runs through db_modify(), not transaktion(), because transaktion() does not say whether the statement worked.
	 * A rollback after a refused commit is harmless: the database has already ended the transaction.
	 *
	 * Only used outside a caller's transaction (commissionItemSeriesRun() checks commissionItemSeriesInTransaction()).
	 *
	 * @param string $action 'begin', 'commit' or 'rollback'.
	 * @return bool False when the database refused the statement (db_modify returns the error text when $webservice
	 *              is set; otherwise it ends the request and the database rolls the open transaction back).
	 */
	function commissionItemSeriesTransaction($action) {
		if (!in_array($action, array('begin', 'commit', 'rollback'), true)) {
			return false;
		}
		return is_int(db_modify($action, __FILE__ . " linje " . __LINE__, false, null, true));
	}
}

if (!function_exists('commissionItemSeriesInsert')) {
	/**
	 * Insert one batch of items as copies of the series' last item.
	 *
	 * @param string   $insert   The insert ... select statement, with %s for the list of new item numbers.
	 * @param string[] $itemNos  The new item numbers.
	 * @param int      &$created Number of items created so far; the inserted rows are added.
	 * @return bool False when the insert failed (db_modify returns the error text when $webservice is set); the series
	 *              is then rolled back, the run stops and commissionItemSeriesFailed is set for the caller.
	 */
	function commissionItemSeriesInsert($insert, $itemNos, &$created) {
		$selects = array();
		foreach ($itemNos as $itemNo) {
			$selects[] = "select '" . db_escape_string($itemNo) . "' as varenr";
		}
		$inserted = db_modify(sprintf($insert, implode(' union all ', $selects)), __FILE__ . " linje " . __LINE__, false, null, true);
		if (!is_int($inserted)) {
			$GLOBALS['commissionItemSeriesFailed'] = true;
			return false;
		}
		$created += $inserted;
		return true;
	}
}

if (!function_exists('commissionItemSeriesDebitorTop')) {
	/**
	 * The highest saved debitor account number that is within reach of a series (commissionItemSeriesInReach()).
	 *
	 * @param int $topNo Number of the series' last item.
	 * @return int The account number, or 0 when no saved customer is within reach.
	 */
	function commissionItemSeriesDebitorTop($topNo) {
		global $db_type;
		$from = (int)$topNo;
		$to = $from + COMMISSION_ITEM_SERIES_MAX_JUMP;
		// The case keeps a non-numeric kontonr away from the cast, whatever order the database checks the conditions in
		if ($db_type == 'mysql' || $db_type == 'mysqli') {
			$number = "case when kontonr regexp '^[0-9]{1,9}$' then cast(kontonr as unsigned) end";
		} else {
			$number = "case when kontonr ~ '^[0-9]{1,9}$' then cast(kontonr as bigint) end";
		}
		$qtxt = "select max($number) as top from adresser where art = 'D' and $number between $from and $to";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		return $r ? (int)$r['top'] : 0;
	}
}

if (!function_exists('commissionItemSeriesLock')) {
	/**
	 * Take the lock that keeps two requests from creating the same series at the same time.
	 *
	 * Both databases wait at most 30 seconds; the PostgreSQL lock is per database, and each regnskab is its own database.
	 *
	 * @return bool True when the lock is held.
	 */
	function commissionItemSeriesLock() {
		global $db_type;
		if ($db_type == 'mysql' || $db_type == 'mysqli') {
			// GET_LOCK names are server-wide, so the database is part of the name
			$q = db_select("SELECT GET_LOCK(CONCAT('saldi:commissionItemSeries:', MD5(DATABASE())), 30) AS locked", __FILE__ . " linje " . __LINE__);
			$r = $q ? db_fetch_array($q) : null;
			return ($r && (int)$r['locked'] === 1);
		}
		// pg_advisory_lock() waits without a limit, so try every 0.2 seconds for 30 seconds
		$deadline = microtime(true) + 30;
		do {
			$q = db_select("SELECT pg_try_advisory_lock(hashtext('saldi_commission_item_series')) AS locked", __FILE__ . " linje " . __LINE__);
			$r = $q ? db_fetch_array($q) : null;
			if ($r && ($r['locked'] === 't' || $r['locked'] === true)) {
				return true;
			}
			usleep(200000);
		} while (microtime(true) < $deadline);
		return false;
	}
}

if (!function_exists('commissionItemSeriesUnlock')) {
	/**
	 * Release the lock taken by commissionItemSeriesLock().
	 */
	function commissionItemSeriesUnlock() {
		global $db_type;
		if ($db_type == 'mysql' || $db_type == 'mysqli') {
			db_select("SELECT RELEASE_LOCK(CONCAT('saldi:commissionItemSeries:', MD5(DATABASE())))", __FILE__ . " linje " . __LINE__);
		} else {
			db_select("SELECT pg_advisory_unlock(hashtext('saldi_commission_item_series'))", __FILE__ . " linje " . __LINE__);
		}
	}
}

if (!function_exists('commissionItemSeriesEnabled')) {
	/**
	 * Whether the regnskab uses kommission (Varerelaterede valg, settings useCommission).
	 *
	 * @return bool
	 */
	function commissionItemSeriesEnabled() {
		$qtxt = "select var_value from settings where var_name = 'useCommission' and var_grp = 'items'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		return ($r && $r['var_value']);
	}
}

if (!function_exists('commissionItemSeriesEnsureForDebitors')) {
	/**
	 * Run commissionItemSeriesEnsure() for the highest debitor account number stored in the regnskab.
	 *
	 * Only customers that are saved count: a number typed on a card that is not (yet) saved is never used. A number
	 * more than COMMISSION_ITEM_SERIES_MAX_JUMP past a series' last item is passed over for the highest one within reach.
	 * Called by debitor/commissionItemSeries.php, which the debitor card posts to after it is drawn.
	 *
	 * @return int Number of items created.
	 */
	function commissionItemSeriesEnsureForDebitors() {
		global $db_type;
		if (!commissionItemSeriesEnabled()) {
			return 0;
		}
		if ($db_type == 'mysql' || $db_type == 'mysqli') {
			$qtxt = "select max(cast(kontonr as unsigned)) as top from adresser where art = 'D' and kontonr regexp '^[0-9]{1,9}$'";
		} else {
			$qtxt = "select max(cast(kontonr as bigint)) as top from adresser where art = 'D' and kontonr ~ '^[0-9]{1,9}$'";
		}
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		$accountNo = $r ? (int)$r['top'] : 0;
		// A series this number is out of reach for uses the highest saved customer within reach (commissionItemSeriesFill())
		return $accountNo > 0 ? commissionItemSeriesRun($accountNo, true) : 0;
	}
}
