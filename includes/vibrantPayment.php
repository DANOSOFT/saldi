<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/vibrantPayment.php --- ver 5.1.1 --- 2026-12-17 ---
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
// 20261029 CL/MMR SST-841: New. Server-side Vibrant payment check for the login-free booking pages.
//                 updateBooking is a named handler with a pure decision function; approve and delete are atomic.
//                 A failed invoice keeps the booking approved and is retried once per call, under a lock.
//                 Cancelling deletes only on the payment binding it checked; links bind only to open bookings.
//                 No schema change at request time: betweenUpdates.php and opretfunc.php add the columns.
// 20261103 CL/MMR SST-841 CodeRabbit (PR #969): an error thrown while invoicing is a failed attempt (invoice_failed).
//                 The advisory lock is released in a finally block, also when invoicing threw.
// 20261103 CL/MMR SST-841 Review (PR #969): approving claims the row with UPDATE ... RETURNING, so a booking the expiry cleanup deleted is not invoiced.
//                 An approved booking with a bound payment is invoiced (once) without asking Vibrant again.
//                 Vibrant is only asked while the booking is pending, and rental_payment_ready() counts distinct columns.
// 20261104 CL/MMR SST-841 CodeRabbit (PR #969): a failed advisory lock query is a failed invoice attempt, so two approvals never invoice unlocked.
//                 Deleting a rejected booking and its order is one transaction; a failed order delete rolls the booking back and answers pending.
//                 Both statements run through booking_query_quiet(), which logs a failure instead of printing db_select()'s alert into the JSON answer.
// 20261110 CL/MMR SST-841 CodeRabbit (PR #969): rental_payment_ready() only counts the columns of rentalperiod in the active schema (current_schema()).
// 20261111 CL/MMR SST-841 Codex final re-test (PR #969): the booking DELETE also runs through booking_query_quiet(); a failure rolls back and answers pending.
// 20261111 CL/MMR SST-841 Codex round 19 (PR #969): a list or object as id or status counts as missing, so no PHP warning breaks the JSON answer.
// 20261118 CL/MMR SST-841 Codex round 22: update_booking_payment() reads the request id and status once through ifset() (std_func.php).
// 20261130 CL/MMR SST-841 Codex round 26: a failed invoice attempt that leaves its own transaction open or failed is rolled back.
//                 The advisory unlock runs through booking_query_quiet(), so the lock is released and nothing is printed before the JSON answer.
// 20261130 CL/MMR SST-841 Codex round 27: the transaction depth is read as a function global, not through an inline isset() lookup.
// 20261202 CL/MMR SST-841 Review (PR #969): the transaction depth is restored after every failed invoice attempt, also when the attempt committed part of its work itself.
// 20261202 CL/MMR SST-841 Review (PR #969): vibrant_create_payment_link() asks Vibrant for the booking's link for both booking pages and fails closed.
//                 Only a 2xx answer with a payment intent id and a link, both non-empty strings, counts.
// 20261202 CL/MMR SST-841 Codex round 34: a payment intent id over 100 or a link over 500 bytes (the rentalperiod columns) gives no link.
//                 booking_bind_payment_link() binds the link through booking_query_quiet(), so a failed write answers "No payment link" in JSON.
// 20261203 CL/MMR SST-913: booking_payment_amount() is the link's amount; booking_invoice_matches_payment() checks that the invoice comes to that amount before fakturer_ordre() posts it.
// 20261203 CL/MMR SST-913 Codex round 10: the link's amount is stored with the binding (rentalperiod.payment_amount), and invoicing compares with it, not with the order header.
//                 rental_payment_ready() also needs payment_amount.
// 20261203 CL/MMR SST-913 Codex round 11: an order no longer in DKK (the booking's and the link's currency) is not invoiced automatically.
// 20261203 CL/MMR SST-913 Codex round 12: booking_currency_error() is that currency rule, also for the payment link: no link for an order that is no longer in DKK.
// 20261203 CL/MMR SST-913: booking_needs_rounding_posting() and booking_rounding_account_ready() keep a link from an order that could be paid but not invoiced.
// 20261203 CL/MMR SST-913: booking_fiscal_year(), booking_needs_rounding_posting(), booking_rounding_account_ready() and booking_invoice_matches_payment() read their rows through ifset().
// 20261203 CL/MMR SST-913: rental_payment_ready() reads its column count through ifset().
// 20261203 CL/MMR SST-913 Codex round 18: booking_needs_rounding_posting() reads each account's VAT total through ifset().
// 20261203 CL/MMR SST-913: booking_fiscal_year() names its two date conditions ($started, $notEnded) instead of a condition over two lines (same result).
// 20261203 CL/MMR SST-913 Codex round 20: booking_invoice_once() writes whatever invoicing prints to the server log, so the booking pages' JSON answer stays valid.
// 20261203 CL/MMR SST-913 Codex round 20: booking_needs_rounding_posting() groups the lines as bogfor_nu() posts them: posnr >= 0 with an account, then posnr < 0; per project of the item lines; per account.
// 20261203 CL/MMR SST-913 Codex round 21: booking_posting_check() replaces booking_needs_rounding_posting(): a line without a position is posted in neither group, and an order whose posting would stop (0.05 or more) is "unbalanced".
// 20261203 CL/MMR SST-913 Codex round 22: booking_invoice_preview() runs the real momsupdat() in a rolled-back transaction, so the link is checked against the amount the invoice would come to and that header's posting.
// 20261203 CL/MMR SST-913 Codex round 23: booking_invoice_preview() runs momsupdat() in webservice mode, so a failed write is answered instead of stopping the request, and the rollback always runs.
// 20261203 CL/MMR SST-913 Codex round 23: booking_invoice_preview() writes whatever the preview prints (a failed statement's warning) to the server log, not into the link page's answer.
// 20261203 CL/MMR SST-913 Codex round 24: booking_header_matches_lines() is fakturer_ordre()'s header-vs-item-lines check; booking_invoice_preview() runs it on the stored order first.
// 20261203 CL/MMR SST-913 Codex round 25: the SST-913 helpers read through booking_query_quiet() (logged, never printed); a failed read refuses ("failed", an error text, no account, no preview).
// 20261203 CL/MMR SST-913 Codex round 25: booking_invoice_preview() catches output from the header-vs-lines check too, and rolls back only a transaction it opened.
// 20261204 CL/MMR SST-913 Codex round 26: booking_invoice_preview() locks the order's row and lines quietly (FOR UPDATE) before momsupdat(), so momsupdat()'s reads cannot be blocked meanwhile.
// 20261204 CL/MMR SST-913 Codex round 27: booking_invoice_preview() locks the order first, then runs the header-vs-lines check and reads the charge and currency on that locked order.
// 20261204 CL/MMR SST-913 Codex round 28: booking_invoice_preview()'s @return is a multiline array shape with each field's description.
// 20261204 CL/MMR SST-913 Codex round 30: booking_posting_check() leaves out a line on an account whose group has another VAT account, as bogfor_nu() does.
// 20261204 CL/MMR SST-913 Codex round 30: booking_invoice_preview() also runs forkontrolPosteringsbalance() on the momsupdat() header; a difference it reports makes the order unbalanced.
// 20261204 CL/MMR SST-913 Codex round 31: an order with a quote in a project is "failed" (posting builds SQL with it); the base currency is read quietly.
// 20261204 CL/MMR SST-913 Codex round 33: booking_posting_check() reads a group's VAT account through ifset().
// 20261204 CL/MMR SST-913 Codex round 34: booking_payment_decision(), booking_invoice_once() and update_booking_payment() read their rows through ifset(); the project map is read through ifset().
// 20261204 CL/MMR SST-913 Codex round 35: vibrant_payment_state() decodes Vibrant's answer as an array and reads its status through ifset().
// 20261204 CL/MMR SST-913 Codex round 46: booking_closed_period_error(); booking_invoice_preview() answers period_error when the order date is in a closed VAT period, so no link is made for an order bogfor() would refuse.
// 20261204 CL/MMR SST-913 Codex round 47: the period query escapes the date with db_escape_string(); the preview's documentation names the period check.
// 20261210 CL/MMR SST-913 Review (CodeRabbit, PR #971): booking_header_matches_lines() applies a line's invoice percentage (procent) as momsupdat() does, also an explicit 0.
// 20261217 CL/MMR SST-913 Review (PR #971): booking_invoice_preview() waits at most 5 seconds for the order's lock (lock_timeout), and then gives no preview.
// 20261217 CL/MMR SST-913 Review (PR #971): no link for an order with a percentage surcharge (procenttillag) or on an account whose base currency is not DKK (booking_surcharge_error(), booking_base_currency_error()).
// 20261217 CL/MMR SST-913 Review (PR #971): booking_invoice_matches_payment() refuses an order with a percentage surcharge, as bogfor() adds it after the check.
//

