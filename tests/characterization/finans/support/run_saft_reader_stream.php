<?php
// --- tests/characterization/finans/support/run_saft_reader_stream.php --- ver 5.1.1 --- 2026-12-12 ---
// Copyright (c) 2026 Danosoft ApS
// SPDX-License-Identifier: GPL-2.0-or-later
// 20261128 CL/LH Child-process runner for bounded-memory SAF-T XSD validation, streaming, and dry-run planning test.
// 20261129 CL/LH Stream per-line without transaction buffering and report OS peak RSS (VmHWM / ru_maxrss).
// 20261129 CL/LH Update snapshot shape to prior_import_kladde_ids and pass active fiscal year 1 to SaftImportPlan::build().
// 20261212 CDX/AST Report the plan's blocking conflicts instead of the removed skipped_volume_cap flag.

require_once __DIR__ . '/../../../../includes/saftImport/SaftReader.php';
require_once __DIR__ . '/../../../../includes/saftImport/SaftImportPlan.php';

if ($argc < 2) {
    fwrite(STDERR, "Usage: php run_saft_reader_stream.php <saft-xml-path>\n");
    exit(2);
}

/**
 * Read OS-level peak resident set size in bytes (Linux VmHWM, falling back to getrusage ru_maxrss).
 */
function saft_test_os_peak_rss_bytes(): int
{
    if (is_readable('/proc/self/status')) {
        $status = file_get_contents('/proc/self/status');
        if (is_string($status) && preg_match('/^VmHWM:\s+(\d+)\s+kB$/m', $status, $m) === 1) {
            return ((int) $m[1]) * 1024;
        }
    }
    if (function_exists('getrusage')) {
        $ru = getrusage();
        if (is_array($ru) && isset($ru['ru_maxrss'])) {
            return ((int) $ru['ru_maxrss']) * 1024;
        }
    }
    return 0;
}

$filePath = (string) $argv[1];
$reader = new SaftReader();

$validation = $reader->validate($filePath);
if (!$validation['valid']) {
    echo json_encode(array(
        'valid' => false,
        'version' => $validation['version'],
        'errors' => $validation['errors'],
        'peak_memory_bytes' => memory_get_peak_usage(true),
        'os_peak_rss_bytes' => saft_test_os_peak_rss_bytes(),
    ), JSON_UNESCAPED_SLASHES) . "\n";
    exit(1);
}

$debitCents = 0;
$creditCents = 0;

$summary = $reader->stream($filePath, array(
    'onTransactionLine' => static function (array $line) use (&$debitCents, &$creditCents): void {
        if ($line['debit_amount'] !== null) {
            $parsed = SaftImportPlan::parseAmountCents((string) $line['debit_amount']);
            if ($parsed['ok']) {
                $debitCents += $parsed['cents'];
            }
        }
        if ($line['credit_amount'] !== null) {
            $parsed = SaftImportPlan::parseAmountCents((string) $line['credit_amount']);
            if ($parsed['ok']) {
                $creditCents += $parsed['cents'];
            }
        }
    },
), false);

$planner = new SaftImportPlan($reader);
$snapshot = array(
    'transaktioner_count' => 0,
    'prior_import_kladde_ids' => array(),
    'active_regnaar' => 1,
    'fiscal_years' => array(
        array('kodenr' => 1, 'beskrivelse' => '2026', 'start' => '2026-01-01', 'end' => '2026-12-31'),
    ),
    'party_groups' => array(
        'DG' => array(array('kodenr' => 1, 'beskrivelse' => 'Debitorer', 'fiscal_year' => 1)),
        'KG' => array(array('kodenr' => 1, 'beskrivelse' => 'Kreditorer', 'fiscal_year' => 1)),
    ),
    'vat_groups' => array(
        array('art' => 'SM', 'kode' => 'S', 'kodenr' => 1, 'beskrivelse' => 'Salgsmoms', 'account' => '7680', 'rate' => '25', 'fiscal_year' => 1),
    ),
    'existing_adresser' => array('D' => array(), 'K' => array()),
    'kontoplan_by_fy' => array(1 => array()),
);
$plan = $planner->build($filePath, $snapshot, 'UTF8', 'postgresql', true, 1);

echo json_encode(array(
    'valid' => true,
    'version' => $summary['version'],
    'counts' => $summary['counts'],
    'debit_cents' => $debitCents,
    'credit_cents' => $creditCents,
    'plan_can_import' => $plan['can_import'],
    'plan_line_count' => $plan['transactions']['line_count'],
    'plan_conflicts' => $plan['blocking_conflicts'],
    'memory_limit' => ini_get('memory_limit'),
    'peak_memory_bytes' => memory_get_peak_usage(true),
    'peak_memory_emalloc_bytes' => memory_get_peak_usage(false),
    'os_peak_rss_bytes' => saft_test_os_peak_rss_bytes(),
), JSON_UNESCAPED_SLASHES) . "\n";
