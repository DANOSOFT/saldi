<?php
// --- finans/saftImport.php --- ver 5.1.1 --- 2026-12-12 ---
// Copyright (c) 2026 Danosoft ApS
// SPDX-License-Identifier: GPL-2.0-or-later
// 20261128 CL/LH Implement Danish SAF-T upload, dry-run preview, confirm and PRG result page.
// 20261129 CL/LH Bind upload tokens and results to active company with TTL/sweep, remove legacy modulnr gate, and add fiscal-year-aware kassekladde and direct bogfor links.
// 20261129 CL/LH Enforce active fiscal year in preview and confirm and remove automatic fiscal-year switching links and notice.
// 20261129 CL/LH Delete the pending SAF-T upload and token after confirm even on failure and return to the upload screen with the error.
// 20261212 CDX/AST Drop the "skipped over the 50,000-line cap" notes; such files are now refused as a whole.
// 20261212 CDX/AST Enforce journal rights even on logging-only installations.

/**
 * Session/account globals supplied by includes/connect.php, includes/online.php, and includes/topline_settings.php.
 *
 * @var string $db
 * @var string $db_encode
 * @var string $db_type
 * @var string $brugernavn
 * @var int    $bruger_id
 * @var int    $sprog_id
 * @var string $charset
 * @var string $menu
 * @var string $topStyle
 * @var string $buttonStyle
 * @var string $top_bund
 * @var int    $regnaar
 * @var mixed  $revisor
 * @var int    $db_id
 */

@session_start();
$s_id = session_id();

// Suppress online.php HTML header output so POST handlers can issue PRG redirects cleanly.
$header = 'nix';
$bg = 'nix';
$css = '../css/standard.css';
$title = 'SAF-T import';

// Match finans/importer.php's Phase 3 permission gate without forcing legacy modulnr checks.
$permission_key = 'finans.kassekladde';

ob_start();
include(__DIR__ . '/../includes/connect.php');
include(__DIR__ . '/../includes/online.php');
require_permission('finans.kassekladde', ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? 'write' : 'read');
include(__DIR__ . '/../includes/settings.php');
include(__DIR__ . '/../includes/std_func.php');
include(__DIR__ . '/../includes/topline_settings.php');
// Discard any premature markup (e.g. inline <style> from online.php) so PRG redirects can send headers cleanly.
ob_end_clean();

require_once __DIR__ . '/../includes/saftImport/SaftReader.php';
require_once __DIR__ . '/../includes/saftImport/SaftImportPlan.php';
require_once __DIR__ . '/../includes/saftImport/SaftImporter.php';
require_once __DIR__ . '/../includes/saftImport/SaftTextEncoding.php';
require_once __DIR__ . '/../includes/saftImport/SaftPendingUploads.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$request = array(
    'method' => strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
    'action' => trim((string) ($_POST['action'] ?? '')),
    'step' => trim((string) ($_GET['step'] ?? 'upload')),
    'token' => trim((string) ($_POST['token'] ?? ($_GET['token'] ?? ''))),
    'rid' => trim((string) ($_GET['rid'] ?? '')),
    'kladde_id' => (int) ($_POST['kladde_id'] ?? ($_GET['kladde_id'] ?? 0)),
    'file' => $_FILES['xml'] ?? ($_FILES['uploadedfile'] ?? null),
);

$context = array(
    'db' => (string) ($db ?? ''),
    'db_encode' => (string) ($db_encode ?? 'UTF8'),
    'db_type' => (string) ($db_type ?? 'postgresql'),
    'brugernavn' => (string) ($brugernavn ?? ''),
    'bruger_id' => (int) ($bruger_id ?? 0),
    'revisor' => !empty($revisor),
    'db_id' => (int) ($db_id ?? 0),
    's_id' => (string) ($s_id ?? ''),
    'regnaar' => (int) ($regnaar ?? 0),
    'sprog_id' => (int) ($sprog_id ?? 1),
    'charset' => (string) ($charset ?? 'UTF-8'),
    'menu' => (string) ($menu ?? ''),
    'topStyle' => (string) ($topStyle ?? ''),
    'buttonStyle' => (string) ($buttonStyle ?? ''),
    'top_bund' => (string) ($top_bund ?? ''),
    'csrf_token' => (string) $_SESSION['csrf_token'],
);

