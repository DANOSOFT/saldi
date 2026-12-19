<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/opdat_func/repairBatchStockStatus.php --- ver 5.1.1 --- 2026-12-17 ---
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
// 20261217 CL/MMR SST-1029 One-time repair of lagerstatus for items with batch control, called from betweenUpdates.php.
//                 Before SST-960 a sale of such an item was taken off lagerstatus twice, so lagerstatus is too low.
//                 lagerstatus per warehouse and variant becomes the rest of the item's batches there, only where the batches' rest equals varer.beholdning.
//                 Other items are left alone and listed.
//                 Codex round 1: everything is read in one snapshot (REPEATABLE READ), so a stock transfer committed while the repair reads cannot mix two states.
//                 A row changed since the snapshot rolls the whole repair back, and the next login tries again.
//                 Review (PR #1413): the flag's description also names the repaired items with their figures before and after, per warehouse.

if (!function_exists('batchStockStatusKey')) {
	/**
	 * The warehouse and variant a lagerstatus row or a batch counts under. No warehouse (NULL, 0 or below) counts as
	 * warehouse 1, as the stock count (lager/optalling.php) does; no variant counts as variant 0.
	 *
	 * @param mixed $variantId lagerstatus.variant_id or batch_kob.variant_id.
	 * @param mixed $warehouse lagerstatus.lager or batch_kob.lager.
	 * @return string "<variant>:<warehouse>"
	 */
	function batchStockStatusKey($variantId, $warehouse) {
		$warehouse = (int) $warehouse;
		return (int) $variantId . ':' . ($warehouse < 1 ? 1 : $warehouse);
	}
}

if (!function_exists('batchStockStatusNumber')) {
	/**
	 * A quantity read from the database as a plain decimal string that can go into SQL unquoted, or null when it is
	 * not one. NULL counts as 0.
	 *
	 * @param mixed $value
	 * @return string|null
	 */
	function batchStockStatusNumber($value) {
		if ($value === null || $value === '') {
			return '0';
		}
		$value = trim((string) $value);
		return preg_match('/^-?\d+(\.\d+)?$/', $value) ? $value : null;
	}
}

