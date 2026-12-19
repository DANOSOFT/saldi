<?php
// --- includes/structure/rentalPaymentCheckedSchema.php --- ver 5.1.1 --- 2026-12-18 ---
// LICENSE: GNU GPL v2 or later. Copyright (c) 2026 Danosoft ApS
// ----------------------------------------------------------------------
// History:
// 20261218 CL/SS SST-946 Created: rentalperiod.payment_checked, when the expiry cleanup last asked Vibrant about a hold.

require_once __DIR__ . '/../database/ensureTable.php';

/**
 * rentalperiod.payment_checked (Unix time): when booking_cleanup_expired_holds() last asked Vibrant about the hold's
 * payment, so the next call asks about the holds asked least recently first. Only for an account that has rentalperiod;
 * no change on a repeat. Called from includes/betweenUpdates.php.
 *
 * @return bool true when the column was added or changed
 */
function rental_payment_checked_schema() {
	if (!db_table_exists('rentalperiod')) {
		return false;
	}
	return db_ensure_table('rentalperiod', array(new DB_ENSURE(DB_ENSURE::BIGINT, array('payment_checked'))));
}
