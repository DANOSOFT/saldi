<?php
// 20261211 CDX/ASR Simplify new ledgers' navigation immediately, independently of server enforcement in observe mode.

/** @return bool Whether a feature belongs in this ledger's interface; rendering never records an attempted operation. */
function ent_visible(?string $feature): bool
{
	return $feature === null || !ent_applies() || ent_allows($feature);
}

/** @return bool Package visibility in addition to the menu's existing role and legacy-licence checks. */
function ent_menu_visible(string $permission, string $url = ''): bool
{
	$feature = ent_feature_for_page((string) parse_url($url, PHP_URL_PATH));
	if ($feature === null) $feature = ent_feature_for_permission($permission);
	if ($permission === 'settings.pos') $feature = 'pos.kasse';
	return ent_visible($feature);
}

/**
 * Presentation only: shared-page actions still need their own request checks.
 * Employee/user management, bookkeeping, invoicing and import/export remain visible.
 *
 * @return bool Whether a settings section or registry entry belongs in menus and search.
 */
function ent_settings_visible(string $section, string $url = '', string $group = ''): bool
{
	if (!ent_applies()) return true;
	parse_str((string) parse_url($url, PHP_URL_QUERY), $params);
	if ($section === '') {
		$section = is_string($params['s'] ?? null) ? $params['s'] : '';
	}
	if (is_string($params['item'] ?? null) && !ent_settings_item_visible($section, $params['item'])) return false;
	$feature = ent_feature_for_settings($section);
	$sections = array(
		'purchase.orders' => 'kreditor.ordre',
		'sales.mysale' => 'kommission',
		'organisation.departments' => 'finans.dimensioner',
		'organisation.projects' => 'finans.dimensioner',
		'items.warehouses' => 'lager.multilocation',
		'items.stock' => 'lager.styring',
	);
	if ($feature === null) $feature = $sections[$section] ?? null;
	if ($feature === null && (strpos($section, 'items.') === 0 || $group === 'items')) $feature = 'lager.varer';
	if ($feature === null && $group === 'pos') $feature = 'pos.kasse';
	if ($feature === null) $feature = ent_feature_for_page((string) parse_url($url, PHP_URL_PATH));
	return ent_visible($feature);
}

/** @return bool Visibility of an integration within the shared integration settings page; general API and bank stay available. */
function ent_settings_item_visible(string $section, string $item): bool
{
	if ($section !== 'integrations.connections') return true;
	$features = array('webshop' => 'shop.integration', 'easyubl' => 'debitor.peppol', 'app' => 'lager.barcode',
		'mobilepay' => 'pos.kasse', 'flatpay' => 'pos.kasse', 'vibrant' => 'pos.kasse');
	return ent_visible($features[$item] ?? null);
}
