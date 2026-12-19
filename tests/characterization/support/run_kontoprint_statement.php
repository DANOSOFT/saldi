<?php
// tests/characterization/support/run_kontoprint_statement.php
//
// Child-process runner for includes/formfunk.php kontoprint() when it mails an account statement (SD-916).
//
// kontoprint() writes PostScript under temp/<db>/, converts it with $ps2pdf and calls send_mails().
// send_mails() is replaced by a recorder before formfunk.php loads, so every mail kontoprint() would send is
// captured here with its attachments and nothing leaves the machine. Each account runs as its own call, as
// debitor/mail_kontoudtog.php does for each recipient.
//
// Usage: php run_kontoprint_statement.php <tenant_db> <ticked|plain> <ps2pdf> <email> <kontonr> [<kontonr> ...]
//   ticked: «Vedhæft åbne fakturaer» is ticked; one small invoice PDF goes along as the invoice attachment.
//   plain:  the box is not ticked (kontoprint() without the 8th argument, as before SD-916).
//
// Prints a single JSON object on the LAST line of stdout: {"accounts": [{kontonr, returned, mails}], "folders_left"}.
//
// History:
// 20261217 CL/MMR SD-916 Codex round 3: created.

if ($argc < 6) {
    fwrite(STDERR, "usage: php run_kontoprint_statement.php <tenant_db> <ticked|plain> <ps2pdf> <email> <kontonr> ...\n");
    exit(2);
}
$tenantDb = $argv[1];
$mode = $argv[2];
$converter = $argv[3];
$recipient = $argv[4];
$accountNumbers = array_slice($argv, 5);
if (!preg_match('/^[a-z0-9_]+$/', $tenantDb) || !in_array($mode, array('ticked', 'plain'), true)) {
    fwrite(STDERR, "unknown tenant name or mode\n");
    exit(2);
}

$sentMails = array();
function send_mails($ordre_id, $filnavn, $email, $mailsprog, $form_nr, $subjekt, $mailtext, $mailbilag, $mailnr, $extraAttachments = null)
{
    global $sentMails;
    $sentMails[] = array(
        'email' => $email,
        'file' => basename($filnavn),
        'file_bytes' => is_file($filnavn) ? filesize($filnavn) : -1,
        'extra' => array_column((array)$extraAttachments, 'name'),
    );
    return "Mail sent to $email";
}

require __DIR__ . '/bootstrap_ordrefunc.php';
include __DIR__ . '/../../../includes/forfaldsdag.php';
include __DIR__ . '/../../../includes/formfunk.php';
error_reporting(E_ALL);

if (!is_dir("../temp/$db")) {
    mkdir("../temp/$db", 0700, true);
}
$ps2pdf = $converter;
$pdftk = '';
$charset = 'UTF-8';
$formularsprog = 'dansk';

$invoiceDir = "../temp/$db/kontoudtog_runner_" . getmypid();
mkdir($invoiceDir, 0700);
file_put_contents("$invoiceDir/fakt1.pdf", "%PDF-1.4 runner invoice\n");
$invoice = array(array('path' => "$invoiceDir/fakt1.pdf", 'name' => 'fakt1.pdf', 'fakturanr' => '1'));

$accounts = array();
foreach ($accountNumbers as $accountNo) {
    $sentMails = array();
    ob_start();
    if ($mode === 'ticked') {
        $returned = kontoprint($accountNo, $accountNo, '01-01-2026', '31-12-2026', 'D', $recipient, 'Dansk', $invoice);
    } else {
        $returned = kontoprint($accountNo, $accountNo, '01-01-2026', '31-12-2026', 'D', $recipient);
    }
    ob_end_clean();
    $accounts[] = array('kontonr' => $accountNo, 'returned' => $returned, 'mails' => $sentMails);
}
unlink("$invoiceDir/fakt1.pdf");
rmdir($invoiceDir);

while (ob_get_level() > 0) {
    ob_end_clean();
}
fwrite(STDOUT, json_encode(array('accounts' => $accounts), JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