if (!function_exists('booking_query_quiet')) {
/**
 * Runs one statement whose failure the caller handles itself, for the JSON booking APIs. db_select() answers a failed
 * query with a JavaScript alert in the page (and stops the request when the same error repeats), which breaks the JSON
 * answer; here a failure is only logged on the server and returned as false. The statements are fixed SQL with
 * integer ids, so no user text goes through it.
 *
 * @param string $qtxt  The SQL statement.
 * @return resource|\PgSql\Result|false  The result, or false when the statement failed.
 */
function booking_query_quiet($qtxt) {
	$result = @pg_query(db_query_connection(false), $qtxt);
	if ($result === false) {
		error_log("SST-841 booking query failed: " . pg_last_error(db_query_connection(false)) . " | $qtxt");
	}
	return $result;
}
}

if (!function_exists('booking_transaction_status')) {
/**
 * The transaction state of the request's PostgreSQL connection, so booking_invoice_once() can tell whether a failed
 * invoice attempt left a transaction of its own behind.
 *
 * @return int|null  A PGSQL_TRANSACTION_* value, or null when there is no PostgreSQL connection to ask.
 */
function booking_transaction_status() {
	if (!function_exists('db_query_connection') || !function_exists('pg_transaction_status')) {
		return null;
	}
	$connection = db_query_connection(false);
	if (!($connection instanceof \PgSql\Connection)) {
		return null;
	}
	return pg_transaction_status($connection);
}
}

if (!function_exists('rental_payment_ready')) {
/**
 * Whether rentalperiod in the active schema already has payment_id, payment_url and payment_amount. Read only: the columns
 * are added by includes/betweenUpdates.php at login and by includes/opretfunc.php for new accounts, never at request time.
 *
 * @param string $db  The account database, already validated by public_tenant_db().
 * @return bool  true when all three columns exist.
 */
function rental_payment_ready($db) {
	global $db_type;
	// Only the active schema: a rentalperiod table in another schema must not answer for this one (CodeRabbit on PR #969).
	// On MySQL the schema is the account database itself.
	$schema = in_array($db_type, ['mysql', 'mysqli'], true) ? "'" . db_escape_string($db) . "'" : "current_schema()";
	$qtxt = "SELECT count(DISTINCT column_name) AS n FROM information_schema.columns WHERE table_schema = $schema";
	$qtxt.= " AND table_name = 'rentalperiod' AND column_name IN ('payment_id', 'payment_url', 'payment_amount')";
	$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	return (int)ifset($r, 'n', 0) === 3;
}
}

if (!function_exists('vibrant_payment_state')) {
/**
 * Asks Vibrant (production API, the account's own key) for the state of a payment intent, so a booking is
 * approved or dropped on the server's own word and never on the browser's. Transport errors are retried twice.
 * SALDI_VIBRANT_API_BASE may point the call at a local mock in tests; it defaults to Vibrant's production API.
 *
 * @param string $apiKey     rentalpayment.apikey of the account.
 * @param string $paymentId  rentalperiod.payment_id, stored when the server created the payment link.
 * @return string|null       Vibrant's status, e.g. "succeeded" or "failed"; null when there is no key or id, or
 *                           Vibrant gave no usable answer.
 */
function vibrant_payment_state($apiKey, $paymentId) {
	if ($apiKey === '' || $paymentId === '') {
		return null;
	}
	$base = getenv('SALDI_VIBRANT_API_BASE') ?: 'https://pos.api.vibrant.app';
	for ($try = 1; $try <= 3; $try++) {
		$ch = curl_init(rtrim($base, '/') . '/pos/v1/payment_intents/' . rawurlencode($paymentId));
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
		curl_setopt($ch, CURLOPT_TIMEOUT, 15);
		curl_setopt($ch, CURLOPT_HTTPHEADER, array('Accept: application/json', 'Apikey: ' . $apiKey, 'Content-Type: application/json'));
		$body = curl_exec($ch);
		$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);
		if ($body !== false && $code >= 200 && $code < 300) {
			$answer = json_decode($body, true);
			$status = ifset($answer, 'status');
			return is_string($status) ? $status : null;
		}
		if ($body !== false && $code >= 400 && $code < 500) {
			return null;
		}
		if ($try < 3) {
			sleep(1);
		}
	}
	return null;
}
}

