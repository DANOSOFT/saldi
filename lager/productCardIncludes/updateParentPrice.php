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
		$qtxt = "update varer set kostpris = (select round(coalesce(sum(v.kostpris * s.antal), 0), 3) ";
		$qtxt .= "from styklister s join varer v on v.id = s.vare_id where s.indgaar_i = '$setId') ";
		$qtxt .= "where id = '$setId' and samlevare = 'on'";
		db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	}
}
?>
