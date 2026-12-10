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
// 20261210 CL/MMR SST-1045: Only a booking this visitor's session made through Mit salg, while Mit salg has the booking's customer signed in at this regnskab, gets a payment link, as updateBooking in api.php asks; any other id is answered 403 before the booking is read.
require_once __DIR__ . "/../includes/connect.php";
include_once(__DIR__ . "/../includes/std_func.php");
include_once(__DIR__ . "/../includes/publicTenantDb.php");
include_once(__DIR__ . "/../includes/vibrantPayment.php");
include_once(__DIR__ . "/../includes/stdFunc/rentalBookingCustomer.php");
include_once(__DIR__ . "/shopLookup.php");
$customerData = json_decode(file_get_contents("php://input"), true);

$db = public_tenant_db($customerData["db"] ?? '');
$connection = db_connect($sqhost, $squser, $sqpass, $db);
// Only a booking this visitor's session made through Mit salg (createBooking in api.php recorded it there), and only while
// Mit salg has the booking's customer signed in at this regnskab, as updateBooking in api.php asks. The session is only
// read. The id is asked about as the request sent it, so a list, a float or text such as '41abc' is answered 403.
if (session_status() === PHP_SESSION_NONE && isset($_COOKIE[session_name()])) {
    session_start(["read_and_close" => true]);
}
if (!rental_booking_noted($_SESSION ?? array(), ifset($customerData, "id", 0), rental_booking_mysale_notes($db))) {
    http_response_code(403);
    echo json_encode(["error" => "Unknown booking"]);
    exit;
}
$bookingRow = db_fetch_array(db_select("SELECT cust_id FROM rentalperiod WHERE id = " . (int)$customerData["id"], __FILE__ . " linje " . __LINE__));
// A booking that is gone has no customer to ask about: then the customer the session is signed in as.
$bookingCustomer = $bookingRow ? $bookingRow["cust_id"] : ifset($_SESSION, "mySaleAcId", 0);
if (!mySaleSignedInAs($_SESSION ?? array(), session_id(), $bookingCustomer, $db)) {
    http_response_code(403);
    echo json_encode(["error" => "Not signed in"]);
    exit;
}
if (!rental_payment_ready($db)) {
    // the payment columns come with the login update; never alter the schema from this public page
    echo json_encode(["error" => "Booking payments need the latest Saldi update: log in to Saldi once", "id" => ifset($customerData, "id")]);
    exit;
}

$bookingId = (int)($customerData["id"] ?? 0);
$query = db_select("SELECT * FROM rentalperiod WHERE id = $bookingId", __FILE__ . " linje " . __LINE__);
$res = db_fetch_array($query);
$orderId = $res ? (int)$res["order_id"] : 0;

if($orderId == null || $orderId == 0) {
    echo json_encode(["error" => "No order id found", "id" => $customerData["id"]]);
    exit;
}
if ((string)$res["payment_id"] !== '' && (string)$res["payment_url"] !== '') {
    // one payment per booking: a retry or reload gets the link the server already bound to it
    echo json_encode(["url" => $res["payment_url"], "id" => $res["payment_id"]]);
    exit;
}

$query = db_select("SELECT * FROM ordrer WHERE id = '$orderId'", __FILE__ . " linje " . __LINE__);
$res = db_fetch_array($query);
$amount = $res["sum"] * 1.25 * 100;

$query = db_select("SELECT apikey FROM rentalpayment WHERE id = 1", __FILE__ . " linje " . __LINE__);
$res = db_fetch_array($query);
$apiKey = (string)($res["apikey"] ?? '');
if ($apiKey === '') {
    echo json_encode(["error" => "No Vibrant API key configured", "id" => $customerData["id"]]);
    exit;
}

$link = vibrant_create_payment_link($apiKey, $amount);
if (!$link) {
    // fail closed: a link the booking is not bound to could be paid without the booking ever being approved
    echo json_encode(["error" => "No payment link", "id" => ifset($customerData, "id")]);
    exit;
}
$bound = booking_bind_payment_link($bookingId, $link);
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