if (!function_exists('vibrant_create_payment_link')) {
/**
 * Asks Vibrant (the account's own key) for a payment link for a booking, for both booking pages' vibrantPaymentLink.php.
 * Only a 2xx answer with a payment intent id and a link, both non-empty strings, counts. Anything else (no answer,
 * an error status, other JSON) gives null, so the page hands out no link it cannot bind to the booking. A failed
 * request is logged on the server, never printed into the page's JSON answer.
 * SALDI_VIBRANT_API_BASE may point the call at a local mock in tests; it defaults to Vibrant's production API.
 *
 * @param string    $apiKey  rentalpayment.apikey of the account.
 * @param int|float $amount  The amount to pay, in øre.
 * @return array{id: string, url: string}|null  The payment intent id and the link, or null.
 */
function vibrant_create_payment_link($apiKey, $amount) {
	$base = getenv('SALDI_VIBRANT_API_BASE') ?: 'https://pos.api.vibrant.app';
	$ch = curl_init(rtrim($base, '/') . '/pos/v1/payment_link');
	curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
	curl_setopt($ch, CURLOPT_POST, 1);
	curl_setopt($ch, CURLOPT_TIMEOUT, 15);
	curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(array("amount" => $amount)));
	curl_setopt($ch, CURLOPT_HTTPHEADER, array('Accept: application/json', 'Apikey: ' . $apiKey, 'Content-Type: application/json'));
	$body = curl_exec($ch);
	$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
	if (curl_errno($ch)) {
		error_log("vibrant_create_payment_link: the Vibrant request failed: " . curl_error($ch));
	}
	curl_close($ch);
	if (!is_string($body) || $code < 200 || $code >= 300) {
		return null;
	}
	$answer = json_decode($body, true);
	$paymentId = ifset($answer, 'paymentIntentId');
	$url = ifset($answer, 'vibrantUrl');
	if (!is_string($paymentId) || $paymentId === '' || !is_string($url) || $url === '') {
		return null;
	}
	// rentalperiod.payment_id is varchar(100) and payment_url varchar(500) (betweenUpdates.php, opretfunc.php): a value
	// that does not fit cannot be bound, so it gives no link (never cut short). Bytes, so it always fits.
	if (strlen($paymentId) > 100 || strlen($url) > 500) {
		error_log("vibrant_create_payment_link: the answer does not fit the booking (payment intent id " . strlen($paymentId) . ", link " . strlen($url) . " bytes)");
		return null;
	}
	return array('id' => $paymentId, 'url' => $url);
}
}

if (!function_exists('booking_bind_payment_link')) {
/**
 * Binds a payment link from vibrant_create_payment_link() to a booking that is still open (expiry_time set) and has no
 * payment yet, and returns the binding the booking has afterwards: this one, or the one a concurrent call bound first.
 * Both statements run through booking_query_quiet() (PostgreSQL, like the rest of the booking payment), so a failure is
 * logged and the page still answers JSON.
 *
 * @param int                            $bookingId  rentalperiod.id.
 * @param array{id: string, url: string} $link       The payment intent id and link Vibrant made.
 * @param int|null                       $amount     The amount in øre the link charges (booking_payment_amount()), stored
 *                                                   with the binding in the same statement, so invoicing compares with it.
 * @return array{id: string, url: string}|string  The binding the booking has, "closed" when the booking was cancelled
 *                                                or closed meanwhile, or "failed" when the binding could not be written or read.
 */
function booking_bind_payment_link($bookingId, $link, $amount = null) {
	$bookingId = (int)$bookingId;
	$qtxt = "UPDATE rentalperiod SET payment_id = '" . db_escape_string((string)ifset($link, 'id', '')) . "', payment_url = '" . db_escape_string((string)ifset($link, 'url', '')) . "'";
	if ($amount !== null) {
		$qtxt.= ", payment_amount = " . (int)$amount;
	}
	$qtxt.= " WHERE id = $bookingId AND expiry_time IS NOT NULL AND (payment_id IS NULL OR payment_id = '')";
	if (!booking_query_quiet($qtxt)) {
		return 'failed';
	}
	$q = booking_query_quiet("SELECT payment_id, payment_url, expiry_time FROM rentalperiod WHERE id = $bookingId");
	if (!$q) {
		return 'failed';
	}
	$bound = db_fetch_array($q);
	if (!$bound || !ifset($bound, 'expiry_time') || (string)ifset($bound, 'payment_id', '') === '') {
		return 'closed';
	}
	return array('id' => (string)ifset($bound, 'payment_id'), 'url' => (string)ifset($bound, 'payment_url'));
}
}

if (!function_exists('booking_payment_amount')) {
/**
 * The amount a booking's payment link asks Vibrant for, in øre: the order header's sum plus its VAT. Both booking
 * pages' vibrantPaymentLink.php charge this, and invoicing compares the invoice with it (booking_invoice_matches_payment()),
 * so the two always use the same rounding.
 *
 * @param float|string $sum   ordrer.sum.
 * @param float|string $moms  ordrer.moms.
 * @return int  The amount in øre.
 */
function booking_payment_amount($sum, $moms) {
	return (int)round(((float)$sum + (float)$moms) * 100);
}
}

if (!function_exists('booking_currency_error')) {
/**
 * The payment link charges a booking order in Danish kroner (CreateOrder() writes the order in DKK, and the amount sent
 * to Vibrant is its sum + moms). An order whose currency has been changed is neither given a payment link nor invoiced
 * automatically; both booking pages' vibrantPaymentLink.php and booking_invoice_matches_payment() use this one rule.
 *
 * @param string|null $currency  ordrer.valuta.
 * @return string  '' when the order is in DKK (or has no currency set), otherwise why it is refused.
 */
function booking_currency_error($currency) {
	$currency = strtoupper(trim((string)$currency));
	if ($currency === '' || $currency === 'DKK') {
		return '';
	}
	return "the order is in $currency, the payment in DKK";
}
}

if (!function_exists('booking_surcharge_error')) {
/**
 * bogfor() (includes/ordrefunc.php) adds an order's percentage surcharge (ordrer.procenttillag) as a line and raises the
 * header after the payment check, so the invoice would come to more than the customer paid. CreateOrder() never sets one;
 * an order that has one gets no payment link and is not invoiced automatically.
 *
 * @param float|string|null $surcharge  ordrer.procenttillag.
 * @return string  '' without a surcharge, otherwise why it is refused.
 */
function booking_surcharge_error($surcharge) {
	return ((float)$surcharge != 0) ? 'the order has a percentage surcharge, which the payment does not include' : '';
}
}

if (!function_exists('booking_base_currency_error')) {
/**
 * The payment link charges Danish kroner and the preview checks the posting at rate 100 (DKK). On an account whose base
 * currency is another, posting the DKK order needs that day's exchange rate, which the preview does not check, so such an
 * account gets no payment link.
 *
 * @param string|null $baseCurrency  The account's base currency as api.php sets it (settings baseCurrency, else DKK);
 *                                   null or '': read here quietly the same way.
 * @return string|null  '' for DKK, the reason for another, null when the setting could not be read (logged).
 */
function booking_base_currency_error($baseCurrency) {
	$baseCurrency = strtoupper(trim((string)$baseCurrency));
	if ($baseCurrency === '') {
		$q = booking_query_quiet("SELECT var_value FROM settings WHERE var_name = 'baseCurrency' AND var_grp = 'globals'");
		if (!$q) {
			return null;
		}
		$setting = db_fetch_array($q);
		$baseCurrency = strtoupper(trim((string)ifset($setting, 'var_value', ''))) ?: 'DKK';
	}
	return $baseCurrency === 'DKK' ? '' : "the account's base currency is $baseCurrency, the payment in DKK";
}
}

