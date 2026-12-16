<?php
// tests/characterization/support/run_save_receipt.php
//
// Child-process runner for debitor/payments/save_receipt.php, the endpoint the card terminal pages
// (flatpay.php, lane3000.php, vibrant.php) POST the terminal's answer to. It writes the receipt files
// in temp/<db>/ and, through print_receipt.php, the till's print file receipt_<kasse>.txt.
//
// The script starts a session and includes connect/online at top level, so it runs as a child
// process with a fabricated session that CharacterizationEnv seeded in `online`.
//
// argv: 1 = session id (must match the seeded online row)
//       2 = the JSON request body, read by the script from php://input
//
// Prints one JSON line on stdout:
//   status - the HTTP status the script set; 200 when it set none, as a web server answers
//   body   - what it printed
// PHP warnings and notices go to stderr as "path:line: message", so a test can show them.
//
// History:
// 20261214 CL/MMR SST-1142 Created for SaveReceiptStorageTest.

if ($argc < 3) {
    fwrite(STDERR, "usage: php run_save_receipt.php <session_id> <json body>\n");
    exit(2);
}
$chartestSessionId = $argv[1];
$chartestBody = $argv[2];

require_once __DIR__ . '/ChartestRequestBody.php';

error_reporting(E_ALL);
$chartestRoot = dirname(__DIR__, 3) . '/';
set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline) use ($chartestRoot): bool {
    if (error_reporting() & $errno) {
        $file = str_starts_with($errfile, $chartestRoot) ? substr($errfile, strlen($chartestRoot)) : $errfile;
        fwrite(STDERR, "$file:$errline: $errstr\n"); // off stdout, where the JSON line goes
    }
    return true;
});

$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REQUEST_URI'] = '/saldi/debitor/payments/save_receipt.php';
$_SERVER['PHP_SELF'] = '/saldi/debitor/payments/save_receipt.php';
$_SERVER['SCRIPT_NAME'] = '/saldi/debitor/payments/save_receipt.php';
$_SERVER['SCRIPT_FILENAME'] = dirname(__DIR__, 3) . '/debitor/payments/save_receipt.php';
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['SERVER_NAME'] = 'localhost';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'chartest';
$_SERVER['CONTENT_TYPE'] = 'application/json'; // the terminal pages send it, so online.php prints no page styles
$_GET = [];
$_POST = [];
$_REQUEST = [];
$_COOKIE['saldi_pos'] = '1';
ChartestRequestBody::register($chartestBody);

ini_set('session.save_path', sys_get_temp_dir());
session_id($chartestSessionId);

chdir(dirname(__DIR__, 3) . '/debitor/payments'); // the script uses ../../includes/... relative includes

ob_start();
$chartestLevel = ob_get_level();
$chartestReport = static function () use ($chartestLevel): void {
    while (ob_get_level() > $chartestLevel) {
        ob_end_flush();
    }
    $body = (string) ob_get_clean();
    if (getenv('SALDI_CHAR_DEBUG')) {
        fwrite(STDERR, $body . "\n");
    }
    $status = http_response_code();
    fwrite(STDOUT, "\n" . json_encode(['status' => $status === false ? 200 : $status, 'body' => $body], JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
};
// Registered from a shutdown function, so it runs after the ones the script registers (includes/errorReport.php).
register_shutdown_function(static function () use ($chartestReport): void {
    register_shutdown_function($chartestReport);
});
include __DIR__ . '/../../../debitor/payments/save_receipt.php';
