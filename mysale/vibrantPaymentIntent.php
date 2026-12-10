<?php
// 20261006 CL/LH SST-842: Poll the production API (same key/host as the payment link) and URL-encode the intent id.
// 20261029 CL/MMR SST-840: The account name from the request is validated before connecting; the include uses __DIR__.
// 20261029 CL/MMR SST-841: SALDI_VIBRANT_API_BASE may point the status call at a local mock in tests.
// 20261204 CL/MMR SST-913 Codex round 33: the payment intent id is read through ifset(); std_func.php is loaded for it.
// 20261204 CL/MMR SST-913 Codex round 34: an answer without a status (unknown payment, error) gives state null in one JSON document; a failed request is logged, not printed; the API key is read through ifset().
// 20261210 CL/MMR SST-913 Review (CodeRabbit, PR #971): an id that is missing or not text gives state null without asking Vibrant.
//                 Only a successful (2xx) Vibrant answer gives a state, as the server-side check accepts only those.
require_once __DIR__ . "/../includes/connect.php";
include_once(__DIR__ . "/../includes/publicTenantDb.php");
include_once(__DIR__ . "/../includes/std_func.php"); // ifset()

$customerData = json_decode(file_get_contents("php://input"), true);

$connection = db_connect($sqhost, $squser, $sqpass, public_tenant_db($customerData["db"] ?? ''));

$query = db_select("SELECT apikey FROM rentalpayment WHERE id = 1", __FILE__ . " linje " . __LINE__);
$res = db_fetch_array($query);
$apiKey = (string)ifset($res, "apikey", '');

$intentId = ifset($_GET, "id", "");
if (!is_string($intentId) || $intentId === "") {
    // no payment to ask about (or a list): not paid, still one JSON document
    echo json_encode(["state" => null]);
    exit;
}

$ch = curl_init();

curl_setopt($ch, CURLOPT_URL, rtrim(getenv("SALDI_VIBRANT_API_BASE") ?: "https://pos.api.vibrant.app", "/") . "/pos/v1/payment_intents/" . rawurlencode($intentId));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);

$headers = array();
$headers[] = 'Accept: application/json';
$headers[] = 'Apikey: ' . $apiKey;
$headers[] = 'Content-Type: application/json';
curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

$result = curl_exec($ch);
if (curl_errno($ch)) {
    // logged, not printed: the page answers JSON only
    error_log("vibrantPaymentIntent: the Vibrant request failed: " . curl_error($ch));
}
$httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
// An unknown payment or an error answer has no status: the state is then null (not paid), still one JSON document.
// Only a successful answer counts, as in includes/vibrantPayment.php's server-side check.
$answer = (is_string($result) && $httpCode >= 200 && $httpCode < 300) ? json_decode($result, true) : null;
$state = ifset($answer, 'status');
echo json_encode(["state" => is_string($state) ? $state : null]);