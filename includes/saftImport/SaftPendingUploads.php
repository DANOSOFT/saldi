<?php
// --- includes/saftImport/SaftPendingUploads.php --- ver 5.1.1 --- 2026-12-12 ---
// Copyright (c) 2026 Danosoft ApS
// SPDX-License-Identifier: GPL-2.0-or-later
// 20261129 CL/LH Centralize pending SAF-T upload lifecycle with company binding, TTL expiry, and logout/stale-file cleanup.
// 20261129 CL/LH Store pending SAF-T uploads only in a private 0700/0600 temp directory outside the install root and sweep that location.
// 20261129 LH Refuse a pending directory owned by another OS user or left group/world accessible.
// 20261212 CDX/AST Keep unconfirmed uploads private and bound to the importing tenant.

/**
 * Default maximum lifetime in seconds for an unconfirmed SAF-T upload (1 hour).
 */
const SAFT_IMPORT_TOKEN_TTL = 3600;

/**
 * Sanitize a tenant database name into a single safe directory segment.
 */
function saft_pending_safe_db_name(string $dbName): string
{
    $safeDb = preg_replace('/[^A-Za-z0-9_.-]/', '_', $dbName);
    if ($safeDb === '' || $safeDb === null || $safeDb === '.' || $safeDb === '..') {
        return 'default';
    }
    return $safeDb;
}

/**
 * Return true when $candidateReal equals $rootReal or lies inside it.
 */
function saft_pending_path_is_inside(string $candidateReal, string $rootReal): bool
{
    $normRoot = rtrim(str_replace('\\', '/', $rootReal), '/');
    $normCandidate = rtrim(str_replace('\\', '/', $candidateReal), '/');
    if ($normRoot === '') {
        return true;
    }
    return $normCandidate === $normRoot || str_starts_with($normCandidate, $normRoot . '/');
}

/**
 * True when a mode grants nothing to group or others (the pending directory must be 0700).
 */
function saft_pending_mode_is_private(int $perms): bool
{
    return $perms !== 0 && ($perms & 0077) === 0;
}

/**
 * Ensure a private 0700 directory exists, is not a symlink, is writable, and resolves outside the install root.
 */
function saft_pending_ensure_private_dir(string $dir, string $installReal): ?string
{
    if (is_link($dir)) {
        return null;
    }
    if (!is_dir($dir)) {
        if (!@mkdir($dir, 0700, false) && !is_dir($dir)) {
            return null;
        }
    }
    if (is_link($dir) || !is_dir($dir)) {
        return null;
    }
    @chmod($dir, 0700);
    clearstatcache(true, $dir);
    // chmod() silently fails on a directory owned by another OS user: refuse anything we don't own
    // or that is still group/world accessible, rather than trusting it with uploaded books.
    if (function_exists('posix_geteuid') && @fileowner($dir) !== posix_geteuid()) {
        return null;
    }
    if (!saft_pending_mode_is_private((int) @fileperms($dir))) {
        return null;
    }
    $real = realpath($dir);
    if ($real === false || !is_dir($real) || !is_writable($real)) {
        return null;
    }
    if (saft_pending_path_is_inside($real, $installReal)) {
        return null;
    }
    return $real;
}

/**
 * Resolve (and optionally create) the install-scoped private pending-upload base directory outside the install root.
 */
function saft_pending_install_base_dir(?string $baseTempDir = null, ?string $installRoot = null, bool $create = false): ?string
{
    $rawInstallRoot = ($installRoot !== null && $installRoot !== '') ? $installRoot : dirname(__DIR__, 2);
    $installReal = realpath($rawInstallRoot);
    if ($installReal === false || !is_dir($installReal)) {
        return null;
    }

    $rawBase = ($baseTempDir !== null && $baseTempDir !== '') ? $baseTempDir : sys_get_temp_dir();
    $baseReal = realpath($rawBase);
    if ($baseReal === false || !is_dir($baseReal)) {
        return null;
    }
    if (saft_pending_path_is_inside($baseReal, $installReal)) {
        return null;
    }

    $topDir = rtrim($baseReal, '/\\') . '/saldi-saft-import';
    $installDir = $topDir . '/' . sha1($installReal);

    if (!$create) {
        if (is_link($topDir) || is_link($installDir) || !is_dir($installDir)) {
            return null;
        }
        $installDirReal = realpath($installDir);
        if ($installDirReal === false || !is_dir($installDirReal) || saft_pending_path_is_inside($installDirReal, $installReal)) {
            return null;
        }
        return $installDirReal;
    }

    $topReal = saft_pending_ensure_private_dir($topDir, $installReal);
    if ($topReal === null) {
        return null;
    }

    return saft_pending_ensure_private_dir($topReal . '/' . sha1($installReal), $installReal);
}

