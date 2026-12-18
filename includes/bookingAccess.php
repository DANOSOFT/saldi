<?php
// includes/bookingAccess.php
//
// 20261218 CDX/ASR Enforce the administrator's booking opt-in before booking pages and endpoints run.

require_once __DIR__ . '/license_func.php';

/**
 * Read the booking licence for a public request's tenant while connected to the master database.
 * Include this file after connect.php, before switching to a tenant, so the licence cache comes from the master too.
 *
 * @param mixed $database Tenant database name, not a row ID guessed from its suffix.
 * @return bool Whether that registered tenant explicitly has booking enabled.
 */
function booking_enabled_for_database($database)
{
    if (!is_string($database) || $database === '') {
        return false;
    }
    $result = db_select("SELECT id FROM regnskab WHERE db = '" . db_escape_string($database) . "'", __FILE__ . ' line ' . __LINE__);
    $account = $result ? db_fetch_array($result) : false;
    return $account && is_feature_licensed('booking', $account['id']);
}

/**
 * Stop a disabled booking request before it reads or changes booking data.
 *
 * @param bool $enabled Result of the account's booking licence check.
 * @param bool $json Whether the caller is an API rather than an HTML page.
 * @return void
 */
function require_booking_access($enabled, $json = false)
{
    if ($enabled) {
        return;
    }
    http_response_code(403);
    if ($json) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['success' => false, 'error' => 'Booking is not enabled', 'msg' => 'Booking er ikke aktiveret for dette regnskab.']);
    } else {
        show_upgrade_message('Booking');
    }
    exit;
}
