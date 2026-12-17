<?php
// 20261006 CL/LH SST-842: Use the tenant's own Vibrant key against the production API; the hardcoded sandbox key is gone; booking id int-cast.
// 20261023 CL/LH SST-842: Read rentalpayment.apikey as vibrantPaymentIntent.php does (table name, no trim), so the link and the status poll use the same key.
// 20261029 CL/MMR SST-840: The account name from the request is validated before connecting; the order id is int-cast; the include uses __DIR__.
// 20261029 CL/MMR SST-841: The payment intent Vibrant returns is stored on the booking, so only that payment can approve it.
//                 A retry gets the link already bound to the booking.
//                 No link is handed out for a booking cancelled meanwhile.
//                 SALDI_VIBRANT_API_BASE may point the call at a local mock in tests.
// 20261103 CL/MMR SST-841 Review (PR #969): the always-true check before handing out the stored binding is gone.
// 20261118 CL/MMR SST-841 Codex round 22: the not-ready and no-longer-open answers read the booking id through ifset(); std_func.php is loaded for it.
// 20261202 CL/MMR SST-841 Review (PR #969): no link without a binding: when Vibrant gives no payment intent id and link, the answer is "No payment link".
//                 The request is vibrant_create_payment_link() (includes/vibrantPayment.php), which logs a failed request instead of printing it.
//                 The binding and the stored booking row are read through ifset() (Codex round 31).
// 20261202 CL/MMR SST-841 Codex round 34: the binding is booking_bind_payment_link(); a binding that cannot be written answers "No payment link".
// 20261203 CL/MMR SST-913: the amount is booking_payment_amount(), which invoicing compares the invoice with.
// 20261203 CL/MMR SST-913 Codex round 10: the amount is stored with the binding (payment_amount), and invoicing compares the invoice with it.
// 20261203 CL/MMR SST-913 Codex round 12: no link for an order that is no longer in DKK (booking_currency_error()).
// 20261203 CL/MMR SST-913: no link for an order whose invoice would post an øre difference while the account has no øre-difference account, as it could be paid but not invoiced.
// 20261203 CL/MMR SST-913: history for the change of 20261030: The amount is the order's sum plus its VAT (not sum x 1.25), so VAT-free bookings are not overcharged.
// 20261203 CL/MMR SST-913: the order's sum and VAT for the amount are read through ifset().
// 20261203 CL/MMR SST-913 Codex round 21: no link for an order whose posting would stop (booking_posting_check() "unbalanced"), with or without an øre-difference account.
// 20261203 CL/MMR SST-913 Codex round 22: no link when the invoice would come to another amount than the order's total (booking_invoice_preview(), with includes/ordrefunc.php loaded).
// 20261203 CL/MMR SST-913 Codex round 24: the refusal also covers an order fakturer_ordre() would refuse (booking_header_matches_lines() in the preview).
// 20261203 CL/MMR SST-913 Codex round 25: no link either when the posting check could not read the order (booking_posting_check() "failed").
// 20261204 CL/MMR SST-913 Codex round 26: the booking, order and API key are read through booking_query_quiet(); a failed read or a missing order is answered in JSON, never with db_select()'s error page.
// 20261204 CL/MMR SST-913 Codex round 27: the currency and the amount charged come from booking_invoice_preview()'s locked order, not from an earlier read.
// 20261204 CL/MMR SST-913 Codex round 28: the refusal log names the charge and the invoice amount only when there is a preview, never a made-up 0.00.
// 20261204 CL/MMR SST-913 Codex round 33: the request's db and id and the stored API key are read through ifset().
// 20261204 CL/MMR SST-913 Codex round 34: the stored binding of a retry is read through ifset().
// 20261204 CL/MMR SST-913 Codex round 45: the "No order id found" and "No Vibrant API key configured" answers read the request id through ifset(), so a request without an id gets JSON only.
// 20261204 CL/MMR SST-913 Codex round 46: no link when the order date is in a closed VAT period (booking_invoice_preview()'s period_error), as invoicing would then be refused.
// 20261210 CL/MMR SST-913 Review (CodeRabbit, PR #971): the booking id is a whole number or digits only; a list or a float no longer casts to another booking's id.
// 20261210 CL/MMR SST-913 Codex round 50: an id that is not one (or 0) is answered "No order id found" before any booking is read.
// 20261210 CL/MMR SST-913 Codex round 51: that answer gives the id as posted (null when there is none), as before.
// 20261210 CL/MMR SST-1045: Only a booking this visitor's session made through Mit salg, while Mit salg has the booking's customer signed in at this regnskab, gets a payment link, as updateBooking in api.php asks; any other id is answered 403 before the booking is read.
require_once __DIR__ . "/../includes/connect.php";
include_once(__DIR__ . "/../includes/std_func.php");
include_once(__DIR__ . "/../includes/publicTenantDb.php");
include_once(__DIR__ . "/../includes/vibrantPayment.php");
include_once(__DIR__ . "/shopLookup.php"); // mySaleBookingAccess(); it loads includes/stdFunc/rentalBookingCustomer.php
$customerData = json_decode(file_get_contents("php://input"), true);