/**
 * Resolve the tenant's private temporary directory (mode 0700) outside the Saldi install root.
 * Returns null if the resolved path would fall inside the install root or cannot be created securely.
 */
function saft_pending_temp_dir(string $dbName, ?string $baseTempDir = null, ?string $installRoot = null): ?string
{
    $rawInstallRoot = ($installRoot !== null && $installRoot !== '') ? $installRoot : dirname(__DIR__, 2);
    $installReal = realpath($rawInstallRoot);
    if ($installReal === false || !is_dir($installReal)) {
        return null;
    }

    $installDirReal = saft_pending_install_base_dir($baseTempDir, $installReal, true);
    if ($installDirReal === null) {
        return null;
    }

    $safeDb = saft_pending_safe_db_name($dbName);
    $tenantDirReal = saft_pending_ensure_private_dir($installDirReal . '/' . $safeDb, $installReal);
    if ($tenantDirReal === null || dirname($tenantDirReal) !== $installDirReal) {
        return null;
    }

    return $tenantDirReal;
}

/**
 * Store an uploaded SAF-T XML file (mode 0600) in the tenant's private temp dir outside the install root.
 *
 * @param mixed $fileEntry $_FILES entry.
 * @return array{path: string, sha256: string, filename: string}|null
 */
function saft_pending_store_upload(
    mixed $fileEntry,
    string $dbName,
    ?string $baseTempDir = null,
    ?string $installRoot = null
): ?array {
    if (!is_array($fileEntry)) {
        return null;
    }
    $err = (int) ($fileEntry['error'] ?? UPLOAD_ERR_NO_FILE);
    $tmpName = (string) ($fileEntry['tmp_name'] ?? '');
    $origName = basename((string) ($fileEntry['name'] ?? 'saft.xml'));

    if ($err !== UPLOAD_ERR_OK || $tmpName === '' || !is_file($tmpName)) {
        return null;
    }

    $rawInstallRoot = ($installRoot !== null && $installRoot !== '') ? $installRoot : dirname(__DIR__, 2);
    $installReal = realpath($rawInstallRoot);
    if ($installReal === false || !is_dir($installReal)) {
        return null;
    }

    $tempDir = saft_pending_temp_dir($dbName, $baseTempDir, $installReal);
    if ($tempDir === null) {
        return null;
    }

    $destPath = $tempDir . '/saft_import_' . bin2hex(random_bytes(16)) . '.xml';
    $moved = false;
    if (is_uploaded_file($tmpName)) {
        $moved = move_uploaded_file($tmpName, $destPath);
    } elseif (PHP_SAPI === 'cli') {
        $moved = copy($tmpName, $destPath);
    }

    if (!$moved || !is_file($destPath)) {
        return null;
    }

    if (!@chmod($destPath, 0600)) {
        @unlink($destPath);
        return null;
    }

    $destReal = realpath($destPath);
    if ($destReal === false || saft_pending_path_is_inside($destReal, $installReal)) {
        @unlink($destPath);
        return null;
    }

    $hash = hash_file('sha256', $destReal);
    if ($hash === false) {
        @unlink($destReal);
        return null;
    }

    return array(
        'path' => $destReal,
        'sha256' => $hash,
        'filename' => $origName !== '' ? $origName : 'saft.xml',
    );
}

/**
 * Verify a preview/confirm token against the active session, owning company ($db), TTL, and stored SHA-256 hash.
 *
 * @return array{
 *   file: string,
 *   sha256: string,
 *   filename: string,
 *   db: string,
 *   kladde_id: int,
 *   created_at: int,
 * }|null
 */
