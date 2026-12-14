<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/commissionItemSeries.php --- ver 5.1.1 --- 2026-12-14 ---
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
// 20261130 CL/MMR SD-831 Review round 9: no begin/commit of our own any more. The new numbers go into a temporary table and one insert ... select copies them, so each series gets its whole block or nothing.
//                 MariaDB's @@in_transaction and PostgreSQL's status still keep the run out of a caller's transaction. On MySQL, which cannot tell, the run joins it and keeps the lock until the request ends.
// 20261130 CL/MMR SD-831 Review round 10: no temporary table (it needs its own privilege); the one insert ... select makes the numbers itself, as the missing numbers are always one range after the last item.
//                 A refused write that mysqli throws as an exception is a failure like any other, and $db_type 'mysql' with a mysqli connection is asked like 'mysqli'.
//                 The shop code must be three letters, so no escaping is needed (db_escape_string() fails with $db_type 'mysql').
// 20261130 CL/MMR SD-831 Review round 11: any shop code the series accepts works again (e.g. with a hyphen).
//                 The new item number is built in the statement from the last item's own varenr (kb/kn + its shop code + the number), so no text from the database is put into the SQL.
// 20261130 CL/MMR SD-831 Review round 12: kb/kn + the shop code the series parser read is passed to the statement as a bound parameter, so it is exactly the parsed code.
//                 Cutting it from varenr in SQL took a line feed after the number (which PHP's $ allows) as part of the code.
// 20261130 CL/MMR SD-831 Review round 13: the same bytes go into the statement as a hex literal instead of a bound parameter, so the tenant's SQL write log (.ht_modify.log) has the whole statement.
// 20261130 CL/MMR SD-831 Review round 14: the shop code is cut from the last item's varenr in the statement again, now without the line feed PHP's $ allows after the number.
//                 Only numbers go into the SQL, so the logged statement gives the same items whatever character set a later session uses.
// 20261130 CL/MMR SD-831 Review round 15: the insert only copies the last item while its varenr is still the one that was read (md5 from the same read), so a rename in between makes nothing.
//                 That counts as a failure, and the next card load reads the series again. The copy is its own function, commissionItemSeriesCopy().
// 20261130 CL/MMR SD-831 Review round 16: numbers another writer (e.g. the item card) has saved in the range by the time the insert runs are skipped and left as they are, case-insensitively.
// 20261130 CL/MMR SD-831 Review round 18: the run always uses db_modify()'s webservice mode, so a refused statement is a reported failure and never ends the caller's request (e.g. the booking signup).
// 20261201 CL/MMR SD-831 Review round 20: commissionItemSeriesEnsureForAccounts() takes several account numbers in one run; each series uses the highest of them within its reach, the same whatever their order.
// 20261214 CL/MMR SD-831 Review round 33: the quick way out only counts an item of the series (commissionItemSeriesNumber(), the same rule as the series read), so an ordinary item such as kb1235000 no longer stops the fill.
// 20261214 CL/MMR SD-831 Review round 33: a failed lookup of the highest saved debitor number is reported as a failure instead of a run with nothing to do.