$db = public_tenant_db(ifset($customerData, "db", ''));
// momsupdat() for booking_invoice_preview(), loaded as api.php loads it, after $db is set
include_once(__DIR__ . "/../includes/ordrefunc.php");
$connection = db_connect($sqhost, $squser, $sqpass, $db);
// Only a booking this visitor's session made through Mit salg, while Mit salg has the booking's customer signed in at this
// regnskab, as updateBooking in api.php asks (mySaleBookingAccess()). The id is asked about as the request sent it, so a
// list, a float or text such as '41abc' is answered 403.
$access = mySaleBookingAccess(rental_booking_session_read(), session_id(), ifset($customerData, "id", 0), $db, 'rental_booking_cust_id');
if ($access !== 'ok') {
    http_response_code(403);
    echo json_encode(["error" => $access === 'unknown' ? "Unknown booking" : "Not signed in"]);
    exit;
}
if (!rental_payment_ready($db)) {
    // the payment columns come with the login update; never alter the schema from this public page
    echo json_encode(["error" => "Booking payments need the latest Saldi update: log in to Saldi once", "id" => ifset($customerData, "id")]);
    exit;
}

// Only a whole number, or digits as text, is a booking id: a list or a float would cast to another booking's id
$requestedId = ifset($customerData, "id", 0);
$bookingId = (is_int($requestedId) || (is_string($requestedId) && ctype_digit($requestedId))) ? (int)$requestedId : 0;
if ($bookingId <= 0) {
    // not a booking id: nothing to read
    echo json_encode(["error" => "No order id found", "id" => ifset($customerData, "id")]); // as posted, null when absent
    exit;
}
// The reads on this page are quiet (booking_query_quiet(): logged, false on failure), so a failed read is answered in
// JSON instead of db_select() printing its error page into the answer
$query = booking_query_quiet("SELECT * FROM rentalperiod WHERE id = $bookingId");
if (!$query) {
    echo json_encode(["error" => "No payment link: the booking could not be read", "id" => ifset($customerData, "id")]);
    exit;
}
$res = db_fetch_array($query);
$orderId = $res ? (int)$res["order_id"] : 0;

if($orderId == null || $orderId == 0) {
    echo json_encode(["error" => "No order id found", "id" => ifset($customerData, "id")]);
    exit;
}
if ((string)ifset($res, "payment_id", '') !== '' && (string)ifset($res, "payment_url", '') !== '') {
    // one payment per booking: a retry or reload gets the link the server already bound to it
    echo json_encode(["url" => ifset($res, "payment_url"), "id" => ifset($res, "payment_id")]);
    exit;
}

