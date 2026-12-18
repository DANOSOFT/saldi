<?php
// tests/characterization/support/run_order_header.php
//
// Child runner that draws the sales order header, sidehoved() in includes/ordrefunc.php, for one order with the
// returside a caller hands it, in the given menu layout. finans/ordre.php passes its returside straight from the
// request, so the header must refuse unsafe targets itself.
//
// argv: 1 = tenant database, 2 = order id, 3 = returside, 4 = menu (S or T)
// Prints one JSON line on stdout: html - what the header printed.
//
// History:
// 20261215 CL/SS SST-821 Created for KassesporPrintReturnTest (the top-menu Tilbage and an unsafe returside).

if ($argc !== 5) {
    fwrite(STDERR, "usage: php run_order_header.php <tenant db> <order id> <returside> <menu>\n");
    exit(2);
}
[, $tenantDb, $orderId, $headerReturside, $headerMenu] = $argv;

require __DIR__ . '/bootstrap_ordrefunc.php';
ob_end_clean();

chdir(dirname(__DIR__, 3) . '/debitor');
$menu = $headerMenu;
$sprog_id = 1;
$popup = '';
ob_start();
sidehoved((int)$orderId, $headerReturside, '', '', 'Kundeordre');
fwrite(STDOUT, "\n" . json_encode(['html' => (string)ob_get_clean()], JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
