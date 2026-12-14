<?php
// tests/characterization/support/run_mysale_page.php
//
// Child-process runner for the Mit salg page, mysale/mysale.php, as the
// customer's browser opens it: a GET with a session cookie. Also for its
// "Mine bookinger" page, mysale/mybooking.php, which looks the regnskab up
// from the link in ?id=.
//
// The page starts the session itself and signs the customer in by writing to
// it (mySaleSignIn()), so this runner reports what the session holds when the
// page is done, next to what it printed. The page ends with exit() on several
// branches, so the result is printed from a shutdown function, and the session
// is removed again after that.
//
// argv: 1 = query string, e.g. "tmpcode=<hex of email|code>"
//       2 = the session id, sent as the session cookie
//       3 = optional page in mysale/, mysale.php (the default) or
//           mybooking.php
//       4 = optional form body, e.g. "email=...&pw=...&resetPW=Glemt+kode":
//           the page is then POSTed to, as the password form does.
//
// The page runs in mysale/ of the checkout. With CHARTEST_MYSALE_CWD set to a
// directory, it runs there instead: a test's private copy whose ../temp/ is its
// own, so what the page writes there (temp/.ht_MyTmpPass, the "Glemt kode"
// codes) never touches the checkout's file or another test process's.
//
// No mail can leave: a stand-in PHPMailer class is loaded before the page. It
// records what the page sends and answers that it was sent, and the page
// loads the legacy ../phpmailer/class.phpmailer.php only when the class is not
// there yet. Code that requires the file anyway (an older mysale.php) stops
// there: a missing file is caught (mail_stop), and an installed one cannot
// declare the class a second time.
//
// Prints one JSON line on stdout:
//   html    - what the page printed
//   session - what the session held after the page
//   db      - the page's $db when it is done: for mybooking.php the
//             regnskab it found for the link (null for none)
//   mails   - what the page sent: list of {to, subject, body}
//   mail_stop - true when the page required the legacy PHPMailer file itself
//             and the run stopped there
//   diagnostics - the PHP warnings, notices and deprecations the run raised,
//             as "<type> <message> at <file>:<line>" (kept off stdout)
//
// History:
// 20261105 CL/LH Created for PublicBookingReadsTest (the temporary-code sign-in).
// 20261105 CL/LH An optional third argument runs mysale/mybooking.php instead, and the output has the page's $db (PublicBookingReadsTest: a quote in the link).
// 20261214 CL/MMR MB-210: An optional fourth argument POSTs a form body (MySaleForgotCodeTest: "Glemt kode").
//                 A stand-in PHPMailer records the page's mail, and the output lists the mails and the PHP diagnostics of the run.
//                 CHARTEST_MYSALE_CWD runs the page in a test's private copy of mysale/, with its own temp/.

if ($argc < 3 || $argv[2] === '' || !in_array($argv[3] ?? 'mysale.php', ['mysale.php', 'mybooking.php'], true)) {
    fwrite(STDERR, "usage: php run_mysale_page.php <query string> <session id> [mysale.php|mybooking.php] [form body]\n");
    exit(2);
}
$chartestQuery = $argv[1];
$chartestSessionId = $argv[2];
$chartestPage = $argv[3] ?? 'mysale.php';
$chartestBody = $argv[4] ?? null;

error_reporting(E_ALL);
$chartestDiagnostics = [];
set_error_handler(static function (int $type, string $message, string $file = '', int $line = 0) use (&$chartestDiagnostics): bool {
    $chartestDiagnostics[] = $type . ' ' . $message . ' at ' . $file . ':' . $line;
    return true; // keep the legacy page's warnings off stdout; they are reported in the JSON
});

$_SERVER['REQUEST_METHOD'] = $chartestBody === null ? 'GET' : 'POST';
$_SERVER['REQUEST_URI'] = '/saldi/mysale/' . $chartestPage . '?' . $chartestQuery;
$_SERVER['PHP_SELF'] = '/saldi/mysale/' . $chartestPage;
$_SERVER['SCRIPT_NAME'] = '/saldi/mysale/' . $chartestPage;
$_SERVER['SCRIPT_FILENAME'] = realpath(__DIR__ . '/../../../mysale') . '/' . $chartestPage;
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['SERVER_NAME'] = 'localhost';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'chartest';
parse_str($chartestQuery, $_GET);
$_POST = [];
if ($chartestBody !== null) {
    parse_str($chartestBody, $_POST);
}
require_once __DIR__ . '/LegacyPhpMailerStandIn.php';
$_REQUEST = $_GET + $_POST;
session_id($chartestSessionId); // the page's own session_start() opens this session
$_COOKIE[session_name()] = $chartestSessionId;

$chartestCwd = (string) getenv('CHARTEST_MYSALE_CWD');
// the page uses ../includes/... and ../temp/... relative paths; it never runs from anywhere but the directory asked for
if (!chdir($chartestCwd !== '' ? $chartestCwd : __DIR__ . '/../../../mysale')) {
    fwrite(STDERR, "run_mysale_page.php: cannot enter the page's directory" . ($chartestCwd !== '' ? ' (CHARTEST_MYSALE_CWD)' : '') . "\n");
    exit(2);
}

ob_start();
$chartestLevel = ob_get_level();
$chartestMailStop = false;
$chartestReport = static function () use ($chartestLevel, $chartestSessionId, &$chartestMailStop, &$chartestDiagnostics): void {
    while (ob_get_level() > $chartestLevel) {
        ob_end_flush();
    }
    $html = (string) ob_get_clean();
    if (getenv('SALDI_CHAR_DEBUG')) {
        fwrite(STDERR, $html . "\n");
    }
    $session = session_status() === PHP_SESSION_ACTIVE ? $_SESSION : null;
    fwrite(STDOUT, "\n" . json_encode(['html' => $html, 'session' => $session, 'db' => $GLOBALS['db'] ?? null, 'mails' => PHPMailer::$sent, 'mail_stop' => $chartestMailStop, 'diagnostics' => $chartestDiagnostics], JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
    if (session_status() === PHP_SESSION_ACTIVE) { // leave no session file behind
        session_destroy();
    } else {
        session_id($chartestSessionId);
        @session_start();
        session_destroy();
    }
};
// Registered from a shutdown function, so it runs after any the page's includes register.
register_shutdown_function(static function () use ($chartestReport): void {
    register_shutdown_function($chartestReport);
});
try {
    include __DIR__ . '/../../../mysale/' . $chartestPage;
} catch (Error $chartestError) {
    if (!str_contains($chartestError->getMessage(), "class.phpmailer.php'")) {
        throw $chartestError;
    }
    $chartestMailStop = true; // the page required the legacy PHPMailer itself; nothing was sent
}