if (!function_exists('booking_fiscal_year')) {
/**
 * The account's fiscal year for today (grupper art 'RA'), found the way both booking pages' api.php find $regnaar,
 * for the login-free vibrantPaymentLink.php, which has no session.
 *
 * @return int  grupper.kodenr of the fiscal year that holds the current month, or 0 when none does.
 */
function booking_fiscal_year() {
	$year = (int)date('Y');
	$month = (int)date('m');
	$fiscalYear = 0;
	// Quiet (logged, not printed): a failed read gives 0, and no link is handed out that needs the fiscal year
	$q = booking_query_quiet("SELECT box1, box2, box3, box4, kodenr FROM grupper WHERE art = 'RA'");
	while ($q && $r = db_fetch_array($q)) {
		$fromMonth = (int)ifset($r, 'box1');
		$fromYear = (int)ifset($r, 'box2');
		$toMonth = (int)ifset($r, 'box3');
		$toYear = (int)ifset($r, 'box4');
		$started = $year > $fromYear || ($year == $fromYear && $month >= $fromMonth);
		$notEnded = $year < $toYear || ($year == $toYear && $month <= $toMonth);
		if ($started && $notEnded) {
			$fiscalYear = (int)ifset($r, 'kodenr');
		}
	}
	return $fiscalYear;
}
}

if (!function_exists('booking_posting_check')) {
/**
 * How invoicing the booking's order will post. bogfor_nu() (includes/ordrefunc.php) posts the lines in groups (first
 * the lines with posnr >= 0 and an account, then those with posnr < 0; a line without a position is in neither; within
 * each, per project of the order's item lines, then per account), each group's net and VAT with three decimals, against
 * the header's sum + moms. A difference under 0.05 left after rounding goes to the øre-difference account (Indstillinger
 * -> Diverse -> Øredifferencer), and the invoice fails without that account; a larger difference stops the posting. This
 * works the order out with the same groups and rounding (its two checks: the three-decimal totals, then the posted øre
 * amounts), so a payment link is only handed out for an order that can be invoiced once it is paid.
 *
 * @param int $orderId  ordrer.id of the booking.
 * @return string  "ok" when it posts without a difference, "rounding" when it needs the øre-difference account,
 *                 "unbalanced" when the posting would stop (a difference of 0.05 or more), "failed" when the order could
 *                 not be read (logged by booking_query_quiet(), nothing printed).
 */
function booking_posting_check($orderId) {
	$orderId = (int)$orderId;
	$q = booking_query_quiet("SELECT sum, moms FROM ordrer WHERE id = $orderId");
	if (!$q) {
		return 'failed';
	}
	$header = db_fetch_array($q);
	if (!$header) {
		return 'failed';
	}
	// The order's lines, and its projects as bogfor_nu() finds them: those of the item lines, or '' when they have none
	$lines = array();
	$projects = array();
	$qtxt = "SELECT antal, pris, rabat, rabatart, procent, momssats, momsfri, bogf_konto, vat_account, posnr, vare_id, COALESCE(projekt, '') AS projekt";
	$qtxt.= " FROM ordrelinjer WHERE ordre_id = $orderId ORDER BY bogf_konto, vat_account";
	$q = booking_query_quiet($qtxt);
	if (!$q) {
		return 'failed';
	}
	while ($r = db_fetch_array($q)) {
		$lines[] = $r;
		if ((int)ifset($r, 'vare_id', 0) > 0) {
			$project = trim((string)ifset($r, 'projekt', ''));
			if (strpos($project, "'") !== false) {
				// bogfor_nu() and forkontrolPosteringsbalance() put the project into their SQL unescaped, so a quote ends the
				// string: such an order cannot be posted (and their db_select() would print its error page). A backslash is
				// plain text in PostgreSQL's standard strings and posts as it is.
				error_log("booking_posting_check: order $orderId has a project with a quote, which posting cannot handle");
				return 'failed';
			}
			$projects[$project] = true;
		}
	}
	if (!$projects) {
		$projects[''] = true;
	}
	// The groups bogfor_nu() posts, added up as it does: net and VAT, each to three decimals. Like bogfor_nu() (and
	// forkontrolPosteringsbalance()), an account's group takes the VAT account of its first line, and a later line on the
	// same account with another VAT account is left out of the posting.
	$net = $vat = $groupVatAccount = array();
	foreach ($lines as $r) {
		$project = (string)ifset($r, 'projekt', '');
		$position = ifset($r, 'posnr');
		$account = (string)ifset($r, 'bogf_konto', '');
		// bogfor_nu() selects posnr >= 0 (with an account above 0) and posnr < 0: SQL leaves a line without a position out of both
		if ($position === null || $position === '' || !ifset($projects, $project, false)) {
			continue;
		}
		$posnr = (int)$position;
		if ($posnr >= 0 && (int)$account <= 0) {
			continue;
		}
		$group = ($posnr >= 0 ? '1' : '2') . '|' . $project . '|' . $account;
		if (!array_key_exists($group, $groupVatAccount)) {
			$groupVatAccount[$group] = ifset($r, 'vat_account', 0) * 1;
		} elseif (!(ifset($groupVatAccount, $group) == ifset($r, 'vat_account'))) {
			continue; // bogfor_nu() finds no group with this account and VAT account, so the line is not posted
		}
		$price = (float)ifset($r, 'pris', 0);
		$quantity = (float)ifset($r, 'antal', 0);
		$discount = (float)ifset($r, 'rabat', 0);
		$share = ifset($r, 'procent', '');
		$vatRate = (float)ifset($r, 'momssats', 0);
		if (ifset($r, 'rabatart') == 'amount') {
			$lineSum = $price * $quantity - ($discount * $quantity);
		} else {
			$lineSum = $price * $quantity - ($price * $quantity * $discount / 100);
		}
		$lineNet = ($share || $share != '') ? $lineSum * $share / 100 : $lineSum;
		$lineVat = ($vatRate && !ifset($r, 'momsfri')) ? afrund($lineSum / 100 * $vatRate, 3) : 0;
		$net[$group] = afrund(ifset($net, $group, 0) + $lineNet, 3);
		$vat[$group] = ifset($vat, $group, 0) + $lineVat;
	}
	$debit = afrund((float)ifset($header, 'sum') + (float)ifset($header, 'moms'), 3);
	$credit = 0;
	$postedCredit = 0;
	foreach ($net as $group => $amount) {
		if (!$amount) {
			continue; // bogfor_nu() posts neither the group nor its VAT
		}
		$groupVat = ifset($vat, $group, 0);
		$credit += afrund($amount, 3) + afrund($groupVat, 3);
		$postedCredit += afrund($amount, 2) + afrund($groupVat, 2);
	}
	// bogfor_nu()'s first check: the three-decimal totals rounded to øre; 0.05 or more stops the posting
	$difference = afrund(afrund($debit, 2) - afrund($credit, 2), 2);
	if (abs($difference) >= 0.05) {
		return 'unbalanced';
	}
	if ($difference) {
		return 'rounding';
	}
	// Its second check: the posted rows, each rounded to øre
	return afrund(afrund($debit, 2) - $postedCredit, 2) ? 'rounding' : 'ok';
}
}