if (!defined('COMMISSION_ITEM_SERIES_BLOCK')) {
	// Morten 2026-11-16: at 4999 the shop gets 5000-9999, at 9999 10000-14999, at 14999 15000-19999, and so on.
	define('COMMISSION_ITEM_SERIES_BLOCK', 5000);
}
if (!defined('COMMISSION_ITEM_SERIES_LOCK_WAIT')) {
	// Seconds a run waits for another run's lock before it gives up (the next card load tries again).
	define('COMMISSION_ITEM_SERIES_LOCK_WAIT', 30);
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
	 * stock 0. Existing items are not changed (only numbers after the last item are made). Does nothing when commission is not enabled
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

if (!function_exists('commissionItemSeriesEnsureForAccounts')) {
	/**
	 * commissionItemSeriesEnsure() for several account numbers in one run (e.g. the saved debitors that share an email).
	 *
	 * Each series is filled once, for the highest of the numbers within its reach from its last item as it is when the
	 * run starts, so the result does not depend on the order of the numbers and one call creates at most what one
	 * customer number can (three blocks per series).
	 *
	 * @param array<int|string|null>|int|string|null $accountNos Account numbers (e.g. adresser.kontonr of the saved
	 *                           debitors with a booking email). null entries, empty values and anything that is not
	 *                           1-9 digits above 0 are ignored; nothing valid means nothing is done.
	 * @return int Number of items created.
	 */
	function commissionItemSeriesEnsureForAccounts($accountNos) {
		$valid = array();
		foreach ((array)$accountNos as $accountNo) {
			$accountNo = trim((string)$accountNo);
			if (ctype_digit($accountNo) && strlen($accountNo) <= 9 && (int)$accountNo > 0) {
				$valid[] = (int)$accountNo;
			}
		}
		$GLOBALS['commissionItemSeriesFailed'] = false;
		if (!$valid || !commissionItemSeriesEnabled()) {
			return 0;
		}
		return commissionItemSeriesRun(max($valid), false, $valid);
	}
}

if (!function_exists('commissionItemSeriesRun')) {
	/**
	 * Fill the kb and kn series under the lock.
	 *
	 * Each series is filled by one statement (commissionItemSeriesFill()), so no transaction of our own is begun.
	 * Inside a caller's transaction nothing is done when the database can tell (PostgreSQL, MariaDB): the series is
	 * filled on the next debitor card load. MySQL cannot tell; there the statements join a caller's transaction, if
	 * there is one, and the lock is kept until the connection closes at the end of the request, so a second request
	 * cannot create the same numbers before the caller's commit or rollback.
	 *
	 * @param int  $accountNo    The customer's account number; with $fromDebitors the highest saved debitor number.
	 * @param bool $fromDebitors True when the number is the highest saved debitor number (the card's run): a series it
	 *                           is out of reach for uses the highest saved customer within reach instead.
	 * @param int[]|null $candidates null for one account number ($accountNo). A list of account numbers
	 *                           (commissionItemSeriesEnsureForAccounts(), $accountNo is then their highest): each series
	 *                           uses, on its own, the highest of them within reach of its last item as it was when the
	 *                           run started.
	 * @return int Number of items created. $GLOBALS['commissionItemSeriesFailed'] is true when the lock was not taken
	 *             within COMMISSION_ITEM_SERIES_LOCK_WAIT seconds or a statement failed.
	 */
	function commissionItemSeriesRun($accountNo, $fromDebitors, $candidates = null) {
		// A refused statement must come back as a failure here, not end the caller's request (db_modify() without
		// $webservice shows the error box and exits): the caller's own flags are put back afterwards
		$previous = array(
			'webservice'     => array_key_exists('webservice', $GLOBALS) ? $GLOBALS['webservice'] : null,
			'db_modify_fejl' => array_key_exists('db_modify_fejl', $GLOBALS) ? $GLOBALS['db_modify_fejl'] : null,
		);
		$GLOBALS['webservice'] = true;
		try {
			return commissionItemSeriesRunUnderLock((int)$accountNo, $fromDebitors, $candidates);
		} finally {
			foreach ($previous as $name => $value) {
				$GLOBALS[$name] = $value;
			}
		}
	}
}

if (!function_exists('commissionItemSeriesRunUnderLock')) {
	/**
	 * The body of commissionItemSeriesRun(), with db_modify() in webservice mode.
	 *
	 * @param int  $accountNo    See commissionItemSeriesRun().
	 * @param bool $fromDebitors See commissionItemSeriesRun().
	 * @param int[]|null $candidates See commissionItemSeriesRun(): null for one account number, or the list each series
	 *                           picks its highest reachable account number from.
	 * @return int Number of items created.
	 */
	function commissionItemSeriesRunUnderLock($accountNo, $fromDebitors, $candidates = null) {
		$GLOBALS['commissionItemSeriesFailed'] = false;
		$dbType = isset($GLOBALS['db_type']) ? (string)$GLOBALS['db_type'] : '';
		$depth = isset($GLOBALS['db_transaktion_depth']) ? (int)$GLOBALS['db_transaktion_depth'] : 0;
		$state = commissionItemSeriesTransactionState(db_query_connection(false), $dbType, $depth);
		if ($state === 'open') {
			return 0;
		}
		if (!commissionItemSeriesLock()) {
			$GLOBALS['commissionItemSeriesFailed'] = true;
			return 0;
		}
		$created = 0;
		foreach (array('kb', 'kn') as $prefix) {
			$created += commissionItemSeriesFill($prefix, (int)$accountNo, $fromDebitors, $candidates);
			if ($GLOBALS['commissionItemSeriesFailed']) {
				break;
			}
		}
		if ($state === 'idle') {
			// Our statements are committed, so the next run sees the items
			commissionItemSeriesUnlock();
		}
		return $created;
	}
}

if (!function_exists('commissionItemSeriesTransactionState')) {
	/**
	 * Whether the connection has a transaction open.
	 *
	 * @param PgSql\Connection|mysqli|resource|false|null $connection The connection db_modify() writes on (db_query_connection()).
	 * @param string $dbType 'postgresql', 'mysqli' or 'mysql' ($db_type from connect.php).
	 * @param int    $depth  transaktion()'s nesting depth ($db_transaktion_depth).
	 * @return string 'idle'; 'open' (also when there is no connection, or a MySQL type without a mysqli connection, so
	 *                nothing is done); or 'unknown' on a MySQL server, which has no way to tell (MariaDB has @@in_transaction).
	 */
	function commissionItemSeriesTransactionState($connection, $dbType, $depth) {
		if ($depth > 0 || !$connection) {
			return 'open';
		}
		if ($connection instanceof mysqli) {
			// db_query.php serves both 'mysqli' and 'mysql' with a mysqli connection
			return commissionItemSeriesMysqliTransactionState($connection);
		}
		if ($dbType == 'mysql' || $dbType == 'mysqli' || !function_exists('pg_transaction_status')) {
			return 'open';
		}
		return pg_transaction_status($connection) === PGSQL_TRANSACTION_IDLE ? 'idle' : 'open';
	}
}

if (!function_exists('commissionItemSeriesMysqliTransactionState')) {
	/**
	 * Ask MariaDB 10.3 or later whether the connection has a transaction open (also a plain START TRANSACTION).
	 *
	 * @param mysqli $connection
	 * @return string 'idle', 'open', or 'unknown' on MySQL and older MariaDB, which have no such variable.
	 */
	function commissionItemSeriesMysqliTransactionState($connection) {
		if (!preg_match('/(\d+)\.(\d+)\.\d+-MariaDB/i', (string)mysqli_get_server_info($connection), $m)
			|| (int)$m[1] * 100 + (int)$m[2] < 1003) {
			return 'unknown';
		}
		try {
			// On the connection given; MariaDB 10.3+ always has the variable, so a failure here is a real one
			$q = mysqli_query($connection, 'select @@in_transaction as open');
			$r = $q ? mysqli_fetch_assoc($q) : null;
		} catch (mysqli_sql_exception $e) {
			$r = null;
		}
		if (!$r || !isset($r['open'])) {
			return 'unknown';
		}
		return (int)$r['open'] > 0 ? 'open' : 'idle';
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

if (!function_exists('commissionItemSeriesNumber')) {
	/**
	 * The number of a kommission series item: <prefix>, a 3-character shop code (no digits) and 1-9 digits without a
	 * leading zero, e.g. 4999 for kbsil4999. The shop code is 3 bytes, as the settlement and the labels read it.
	 *
	 * @param string $prefix 'kb' or 'kn'.
	 * @param string $itemNo varer.varenr.
	 * @return int The number, or 0 when the item is not part of the series (e.g. kb1235000).
	 */
	function commissionItemSeriesNumber($prefix, $itemNo) {
		if (!preg_match('/^' . $prefix . '([^0-9]{3})([1-9][0-9]{0,8})$/i', (string)$itemNo, $m)) {
			return 0;
		}
		return (int)$m[2];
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
	 * @param int[]|null $candidates Several account numbers (commissionItemSeriesEnsureForAccounts()): the highest of them
	 *                             within reach of this series is used; $accountNo is then their highest.
	 * @return int Number of items created.
	 */
	function commissionItemSeriesFill($prefix, $accountNo, $fromDebitors = false, $candidates = null) {
		if ($prefix !== 'kb' && $prefix !== 'kn') {
			return 0;
		}
		// Quick way out: the series already goes past this customer (an item of the series, by the same rule as below, with
		// the next number; an ordinary item such as kb1235000 does not count), or the shop has no such series.
		$qtxt = "select varenr from varer where lower(varenr) like '{$prefix}___" . ((int)$accountNo + 1) . "'";
		$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
		while ($q && $r = db_fetch_array($q)) {
			if (commissionItemSeriesNumber($prefix, (string)$r['varenr']) === (int)$accountNo + 1) {
				return 0;
			}
		}
		if (!db_fetch_array(db_select("select id from varer where lower(varenr) like '$prefix%'", __FILE__ . " linje " . __LINE__))) {
			return 0;
		}
		$topNo = 0;
		$topId = 0;
		$topItemNo = '';
		$topFingerprint = '';
		// md5 is taken by the database in the same read, so the copy can check that the last item is still this text
		$q = db_select("select id, varenr, md5(varenr) as fingerprint from varer where lower(varenr) like '$prefix%'", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			$itemNo = (string)$r['varenr'];
			$itemNumber = commissionItemSeriesNumber($prefix, $itemNo);
			if ($itemNumber > $topNo) {
				$topNo = $itemNumber;
				$topId = (int)$r['id'];
				$topItemNo = $itemNo;
				$topFingerprint = strtolower((string)$r['fingerprint']);
			}
		}
		if (!$topId) {
			return 0;
		}
		if (is_array($candidates)) {
			// The highest of the given numbers within reach of this series' last item; 0 when none is
			$accountNo = 0;
			foreach ($candidates as $candidate) {
				if (commissionItemSeriesInReach($topNo, (int)$candidate) && (int)$candidate > $accountNo) {
					$accountNo = (int)$candidate;
				}
			}
		}
		if ($fromDebitors && !commissionItemSeriesInReach($topNo, $accountNo)) {
			// The highest saved number is out of reach (e.g. a phone number): the highest saved customer within reach
			$accountNo = commissionItemSeriesDebitorTop($topNo);
		}
		if (!commissionItemSeriesInReach($topNo, $accountNo)) {
			return 0;
		}
		return commissionItemSeriesCopy($prefix, $topId, $topNo, $topItemNo, $topFingerprint, commissionItemSeriesLastNo($topNo, $accountNo));
	}
}

if (!function_exists('commissionItemSeriesCopy')) {
	/**
	 * Create kb/kn + shop code + topNo + 1 .. $lastNo as copies of the series' last item, in one statement.
	 *
	 * @param string $prefix      'kb' or 'kn'.
	 * @param int    $topId       varer.id of the series' last item.
	 * @param int    $topNo       Its number (e.g. 4999).
	 * @param string $topItemNo   Its varenr as it was read (kb/kn + 3-character shop code + number, maybe a line feed).
	 * @param string $fingerprint md5(varenr) from the same read; nothing is copied when the item has been renamed since.
	 * @param int    $lastNo      The last number to create (commissionItemSeriesLastNo()).
	 * @return int Number of items created; 0 with $GLOBALS['commissionItemSeriesFailed'] set when the statement failed or
	 *             the last item has changed since it was read (the next run reads the series again).
	 */
	function commissionItemSeriesCopy($prefix, $topId, $topNo, $topItemNo, $fingerprint, $lastNo) {
		$topId = (int)$topId;
		$topNo = (int)$topNo;
		if (($prefix !== 'kb' && $prefix !== 'kn') || !preg_match('/^[0-9a-f]{32}$/', (string)$fingerprint)) {
			$GLOBALS['commissionItemSeriesFailed'] = true;
			return 0;
		}
		$template = db_fetch_array(db_select("select * from varer where id = '$topId'", __FILE__ . " linje " . __LINE__));
		if (!$template) {
			// Deleted since it was read: the next run reads the series again
			$GLOBALS['commissionItemSeriesFailed'] = true;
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
		$count = (int)$lastNo - $topNo;
		if ($count < 1 || $count > 99999) {
			// Never more than three blocks (COMMISSION_ITEM_SERIES_MAX_JUMP); the number table below has 100000 rows
			return 0;
		}
		// All or nothing in one statement: inserted items move the series' last item, so a part block would never be
		// finished later. No number after the last item exists (it is the highest), so the new items are exactly
		// topNo + 1 to lastNo; a cross join of five digit tables makes those numbers in the database.
		$digit = '(select 0 as d union all select 1 union all select 2 union all select 3 union all select 4 union all '
			. 'select 5 union all select 6 union all select 7 union all select 8 union all select 9)';
		$number = "d1.d + 10 * d2.d + 100 * d3.d + 1000 * d4.d + 10000 * d5.d";
		$numbers = "(select $number + " . ($topNo + 1) . " as nr from $digit d1, $digit d2, $digit d3, $digit d4, $digit d5 "
			. "where $number < $count) n";
		// kb/kn (a constant here) + the shop code cut from the last item's own varenr in the database + the number. The cut
		// counts characters in the database: varenr is kb/kn (2), the shop code, the number's digits and, when PHP's $
		// accepted one, a line feed. Only numbers go into the statement, so it needs no escaping, keeps the code's bytes
		// and gives the same items when the SQL write log (.ht_modify.log) is run again, in any character set.
		$codeLength = "char_length(t.varenr) - " . (2 + strlen((string)$topNo) + (substr($topItemNo, -1) === "\n" ? 1 : 0));
		$newItemNo = "concat('$prefix', substring(t.varenr, 3, $codeLength), n.nr)";
		// Numbers saved by another writer (e.g. the item card) after the series was read are skipped and left as they are.
		// The subquery is not correlated, so the database looks the numbers up in one set (no index on lower(varenr)).
		$qtxt = "insert into varer ($columnList) select $newItemNo, 0$copiedColumns "
			. "from varer t, $numbers where t.id = '$topId' and md5(t.varenr) = '$fingerprint' "
			. "and lower($newItemNo) not in (select lower(v.varenr) from varer v where v.varenr is not null and lower(v.varenr) like '$prefix%')";
		try {
			$created = db_modify($qtxt, __FILE__ . " linje " . __LINE__, false, null, true);
		} catch (mysqli_sql_exception $e) {
			// mysqli in strict mode (the PHP 8.1+ default) throws instead of returning the error
			error_log('SD-831 kommission item series: ' . $e->getMessage());
			$created = null;
		}
		if (!is_int($created) || $created === 0) {
			// The statement changed nothing in varer (refused, or the last item was renamed after it was read), so the
			// next run reads the series again and creates the whole block
			$GLOBALS['commissionItemSeriesFailed'] = true;
			return 0;
		}
		return $created;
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
	 * Both databases wait at most COMMISSION_ITEM_SERIES_LOCK_WAIT seconds; the PostgreSQL lock is per database, and each regnskab is its own database.
	 *
	 * @return bool True when the lock is held.
	 */
	function commissionItemSeriesLock() {
		global $db_type;
		if ($db_type == 'mysql' || $db_type == 'mysqli') {
			// GET_LOCK names are server-wide, so the database is part of the name
			$q = db_select("SELECT GET_LOCK(CONCAT('saldi:commissionItemSeries:', MD5(DATABASE())), " . (int)COMMISSION_ITEM_SERIES_LOCK_WAIT . ") AS locked", __FILE__ . " linje " . __LINE__);
			$r = $q ? db_fetch_array($q) : null;
			return ($r && (int)$r['locked'] === 1);
		}
		// pg_advisory_lock() waits without a limit, so try every 0.2 seconds until the deadline
		$deadline = microtime(true) + COMMISSION_ITEM_SERIES_LOCK_WAIT;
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
		$GLOBALS['commissionItemSeriesFailed'] = false;
		if (!commissionItemSeriesEnabled()) {
			return 0;
		}
		if ($db_type == 'mysql' || $db_type == 'mysqli') {
			$qtxt = "select max(cast(kontonr as unsigned)) as top from adresser where art = 'D' and kontonr regexp '^[0-9]{1,9}$'";
		} else {
			$qtxt = "select max(cast(kontonr as bigint)) as top from adresser where art = 'D' and kontonr ~ '^[0-9]{1,9}$'";
		}
		$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
		if ($q === false) {
			// The lookup failed: reported as a failure, not as a run that had nothing to do
			$GLOBALS['commissionItemSeriesFailed'] = true;
			return 0;
		}
		$r = db_fetch_array($q);
		$accountNo = $r ? (int)$r['top'] : 0;
		// A series this number is out of reach for uses the highest saved customer within reach (commissionItemSeriesFill())
		return $accountNo > 0 ? commissionItemSeriesRun($accountNo, true) : 0;
	}
}
