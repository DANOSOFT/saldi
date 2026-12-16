<?php
// tests/characterization/support/run_web_return_page.php
//
// Replays debitor/pos_webReturn.php (SD-882) with an isolated test session.
// argv: test session, request JSON ({get, post, cookie}), output file. A request with post is sent as POST.
//
// History:
// 20261215 CL/SS SD-882 Created.

declare(strict_types=1);

if ($argc !== 4) {
    throw new InvalidArgumentException('Expected test session, request JSON and output file');
}
[, $sessionId, $request, $outputFile] = $argv;
$page = 'debitor/pos_webReturn.php';
$request = json_decode($request, true, 512, JSON_THROW_ON_ERROR);
$_GET = $request['get'] ?? [];
$_POST = $request['post'] ?? [];
$_COOKIE = $request['cookie'] ?? [];
$_SERVER['REQUEST_METHOD'] = $_POST ? 'POST' : 'GET';
$_SERVER['REQUEST_URI'] = '/saldi/' . $page;
$_SERVER['PHP_SELF'] = '/saldi/' . $page;
$_SERVER['SCRIPT_NAME'] = '/saldi/' . $page;
$_SERVER['HTTP_HOST'] = 'chartest.local';
$_SERVER['HTTPS'] = '';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'chartest';
ini_set('session.save_path', sys_get_temp_dir());
session_id($sessionId);

chdir(dirname(__DIR__, 3) . '/' . dirname($page));
ob_start();
register_shutdown_function(static function () use ($outputFile): void {
    file_put_contents($outputFile, (string)ob_get_clean());
});
include __DIR__ . '/../../../' . $page;