if (!function_exists('booking_header_matches_lines')) {
/**
 * The check fakturer_ordre() (both booking pages' api.php) makes before invoicing: the order header's sum and VAT must match
 * its item lines (vare_id > 0), each line at its own price, discount ('amount' is kroner per unit, any other a percentage,
 * as levering() and bogfor() post it), invoice percentage (procent, as momsupdat() applies it) and VAT rate, to within 0.01. The payment link page runs it too (through
 * booking_invoice_preview()), on the order as stored, so an order invoicing would refuse is never paid.
 *
 * @param int $orderId  ordrer.id of the booking.
 * Both reads run through booking_query_quiet(), so a failed read is logged and answered, never printed into a JSON page.
 *
 * @return string  "OK", "Error in amount (header) vs. item amount (lines)", or "Error reading order N ..." when the order
 *                 or its lines could not be read.
 */
function booking_header_matches_lines($orderId) {
	$orderId = (int)$orderId;
	$q = booking_query_quiet("SELECT sum, moms FROM ordrer WHERE id = $orderId");
	$header = $q ? db_fetch_array($q) : false;
	if (!$header) {
		return "Error reading order $orderId: its header could not be read";
	}
	$orderSum = ifset($header, 'sum', 0);
	$orderVat = ifset($header, 'moms', 0);
	$itemSum = $itemVat = 0;
	$q = booking_query_quiet("SELECT antal, pris, rabat, rabatart, procent, momssats FROM ordrelinjer WHERE ordre_id = $orderId AND vare_id > 0");
	if (!$q) {
		return "Error reading order $orderId: its lines could not be read";
	}
	while ($r = db_fetch_array($q)) {
		$quantity = (float)ifset($r, 'antal', 0);
		$price = (float)ifset($r, 'pris', 0);
		$discount = (float)ifset($r, 'rabat', 0);
		if ((string)ifset($r, 'rabatart', '') == 'amount') {
			$lineSum = $quantity * ($price - $discount);
		} else {
			$lineSum = $quantity * ($price - $price * $discount / 100);
		}
		// momsupdat() takes the invoice percentage when the line has one, also 0; an unset one (NULL or '') counts in full
		$percent = ifset($r, 'procent');
		if ($percent !== null && (string)$percent !== '') {
			$lineSum *= (float)$percent / 100;
		}
		$lineVat = $lineSum * (float)ifset($r, 'momssats', 0) / 100;
		$itemSum += afrund($lineSum, 3);
		$itemVat += afrund($lineVat, 3);
	}
	if (abs($orderSum - $itemSum) > 0.01 || abs($orderVat - $itemVat) > 0.01) {
		return 'Error in amount (' . $orderSum . '+' . $orderVat . ') vs. item amount (' . $itemSum . '+' . $itemVat . ')';
	}
	return 'OK';
}
}

if (!function_exists('booking_closed_period_error')) {
/**
 * Whether the booking's invoice date lies in a closed VAT period. fakturer_ordre() in the booking APIs invoices on the order
 * date (fakturadate = ordredate) and bogfor() (includes/ordrefunc.php) then refuses a date whose month is closed in
 * moms_periode_luk (check_periode_luk(), includes/db_query.php), so such an order would be paid but not invoiced. The same
 * rule as check_periode_luk(), read quietly (booking_query_quiet()), so the page can still answer JSON.
 *
 * @param string|null $invoiceDate  ordrer.ordredate of the booking's order (Y-m-d); empty: bogfor() checks nothing either.
 * @return string|null  '' when the period is open or there is no period table; the reason when it is closed; null when it
 *                      could not be read (logged).
 */
function booking_closed_period_error($invoiceDate) {
	$invoiceDate = trim((string)$invoiceDate);
	if ($invoiceDate === '') {
		return '';
	}
	if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $invoiceDate)) {
		error_log("booking_closed_period_error: unexpected order date '$invoiceDate'");
		return null;
	}
	$q = booking_query_quiet("SELECT to_regclass('moms_periode_luk') IS NOT NULL AS present");
	if (!$q) {
		return null;
	}
	$table = db_fetch_array($q);
	if (!in_array(ifset($table, 'present'), array(true, 't', 1, '1'), true)) {
		return '';
	}
	$date = db_escape_string($invoiceDate);
	$q = booking_query_quiet("SELECT kalender_aar, kalender_maaned FROM moms_periode_luk WHERE kalender_aar = EXTRACT(YEAR FROM CAST('$date' AS DATE))"
		. " AND kalender_maaned = EXTRACT(MONTH FROM CAST('$date' AS DATE)) AND status = 'closed'");
	if (!$q) {
		return null;
	}
	$closed = db_fetch_array($q);
	if (!$closed) {
		return '';
	}
	return sprintf('the VAT period %02d-%s is closed for posting', (int)ifset($closed, 'kalender_maaned', 0), (string)ifset($closed, 'kalender_aar', ''));
}
}

