<?php
// --- tests/characterization/finans/support/saft_import_fixture_helper.php --- ver 5.1.1 --- 2026-12-12 ---
// Copyright (c) 2026 Danosoft ApS
// SPDX-License-Identifier: GPL-2.0-or-later
// 20261128 CL/LH Helper to derive an XSD-valid, balanced, in-period 2026 copy of ERST SAF-T 2.1 for DB import tests.
// 20261129 CL/LH Use postable equity balance-sheet account 6940 (S) instead of result transfer account 6935 (R) for opening credit balance.
// 20261212 CDX/AST Derive synthetic balanced files for the import database tests.

/**
 * Derive an XSD-valid, balanced, in-period 2026 SAF-T 2.1 XML file from ERST's public 2.1 example.
 *
 * The unmodified ERST 2.1 example intentionally contains three accounting inconsistencies
 * (2023 transaction dates inside a 2026 SelectionCriteria period, an unbalanced 1110 vs 1100
 * Journal 03 transaction, and an unmapped AccountID 123456 on line 13) and zero opening balances.
 * This helper keeps all 485 accounts, customer, supplier, tax table and 3 journals/13 lines while:
 * - adding balanced opening balances (50,000.00 debit on 6480, 50,000.00 credit on 6940),
 * - aligning TransactionDate / SystemEntryDate / GLPostingDate to 2026-02-01..2026-03-05,
 * - fixing line 13 to AccountID 6480 and CreditAmount 1110 (balancing Tx 3 and TotalDebit/TotalCredit).
 */
function saft_test_write_balanced_v21_copy(string $sourceFixturePath): string
{
    $xml = file_get_contents($sourceFixturePath);
    if ($xml === false) {
        throw new RuntimeException('Unable to read SAF-T 2.1 fixture: ' . $sourceFixturePath);
    }

    // 1. Add balanced opening balances on two real postable balance-sheet accounts (6480 bank, 6940 equity).
    $xml = preg_replace(
        '/(<AccountID>6480<\/AccountID>.*?<OpeningDebitBalance>)0(<\/OpeningDebitBalance>)/s',
        '${1}50000.00${2}',
        $xml,
        1
    );
    // Replace OpeningDebitBalance on 6940 with OpeningCreditBalance 50000.00 (XSD choice element).
    $xml = preg_replace(
        '/(<AccountID>6940<\/AccountID>.*?)<OpeningDebitBalance>0<\/OpeningDebitBalance>/s',
        '${1}<OpeningCreditBalance>50000.00</OpeningCreditBalance>',
        $xml,
        1
    );

    // 2. Align all 2023 transaction dates/years into fiscal year 2026 to match SelectionCriteria.
    $xml = str_replace('<PeriodYear>2023</PeriodYear>', '<PeriodYear>2026</PeriodYear>', $xml);
    $xml = str_replace('<TransactionDate>2023-', '<TransactionDate>2026-', $xml);
    $xml = str_replace('<SystemEntryDate>2023-', '<SystemEntryDate>2026-', $xml);
    $xml = str_replace('<GLPostingDate>2023-', '<GLPostingDate>2026-', $xml);

    // 3. Fix Journal 03 / Tx 3 / Line 13: valid account 6480 and balanced credit amount 1110.
    $xml = str_replace('<AccountID>123456</AccountID>', '<AccountID>6480</AccountID>', $xml);
    $xml = preg_replace(
        '/(<RecordID>13<\/RecordID>.*?<CreditAmount>\s*<Amount>)1100(<\/Amount>\s*<CurrencyCode>DKK<\/CurrencyCode>\s*<CurrencyAmount>)1100(<\/CurrencyAmount>)/s',
        '${1}1110${2}1110${3}',
        $xml,
        1
    );
    $xml = str_replace('<TotalDebit>61100</TotalDebit>', '<TotalDebit>61110</TotalDebit>', $xml);
    $xml = str_replace('<TotalCredit>61100</TotalCredit>', '<TotalCredit>61110</TotalCredit>', $xml);

    $tmpPath = sys_get_temp_dir() . '/saldi-saft-v21-balanced-' . bin2hex(random_bytes(8)) . '.xml';
    if (file_put_contents($tmpPath, $xml) === false) {
        throw new RuntimeException('Unable to write temp SAF-T fixture: ' . $tmpPath);
    }
    return $tmpPath;
}
