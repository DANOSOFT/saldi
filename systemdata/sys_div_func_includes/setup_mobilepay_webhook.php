<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- systemdata/sys_div_func_includes/setup_mobilepay_webhook.php --- ver 5.1.1 --- 2026-12-18 ---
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
// 20261001 SS The old webhook secret is removed before the new one is stored (one row per setting).
// 20261002 SS Started from Indstillinger » Integrationer » MobilePay (phase 4b): needs settings.integrations write, prints nothing, goes back to the drawer with webhook=ok or webhook=fail (the reason in the session).
//             The commented-out list/delete experiments and the stray blank line before <?php are gone.
// 20261113 CDX/NTR Align the file header with the release version and history conventions.
// 20261217 CDX/NTR SST-1060 Register the configured MobilePay callback URL and reject missing or invalid configuration before contacting Vipps.
// 20261218 CDX/NTR SST-1060 Let installation operators configure the actual public path of the webhook receiver.
/** @var string $db Current account database, set by ../../includes/online.php. */
@session_start();
$s_id = session_id();

include ("../../includes/connect.php");
$permission_key = 'system.indstillinger';
include ("../../includes/online.php");
include ("../../includes/std_func.php");
include_once(__DIR__ . "/../settingsRegistry.php");
include_once(__DIR__ . "/../../includes/settings/components.php");
include_once(__DIR__ . "/../../includes/settings/integrations.php");
include_once(__DIR__ . '/../../includes/stdFunc/mobilepayWebhookSync.php');

if (function_exists('require_permission')) {
	require_permission('settings.integrations', 'write');
}
$back = "../settingsSection.php?s=integrations.connections&item=mobilepay";
// 20261018 Sawaneh Review 2 (PR #803): registers a webhook at Vipps - only from the settings action, which leaves a one-time code.
$nonce = isset($_SESSION['mobilepay_webhook_nonce']) ? (string) $_SESSION['mobilepay_webhook_nonce'] : '';
unset($_SESSION['mobilepay_webhook_nonce']);
if ($nonce === '' || !isset($_GET['n']) || !hash_equals($nonce, (string) $_GET['n'])) {
	if (function_exists('audit_log')) audit_log('csrf', 'setup_mobilepay_webhook.php');
	header("Location: $back");
	exit;
}

function mobilepay_webhook_fail(string $reason, string $back): void
{
	$_SESSION['settings_error'] = $reason;
	header("Location: $back&webhook=fail");
	exit;
}

$cfg = settings_mobilepay_config();
if ($cfg['client_id'] === '') {
	mobilepay_webhook_fail('client_id', $back);
}
$urls = mobilepay_webhook_configured_urls();
$callbackUrl = mobilepay_webhook_expected_url($urls['baseUrl'], $db, $urls['installationUrl']);
if ($callbackUrl === null) {
	mobilepay_webhook_fail(st_txt('settings.mobilepay_webhook.setup_needs_installation_url|Bed installationsadministratoren om at konfigurere en gyldig HTTPS-adresse til MobilePay-webhooken (webhook_installation_url eller webhook_base_url).'), $back);
}
$accessToken = settings_mobilepay_token($cfg);
if ($accessToken === '') {
	mobilepay_webhook_fail('accesstoken', $back);
}

$data = json_encode(array(
    'url' => $callbackUrl,
    'events' => ['epayments.payment.authorized.v1', 'user.checked-in.v1', 'epayments.payment.cancelled.v1', 'epayments.payment.aborted.v1', 'epayments.payment.expired.v1', 'epayments.payment.terminated.v1']
));
$res = settings_curl('https://api.vipps.no/webhooks/v1/webhooks', settings_mobilepay_headers($cfg, $accessToken), $data);
$webhook = json_decode($res['body'], true);
if ($res['status'] !== 201 || !is_array($webhook) || empty($webhook['secret'])) {
	mobilepay_webhook_fail('webhook: HTTP ' . $res['status'] . ($res['error'] !== '' ? ' ' . $res['error'] : ''), $back);
}
// A new webhook replaces the old secret (one row per setting).
db_modify("delete from settings where var_name = 'webhook_secret' and var_grp = 'mobilepay'", __FILE__ . " linje " . __LINE__);
$qtxt = "insert into settings (var_name, var_grp, var_value, var_description) values ('webhook_secret', 'mobilepay', '" . db_escape_string($webhook['secret']) . "', 'The secret for the mobilepay webhook')";
db_modify($qtxt, __FILE__ . " linje " . __LINE__);
if (function_exists('audit_log')) {
	audit_log('setting.action', 'integrations.mobilepay.connect_webhook');
}
header("Location: $back&webhook=ok");
exit;