if (!function_exists('batchStockStatusPlan')) {
	/**
	 * Decides the new lagerstatus rows of the items with batch control.
	 *
	 * batch_kob.rest was right all along, so the rest of an item's batches in a warehouse and variant is what
	 * lagerstatus should say there. An item is only repaired when its batches' rest in all warehouses equals
	 * varer.beholdning; then the one lagerstatus row of each warehouse and variant gets the rest there, and a row in a
	 * warehouse and variant without any rest gets 0. An item is left alone and listed when its rest does not equal
	 * varer.beholdning, when a warehouse and variant with rest has no lagerstatus row, or when it has more than one.
	 * Rows that already hold the right figure are not changed, so a second run changes nothing.
	 *
	 * @param array<int, array{varenr: string, beholdning: mixed}> $items The items with batch control by vare_id.
	 * @param array<int, array<string, mixed>> $rests The batches' rest by vare_id and batchStockStatusKey().
	 * @param array<int, list<array{id: mixed, variant_id: mixed, lager: mixed, beholdning: mixed}>> $rows The
	 *        lagerstatus rows by vare_id.
	 * @return array{
	 *   changes: array<int, array<int, array{old: string|null, new: string}>>,  The new beholdning by vare_id and lagerstatus id, with the old one (null where it is NULL).
	 *   listed: array<int, string>,  Why an item was left alone, by vare_id.
	 * }
	 */
	function batchStockStatusPlan($items, $rests, $rows) {
		$changes = array();
		$listed = array();
		foreach ($items as $vareId => $item) {
			$cardStock = batchStockStatusNumber($item['beholdning']);
			$itemRests = if_array($rests, $vareId);
			$itemRows = if_array($rows, $vareId);
			$restTotal = 0.0;
			$unreadable = $cardStock === null;
			foreach ($itemRests as $rest) {
				$rest = batchStockStatusNumber($rest);
				if ($rest === null) {
					$unreadable = true;
				} else {
					$restTotal += (float) $rest;
				}
			}
			$statusTotal = 0.0;
			$byKey = array();
			foreach ($itemRows as $row) {
				$byKey[batchStockStatusKey($row['variant_id'], $row['lager'])][] = $row;
				$statusTotal += (float) batchStockStatusNumber($row['beholdning']);
			}
			if ($unreadable) {
				$listed[$vareId] = 'a quantity is not a number';
				continue;
			}
			if (abs($restTotal - (float) $cardStock) >= 0.0005) {
				$listed[$vareId] = "the batches' rest $restTotal is not the item card's $cardStock (lagerstatus $statusTotal)";
				continue;
			}
			$itemChanges = array();
			$problem = '';
			$keys = array_unique(array_merge(array_keys($itemRests), array_keys($byKey)));
			sort($keys);
			foreach ($keys as $key) {
				$target = isset($itemRests[$key]) ? batchStockStatusNumber($itemRests[$key]) : '0';
				$keyRows = if_array($byKey, $key);
				list($variant, $warehouse) = explode(':', $key);
				$where = "warehouse $warehouse" . ($variant !== '0' ? " variant $variant" : '');
				$hasStock = abs((float) $target) >= 0.0005;
				if (!$keyRows) {
					if ($hasStock) {
						$problem = "$where has rest $target but no lagerstatus row";
						break;
					}
					continue;
				}
				if (count($keyRows) > 1 && $hasStock) {
					$problem = "$where has rest $target and " . count($keyRows) . ' lagerstatus rows';
					break;
				}
				foreach ($keyRows as $row) {
					$old = batchStockStatusNumber($row['beholdning']);
					if ($old === null) {
						$problem = "$where has a lagerstatus figure that is not a number";
						break 2;
					}
					if (abs((float) $old - (float) $target) >= 0.0005) {
						$itemChanges[(int) $row['id']] = array('old' => $row['beholdning'] === null ? null : $old, 'new' => $target);
					}
				}
			}
			if ($problem !== '') {
				$listed[$vareId] = $problem;
			} elseif ($itemChanges) {
				$changes[$vareId] = $itemChanges;
			}
		}
		return array('changes' => $changes, 'listed' => $listed);
	}
}

