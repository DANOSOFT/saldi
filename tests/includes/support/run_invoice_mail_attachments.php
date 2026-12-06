<?php
// 20261206 CDX/ASR Run the actual mail function in disposable storage with database and transport doubles.
// 20261206 CDX/ASR Exercise mixed recipients and continuation after scheduled SMTP failure.

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
$scenario = $argv[1];
$repo = dirname(__DIR__, 3);
$fixture = sys_get_temp_dir() . '/saldi-mail-attachments-' . bin2hex(random_bytes(8));
mkdir($fixture, 0700);
register_shutdown_function(static function () use ($fixture): void {
    chdir(sys_get_temp_dir());
    $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($entries as $entry) {
        if ($entry->isDir()) {
            rmdir($entry->getPathname());
        } else {
            unlink($entry->getPathname());
        }
    }
    rmdir($fixture);
});
foreach (['app/debitor', 'app/includes/formFuncIncludes', 'app/includes/stdFunc', 'app/temp/tenant', 'app/bilag/tenant/bilag/ordrer', 'app/documents/tenant/orders', 'vendor'] as $directory) {
    mkdir($fixture . '/' . $directory, 0700, true);
}
copy($repo . '/includes/formFuncIncludes/sendMail.php', $fixture . '/app/includes/formFuncIncludes/sendMail.php');
copy($repo . '/includes/stdFunc/serverMailSender.php', $fixture . '/app/includes/stdFunc/serverMailSender.php');
copy(__DIR__ . '/invoiceMailTransport.php', $fixture . '/vendor/autoload.php');
file_put_contents($fixture . '/app/temp/tenant/invoice.pdf', 'invoice contents');
if ($scenario === 'local' || $scenario === 'local-named') {
    $name = $scenario === 'local' ? 'bilag_42' : 'bilag_42_extra.pdf';
    file_put_contents($fixture . '/app/bilag/tenant/bilag/ordrer/' . $name, 'extra contents');
} elseif ($scenario === 'documents') {
    file_put_contents($fixture . '/app/documents/tenant/orders/extra.pdf', 'extra contents');
} elseif ($scenario === 'prepared') {
    file_put_contents($fixture . '/app/temp/tenant/extra.pdf', 'extra contents');
}

/** Return isolated query results; unexpected queries fail instead of accessing any database. */
function db_select(string $sql, string $source): ArrayIterator
{
    global $scenario;
    if (str_starts_with($sql, 'select mail_bilag,')) {
        return new ArrayIterator([['mail_bilag'=>'', 'lev_addr1'=>'', 'lev_postnr'=>'', 'lev_bynavn'=>'', 'sag_id'=>0]]);
    }
    if (str_contains($sql, 'from formularer')) {
        return new ArrayIterator([]);
    }
    if (str_contains($sql, 'from settings')) {
        return new ArrayIterator([['var_value'=>'']]);
    }
    if (str_contains($sql, "from adresser where art='S'")) {
        return new ArrayIterator([['email'=>'company@example.com', 'firmanavn'=>'Test Company', 'felt_1'=>'', 'felt_2'=>'', 'felt_3'=>'', 'felt_4'=>'', 'mailfakt'=>'']]);
    }
    if (str_contains($sql, 'FROM documents')) {
        return new ArrayIterator($scenario === 'documents' ? [['filename'=>'extra.pdf', 'filepath'=>'orders']] : []);
    }
    if (str_contains($sql, "art='bilag'")) {
        return new ArrayIterator(str_starts_with($scenario, 'local') ? [['box6'=>'on']] : ($scenario === 'absent' ? [] : [['box6'=>'']]));
    }
    if (str_contains($sql, "art='FTP'")) {
        return new ArrayIterator($scenario === 'absent' ? [] : [['box1'=>$scenario === 'blank-host' ? '  ' : null, 'box2'=>null, 'box3'=>null, 'box4'=>null]]);
    }
    throw new RuntimeException('Unexpected query: ' . $sql);
}

/** Advance a database double exactly once per fetched row. */
function db_fetch_array(ArrayIterator $rows): array|false
{
    if (!$rows->valid()) {
        return false;
    }
    $row = $rows->current();
    $rows->next();
    return $row;
}

/** Resolve the only UI label used by the mail result. */
function findtekst(string $key, int $language): string
{
    return 'Mail sent to';
}

$db = 'tenant';
$db_id = 1;
$charset = 'UTF-8';
$webservice = true;
$ansat_id = 0;
$bruger_id = 0;
$sprog_id = 1;
$formular = 4;
$formularsprog = 'Dansk';
$mailantal = 1;
$exec_path = '';
chdir($fixture . '/app/debitor');
require $fixture . '/app/includes/formFuncIncludes/sendMail.php';
ob_start();
$recipient = $scenario === 'mixed-recipients' ? 'first@example.com,second@example.com;third@example.com' : 'customer@example.com';
$error = '';
if ($scenario === 'smtp-failure') {
    require_once $fixture . '/vendor/autoload.php';
    PHPMailer\PHPMailer\PHPMailer::$failNext = true;
    $GLOBALS['reinvoicing_dispatch_id'] = 41;
    try {
        send_mails(41, '../temp/tenant/invoice.pdf', $recipient, 'Dansk', 4, 'Invoice', 'Invoice attached', '', 1);
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    }
    $GLOBALS['reinvoicing_dispatch_id'] = 42;
}
$result = send_mails(42, '../temp/tenant/invoice.pdf', $recipient, 'Dansk', 4, 'Invoice', 'Invoice attached', $scenario === 'prepared' ? 'extra.pdf' : '', 1);
ob_end_clean();
print json_encode([
    'result'=>$result,
    'error'=>$error,
    'addresses'=>PHPMailer\PHPMailer\PHPMailer::$addresses,
    'messages'=>PHPMailer\PHPMailer\PHPMailer::$messages,
    'attachments'=>PHPMailer\PHPMailer\PHPMailer::$attachments,
    'ftp_files'=>glob($fixture . '/app/temp/tenant/ftp*'),
], JSON_THROW_ON_ERROR);
