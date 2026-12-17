<?php
// 20261217 CL/SZ SD-661 Runs api/v2/manage_api_keys.php once, as a client requests it, and records the status code (the body is its stdout).

declare(strict_types=1);

if ($argc !== 4) {
    throw new InvalidArgumentException('Expected session id, request JSON and output file');
}
[, $sessionId, $request, $outputFile] = $argv;
$request = json_decode($request, true, 512, JSON_THROW_ON_ERROR);
$_GET = $request['get'] ?? [];
$_POST = $request['post'] ?? [];
$_COOKIE = [];
$_SERVER['REQUEST_METHOD'] = $request['method'] ?? 'GET';
$_SERVER['REQUEST_URI'] = '/saldi/api/v2/manage_api_keys.php';
$_SERVER['PHP_SELF'] = '/saldi/api/v2/manage_api_keys.php';
$_SERVER['HTTP_HOST'] = 'chartest.local';
$_SERVER['HTTPS'] = '';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'chartest';
ini_set('session.save_path', sys_get_temp_dir());
session_id($sessionId);

chdir(dirname(__DIR__, 3) . '/api/v2');
// The page empties every output buffer before it answers, so its body goes to stdout; only the status is written here.
register_shutdown_function(static function () use ($outputFile): void {
    file_put_contents($outputFile, json_encode(['status' => http_response_code()]));
});
include __DIR__ . '/../../../api/v2/manage_api_keys.php';