// The order as stored, locked and checked as invoicing checks it (booking_invoice_preview()): its charge and currency come
// from that locked header, and what invoicing would charge (fakturer_ordre() sets the header with momsupdat() first) must
// be the same amount
$preview = booking_invoice_preview($orderId);
$currencyError = (string)ifset($preview, 'currency_error', '');
if ($currencyError !== '') {
    // the link charges Danish kroner, and an order in another currency would be paid but not invoiced
    echo json_encode(["error" => "No payment link: $currencyError", "id" => ifset($customerData, "id")]);
    exit;
}
$periodError = (string)ifset($preview, 'period_error', '');
if ($periodError !== '') {
    // invoicing posts on the order date, and a closed VAT period would refuse it after the customer has paid
    error_log("vibrantPaymentLink: booking $bookingId (order $orderId): $periodError; no payment link");
    echo json_encode(["error" => "No payment link: $periodError, so the order could not be invoiced", "id" => ifset($customerData, "id")]);
    exit;
}
$amount = (int)ifset($preview, 'charge', 0);
if (!$preview || ifset($preview, 'amount') !== $amount) {
    // booking_invoice_preview() logged why it gave no preview; with a preview, the charge and the invoice amount differ
    if ($preview) {
        error_log("vibrantPaymentLink: booking $bookingId (order $orderId) would be charged " . number_format($amount / 100, 2, '.', '') . " but invoiced for " . number_format((int)ifset($preview, 'amount', 0) / 100, 2, '.', '') . "; no payment link");
    } else {
        error_log("vibrantPaymentLink: booking $bookingId (order $orderId) has no invoice preview; no payment link");
    }
    echo json_encode(["error" => "No payment link: the order could not be invoiced for the amount it shows, so it cannot be paid as it stands", "id" => ifset($customerData, "id")]);
    exit;
}
$postingCheck = ifset($preview, 'posting');
if ($postingCheck !== 'ok' && $postingCheck !== 'rounding') {
    // "unbalanced": the order's lines do not add up to its header, so the paid order could not be posted;
    // "failed": the order could not be read for the check (logged)
    error_log("vibrantPaymentLink: booking $bookingId (order $orderId) cannot be posted as it stands; no payment link");
    $reason = $postingCheck === 'unbalanced' ? "the order's lines do not add up to its total, so it could not be invoiced" : "the order could not be checked for invoicing";
    echo json_encode(["error" => "No payment link: $reason", "id" => ifset($customerData, "id")]);
    exit;
}
if ($postingCheck === 'rounding' && !booking_rounding_account_ready(booking_fiscal_year())) {
    // The paid order could not be invoiced: posting it needs the account for øre differences, so no payable link
    error_log("vibrantPaymentLink: booking $bookingId (order $orderId) needs an øre-difference account to be invoiced; no payment link");
    echo json_encode(["error" => "No payment link: Saldi needs an account for øre differences to invoice this booking", "id" => ifset($customerData, "id")]);
    exit;
}

$query = booking_query_quiet("SELECT apikey FROM rentalpayment WHERE id = 1");
if (!$query) {
    echo json_encode(["error" => "No payment link: the payment settings could not be read", "id" => ifset($customerData, "id")]);
    exit;
}
$res = db_fetch_array($query);
$apiKey = (string)ifset($res, "apikey", '');
if ($apiKey === '') {
    echo json_encode(["error" => "No Vibrant API key configured", "id" => ifset($customerData, "id")]);
    exit;
}

$link = vibrant_create_payment_link($apiKey, $amount);
if (!$link) {
    // fail closed: a link the booking is not bound to could be paid without the booking ever being approved
    echo json_encode(["error" => "No payment link", "id" => ifset($customerData, "id")]);
    exit;
}
$bound = booking_bind_payment_link($bookingId, $link, $amount);
if ($bound === 'closed') {
    // the booking was cancelled or closed while the link was made: hand out no payable link
    echo json_encode(["error" => "Booking is no longer open", "id" => ifset($customerData, "id")]);
    exit;
}
if (!is_array($bound)) {
    // the binding could not be written (logged on the server): no link that is not bound to the booking
    echo json_encode(["error" => "No payment link", "id" => ifset($customerData, "id")]);
    exit;
}
// Hand out the binding the booking actually has: ours, or a concurrent call's that was bound first, never a link
// the server will not check
echo json_encode(["url" => ifset($bound, "url"), "id" => ifset($bound, "id")]);