$viewState = saft_import_handle_request($request, $context);
if ($viewState !== null) {
    saft_import_render_page($viewState, $context);
}

/**
 * Controller: handle POST (upload/confirm/cancel with PRG redirect) and GET (upload/preview/result).
 *
 * @param array<string, mixed> $request
 * @param array<string, mixed> $context
 * @return array<string, mixed>|null View state array for GET rendering, or null after a redirect.
 */
function saft_import_handle_request(array $request, array $context): ?array
{
    $activeDb = (string) ($context['db'] ?? '');
    saft_pending_sweep($activeDb !== '' ? $activeDb : null);

    $kladdeParam = $request['kladde_id'] > 0 ? '&kladde_id=' . (int) $request['kladde_id'] : '';

    if ($request['method'] === 'POST') {
        perm_require_post_csrf(false);

        if ($request['action'] === 'cancel') {
            if (saft_pending_load_verified_token($request['token'], $activeDb) !== null) {
                saft_pending_cleanup_token($request['token']);
            }
            saft_import_redirect('saftImport.php' . ($request['kladde_id'] > 0 ? '?kladde_id=' . (int) $request['kladde_id'] : ''));
            return null;
        }

        if ($request['action'] === 'confirm') {
            $entry = saft_pending_load_verified_token($request['token'], $activeDb);
            if ($entry === null) {
                $_SESSION['saft_import_flash'] = findtekst(
                    'saft.import.invalid_session|Import-sessionen er udløbet eller ugyldig. Upload SAF-T-filen igen.',
                    $context['sprog_id']
                );
                saft_import_redirect('saftImport.php' . ($request['kladde_id'] > 0 ? '?kladde_id=' . (int) $request['kladde_id'] : ''));
                return null;
            }

            try {
                $importer = new SaftImporter();
                $result = $importer->import(
                    $entry['file'],
                    SaftTextEncoding::fromDb($context['brugernavn'], $context['db_encode']),
                    $context['db_encode'],
                    $context['db_type'],
                    null,
                    (int) $context['regnaar']
                );
            } finally {
                // Always remove the pending XML file and token after confirm (whether import succeeded or failed).
                saft_pending_cleanup_token($request['token']);
            }

            if ($result['success']) {
                $rid = bin2hex(random_bytes(16));
                $_SESSION['saft_import_results'][$rid] = array(
                    'db' => $activeDb,
                    'filename' => $entry['filename'],
                    'version' => $result['plan']['version'],
                    'period' => $result['plan']['period'],
                    'fiscal_year' => $result['plan']['fiscal_year'],
                    'counts' => $result['counts'],
                    'created_kladder' => $result['created_kladder'],
                    'customers_renumbered' => $result['plan']['customers']['renumbered'],
                    'suppliers_renumbered' => $result['plan']['suppliers']['renumbered'],
                    'vat_report' => $result['plan']['vat_report'],
                    'warnings' => $result['plan']['warnings'],
                );
                saft_import_redirect('saftImport.php?step=result&rid=' . rawurlencode($rid) . $kladdeParam);
                return null;
            }

            $_SESSION['saft_import_flash'] = SaftTextEncoding::toDb((string) $result['error'], $context['db_encode']);
            saft_import_redirect('saftImport.php' . ($request['kladde_id'] > 0 ? '?kladde_id=' . (int) $request['kladde_id'] : ''));
            return null;
        }

        // Default POST action: upload SAF-T XML file -> store under private temp dir -> PRG to preview.
        $stored = saft_pending_store_upload($request['file'], $activeDb);
        if ($stored === null) {
            $_SESSION['saft_import_flash'] = findtekst(
                'saft.import.upload_error|Kunne ikke modtage den uploadede SAF-T-fil. Prøv igen.',
                $context['sprog_id']
            );
            saft_import_redirect('saftImport.php' . ($request['kladde_id'] > 0 ? '?kladde_id=' . (int) $request['kladde_id'] : ''));
            return null;
        }

        $token = bin2hex(random_bytes(16));
        $_SESSION['saft_import_tokens'][$token] = array(
            'file' => $stored['path'],
            'sha256' => $stored['sha256'],
            'filename' => $stored['filename'],
            'db' => $activeDb,
            'kladde_id' => $request['kladde_id'],
            'created_at' => time(),
        );

        saft_import_redirect('saftImport.php?step=preview&token=' . rawurlencode($token) . $kladdeParam);
        return null;
    }

    // GET phase: consume any flash message once.
    $flash = null;
    if (isset($_SESSION['saft_import_flash'])) {
        $flash = (string) $_SESSION['saft_import_flash'];
        unset($_SESSION['saft_import_flash']);
    }

    if ($request['step'] === 'preview') {
        $entry = saft_pending_load_verified_token($request['token'], $activeDb);
        if ($entry === null) {
            return array(
                'view' => 'upload',
                'kladde_id' => $request['kladde_id'],
                'flash' => findtekst(
                    'saft.import.invalid_session|Import-sessionen er udløbet eller ugyldig. Upload SAF-T-filen igen.',
                    $context['sprog_id']
                ),
            );
        }

        $planner = new SaftImportPlan();
        $plan = $planner->build(
            $entry['file'],
            null,
            $context['db_encode'],
            $context['db_type'],
            true,
            (int) $context['regnaar']
        );

        return array(
            'view' => 'preview',
            'kladde_id' => $request['kladde_id'],
            'token' => $request['token'],
            'filename' => $entry['filename'],
            'plan' => $plan,
            'flash' => $flash,
        );
    }

    if ($request['step'] === 'result') {
        $rid = $request['rid'];
        $result = ($rid !== '' && isset($_SESSION['saft_import_results'][$rid]) && is_array($_SESSION['saft_import_results'][$rid]))
            ? $_SESSION['saft_import_results'][$rid]
            : null;
        $resultDb = is_array($result) ? (string) ($result['db'] ?? '') : '';
        if ($result === null || $resultDb === '' || $activeDb === '' || !hash_equals($resultDb, $activeDb)) {
            return array(
                'view' => 'upload',
                'kladde_id' => $request['kladde_id'],
                'flash' => findtekst(
                    'saft.import.invalid_session|Import-sessionen er udløbet eller ugyldig. Upload SAF-T-filen igen.',
                    $context['sprog_id']
                ),
            );
        }

        return array(
            'view' => 'result',
            'kladde_id' => $request['kladde_id'],
            'result' => $result,
            'flash' => $flash,
        );
    }

    return array(
        'view' => 'upload',
        'kladde_id' => $request['kladde_id'],
        'flash' => $flash,
    );
}

