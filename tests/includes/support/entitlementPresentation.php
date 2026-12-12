<?php
// 20261211 CDX/ASR Render real menus against catalogue fixtures without connecting to a tenant database.

/** @return string Translation fallback sufficient to inspect links, page ids and menu structure. */
function findtekst($key, $language): string
{
	return explode('|', (string) $key, 2)[1] ?? (string) $key;
}

/** @return string Read-only query token; no database connection exists in this fixture. */
function db_select($query, ...$args): string { return $query; }

/** @return array|false Configured classic-menu modules; all other database readers see an empty result. */
function db_fetch_array($query)
{
	if (strpos($query, "select var_value from settings where var_grp='debitor' and var_name='mySale'") === 0
		|| strpos($query, "select var_value from settings where var_grp='rental'") === 0) return array('var_value' => 'on');
	if (strpos($query, "select id from grupper where art = 'POS'") === 0) return array('id' => 1);
	return false;
}

/** @return string Escaped value for query inspection only. */
function db_escape_string($value): string { return str_replace("'", "''", (string) $value); }

/** @return bool Fixture installation has optional modules; entitlement and role decisions remain real. */
function settings_has_module(string $module): bool { return true; }

/** @return bool Role permission independent of the package. */
function perm_can(string $permission, string $action): bool
{
	return !in_array($permission, $GLOBALS['ent_view_denied'], true);
}

/** @return bool No batch history in this fixture. */
function batch_expiry_in_use(): bool { return false; }

/** @return bool Batch reporting is not exercised by these menu fixtures. */
function batch_reports_allowed(): bool { return true; }

/** @return array Empty fiscal-year list for the real topbar context reader. */
function active_fiscal_years(): array { return array(); }

/** @return array{plans: array, features: array, addons: array, limits: array} Database-shaped fixture made from the editable policy data. */
function ent_view_catalog(): array
{
	$data = ent_policy();
	$catalog = array('plans' => array(), 'features' => array(), 'addons' => array(), 'limits' => array());
	foreach ($data['plans'] as $key => $plan) {
		$catalog['plans'][$key] = array('name' => $plan[0], 'included_users' => $plan[3], 'max_users' => $plan[4],
			'included_postings' => $plan[5], 'max_items' => $plan[6], 'included_webshops' => $plan[7],
			'price_ore' => $plan[2], 'extra_user_price_ore' => $plan[8], 'billing_interval' => 'month');
		$index = array_search($key, array_keys($data['plans']), true) + 3;
		foreach ($data['features'] as $feature) {
			$catalog['features'][$key][$feature[0]] = array('✓' => 'included', '✗' => 'none', 'B' => 'basic', 'A' => 'addon')[$feature[$index]];
		}
		$catalog['limits'][$key] = $data['limits'][$key];
	}
	foreach ($data['addons'] as $key => $addon) {
		$catalog['addons'][$key] = array('feature_key' => $addon[1], 'available_on' => $addon[4]);
	}
	return $catalog;
}
