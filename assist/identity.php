<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// ---- assist/identity.php --- ver 5.1.1 --- 2026.12.01 ---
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
// 20261125 CL/LH SALDI Assist MCP sign-in bridge: the native session is the sole source of company and user.
//                It is off unless ASSIST_BRIDGE_CONFIG names a private config file, and admits only the companies listed there with settings assist/enabled=on.
//                It refuses accountant (revisor) logins, which span companies, and MySQL installs.
// 20261201 LH Refuse a closed company (lukket='on' or a passed lukkes date) as includes/online.php does; CSP on deny pages.
// 20261201 LH    An empty or non-digit rights string is a login with no modules and is refused, as RecordAuth.php does.

declare(strict_types=1);

/**
 * Stops the request with a short Danish page (or 404 for the launcher probe).
 */
function assistDeny(int $status, string $message): never {
    http_response_code(isset($_GET['probe']) ? 404 : $status);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
    if ($message === 'Assist er ikke slået til for dette regnskab') {
        $message .= '. En administrator kan slå Assist til for regnskabet. Kontakt jeres administrator.';
    }
    $next = '';
    if ($status === 401 && !isset($_GET['probe'])) {
        // SALDI's login has no return address: log in in a new tab, then continue here (same pending sign-in or review link).
        // The continue link is built from this script and validated parameters only, never from the raw request target.
        $query = '';
        if (is_string($_GET['pending'] ?? null) && preg_match('/^[0-9a-f-]{36}$/D', $_GET['pending'])) {
            $query = '?pending=' . $_GET['pending'];
        } elseif (is_string($_GET['task'] ?? null) && preg_match('/^[0-9a-f-]{36}$/D', $_GET['task'])
            && is_string($_GET['workspace'] ?? null) && preg_match('/^[A-Za-z0-9:_-]{1,200}$/D', $_GET['workspace'])
            && is_string($_GET['revision'] ?? null) && preg_match('/^[A-Za-z0-9:_-]{1,200}$/D', $_GET['revision'])
            && is_string($_GET['digest'] ?? null) && preg_match('/^[A-Za-z0-9:_-]{1,200}$/D', $_GET['digest'])) {
            $query = '?' . http_build_query([
                'task' => $_GET['task'],
                'workspace' => $_GET['workspace'],
                'revision' => $_GET['revision'],
                'digest' => $_GET['digest'],
            ]);
        }
        $again = htmlspecialchars(basename((string)($_SERVER['SCRIPT_NAME'] ?? 'oauth.php')) . $query, ENT_QUOTES, 'UTF-8');
        $next = '<p><a href="../index/index.php" target="_blank" rel="noopener">Log ind i SALDI</a> (åbner i en ny fane).</p>'
            . '<p>Når du er logget ind: <a href="' . $again . '">Fortsæt</a></p>';
    }
    echo '<!doctype html><html lang="da"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>SALDI Assist</title><style>body{font:15px system-ui,sans-serif;color:#1f2633;background:#f4f5f7;margin:2rem;max-width:42rem;line-height:1.5}a{color:#1d4ed8}</style><p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>' . $next . '</html>';
    exit;
}

function assistBase64Url(string $value): string {
    return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
}

/**
 * The bridge config. Without ASSIST_BRIDGE_CONFIG the feature is off and every page answers 404.
 * The file must be a regular file that other users cannot read or write: it holds the ticket secret.
 *
 * @return array{appOrigin: string, secret: string, issuer: string, companies: list<string>}
 */
function assistConfig(): array {
    $path = getenv('ASSIST_BRIDGE_CONFIG');
    if (!is_string($path) || $path === '') {
        assistDeny(404, 'Assist er ikke slået til på denne installation.');
    }
    if (!is_file($path) || is_link($path) || (fileperms($path) & 0o007) !== 0) {
        assistDeny(503, 'Assist mangler en gyldig opsætning.');
    }
    $config = json_decode((string)file_get_contents($path), true);
    $origin = is_array($config) ? ($config['appOrigin'] ?? '') : '';
    $issuer = is_array($config) ? ($config['issuer'] ?? '') : '';
    $companies = is_array($config) && is_array($config['companies'] ?? null) ? $config['companies'] : [];
    if (!is_string($origin) || !preg_match('~^https://[a-z0-9](?:[a-z0-9.-]{0,251}[a-z0-9])?(?::[0-9]{2,5})?$~D', $origin)
        || strlen((string)($config['secret'] ?? '')) < 32 || !is_string($issuer) || $issuer === '' || $issuer === 'saldi-local') {
        assistDeny(503, 'Assist mangler en gyldig opsætning.');
    }
    return [
        'appOrigin' => $origin,
        'secret' => (string)$config['secret'],
        'issuer' => $issuer,
        'companies' => array_values(array_filter($companies, fn($db) => is_string($db) && preg_match('/^[a-z0-9_]{1,63}$/D', $db))),
    ];
}