/**
 * Send a 303 See Other PRG redirect and record the target for CLI page tests.
 */
function saft_import_redirect(string $url): void
{
    $GLOBALS['saft_import_last_redirect'] = $url;
    if (!headers_sent()) {
        header('Location: ' . $url, true, 303);
    }
}

/**
 * Translate a key via findtekst() and escape it safely for HTML output.
 */
function saft_t(string $keyWithFallback, array $context): string
{
    $raw = findtekst($keyWithFallback, (int) $context['sprog_id']);
    return SaftTextEncoding::htmlPageText((string) $raw, (string) $context['db_encode']);
}

/**
 * Render the HTML document for upload, preview, or result state.
 *
 * @param array<string, mixed> $viewState
 * @param array<string, mixed> $context
 */
function saft_import_render_page(array $viewState, array $context): void
{
    $charset = SaftTextEncoding::html((string) $context['charset']);
    $pageTitle = saft_t('saft.import.title|SAF-T import', $context);
    $kladdeId = (int) ($viewState['kladde_id'] ?? 0);
    $backUrl = $kladdeId > 0 ? ('importer.php?kladde_id=' . $kladdeId) : 'kladdeliste.php';
    $backLabel = saft_t('saft.import.back_to_importer|Tilbage til import', $context);

    print "<!DOCTYPE html>\n<html>\n<head>\n";
    print "<meta http-equiv=\"content-type\" content=\"text/html; charset={$charset}\">\n";
    print "<title>{$pageTitle}</title>\n";
    print "<link rel=\"stylesheet\" type=\"text/css\" href=\"../css/standard.css\">\n";
    print "<style>\n";
    print ".saft-wrap { max-width: 980px; margin: 16px auto; padding: 12px 18px; font-family: Helvetica, Arial, sans-serif; }\n";
    print ".saft-card { background: #fff; border: 1px solid #c8c8d0; border-radius: 4px; padding: 14px 16px; margin-bottom: 14px; }\n";
    print ".saft-err { background: #fff1f0; border: 1px solid #cf1322; color: #820014; padding: 10px 14px; margin-bottom: 14px; border-radius: 4px; }\n";
    print ".saft-warn { background: #fffbe6; border: 1px solid #d48806; color: #614700; padding: 10px 14px; margin-bottom: 14px; border-radius: 4px; }\n";
    print ".saft-ok { background: #f6ffed; border: 1px solid #389e0d; color: #135200; padding: 10px 14px; margin-bottom: 14px; border-radius: 4px; }\n";
    print ".saft-table { width: 100%; border-collapse: collapse; margin-top: 8px; }\n";
    print ".saft-table th, .saft-table td { border: 1px solid #d9d9e0; padding: 6px 8px; text-align: left; font-size: 13px; }\n";
    print ".saft-table th { background: #f0f0f5; }\n";
    print ".saft-actions { display: flex; gap: 10px; margin-top: 14px; }\n";
    print ".saft-btn-primary { background: #114691; color: #fff; border: none; padding: 8px 16px; border-radius: 4px; cursor: pointer; font-weight: bold; }\n";
    print ".saft-btn-secondary { background: #e6e6eb; color: #222; border: 1px solid #b8b8c4; padding: 8px 16px; border-radius: 4px; cursor: pointer; }\n";
    print "</style>\n</head>\n<body>\n";

    $menu = (string) $context['menu'];
    if ($menu === 'S') {
        $btnStyle = SaftTextEncoding::html((string) $context['buttonStyle']);
        $topStyle = SaftTextEncoding::html((string) $context['topStyle']);
        print "<table width=\"100%\" border=\"0\" cellspacing=\"2\" cellpadding=\"0\"><tbody><tr>";
        print "<td width=\"15%\"><a href=\"{$backUrl}\"><button style=\"{$btnStyle}; width:100%\" type=\"button\">{$backLabel}</button></a></td>";
        print "<td width=\"70%\" style=\"{$topStyle}\" align=\"center\">{$pageTitle}</td>";
        print "<td width=\"15%\" style=\"{$topStyle}\"></td>";
        print "</tr></tbody></table>\n";
    } else {
        $topBund = (string) $context['top_bund'];
        print "<table width=\"100%\" border=\"0\" cellspacing=\"2\" cellpadding=\"0\"><tbody><tr>";
        print "<td width=\"15%\" {$topBund}><a href=\"{$backUrl}\">{$backLabel}</a></td>";
        print "<td width=\"70%\" {$topBund} align=\"center\"><b>{$pageTitle}</b></td>";
        print "<td width=\"15%\" {$topBund}></td>";
        print "</tr></tbody></table>\n";
    }

    print "<div class=\"saft-wrap\">\n";

    if (!empty($viewState['flash'])) {
        $flashHtml = SaftTextEncoding::htmlPageText((string) $viewState['flash'], (string) $context['db_encode']);
        print "<div class=\"saft-err\">{$flashHtml}</div>\n";
    }

    if ($viewState['view'] === 'preview') {
        saft_import_render_preview($viewState, $context);
    } elseif ($viewState['view'] === 'result') {
        saft_import_render_result($viewState, $context);
    } else {
        saft_import_render_upload($viewState, $context);
    }

    print "</div>\n</body>\n</html>\n";
}

