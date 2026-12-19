<?php
// --- tests/characterization/finans/support/run_saft_import_page.php --- ver 5.1.1 --- 2026-12-12 ---
// Copyright (c) 2026 Danosoft ApS
// SPDX-License-Identifier: GPL-2.0-or-later
// 20261128 CL/LH Child-process runner for page-level testing of finans/saftImport.php (upload, preview, confirm, result).
// 20261129 CL/LH Support session mutation hooks and logout runner mode for cross-company, TTL, fiscal-year switch, and logout cleanup tests.
// 20261212 CDX/AST Include the page scripts by __DIR__ path (include-paths guardrail).

if ($argc < 3) {
    fwrite(STDERR, "Usage: php run_saft_import_page.php <session_id> <json_payload>\n");
    exit(2);
}

$sessionId = (string) $argv[1];
$payload = json_decode((string) $argv[2], true);
if (!is_array($payload)) {
    fwrite(STDERR, "Invalid JSON payload\n");
    exit(2);
}

error_reporting(E_ERROR | E_PARSE);

$method = strtoupper((string) ($payload['method'] ?? 'GET'));
$query = is_array($payload['get'] ?? null) ? $payload['get'] : array();
$post = is_array($payload['post'] ?? null) ? $payload['post'] : array();
$uploadFile = isset($payload['upload_file']) ? (string) $payload['upload_file'] : null;

$qs = http_build_query($query);
$_SERVER['REQUEST_METHOD'] = $method;
$_SERVER['REQUEST_URI'] = '/saldi/finans/saftImport.php' . ($qs !== '' ? '?' . $qs : '');
$_SERVER['PHP_SELF'] = '/saldi/finans/saftImport.php';
$_SERVER['SCRIPT_NAME'] = '/saldi/finans/saftImport.php';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'saftpagetest';

$_GET = $query;
$_POST = $post;

ini_set('session.save_path', sys_get_temp_dir());
session_id($sessionId);
@session_start();

if (isset($payload['csrf_token'])) {
    $_SESSION['csrf_token'] = (string) $payload['csrf_token'];
}
if ($method === 'POST' && !isset($_POST['csrf_token']) && !empty($_SESSION['csrf_token'])) {
    $_POST['csrf_token'] = (string) $_SESSION['csrf_token'];
}
if (isset($payload['mutate_token_db']) && is_array($payload['mutate_token_db'])) {
    $tok = (string) ($payload['mutate_token_db']['token'] ?? '');
    if ($tok !== '' && isset($_SESSION['saft_import_tokens'][$tok])) {
        $_SESSION['saft_import_tokens'][$tok]['db'] = (string) ($payload['mutate_token_db']['db'] ?? '');
    }
}
if (isset($payload['mutate_token_created_at']) && is_array($payload['mutate_token_created_at'])) {
    $tok = (string) ($payload['mutate_token_created_at']['token'] ?? '');
    if ($tok !== '' && isset($_SESSION['saft_import_tokens'][$tok])) {
        $_SESSION['saft_import_tokens'][$tok]['created_at'] = (int) ($payload['mutate_token_created_at']['created_at'] ?? 0);
    }
}
if (isset($payload['mutate_result_db']) && is_array($payload['mutate_result_db'])) {
    $rid = (string) ($payload['mutate_result_db']['rid'] ?? '');
    if ($rid !== '' && isset($_SESSION['saft_import_results'][$rid])) {
        $_SESSION['saft_import_results'][$rid]['db'] = (string) ($payload['mutate_result_db']['db'] ?? '');
    }
}
session_write_close();

if (!empty($payload['run_logud'])) {
    $_SERVER['REQUEST_URI'] = '/saldi/index/logud.php';
    $_SERVER['PHP_SELF'] = '/saldi/index/logud.php';
    $_SERVER['SCRIPT_NAME'] = '/saldi/index/logud.php';
    chdir(dirname(__DIR__, 4) . '/index');
    ob_start();
    include __DIR__ . '/../../../../index/logud.php';
    ob_end_clean();
    exit(0);
}

if ($uploadFile !== null) {
    $_FILES['xml'] = array(
        'name' => basename($uploadFile),
        'type' => 'application/xml',
        'tmp_name' => $uploadFile,
        'error' => UPLOAD_ERR_OK,
        'size' => is_file($uploadFile) ? filesize($uploadFile) : 0,
    );
}

$GLOBALS['saft_import_last_redirect'] = null;
ob_start();
chdir(dirname(__DIR__, 4) . '/finans');
include __DIR__ . '/../../../../finans/saftImport.php';
$html = (string) ob_get_clean();

$tokens = array();
if (isset($_SESSION['saft_import_tokens']) && is_array($_SESSION['saft_import_tokens'])) {
    foreach ($_SESSION['saft_import_tokens'] as $tok => $entry) {
        $tokens[$tok] = array(
            'file' => (string) ($entry['file'] ?? ''),
            'db' => (string) ($entry['db'] ?? ''),
            'exists' => !empty($entry['file']) && is_file((string) $entry['file']),
        );
    }
}

echo json_encode(array(
    'redirect' => $GLOBALS['saft_import_last_redirect'],
    'html' => $html,
    'csrf_token' => (string) ($_SESSION['csrf_token'] ?? ''),
    'tokens' => $tokens,
), JSON_UNESCAPED_SLASHES) . "\n";
