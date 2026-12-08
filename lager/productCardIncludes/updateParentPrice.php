<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- lager/productCardIncludes/updateParentPrice.php --- ver 5.1.1 --- 2026-12-04 ---
// LICENS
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
// Copyright (c) 2003-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 2021025 PHR Added retail_price
// 20261204 CL/MMR SST-1087 Sets are recalculated from their parts instead of getting the cost difference added, and sets inside sets use their own quantity.

if (!function_exists('updateParentPrice')) {
	/**
	 * Update every set (samlevare) that item $id is part of, and the sets above those.
	 * Cost: each set's kostpris is recalculated as the sum of its parts' kostpris x antal, like Gem on the set.
	 * Vejl. pris: the change $retailDiff x antal is added to each set, as before.
	 * Call it after the item's own new prices are saved.
	 *
	 * @param int   $id         the item whose price changed
	 * @param float $costDiff   not used any more; kept so existing callers keep working
	 * @param float $retailDiff change of the item's vejl. pris (retail_price)
	 * @param array $path       items already visited on this path, stops circular styklister
	 * @param array $skipRetail ids (keys) of sets whose vejl. pris was set directly, e.g. in the same item import
	 */
	function updateParentPrice($id, $costDiff, $retailDiff, $path = array(), $skipRetail = array())
	{
		$id = (int) $id;
		if (!$id || in_array($id, $path)) return;
		// The first call opens a transaction when the caller has none, so the set locks below last until the sets are written
		$ownTransaction = !$path && setPriceNeedsTransaction();
		if ($ownTransaction) transaktion('begin');
		if (!$path) lockSetsAbove(array($id));
		$path[] = $id;
		$parents = array();
		$q = db_select("select indgaar_i, antal from styklister where vare_id = '$id'", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			$parentId = (int) $r['indgaar_i'];
			if (!$parentId) continue;
			if (!isset($parents[$parentId])) $parents[$parentId] = 0;
			$parents[$parentId] += (float) $r['antal'];
		}
		foreach ($parents as $parentId => $antal) {
			if (in_array($parentId, $path)) continue; // circular stykliste: stop here
			recalcSetCost($parentId);
			$retailAmount = isset($skipRetail[$parentId]) ? 0 : round($antal * (float) $retailDiff, 3);
			if ($retailAmount != 0) {
				$qtxt = "update varer set retail_price = coalesce(retail_price, 0) + " . sprintf('%.3F', $retailAmount);
				$qtxt .= " where id = '$parentId'";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			}
			updateParentPrice($parentId, 0, $retailAmount, $path, $skipRetail);
		}
		if ($ownTransaction) transaktion('commit');
	}
}

if (!function_exists('lockSetsAbove')) {
	/**
	 * Lock every set above the given items (all levels) in one statement, in id order.
	 * Two saves that touch the same sets then always take the locks in the same order and wait instead of deadlocking.
	 * Callers that update sets for several items (purchase invoice, item import) call it once with all items first.
	 * With $includeItems the items themselves are locked in the same ordered statement; the item card and the purchase
	 * invoice do that before they write the items, so every lock of a save is taken in one id order.
	 *
	 * @param array $itemIds      items whose sets will be updated
	 * @param bool  $includeItems also lock the items themselves
	 */
	function lockSetsAbove($itemIds, $includeItems = false)
	{
		$todo = array_map('intval', (array) $itemIds);
		$seen = $sets = array();
		if ($includeItems) {
			foreach ($todo as $itemId) if ($itemId) $sets[$itemId] = $itemId;
		}
		while ($todo) {
			$itemId = array_pop($todo);
			if (!$itemId || isset($seen[$itemId])) continue;
			$seen[$itemId] = true;
			$q = db_select("select indgaar_i from styklister where vare_id = '$itemId'", __FILE__ . " linje " . __LINE__);
			while ($r = db_fetch_array($q)) {
				$parentId = (int) $r['indgaar_i'];
				if (!$parentId) continue;
				$sets[$parentId] = $parentId;
				$todo[] = $parentId;
			}
		}
		if (!$sets) return;
		sort($sets);
		$qtxt = "select id from varer where id in (" . implode(',', $sets) . ") order by id for update";
		db_select($qtxt, __FILE__ . " linje " . __LINE__);
	}
}

if (!function_exists('setPriceNeedsTransaction')) {
	/**
	 * True when a PostgreSQL connection is outside a transaction.
	 * The item card's variant stock save commits early, so a caller can be outside one.
	 * MySQL/MariaDB keep the caller's state (known limit, Morten 2026-12-04: two people saving different parts of
	 * the same set at the same moment can leave the set's cost short until the next change or Gem on the set).
	 *
	 * @return bool
	 */
	function setPriceNeedsTransaction()
	{
		global $db_type, $connection;
		if ($db_type == 'mysql' || $db_type == 'mysqli') return false;
		return function_exists('pg_transaction_status') && pg_transaction_status($connection) === PGSQL_TRANSACTION_IDLE;
	}
}

if (!function_exists('recalcSetCost')) {
	/**
	 * Set a set's kostpris to the sum of its parts' kostpris x antal (same as stykliste() on Gem).
	 *
	 * @param int $setId the set (samlevare) to recalculate
	 */
	function recalcSetCost($setId)
	{
		$setId = (int) $setId;
		// Lock the set first; the sum is read in a new statement after the lock, so it includes parts saved by
		// someone who held the lock before us. Three statements, so it also works on MySQL/MariaDB.
		$r = db_fetch_array(db_select("select id from varer where id = '$setId' and samlevare = 'on' for update", __FILE__ . " linje " . __LINE__));
		if (!$r) return;
		$qtxt = "select coalesce(sum(v.kostpris * s.antal), 0) as cost from styklister s ";
		$qtxt .= "join varer v on v.id = s.vare_id where s.indgaar_i = '$setId'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		$cost = sprintf('%.3F', round((float) $r['cost'], 3));
		db_modify("update varer set kostpris = '$cost' where id = '$setId'", __FILE__ . " linje " . __LINE__);
	}
}
?>
