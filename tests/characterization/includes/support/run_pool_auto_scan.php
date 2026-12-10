<?php
// tests/characterization/includes/support/run_pool_auto_scan.php
//
// Child-process runner for PoolAutoScanTest: drives the real entry points a document reaches the pool and Bilagsmatch through,
// with the invoice extraction service stubbed (invoiceExtractionApiDependencies, as tests/test_invoice_extraction_api.php does).
//
// argv: 1 = mode, 2 = session id (seeded in the master's online table), 3 = JSON options
//   sync     POST includes/poolFolderSync.php (options.post, options.cookie): the pool page's, the kassekladde's or Bilagsmatch's call
//   fetch    GET finans/kassekladde_includes/fetchbilagsmatch.php?kladde_id=options.kladde_id
//   extract  POST includes/docsIncludes/extractInvoiceHandler.php action=extract poolFile=options.file
//   move     includes/docsIncludes/moveDoc.php as documents.php includes it ("Flyt til pulje")
//   upload   poolUploadIngest() with AI scan off, as includes/documents.php calls it for a browser upload
//   cron     tools/poolAutoScan.php --db=<the test company>
//
// options.answers maps a document's base name to the stubbed service's answer: {"http_code": 200, "response": {...}}.
// Every call to the service is appended to options.calls (one base name per line).
// The last stdout line is a JSON object: {"output": <what the entry point printed>, "warnings": [...]}.
// poolFolderSync.php ends every buffer before it prints its answer, so in sync mode the answer is the first stdout line;
// in extract mode stdout is the handler's JSON answer alone.
//
// History:
// 20261130 CL/LH Created for PoolAutoScanTest.
// 20261210 LH Includes anchored on __DIR__ (include-paths guardrail).

if ($argc < 4) {
    fwrite(STDERR, "usage: php run_pool_auto_scan.php <mode> <session id> <json options>\n");
    exit(2);
}
$ptMode = $argv[1];
$ptSessionId = $argv[2];
$ptOptions = json_decode($argv[3], true) ?: [];
$ptRepo = dirname(__DIR__, 4);

error_reporting(E_ALL);
$ptWarnings = [];
set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline) use (&$ptWarnings): bool {
    if ((error_reporting() & $errno) && preg_match('#/(poolAutoScan|poolFolderSync|poolScanSchema|moveDoc|fetchbilagsmatch)\.php$#', $errfile)) {
        $ptWarnings[] = basename($errfile) . ":$errline: $errstr";
    }
    return true;
});

$GLOBALS['invoiceExtractionApiDependencies'] = [
    'key_resolver' => static fn() => 'test-key',
    'url_resolver' => static fn() => 'https://extract.invalid/invoice',
    'transport' => static function ($url, $headers, $body, $options) use ($ptOptions) {
        $request = json_decode($body, true);
        // extractInvoiceHandler.php and poolAutoScan.php name the request pool-<base name>-<time>
        $base = preg_replace('/^pool-(.*)-\d+$/', '$1', (string)($request['id'] ?? ''));
        file_put_contents($ptOptions['calls'], $base . "\n", FILE_APPEND);
        // The document is deleted while the service reads it, and another is uploaded under its name
        if (($ptOptions['replaceDuring'] ?? '') === $base) {
            $name = db_escape_string($base . '.pdf');
            db_modify("DELETE FROM pool_files WHERE filename = '$name'", 'run_pool_auto_scan');
            db_modify("INSERT INTO pool_files (filename, subject, file_date) VALUES ('$name', 'Ny', '2026-01-01')", 'run_pool_auto_scan');
        }
        $answer = $ptOptions['answers'][$base] ?? ['http_code' => 500, 'response' => ['status' => 'error']];
        // errno 28 is cURL's timeout
        return ['response' => json_encode($answer['response'] ?? null), 'http_code' => $answer['http_code'] ?? 0, 'error' => $answer['error'] ?? '', 'errno' => $answer['errno'] ?? 0];
    },
];

$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'chartest';
$_COOKIE = $ptOptions['cookie'] ?? [];
ini_set('session.save_path', sys_get_temp_dir());
session_id($ptSessionId);

