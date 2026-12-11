<?php
// --- systemdata/shopify/mappingTables.php --- ver 5.1.1 --- 2026-12-11 ---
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
// The shipping-rate, payment and brand maps of a shop on mapping.php (WP04, K24): what the order
// intake uses to turn a Shopify order into a Saldi order. Shipping rate -> freight item and pickup
// lager; gateway and card brand -> the POS payment type the payment posts as; brand (ordrer.sprog,
// a form variant) -> the shop that sells it. Each table is its own form, saved in one transaction.
//
// 20261123 CL/MJ SD-865: created.
// 20261211 CL/MJ SD-865 review: a brand variant trimmed to another's name is saved once.

require_once __DIR__ . '/../diverseIncludes/posSaleSettings.php'; # pos_sale_brand_variants(): the form variants a brand can be, the list the POS offers

/**
 * @var int|string|null $regnaar the session's fiscal year, set by includes/online.php
 */

/**
 * Handles a POST of the shipping, payment or brand form: saves and redirects (Post/Redirect/Get), or
 * returns the problems to show, keyed '<form>.<row>.<field>' ('<form>.form' when the save failed).
 *
 * @param list<array{lager: int}> $lagre
 * @return array<string, string> key => findtekst token
 */
function shopify_admin_mapping_tables_post(string $form, int $shopId, string $self, array $lagre): array {
	$text = function ($v): string {
		return is_string($v) ? trim($v) : '';
	};
	$posted = is_array($_POST['row'] ?? null) ? $_POST['row'] : array();
	$rows = array();
	foreach ($posted as $key => $row) {
		$key = (string)$key;
		if (!is_array($row) || ($key !== 'new' && !ctype_digit($key))) {
			continue;
		}
		$rows[$key] = array('slet' => !empty($row['slet']));
		foreach (array('rate_name', 'varenr', 'pickup_lager', 'gateway', 'card_brand', 'betalingstype') as $field) {
			$rows[$key][$field] = $text($row[$field] ?? '');
		}
	}
	if ($form === 'shipping') {
		foreach ($rows as $key => $row) {
			$rows[$key]['vare_id'] = $row['varenr'] === '' ? null : shopify_admin_vare_id($row['varenr']);
		}
		$problems = shopify_admin_validate_shipping($rows, array_column($lagre, 'lager'));
		$save = fn() => shopify_admin_save_shipping($shopId, $rows);
	} elseif ($form === 'payment') {
		$problems = shopify_admin_validate_payment($rows);
		$save = fn() => shopify_admin_save_payment($shopId, $rows);
	} elseif ($form === 'brands') {
		$variants = pos_sale_brand_variants();
		$chosen = array_values(array_unique(array_intersect($variants,is_array($_POST['brand'] ?? null) ? array_map('strval', $_POST['brand']) : array()))); // a variant trimmed to another's name is listed once
		$problems = array();
		foreach (shopify_admin_validate_brands($chosen, shopify_admin_brand_owners(), $shopId) as $brand) {
			$problems["brands.$brand"] = 'shopify.admin.mapping.error.brand_taken|Brandet sælges allerede af en anden shop.';
		}
		$save = fn() => shopify_admin_save_brands($shopId, $chosen);
	} else {
		return array();
	}
	$errors = array();
	foreach ($problems as $key => $token) {
		$errors[strpos($key, "$form.") === 0 ? $key : "$form.$key"] = $token;
	}
	if ($errors) {
		return $errors;
	}
	try {
		shopify_db_transaction($save);
	} catch (ShopifyConfigError | ShopifyDbError | ShopifySchemaError $e) {
		return array("$form.form" => 'shopify.admin.error.save|Ændringen kunne ikke gemmes. Prøv igen.');
	}
	shopify_admin_redirect($self . '#' . $form, 'shopify.admin.saved|Gemt.');
	return array();
}

