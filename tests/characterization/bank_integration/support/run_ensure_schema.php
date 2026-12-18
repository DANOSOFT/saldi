<?php
// tests/characterization/bank_integration/support/run_ensure_schema.php
//
// Child-process runner that creates the Enable Banking tables in the test database (SALDI_EB_TEST_DB), as
// includes/betweenUpdates.php does at a ledger's first login, so the settings section sees a ready schema.
//
// Prints one JSON line on stdout: ready - what ebSchemaReady() returns afterwards.
//
// History:
// 20261217 CL/MMR SST-1102 Created for BankStatusSwitchAuditorTest.

require_once __DIR__ . '/../../../../bank_integration/includes/ebClient.php';
require_once __DIR__ . '/EbTestEnv.php';
ebTestConnect();
require_once __DIR__ . '/../../../../includes/opdat_func/ebSchemaInstall.php';
ebEnsureSchema();
fwrite(STDOUT, "\n" . json_encode(['ready' => ebSchemaReady()]) . "\n");
