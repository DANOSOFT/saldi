<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/publicBookingKey.php --- ver 5.1.1 --- 2026-11-30 ---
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
// but WITHOUT ANY KIND OF CLAIM OR WARRANTY.
// See GNU General Public License for more details.
// http://www.saldi.dk/dok/GNU_GPL_v2.html
//
// Copyright (c) 2026-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20261130 CL/MMR SST-1045: New. A key per booking for the login-free booking pages (remoteBooking/, mysale/).
//                 createBooking hands it to the browser that made the booking; changing, reading, paying and mailing a booking need it.
//                 Mit Salg customer data is only answered for the customer logged in to that account.
// 20261130 CL/MMR SST-1045 Codex round 1: the oldest valid secret is used, so an empty or broken row no longer blocks the keys.
//                 std_func.php (ifset()) is loaded here.
// 20261130 CL/MMR SST-1045 Codex round 2: the secret is created under a lock per account, so two first bookings can never use two secrets.
// 20261130 CL/MMR SST-1045 Codex round 3: MySQL only writes when GET_LOCK() returned 1; the lock name holds the account database.
// 20261130 CL/MMR SST-1045 Codex round 4: createBooking is refused with 503 before anything is stored when no secret is available.
//                 The checks are in public_booking_guard_problem(), so they can be tested without exit.
//

include_once(__DIR__ . '/std_func.php');

if (!function_exists('public_booking_key_secret')) {
/**
 * The account's secret for booking keys, created on first use. It is stored in the account's own settings table
 * (var_grp 'rental', var_name 'publicBookingKeySecret') and is never sent to a browser.
 * The oldest valid row (64 hex characters) is used; empty or broken rows are skipped.
 * Creating it runs under a lock per account database: a request that waited for the lock reads the secret the first
 * one stored and does not store its own.
 * - PostgreSQL: pg_advisory_lock (advisory locks are per database); inside an open transaction pg_advisory_xact_lock,
 *   held until the commit makes the new row visible to the others.
 * - MySQL: GET_LOCK() on a name with the account database. Nothing is written unless it returned 1; then no secret
 *   and no keys are issued in this request. Inside an open transaction the lock is kept until the connection closes.
 *
 * @return string 64 hex characters, or '' when no secret could be stored.
 */
function public_booking_key_secret() {
	global $db_type;
	static $secret = null;
	if ($secret !== null) return $secret;
	$value = public_booking_key_stored_secret();
	if ($value === '') {
		$mysql = ($db_type == 'mysql' || $db_type == 'mysqli');
		$inTransaction = !empty($GLOBALS['db_transaktion_depth']);
		if ($mysql) {
			$lockName = "CONCAT('saldi:publicBookingKeySecret:', MD5(DATABASE()))";
			$r = db_fetch_array(db_select("SELECT GET_LOCK($lockName, 30) AS locked", __FILE__ . " linje " . __LINE__));
			if (!$r || (string)$r['locked'] !== '1') {
				// timeout (0) or error (NULL): no lock, so nothing is written; the caller gets no key
				return '';
			}
		} else {
			$lock = $inTransaction ? 'pg_advisory_xact_lock' : 'pg_advisory_lock';
			db_select("SELECT $lock(hashtext('saldi:publicBookingKeySecret'))", __FILE__ . " linje " . __LINE__);
		}
		// another request may have stored it while this one waited for the lock
		$value = public_booking_key_stored_secret();
		if ($value === '') {
			$new = bin2hex(random_bytes(32));
			$qtxt = "SELECT id FROM settings WHERE var_grp = 'rental' AND var_name = 'publicBookingKeySecret' ORDER BY id LIMIT 1";
			$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
			if ($r) {
				// only empty or broken rows exist (none is valid): repair the oldest, a new row could collide with the unique index on settings
				db_modify("UPDATE settings SET var_value = '$new' WHERE id = " . (int)$r['id'], __FILE__ . " linje " . __LINE__);
			} else {
				$qtxt = "INSERT INTO settings (var_name, var_grp, var_value, var_description, user_id) VALUES ";
				$qtxt.= "('publicBookingKeySecret', 'rental', '$new', 'Secret for the per-booking keys of the public booking (SST-1045). Do not share.', 0)";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			}
			$value = public_booking_key_stored_secret();
		}
		if ($mysql) {
			if (!$inTransaction) db_select("SELECT RELEASE_LOCK($lockName)", __FILE__ . " linje " . __LINE__);
		} elseif (!$inTransaction) {
			db_select("SELECT pg_advisory_unlock(hashtext('saldi:publicBookingKeySecret'))", __FILE__ . " linje " . __LINE__);
		}
	}
	$secret = $value;
	return $secret;
}
}

if (!function_exists('public_booking_key_stored_secret')) {
/**
 * The oldest valid stored secret (64 lowercase hex characters), skipping empty or broken rows.
 *
 * @return string The secret, or '' when no valid row exists.
 */
function public_booking_key_stored_secret() {
	$qtxt = "SELECT var_value FROM settings WHERE var_grp = 'rental' AND var_name = 'publicBookingKeySecret' ORDER BY id";
	$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		$value = (string)$r['var_value'];
		if (preg_match('/^[0-9a-f]{64}$/', $value)) return $value;
	}
	return '';
}
}