function saft_pending_load_verified_token(
    string $token,
    string $activeDb,
    int $ttlSeconds = SAFT_IMPORT_TOKEN_TTL,
    ?int $now = null
): ?array {
    if ($token === '' || !isset($_SESSION['saft_import_tokens'][$token]) || !is_array($_SESSION['saft_import_tokens'][$token])) {
        return null;
    }
    $entry = $_SESSION['saft_import_tokens'][$token];
    $ownerDb = (string) ($entry['db'] ?? '');
    if ($ownerDb === '' || $activeDb === '' || !hash_equals($ownerDb, $activeDb)) {
        // Active company switched since upload: refuse without letting the other company mutate or delete it.
        return null;
    }

    $createdAt = (int) ($entry['created_at'] ?? 0);
    $currentTime = $now ?? time();
    if ($createdAt <= 0 || ($currentTime - $createdAt) > $ttlSeconds) {
        saft_pending_cleanup_token($token);
        return null;
    }

    $file = (string) ($entry['file'] ?? '');
    $expectedHash = (string) ($entry['sha256'] ?? '');
    if ($file === '' || !is_file($file) || !is_readable($file) || $expectedHash === '') {
        saft_pending_cleanup_token($token);
        return null;
    }

    $actualHash = hash_file('sha256', $file);
    if ($actualHash === false || !hash_equals($expectedHash, $actualHash)) {
        saft_pending_cleanup_token($token);
        return null;
    }

    return $entry;
}

/**
 * Delete the temporary file and session record for one pending upload token.
 */
function saft_pending_cleanup_token(string $token): void
{
    if ($token === '' || !isset($_SESSION['saft_import_tokens'][$token])) {
        return;
    }
    $file = (string) ($_SESSION['saft_import_tokens'][$token]['file'] ?? '');
    if ($file !== '' && is_file($file)) {
        @unlink($file);
    }
    unset($_SESSION['saft_import_tokens'][$token]);
}

/**
 * Remove every unconfirmed SAF-T upload owned by the current PHP session (called on logout).
 */
function saft_pending_drop_session(): void
{
    if (!isset($_SESSION['saft_import_tokens']) || !is_array($_SESSION['saft_import_tokens'])) {
        return;
    }
    foreach (array_keys($_SESSION['saft_import_tokens']) as $token) {
        saft_pending_cleanup_token((string) $token);
    }
    unset($_SESSION['saft_import_tokens']);
    unset($_SESSION['saft_import_results']);
}

/**
 * Sweep expired tokens in the current session and abandoned saft_import_*.xml files on disk past TTL.
 *
 * @param string|null $dbName When given, sweeps that tenant's private dir; when null, sweeps all tenant dirs for this install.
 */
function saft_pending_sweep(
    ?string $dbName = null,
    int $ttlSeconds = SAFT_IMPORT_TOKEN_TTL,
    ?int $now = null,
    ?string $baseTempDir = null,
    ?string $installRoot = null
): int {
    $currentTime = $now ?? time();
    $removed = 0;

    if (isset($_SESSION['saft_import_tokens']) && is_array($_SESSION['saft_import_tokens'])) {
        foreach ($_SESSION['saft_import_tokens'] as $token => $entry) {
            $createdAt = is_array($entry) ? (int) ($entry['created_at'] ?? 0) : 0;
            if ($createdAt <= 0 || ($currentTime - $createdAt) > $ttlSeconds) {
                saft_pending_cleanup_token((string) $token);
                $removed++;
            }
        }
    }

    $patterns = array();
    $installDir = saft_pending_install_base_dir($baseTempDir, $installRoot, false);
    if ($installDir !== null) {
        if ($dbName !== null && $dbName !== '') {
            $tenantDir = $installDir . '/' . saft_pending_safe_db_name($dbName);
            if (!is_link($tenantDir) && is_dir($tenantDir)) {
                $tenantReal = realpath($tenantDir);
                if ($tenantReal !== false && dirname($tenantReal) === $installDir) {
                    $patterns[] = $tenantReal . '/saft_import_*.xml';
                }
            }
        } else {
            $patterns[] = $installDir . '/*/saft_import_*.xml';
            $patterns[] = $installDir . '/saft_import_*.xml';
        }
    }

    foreach ($patterns as $pattern) {
        $files = glob($pattern);
        if (!is_array($files)) {
            continue;
        }
        foreach ($files as $file) {
            if (!is_file($file) || is_link($file)) {
                continue;
            }
            $mtime = @filemtime($file);
            if ($mtime !== false && ($currentTime - $mtime) > $ttlSeconds) {
                if (@unlink($file)) {
                    $removed++;
                }
            }
        }
    }

    return $removed;
}
