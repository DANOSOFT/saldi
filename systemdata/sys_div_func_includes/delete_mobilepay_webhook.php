<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- systemdata/sys_div_func_includes/delete_mobilepay_webhook.php --- ver 5.1.1 --- 2026-12-16 ---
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
// Copyright (c) 2024-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20240209 PHR Added indbetaling
// 20240227 PHR Added $printfile and call to saldiprint.php
// 20260916 SS Declared $permission_key (roles & permissions, phase 3)
//
#print '<head>';
#print '<link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400&display=swap" rel="stylesheet">';
#print '</head>';
// 20261113 CDX/NTR Align the file header with the release version and history conventions.
// 20261216 CL/MMR SST-1060 Deletes only this account's own webhook, not the first one in the agreement's list, which can be another account's (mobilepay_webhook_delete_own()).
//                 Ownership comes from the configured webhook_base_url, as in the login reconciliation, never from the request's host.
//                 Without that setting, with an empty list, no match or a failed call nothing is deleted and the page says why; the result is shown after every call is done.
/**
 * Injected by ../../includes/connect.php (and includes/version.php through it), included below:
 * @var string $db_encode
 * @var string $version
 */
/**
 * Injected by ../../includes/online.php, included below:
 * @var string $db
 * @var int $sprog_id
 */
@session_start();
$s_id = session_id();

include(__DIR__ . "/../../includes/connect.php");
$permission_key = 'system.indstillinger';
include(__DIR__ . "/../../includes/online.php");
include(__DIR__ . "/../../includes/std_func.php");
// 20261018 Sawaneh Review 2 (PR #803): deletes the webhooks at Vipps - integrations write, by POST with the session's token.
if (function_exists('require_permission')) {
	require_permission('settings.integrations', 'write');
}
perm_require_post_csrf(false);
include(__DIR__ . "/../../includes/stdFunc/dkDecimal.php");
include(__DIR__ . "/../../includes/stdFunc/usDecimal.php");
include_once(__DIR__ . "/../../includes/stdFunc/mobilepayWebhookSync.php");

$css = "../../../css/flatpay.css";

$q=db_select("select var_value from settings where var_name = 'client_id' AND var_grp = 'mobilepay'",__FILE__ . " linje " . __LINE__);
$client_id = db_fetch_array($q)[0];
$q=db_select("select var_value from settings where var_name = 'client_secret' AND var_grp = 'mobilepay'",__FILE__ . " linje " . __LINE__);
$client_secret = db_fetch_array($q)[0];
$q=db_select("select var_value from settings where var_name = 'subscriptionKey' AND var_grp = 'mobilepay'",__FILE__ . " linje " . __LINE__);
$subscription = db_fetch_array($q)[0];
$q=db_select("select var_value from settings where var_name = 'MSN' AND var_grp = 'mobilepay'",__FILE__ . " linje " . __LINE__);
$MSN = db_fetch_array($q)[0];


$q = db_select("select var_value from settings where var_name = 'webhook_base_url' AND var_grp = 'mobilepay'",__FILE__ . " linje " . __LINE__);
$webhookBaseUrl = (string)(db_fetch_array($q)['var_value'] ?? '');

$result = mobilepay_webhook_delete_own(array(
	'baseUrl'         => $webhookBaseUrl,
	'db'              => $db,
	'clientId'        => $client_id,
	'clientSecret'    => $client_secret,
	'subscriptionKey' => $subscription,
	'msn'             => $MSN,
	'systemHeaders'   => array(
		'Vipps-System-Name: Saldi',
		"Vipps-System-Version: $version",
		"Vipps-System-Plugin-Name: Saldi $db",
		"Vipps-System-Plugin-Version: $version",
	),
));

# Every call is done; only the result is shown from here
$messages = array();
if ($result['status'] === 'not_configured') {
	$messages[] = findtekst('settings.mobilepay_webhook.not_configured|Der er ikke angivet en webadresse til MobilePay-webhooken for dette regnskab (indstillingen webhook_base_url), så det kan ikke afgøres, hvilken webhook der er regnskabets egen. Der er ikke slettet noget.', $sprog_id);
} elseif ($result['status'] === 'not_reached') {
	$messages[] = sprintf(findtekst('settings.mobilepay_webhook.not_reached|MobilePay kunne ikke nås, eller listen over webhooks kunne ikke hentes (svar %s). Der er ikke slettet noget.', $sprog_id), $result['httpCode']);
} elseif ($result['status'] === 'none') {
	$messages[] = sprintf(findtekst('settings.mobilepay_webhook.none|Der er ingen MobilePay-webhook for dette regnskab på %s. Der er ikke slettet noget.', $sprog_id), $result['host']);
} else {
	foreach ($result['deleted'] as $deleted) {
		$messages[] = $deleted['ok']
			? sprintf(findtekst('settings.mobilepay_webhook.deleted|MobilePay-webhooken %s er slettet.', $sprog_id), $deleted['url'])
			: sprintf(findtekst('settings.mobilepay_webhook.delete_failed|MobilePay-webhooken %s kunne ikke slettes (svar %s).', $sprog_id), $deleted['url'], $deleted['httpCode']);
	}
}
$pageCharset = ($db_encode == 'UTF8') ? 'UTF-8' : 'ISO-8859-1'; # as includes/online.php declares it
foreach ($messages as $message) {
	print '<p>' . htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, $pageCharset) . "</p>\n";
}
?>