/**
 * @param array<string, mixed> $viewState
 * @param array<string, mixed> $context
 */
function saft_import_render_upload(array $viewState, array $context): void
{
    $csrf = SaftTextEncoding::html((string) $context['csrf_token']);
    $kladdeId = (int) ($viewState['kladde_id'] ?? 0);
    $heading = saft_t('saft.import.title|SAF-T import', $context);
    $fileLabel = saft_t('saft.import.file_label|Vælg SAF-T XML-fil', $context);
    $uploadBtn = saft_t('saft.import.upload_button|Upload og validér', $context);
    $noPostNote = saft_t('saft.import.no_postings_note|Intet er bogført i transaktioner. Gennemgå og bogfør de oprettede kassekladder manuelt.', $context);

    print "<div class=\"saft-card\">\n";
    print "<h2>{$heading}</h2>\n";
    print "<p>{$noPostNote}</p>\n";
    print "<form method=\"POST\" action=\"saftImport.php\" enctype=\"multipart/form-data\">\n";
    print "<input type=\"hidden\" name=\"csrf_token\" value=\"{$csrf}\">\n";
    print "<input type=\"hidden\" name=\"action\" value=\"upload\">\n";
    print "<input type=\"hidden\" name=\"kladde_id\" value=\"{$kladdeId}\">\n";
    print "<p><label>{$fileLabel}: <input type=\"file\" name=\"xml\" accept=\".xml,application/xml,text/xml\" required></label></p>\n";
    print "<p><button type=\"submit\" class=\"saft-btn-primary\">{$uploadBtn}</button></p>\n";
    print "</form>\n";
    print "</div>\n";
}

