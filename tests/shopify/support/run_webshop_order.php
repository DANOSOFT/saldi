<?php
// tests/shopify/support/run_webshop_order.php
//
// Child-process runner for orderIsWebshopOrder() (debitor/orderIncludes/webshopOrder.php):
// bootstraps the legacy database globals against one UUID-owned test tenant, includes the shipped
// file and prints a JSON list with the answer for each order id.
//   php run_webshop_order.php <test_db> <uuid> '<order ids json>'
//   php run_webshop_order.php <test_db> <uuid> ensure_schema
//   php run_webshop_order.php <test_db> <uuid> '<order ids json>' web
// With "web" it answers with orderIsShopifyWebOrder() instead, the check includes/formfunk.php prints by.
//
// History:
// 20261202 CL/SZ SD-892: created.
// 20261205 CL/SZ SD-901: the "web" mode runs orderIsShopifyWebOrder().

if ($argc < 4) {
    fwrite(STDERR, "usage: php run_webshop_order.php <test_db> <uuid> '<order ids json>' [web]|ensure_schema\n");
    exit(2);
}
[, $testDb, $uuid, $arg] = $argv;
$check = ($argv[4] ?? '') === 'web' ? 'orderIsShopifyWebOrder' : 'orderIsWebshopOrder';

require_once __DIR__ . '/../../characterization/support/database/TestDatabase.php';
if (!preg_match('/^t[a-f0-9]{22}_1$/', $testDb)) {
    throw new RuntimeException('The webshop order runner requires a UUID-owned test tenant');
}
$verified = TestDatabase::connect($testDb);
$identity = pg_fetch_assoc(TestDatabase::query($verified, 'SELECT uuid, state FROM public.saldi_phpunit_identity'));
pg_close($verified);
if (!$identity || $identity['uuid'] !== $uuid || $identity['state'] !== 'active') {
    throw new RuntimeException('The webshop order runner requires its parent fixture active ownership');
}
$repoRoot = dirname(__DIR__, 3);

// The legacy layer reads the request; without it every query warns.
$_SERVER['REQUEST_URI'] = $_SERVER['PHP_SELF'] = '/saldi/debitor/ordre.php';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
error_reporting(E_ALL & ~E_DEPRECATED);

$db_type = 'postgresql';
$db_encode = 'UTF8';
$brugernavn = 'sd892test';
$sqdb = TestDatabase::masterDb();
$db = $testDb;
$db_skriv_id = null;
$webservice = true;
$sprog_id = 1;
$regnaar = 1;

require_once $repoRoot . '/includes/db_query.php';
$connection = TestDatabase::connect($testDb);
require_once $repoRoot . '/includes/std_func.php';

if ($arg === 'ensure_schema') {
    require_once $repoRoot . '/includes/shopify/schema.php';
    if (!ensure_shopify_schema()) {
        throw new RuntimeException('Shopify schema installation failed');
    }
    echo json_encode(true);
    exit(0);
}

require_once $repoRoot . '/debitor/orderIncludes/webshopOrder.php';
$out = [];
foreach (json_decode($arg, true, 512, JSON_THROW_ON_ERROR) as $orderId) {
    $out[] = $check($orderId);
}
echo json_encode($out);
