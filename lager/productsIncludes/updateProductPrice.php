<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- lager/productsIncludes/updateProductPrice.php --- lap 5.1.1 --- 2026-12-04 ---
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
// Copyright (c) 2003-2026 saldi.dk aps
// ----------------------------------------------------------------------
// 20260304 PHR Costprices was insert several time at same day if same product was bought on more than one orderline.
// 20261204 MMR SST-1088 Restored the 20260304 fix, which 93a9c2154 reverted: the history is looked up by vare_id and
//              delivery date, one row per item and day, and a newer history row keeps the item's cost price.

if (!function_exists('updateProductPrice')) {
function updateProductPrice($productId,$newCost,$deliveryDate) {
	$qtxt=NULL;
	if (!$deliveryDate) $deliveryDate=date("Y-m-d");
	$qtxt = "select id,kostpris,transdate from kostpriser where vare_id='$productId' and transdate = '$deliveryDate' order by id desc limit 1";
	$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
	if (!$r) {
		$qtxt="insert into kostpriser (vare_id,kostpris,transdate) values ('$productId','$newCost','$deliveryDate')";
		db_modify($qtxt,__FILE__ . " linje " . __LINE__);
	} elseif ($r['kostpris'] != $newCost) {
		$qtxt="update kostpriser set kostpris='$newCost' where id = '$r[id]'";
		db_modify($qtxt,__FILE__ . " linje " . __LINE__);
		$qtxt="delete from kostpriser where vare_id='$productId' and transdate = '$deliveryDate' and id != '$r[id]'";
		db_modify($qtxt,__FILE__ . " linje " . __LINE__);
	}
	// A newer cost price in the history wins: an invoice with an earlier delivery date does not change the item's cost price.
	$qtxt = "select id from kostpriser where vare_id='$productId' and transdate > '$deliveryDate' limit 1";
	if (db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) return;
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
		include_once("../lager/productsIncludes/addToPriceFunc.php");
		if ($newCost && $salesPrice_multiplier>0 && $salesPrice_method && $salesPrice_rounding){
			$salesPrice = addToPriceFunc($newCost, $salesPrice_rounding, $salesPrice_multiplier, $salesPrice_method);
			if ($salesPrice) {
				$qtxt = "update varer set salgspris='$salesPrice' where id='$productId'";
				db_modify($qtxt,__FILE__ . " linje " . __LINE__);
			}
		}
		if ($newCost && $tier_price_multiplier>0 && $tier_price_method && $tier_price_rounding){
			$tier_price = addToPriceFunc($newCost, $tier_price_rounding, $tier_price_multiplier, $tier_price_method);
			if ($tier_price) {
				$qtxt = "update varer set tier_price='$tier_price' where id='$productId'";
				db_modify($qtxt,__FILE__ . " linje " . __LINE__);
			}
		}
		if ($newCost && $retail_price_multiplier>0 && $retail_price_method && $retail_price_rounding){
			$retail_price = addToPriceFunc($newCost, $retail_price_rounding, $retail_price_multiplier, $retail_price_method);
			if ($retail_price) {
				$qtxt = "update varer set retail_price='$retail_price' where id='$productId'";
				db_modify($qtxt,__FILE__ . " linje " . __LINE__);
			}
		}
		}
}}

?>