/** Prints what the entry point printed and the warnings our files raised, as the runner's last line. */
function ptFinish(string $output, array $warnings): void
{
    fwrite(STDOUT, "\n" . json_encode(['output' => $output, 'warnings' => $warnings]) . "\n");
}

// extractInvoiceHandler.php prints its answer from its own shutdown function, which must see its buffer first:
// that mode's stdout is the handler's JSON alone
if ($ptMode !== 'extract') {
    ob_start();
    register_shutdown_function(static function () use (&$ptWarnings) {
        $output = '';
        while (ob_get_level() > 0) {
            $output = ob_get_clean() . $output;
        }
        ptFinish($output, $ptWarnings);
    });
}

switch ($ptMode) {
    case 'sync':
        $_SERVER['REQUEST_URI'] = '/saldi/includes/poolFolderSync.php';
        $_SERVER['PHP_SELF'] = '/saldi/includes/poolFolderSync.php';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = $ptOptions['post'] ?? [];
        chdir("$ptRepo/includes");
        include __DIR__ . '/../../../../includes/poolFolderSync.php';
        break;
    case 'fetch':
        $_SERVER['REQUEST_URI'] = '/saldi/finans/kassekladde_includes/fetchbilagsmatch.php';
        $_SERVER['PHP_SELF'] = '/saldi/finans/kassekladde_includes/fetchbilagsmatch.php';
        $_GET = ['kladde_id' => (string)$ptOptions['kladde_id'], 'dateRange' => '3', 'amountTolerance' => '1', 'includePosted' => '0'];
        chdir("$ptRepo/finans/kassekladde_includes");
        include __DIR__ . '/../../../../finans/kassekladde_includes/fetchbilagsmatch.php';
        break;
    case 'extract':
        $_SERVER['REQUEST_URI'] = '/saldi/includes/docsIncludes/extractInvoiceHandler.php';
        $_SERVER['PHP_SELF'] = '/saldi/includes/docsIncludes/extractInvoiceHandler.php';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['action' => 'extract', 'poolFile' => $ptOptions['file'], 'docFolder' => '../bilag'] + ($ptOptions['post'] ?? []);
        chdir("$ptRepo/includes/docsIncludes");
        include __DIR__ . '/../../../../includes/docsIncludes/extractInvoiceHandler.php';
        break;
    case 'move':
    case 'upload':
        $_SERVER['REQUEST_URI'] = '/saldi/includes/documents.php';
        $_SERVER['PHP_SELF'] = '/saldi/includes/documents.php';
        chdir("$ptRepo/includes");
        $header = 'nix';
        $bg = 'nix';
        $title = 'documents';
        // As documents.php starts: online.php finds the session's company by $s_id
        @session_start();
        $s_id = session_id();
        include __DIR__ . '/../../../../includes/connect.php';
        include __DIR__ . '/../../../../includes/online.php';
        include_once __DIR__ . '/../../../../includes/std_func.php';
        if ($ptMode === 'upload') {
            require_once __DIR__ . '/../../../../includes/docsIncludes/poolUpload.php';
            include_once __DIR__ . '/../../../../includes/docsIncludes/invoiceExtractionApi.php';
            $result = poolUploadIngest($ptOptions['source'], $ptOptions['name'], $ptOptions['pool'], false);
            ob_clean(); // the page styles online.php prints are not the answer
            print json_encode($result);
            break;
        }
        // The variables documents.php has set when it includes moveDoc.php
        $moveDoc = $ptOptions['moveDoc'];
        $source = 'kassekladde';
        $sourceId = (int)$ptOptions['sourceId'];
        $kladde_id = (int)$ptOptions['kladde_id'];
        $bilag = 1;
        $fokus = '';
        $poolFile = '';
        $docFolder = '../bilag';
        $params = "kladde_id=$kladde_id&source=kassekladde&sourceId=$sourceId";
        include __DIR__ . '/../../../../includes/docsIncludes/moveDoc.php';
        break;
    case 'cron':
        $argv = ['poolAutoScan.php', '--db=' . $ptOptions['db']];
        include $ptRepo . '/tools/poolAutoScan.php';
        break;
    default:
        fwrite(STDERR, "unknown mode $ptMode\n");
        exit(2);
}