if (!function_exists('booking_invoice_preview')) {
/**
 * What invoicing the booking's order would charge and how it would post, worked out before a payment link is made, on the
 * order as stored and locked. Inside a transaction that is always rolled back (nothing is changed): first the order's row
 * and lines are locked (FOR UPDATE, waiting at most 5 seconds for another session's lock), so a change another session commits meanwhile is either seen here or waits until
 * after the preview; then fakturer_ordre()'s own check (booking_header_matches_lines()) on that locked order, so an order
 * it would refuse gets no preview; then the locked header's currency and amount, which is what the link charges; then
 * whether its order date (the invoice date) is in a closed VAT period (booking_closed_period_error()); then
 * momsupdat() (includes/ordrefunc.php), which fakturer_ordre() runs before it posts and which only counts the lines with
 * posnr >= 0, and the amount the invoice would come to with booking_posting_check() on that header, confirmed by the posting
 * engine's own dry run, forkontrolPosteringsbalance(). The caller loads includes/ordrefunc.php.
 *
 * @param int $orderId  ordrer.id of the booking.
 * @return array{
 *   charge: int,             The locked header's sum + moms in øre, what the link asks for.
 *   currency_error: string,  booking_currency_error() of the locked header, else booking_base_currency_error(), else
 *                            booking_surcharge_error() of its procenttillag: '' when the link can charge it in DKK; when
 *                            set, momsupdat() is not run.
 *   period_error: string,    booking_closed_period_error() of the locked order date: '' when open; when set, momsupdat() is not run.
 *   amount: int|null,        The invoice amount in øre after momsupdat(), or null when currency_error or period_error is set.
 *   posting: string|null,    booking_posting_check(): "ok", "rounding", "unbalanced" or "failed"; null when currency_error or
 *                            period_error is set.
 * }|null  null when the order cannot be locked or read (also its VAT period), fakturer_ordre() would refuse it, or momsupdat()
 *          is not loaded or fails.
 */
function booking_invoice_preview($orderId) {
	global $webservice, $db_modify_fejl; // db_modify()'s mode and write-failure flag (includes/db_query.php)
	global $baseCurrency; // the account's base currency, which forkontrolPosteringsbalance() reads (api.php sets it)
	$orderId = (int)$orderId;
	if (!function_exists('momsupdat')) {
		return null;
	}
	$webserviceBefore = $webservice;
	$writeFailedBefore = $db_modify_fejl;
	$inTransaction = false;
	// Whatever the preview prints (a failed statement's PHP warning, from pg_query() in db_modify() or from db_select())
	// would come before the page's JSON answer: it is caught and written to the server log instead, as
	// booking_invoice_once() does while invoicing.
	ob_start();
	try {
		// As in fakturer_ordre(): in webservice mode a failed write in momsupdat() is reported back (momsupdat() then
		// answers "Database write failed ...") instead of db_modify() printing its error page and stopping the request, so
		// the rollback below always runs and the page can still answer JSON.
		$webservice = 1;
		transaktion('begin');
		$inTransaction = true;
		// Lock the order's row and lines first, quietly: a lock that cannot be had is answered here; once held, a change
		// another session commits meanwhile is seen by the checks below, and no other session can take a table lock that
		// would make momsupdat()'s own db_select() reads fail and print. momsupdat() locks the same rows when it writes them.
		// The wait for a lock another session holds ends after 5 seconds (only inside this transaction), so the link page
		// answers instead of hanging; a lock that is not had in time gives no preview.
		if (!booking_query_quiet("SET LOCAL lock_timeout = '5s'")
			|| !booking_query_quiet("SELECT id FROM ordrer WHERE id = $orderId FOR UPDATE")
			|| !booking_query_quiet("SELECT id FROM ordrelinjer WHERE ordre_id = $orderId FOR UPDATE")) {
			error_log("booking_invoice_preview: order $orderId could not be locked for the preview");
			return null;
		}
		$check = booking_header_matches_lines($orderId);
		if ($check != 'OK') {
			error_log("booking_invoice_preview: order $orderId would not be invoiced: $check");
			return null;
		}
		$q = booking_query_quiet("SELECT sum, moms, valuta, ordredate, procenttillag FROM ordrer WHERE id = $orderId");
		$stored = $q ? db_fetch_array($q) : false;
		if (!$stored) {
			return null;
		}
		$charge = booking_payment_amount(ifset($stored, 'sum'), ifset($stored, 'moms'));
		$currencyError = booking_currency_error(ifset($stored, 'valuta', ''));
		if ($currencyError === '') {
			// a base currency that cannot be read is answered below, where the posting engine's dry run needs it
			$currencyError = (string)booking_base_currency_error($baseCurrency);
		}
		if ($currencyError === '') {
			$currencyError = booking_surcharge_error(ifset($stored, 'procenttillag'));
		}
		if ($currencyError !== '') {
			return array('charge' => $charge, 'currency_error' => $currencyError, 'period_error' => '', 'amount' => null, 'posting' => null);
		}
		// invoiced on the order date; a closed VAT period would refuse the posting after the customer has paid
		$periodError = booking_closed_period_error(ifset($stored, 'ordredate'));
		if ($periodError === null) {
			return null;
		}
		if ($periodError !== '') {
			return array('charge' => $charge, 'currency_error' => '', 'period_error' => $periodError, 'amount' => null, 'posting' => null);
		}
		$svar = momsupdat($orderId);
		if ($svar != 'OK') {
			error_log("booking_invoice_preview: momsupdat() for order $orderId answered: $svar");
			return null;
		}
		$q = booking_query_quiet("SELECT sum, moms FROM ordrer WHERE id = $orderId");
		$r = $q ? db_fetch_array($q) : false;
		if (!$r) {
			return null;
		}
		$posting = booking_posting_check($orderId);
		// The posting engine's own dry run (includes/ordrefunc.php, the check bogfor_nu() makes before it writes): a
		// difference it reports stops the posting, so such an order is unbalanced whatever the check above found
		if (function_exists('forkontrolPosteringsbalance') && $posting !== 'failed') {
			$baseCurrencyBefore = $baseCurrency;
			$currencyRead = true;
			if (!$baseCurrency) {
				// as api.php sets it for invoicing (get_settings_value('baseCurrency', 'globals'), else DKK), read quietly
				$q = booking_query_quiet("SELECT var_value FROM settings WHERE var_name = 'baseCurrency' AND var_grp = 'globals'");
				$currencyRead = (bool)$q;
				$setting = $q ? db_fetch_array($q) : false;
				$baseCurrency = (string)ifset($setting, 'var_value', '') ?: 'DKK';
			}
			if (!$currencyRead) {
				error_log("booking_invoice_preview: order $orderId: the base currency could not be read");
				$posting = 'failed';
			} else {
				$balance = forkontrolPosteringsbalance($orderId, (float)ifset($r, 'sum', 0) + (float)ifset($r, 'moms', 0), 'DKK', 100);
				if ($balance !== null) {
					error_log("booking_invoice_preview: order $orderId would not post: difference $balance");
					$posting = 'unbalanced';
				}
			}
			$baseCurrency = $baseCurrencyBefore;
		}
		return array(
			'charge' => $charge,
			'currency_error' => '',
			'period_error' => '',
			'amount' => booking_payment_amount(ifset($r, 'sum'), ifset($r, 'moms')),
			'posting' => $posting,
		);
	} finally {
		// only a preview: the order and its lines stay as they were, and so does db_modify()'s mode
		if ($inTransaction) {
			transaktion('rollback');
		}
		$webservice = $webserviceBefore;
		$db_modify_fejl = $writeFailedBefore;
		$printed = (string)ob_get_clean();
		if (trim($printed) !== '') {
			error_log("booking_invoice_preview: order $orderId printed: " . trim(strip_tags($printed)));
		}
	}
}
}

