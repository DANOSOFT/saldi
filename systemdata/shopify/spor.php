<?php
// --- systemdata/shopify/spor.php --- ver 5.1.0 --- 2026-11-23 ---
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
// The trace of one order (WP04, NF-4): read only, oldest first, across shopify_events, shopify_jobs,
// shopify_call_log (bodies as logged, which shopify_redact() has already cleaned) and shopify_errors.
// The order is looked up by its Shopify GID or its Saldi order id.
//
// 20261123 CL/MJ SD-865: created.

$title = 'Shopify spor';
require __DIR__ . '/adminBootstrap.php';

$gid = trim((string)($_GET['order_gid'] ?? ''));
$ordre = trim((string)($_GET['ordre_id'] ?? ''));
if ($gid !== '' && preg_match('/^[0-9]{1,19}$/', $gid)) {
	$gid = "gid://shopify/Order/$gid";
}
$gidValid = $gid === '' || preg_match('#^gid://shopify/Order/[0-9]{1,19}$#', $gid);
$ordreValid = $ordre === '' || preg_match('/^[0-9]{1,9}$/', $ordre);

shopify_admin_header('shopify.admin.trace.title|Shopify-spor', 'spor.php');
print "<form method='get' action='spor.php' style='margin:8px'>";
print shopify_admin_t('shopify.admin.trace.gid|Shopify-ordre (GID eller nummer)') . " <input name='order_gid' size='40' value='" . shopify_admin_h($gid) . "'> ";
print shopify_admin_t('shopify.admin.trace.ordre|eller Saldi-ordre-id') . " <input name='ordre_id' size='8' value='" . shopify_admin_h($ordre) . "'> ";
print "<input type='submit' value='" . shopify_admin_t('shopify.admin.errors.show|Vis') . "'></form>\n";
if (!$gidValid || !$ordreValid) {
	print "<p style='margin:8px'>" . shopify_admin_error('shopify.admin.trace.invalid|Skriv et Shopify-ordre-GID, et ordrenummer fra Shopify eller et Saldi-ordre-id.') . "</p>\n";
	exit;
}
if ($gid === '' && $ordre === '') {
	exit;
}
$trace = shopify_admin_trace($gid === '' ? null : $gid, $ordre === '' ? null : (int)$ordre);
print "<p style='margin:8px'>" . shopify_admin_h(trim(($trace['order_gid'] ?? '') . ($trace['ordre_id'] !== null ? '  ·  Saldi ' . $trace['ordre_id'] : ''))) . "</p>\n";
if (!$trace['entries']) {
	print "<p style='margin:8px'>" . shopify_admin_t('shopify.admin.trace.none|Intet registreret for ordren.') . "</p>\n";
	exit;
}
print "<table cellpadding='4' cellspacing='0' border='1' style='border-collapse:collapse;margin:8px'>\n<tr>";
foreach (array('shopify.admin.trace.at|Tid', 'shopify.admin.trace.source|Kilde', 'shopify.admin.trace.what|Hvad', 'shopify.admin.trace.detail|Detaljer') as $token) {
	print '<th>' . shopify_admin_t($token) . '</th>';
}
print "</tr>\n";
foreach ($trace['entries'] as $entry) {
	print '<tr><td>' . shopify_admin_h(date('d-m-Y H:i:s', (int)strtotime((string)$entry['at']))) . '</td><td>' . shopify_admin_h($entry['source']) . '</td>';
	print '<td>' . shopify_admin_h($entry['what']) . '</td><td>' . shopify_admin_h($entry['detail']);
	if ($entry['body'] !== '') {
		print '<details><summary>' . shopify_admin_t('shopify.admin.trace.body|Indhold') . '</summary><pre style="white-space:pre-wrap;max-width:900px">'
			. shopify_admin_h(mb_substr($entry['body'], 0, 4000)) . '</pre></details>';
	}
	print "</td></tr>\n";
}
print "</table>\n";