/**
 * @param array<string, mixed> $viewState
 * @param array<string, mixed> $context
 */
function saft_import_render_preview(array $viewState, array $context): void
{
    $plan = $viewState['plan'];
    $csrf = SaftTextEncoding::html((string) $context['csrf_token']);
    $token = SaftTextEncoding::html((string) $viewState['token']);
    $filename = SaftTextEncoding::html((string) $viewState['filename']);
    $kladdeId = (int) ($viewState['kladde_id'] ?? 0);

    $heading = saft_t('saft.import.preview_heading|Forhåndsvisning af SAF-T import (tørkørsel)', $context);
    $periodLabel = saft_t('saft.import.period|Periode', $context);
    $fyLabel = saft_t('saft.import.fiscal_year|Matchet regnskabsår', $context);

    print "<div class=\"saft-card\">\n";
    print "<h2>{$heading}</h2>\n";
    print "<p><strong>Fil:</strong> {$filename}";
    if (!empty($plan['version'])) {
        print " &mdash; <strong>SAF-T DK v" . SaftTextEncoding::html((string) $plan['version']) . "</strong>";
    }
    print "</p>\n";

    if (!empty($plan['period']['start']) && !empty($plan['period']['end'])) {
        $pStr = SaftTextEncoding::html($plan['period']['start'] . ' - ' . $plan['period']['end']);
        print "<p><strong>{$periodLabel}:</strong> {$pStr}</p>\n";
    }
    if (is_array($plan['fiscal_year'])) {
        $fyStr = SaftTextEncoding::html(sprintf(
            '#%d %s (%s - %s)',
            (int) $plan['fiscal_year']['kodenr'],
            (string) $plan['fiscal_year']['beskrivelse'],
            (string) $plan['fiscal_year']['start'],
            (string) $plan['fiscal_year']['end']
        ));
        print "<p><strong>{$fyLabel}:</strong> {$fyStr}</p>\n";
    }
    print "</div>\n";

    if (!$plan['valid_xml']) {
        $errHead = saft_t('saft.import.validation_errors_heading|XSD-valideringsfejl', $context);
        print "<div class=\"saft-err\"><h3>{$errHead}</h3><ul>\n";
        foreach ($plan['validation_errors'] as $err) {
            $linePrefix = ((int) $err['line']) > 0 ? ('Linje ' . (int) $err['line'] . ': ') : '';
            print '<li>' . SaftTextEncoding::html($linePrefix . (string) $err['message']) . "</li>\n";
        }
        print "</ul></div>\n";
    }

    if (!empty($plan['blocking_conflicts'])) {
        $confHead = saft_t('saft.import.conflicts_heading|Blokerende konflikter (import kan ikke gennemføres)', $context);
        print "<div class=\"saft-err\"><h3>{$confHead}</h3><ul>\n";
        foreach ($plan['blocking_conflicts'] as $conflict) {
            print '<li>' . SaftTextEncoding::html((string) $conflict) . "</li>\n";
        }
        print "</ul></div>\n";
    }

    if (!empty($plan['warnings'])) {
        $warnHead = saft_t('saft.import.warnings_heading|Advarsler', $context);
        print "<div class=\"saft-warn\"><h3>{$warnHead}</h3><ul>\n";
        foreach ($plan['warnings'] as $warning) {
            print '<li>' . SaftTextEncoding::html((string) $warning) . "</li>\n";
        }
        print "</ul></div>\n";
    }

    if ($plan['valid_xml']) {
        $accLbl = saft_t('saft.import.accounts|Kontoplan', $context);
        $custLbl = saft_t('saft.import.customers|Debitorer', $context);
        $suppLbl = saft_t('saft.import.suppliers|Kreditorer', $context);
        $openLbl = saft_t('saft.import.opening_balance|Åbningsbalance', $context);
        $txLbl = saft_t('saft.import.transactions|Transaktioner', $context);

        print "<div class=\"saft-card\">\n";
        print "<table class=\"saft-table\"><thead><tr><th>Område</th><th>Detaljer</th></tr></thead><tbody>\n";
        print sprintf(
            "<tr><td><strong>%s</strong></td><td>Nye: %d, Opdateres (beskrivelse/map_to): %d, Beholdes (ikke i filen): %d</td></tr>\n",
            $accLbl,
            (int) $plan['accounts']['new'],
            (int) $plan['accounts']['updated'],
            (int) $plan['accounts']['kept']
        );
        print sprintf(
            "<tr><td><strong>%s</strong></td><td>Nye: %d, Findes allerede (springes over): %d, Omnummererede: %d</td></tr>\n",
            $custLbl,
            (int) $plan['customers']['new'],
            (int) $plan['customers']['skipped'],
            count($plan['customers']['renumbered'])
        );
        print sprintf(
            "<tr><td><strong>%s</strong></td><td>Nye: %d, Findes allerede (springes over): %d, Omnummererede: %d</td></tr>\n",
            $suppLbl,
            (int) $plan['suppliers']['new'],
            (int) $plan['suppliers']['skipped'],
            count($plan['suppliers']['renumbered'])
        );
        print sprintf(
            "<tr><td><strong>%s</strong></td><td>Linjer: %d, Debet: %s, Kredit: %s, Kladder: %d</td></tr>\n",
            $openLbl,
            (int) $plan['opening_balance']['line_count'],
            SaftTextEncoding::html(SaftImportPlan::formatCents((int) $plan['opening_balance']['debit_cents'])),
            SaftTextEncoding::html(SaftImportPlan::formatCents((int) $plan['opening_balance']['credit_cents'])),
            (int) $plan['opening_balance']['kladde_count']
        );
        print sprintf(
            "<tr><td><strong>%s</strong></td><td>Journaler: %d, Transaktioner: %d, Linjer: %d, Kladder: %d</td></tr>\n",
            $txLbl,
            (int) $plan['transactions']['journal_count'],
            (int) $plan['transactions']['transaction_count'],
            (int) $plan['transactions']['line_count'],
            (int) $plan['transactions']['kladde_count']
        );
        print "</tbody></table>\n";
        print "</div>\n";

        saft_import_render_renumbered_table($plan['customers']['renumbered'], $plan['suppliers']['renumbered'], $context);
        saft_import_render_vat_report($plan['vat_report'], $context);
    }

    $confirmBtn = saft_t('saft.import.confirm_button|Bekræft og importér', $context);
    $cancelBtn = saft_t('saft.import.cancel_button|Annullér', $context);
    $noPostNote = saft_t('saft.import.no_postings_note|Intet er bogført i transaktioner. Gennemgå og bogfør de oprettede kassekladder manuelt.', $context);

    print "<div class=\"saft-card\">\n";
    print "<p>{$noPostNote}</p>\n";
    print "<div class=\"saft-actions\">\n";
    if (!empty($plan['can_import'])) {
        print "<form method=\"POST\" action=\"saftImport.php\">\n";
        print "<input type=\"hidden\" name=\"csrf_token\" value=\"{$csrf}\">\n";
        print "<input type=\"hidden\" name=\"action\" value=\"confirm\">\n";
        print "<input type=\"hidden\" name=\"token\" value=\"{$token}\">\n";
        print "<input type=\"hidden\" name=\"kladde_id\" value=\"{$kladdeId}\">\n";
        print "<button type=\"submit\" class=\"saft-btn-primary\">{$confirmBtn}</button>\n";
        print "</form>\n";
    }
    print "<form method=\"POST\" action=\"saftImport.php\">\n";
    print "<input type=\"hidden\" name=\"csrf_token\" value=\"{$csrf}\">\n";
    print "<input type=\"hidden\" name=\"action\" value=\"cancel\">\n";
    print "<input type=\"hidden\" name=\"token\" value=\"{$token}\">\n";
    print "<input type=\"hidden\" name=\"kladde_id\" value=\"{$kladdeId}\">\n";
    print "<button type=\"submit\" class=\"saft-btn-secondary\">{$cancelBtn}</button>\n";
    print "</form>\n";
    print "</div>\n</div>\n";
}