function assistPDO(string $db): PDO {
    global $sqhost, $squser, $sqpass;
    return new PDO('pgsql:host=' . $sqhost . ';dbname=' . $db, $squser, $sqpass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}

/**
 * @return array<string, mixed>|null
 */
function assistOne(PDO $db, string $sql, array $args = []): ?array {
    $q = $db->prepare($sql);
    $q->execute($args);
    return $q->fetch(PDO::FETCH_ASSOC) ?: null;
}

function assistBool(mixed $value): bool {
    return in_array($value, [true, 't', 'true', '1', 1], true);
}

/**
 * Digits only, as includes/assist/RecordAuth.php requires. An empty or NULL rights string is a login with no
 * modules (e.g. a Sager-only employee, sager/sagerIncludes/saveEmployeeLogin.php), so it gets no module.
 */
function assistHasModule(string $rights, int $module, bool $write = false): bool {
    if (!preg_match('/^[0-9]+$/D', $rights)) {
        return false;
    }
    return in_array($rights[$module] ?? '0', $write ? ['1'] : ['1', '2'], true);
}

function assistAccountantAccess(string $rights, string $id): bool {
    $parts = array_map('trim', explode(',', $rights));
    return !in_array($parts[0] ?? '', ['', '0'], true) || in_array($id, array_slice($parts, 3), true);
}

/**
 * The company's registry row, when the config lists it.
 *
 * @return array{id: string, db: string, regnskab: string, version: string}
 */
function assistCompany(PDO $master, string $db, array $config): array {
    if (!in_array($db, $config['companies'], true)) {
        assistDeny(403, 'Assist er ikke slået til for dette regnskab');
    }
    $registry = assistOne($master, 'SELECT id::text,db,regnskab,version,lukket,lukkes::text AS lukkes FROM regnskab WHERE db=?', [$db]);
    if (!$registry) {
        assistDeny(403, 'Assist er ikke slået til for dette regnskab');
    }
    if (assistCompanyClosed($registry)) {
        assistDeny(403, 'Regnskabet er lukket.');
    }
    return $registry;
}

/**
 * Closed as includes/online.php sees it: lukket='on', or a lukkes date (not 2099-12-31) that has passed.
 * Read only: SALDI itself sets lukket='on' at the next normal page view.
 */
function assistCompanyClosed(array $registry): bool {
    if (($registry['lukket'] ?? '') === 'on') {
        return true;
    }
    $lukkes = trim((string)($registry['lukkes'] ?? ''));
    return $lukkes !== '' && $lukkes !== '2099-12-31' && strtotime($lukkes) !== false && strtotime($lukkes) <= strtotime(date('Y-m-d'));
}

/**
 * UTF-8, the same SALDI version as this install, the tables Assist reads, and assist/enabled=on.
 */
function assistAdmission(PDO $tenant, array $registry): bool {
    if ((assistOne($tenant, 'SHOW server_encoding')['server_encoding'] ?? '') !== 'UTF8') {
        return false;
    }
    $version = null;
    ob_start();
    try {
        include __DIR__ . '/../includes/version.php';
    } finally {
        ob_end_clean();
    }
    if ($version !== trim((string)$registry['version'])) {
        return false;
    }
    foreach (['settings', 'brugere', 'adresser', 'grupper', 'varer', 'ordrer', 'ordrelinjer', 'kontoplan', 'transaktioner', 'kassekladde', 'openpost'] as $table) {
        if (!assistOne($tenant, 'SELECT to_regclass(?) AS name', ['public.' . $table])['name']) {
            return false;
        }
    }
    $enabled = assistOne($tenant, "SELECT var_value FROM settings WHERE var_grp='assist' AND var_name='enabled'")['var_value'] ?? '';
    return $enabled === 'on';
}

function assistUserAllowed(PDO $tenant, array $actor): bool {
    if (!array_filter([2, 4, 5, 6, 7, 9, 12, 13], fn($m) => assistHasModule($actor['rettigheder'], $m))) {
        return false;
    }
    $raw = assistOne($tenant, "SELECT var_value FROM settings WHERE var_grp='assist' AND var_name='denied_users'")['var_value'] ?? '';
    $denied = json_decode($raw, true);
    if (!is_array($denied)) {
        $denied = array_filter(array_map('trim', explode(',', $raw)));
    }
    return !array_intersect(array_map('strval', $denied), [(string)$actor['id'], $actor['brugernavn'], $actor['actorKind'] . ':' . $actor['id']]);
}

/**
 * The signed-in person, from the native session only.
 *
 * @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: list<array{companyId: string, name: string, registryId: string}>, 3: string}
 */
function assistIdentity(PDO $master, string $session, array $config): array {
    global $db_type;
    if (isset($db_type) && !in_array(strtolower((string)$db_type), ['postgres', 'postgresql', 'pgsql'], true)) {
        assistDeny(403, 'Assist er ikke slået til for dette regnskab');
    }
    $login = assistOne($master, "SELECT * FROM online WHERE session_id=? ORDER BY CASE WHEN logtime ~ '^[0-9]{1,12}$' THEN logtime::numeric ELSE 0 END DESC LIMIT 1", [$session]);
    if (!$login || !ctype_digit((string)$login['logtime']) || (int)$login['logtime'] < time() - 86400 || (int)$login['logtime'] > time() + 60) {
        assistDeny(401, 'Log ind i SALDI for at åbne Assist.');
    }
    $registry = assistCompany($master, $login['db'], $config);
    $tenant = assistPDO($login['db']);
    if (!assistAdmission($tenant, $registry)) {
        assistDeny(403, 'Assist er ikke slået til for dette regnskab');
    }
    $accountant = assistBool($login['revisor'] ?? null);
    // Accountant access spans companies and needs its own review; until then it is refused.
    if ($accountant) {
        assistDeny(403, 'Revisorlogin er ikke slået til for Assist endnu. Log ind som bruger i regnskabet.');
    }
    $actor = assistOne($accountant ? $master : $tenant, "SELECT id::text,brugernavn,rettigheder,status::text,to_jsonb(b)->>'twofactor' AS twofactor FROM brugere b WHERE brugernavn=?", [$login['brugernavn']]);
    if (!$actor || ($actor['status'] !== null && !assistBool($actor['status']))) {
        assistDeny(403, 'Din SALDI-bruger har ikke adgang til Assist i dette regnskab.');
    }
    // SALDI writes the online row before its second factor and never marks the factor done.
    if (assistBool($actor['twofactor'] ?? null)) {
        assistDeny(403, 'Assist kan endnu ikke bruges af brugere med tofaktor-login.');
    }
    $access = (string)$actor['rettigheder'];
    if ($accountant && !assistAccountantAccess($access, $registry['id'])) {
        assistDeny(403, 'Du har ikke adgang til regnskabet.');
    }
    $actor['rettigheder'] = $accountant ? (string)$login['rettigheder'] : $access;
    $actor['actorKind'] = $accountant ? 'accountant' : 'user';
    if (!assistUserAllowed($tenant, $actor)) {
        assistDeny(403, 'Din SALDI-bruger har ikke adgang til Assist i dette regnskab.');
    }
    $memberships = [];
    $candidates = $accountant ? $master->query("SELECT id::text,db,regnskab,version FROM regnskab ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) : [$registry];
    foreach ($candidates as $candidate) {
        if (!in_array($candidate['db'], $config['companies'], true)) {
            continue;
        }
        if ($accountant && !assistAccountantAccess($access, $candidate['id'])) {
            continue;
        }
        try {
            $other = assistPDO($candidate['db']);
            if (!assistAdmission($other, $candidate) || !assistUserAllowed($other, $actor)) {
                continue;
            }
        } catch (PDOException $e) {
            continue;
        }
        $memberships[] = ['companyId' => $candidate['db'], 'name' => (assistOne($other, "SELECT to_jsonb(a)->>'firmanavn' AS firmanavn FROM adresser a WHERE to_jsonb(a)->>'art'='S' ORDER BY id LIMIT 1")['firmanavn'] ?? $candidate['regnskab']), 'registryId' => $candidate['id']];
    }
    $version = null;
    ob_start();
    try {
        include __DIR__ . '/../includes/version.php';
    } finally {
        ob_end_clean();
    }
    return [$login, $actor, $memberships, $version];
}