if (!function_exists('booking_rounding_account_ready')) {
/**
 * Whether the account has the øre-difference account bogfor_nu() posts to: grupper art 'OreDif' names an account
 * (box2) that is an operating account (kontotype 'D') in the fiscal year.
 *
 * @param int $fiscalYear  grupper.kodenr of the fiscal year (booking_fiscal_year()).
 * @return bool
 */
function booking_rounding_account_ready($fiscalYear) {
	// Quiet reads: a failed read counts as no account, so no link is handed out that would need one
	$q = booking_query_quiet("SELECT box2 FROM grupper WHERE art = 'OreDif'");
	$r = $q ? db_fetch_array($q) : false;
	$account = $r ? trim((string)ifset($r, 'box2')) : '';
	if ($account === '' || (int)$fiscalYear <= 0) {
		return false;
	}
	$qtxt = "SELECT id FROM kontoplan WHERE kontotype = 'D' AND kontonr = '" . db_escape_string($account) . "' AND regnskabsaar = '" . (int)$fiscalYear . "'";
	$q = booking_query_quiet($qtxt);
	return $q && db_fetch_array($q);
}
}

if (!function_exists('booking_invoice_matches_payment')) {
/**
 * For fakturer_ordre() in both booking pages' api.php, after levering() and before bogfor(): the customer paid the amount
 * the bound payment link charges (rentalperiod.payment_amount, stored with the binding by booking_bind_payment_link()), so
 * the invoice may only be posted when it comes to exactly that amount. momsupdat() (includes/ordrefunc.php) sets the
 * header the invoice posts; this runs it inside fakturer_ordre()'s transaction and compares, so an order changed after the
 * link was made is caught too. The amount is in Danish kroner (CreateOrder() writes the booking order in DKK), so an
 * order whose currency was changed is not invoiced either, nor one with a percentage surcharge (procenttillag), which
 * bogfor() would add after this check. Nor is a binding without a stored amount (made before the
 * column existed), as there is nothing to compare with. Not invoiced means: fakturer_ordre() rolls back, nothing is posted, the
 * booking keeps its binding and answers invoice_failed, and the order stays open in Saldi, where it can be checked
 * against the payment and invoiced by hand. A later call then finds the invoice number and answers approved, so no
 * payment or posting is made twice.
 *
 * @param int $orderId  ordrer.id of the booking.
 * @return string  "OK", or why the order is not invoiced.
 */
function booking_invoice_matches_payment($orderId) {
	$orderId = (int)$orderId;
	$qtxt = "SELECT payment_amount FROM rentalperiod WHERE order_id = $orderId AND COALESCE(payment_id, '') != '' ORDER BY id";
	$q = booking_query_quiet($qtxt);
	if (!$q) {
		return "Error reading order $orderId: its payment binding could not be read";
	}
	$bound = db_fetch_array($q);
	$paidAmount = ifset($bound, 'payment_amount');
	if ($paidAmount === null || $paidAmount === '') {
		return 'Error in amount: the booking has no paid amount stored with its payment, so it is not invoiced automatically';
	}
	$paid = (int)$paidAmount;
	$svar = momsupdat($orderId);
	if ($svar != 'OK') {
		return $svar;
	}
	$q = booking_query_quiet("SELECT sum, moms, valuta, procenttillag FROM ordrer WHERE id = $orderId");
	$r = $q ? db_fetch_array($q) : false;
	if (!$r) {
		return "Error reading order $orderId: its header could not be read";
	}
	$currencyError = booking_currency_error(ifset($r, 'valuta', ''));
	if ($currencyError === '') {
		// bogfor() adds the surcharge after this check, so the invoice would come to more than the paid amount
		$currencyError = booking_surcharge_error(ifset($r, 'procenttillag'));
	}
	if ($currencyError !== '') {
		return "Error in amount: $currencyError";
	}
	$invoiced = $r ? booking_payment_amount(ifset($r, 'sum'), ifset($r, 'moms')) : 0;
	if ($invoiced !== $paid) {
		return 'Error in amount: the invoice (' . number_format($invoiced / 100, 2, '.', '') . ') is not the paid amount (' . number_format($paid / 100, 2, '.', '') . ')';
	}
	return 'OK';
}
}

if (!function_exists('booking_payment_decision')) {
/**
 * What updateBooking does with a booking. The stored payment and Vibrant's answer decide, never the browser alone.
 *
 * @param array|false  $booking       rentalperiod row with expiry_time and payment_id, or false when it does not exist.
 * @param string       $status        What the browser asked for: "approved", "rejected", "timeout", ...
 * @param string|null  $paymentState  vibrant_payment_state() for the stored payment, or null.
 * @return string  "not_found", "already_approved" (expiry_time cleared), "approve", "delete" or "pending".
 */
function booking_payment_decision($booking, $status, $paymentState) {
	if (!$booking) {
		return 'not_found';
	}
	if (!ifset($booking, 'expiry_time')) {
		return 'already_approved';
	}
	if ($paymentState === 'succeeded') {
		return 'approve';
	}
	$noPayment = (string)ifset($booking, 'payment_id') === '';
	if ($status !== 'approved' && ($noPayment || in_array($paymentState, array('failed', 'canceled', 'cancelled'), true))) {
		return 'delete';
	}
	return 'pending';
}
}

if (!function_exists('booking_invoice_once')) {
/**
 * Invoices a booking's order unless it already has an invoice number. A PostgreSQL advisory lock per order makes
 * concurrent calls wait for each other, so an order is never invoiced twice; a failed attempt can be repeated later.
 *
 * @param int      $orderId  ordrer.id of the booking.
 * @param callable $invoice  Invoices and mails the order; returns the order id on success (fakturer_ordre()).
 * Whatever $invoice prints is written to the server log, not into the page's JSON answer.
 * An error thrown by $invoice (also an undefined function) counts as a failed attempt and is logged; a transaction the
 * failed attempt left open or failed is rolled back, and the lock is released in every case.
 *
 * @return bool  true when the order is invoiced (now or before), false when invoicing failed.
 */
function booking_invoice_once($orderId, $invoice) {
	global $db_transaktion_depth; // transaktion()'s nesting count (includes/db_query.php)
	$orderId = (int)$orderId;
	if ($orderId <= 0) {
		return false;
	}
	// Without the lock two approvals could invoice at the same time, so a failed lock query is a failed attempt
	// (invoice_failed, a later call retries). No lock was taken, so there is nothing to release.
	if (!booking_query_quiet("SELECT pg_advisory_lock(841, $orderId)")) {
		return false;
	}
	$done = false;
	try {
		$order = db_fetch_array(db_select("SELECT fakturanr FROM ordrer WHERE id = $orderId", __FILE__ . " linje " . __LINE__));
		$done = $order && !in_array(trim((string)ifset($order, 'fakturanr')), array('', '0'), true);
		if (!$done && $order) {
			$stateBefore = booking_transaction_status();
			$depthBefore = (int)$db_transaktion_depth;
			// Anything invoicing prints (a PHP warning or notice from the shared posting code) would come before the page's
			// JSON answer and break it, so it is caught here and written to the server log instead.
			ob_start();
			try {
				$done = (string)call_user_func($invoice, $orderId) === (string)$orderId;
			} catch (Throwable $e) {
				// An error thrown while invoicing (also a missing function) is a failed attempt, so the caller answers
				// invoice_failed and a later call retries it.
				error_log("booking_invoice_once: invoicing order $orderId failed: " . $e->getMessage());
				$done = false;
			} finally {
				$printed = (string)ob_get_clean();
				if (trim($printed) !== '') {
					error_log("booking_invoice_once: invoicing order $orderId printed: " . trim(strip_tags($printed)));
				}
			}
			if (!$done) {
				// A failed attempt can leave the transaction it opened (transaktion('begin') in fakturer_ordre()) open or
				// failed. It is rolled back, so its partial writes are dropped and the unlock below and a later call get a
				// usable connection. Only a transaction the attempt opened itself: the connection was idle before it.
				if ($stateBefore !== null && $stateBefore === PGSQL_TRANSACTION_IDLE
					&& in_array(booking_transaction_status(), array(PGSQL_TRANSACTION_INTRANS, PGSQL_TRANSACTION_INERROR), true)) {
					booking_query_quiet("ROLLBACK");
				}
				// The depth goes back also when an inner commit (bogfor()) left the connection idle before the attempt
				// failed, so later work in the request (shopSyncDrainQueue()) does not think a transaction is still open.
				$db_transaktion_depth = $depthBefore;
			}
		}
	} finally {
		// The lock is per database session, so it is released even when invoicing threw. A failed unlock is logged
		// (booking_query_quiet()) instead of printed into the JSON answer; the lock then ends with the connection.
		booking_query_quiet("SELECT pg_advisory_unlock(841, $orderId)");
	}
	return $done;
}
}