/**
 * @param array<string, mixed> $viewState
 * @param array<string, mixed> $context
 */
function saft_import_render_result(array $viewState, array $context): void
{
    $res = $viewState['result'];
    $counts = $res['counts'];
    $heading = saft_t('saft.import.result_heading|SAF-T import gennemført', $context);
    $noPostNote = saft_t('saft.import.no_postings_note|Intet er bogført i transaktioner. Gennemgå og bogfør de oprettede kassekladder manuelt.', $context);
    $kladderHeading = saft_t('saft.import.created_kladder|Oprettede kassekladder', $context);

    print "<div class=\"saft-ok\"><h2>{$heading}</h2><p>{$noPostNote}</p></div>\n";

    print "<div class=\"saft-card\">\n";
    print "<table class=\"saft-table\"><thead><tr><th>Område</th><th>Resultat</th></tr></thead><tbody>\n";
    print sprintf(
        "<tr><td>Kontoplan</td><td>Oprettet: %d, Opdateret: %d, Beholdte: %d</td></tr>\n",
        (int) $counts['accounts_inserted'],
        (int) $counts['accounts_updated'],
        (int) $counts['accounts_kept']
    );
    print sprintf(
        "<tr><td>Debitorer</td><td>Oprettet: %d, Sprunget over: %d</td></tr>\n",
        (int) $counts['customers_inserted'],
        (int) $counts['customers_skipped']
    );
    print sprintf(
        "<tr><td>Kreditorer</td><td>Oprettet: %d, Sprunget over: %d</td></tr>\n",
        (int) $counts['suppliers_inserted'],
        (int) $counts['suppliers_skipped']
    );
    print sprintf(
        "<tr><td>Åbningsbalance</td><td>%d linjer importeret (momsfri)</td></tr>\n",
        (int) $counts['opening_lines']
    );
    print sprintf(
        "<tr><td>Transaktioner</td><td>%d linjer importeret (momsfri)</td></tr>\n",
        (int) $counts['transaction_lines']
    );
    print "</tbody></table>\n";
    print "</div>\n";

    if (!empty($res['created_kladder'])) {
        $postDirectLbl = saft_t('saft.import.post_direct|Bogfør direkte', $context);
        $simDirectLbl = saft_t('saft.import.simulate_direct|Simulér direkte', $context);
        print "<div class=\"saft-card\"><h3>{$kladderHeading}</h3><ul>\n";
        foreach ($res['created_kladder'] as $k) {
            $id = (int) $k['id'];
            $note = SaftTextEncoding::html((string) $k['note']);
            $lines = (int) $k['line_count'];
            print "<li><a href=\"kassekladde.php?kladde_id={$id}\">Kladde #{$id}: {$note}</a> ({$lines} linjer)";
            if ($lines > 0) {
                print " &mdash; <a href=\"bogfor.php?kladde_id={$id}&amp;funktion=bogfor\">{$postDirectLbl}</a>";
                print " | <a href=\"bogfor.php?kladde_id={$id}&amp;funktion=simuler\">{$simDirectLbl}</a>";
            }
            print "</li>\n";
        }
        print "</ul></div>\n";
    }

    if (!empty($res['warnings'])) {
        $warnHead = saft_t('saft.import.warnings_heading|Advarsler', $context);
        print "<div class=\"saft-warn\"><h3>{$warnHead}</h3><ul>\n";
        foreach ($res['warnings'] as $warning) {
            print '<li>' . SaftTextEncoding::html((string) $warning) . "</li>\n";
        }
        print "</ul></div>\n";
    }

    saft_import_render_renumbered_table($res['customers_renumbered'] ?? array(), $res['suppliers_renumbered'] ?? array(), $context);
    saft_import_render_vat_report($res['vat_report'] ?? array(), $context);
}

