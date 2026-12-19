<?php
// 20261217 CL/SZ MB-202 Runs bordplaner/bordplan.php once with a test session, as the browser requests it.

declare(strict_types=1);

if ($argc !== 4) {
    throw new InvalidArgumentException('Expected test session, request JSON and output file');
}
[, $sessionId, $request, $outputFile] = $argv;
$request = json_decode($request, true, 512, JSON_THROW_ON_ERROR);
$_GET = $request['get'] ?? [];
$_POST = [];
$_COOKIE = ['saldi_pos' => '1'];
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/saldi/bordplaner/bordplan.php';
$_SERVER['PHP_SELF'] = '/saldi/bordplaner/bordplan.php';
$_SERVER['HTTP_HOST'] = 'chartest.local';
$_SERVER['HTTPS'] = '';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'chartest';
ini_set('session.save_path', sys_get_temp_dir());
session_id($sessionId);

chdir(dirname(__DIR__, 3) . '/bordplaner');
ob_start();
register_shutdown_function(static function () use ($outputFile): void {
    file_put_contents($outputFile, (string)ob_get_clean());
});
include __DIR__ . '/../../../bordplaner/bordplan.php';
