<?php
// 20261006 CL/LH SST-842: Poll the production API (same key/host as the payment link) and URL-encode the intent id.
// 20261029 CL/MMR SST-840: The account name from the request is validated before connecting; the include uses __DIR__.
// 20261029 CL/MMR SST-841: SALDI_VIBRANT_API_BASE may point the status call at a local mock in tests.
// 20261218 CDX/ASR Require the requested tenant to have booking enabled before polling its booking payment.
// 20261219 CDX/ASR Keep polling an already-bound payment only for its owning session after booking is disabled.
require_once __DIR__ . "/../includes/connect.php";
include_once(__DIR__ . "/../includes/publicTenantDb.php");
include_once(__DIR__ . "/../includes/bookingAccess.php");
include_once(__DIR__ . "/../includes/bookingPaymentCompletion.php");

$customerData = json_decode(file_get_contents("php://input"), true);

$db = public_tenant_db($customerData["db"] ?? '');
$bookingEnabled = booking_enabled_for_database($db);
if (!$bookingEnabled) {
    $bookingCompletionIds = booking_completion_session_ids($db, false);
    require_booking_access((bool)$bookingCompletionIds, true);
}
$connection = db_connect($sqhost, $squser, $sqpass, $db);
if (!$bookingEnabled) {
    require_booking_access(booking_completion_bound($db, $bookingCompletionIds, false, $_GET['id'] ?? ''), true);
}

$query = db_select("SELECT apikey FROM rentalpayment WHERE id = 1", __FILE__ . " linje " . __LINE__);
$res = db_fetch_array($query);
$apiKey = $res["apikey"];

$ch = curl_init();

curl_setopt($ch, CURLOPT_URL, rtrim(getenv("SALDI_VIBRANT_API_BASE") ?: "https://pos.api.vibrant.app", "/") . "/pos/v1/payment_intents/" . rawurlencode((string)($_GET["id"] ?? "")));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);

$headers = array();
$headers[] = 'Accept: application/json';
$headers[] = 'Apikey: ' . $apiKey;
$headers[] = 'Content-Type: application/json';
curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

$result = curl_exec($ch);
if (curl_errno($ch)) {
    echo 'Error:' . curl_error($ch);
}
curl_close($ch);
$result = json_decode($result);
$paymentIntentId = $result->status;
echo json_encode(["state" => $paymentIntentId]);