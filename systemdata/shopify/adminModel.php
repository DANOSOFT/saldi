<?php
// --- systemdata/shopify/adminModel.php --- ver 5.1.1 --- 2026-12-11 ---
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
// Reads of the Shopify admin pages (WP04) that WP01's config.php has no reader for: the tenant's
// lagre with their roles, departments, items by number, and whether a secret is set (never its
// value). Writes go through WP01's shopify_save_*() functions only. Runs on the Shopify SQL
// adapter, except shopify_admin_menu_visible(), which the Systemdata menus call on any tenant.
//
// 20261102 CL/MJ SD-761: created.
// 20261123 CL/MJ SD-865: the lager-to-location mapping of a shop.
// 20261123 CL/MJ SD-865: the shipping-rate, payment and brand maps of a shop, and the POS payment types.
// 20261211 CL/MJ SD-865 review: a brand another shop took after validation rolls the brand save back.

/**
 * Whether the Systemdata menus show the Shopify entry: only on a PostgreSQL tenant that has a
 * shop, so the module stays dark on every other install. Danosoft creates the first shop through
 * systemdata/shopify/shops.php directly. Uses the legacy db_select(), as the menus do.
 */
function shopify_admin_menu_visible(): bool {
	global $db_type;
	static $visible = null;
	if ($visible === null) {
		$visible = false;
		if (!in_array(strtolower((string)$db_type), array('mysql', 'mysqli'), true)) {
			$r = db_fetch_array(db_select("SELECT to_regclass('shopify_shops') IS NOT NULL AS installed", __FILE__ . " linje " . __LINE__));
			if ($r && ($r['installed'] === 't' || $r['installed'] === true)) {
				$visible = (bool)db_fetch_array(db_select("SELECT 1 FROM shopify_shops LIMIT 1", __FILE__ . " linje " . __LINE__));
			}
		}
	}
	return $visible;
}

/**
 * Every lager of the tenant, from the Lagre setup (grupper LG) and from shopify_lager, with its
 * role; a lager without a shopify_lager row is 'ingen'. The LG rows of older accounting years
 * may still be present (SST-829), so the newest description per kodenr is used.
 *
 * @return list<array{lager: int, beskrivelse: string, rolle: string, prioritet: string, udstilling_af: string}>
 */
function shopify_admin_lagre(): array {
	$rows = shopify_db_rows(
		"SELECT k.lager, coalesce(g.beskrivelse, '') AS beskrivelse, coalesce(l.rolle, 'ingen') AS rolle,
		        coalesce(l.prioritet::text, '') AS prioritet, coalesce(l.udstilling_af::text, '') AS udstilling_af
		   FROM (SELECT kodenr AS lager FROM grupper WHERE art = 'LG' AND kodenr IS NOT NULL
		         UNION SELECT lager FROM shopify_lager) k
		   LEFT JOIN (SELECT DISTINCT ON (kodenr) kodenr, beskrivelse FROM grupper
		               WHERE art = 'LG' ORDER BY kodenr, id DESC) g ON g.kodenr = k.lager
		   LEFT JOIN shopify_lager l ON l.lager = k.lager
		  ORDER BY k.lager"
	);
	foreach ($rows as $i => $row) {
		$rows[$i]['lager'] = (int)$row['lager'];
	}
	return $rows;
}

/**
 * The departments (grupper AFD) a shop can belong to.
 *
 * @return list<array{kodenr: string, beskrivelse: string}>
 */
function shopify_admin_departments(): array {
	return shopify_db_rows("SELECT kodenr, coalesce(beskrivelse, '') AS beskrivelse FROM grupper WHERE art = 'AFD' AND kodenr > 0 ORDER BY kodenr");
}

/** The id of the item with this item number, null when there is none. */
function shopify_admin_vare_id(string $varenr): ?int {
	$rows = shopify_db_rows('SELECT id FROM varer WHERE varenr = $1 ORDER BY id LIMIT 1', array($varenr));
	return isset($rows[0]) ? (int)$rows[0]['id'] : null;
}

/** The item number of an item id, '' when the item is gone. */
function shopify_admin_varenr(?string $vareId): string {
	if ($vareId === null || $vareId === '') {
		return '';
	}
	$rows = shopify_db_rows('SELECT varenr FROM varer WHERE id = $1', array((int)$vareId));
	return isset($rows[0]) ? (string)$rows[0]['varenr'] : '';
}

/** Whether a secret of a shop is stored. The value itself is never read here. */
function shopify_admin_secret_set(string $shopKey, string $name): bool {
	return (bool)shopify_db_rows("SELECT 1 FROM settings WHERE var_grp = $1 AND var_name = $2 AND coalesce(var_value, '') <> '' LIMIT 1", array("shopify:$shopKey", $name));
}

/**
 * The lager-to-location mapping of a shop.
 *
 * @return array<int, string> lager => location GID
 */
function shopify_admin_location_map(int $shopId): array {
	$map = array();
	foreach (shopify_db_rows('SELECT lager, location_gid FROM shopify_location_map WHERE shop_id = $1 ORDER BY lager', array($shopId)) as $row) {
		$map[(int)$row['lager']] = (string)$row['location_gid'];
	}
	return $map;
}

/**
 * The shipping-rate map of a shop, with each freight item's number.
 *
 * @return list<array{id: string, rate_name: string, varenr: string, pickup_lager: string}>
 */
function shopify_admin_shipping_map(int $shopId): array {
	return shopify_db_rows(
		"SELECT m.id, m.rate_name, coalesce(v.varenr, '') AS varenr, coalesce(m.pickup_lager::text, '') AS pickup_lager
		   FROM shopify_shipping_map m LEFT JOIN varer v ON v.id = m.vare_id
		  WHERE m.shop_id = $1 ORDER BY m.rate_name",
		array($shopId)
	);
}

