<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- debitor/orderIncludes/webshopOrder.php --- ver 5.1.1 --- 2026-12-05 ---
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
// but WITHOUT ANY KIND OF CLAIM OR WARRANTY.
// See GNU General Public License for more details.
// http://www.saldi.dk/dok/GNU_GPL_v2.html
//
// Copyright (c) 2026-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20261202 CL/SZ SD-892 created: orderIsWebshopOrder() moved here from debitor/ordre.php so a test can run it.
//                An HML Shopify web order (a web row in shopify_order_links, no shop_id) counts as a webshop order, so opening it no longer fills its empty delivery fields with the debtor's primary delivery address.
//                The credit note of such an order counts too (kred_ord_id), as in includes/formfunk.php.
// 20261205 CL/SZ SD-901 The web-link check is orderIsShopifyWebOrder(), which includes/formfunk.php calls too instead of its own copy.

/**
 * Tell whether an order came from a webshop: it has a shop order id (ordrer.shop_id set and not 0),
 * or the HML Shopify intake linked it as a web order in shopify_order_links (that intake leaves shop_id empty).
 * A credit note made from such an order counts too: Kred links it back only through kred_ord_id, as in includes/formfunk.php.
 * Orders with shop_id are created by insert_shop_order() in api/rest_api.php or through api/v2/ordrer.php.
 * A store order (direction store) is made in Saldi and does not count. shopify_order_links is checked only on
 * PostgreSQL, and only once the tenant's update has created it (includes/betweenUpdates.php, ensure_shopify_schema()).
 *
 * @param int|string|null $orderId The order id (ordrer.id).
 * @return bool True when the order has a non-zero shop_id, or it or the order it credits has a web link.
 */
function orderIsWebshopOrder($orderId) {
	global $db_type;

	$orderId = (int)$orderId;
	if (!$orderId) return false;
	$qtxt = "select shop_id from ordrer where id = '$orderId'";
	$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	if (!$r) return false;
	if ((int)$r['shop_id'] !== 0) return true;
	return orderIsShopifyWebOrder($orderId);
}

/**
 * Tell whether the HML Shopify intake linked an order as a web order: it, or the order it credits (kred_ord_id),
 * has a web row in shopify_order_links. The order page (orderIsWebshopOrder()) and printing (includes/formfunk.php,
 * which prints a web order's split rows by line id) both decide by it. An order with only a shop_id doesn't count here.
 * Only PostgreSQL tenants whose update created shopify_order_links can have the link; anything else answers false.
 *
 * @param int|string|null $orderId The order id (ordrer.id).
 * @return bool True when the order or the order it credits has a web link.
 */
function orderIsShopifyWebOrder($orderId) {
	global $db_type;

	$orderId = (int)$orderId;
	if (!$orderId) return false;
	if (strtolower((string)$db_type) == 'mysql' || strtolower((string)$db_type) == 'mysqli') return false;
	$qtxt = "select case when to_regclass('shopify_order_links') is null then 0 else 1 end as has_links";
	$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	if (!$r || !$r['has_links']) return false;
	$qtxt = "select l.id from shopify_order_links l, ordrer o where o.id = '$orderId' and l.direction = 'web' ";
	$qtxt .= "and (l.ordre_id = o.id or l.ordre_id = o.kred_ord_id) limit 1";
	return (bool)db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
}
