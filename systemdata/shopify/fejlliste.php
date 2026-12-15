<?php
// --- systemdata/shopify/fejlliste.php --- ver 5.1.1 --- 2026-12-15 ---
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
// The Shopify error list (WP04, K25, NF-3) over shopify_errors: filtered by shop, kind and open or
// resolved. "Markér som løst" resolves a row through WP02's shopify_error_resolve(); "Kør igen" runs the
// job behind it again (shopify_admin_rerun()), for example an order refused for an unknown SKU once the
// item is fixed. An order's row links to its trace (spor.php).
//
// 20261123 CL/MJ SD-865: created.
// 20261215 CL/MJ SD-865 review: a queue or database error on "Kør igen" says the change was not saved instead of a blank page.

$title = 'Shopify fejlliste';
require __DIR__ . '/adminBootstrap.php';
require_once __DIR__ . '/../../includes/shopify/queue.php';
require_once __DIR__ . '/../../includes/shopify/errors.php';

$shops = shopify_shops();
$shopIds = array_map('intval', array_column($shops, 'id'));
$shopFilter = (int)($_GET['shop'] ?? 0);
$status = in_array($_GET['status'] ?? '', array('open', 'resolved', 'all'), true) ? $_GET['status'] : 'open';
$kinds = shopify_admin_error_kinds();
$kind = in_array($_GET['kind'] ?? '', $kinds, true) ? $_GET['kind'] : '';
$filter = array('shop_id' => in_array($shopFilter, $shopIds, true) ? $shopFilter : null, 'kind' => $kind, 'status' => $status);
$self = 'fejlliste.php?' . http_build_query(array('shop' => (int)$filter['shop_id'], 'kind' => $kind, 'status' => $status));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$id = isset($_POST['error_id']) && ctype_digit((string)$_POST['error_id']) ? (int)$_POST['error_id'] : 0;
	if ($id > 0 && isset($_POST['resolve'])) {
		shopify_error_resolve($id);
		shopify_admin_redirect($self, 'shopify.admin.errors.resolved|Fejlen er markeret som løst.');
	}
	if ($id > 0 && isset($_POST['rerun'])) {
		try {
			$said = shopify_admin_rerun($id);
		} catch (ShopifyConfigError | ShopifyDbError | ShopifySchemaError | ShopifyQueueError $e) {
			$said = 'shopify.admin.error.save|Ændringen kunne ikke gemmes. Prøv igen.';
		}
		shopify_admin_redirect($self, $said);
	}
	shopify_admin_redirect($self, 'shopify.admin.error.save|Ændringen kunne ikke gemmes. Prøv igen.');
}

shopify_admin_header('shopify.admin.errors.title|Shopify-fejlliste', 'fejlliste.php');
$canWrite = $shopifyAccess === 'write';
print "<form method='get' action='fejlliste.php' style='margin:8px'>";
print shopify_admin_t('shopify.admin.errors.shop|Shop') . " <select name='shop'><option value='0'>" . shopify_admin_t('shopify.admin.errors.all|Alle') . '</option>';
foreach ($shops as $shop) {
	print "<option value='" . (int)$shop['id'] . "'" . ((int)$shop['id'] === $filter['shop_id'] ? ' selected' : '') . '>' . shopify_admin_h($shop['shop_key']) . '</option>';
}
print '</select> ' . shopify_admin_t('shopify.admin.errors.kind|Type') . " <select name='kind'><option value=''>" . shopify_admin_t('shopify.admin.errors.all|Alle') . '</option>';
foreach ($kinds as $k) {
	print "<option value='" . shopify_admin_h($k) . "'" . ($k === $kind ? ' selected' : '') . '>' . shopify_admin_h($k) . '</option>';
}
print "</select> <select name='status'>";
foreach (array('open' => 'shopify.admin.errors.open|Åbne', 'resolved' => 'shopify.admin.errors.resolved_filter|Løste', 'all' => 'shopify.admin.errors.all|Alle') as $value => $token) {
	print "<option value='$value'" . ($value === $status ? ' selected' : '') . '>' . shopify_admin_t($token) . '</option>';
}
print "</select> <input type='submit' value='" . shopify_admin_t('shopify.admin.errors.show|Vis') . "'></form>\n";

$errors = shopify_admin_errors($filter);
if (!$errors) {
	print "<p style='margin:8px'>" . shopify_admin_t('shopify.admin.errors.none|Ingen fejl.') . "</p>\n";
	exit;
}
print "<table cellpadding='4' cellspacing='0' border='1' style='border-collapse:collapse;margin:8px'>\n<tr>";
foreach (array('shopify.admin.errors.last|Senest', 'shopify.admin.errors.shop|Shop', 'shopify.admin.errors.kind|Type', 'shopify.admin.errors.ref|Hvad', 'shopify.admin.errors.message|Besked', 'shopify.admin.errors.count|Antal', '') as $token) {
	print '<th>' . ($token === '' ? '' : shopify_admin_t($token)) . '</th>';
}
print "</tr>\n";
foreach ($errors as $error) {
	print '<tr><td>' . shopify_admin_h(date('d-m-Y H:i', (int)strtotime((string)$error['last_at']))) . '</td><td>' . shopify_admin_h($error['shop_key']) . '</td>';
	print '<td>' . shopify_admin_h($error['kind']) . '</td><td>' . shopify_admin_h($error['ref']);
	// an order error may name its order only in ref: a Shopify order GID, or ordre:<id> for a Saldi order
	$orderGid = $error['order_gid'] ?? (preg_match('#^gid://shopify/Order/[0-9]+$#', (string)$error['ref']) ? $error['ref'] : null);
	$ordreId = $error['ordre_id'] ?? (preg_match('/^ordre:([0-9]+)$/', (string)$error['ref'], $m) ? $m[1] : null);
	if ($orderGid !== null || $ordreId !== null) {
		print "<br><a href='spor.php?" . shopify_admin_h(http_build_query(array('order_gid' => $orderGid, 'ordre_id' => $ordreId))) . "'>" . shopify_admin_t('shopify.admin.errors.trace|Spor') . '</a>';
	}
	print '</td><td>' . shopify_admin_h($error['message']) . '</td><td>' . (int)$error['occurrences'] . '</td><td>';
	if ($error['resolved_at'] !== null) {
		print shopify_admin_t('shopify.admin.errors.resolved_at|Løst') . ' ' . shopify_admin_h(date('d-m-Y H:i', (int)strtotime((string)$error['resolved_at'])));
	} elseif ($canWrite) {
		print "<form method='post' action='" . shopify_admin_h($self) . "'>" . shopify_admin_form_fields() . "<input type='hidden' name='error_id' value='" . (int)$error['id'] . "'>";
		print "<input type='submit' name='resolve' value='" . shopify_admin_t('shopify.admin.errors.resolve|Markér som løst') . "'>";
		if ($error['job_id'] !== null) {
			print " <input type='submit' name='rerun' value='" . shopify_admin_t('shopify.admin.errors.rerun|Kør igen') . "'>";
		}
		print '</form>';
	}
	print "</td></tr>\n";
}
print "</table>\n";