if (!function_exists('update_booking_payment')) {
/**
 * The updateBooking action of the login-free booking pages (remoteBooking/api.php, mysale/api.php). A payment the
 * server confirms with Vibrant approves the booking at once (so it is never cleared as expired) and then invoices
 * it once; if invoicing fails, the booking stays approved and a later call tries the invoice again. Deleting removes
 * the booking and then its order, only while the booking is still pending.
 *
 * @param string   $db       The account database, validated by public_tenant_db().
 * @param array    $data     The request body: id (booking id) and status.
 * @param callable $invoice  Invoices and mails an order id and returns it on success (fakturer_ordre()).
 * @return array{
 *   status: string,  "not_found" (also when the booking was removed before it could be approved), "approved",
 *                    "invoice_failed", "deleted", "pending", or "not_ready" before the account has the payment columns
 *                    (someone logs in once).
 * }
 */
function update_booking_payment($db, $data, $invoice) {
	// The body is JSON from a public page, so id and status can be lists or objects. Only a scalar counts; anything
	// else is treated as missing (id 0, no status), which avoids PHP's "Array to string conversion" warning in the
	// JSON answer and an array id silently becoming booking 1.
	$rawId = ifset($data, 'id');
	$rawStatus = ifset($data, 'status');
	$bookingId = is_scalar($rawId) ? (int)$rawId : 0;
	$status = is_scalar($rawStatus) ? (string)$rawStatus : '';
	if (!rental_payment_ready($db)) {
		return array('status' => 'not_ready');
	}
	$booking = db_fetch_array(db_select("SELECT order_id, expiry_time, payment_id FROM rentalperiod WHERE id = $bookingId", __FILE__ . " linje " . __LINE__));
	$bound = $booking && (string)ifset($booking, 'payment_id') !== '';
	$paymentState = null;
	// Vibrant is asked only while the booking is pending. An approved booking was approved on a payment the server
	// confirmed, so its answer cannot change the outcome, and a public request should not wait on Vibrant for it.
	if ($bound && ifset($booking, 'expiry_time')) {
		$r = db_fetch_array(db_select("SELECT apikey FROM rentalpayment WHERE id = 1", __FILE__ . " linje " . __LINE__));
		$paymentState = vibrant_payment_state($r ? (string)ifset($r, 'apikey') : '', (string)ifset($booking, 'payment_id'));
	}
	$decision = booking_payment_decision($booking, $status, $paymentState);
	$orderId = $booking ? (int)ifset($booking, 'order_id') : 0;
	if ($decision === 'approve') {
		// Claim the row: the expiry cleanup (rental/rental.php cleanUpExpiredBookings()) may have deleted the booking
		// while Vibrant was asked. Then nothing is approved or invoiced.
		$claimed = db_fetch_array(db_select("UPDATE rentalperiod SET expiry_time = NULL WHERE id = $bookingId RETURNING order_id", __FILE__ . " linje " . __LINE__));
		if (!$claimed) {
			error_log("update_booking_payment: booking $bookingId was removed while its payment " . ifset($booking, 'payment_id') . " succeeded; not invoiced");
			return array('status' => 'not_found');
		}
		$orderId = (int)ifset($claimed, 'order_id');
		$decision = 'already_approved';
	}
	if ($decision === 'already_approved') {
		// The approval proved the payment, so an approved booking with a bound payment is invoiced (once) whatever
		// Vibrant answers now. A failed earlier invoice is retried here, and a missing invoice is never answered as approved.
		if ($bound && !booking_invoice_once($orderId, $invoice)) {
			return array('status' => 'invoice_failed');
		}
		return array('status' => 'approved');
	}
	if ($decision === 'delete') {
		// Only the binding the decision was made on: a payment bound meanwhile keeps the booking. The booking and its
		// order go in one transaction, so a failed order delete keeps the booking and leaves no order without a booking.
		$checked = db_escape_string((string)ifset($booking, 'payment_id'));
		transaktion('begin');
		$qtxt = "DELETE FROM rentalperiod WHERE id = $bookingId AND expiry_time IS NOT NULL AND COALESCE(payment_id, '') = '$checked' RETURNING order_id";
		// Quiet as well: a failed booking DELETE must answer pending, not put db_select()'s alert in front of the JSON.
		$result = booking_query_quiet($qtxt);
		if (!$result) {
			transaktion('rollback');
			return array('status' => 'pending');
		}
		$deleted = db_fetch_array($result);
		if ($deleted && !booking_query_quiet("DELETE FROM ordrer WHERE id = " . (int)ifset($deleted, 'order_id'))) {
			transaktion('rollback');
			return array('status' => 'pending');
		}
		transaktion($deleted ? 'commit' : 'rollback');
		if (!$deleted) {
			$still = db_fetch_array(db_select("SELECT expiry_time FROM rentalperiod WHERE id = $bookingId", __FILE__ . " linje " . __LINE__));
			return array('status' => !$still ? 'deleted' : (ifset($still, 'expiry_time') ? 'pending' : 'approved'));
		}
		return array('status' => 'deleted');
	}
	return array('status' => $decision);
}
}