if (!function_exists('public_booking_key')) {
/**
 * The key of one booking: an HMAC of the booking id and its customer with the account's secret.
 *
 * @param int $bookingId rentalperiod.id
 * @return string 64 hex characters, or '' when the booking does not exist or no secret could be stored.
 */
function public_booking_key($bookingId) {
	$bookingId = (int)$bookingId;
	if ($bookingId <= 0) return '';
	$r = db_fetch_array(db_select("SELECT cust_id FROM rentalperiod WHERE id = $bookingId", __FILE__ . " linje " . __LINE__));
	if (!$r) return '';
	$secret = public_booking_key_secret();
	if ($secret === '') return '';
	return hash_hmac('sha256', 'booking|' . $bookingId . '|' . (int)$r['cust_id'], $secret);
}
}

if (!function_exists('public_booking_key_valid')) {
/**
 * Whether $key is the key of the booking (constant-time comparison).
 *
 * @param int   $bookingId rentalperiod.id
 * @param mixed $key       The key the browser sent.
 * @return bool
 */
function public_booking_key_valid($bookingId, $key) {
	if (!is_string($key) || !preg_match('/^[0-9a-f]{64}$/', $key)) return false;
	$expected = public_booking_key($bookingId);
	return $expected !== '' && hash_equals($expected, $key);
}
}

if (!function_exists('public_booking_deny')) {
/**
 * Stops the request with 403 before any data is read or changed.
 *
 * @return void
 */
function public_booking_deny() {
	public_booking_stop(array(403, 'Forbidden'));
}
}

if (!function_exists('public_booking_stop')) {
/**
 * Stops the request with a JSON error.
 *
 * @param array{0: int, 1: string} $problem HTTP status and error text.
 * @return void
 */
function public_booking_stop($problem) {
	http_response_code($problem[0]);
	if ($problem[0] == 503) header('Retry-After: 5');
	header('Content-Type: application/json');
	echo json_encode(array('error' => $problem[1]));
	exit;
}
}

if (!function_exists('public_booking_require_key')) {
/**
 * Stops the request with 403 unless $key is the key of the booking.
 *
 * @param int   $bookingId rentalperiod.id
 * @param mixed $key       The key the browser sent.
 * @return void
 */
function public_booking_require_key($bookingId, $key) {
	if (!public_booking_key_valid($bookingId, $key)) public_booking_deny();
}
}

if (!function_exists('public_booking_guard')) {
/**
 * Access check for remoteBooking/api.php and mysale/api.php, run before the actions: stops the request with the
 * problem public_booking_guard_problem() finds, before anything is read or stored.
 *
 * @param string $db The validated account database (public_tenant_db()).
 * @return void
 */
function public_booking_guard($db) {
	$problem = public_booking_guard_problem($db, $_GET, file_get_contents('php://input'));
	if ($problem !== null) public_booking_stop($problem);
}
}

if (!function_exists('public_booking_guard_problem')) {
/**
 * What public_booking_guard() refuses:
 * - createBooking: 503 when no secret for the keys is available (nothing is stored, the page may try again).
 * - updateBooking (JSON body {"id", "key"}) and getOrder (?getOrder=<id>&key=<key>): 403 without the booking's key.
 * - getUser and getAllBookingsByUser (mysale): 403 without a Mit Salg login to the same account and customer.
 * Other actions are not affected.
 *
 * @param string $db    The validated account database (public_tenant_db()).
 * @param array  $get   The query parameters ($_GET).
 * @param string $body  The raw request body.
 * @return array{0: int, 1: string}|null HTTP status and error text, or null when the request may go on.
 */
function public_booking_guard_problem($db, $get, $body) {
	if (isset($get['createBooking']) && public_booking_key_secret() === '') {
		return array(503, 'Booking is not available right now, try again');
	}
	if (isset($get['updateBooking'])) {
		$data = json_decode((string)$body, true);
		if (!is_array($data)) $data = array();
		if (!public_booking_key_valid((int)ifset($data, 'id', 0), ifset($data, 'key', ''))) return array(403, 'Forbidden');
	}
	if (isset($get['getOrder']) && !public_booking_key_valid((int)$get['getOrder'], ifset($get, 'key', ''))) {
		return array(403, 'Forbidden');
	}
	foreach (array('getUser', 'getAllBookingsByUser') as $action) {
		if (isset($get[$action]) && !public_booking_mysale_customer((int)$get[$action], $db)) return array(403, 'Forbidden');
	}
	return null;
}
}

if (!function_exists('public_booking_mysale_customer')) {
/**
 * Whether this request comes from the Mit Salg customer $customerId, logged in to account $db
 * (session values set by mysale/mysale.php).
 *
 * @param int    $customerId adresser.id
 * @param string $db         The account database.
 * @return bool
 */
function public_booking_mysale_customer($customerId, $db) {
	if ($customerId <= 0 || !isset($_COOKIE[session_name()])) return false;
	if (session_status() !== PHP_SESSION_ACTIVE) session_start(array('read_and_close' => true));
	return session_id() !== ''
		&& ifset($_SESSION, 'mySalePw') === session_id()
		&& (int)ifset($_SESSION, 'mySaleAcId', 0) === $customerId
		&& (string)ifset($_SESSION, 'mySaleDb', '') === (string)$db;
}
}