/** One input cell, with the field's error under it. */
function shopify_admin_mapping_cell(string $name, string $value, array $errors, string $errorKey, string $disabled, string $extra = ''): string {
	$html = "<td><input name='" . shopify_admin_h($name) . "' value='" . shopify_admin_h($value) . "'$extra$disabled>";
	return $html . (isset($errors[$errorKey]) ? '<br>' . shopify_admin_error($errors[$errorKey]) : '') . '</td>';
}

/**
 * Prints the shipping, payment and brand forms of a shop. A form that came back with problems shows
 * what was posted; the others show what is stored.
 *
 * @param list<array{lager: int, beskrivelse: string}> $lagre
 * @param array<string, string> $errors from shopify_admin_mapping_tables_post()
 */
function shopify_admin_mapping_tables_render(int $shopId, string $self, array $lagre, array $errors, bool $canWrite): void {
	global $regnaar;
	$disabled = $canWrite ? '' : ' disabled';
	$postedForm = $errors ? (string)($_POST['form'] ?? '') : '';
	$posted = is_array($_POST['row'] ?? null) ? $_POST['row'] : array();
	$open = function (string $form, string $titleToken, string $helpToken) use ($self, $shopId, $errors): void {
		print "<h3 id='$form' style='margin:16px 8px 4px'>" . shopify_admin_t($titleToken) . "</h3>\n";
		print "<p style='margin:4px 8px'>" . shopify_admin_t($helpToken) . "</p>\n";
		print "<form method='post' action='" . shopify_admin_h($self) . "' style='margin:8px'>\n" . shopify_admin_form_fields();
		print "<input type='hidden' name='shop' value='$shopId'><input type='hidden' name='form' value='$form'>";
		if (isset($errors["$form.form"])) {
			print '<p>' . shopify_admin_error($errors["$form.form"]) . "</p>\n";
		}
	};
	$close = function () use ($canWrite): void {
		print $canWrite ? "<p><input type='submit' value='" . shopify_admin_t('shopify.admin.save|Gem') . "'></p>\n" : '';
		print "</form>\n";
	};
	$header = function (array $tokens): void {
		print "<table cellpadding='4' cellspacing='0' border='1' style='border-collapse:collapse'>\n<tr>";
		foreach ($tokens as $token) {
			print '<th>' . shopify_admin_t($token) . '</th>';
		}
		print "</tr>\n";
	};
	// a form that came back with problems keeps the rows it marked for deletion marked
	$slet = function (string $form, string $key) use ($postedForm, $posted, $disabled): string {
		$checked = $postedForm === $form && !empty($posted[$key]['slet']) ? ' checked' : '';
		return $key === 'new' ? '' : "<input type='checkbox' name='row[$key][slet]' value='1'$checked$disabled>";
	};
	$value = function (string $form, string $key, string $field, array $stored) use ($postedForm, $posted): string {
		if ($postedForm === $form) {
			$v = $posted[$key][$field] ?? '';
			return is_string($v) ? $v : '';
		}
		return (string)($stored[$field] ?? '');
	};

	$open('shipping', 'shopify.admin.mapping.shipping|Fragtmetoder', 'shopify.admin.mapping.shipping_help|Fragtmetoden fra Shopify og den fragtvare, ordren får. Uden en linje her bruges shoppens standardfragtvare, og der gives en alarm. Afhentningslager bruges, når kunden henter selv.');
	$header(array('shopify.admin.mapping.rate_name|Fragtmetode i Shopify', 'shopify.admin.mapping.varenr|Fragtvare (varenr.)', 'shopify.admin.mapping.pickup_lager|Afhentningslager', 'shopify.admin.mapping.delete|Slet'));
	$rows = shopify_admin_shipping_map($shopId);
	$rows[] = array('id' => 'new');
	foreach ($rows as $stored) {
		$key = (string)$stored['id'];
		print '<tr>' . shopify_admin_mapping_cell("row[$key][rate_name]", $value('shipping', $key, 'rate_name', $stored), $errors, "shipping.$key.rate_name", $disabled);
		print shopify_admin_mapping_cell("row[$key][varenr]", $value('shipping', $key, 'varenr', $stored), $errors, "shipping.$key.varenr", $disabled, " size='10'");
		$lager = $value('shipping', $key, 'pickup_lager', $stored);
		print "<td><select name='row[$key][pickup_lager]'$disabled><option value=''></option>";
		foreach ($lagre as $l) {
			print "<option value='{$l['lager']}'" . ((string)$l['lager'] === $lager ? ' selected' : '') . '>' . shopify_admin_h($l['lager'] . ' ' . $l['beskrivelse']) . '</option>';
		}
		print '</select>' . (isset($errors["shipping.$key.pickup_lager"]) ? '<br>' . shopify_admin_error($errors["shipping.$key.pickup_lager"]) : '') . '</td>';
		print '<td align="center">' . $slet('shipping', $key) . "</td></tr>\n";
	}
	print "</table>\n";
	$close();

	$open('payment', 'shopify.admin.mapping.payment|Betalinger', 'shopify.admin.mapping.payment_help|Betalingsudbyderen og korttypen fra Shopify og den betalingstype, betalingen bogføres som. Uden korttype gælder linjen alle kort fra udbyderen. Uden en linje bogføres betalingen som Ukendt kort, og der gives en alarm.');
	$header(array('shopify.admin.mapping.gateway|Udbyder i Shopify', 'shopify.admin.mapping.card_brand|Korttype', 'shopify.admin.mapping.betalingstype|Betalingstype i Saldi', 'shopify.admin.mapping.delete|Slet'));
	print "<datalist id='shopify-pay-types'>";
	foreach (shopify_admin_pay_types((int)($regnaar ?? 0)) as $type) {
		print "<option value='" . shopify_admin_h($type) . "'>";
	}
	print "</datalist>\n";
	$rows = shopify_admin_payment_map($shopId);
	$rows[] = array('id' => 'new');
	foreach ($rows as $stored) {
		$key = (string)$stored['id'];
		print '<tr>' . shopify_admin_mapping_cell("row[$key][gateway]", $value('payment', $key, 'gateway', $stored), $errors, "payment.$key.gateway", $disabled);
		print shopify_admin_mapping_cell("row[$key][card_brand]", $value('payment', $key, 'card_brand', $stored), $errors, "payment.$key.card_brand", $disabled, " size='12'");
		print shopify_admin_mapping_cell("row[$key][betalingstype]", $value('payment', $key, 'betalingstype', $stored), $errors, "payment.$key.betalingstype", $disabled, " list='shopify-pay-types'");
		print '<td align="center">' . $slet('payment', $key) . "</td></tr>\n";
	}
	print "</table>\n";
	$close();

	$open('brands', 'shopify.admin.mapping.brands|Brands', 'shopify.admin.mapping.brands_help|De formularvarianter (ordrens sprog), shoppen sælger under. Et brand kan kun høre til én shop.');
	$owners = shopify_admin_brand_owners();
	$picked = $postedForm === 'brands' && is_array($_POST['brand'] ?? null) ? array_map('strval', $_POST['brand']) : null;
	foreach (pos_sale_brand_variants() as $brand) {
		$owner = $owners[strtolower($brand)] ?? null;
		$checked = $picked !== null ? in_array($brand, $picked, true) : $owner === $shopId;
		$other = $owner !== null && $owner !== $shopId;
		print "<label style='display:block'><input type='checkbox' name='brand[]' value='" . shopify_admin_h($brand) . "'" . ($checked ? ' checked' : '') . ($other ? ' disabled' : $disabled) . '> ' . shopify_admin_h($brand);
		print ($other ? ' (' . shopify_admin_t('shopify.admin.mapping.brand_other|en anden shop') . ')' : '');
		print (isset($errors["brands.$brand"]) ? ' ' . shopify_admin_error($errors["brands.$brand"]) : '') . "</label>\n";
	}
	$close();
}
