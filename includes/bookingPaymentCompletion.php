<?php
// 20261219 CDX/ASR Keep already-issued, session-owned booking payments completable after the booking licence ends.

require_once __DIR__ . '/stdFunc/rentalBookingCustomer.php';
require_once __DIR__ . '/../mysale/shopLookup.php';
require_once __DIR__ . '/vibrantPayment.php';

/**
 * Booking IDs the current session may finish at this tenant and through this entry flow.
 * This check runs before connecting to a disabled tenant. A null ID is used by payment polling,
 * whose existing client sends the provider intent rather than the booking ID.
 *
 * @param string $db Validated tenant database.
 * @param bool $mySale Whether this is the signed-in customer portal.
 * @param mixed $bookingId A requested booking ID, or null to inspect the session's latest bookings.
 * @return list<int> No IDs for a foreign/missing session or a signed-out Mit salg customer.
 */
function booking_completion_session_ids($db, $mySale, $bookingId = null) {
    if (session_status() === PHP_SESSION_NONE && isset($_COOKIE[session_name()])) {
        session_start();
    }
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return array();
    }
    if ($mySale && !mySaleSignedInAs($_SESSION, session_id(), $_SESSION['mySaleAcId'] ?? 0, $db)) {
        return array();
    }
    $notes = $mySale ? rental_booking_mysale_notes($db) : $db;
    if ($bookingId !== null) {
        return rental_booking_noted($_SESSION, $bookingId, $notes) ? array((int)$bookingId) : array();
    }
    $ids = $_SESSION['rentalBookings'][$notes] ?? array();
    if (!is_array($ids)) {
        return array();
    }
    return array_values(array_filter(array_map('intval', array_slice($ids, -20)), function ($id) {
        return $id > 0;
    }));
}

/**
 * Whether an owned booking already carries the payment link issued while booking was enabled.
 * Only IDs returned by booking_completion_session_ids() are passed here, after connecting to that tenant.
 * The ordinary update handler still verifies the stored intent with Vibrant before approving or deleting it.
 * Confirmation mail additionally requires a completed booking and its posted invoice.
 *
 * @param string $db Validated tenant database.
 * @param list<int> $ids Session-owned booking IDs.
 * @param bool $mySale Whether the booking must also belong to the signed-in customer.
 * @param mixed $paymentId Exact provider intent for polling, or null for approval/confirmation.
 * @param bool $confirmation Whether this authorizes a confirmation after invoicing.
 * @return bool
 */
function booking_completion_bound($db, array $ids, $mySale, $paymentId = null, $confirmation = false) {
    if (!$ids || !rental_payment_ready($db)) {
        return false;
    }
    $query = "SELECT id FROM rentalperiod WHERE id IN (" . implode(',', array_map('intval', $ids)) . ")"
        . " AND COALESCE(payment_id, '') <> '' AND COALESCE(payment_url, '') <> '' AND order_id > 0";
    if ($mySale) {
        $query .= " AND cust_id = " . (int)($_SESSION['mySaleAcId'] ?? 0);
    }
    if ($paymentId !== null) {
        if (!is_string($paymentId) || $paymentId === '' || strlen($paymentId) > 100) {
            return false;
        }
        $query .= " AND payment_id = '" . db_escape_string($paymentId) . "'";
    }
    if ($confirmation) {
        $query .= " AND expiry_time IS NULL AND EXISTS (SELECT 1 FROM ordrer WHERE ordrer.id = rentalperiod.order_id"
            . " AND ordrer.status >= 3 AND TRIM(COALESCE(ordrer.fakturanr, '')) NOT IN ('', '0'))";
    }
    return (bool)db_fetch_array(db_select($query, __FILE__ . ' ' . __LINE__));
}
