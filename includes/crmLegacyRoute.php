<?php
// --- includes/crmLegacyRoute.php --- ver 5.1.1 --- 2026.12.17 ---
// Copyright (c) 2026 Danosoft ApS
// 20261110 CDX/ASR Keep old CRM bookmarks usable without maintaining unprotected legacy mutation handlers.
// 20261217 CL/MMR SST-1151 The redirect is left out of the navigation history, and so are earlier CRM visits.
//                 The topbar's came-from chip on the CRM then leads back to the page the user came from (Historik on the customer card: the card).

/** @var string $crmLegacyTab Fixed target tab supplied by the legacy entry script. */
@session_start();
$s_id = session_id();
ob_start();
$header = 'nix';
$css = '';
$title = 'CRM';
$modulnr = 0;
$permission_key = 'crm.access';
$crmLegacyWrites = !in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', array('GET', 'HEAD'), true)
    || ($_GET['handling'] ?? '') === 'slet' || ($_GET['action'] ?? '') === 'toggle';
$permission_level = $crmLegacyWrites ? 'write' : 'read';
include __DIR__ . '/connect.php';
// SST-1151: online.php records every page in the navigation history, this redirect too, and crm.php then offered it
// as the page the user came from: the chip led here and straight back to the CRM. Keep the history as it was before
// this request, without earlier CRM visits: opening the CRM from here is a new visit after the page the user is on,
// not a return that cuts the history back to the old visit (which hid the chip). A popup=1 window is not recorded at all.
include_once __DIR__ . '/stdFunc/navStack.php';
$crmLegacyNav = _nav_read();
include __DIR__ . '/online.php';
if (!$crmLegacyWrites && empty($_GET['popup'])) {
    $crmLegacyNav = array_values(array_filter($crmLegacyNav, static function ($url) {
        return substr(_nav_page((string) $url), -strlen('/debitor/crm.php')) !== '/debitor/crm.php';
    }));
    _nav_write($crmLegacyNav);
}
include_once __DIR__ . '/std_func.php';
require_permission('crm.access', $permission_level);

$params = array('tab' => in_array($crmLegacyTab ?? '', array('follow', 'cal', 'cust', 'act'), true) ? $crmLegacyTab : 'follow');
$customer = (int) ($_GET['konto_id'] ?? $_GET['id'] ?? 0);
if ($customer > 0 && ($crmLegacyTab ?? '') === 'cust') {
    $params['drawer'] = $customer;
}
foreach (array('inframe', 'popup') as $flag) {
    if (!empty($_GET[$flag])) {
        $params[$flag] = '1';
    }
}
$url = '../debitor/crm.php?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Cache-Control: no-store');
if ($crmLegacyWrites) {
    http_response_code(405);
    header('Allow: GET, HEAD');
    header('Content-Type: text/html; charset=utf-8');
    $message = findtekst('crm.legacy.use_current|Denne gamle CRM-handling er udgået. Åbn CRM for at fortsætte.', (int) ($sprog_id ?? 1));
    echo '<p>' . htmlspecialchars((string) $message, ENT_QUOTES, 'UTF-8') . '</p><p><a href="'
        . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">CRM</a></p>';
    exit;
}
header('Location: ' . $url, true, 302);
exit;
