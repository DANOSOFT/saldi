<?php
// Child runner for PosCreateCustomerPageTest (SD-844 K31): includes the real debitor/posCreateCustomer.php
// the way the till's create form reaches it, with a session row in the master's online table for the test
// tenant and the form tokens this session was given. The output is written to a file, also when the page
// exit()s, as in run_varekort.php.
//   php run_pos_create_customer_page.php <test_db> '<request json {method, post: {...}, tokens: [...]}>' <output file>

if ($argc < 4) {
    fwrite(STDERR, "usage: php run_pos_create_customer_page.php <test_db> '<request json>' <output file>\n");
    exit(2);
}
[, $testDb, $request, $outputFile] = $argv;
$request = json_decode($request, true, 512, JSON_THROW_ON_ERROR);

require_once __DIR__ . '/ShopifyEnv.php';
ShopifyEnv::assertSafeTestDb($testDb);
ini_set('display_errors', 'stderr'); // the page's output is the page

$sessionId = substr(hash('sha256', "sd844k31:$testDb"), 0, 32);
$master = ShopifyEnv::connect(ShopifyEnv::masterDb());
ShopifyEnv::rows($master, 'DELETE FROM online WHERE session_id = $1', [$sessionId]);
ShopifyEnv::rows($master, "INSERT INTO online (session_id, brugernavn, db, dbuser, rettigheder, regnskabsaar, logtime, revisor, language_id)
    VALUES ($1, 'admin', $2, $3, '1111111111111111', 1, $4, false, 0)", [$sessionId, $testDb, ShopifyEnv::pgUser(), (string)time()]);
pg_close($master);

$_SERVER['REQUEST_URI'] = $_SERVER['PHP_SELF'] = '/saldi/debitor/posCreateCustomer.php';
$_SERVER['HTTP_HOST'] = 'sd844.local';
$_SERVER['HTTPS'] = '';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'sd844';
$_SERVER['REQUEST_METHOD'] = $request['method'] ?? 'POST';
$_GET = [];
$_POST = $request['post'] ?? [];
ini_set('session.save_path', sys_get_temp_dir());
session_id($sessionId);
session_start();
// the tokens the lookup's create form gave this session (pos_customer_create_token())
$_SESSION['pos_create_tokens'] = $request['tokens'] ?? [];

chdir(ShopifyEnv::repoRoot() . '/debitor');
ob_start();
register_shutdown_function(static function () use ($outputFile, $sessionId): void {
    file_put_contents($outputFile, (string)ob_get_clean());
    session_destroy();
    $master = ShopifyEnv::connect(ShopifyEnv::masterDb());
    ShopifyEnv::rows($master, 'DELETE FROM online WHERE session_id = $1', [$sessionId]);
    fwrite(STDOUT, "K31_PAGE_DONE\n");
});
include 'posCreateCustomer.php';