if (!function_exists('repairBatchStockStatus')) {
	/**
	 * Repairs lagerstatus of the items with batch control once (SST-1029).
	 *
	 * Before SST-960 (PR #1102) includes/ordrefunc.php took a delivery of an item with batch control off lagerstatus
	 * twice, in linjeopdat() and again in batch_salg_lev(), and krediter() put a return back again too. varer.beholdning
	 * and batch_kob.rest were right, so lagerstatus per warehouse and variant became too low. Must only run on code that
	 * has SST-960, or new sales skew it again.
	 *
	 * The items are those in an item group (grupper art 'VG') with batch control (box9 'on') in any fiscal year. What
	 * changes is decided by batchStockStatusPlan(). The items, the batches and lagerstatus are read in one snapshot
	 * (REPEATABLE READ), so a sale, receipt or stock transfer committed while the repair reads is either wholly in what
	 * it reads or not at all. Each item is written by one UPDATE that only takes rows still holding the figure that was
	 * read, and only while varer.beholdning is still the figure that was read. A row changed since the snapshot fails
	 * that UPDATE (PostgreSQL: a serialization error; MySQL, whose UPDATE sees the newest row: the guard matches
	 * nothing), and then the whole repair is rolled back without the flag and the next login tries again. Runs once: the flag settings system/batch_stock_status is written in the same transaction as the rows,
	 * under a lock, and read again once the lock is held. Changed and listed items are logged with error_log(), and the
	 * flag's description holds the counts, the item numbers of the listed items and the repaired items with their
	 * figures before and after per warehouse (cut off with " ..." near 3900 bytes).
	 *
	 * @param string $dbType $db_type from includes/connect.php ('postgresql', 'mysql' or 'mysqli').
	 * @return string 'done' when the repair is complete (now or earlier), 'busy' when the MySQL lock was not granted,
	 *                'failed' when it was rolled back (the next login tries again).
	 */
	function repairBatchStockStatus($dbType) {
		$flagQuery = "SELECT id FROM settings WHERE var_grp = 'system' AND var_name = 'batch_stock_status'";
		if (db_fetch_array(db_select($flagQuery, __FILE__ . " linje " . __LINE__))) {
			return 'done';
		}
		$db = isset($GLOBALS['db']) ? (string) $GLOBALS['db'] : '';
		$isMysql = in_array($dbType, array('mysql', 'mysqli'), true);
		if ($isMysql) {
			// GET_LOCK is server-wide, so the name carries the database.
			$lockName = 'saldi_batchstock_' . substr(md5($db), 0, 16);
			$locked = db_fetch_array(db_select("SELECT GET_LOCK('$lockName', 30) AS acquired", __FILE__ . " linje " . __LINE__));
			if (!$locked || (int) $locked['acquired'] !== 1) {
				return 'busy'; // the next login tries again
			}
			$unlock = "SELECT RELEASE_LOCK('$lockName')";
		} else {
			db_select("SELECT pg_advisory_lock(hashtext('saldi_batch_stock_status'))", __FILE__ . " linje " . __LINE__);
			$unlock = "SELECT pg_advisory_unlock(hashtext('saldi_batch_stock_status'))";
		}
		$open = false; // whether this function's transaction is still open
		try {
			// Another login may have finished it while this one waited for the lock.
			if (db_fetch_array(db_select($flagQuery, __FILE__ . " linje " . __LINE__))) {
				return 'done';
			}
			// One snapshot for every read below. MySQL takes the level for the next transaction, PostgreSQL inside it.
			if ($isMysql) {
				db_modify("SET TRANSACTION ISOLATION LEVEL REPEATABLE READ", __FILE__ . " linje " . __LINE__);
				transaktion('begin');
			} else {
				transaktion('begin');
				db_modify("SET TRANSACTION ISOLATION LEVEL REPEATABLE READ", __FILE__ . " linje " . __LINE__);
			}
			$open = true;
			$batchItems = "SELECT id FROM varer WHERE gruppe IN (SELECT kodenr FROM grupper WHERE art = 'VG' AND trim(box9) = 'on')";
			$items = array();
			$q = db_select("SELECT id, varenr, beholdning FROM varer WHERE id IN ($batchItems) ORDER BY id", __FILE__ . " linje " . __LINE__);
			while ($r = db_fetch_array($q)) {
				$items[(int) $r['id']] = array('varenr' => (string) $r['varenr'], 'beholdning' => $r['beholdning']);
			}
			$rests = array();
			$rows = array();
			if ($items) {
				// The GROUP BY repeats the expressions (doc/ai/convention_sql_alias_resolution.md).
				$warehouse = "CASE WHEN coalesce(lager, 0) < 1 THEN 1 ELSE lager END";
				$qtxt = "SELECT vare_id, coalesce(variant_id, 0) AS variant, $warehouse AS warehouse, sum(rest) AS rest FROM batch_kob ";
				$qtxt.= "WHERE vare_id IN ($batchItems) AND rest IS NOT NULL GROUP BY vare_id, coalesce(variant_id, 0), $warehouse";
				$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
				while ($r = db_fetch_array($q)) {
					$rests[(int) $r['vare_id']][batchStockStatusKey($r['variant'], $r['warehouse'])] = $r['rest'];
				}
				$qtxt = "SELECT id, vare_id, variant_id, lager, beholdning FROM lagerstatus WHERE vare_id IN ($batchItems) ORDER BY id";
				$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
				while ($r = db_fetch_array($q)) {
					$rows[(int) $r['vare_id']][] = $r;
				}
			}
			$plan = batchStockStatusPlan($items, $rests, $rows);
			$log = array();
			$repairedEntries = array();
			foreach ($plan['changes'] as $vareId => $itemChanges) {
				$set = $where = $done = array();
				foreach ($itemChanges as $id => $change) {
					$set[] = "WHEN $id THEN $change[new]";
					$where[] = "(id = $id AND " . ($change['old'] === null ? 'beholdning IS NULL' : "beholdning = $change[old]") . ')';
					$done[] = "id $id " . ($change['old'] === null ? 'NULL' : $change['old']) . " -> $change[new]";
				}
				$card = batchStockStatusNumber($items[$vareId]['beholdning']);
				$cardCheck = $items[$vareId]['beholdning'] === null ? 'beholdning IS NULL' : "beholdning = $card";
				$qtxt = "UPDATE lagerstatus SET beholdning = CASE id " . implode(' ', $set) . " END WHERE vare_id = " . (int) $vareId;
				$qtxt.= " AND (" . implode(' OR ', $where) . ")";
				$qtxt.= " AND vare_id IN (SELECT id FROM varer WHERE id = " . (int) $vareId . " AND $cardCheck)";
				$written = db_modify($qtxt, __FILE__ . " linje " . __LINE__, false, null, true);
				if (!is_int($written) || $written !== count($itemChanges)) {
					// A sale, return, receipt or transfer changed the item since the snapshot: try again at the next login.
					$open = false;
					transaktion('rollback');
					error_log("Saldi $db: SST-1029 lagerstatus repair of item " . $items[$vareId]['varenr'] . " (vare_id $vareId) found it changed; rolled back, the next login tries again");
					return 'failed';
				}
				$log[] = 'item ' . $items[$vareId]['varenr'] . " (vare_id $vareId) " . implode(', ', $done);
				// For the flag: the figures by warehouse (and variant), the way the stock pages show them.
				$where = array();
				foreach ($rows[$vareId] as $row) {
					$where[(int) $row['id']] = 'lager ' . (int) $row['lager'] . ((int) $row['variant_id'] ? ' variant ' . (int) $row['variant_id'] : '');
				}
				$figures = array();
				foreach ($itemChanges as $id => $change) {
					$figures[] = $where[$id] . ' ' . ($change['old'] === null ? 'NULL' : $change['old']) . " -> $change[new]";
				}
				$repairedEntries[] = $items[$vareId]['varenr'] . ' (' . implode('; ', $figures) . ')';
			}
			$listedNumbers = array();
			foreach ($plan['listed'] as $vareId => $reason) {
				$listedNumbers[] = $items[$vareId]['varenr'];
				$log[] = 'item ' . $items[$vareId]['varenr'] . " (vare_id $vareId) left alone: $reason";
			}
			$summary = 'SST-1029 lagerstatus of items with batch control set to the rest of their batches: ' . count($plan['changes']) . ' items repaired, ';
			$summary.= count($plan['listed']) . ' left alone for a manual check';
			// The flag says what changed, so support can answer why a figure moved without the server log: the items
			// left alone first (they need a hand), then the repaired ones with their figures before and after. The item
			// numbers come from the database in its own encoding, so whole entries are cut off, never bytes.
			$description = $summary . '.';
			$sections = array('Left alone' => $listedNumbers, 'Repaired' => $repairedEntries);
			foreach ($sections as $label => $entries) {
				foreach ($entries as $i => $entry) {
					$piece = ($i ? ', ' : " $label: ") . $entry;
					if (strlen($description) + strlen($piece) > 3900) {
						$description .= ' ...';
						break 2;
					}
					$description .= $piece;
				}
			}
			$qtxt = "INSERT INTO settings (var_name, var_grp, var_value, var_description, user_id) ";
			$qtxt.= "VALUES ('batch_stock_status', 'system', '" . date('Ymd') . "', '" . db_escape_string($description, false) . "', 0)";
			db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			$open = false;
			transaktion('commit');
			// A failed statement rolls the whole transaction back on Postgres, the flag with it.
			if (!db_fetch_array(db_select($flagQuery, __FILE__ . " linje " . __LINE__))) {
				error_log("Saldi $db: SST-1029 lagerstatus repair was rolled back; the next login tries again");
				return 'failed';
			}
			if ($log) {
				error_log("Saldi $db: $summary (" . implode('; ', $log) . ')');
			}
			return 'done';
		} catch (Throwable $e) {
			// db_modify() throws instead of returning when $GLOBALS['db_throw_errors'] is set.
			if ($open) {
				transaktion('rollback');
			}
			error_log("Saldi $db: SST-1029 lagerstatus repair stopped (" . $e->getMessage() . "); rolled back, the next login tries again");
			return 'failed';
		} finally {
			db_select($unlock, __FILE__ . " linje " . __LINE__);
		}
	}
}
