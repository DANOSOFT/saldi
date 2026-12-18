<?php
// tests/characterization/support/run_debitor_order_page_dfm.php
//
// The sales order page, as run_debitor_order_page.php opens it, with a fake transport for Danske Fragtmænd (DFM)
// in place of cURL: the real debitor/func/dfm_consignment.php runs, and no request can leave the machine.
// Start it with cURL's functions disabled (PHP 8 lets userland code replace disabled functions):
//
//   php -d disable_functions=curl_init,curl_setopt,curl_exec,curl_getinfo run_debitor_order_page_dfm.php \
//       <transport dir> <query string> <session id> [body]
//
// The transport dir holds:
//   answer    - what DFM answers a consignment: 201 (with a new consignment number) or another HTTP status, e.g. 401
//   delay     - optional: seconds a consignment takes (a slow DFM, so two requests overlap)
//   calls.log - written here: one line per request the page sends, its URL
// The token request is answered with a made-up token.
//
// History:
// 20261217 CL/MMR SST-1083 Created for DfmConsignmentOnceTest.

if (function_exists('curl_init')) {
    throw new RuntimeException('Run this runner with cURL\'s functions disabled');
}
foreach (['CURLOPT_URL' => 10002, 'CURLOPT_SSL_VERIFYPEER' => 64, 'CURLOPT_RETURNTRANSFER' => 19913, 'CURLOPT_POST' => 47,
    'CURLOPT_POSTFIELDS' => 10015, 'CURLOPT_HTTPHEADER' => 10023, 'CURLOPT_CUSTOMREQUEST' => 10036, 'CURLOPT_ENCODING' => 10102,
    'CURLINFO_HTTP_CODE' => 2097154] as $chartestConstant => $chartestValue) {
    if (!defined($chartestConstant)) {
        define($chartestConstant, $chartestValue); // cURL not loaded at all: the constants the DFM code uses
    }
}

$chartestDfmDir = (string)($argv[1] ?? '');
if (!is_dir($chartestDfmDir)) {
    fwrite(STDERR, "usage: php run_debitor_order_page_dfm.php <transport dir> <query string> <session_id> [body]\n");
    exit(2);
}
array_splice($argv, 1, 1);
$argc = count($argv);

// Declared in a block, not at the top level, where PHP would declare them before the check above runs.
if (!function_exists('curl_init')) {
    /** A handle: the URL and the answer's status. */
    function curl_init($url = null)
    {
        return (object)['url' => (string)$url, 'code' => 0];
    }

    function curl_setopt($handle, $option, $value)
    {
        if ($option === CURLOPT_URL) {
            $handle->url = (string)$value;
        }
        return true;
    }

    function curl_exec($handle)
    {
        $dir = $GLOBALS['chartestDfmDir'];
        file_put_contents("$dir/calls.log", $handle->url . "\n", FILE_APPEND | LOCK_EX);
        if (str_contains($handle->url, '/oauth2/token')) {
            $handle->code = 200;
            return json_encode(['access_token' => 'made-up-token', 'token_type' => 'Bearer', 'expires_in' => 3600, 'resource' => 'fake',
                'refresh_token' => 'made-up-refresh', 'refresh_token_expires_in' => 3600, 'id_token' => 'made-up-id']);
        }
        $delay = is_file("$dir/delay") ? (int)file_get_contents("$dir/delay") : 0;
        if ($delay > 0) {
            sleep($delay);
        }
        $handle->code = (int)trim((string)file_get_contents("$dir/answer"));
        if ($handle->code === 201) {
            return json_encode(['ConsignmentNumber' => 'T' . getmypid() . substr((string)hrtime(true), -6)]);
        }
        return json_encode(['Message' => 'made-up error']);
    }

    function curl_getinfo($handle, $option = null)
    {
        return $option === null ? ['http_code' => $handle->code] : $handle->code;
    }
}

require __DIR__ . '/run_debitor_order_page.php';
