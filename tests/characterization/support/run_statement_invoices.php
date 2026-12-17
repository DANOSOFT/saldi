<?php
// tests/characterization/support/run_statement_invoices.php
//
// Child-process runner for includes/formFuncIncludes/statementInvoices.php (SD-916): the open invoices
// and credit notes an account statement mail can carry, and their PDFs.
//
// statementInvoicePdfs() calls formularprint(), which prints HTML and writes files under temp/<db>/,
// so it runs here and not in the PHPUnit process. The bootstrap is the session-less one the other
// ordrefunc runners share. send_mails() is replaced by a recorder before formfunk.php loads, so no
// mail can leave the machine. $ps2pdf is the installation's program when the PHPUnit master has the
// setting, otherwise /usr/bin/ps2pdf.
//
// Usage: php run_statement_invoices.php <tenant_db> <list|pdfs> <konto_id> <from YYYY-MM-DD> <to YYYY-MM-DD>
//
// Prints a single JSON object on the LAST line of stdout:
//   list: {"invoices": [...]}  pdfs: {"files": [{name, fakturanr, pdf}], "failed": [...], "mails": [...]}
//
// History:
// 20261217 CL/MMR SD-916: created.

if ($argc < 6) {
    fwrite(STDERR, "usage: php run_statement_invoices.php <tenant_db> <list|pdfs> <konto_id> <from> <to>\n");
    exit(2);
}
$tenantDb = $argv[1];
$mode = $argv[2];
$accountId = (int)$argv[3];
$fromDate = $argv[4];
$toDate = $argv[5];
if (!preg_match('/^[a-z0-9_]+$/', $tenantDb) || !in_array($mode, array('list', 'pdfs'), true)) {
    fwrite(STDERR, "unknown tenant name or mode\n");
    exit(2);
}

$sentMails = array();
function send_mails($ordre_id, $filnavn, $email, $mailsprog, $form_nr, $subjekt, $mailtext, $mailbilag, $mailnr, $extraAttachments = array())
{
    global $sentMails;
    $sentMails[] = array('ordre_id' => $ordre_id, 'email' => $email, 'file' => basename($filnavn));
    return 'OK';
}

require __DIR__ . '/bootstrap_ordrefunc.php';
include __DIR__ . '/../../../includes/formfunk.php';
include __DIR__ . '/../../../includes/formFuncIncludes/statementInvoices.php';
error_reporting(E_ALL);

if (!is_dir("../temp/$db")) {
    mkdir("../temp/$db", 0700, true);
}
$r = db_fetch_array(db_select("select var_value from settings where var_name='ps2pdf'", __FILE__ . " linje " . __LINE__));
$ps2pdf = ($r && trim($r['var_value'])) ? trim($r['var_value']) : '/usr/bin/ps2pdf';
$charset = 'UTF-8';

ob_start();
if ($mode === 'list') {
    $result = array('invoices' => statementOpenInvoices($accountId, $fromDate, $toDate));
} else {
    $made = statementInvoicePdfs($accountId, $fromDate, $toDate);
    $files = array();
    foreach ($made['files'] as $file) {
        $files[] = array(
            'name' => $file['name'],
            'fakturanr' => $file['fakturanr'],
            'pdf' => substr((string)file_get_contents($file['path']), 0, 5) === '%PDF-',
        );
    }
    statementInvoiceCleanup($made['folder']);
    $result = array(
        'files' => $files,
        'failed' => $made['failed'],
        'folder_removed' => $made['folder'] === null || !is_dir($made['folder']),
        'mails' => $sentMails,
    );
}
ob_end_clean();
while (ob_get_level() > 0) {
    ob_end_clean();
}
fwrite(STDOUT, json_encode($result, JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