/**
 * @param list<array{file_id: string, kontonr: string, name: string}> $customersRenumbered
 * @param list<array{file_id: string, kontonr: string, name: string}> $suppliersRenumbered
 * @param array<string, mixed> $context
 */
function saft_import_render_renumbered_table(array $customersRenumbered, array $suppliersRenumbered, array $context): void
{
    if ($customersRenumbered === array() && $suppliersRenumbered === array()) {
        return;
    }
    $heading = saft_t('saft.import.renumbered_heading|Omnummererede debitorer og kreditorer', $context);
    print "<div class=\"saft-card\"><h3>{$heading}</h3>\n";
    print "<table class=\"saft-table\"><thead><tr><th>Type</th><th>SAF-T ID</th><th>Saldi kontonr</th><th>Navn</th></tr></thead><tbody>\n";
    foreach ($customersRenumbered as $row) {
        print '<tr><td>Debitor</td><td>' . SaftTextEncoding::html((string) $row['file_id'])
            . '</td><td>' . SaftTextEncoding::html((string) $row['kontonr'])
            . '</td><td>' . SaftTextEncoding::html((string) $row['name']) . "</td></tr>\n";
    }
    foreach ($suppliersRenumbered as $row) {
        print '<tr><td>Kreditor</td><td>' . SaftTextEncoding::html((string) $row['file_id'])
            . '</td><td>' . SaftTextEncoding::html((string) $row['kontonr'])
            . '</td><td>' . SaftTextEncoding::html((string) $row['name']) . "</td></tr>\n";
    }
    print "</tbody></table></div>\n";
}

