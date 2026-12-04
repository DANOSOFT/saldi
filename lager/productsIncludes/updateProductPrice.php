<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- lager/productsIncludes/updateProductPrice.php --- ver 5.1.1 --- 2026-12-04 ---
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
// 20260304 PHR Costprices was insert several time at same day if same product was bought on more than one orderline.
// 20261204 CL/MMR SST-1088 Restored the 20260304 history lookup (by vare_id and date, one row per item and date), which 93a9c2154 reverted.

if (!function_exists('updateProductPrice')) {
	function updateProductPrice($productId, $newCost, $deliveryDate) {
		$productId = (int) $productId;
		$newCost = (float) $newCost;
		// The date is rebuilt from whole numbers, so only a valid YYYY-MM-DD reaches the SQL; otherwise today
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $deliveryDate, $d) && checkdate((int) $d[2], (int) $d[3], (int) $d[1])) {
			$deliveryDate = sprintf('%04d-%02d-%02d', (int) $d[1], (int) $d[2], (int) $d[3]);
		} else {
			$deliveryDate = date("Y-m-d");
		}
		global $db_type, $connection;
		$ownTransaction = false;
		if ($db_type == 'mysql' || $db_type == 'mysqli') {
			// MySQL/MariaDB: like the 20260304 fix, without locks (locking reads there take gap locks and can make two saves fail).
			// Known limit (Morten 2026-12-04): two saves of the same item at the same moment can still leave an extra row.
			$qtxt = "select id,kostpris from kostpriser where vare_id='$productId' and transdate = '$deliveryDate' order by id desc limit 1";
			$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
			if (!$r) {
				$qtxt = "insert into kostpriser (vare_id,kostpris,transdate) values ('$productId','$newCost','$deliveryDate')";
				db_modify($qtxt,__FILE__ . " linje " . __LINE__);
			} else {
				$historyId = (int) $r['id'];
				if ((float) $r['kostpris'] != $newCost) {
					db_modify("update kostpriser set kostpris='$newCost' where id = '$historyId'",__FILE__ . " linje " . __LINE__);
				}
				$qtxt = "delete from kostpriser where vare_id='$productId' and transdate = '$deliveryDate' and id != '$historyId'";
				db_modify($qtxt,__FILE__ . " linje " . __LINE__);
			}
		} else {
			// PostgreSQL: lock, history and the item's prices in one transaction. The callers normally run inside one, but the
			// variant stock save on the item card commits it early, so open our own when the connection is outside one.
			$ownTransaction = function_exists('pg_transaction_status') && pg_transaction_status($connection) === PGSQL_TRANSACTION_IDLE;
			if ($ownTransaction) transaktion('begin');
			// Lock the item row first, so two saves of the same item wait for each other.
			db_select("select id from varer where id='$productId' for update",__FILE__ . " linje " . __LINE__);
			// One history row per item and date: update the newest one, or insert one when there is none.
			$qtxt = "select id,kostpris from kostpriser where vare_id='$productId' and transdate = '$deliveryDate' order by id desc limit 1 for update";
			$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
			if (!$r) {
				$qtxt = "insert into kostpriser (vare_id,kostpris,transdate) values ('$productId','$newCost','$deliveryDate')";
				db_modify($qtxt,__FILE__ . " linje " . __LINE__);
			} elseif ((float) $r['kostpris'] != $newCost) {
				db_modify("update kostpriser set kostpris='$newCost' where id = '" . (int) $r['id'] . "'",__FILE__ . " linje " . __LINE__);
			}
			// Keep only the newest row for the item and date.
			$qtxt = "delete from kostpriser where vare_id='$productId' and transdate = '$deliveryDate' and id < ";
			$qtxt .= "(select max(id) from kostpriser where vare_id='$productId' and transdate = '$deliveryDate')";
			db_modify($qtxt,__FILE__ . " linje " . __LINE__);
		}
		db_modify("update varer set kostpris='$newCost' where id='$productId'",__FILE__ . " linje " . __LINE__);
		$qtxt="select * from varer where id='$productId'";
		$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
		$salesPrice_multiplier   = $r['salgspris_multiplier'];
		$salesPrice_method       = $r['salgspris_method'];
		$salesPrice_rounding     = $r['salgspris_rounding'];
		$tier_price_multiplier   = $r['tier_price_multiplier'];
		$tier_price_method       = $r['tier_price_method'];
		$tier_price_rounding     = $r['tier_price_rounding'];
		$retail_price_multiplier = $r['retail_price_multiplier'];
		$retail_price_method     = $r['retail_price_method'];
		$retail_price_rounding   = $r['retail_price_rounding'];

		if ($salesPrice_multiplier || $tier_price_multiplier || $retail_price_multiplier) {
			include_once(__DIR__ . "/addToPriceFunc.php");
			if ($newCost && $salesPrice_multiplier>0 && $salesPrice_method && $salesPrice_rounding){
				$salesPrice = addToPriceFunc($newCost, $salesPrice_rounding, $salesPrice_multiplier, $salesPrice_method);
				if ($salesPrice) {
					$salesPrice = (float) $salesPrice;
					$qtxt = "update varer set salgspris='$salesPrice' where id='$productId'";
					db_modify($qtxt,__FILE__ . " linje " . __LINE__);
				}
			}
			if ($newCost && $tier_price_multiplier>0 && $tier_price_method && $tier_price_rounding){
				$tier_price = addToPriceFunc($newCost, $tier_price_rounding, $tier_price_multiplier, $tier_price_method);
				if ($tier_price) {
					$tier_price = (float) $tier_price;
					$qtxt = "update varer set tier_price='$tier_price' where id='$productId'";
					db_modify($qtxt,__FILE__ . " linje " . __LINE__);
				}
			}
			if ($newCost && $retail_price_multiplier>0 && $retail_price_method && $retail_price_rounding){
				$retail_price = addToPriceFunc($newCost, $retail_price_rounding, $retail_price_multiplier, $retail_price_method);
				if ($retail_price) {
					$retail_price = (float) $retail_price;
					$qtxt = "update varer set retail_price='$retail_price' where id='$productId'";
					db_modify($qtxt,__FILE__ . " linje " . __LINE__);
				}
			}
		}
		if ($ownTransaction) transaktion('commit');
	}
}

?>
