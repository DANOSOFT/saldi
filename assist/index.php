<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// ---- assist/index.php --- ver 5.1.1 --- 2026.11.25 ---
// LICENSE
//
// This program is free software. You can redistribute it and / or
// modify it under the terms of the GNU General Public License (GPL)
// which is published by The Free Software Foundation; either in version 2
// of this license or later version of your choice.
// However, respect the following:
//
// It is forbidden to use this program in competition with Saldi.DK ApS
// or other proprietor of the program without prior written agreement.
//
// The program is published with the hope that it will be beneficial,
// but WITHOUT ANY KIND OF CLAIM OR WARRANTY. See
// GNU General Public License for more details.
//
// Copyright (c) 2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20261125 CL/LH SALDI Assist MCP sign-in: signs a 60-second ticket from the native session and posts it top-level to Assist.
//                Three purposes: OAuth consent (oauth.php), connected-apps page (apps.php), and proposal review (?task&workspace&revision&digest).

declare(strict_types=1);
require_once __DIR__ . '/identity.php';

/**
 * @var string|null $assistOAuthPending set by oauth.php
 * @var bool|null   $assistAppsPage     set by apps.php
 */
$config = assistConfig();
$appOrigin = $config['appOrigin'];
$pending = $assistOAuthPending ?? null;
$appsPage = ($assistAppsPage ?? false) === true;
$review = null;
if ($pending === null && !$appsPage && (isset($_GET['task']) || isset($_GET['workspace']) || isset($_GET['revision']) || isset($_GET['digest']))) {
    $review = [];
    foreach (['task', 'workspace', 'revision', 'digest'] as $key) {
        $value = $_GET[$key] ?? null;
        if (!is_string($value) || !preg_match('/^[A-Za-z0-9:_-]{1,200}$/D', $value)) {
            assistDeny(400, 'Linket til forslaget er ugyldigt.');
        }
        $review[$key] = $value;
    }
    if (!preg_match('/^[0-9a-f-]{36}$/D', $review['task'])) {
        assistDeny(400, 'Linket til opgaven er ugyldigt.');
    }
}
if ($pending === null && !$appsPage && $review === null) {
    assistDeny(404, 'Siden findes ikke.');
}
if ($pending !== null && (!is_string($pending) || !preg_match('/^[0-9a-f-]{36}$/D', $pending))) {
    assistDeny(400, 'Ugyldig adgangsanmodning.');
}
session_start();
$nativeSession = session_id();
session_write_close();
require __DIR__ . '/../includes/connect.php';
try {
    $master = assistPDO($sqdb);
    [$login, $actor, $memberships, $version] = assistIdentity($master, $nativeSession, $config);
} catch (PDOException $error) {
    error_log('SALDI Assist: native login lookup failed');
    assistDeny(503, 'Forbindelsen til SALDI kunne ikke bekræftes. Prøv igen.');
}

$claims = [
    'iss' => $config['issuer'], 'aud' => 'saldi-assist',
    'jti' => bin2hex(random_bytes(24)), 'iat' => time(), 'exp' => time() + 60,
    'companyId' => $login['db'], 'actorId' => (string)$actor['id'],
    'actorKind' => $actor['actorKind'],
    'personId' => $actor['actorKind'] === 'accountant' ? 'm:' . $actor['id'] : 't:' . $login['db'] . ':' . $actor['id'],
    'memberships' => $memberships, 'saldiVersion' => $version,
    'actorName' => $actor['brugernavn'], 'rights' => $actor['rettigheder'],
    'nativeSessionHash' => md5($nativeSession),
    'purpose' => $pending !== null ? 'oauth' : ($appsPage ? 'apps' : 'review'),
];
if ($pending !== null) {
    $claims['pending'] = $pending;
} elseif ($review !== null) {
    $claims['review'] = $review;
}
$payload = assistBase64Url(json_encode($claims, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
$ticket = $payload . '.' . assistBase64Url(hash_hmac('sha256', $payload, $config['secret'], true));
$nonce = base64_encode(random_bytes(18));
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
// Keep the source origin for the cross-site form POST; Assist checks it. The ticket is in the body.
header('Referrer-Policy: strict-origin');
header("Content-Security-Policy: default-src 'none'; form-action $appOrigin; frame-ancestors 'none'; style-src 'nonce-$nonce'; script-src 'nonce-$nonce'; base-uri 'none'");
?>
<!doctype html>
<html lang="da">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Assist</title>
  <style nonce="<?= htmlspecialchars($nonce, ENT_QUOTES, 'UTF-8') ?>">
    body{margin:2rem;font:15px system-ui,sans-serif}
    form{display:none}
  </style>
</head>
<body>
  <p role="status">Åbner Assist …</p>
  <form id="assist-login" method="post" target="_self" action="<?= htmlspecialchars($appOrigin, ENT_QUOTES, 'UTF-8') ?>/oauth/bridge">
    <input type="hidden" name="ticket" value="<?= htmlspecialchars($ticket, ENT_QUOTES, 'UTF-8') ?>">
  </form>
  <script nonce="<?= htmlspecialchars($nonce, ENT_QUOTES, 'UTF-8') ?>">
    document.getElementById('assist-login').submit();
  </script>
</body>
</html>
