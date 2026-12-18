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
// Usage: php run_statement_invoices.php <tenant_db> <list|pdfs|pdfs-exit|pdfs-readonly> <konto_id> <from YYYY-MM-DD> <to YYYY-MM-DD> [ps2pdf]
//   pdfs-exit makes the PDFs and ends the request with exit, as a mailer does on a failed delivery, and prints
//   the folder it left to the shutdown cleanup. pdfs-readonly is pdfs with umask 0277, so the statement's folder
//   is made without write access and no invoice's subfolder can be made in it. [ps2pdf] replaces the converter (a test double).
//
// Prints a single JSON object on the LAST line of stdout:
//   list: {"invoices": [...]}  pdfs: {"files": [{name, fakturanr, pdf}], "failed": [...], "mails": [...], what was kept and left}
//
// History:
// 20261217 CL/MMR SD-916: created.
// 20261217 CL/MMR SD-916 Codex round 1: pdfs mode also reports a waiting print, the session print batch, the language and leftover folders.
// 20261217 CL/MMR SD-916 Codex round 2: mode pdfs-exit and a converter test double.
// 20261218 CL/MMR SD-916 Mode pdfs-readonly: the invoices' subfolders cannot be made (CodeRabbit).

if ($argc < 6) {
    fwrite(STDERR, "usage: php run_statement_invoices.php <tenant_db> <list|pdfs> <konto_id> <from> <to>\n");
    exit(2);
}
$tenantDb = $argv[1];
$mode = $argv[2];
$accountId = (int)$argv[3];
$fromDate = $argv[4];
$toDate = $argv[5];
if (!preg_match('/^[a-z0-9_]+$/', $tenantDb) || !in_array($mode, array('list', 'pdfs', 'pdfs-exit', 'pdfs-readonly'), true)) {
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
if (isset($argv[6]) && $argv[6] !== '') {
    $ps2pdf = $argv[6];
}
$charset = 'UTF-8';
$formularsprog = 'runner-language';

ob_start();
if ($mode === 'pdfs-exit') {
    $made = statementInvoicePdfs($accountId, $fromDate, $toDate);
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    fwrite(STDOUT, json_encode(array('folder' => $made['folder'] ? realpath($made['folder']) : null)) . "\n");
    exit(0);
}
if ($mode === 'list') {
    $result = array('invoices' => statementOpenInvoices($accountId, $fromDate, $toDate));
} else {
    // A print waiting in the user's print folder and a print batch in the session must survive (Codex round 1).
    $printDir = "../temp/$db/" . abs($bruger_id);
    if (!is_dir($printDir)) {
        mkdir($printDir, 0700, true);
    }
    file_put_contents("$printDir/pending-batch.ps", "%!PS pending\n");
    $_SESSION['printBatch'] = array('file' => 'pending', 'documents' => array());
    $previousUmask = ($mode === 'pdfs-readonly') ? umask(0277) : null;
    $made = statementInvoicePdfs($accountId, $fromDate, $toDate);
    if ($previousUmask !== null) {
        umask($previousUmask);
    }
    $pendingKept = is_file("$printDir/pending-batch.ps");
    $batchKept = isset($_SESSION['printBatch']['file']) && $_SESSION['printBatch']['file'] === 'pending';
    if ($pendingKept) {
        unlink("$printDir/pending-batch.ps");
    }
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
        'pending_print_kept' => $pendingKept,
        'print_batch_kept' => $batchKept,
        'statement_folders_left' => count(glob("../temp/$db/kontoudtog_*") ?: array()),
        'language_kept' => $formularsprog === 'runner-language',
        'mails' => $sentMails,
    );
}
ob_end_clean();
while (ob_get_level() > 0) {
    ob_end_clean();
}
fwrite(STDOUT, json_encode($result, JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
