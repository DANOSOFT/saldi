<?php
// --- includes/crmLegacyRoute.php --- ver 5.1.1 --- 2026.12.17 ---
// Copyright (c) 2026 Danosoft ApS
// 20261110 CDX/ASR Keep old CRM bookmarks usable without maintaining unprotected legacy mutation handlers.
// 20261217 CL/MMR SST-1151 The redirect is left out of the navigation history, and so are earlier CRM visits.
//                 The topbar's came-from chip on the CRM then leads back to the page the user came from (Historik on the customer card: the card).
//                 Only an ordinary page visit changes the history: pop-up windows (popup=1, or the card's window.open with returside luk.php) and background requests leave it as before.

/** @var string $crmLegacyTab Fixed target tab supplied by the legacy entry script. */

if (!function_exists('crm_legacy_keep_history')) {
    /**
     * SST-1151: online.php records every page in the navigation history, this redirect too, and crm.php then offered
     * it as the page the user came from: the chip led here and straight back to the CRM. This puts the history back as
     * it was before the request, without earlier CRM visits: opening the CRM from here is a new visit after the page
     * the user is on, not a return that cuts the history back to the old visit (which hid the chip).
     * Only for an ordinary page visit that online.php recorded (_nav_should_record(): a GET in the page or frame, not a
     * fetch/XHR). A pop-up window keeps today's history: popup=1, or the customer card's window.open with
     * returside=../includes/luk.php when the user has pop-ups.
     *
     * @param list<string> $before      the history read before online.php recorded this request (_nav_read())
     * @param string       $requestUri  this request's URI
     * @param bool         $popupWindow true when the request is a pop-up window
     */
    function crm_legacy_keep_history(array $before, string $requestUri, bool $popupWindow): void
    {
        if ($popupWindow || !_nav_should_record($requestUri)) {
            return;
        }
        $kept = array();
        foreach ($before as $url) {
            if (substr(_nav_page((string) $url), -strlen('/debitor/crm.php')) !== '/debitor/crm.php') {
                $kept[] = (string) $url;
            }
        }
        _nav_write($kept);
    }
}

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
$crmLegacyReturn = $_GET['returside'] ?? '';
$crmLegacyPopup = !empty($_GET['popup']) || (is_string($crmLegacyReturn) && strpos($crmLegacyReturn, 'luk.php') !== false);
include __DIR__ . '/connect.php';
include_once __DIR__ . '/stdFunc/navStack.php';
$crmLegacyNav = _nav_read(); // SST-1151: the history before online.php records this redirect
include __DIR__ . '/online.php';
if (!$crmLegacyWrites) {
    crm_legacy_keep_history($crmLegacyNav, (string) ($_SERVER['REQUEST_URI'] ?? ''), $crmLegacyPopup);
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
