<?php
// tests/characterization/support/run_external_paid_invoice.php
//
// Child-process runner for the Stripe paid-invoice import:
// ExternalPaidInvoiceImportService::import(), which
// restapi/endpoints/v1/debitor/external-paid-invoices/ calls with the request
// body once the bearer token is accepted. It connects the way
// run_rest_order_line.php does (as restapi/core/BaseEndpoint.php does after a
// valid token) and loads includes/ordrefunc.php as the endpoint does. Nothing
// is sent anywhere: the service only writes to the tenant database.
//
// argv: 1 = tenant database
//       2 = the request body, JSON
//       3 = optional: the installation's charset, e.g. "LATIN9", to import as on such an installation
//           (support/ConnectEncodingStream.php); without it the stack's own includes/connect.php decides
//
// Prints one JSON line on stdout: ok, and the service's answer or the
// ApiException's status and message.
//
// History:
// 20261217 CL/MMR SST-1177 Created for ItemLineDescriptionApostropheTest.
// 20261218 CL/MMR SST-1177 Optional third argument: the installation's charset (Saul's review).

if ($argc < 3) {
    fwrite(STDERR, "usage: php run_external_paid_invoice.php <tenant_db> <json body> [charset]\n");
    exit(2);
}
$tenantDb = $argv[1];
$body = json_decode($argv[2], true);
$chartestEncode = $argv[3] ?? '';
if ($chartestEncode !== '') {
    require_once __DIR__ . '/ConnectEncodingStream.php';
    ConnectEncodingStream::register(dirname(__DIR__, 3) . '/includes/connect.php', $chartestEncode);
}

$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REQUEST_URI'] = '/saldi/restapi/endpoints/v1/debitor/external-paid-invoices/';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'chartest';

// The posting it ends with (bogfor() and the sales invoice posting) opens ../temp/<db>/ and ../includes/ relative to
// the working directory, as the order page's posting does, so the runner works from debitor/ with temp/<db>/ made
// for it, as run_pos_card_posting.php does.
$tempDir = dirname(__DIR__, 3) . '/temp/' . $tenantDb;
$madeTempDir = !is_dir($tempDir) && mkdir($tempDir, 0700, true);
chdir(dirname(__DIR__, 3) . '/debitor');

include_once __DIR__ . '/../../../includes/db_query.php';
include_once __DIR__ . '/../../../includes/connect.php';
include_once __DIR__ . '/../../../includes/std_func.php';
include_once __DIR__ . '/../../../restapi/core/auth.php';

$connection = db_connect($sqhost, $squser, $sqpass, $tenantDb, __FILE__ . " linje " . __LINE__);
if (!$connection || !db_select_database($connection, $tenantDb)) {
    fwrite(STDERR, "could not connect to $tenantDb\n");
    exit(1);
}
$db = $tenantDb;
$regnaar = api_current_fiscal_year();

require_once __DIR__ . '/../../../restapi/services/ExternalPaidInvoiceImportService.php';
include_once __DIR__ . '/../../../includes/ordrefunc.php';

$service = new ExternalPaidInvoiceImportService();
ob_start(); // the endpoint drops what the legacy functions print
try {
    $answer = ['ok' => true, 'result' => $service->import($body, 'chartest')];
} catch (ApiException $exception) {
    $answer = ['ok' => false, 'status' => $exception->getStatusCode(), 'message' => $exception->getMessage()];
}
ob_end_clean();
if ($madeTempDir) {
    foreach (glob("$tempDir/*") ?: [] as $file) {
        unlink($file);
    }
    rmdir($tempDir);
}
echo "\n" . json_encode($answer, JSON_INVALID_UTF8_SUBSTITUTE) . "\n";
