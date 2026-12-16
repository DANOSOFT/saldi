<?php
// tests/characterization/support/run_oioubl_document.php
//
// Child-process runner for the OIOUBL invoice document: oioubldoc_faktura() in includes/oioublfunk.php
// (debitor/oioubl_dok.php, ret_genfakt.php). It reads the tenant through the db_* functions, so it runs here on the
// session-less ordrefunc bootstrap.
//
// Usage: php run_oioubl_document.php <ordre_id> <faktura|kreditnota> <tenant_db>
//
// Prints a single JSON object on the LAST line of stdout: {"document": "<the XML the function returned>"}.
//
// History:
// 20261216 CL/SZ MB-234 Created.

if ($argc < 4) {
    fwrite(STDERR, "usage: php run_oioubl_document.php <ordre_id> <faktura|kreditnota> <tenant_db>\n");
    exit(2);
}
$ordreId = (int)$argv[1];
$doktype = $argv[2];
$tenantDb = $argv[3];

require __DIR__ . '/bootstrap_ordrefunc.php';
include __DIR__ . '/../../../includes/oioublfunk.php';
$document = oioubldoc_faktura($ordreId, $doktype, '');

while (ob_get_level() > 0) {
    ob_end_clean();
}
fwrite(STDOUT, json_encode(array('document' => $document), JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
