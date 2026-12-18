<?php
// tests/characterization/bank_integration/support/run_status_icon_wanted.php
//
// Child-process runner for ebStatusIconWanted() (bank_integration/includes/auth_check_icon.php): whether the cash journal
// shows the bank status for a user id, read from the user's personal switch (settings bank_integration/show_status).
//
// argv: 1 = the user id ($bruger_id as includes/online.php sets it: a user of the ledger, or -1 for a ledger opened from
//           the admin list of ledgers)
//
// Prints one JSON line on stdout: wanted - what ebStatusIconWanted() returned.
//
// History:
// 20261217 CL/MMR SST-1102 Created for BankStatusSwitchAuditorTest.

if ($argc < 2) {
    fwrite(STDERR, "usage: php run_status_icon_wanted.php <user id>\n");
    exit(2);
}
require_once __DIR__ . '/../../../../bank_integration/includes/ebClient.php';
require_once __DIR__ . '/EbTestEnv.php';
ebTestConnect();
$bruger_id = (int) $argv[1];
require_once __DIR__ . '/../../../../bank_integration/includes/ebAccess.php';
require_once __DIR__ . '/../../../../bank_integration/includes/auth_check_icon.php';
fwrite(STDOUT, "\n" . json_encode(['wanted' => ebStatusIconWanted()]) . "\n");
