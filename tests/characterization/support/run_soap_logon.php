<?php
// tests/characterization/support/run_soap_logon.php
//
// Child-process runner for the SOAP logon function, soapserver/logon.php.
//
// The file defines logon() and then answers the SOAP request itself
// (new SoapServer(...)->handle()). The runner reads the file, keeps
// everything above the SoapServer lines, defines logon() from it and calls
// it the way the SOAP server would, with the client's string
// "<regnskab>\t<brugernavn>\t<password>". The soap extension is not needed.
// __DIR__ and __FILE__ in that code are set to the file's own path.
//
// argv: 1 = session id to log on with
//       2 = JSON array [regnskab, brugernavn, password]
//
// Prints one JSON line on stdout:
//   returned - what logon() returned, or null when the request ended before it returned
//   output   - what was printed on the way (an error box, for instance)
//   warnings - the PHP warnings and notices raised on the way
//
// History:
// 20261215 CL/MMR MB-232 Created for SoapLogonTest.

if ($argc < 3) {
    fwrite(STDERR, "usage: php run_soap_logon.php <session id> <json [regnskab, brugernavn, password]>\n");
    exit(2);
}
$chartestSessionId = $argv[1];
$chartestParts = json_decode($argv[2], true);
if (!is_array($chartestParts) || count($chartestParts) !== 3) {
    fwrite(STDERR, "argument 2 must be a JSON array of three strings\n");
    exit(2);
}

$GLOBALS['chartestWarnings'] = [];
$GLOBALS['chartestReturned'] = null;
error_reporting(E_ALL);
set_error_handler(static function (int $errno, string $errstr, string $errfile = '', int $errline = 0): bool {
    $GLOBALS['chartestWarnings'][] = $errstr . ' (' . basename($errfile) . ':' . $errline . ')';
    return true; // keep the legacy code's warnings off stdout
});

$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REQUEST_URI'] = '/saldi/soapserver/logon.php';
$_SERVER['PHP_SELF'] = '/saldi/soapserver/logon.php';
$_SERVER['SCRIPT_NAME'] = '/saldi/soapserver/logon.php';
$_SERVER['SCRIPT_FILENAME'] = dirname(__DIR__, 3) . '/soapserver/logon.php';
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['SERVER_NAME'] = 'localhost';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'chartest';
$_GET = [];
$_POST = [];
$_REQUEST = [];

ini_set('session.save_path', sys_get_temp_dir());
ini_set('session.use_cookies', '0');
session_id($chartestSessionId);

chdir(dirname(__DIR__, 3) . '/soapserver'); // the file uses ../includes/... relative includes

ob_start();
$chartestLevel = ob_get_level();
$chartestReport = static function () use ($chartestLevel): void {
    while (ob_get_level() > $chartestLevel) {
        ob_end_flush();
    }
    $output = (string) ob_get_clean();
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy(); // leaves no session file behind in the temp directory
    }
    fwrite(STDOUT, "\n" . json_encode([
        'returned' => $GLOBALS['chartestReturned'],
        'output' => $output,
        'warnings' => $GLOBALS['chartestWarnings'],
    ], JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
};
// Registered from a shutdown function, so it runs after any the includes register.
register_shutdown_function(static function () use ($chartestReport): void {
    register_shutdown_function($chartestReport);
});

$chartestSource = (string) file_get_contents(dirname(__DIR__, 3) . '/soapserver/logon.php');
$chartestCut = strpos($chartestSource, '$server = new SoapServer');
if ($chartestCut === false || strpos($chartestSource, 'function logon(') === false) {
    fwrite(STDERR, "soapserver/logon.php no longer has logon() above its SoapServer lines\n");
    exit(2);
}
$chartestCode = substr($chartestSource, 0, $chartestCut);
$chartestCode = (string) preg_replace('/^<\?php/', '', $chartestCode);
// eval() code has the runner's __DIR__ and __FILE__; give it the file's own, as when the SOAP server runs it.
$chartestCode = str_replace(
    ['__DIR__', '__FILE__'],
    [var_export(dirname(__DIR__, 3) . '/soapserver', true), var_export(dirname(__DIR__, 3) . '/soapserver/logon.php', true)],
    $chartestCode
);
eval($chartestCode);

$GLOBALS['chartestReturned'] = logon(implode(chr(9), array_map('strval', $chartestParts)));