/**
 * The payment map of a shop.
 *
 * @return list<array{id: string, gateway: string, card_brand: string, betalingstype: string}>
 */
function shopify_admin_payment_map(int $shopId): array {
	return shopify_db_rows("SELECT id, gateway, card_brand, coalesce(betalingstype, '') AS betalingstype FROM shopify_payment_map WHERE shop_id = $1 ORDER BY gateway, card_brand", array($shopId));
}

/**
 * Which shop sells each brand.
 *
 * @return array<string, int> lower-cased brand (ordrer.sprog) => shop id
 */
function shopify_admin_brand_owners(): array {
	$owners = array();
	foreach (shopify_db_rows('SELECT sprog, shop_id FROM shopify_brands') as $row) {
		$owners[strtolower((string)$row['sprog'])] = (int)$row['shop_id'];
	}
	return $owners;
}

/**
 * The POS payment types of the year (grupper POS kodenr 1 box5), the types a web payment posts as.
 *
 * @return list<string>
 */
function shopify_admin_pay_types(int $year): array {
	$rows = shopify_db_rows("SELECT box5 FROM grupper WHERE art = 'POS' AND kodenr::text = '1' AND fiscal_year::text = $1", array((string)$year));
	$types = array_map('trim', explode(chr(9), (string)($rows[0]['box5'] ?? '')));
	return array_values(array_unique(array_filter($types, fn(string $t): bool => $t !== '')));
}

/**
 * Saves the posted shipping-rate rows of a shop: a marked row is deleted, an existing row updated, the
 * new row added. Deletions run first, so a row can take the name of one deleted in the same save.
 * Rows already validated with shopify_admin_validate_shipping(). Call inside
 * shopify_db_transaction(); the map's unique key refuses a rate name a concurrent save took.
 *
 * @param array<string, array{rate_name: string, vare_id: int|null, pickup_lager: string, slet: bool}> $rows
 */
function shopify_admin_save_shipping(int $shopId, array $rows): void {
	foreach ($rows as $key => $row) {
		if ($key !== 'new' && $row['slet']) {
			shopify_db_rows('DELETE FROM shopify_shipping_map WHERE id = $1 AND shop_id = $2', array((int)$key, $shopId));
		}
	}
	foreach ($rows as $key => $row) {
		$lager = $row['pickup_lager'] === '' ? null : (int)$row['pickup_lager'];
		if ($key === 'new') {
			if (!$row['slet'] && $row['rate_name'] !== '') {
				shopify_db_rows('INSERT INTO shopify_shipping_map (shop_id, rate_name, vare_id, pickup_lager) VALUES ($1, $2, $3, $4)', array($shopId, $row['rate_name'], $row['vare_id'], $lager));
			}
		} elseif (!$row['slet']) {
			shopify_db_rows('UPDATE shopify_shipping_map SET rate_name = $3, vare_id = $4, pickup_lager = $5, updated_at = now() WHERE id = $1 AND shop_id = $2',
				array((int)$key, $shopId, $row['rate_name'], $row['vare_id'], $lager));
		}
	}
}

/**
 * Saves the posted payment rows of a shop, as shopify_admin_save_shipping() does.
 *
 * @param array<string, array{gateway: string, card_brand: string, betalingstype: string, slet: bool}> $rows
 */
function shopify_admin_save_payment(int $shopId, array $rows): void {
	foreach ($rows as $key => $row) {
		if ($key !== 'new' && $row['slet']) {
			shopify_db_rows('DELETE FROM shopify_payment_map WHERE id = $1 AND shop_id = $2', array((int)$key, $shopId));
		}
	}
	foreach ($rows as $key => $row) {
		if ($key === 'new') {
			if (!$row['slet'] && $row['gateway'] !== '') {
				shopify_db_rows('INSERT INTO shopify_payment_map (shop_id, gateway, card_brand, betalingstype) VALUES ($1, $2, $3, $4)', array($shopId, $row['gateway'], $row['card_brand'], $row['betalingstype']));
			}
		} elseif (!$row['slet']) {
			shopify_db_rows('UPDATE shopify_payment_map SET gateway = $3, card_brand = $4, betalingstype = $5, updated_at = now() WHERE id = $1 AND shop_id = $2',
				array((int)$key, $shopId, $row['gateway'], $row['card_brand'], $row['betalingstype']));
		}
	}
}

/**
 * Makes the shop sell exactly the chosen brands: its other brands are removed, the new ones added.
 * Call inside shopify_db_transaction(). A brand another shop took after the form was validated throws,
 * so the whole save rolls back instead of skipping it.
 *
 * @param list<string> $chosen
 * @throws ShopifyDbError when another shop sells a chosen brand
 */
function shopify_admin_save_brands(int $shopId, array $chosen): void {
	$keep = array_map('strtolower', $chosen);
	foreach (shopify_db_rows('SELECT id, sprog FROM shopify_brands WHERE shop_id = $1', array($shopId)) as $row) {
		if (!in_array(strtolower((string)$row['sprog']), $keep, true)) {
			shopify_db_rows('DELETE FROM shopify_brands WHERE id = $1', array((int)$row['id']));
		}
	}
	$owners = shopify_admin_brand_owners();
	foreach ($chosen as $brand) {
		$owner = $owners[strtolower($brand)] ?? null;
		if ($owner === null) {
			shopify_db_rows('INSERT INTO shopify_brands (sprog, shop_id) VALUES ($1, $2)', array($brand, $shopId));
		} elseif ((int)$owner !== $shopId) {
			throw new ShopifyDbError('brand already sold by another shop');
		}
	}
}