/**
 * @param list<array<string, mixed>> $vatReport
 * @param array<string, mixed> $context
 */
function saft_import_render_vat_report(array $vatReport, array $context): void
{
    $heading = saft_t('saft.import.vat_report_heading|Momsrapport (TaxTable)', $context);
    $note = saft_t('saft.import.vat_note|Kun rapport: Saldi opretter eller ændrer ikke momsgrupper og sætter ikke kontoplan.moms automatisk.', $context);

    print "<div class=\"saft-card\"><h3>{$heading}</h3><p>{$note}</p>\n";
    if ($vatReport === array()) {
        print "<p>-</p></div>\n";
        return;
    }

    $statusLabels = array(
        'entydig' => saft_t('saft.import.vat_status_unambiguous|Entydig', $context),
        'flertydig' => saft_t('saft.import.vat_status_ambiguous|Flertydig', $context),
        'ingen' => saft_t('saft.import.vat_status_none|Ingen', $context),
    );

    print "<table class=\"saft-table\"><thead><tr><th>Kode</th><th>Beskrivelse</th><th>Sats (%)</th><th>Standardkode</th><th>Matchende Saldi momsgrupper</th><th>Status</th></tr></thead><tbody>\n";
    foreach ($vatReport as $row) {
        $statusKey = (string) ($row['status'] ?? 'ingen');
        $statusText = $statusLabels[$statusKey] ?? SaftTextEncoding::html($statusKey);
        $groups = !empty($row['matched_groups'])
            ? SaftTextEncoding::html(implode(', ', $row['matched_groups']))
            : '-';
        print '<tr><td>' . SaftTextEncoding::html((string) ($row['tax_code'] ?? ''))
            . '</td><td>' . SaftTextEncoding::html((string) ($row['description'] ?? ''))
            . '</td><td>' . SaftTextEncoding::html((string) ($row['tax_percentage'] ?? ''))
            . '</td><td>' . SaftTextEncoding::html((string) ($row['standard_tax_code'] ?? '-'))
            . '</td><td>' . $groups
            . '</td><td><strong>' . $statusText . "</strong></td></tr>\n";
    }
    print "</tbody></table></div>\n";
}
