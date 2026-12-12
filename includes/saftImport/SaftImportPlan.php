<?php
// --- includes/saftImport/SaftImportPlan.php --- ver 5.1.1 --- 2026-12-12 ---
// Copyright (c) 2026 Danosoft ApS
// SPDX-License-Identifier: GPL-2.0-or-later
// 20261128 CL/LH Implement dry-run Danish SAF-T import planner with conflict detection and VAT mapping report.
// 20261129 CL/LH Enforce DKK header currency, exact decimal capacity parsing, AccountID collision checks, primo/postable-account guards, chronological periods, fiscal-year-scoped party/VAT groups, exact ERST standard chart lookup, 1000-line transaction cap, string party numbering, and line-level streaming.
// 20261129 CL/LH Replace kladdenote-based double-import guard with settings (var_grp='saftImport') lookup against existing kladdeliste IDs.
// 20261129 CL/LH Exclude soft-deleted fiscal years (box10) and require the matched fiscal year to be the session's active regnaar.
// 20261212 CDX/AST Refuse a file over the 50,000-line cap as a whole instead of skipping its transactions; refuse texts finans/bogfor.php would print unescaped; list file sections that are not imported.

require_once __DIR__ . '/SaftReader.php';
require_once __DIR__ . '/SaftStandardAccounts.php';
require_once __DIR__ . '/SaftTextEncoding.php';

/**
 * Dry-run planner for Danish SAF-T standard-file import.
 *
 * Performs NO database writes. Validates the file via SaftReader, checks all Saldi preconditions
 * against the active tenant database (or an injected snapshot for pure/offline checks), classifies
 * accounts/customers/suppliers, builds the report-only TaxTable VAT mapping, validates opening and
 * transaction balances via line-level streaming (O(1) memory even for a single 100k-line transaction),
 * and computes kladde chunking.
 */
final class SaftImportPlan
{
    public const IMPORT_MARKER = 'SAF-T import';

    public const SETTINGS_GROUP = 'saftImport';

    public const SETTINGS_NAME = 'import';

    public const MAX_LINES_PER_KLADDE = 1000;

    public const MAX_TRANSACTION_LINES = 50000;

    /**
     * Maximum absolute amount in cents (øre) that fits kassekladde.amount NUMERIC(15,3)
     * (12 integer digits => 999,999,999,999.99).
     */
    public const MAX_AMOUNT_CENTS = 99999999999999;

    private const MAX_LISTED_ERRORS = 20;

    /** @var array<string, int> Column length limits for adresser varchar fields. */
    private const ADRESSER_LENGTHS = array(
        'firmanavn' => 90,
        'addr1' => 60,
        'addr2' => 60,
        'postnr' => 10,
        'bynavn' => 60,
        'land' => 60,
        'kontakt' => 60,
        'tlf' => 60,
        'email' => 60,
        'cvrnr' => 20,
    );

    private SaftReader $reader;

    public function __construct(?SaftReader $reader = null)
    {
        $this->reader = $reader ?? new SaftReader();
    }

    /**
     * Derive Saldi kontoplan.kontotype ('D' drift or 'S' status) from the authoritative ERST Standardkontoplan.
     *
     * Only official ERST StandardAccountIDs in SaftStandardAccounts::MAP return derived = true.
     * Unknown or missing StandardAccountIDs fall back to 'D' with derived = false (warning shown on preview).
     *
     * @return array{
     *   kontotype: string,  'D' or 'S'.
     *   derived: bool,      True when StandardAccountID exists in the official ERST standard chart.
     * }
     */
    public static function deriveKontotype(?string $standardAccountId): array
    {
        if ($standardAccountId !== null) {
            $trimmed = trim($standardAccountId);
            if ($trimmed !== '' && isset(SaftStandardAccounts::MAP[$trimmed])) {
                return array(
                    'kontotype' => SaftStandardAccounts::MAP[$trimmed],
                    'derived' => true,
                );
            }
        }
        return array('kontotype' => 'D', 'derived' => false);
    }

    /**
     * Strictly parse an XSD decimal amount string into signed integer cents (øre) without float conversion.
     *
     * Checks kassekladde.amount NUMERIC(15,3) capacity (<= 12 integer digits, i.e. 999,999,999,999.99).
     *
     * @return array{
     *   ok: bool,          True when the string is a valid decimal within column capacity.
     *   cents: int,        Signed cents (0 when null/empty or invalid).
     *   overflow: bool,    True when the value exceeds NUMERIC(15,3) capacity.
     *   present: bool,     True when a non-empty string was supplied.
     * }
     */
    public static function parseAmountCents(?string $amount): array
    {
        if ($amount === null) {
            return array('ok' => true, 'cents' => 0, 'overflow' => false, 'present' => false);
        }
        $trimmed = trim($amount);
        if ($trimmed === '') {
            return array('ok' => true, 'cents' => 0, 'overflow' => false, 'present' => false);
        }

        if (preg_match('/^([+-])?(?:(\d+)(?:\.(\d+))?|\.(\d+))$/', $trimmed, $m) !== 1) {
            return array('ok' => false, 'cents' => 0, 'overflow' => false, 'present' => true);
        }

        $negative = ($m[1] ?? '') === '-';
        $intPart = isset($m[2]) && $m[2] !== '' ? ltrim($m[2], '0') : '';
        $fracPart = '';
        if (isset($m[3]) && $m[3] !== '') {
            $fracPart = $m[3];
        } elseif (isset($m[4]) && $m[4] !== '') {
            $fracPart = $m[4];
        }

        if ($intPart === '') {
            $intPart = '0';
        }

        // Fast string-length overflow guard before touching PHP integers (max 12 integer digits).
        if (strlen($intPart) > 12) {
            return array('ok' => false, 'cents' => 0, 'overflow' => true, 'present' => true);
        }

        $paddedFrac = str_pad($fracPart, 3, '0');
        $fracCents = (int) substr($paddedFrac, 0, 2);
        $thirdDigit = (int) substr($paddedFrac, 2, 1);

        $intVal = (int) $intPart;
        $absCents = ($intVal * 100) + $fracCents;
        if ($thirdDigit >= 5) {
            $absCents++;
        }

        if ($absCents > self::MAX_AMOUNT_CENTS) {
            return array('ok' => false, 'cents' => 0, 'overflow' => true, 'present' => true);
        }

        $signedCents = $negative && $absCents !== 0 ? -$absCents : $absCents;
        return array('ok' => true, 'cents' => $signedCents, 'overflow' => false, 'present' => true);
    }

    /**
     * Format signed integer cents into an exact decimal string with 2 fractional digits (no float math).
     */
    public static function formatCents(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $abs = abs($cents);
        $whole = intdiv($abs, 100);
        $rem = $abs % 100;
        return sprintf('%s%d.%02d', $sign, $whole, $rem);
    }

    /**
     * Backwards-compatible wrapper returning signed cents for valid amounts (throws on overflow/invalid).
     */
    public static function amountToCents(?string $amount): int
    {
        $parsed = self::parseAmountCents($amount);
        if (!$parsed['ok']) {
            throw new RangeException(sprintf('SAF-T beløb "%s" overstiger kapaciteten eller er ugyldigt.', (string) $amount));
        }
        return $parsed['cents'];
    }

    /**
     * Strip an optional leading 2-letter ISO country prefix from a TaxRegistrationNumber (e.g. DK19551101 -> 19551101).
     */
    public static function extractCvrNumber(array $party): string
    {
        if (!empty($party['tax_registrations'])) {
            foreach ($party['tax_registrations'] as $reg) {
                $raw = trim((string) ($reg['tax_registration_number'] ?? ''));
                if ($raw !== '') {
                    $stripped = preg_replace('/^[A-Za-z]{2}/', '', $raw);
                    return trim((string) $stripped);
                }
            }
        }
        $cvr = trim((string) ($party['cvr'] ?? ''));
        if ($cvr !== '') {
            $stripped = preg_replace('/^[A-Za-z]{2}/', '', $cvr);
            return trim((string) $stripped);
        }
        $regNo = trim((string) ($party['registration_number'] ?? ''));
        if ($regNo !== '') {
            $stripped = preg_replace('/^[A-Za-z]{2}/', '', $regNo);
            return trim((string) $stripped);
        }
        return '';
    }

    /**
     * Build a complete dry-run import plan against the current Saldi database connection (or an injected DB snapshot).
     *
     * @param string $filePath Path to the SAF-T XML file.
     * @param array<string, mixed>|null $dbSnapshot Optional preloaded DB state for offline/unit tests.
     * @param string $dbEncode Active tenant encoding ('UTF8' or 'LATIN9').
     * @param string $dbType Active database driver ('postgresql' or 'mysqli').
     * @param bool $validateFirst Validate XML against matching XSD before streaming (default true).
     * @param int $activeRegnaar Active session fiscal year kodenr ($regnaar); matched year must equal this.
     *
     * @return array<string, mixed>
     */
    public function build(
        string $filePath,
        ?array $dbSnapshot = null,
        string $dbEncode = 'UTF8',
        string $dbType = 'postgresql',
        bool $validateFirst = true,
        int $activeRegnaar = 0
    ): array {
        if ($validateFirst) {
            $validation = $this->reader->validate($filePath);
            if (!$validation['valid']) {
                return $this->invalidXmlPlan($validation);
            }
            $version = $validation['version'];
        } else {
            $detected = $this->reader->detectVersion($filePath);
            if (!$detected['valid']) {
                return $this->invalidXmlPlan(array(
                    'version' => $detected['version'],
                    'errors' => $detected['errors'],
                    'total_errors' => count($detected['errors']),
                ));
            }
            $version = $detected['version'];
        }

        $state = $dbSnapshot ?? $this->loadTenantState($dbEncode, $dbType);
        $effectiveActiveRegnaar = $activeRegnaar > 0
            ? $activeRegnaar
            : (int) ($state['active_regnaar'] ?? 0);
        $blockingConflicts = array();
        $warnings = array();

        if ($state['transaktioner_count'] > 0) {
            $blockingConflicts[] = sprintf(
                'Regnskabet har posteringer (%d rækker i transaktioner). SAF-T import kan kun køres på et regnskab uden posteringer.',
                $state['transaktioner_count']
            );
        }

        $priorKladdeIds = array();
        foreach (($state['prior_import_kladde_ids'] ?? array()) as $rawId) {
            $id = (int) $rawId;
            if ($id > 0) {
                $priorKladdeIds[$id] = $id;
            }
        }
        if ($priorKladdeIds !== array()) {
            ksort($priorKladdeIds);
            $ids = array();
            foreach ($priorKladdeIds as $id) {
                $ids[] = '#' . $id;
            }
            $blockingConflicts[] = sprintf(
                'Der findes allerede en tidligere SAF-T import (kladde %s). Slet disse kladder først for at undgå dobbeltimport.',
                implode(', ', $ids)
            );
        }

        // Stream the validated file once, line-by-line, keeping total RSS bounded even on one 100k-line transaction.
        $header = null;
        $periodStart = null;
        $periodEnd = null;
        $periodSource = null;
        $matchedFy = null;
        $fyEvaluatedFromHeader = false;

        $fileAccounts = array();
        $fileAccountSet = array();
        $rawAccountIdsByCanonical = array();
        $collidingAccounts = array();
        $invalidAccountIds = array();
        $invalidAccountIdTotal = 0;

        $openingLines = array();
        $openingDebitCents = 0;
        $openingCreditCents = 0;
        $openingOverflowErrors = array();
        $openingOverflowTotal = 0;

        $fileCustomers = array();
        $fileSuppliers = array();
        $fileTaxCodes = array();

        $journalCount = 0;
        $transactionCount = 0;
        $lineCount = 0;
        $foreignCurrencyLines = 0;
        $minTxDate = null;
        $maxTxDate = null;

        $unbalancedTxs = array();
        $unbalancedTxTotal = 0;

        $outOfRangeTxs = array();
        $outOfRangeTxTotal = 0;

        $unknownLineAccounts = array();
        $unknownLineAccountSeen = array();
        $unknownLineAccountTotal = 0;

        $nonPostableAccounts = array();
        $nonPostableAccountSeen = array();
        $nonPostableAccountTotal = 0;

        $overflowLineErrors = array();
        $overflowLineTotal = 0;

        $oversizedTxs = array();
        $oversizedTxTotal = 0;

        /** @var list<string> $unsafeTexts File texts that the posting confirmation (finans/bogfor.php) would print unescaped. */
        $unsafeTexts = array();

        // Track per-transaction streaming accumulators (zero line buffering).
        $txDebitCents = 0;
        $txCreditCents = 0;
        $txLineCount = 0;
        $txHadOverflow = false;
        $txUsedCanonicalAccounts = array();

        // Track kladde chunk counts per journal as transactions stream.
        $currentChunkLines = 0;
        $journalKladdeCount = 0;

        // Existing kontoplan keyed by canonical kontonr string (loaded once matchedFy is known).
        $existingKontoplan = array();
        $existingKontoplanLoaded = false;

        $loadKontoplanForFy = function (?array $fy) use (&$existingKontoplan, &$existingKontoplanLoaded, $state, $dbEncode, $dbType, $dbSnapshot): void {
            if ($existingKontoplanLoaded || $fy === null) {
                return;
            }
            $existingKontoplanLoaded = true;
            $fyCode = (int) $fy['kodenr'];
            if (isset($state['kontoplan_by_fy'][$fyCode])) {
                $existingKontoplan = $state['kontoplan_by_fy'][$fyCode];
            } elseif ($dbSnapshot === null) {
                $existingKontoplan = $this->queryKontoplanForYear($fyCode, $dbEncode, $dbType);
            }
        };

        $recordNonPostableIfNeeded = function (string $canonicalAcc, string $contextLabel) use (
            &$existingKontoplan,
            &$nonPostableAccounts,
            &$nonPostableAccountSeen,
            &$nonPostableAccountTotal
        ): void {
            if (!isset($existingKontoplan[$canonicalAcc])) {
                return;
            }
            $existing = $existingKontoplan[$canonicalAcc];
            $reason = $this->nonPostableReason($existing);
            if ($reason === null) {
                return;
            }
            if (!isset($nonPostableAccountSeen[$canonicalAcc])) {
                $nonPostableAccountSeen[$canonicalAcc] = true;
                $nonPostableAccountTotal++;
                if (count($nonPostableAccounts) < self::MAX_LISTED_ERRORS) {
                    $nonPostableAccounts[] = sprintf('%s (%s, %s)', $canonicalAcc, $reason, $contextLabel);
                }
            }
        };

        $streamSummary = $this->reader->stream($filePath, array(
            'onHeader' => function (array $h) use (
                &$header,
                &$periodStart,
                &$periodEnd,
                &$periodSource,
                &$matchedFy,
                &$fyEvaluatedFromHeader,
                &$blockingConflicts,
                $state,
                $effectiveActiveRegnaar,
                $loadKontoplanForFy
            ): void {
                $header = $h;
                $defaultCurrency = strtoupper(trim((string) ($h['default_currency_code'] ?? '')));
                if ($defaultCurrency !== 'DKK') {
                    $blockingConflicts[] = sprintf(
                        'Filens standardvaluta (DefaultCurrencyCode) er "%s". SAF-T import understøtter kun DKK som grundvaluta.',
                        $defaultCurrency !== '' ? $defaultCurrency : '(mangler)'
                    );
                }

                $sc = $h['selection_criteria'] ?? array();
                if (!empty($sc['selection_start_date']) && !empty($sc['selection_end_date'])) {
                    $periodStart = (string) $sc['selection_start_date'];
                    $periodEnd = (string) $sc['selection_end_date'];
                    $periodSource = 'SelectionCriteria';
                    $fyMatch = $this->matchFiscalYear($state['fiscal_years'], $periodStart, $periodEnd, $effectiveActiveRegnaar);
                    $matchedFy = $fyMatch['matched'];
                    if ($fyMatch['conflict'] !== null) {
                        $blockingConflicts[] = $fyMatch['conflict'];
                    }
                    $fyEvaluatedFromHeader = true;
                    $loadKontoplanForFy($matchedFy);
                }
            },
            'onAccount' => function (array $acc) use (
                &$fileAccounts,
                &$fileAccountSet,
                &$rawAccountIdsByCanonical,
                &$collidingAccounts,
                &$invalidAccountIds,
                &$invalidAccountIdTotal,
                &$openingLines,
                &$openingDebitCents,
                &$openingCreditCents,
                &$openingOverflowErrors,
                &$openingOverflowTotal,
                $recordNonPostableIfNeeded
            ): void {
                $rawId = trim((string) ($acc['account_id'] ?? ''));
                if (!$this->isValidKontonr($rawId)) {
                    $invalidAccountIdTotal++;
                    if (count($invalidAccountIds) < self::MAX_LISTED_ERRORS) {
                        $invalidAccountIds[] = $rawId !== '' ? $rawId : '(tom)';
                    }
                    return;
                }

                $canonicalId = $this->canonicalKontonr($rawId);
                if (isset($rawAccountIdsByCanonical[$canonicalId])) {
                    $rawAccountIdsByCanonical[$canonicalId][] = $rawId;
                    $collidingAccounts[$canonicalId] = $rawAccountIdsByCanonical[$canonicalId];
                    return;
                }
                $rawAccountIdsByCanonical[$canonicalId] = array($rawId);
                $fileAccountSet[$canonicalId] = true;
                $fileAccounts[$canonicalId] = $acc;

                $openD = self::parseAmountCents($acc['opening_debit_balance'] ?? null);
                $openC = self::parseAmountCents($acc['opening_credit_balance'] ?? null);
                if (!$openD['ok'] || !$openC['ok']) {
                    $openingOverflowTotal++;
                    if (count($openingOverflowErrors) < self::MAX_LISTED_ERRORS) {
                        $badVal = !$openD['ok']
                            ? (string) ($acc['opening_debit_balance'] ?? '')
                            : (string) ($acc['opening_credit_balance'] ?? '');
                        $openingOverflowErrors[] = sprintf('Konto %s (%s)', $rawId, $badVal);
                    }
                    return;
                }

                $net = $openD['cents'] - $openC['cents'];
                if ($net > 0) {
                    if ($net > self::MAX_AMOUNT_CENTS) {
                        $openingOverflowTotal++;
                        if (count($openingOverflowErrors) < self::MAX_LISTED_ERRORS) {
                            $openingOverflowErrors[] = sprintf('Konto %s (netto åbningsbalance overstiger grænse)', $rawId);
                        }
                        return;
                    }
                    $openingDebitCents += $net;
                    $openingLines[] = array(
                        'kontonr' => $canonicalId,
                        'description' => trim((string) ($acc['account_description'] ?? '')),
                        'side' => 'D',
                        'amount_cents' => $net,
                    );
                    $recordNonPostableIfNeeded($canonicalId, 'åbningsbalance');
                } elseif ($net < 0) {
                    $absNet = -$net;
                    if ($absNet > self::MAX_AMOUNT_CENTS) {
                        $openingOverflowTotal++;
                        if (count($openingOverflowErrors) < self::MAX_LISTED_ERRORS) {
                            $openingOverflowErrors[] = sprintf('Konto %s (netto åbningsbalance overstiger grænse)', $rawId);
                        }
                        return;
                    }
                    $openingCreditCents += $absNet;
                    $openingLines[] = array(
                        'kontonr' => $canonicalId,
                        'description' => trim((string) ($acc['account_description'] ?? '')),
                        'side' => 'K',
                        'amount_cents' => $absNet,
                    );
                    $recordNonPostableIfNeeded($canonicalId, 'åbningsbalance');
                }
            },
            'onCustomer' => function (array $cust) use (&$fileCustomers): void {
                $fileCustomers[] = $cust;
            },
            'onSupplier' => function (array $supp) use (&$fileSuppliers): void {
                $fileSuppliers[] = $supp;
            },
            'onTaxCode' => function (array $tax) use (&$fileTaxCodes): void {
                $fileTaxCodes[] = $tax;
            },
            'onJournal' => function (array $journal) use (&$journalCount, &$currentChunkLines, &$unsafeTexts): void {
                $journalCount++;
                // JournalID and Description become kladdeliste.kladdenote, which bogfor.php prints in value='...'.
                foreach (array('journal_id', 'description') as $field) {
                    $value = (string) ($journal[$field] ?? '');
                    if (strpbrk($value, "<'") !== false) {
                        $unsafeTexts[] = sprintf('Journal %s', $value);
                    }
                }
                $currentChunkLines = 0;
            },
            'onTransactionStart' => function (array $tx) use (
                &$transactionCount,
                &$minTxDate,
                &$maxTxDate,
                &$outOfRangeTxs,
                &$outOfRangeTxTotal,
                &$matchedFy,
                &$fyEvaluatedFromHeader,
                &$txDebitCents,
                &$txCreditCents,
                &$txLineCount,
                &$txHadOverflow
            ): void {
                $transactionCount++;
                $txDebitCents = 0;
                $txCreditCents = 0;
                $txLineCount = 0;
                $txHadOverflow = false;

                $txDate = trim((string) ($tx['transaction_date'] ?? ''));
                if ($txDate !== '') {
                    if ($minTxDate === null || $txDate < $minTxDate) {
                        $minTxDate = $txDate;
                    }
                    if ($maxTxDate === null || $txDate > $maxTxDate) {
                        $maxTxDate = $txDate;
                    }
                }

                if ($fyEvaluatedFromHeader && $matchedFy !== null && $txDate !== '') {
                    if ($txDate < $matchedFy['start'] || $txDate > $matchedFy['end']) {
                        $outOfRangeTxTotal++;
                        if (count($outOfRangeTxs) < self::MAX_LISTED_ERRORS) {
                            $outOfRangeTxs[] = sprintf(
                                'Journal %s / Tx %s (%s)',
                                (string) ($tx['journal_id'] ?? ''),
                                (string) ($tx['transaction_id'] ?? ''),
                                $txDate
                            );
                        }
                    }
                }
            },
            'onTransactionLine' => function (array $line, array $tx) use (
                &$lineCount,
                &$txLineCount,
                &$txDebitCents,
                &$txCreditCents,
                &$txHadOverflow,
                &$foreignCurrencyLines,
                &$unknownLineAccounts,
                &$unknownLineAccountSeen,
                &$unknownLineAccountTotal,
                &$overflowLineErrors,
                &$overflowLineTotal,
                &$txUsedCanonicalAccounts,
                &$fileAccountSet,
                &$existingKontoplan,
                $recordNonPostableIfNeeded
            ): void {
                $lineCount++;
                $txLineCount++;

                $rawAccId = trim((string) ($line['account_id'] ?? ''));
                $canonicalAcc = $this->isValidKontonr($rawAccId) ? $this->canonicalKontonr($rawAccId) : null;

                $inFile = $canonicalAcc !== null && isset($fileAccountSet[$canonicalAcc]);
                $inDb = $canonicalAcc !== null && isset($existingKontoplan[$canonicalAcc]);
                if (!$inFile && !$inDb) {
                    $label = $rawAccId !== '' ? $rawAccId : '(tom)';
                    if (!isset($unknownLineAccountSeen[$label])) {
                        $unknownLineAccountSeen[$label] = true;
                        $unknownLineAccountTotal++;
                        if (count($unknownLineAccounts) < self::MAX_LISTED_ERRORS) {
                            $unknownLineAccounts[] = sprintf(
                                '%s (Journal %s / Tx %s)',
                                $label,
                                (string) ($tx['journal_id'] ?? ''),
                                (string) ($tx['transaction_id'] ?? '')
                            );
                        }
                    }
                } elseif ($canonicalAcc !== null) {
                    $txUsedCanonicalAccounts[$canonicalAcc] = true;
                    $recordNonPostableIfNeeded(
                        $canonicalAcc,
                        sprintf('Journal %s / Tx %s', (string) ($tx['journal_id'] ?? ''), (string) ($tx['transaction_id'] ?? ''))
                    );
                }

                $parsedD = self::parseAmountCents($line['debit_amount'] ?? null);
                $parsedC = self::parseAmountCents($line['credit_amount'] ?? null);
                if (!$parsedD['ok'] || !$parsedC['ok']) {
                    $txHadOverflow = true;
                    $overflowLineTotal++;
                    if (count($overflowLineErrors) < self::MAX_LISTED_ERRORS) {
                        $badVal = !$parsedD['ok']
                            ? (string) ($line['debit_amount'] ?? '')
                            : (string) ($line['credit_amount'] ?? '');
                        $overflowLineErrors[] = sprintf(
                            'Journal %s / Tx %s / Linje %s (%s)',
                            (string) ($tx['journal_id'] ?? ''),
                            (string) ($tx['transaction_id'] ?? ''),
                            (string) ($line['record_id'] ?? ''),
                            $badVal
                        );
                    }
                } else {
                    $txDebitCents += $parsedD['cents'];
                    $txCreditCents += $parsedC['cents'];
                }

                $currCode = strtoupper(trim((string) ($line['currency_code'] ?? '')));
                if ($currCode !== '' && $currCode !== 'DKK') {
                    $foreignCurrencyLines++;
                }
            },
            'onTransactionEnd' => function (array $tx, int $endedLineCount) use (
                &$txDebitCents,
                &$txCreditCents,
                &$txHadOverflow,
                &$unbalancedTxs,
                &$unbalancedTxTotal,
                &$oversizedTxs,
                &$oversizedTxTotal,
                &$currentChunkLines,
                &$journalKladdeCount
            ): void {
                if (!$txHadOverflow && $txDebitCents !== $txCreditCents) {
                    $unbalancedTxTotal++;
                    if (count($unbalancedTxs) < self::MAX_LISTED_ERRORS) {
                        $unbalancedTxs[] = sprintf(
                            'Journal %s / Tx %s (debet %s != kredit %s)',
                            (string) ($tx['journal_id'] ?? ''),
                            (string) ($tx['transaction_id'] ?? ''),
                            self::formatCents($txDebitCents),
                            self::formatCents($txCreditCents)
                        );
                    }
                }

                if ($endedLineCount > self::MAX_LINES_PER_KLADDE) {
                    $oversizedTxTotal++;
                    if (count($oversizedTxs) < self::MAX_LISTED_ERRORS) {
                        $oversizedTxs[] = sprintf(
                            'Journal %s / Tx %s (%d linjer)',
                            (string) ($tx['journal_id'] ?? ''),
                            (string) ($tx['transaction_id'] ?? ''),
                            $endedLineCount
                        );
                    }
                }

                if ($endedLineCount > 0) {
                    if ($currentChunkLines === 0) {
                        $journalKladdeCount++;
                        $currentChunkLines = $endedLineCount;
                    } elseif (($currentChunkLines + $endedLineCount) > self::MAX_LINES_PER_KLADDE) {
                        $journalKladdeCount++;
                        $currentChunkLines = $endedLineCount;
                    } else {
                        $currentChunkLines += $endedLineCount;
                    }
                }
            },
        ), false);

        // Fallback period matching when SelectionCriteria dates were omitted (e.g., v1.0 period-only file).
        if (!$fyEvaluatedFromHeader) {
            if ($minTxDate !== null && $maxTxDate !== null) {
                $periodStart = $minTxDate;
                $periodEnd = $maxTxDate;
                $periodSource = 'TransactionDate';
            } else {
                $sc = is_array($header) ? ($header['selection_criteria'] ?? array()) : array();
                $startYear = trim((string) ($sc['period_start_year'] ?? ''));
                $endYear = trim((string) ($sc['period_end_year'] ?? $startYear));
                if (preg_match('/^\d{4}$/', $startYear) === 1 && preg_match('/^\d{4}$/', $endYear) === 1) {
                    $periodStart = $startYear . '-01-01';
                    $periodEnd = $endYear . '-12-31';
                    $periodSource = 'PeriodYear';
                }
            }

            if ($periodStart !== null && $periodEnd !== null) {
                $fyMatch = $this->matchFiscalYear($state['fiscal_years'], $periodStart, $periodEnd, $effectiveActiveRegnaar);
                $matchedFy = $fyMatch['matched'];
                if ($fyMatch['conflict'] !== null) {
                    $blockingConflicts[] = $fyMatch['conflict'];
                }
                $loadKontoplanForFy($matchedFy);

                // Re-filter unknown accounts and run non-postable checks against the now-loaded DB kontoplan.
                if ($unknownLineAccounts !== array() && $existingKontoplan !== array()) {
                    $filteredUnknown = array();
                    foreach ($unknownLineAccountSeen as $rawId => $_) {
                        $canon = $this->isValidKontonr((string) $rawId) ? $this->canonicalKontonr((string) $rawId) : null;
                        if ($canon === null || !isset($existingKontoplan[$canon])) {
                            $filteredUnknown[] = (string) $rawId;
                        }
                    }
                    $unknownLineAccountTotal = count($filteredUnknown);
                    $unknownLineAccounts = array_slice($filteredUnknown, 0, self::MAX_LISTED_ERRORS);
                }

                foreach ($openingLines as $oLine) {
                    $recordNonPostableIfNeeded((string) $oLine['kontonr'], 'åbningsbalance');
                }
                foreach ($txUsedCanonicalAccounts as $canonAcc => $_) {
                    $recordNonPostableIfNeeded((string) $canonAcc, 'transaktion');
                }
            } else {
                $blockingConflicts[] = 'Filens regnskabsperiode kunne ikke bestemmes ud fra SelectionCriteria eller transaktionsdatoer. Opret regnskabsåret først.';
            }
        }

        // Check existing non-zero kontoplan.primo balances in the matched fiscal year (would double on opening post).
        if ($matchedFy !== null && $existingKontoplan !== array()) {
            $nonZeroPrimoAccounts = array();
            foreach ($existingKontoplan as $kto => $row) {
                $primoCents = self::parseAmountCents((string) ($row['primo'] ?? '0'))['cents'];
                if ($primoCents !== 0) {
                    $nonZeroPrimoAccounts[] = sprintf('%s (%s)', $kto, self::formatCents($primoCents));
                }
            }
            if ($nonZeroPrimoAccounts !== array()) {
                $shown = array_slice($nonZeroPrimoAccounts, 0, self::MAX_LISTED_ERRORS);
                $blockingConflicts[] = sprintf(
                    'Regnskabsår %d har allerede åbningsbalancer i kontoplan.primo (%d konti: %s%s). Nulstil eksisterende primo-saldi først, så bogføring ikke fordobler dem.',
                    (int) $matchedFy['kodenr'],
                    count($nonZeroPrimoAccounts),
                    implode(', ', $shown),
                    count($nonZeroPrimoAccounts) > count($shown)
                        ? sprintf(' (+%d flere)', count($nonZeroPrimoAccounts) - count($shown))
                        : ''
                );
            }
        }

        // Report blocking conflicts accumulated during streaming.
        if ($invalidAccountIdTotal > 0) {
            $blockingConflicts[] = sprintf(
                'Ugyldige AccountID (skal være 1-15 cifre, > 0): %s%s.',
                implode(', ', $invalidAccountIds),
                $invalidAccountIdTotal > count($invalidAccountIds)
                    ? sprintf(' (+%d flere)', $invalidAccountIdTotal - count($invalidAccountIds))
                    : ''
            );
        }

        if ($collidingAccounts !== array()) {
            $colLabels = array();
            foreach ($collidingAccounts as $canon => $raws) {
                if (count($colLabels) < self::MAX_LISTED_ERRORS) {
                    $colLabels[] = sprintf('%s (%s)', $canon, implode(', ', $raws));
                }
            }
            $blockingConflicts[] = sprintf(
                'Kolliderende AccountID i kontoplanen (mapper til samme Saldi-kontonr): %s%s.',
                implode('; ', $colLabels),
                count($collidingAccounts) > count($colLabels)
                    ? sprintf(' (+%d flere)', count($collidingAccounts) - count($colLabels))
                    : ''
            );
        }

        if ($openingOverflowTotal > 0) {
            $blockingConflicts[] = sprintf(
                'Åbningsbalancer overstiger feltkapaciteten NUMERIC(15,3) eller er ugyldige (%d stk.): %s%s.',
                $openingOverflowTotal,
                implode('; ', $openingOverflowErrors),
                $openingOverflowTotal > count($openingOverflowErrors)
                    ? sprintf(' (+%d flere)', $openingOverflowTotal - count($openingOverflowErrors))
                    : ''
            );
        }

        if ($overflowLineTotal > 0) {
            $blockingConflicts[] = sprintf(
                'Posteringsbeløb overstiger feltkapaciteten NUMERIC(15,3) eller er ugyldige (%d stk.): %s%s.',
                $overflowLineTotal,
                implode('; ', $overflowLineErrors),
                $overflowLineTotal > count($overflowLineErrors)
                    ? sprintf(' (+%d flere)', $overflowLineTotal - count($overflowLineErrors))
                    : ''
            );
        }

        $openingDiffCents = $openingDebitCents - $openingCreditCents;
        if ($openingOverflowTotal === 0 && $openingDiffCents !== 0) {
            $blockingConflicts[] = sprintf(
                'Åbningsbalancerne stemmer ikke til 0 (debet %s, kredit %s, difference %s).',
                self::formatCents($openingDebitCents),
                self::formatCents($openingCreditCents),
                self::formatCents($openingDiffCents)
            );
        }

        if ($unbalancedTxTotal > 0) {
            $blockingConflicts[] = sprintf(
                'Transaktioner balancerer ikke (%d stk.): %s%s.',
                $unbalancedTxTotal,
                implode('; ', $unbalancedTxs),
                $unbalancedTxTotal > count($unbalancedTxs)
                    ? sprintf(' (+%d flere)', $unbalancedTxTotal - count($unbalancedTxs))
                    : ''
            );
        }

        if ($unknownLineAccountTotal > 0) {
            $blockingConflicts[] = sprintf(
                'Posteringslinjer henviser til ukendte konti (%d stk.): %s%s.',
                $unknownLineAccountTotal,
                implode(', ', $unknownLineAccounts),
                $unknownLineAccountTotal > count($unknownLineAccounts)
                    ? sprintf(' (+%d flere)', $unknownLineAccountTotal - count($unknownLineAccounts))
                    : ''
            );
        }

        if ($nonPostableAccountTotal > 0) {
            $blockingConflicts[] = sprintf(
                'Posteringslinjer rammer ikke-posterbare eller lukkede konti i kontoplanen (%d stk.): %s%s.',
                $nonPostableAccountTotal,
                implode('; ', $nonPostableAccounts),
                $nonPostableAccountTotal > count($nonPostableAccounts)
                    ? sprintf(' (+%d flere)', $nonPostableAccountTotal - count($nonPostableAccounts))
                    : ''
            );
        }

        if ($outOfRangeTxTotal > 0 && $matchedFy !== null) {
            $blockingConflicts[] = sprintf(
                'Transaktionsdatoer ligger uden for det valgte regnskabsår %d (%s til %s) (%d stk.): %s%s.',
                (int) $matchedFy['kodenr'],
                $matchedFy['start'],
                $matchedFy['end'],
                $outOfRangeTxTotal,
                implode('; ', $outOfRangeTxs),
                $outOfRangeTxTotal > count($outOfRangeTxs)
                    ? sprintf(' (+%d flere)', $outOfRangeTxTotal - count($outOfRangeTxs))
                    : ''
            );
        }

        // Volume cap: a file over the cap is refused as a whole; nothing of it is imported.
        if ($lineCount > self::MAX_TRANSACTION_LINES) {
            $blockingConflicts[] = sprintf(
                'Filen indeholder %d posteringslinjer, over grænsen på %d for import her. Intet fra filen importeres. Kontakt Saldi support for assisteret import af hele filen.',
                $lineCount,
                self::MAX_TRANSACTION_LINES
            );
        }
        if (count($openingLines) > self::MAX_LINES_PER_KLADDE) {
            $blockingConflicts[] = sprintf(
                'Åbningsbalancen har %d linjer og kan ikke deles. Grænsen er %d. Intet importeres. Kontakt Saldi support for assisteret import.',
                count($openingLines),
                self::MAX_LINES_PER_KLADDE
            );
        }
        if ($oversizedTxTotal > 0) {
            $blockingConflicts[] = sprintf(
                'Transaktioner overstiger grænsen på %d linjer pr. kassekladde uden at kunne splittes (%d stk.): %s%s.',
                self::MAX_LINES_PER_KLADDE,
                $oversizedTxTotal,
                implode('; ', $oversizedTxs),
                $oversizedTxTotal > count($oversizedTxs)
                    ? sprintf(' (+%d flere)', $oversizedTxTotal - count($oversizedTxs))
                    : ''
            );
        }

        // finans/bogfor.php prints kontoplan.beskrivelse and adresser.firmanavn raw inside <td>, so '<' is refused there.
        foreach ($fileAccounts as $acc) {
            if (str_contains((string) ($acc['account_description'] ?? ''), '<')) {
                $unsafeTexts[] = sprintf('Konto %s', (string) ($acc['account_id'] ?? ''));
            }
        }
        foreach (array_merge($fileCustomers, $fileSuppliers) as $party) {
            if (str_contains((string) ($party['name'] ?? ''), '<')) {
                $unsafeTexts[] = sprintf('Debitor/kreditor %s', (string) ($party['customer_id'] ?? $party['supplier_id'] ?? ''));
            }
        }
        if ($unsafeTexts !== array()) {
            $blockingConflicts[] = sprintf(
                'Filen indeholder tegnet < i konto- eller firmanavne eller < / \' i journal-id eller journalbeskrivelse, som Saldi ikke kan vise sikkert (%d stk.): %s%s. Ret teksterne i filen, eller kontakt Saldi support for assisteret import.',
                count($unsafeTexts),
                implode('; ', array_slice($unsafeTexts, 0, self::MAX_LISTED_ERRORS)),
                count($unsafeTexts) > self::MAX_LISTED_ERRORS ? sprintf(' (+%d flere)', count($unsafeTexts) - self::MAX_LISTED_ERRORS) : ''
            );
        }

        if ($streamSummary['not_imported'] !== array()) {
            $warnings[] = sprintf(
                'Disse dele af filen importeres ikke: %s. Gem den oprindelige SAF-T-fil som dokumentation, eller kontakt Saldi support for assisteret import.',
                implode(', ', array_map(static fn (string $path): string => substr($path, strlen('AuditFile/')), $streamSummary['not_imported']))
            );
        }

        // Plan chart of accounts (kontoplan) upserts.
        $accountPlan = $this->planAccounts($fileAccounts, $existingKontoplan, $warnings);

        // Plan customers (art 'D') and suppliers (art 'K') strictly within the matched fiscal year.
        $matchedFyCode = $matchedFy !== null ? (int) $matchedFy['kodenr'] : null;
        $debitorGroup = $this->lowestGroupCode($state['party_groups']['DG'] ?? array(), $matchedFyCode);
        $kreditorGroup = $this->lowestGroupCode($state['party_groups']['KG'] ?? array(), $matchedFyCode);

        if ($fileCustomers !== array() && $debitorGroup === null) {
            $blockingConflicts[] = $matchedFyCode !== null
                ? sprintf('Der findes ingen debitorgruppe (grupper art DG) for regnskabsår %d. Opret en debitorgruppe før import.', $matchedFyCode)
                : 'Der findes ingen debitorgruppe (grupper art DG) i regnskabet. Opret en debitorgruppe før import.';
        }
        if ($fileSuppliers !== array() && $kreditorGroup === null) {
            $blockingConflicts[] = $matchedFyCode !== null
                ? sprintf('Der findes ingen kreditorgruppe (grupper art KG) for regnskabsår %d. Opret en kreditorgruppe før import.', $matchedFyCode)
                : 'Der findes ingen kreditorgruppe (grupper art KG) i regnskabet. Opret en kreditorgruppe før import.';
        }

        $customerPlan = $this->planParties(
            $fileCustomers,
            'customer_id',
            'D',
            $state['existing_adresser']['D'] ?? array(),
            $debitorGroup,
            $blockingConflicts
        );
        $supplierPlan = $this->planParties(
            $fileSuppliers,
            'supplier_id',
            'K',
            $state['existing_adresser']['K'] ?? array(),
            $kreditorGroup,
            $blockingConflicts
        );

        // Build TaxTable VAT mapping report (report only, never mutates VAT groups or kontoplan.moms).
        $vatReport = $this->buildVatReport($fileTaxCodes, $state['vat_groups'] ?? array(), $matchedFyCode);

        if ($lineCount > 0) {
            $warnings[] = 'Kladderne bruger transaktionsdatoen (TransactionDate), ikke den enkelte linjes ValueDate. Moms er allerede indeholdt i finansposterne. Der oprettes ikke åbne poster, momskoder eller dimensioner på linjerne. Gem originalfilen, og kontrollér datoer og saldi før bogføring.';
        }
        if ($foreignCurrencyLines > 0) {
            $warnings[] = sprintf(
                '%d posteringslinjer har fremmed valuta. Beløb importeres i lokal valuta (DKK); CurrencyAmount ignoreres.',
                $foreignCurrencyLines
            );
        }

        $openingKladdeCount = $openingLines !== array() ? 1 : 0;
        $effectiveTxKladdeCount = $journalKladdeCount;
        $markerKladdeCount = ($openingKladdeCount === 0 && $effectiveTxKladdeCount === 0) ? 1 : 0;

        return array(
            'can_import' => $blockingConflicts === array(),
            'valid_xml' => true,
            'version' => $version,
            'validation_errors' => array(),
            'validation_total_errors' => 0,
            'header' => $header,
            'period' => array(
                'start' => $periodStart,
                'end' => $periodEnd,
                'source' => $periodSource,
            ),
            'fiscal_year' => $matchedFy,
            'blocking_conflicts' => $blockingConflicts,
            'warnings' => $warnings,
            'accounts' => $accountPlan,
            'customers' => $customerPlan,
            'suppliers' => $supplierPlan,
            'vat_report' => $vatReport,
            'opening_balance' => array(
                'line_count' => count($openingLines),
                'debit_cents' => $openingDebitCents,
                'credit_cents' => $openingCreditCents,
                'diff_cents' => $openingDiffCents,
                'kladde_count' => $openingKladdeCount,
                'lines' => $openingLines,
            ),
            'transactions' => array(
                'journal_count' => $journalCount,
                'transaction_count' => $transactionCount,
                'line_count' => $lineCount,
                'kladde_count' => $effectiveTxKladdeCount,
                'volume_cap' => self::MAX_TRANSACTION_LINES,
                'foreign_currency_lines' => $foreignCurrencyLines,
            ),
            'total_kladder' => $openingKladdeCount + $effectiveTxKladdeCount + $markerKladdeCount,
        );
    }

    /**
     * Build the refusal plan structure returned when XML version/XSD validation fails.
     *
     * @param array<string, mixed> $validation
     * @return array<string, mixed>
     */
    private function invalidXmlPlan(array $validation): array
    {
        return array(
            'can_import' => false,
            'valid_xml' => false,
            'version' => $validation['version'] ?? null,
            'validation_errors' => $validation['errors'] ?? array(),
            'validation_total_errors' => (int) ($validation['total_errors'] ?? 0),
            'header' => null,
            'period' => array('start' => null, 'end' => null, 'source' => null),
            'fiscal_year' => null,
            'blocking_conflicts' => array(),
            'warnings' => array(),
            'accounts' => array(
                'new' => 0,
                'updated' => 0,
                'kept' => 0,
                'total_in_file' => 0,
                'operations' => array(),
            ),
            'customers' => array(
                'new' => 0,
                'skipped' => 0,
                'renumbered' => array(),
                'total_in_file' => 0,
                'group' => null,
                'operations' => array(),
            ),
            'suppliers' => array(
                'new' => 0,
                'skipped' => 0,
                'renumbered' => array(),
                'total_in_file' => 0,
                'group' => null,
                'operations' => array(),
            ),
            'vat_report' => array(),
            'opening_balance' => array(
                'line_count' => 0,
                'debit_cents' => 0,
                'credit_cents' => 0,
                'diff_cents' => 0,
                'kladde_count' => 0,
                'lines' => array(),
            ),
            'transactions' => array(
                'journal_count' => 0,
                'transaction_count' => 0,
                'line_count' => 0,
                'kladde_count' => 0,
                'volume_cap' => self::MAX_TRANSACTION_LINES,
                'foreign_currency_lines' => 0,
            ),
            'total_kladder' => 0,
        );
    }

    /**
     * Load tenant preconditions and master data snapshot via Saldi's portable db_select().
     *
     * @return array<string, mixed>
     */
    private function loadTenantState(string $dbEncode, string $dbType): array
    {
        $txRow = db_fetch_array(db_select('SELECT COUNT(*) AS cnt FROM transaktioner', __FILE__ . ' linje ' . __LINE__));
        $txCount = is_array($txRow) ? (int) ($txRow['cnt'] ?? 0) : 0;

        $recordedKladdeIds = array();
        $p1 = SaftTextEncoding::placeholder(1, $dbType);
        $qPriorSettings = db_select(
            "SELECT var_value FROM settings WHERE var_grp = {$p1} ORDER BY id",
            __FILE__ . ' linje ' . __LINE__,
            false,
            array(self::SETTINGS_GROUP)
        );
        while ($row = db_fetch_array($qPriorSettings)) {
            $decoded = json_decode((string) ($row['var_value'] ?? ''), true);
            if (!is_array($decoded) || !isset($decoded['kladde_ids']) || !is_array($decoded['kladde_ids'])) {
                continue;
            }
            foreach ($decoded['kladde_ids'] as $rawId) {
                $kid = (int) $rawId;
                if ($kid > 0) {
                    $recordedKladdeIds[$kid] = $kid;
                }
            }
        }

        $priorKladdeIds = array();
        if ($recordedKladdeIds !== array()) {
            ksort($recordedKladdeIds);
            $idParams = array_values($recordedKladdeIds);
            $ph = SaftTextEncoding::placeholderList(count($idParams), $dbType);
            $qExistingKladder = db_select(
                "SELECT id FROM kladdeliste WHERE id IN ({$ph}) ORDER BY id",
                __FILE__ . ' linje ' . __LINE__,
                false,
                $idParams
            );
            while ($row = db_fetch_array($qExistingKladder)) {
                $priorKladdeIds[] = (int) $row['id'];
            }
        }

        $fiscalYears = array();
        $qRa = db_select(
            "SELECT kodenr, beskrivelse, box1, box2, box3, box4, box5 FROM grupper WHERE art = 'RA' AND (box10 IS NULL OR box10 = '') ORDER BY kodenr",
            __FILE__ . ' linje ' . __LINE__
        );
        while ($row = db_fetch_array($qRa)) {
            $range = $this->fiscalYearBounds($row);
            if ($range !== null) {
                $fiscalYears[] = array(
                    'kodenr' => (int) $row['kodenr'],
                    'beskrivelse' => SaftTextEncoding::fromDb(trim((string) ($row['beskrivelse'] ?? '')), $dbEncode),
                    'start' => $range['start'],
                    'end' => $range['end'],
                    'open' => trim((string) ($row['box5'] ?? '')) === 'on',
                );
            }
        }

        $partyGroups = array('DG' => array(), 'KG' => array());
        $qPg = db_select(
            "SELECT art, kodenr, beskrivelse, fiscal_year FROM grupper WHERE art IN ('DG', 'KG') ORDER BY kodenr",
            __FILE__ . ' linje ' . __LINE__
        );
        while ($row = db_fetch_array($qPg)) {
            $art = trim((string) ($row['art'] ?? ''));
            if (isset($partyGroups[$art])) {
                $partyGroups[$art][] = array(
                    'kodenr' => (int) $row['kodenr'],
                    'beskrivelse' => SaftTextEncoding::fromDb(trim((string) ($row['beskrivelse'] ?? '')), $dbEncode),
                    'fiscal_year' => isset($row['fiscal_year']) && $row['fiscal_year'] !== null && trim((string) $row['fiscal_year']) !== ''
                        ? (int) $row['fiscal_year']
                        : null,
                );
            }
        }

        $vatGroups = array();
        $qVat = db_select(
            "SELECT art, kode, kodenr, beskrivelse, box1, box2, fiscal_year FROM grupper WHERE art IN ('SM', 'KM', 'EM', 'YM') ORDER BY art, kodenr",
            __FILE__ . ' linje ' . __LINE__
        );
        while ($row = db_fetch_array($qVat)) {
            $vatGroups[] = array(
                'art' => trim((string) ($row['art'] ?? '')),
                'kode' => trim((string) ($row['kode'] ?? '')),
                'kodenr' => (int) $row['kodenr'],
                'beskrivelse' => SaftTextEncoding::fromDb(trim((string) ($row['beskrivelse'] ?? '')), $dbEncode),
                'account' => trim((string) ($row['box1'] ?? '')),
                'rate' => trim((string) ($row['box2'] ?? '')),
                'fiscal_year' => isset($row['fiscal_year']) && $row['fiscal_year'] !== null && trim((string) $row['fiscal_year']) !== ''
                    ? (int) $row['fiscal_year']
                    : null,
            );
        }

        $existingAdresser = array('D' => array(), 'K' => array());
        $qAddr = db_select(
            "SELECT id, art, kontonr, firmanavn FROM adresser WHERE art IN ('D', 'K')",
            __FILE__ . ' linje ' . __LINE__
        );
        while ($row = db_fetch_array($qAddr)) {
            $art = trim((string) ($row['art'] ?? ''));
            $kto = trim((string) ($row['kontonr'] ?? ''));
            if (isset($existingAdresser[$art]) && $kto !== '') {
                $existingAdresser[$art][$kto] = array(
                    'id' => (int) $row['id'],
                    'kontonr' => $kto,
                    'firmanavn' => SaftTextEncoding::fromDb(trim((string) ($row['firmanavn'] ?? '')), $dbEncode),
                );
            }
        }

        return array(
            'transaktioner_count' => $txCount,
            'prior_import_kladde_ids' => $priorKladdeIds,
            'fiscal_years' => $fiscalYears,
            'party_groups' => $partyGroups,
            'vat_groups' => $vatGroups,
            'existing_adresser' => $existingAdresser,
            'kontoplan_by_fy' => array(),
        );
    }

    /**
     * Query existing kontoplan rows for one fiscal year (including kontotype, lukket, and primo).
     *
     * @return array<string, array{
     *   id: int,
     *   kontonr: string,
     *   beskrivelse: string,
     *   kontotype: string,
     *   lukket: string,
     *   primo: string,
     *   moms: string,
     *   map_to: string|null,
     * }>
     */
    private function queryKontoplanForYear(int $fyCode, string $dbEncode, string $dbType): array
    {
        $rows = array();
        $p1 = SaftTextEncoding::placeholder(1, $dbType);
        $q = db_select(
            "SELECT id, kontonr, beskrivelse, kontotype, lukket, primo, moms, map_to FROM kontoplan WHERE regnskabsaar = {$p1}",
            __FILE__ . ' linje ' . __LINE__,
            false,
            array($fyCode)
        );
        while ($row = db_fetch_array($q)) {
            $rawKto = trim((string) ($row['kontonr'] ?? ''));
            if ($rawKto === '') {
                continue;
            }
            $canon = $this->canonicalKontonr($rawKto);
            $rows[$canon] = array(
                'id' => (int) $row['id'],
                'kontonr' => $canon,
                'beskrivelse' => SaftTextEncoding::fromDb(trim((string) ($row['beskrivelse'] ?? '')), $dbEncode),
                'kontotype' => trim((string) ($row['kontotype'] ?? '')),
                'lukket' => trim((string) ($row['lukket'] ?? '')),
                'primo' => isset($row['primo']) && $row['primo'] !== null ? trim((string) $row['primo']) : '0',
                'moms' => trim((string) ($row['moms'] ?? '')),
                'map_to' => isset($row['map_to']) && $row['map_to'] !== null && trim((string) $row['map_to']) !== ''
                    ? trim((string) $row['map_to'])
                    : null,
            );
        }
        return $rows;
    }

    /**
     * Return a Danish reason string when an existing kontoplan row cannot accept journal postings, or null when postable.
     *
     * Matches finans/kassekladde.php:442 (kontotype != 'H' and kontotype != 'Z', lukket != 'on')
     * and includes/genberegn.php:64 (only 'D' and 'S' accounts sum transaktioner).
     *
     * @param array<string, mixed> $existing
     */
    private function nonPostableReason(array $existing): ?string
    {
        if (strtolower(trim((string) ($existing['lukket'] ?? ''))) === 'on') {
            return 'lukket konto';
        }
        $type = strtoupper(trim((string) ($existing['kontotype'] ?? '')));
        if ($type !== '' && $type !== 'D' && $type !== 'S') {
            return 'kontotype ' . $type;
        }
        return null;
    }

    /**
     * Compute YYYY-MM-DD start and end dates from a grupper art='RA' row (box1..box4).
     *
     * @param array<string, mixed> $row
     * @return array{start: string, end: string}|null
     */
    private function fiscalYearBounds(array $row): ?array
    {
        $startMonth = (int) trim((string) ($row['box1'] ?? '0'));
        $startYear = (int) trim((string) ($row['box2'] ?? '0'));
        $endMonth = (int) trim((string) ($row['box3'] ?? '0'));
        $endYear = (int) trim((string) ($row['box4'] ?? '0'));

        if ($startYear < 1900 || $endYear < 1900 || $startMonth < 1 || $startMonth > 12 || $endMonth < 1 || $endMonth > 12) {
            return null;
        }

        $endDay = 31;
        while (!checkdate($endMonth, $endDay, $endYear) && $endDay > 28) {
            $endDay--;
        }

        return array(
            'start' => sprintf('%04d-%02d-01', $startYear, $startMonth),
            'end' => sprintf('%04d-%02d-%02d', $endYear, $endMonth, $endDay),
        );
    }

    /**
     * Match a chronological period [start, end] against non-deleted fiscal years; both endpoints must lie
     * inside one year and that year must equal the session's active fiscal year ($activeRegnaar).
     *
     * @param list<array{kodenr: int, beskrivelse: string, start: string, end: string}> $fiscalYears
     * @return array{matched: array<string, mixed>|null, conflict: string|null}
     */
    private function matchFiscalYear(array $fiscalYears, string $periodStart, string $periodEnd, int $activeRegnaar): array
    {
        if (!$this->isIsoDate($periodStart) || !$this->isIsoDate($periodEnd)) {
            return array(
                'matched' => null,
                'conflict' => sprintf('Ugyldig periode i SAF-T-filen (%s til %s).', $periodStart, $periodEnd),
            );
        }

        if ($periodStart > $periodEnd) {
            return array(
                'matched' => null,
                'conflict' => sprintf(
                    'Ugyldig periode i SAF-T-filen: startdato (%s) ligger efter slutdato (%s).',
                    $periodStart,
                    $periodEnd
                ),
            );
        }

        $matches = array();
        foreach ($fiscalYears as $fy) {
            if ($periodStart >= $fy['start']
                && $periodStart <= $fy['end']
                && $periodEnd >= $fy['start']
                && $periodEnd <= $fy['end']
            ) {
                $matches[] = $fy;
            }
        }

        if (count($matches) === 1) {
            $matched = $matches[0];
            if ($activeRegnaar <= 0 || (int) $matched['kodenr'] !== $activeRegnaar) {
                return array(
                    'matched' => $matched,
                    'conflict' => sprintf(
                        'Filen hører til regnskabsår %d (%s). Skift til dette regnskabsår først, og upload filen igen.',
                        (int) $matched['kodenr'],
                        (string) $matched['beskrivelse']
                    ),
                );
            }
            return array('matched' => $matched, 'conflict' => null);
        }

        if ($matches === array()) {
            return array(
                'matched' => null,
                'conflict' => sprintf(
                    'Filens periode (%s til %s) ligger ikke inden for et oprettet regnskabsår. Opret regnskabsåret først.',
                    $periodStart,
                    $periodEnd
                ),
            );
        }

        $names = array();
        foreach ($matches as $m) {
            $names[] = sprintf('#%d (%s - %s)', $m['kodenr'], $m['start'], $m['end']);
        }
        return array(
            'matched' => null,
            'conflict' => sprintf(
                'Filens periode (%s til %s) matcher flere regnskabsår (%s). Sørg for ét entydigt regnskabsår før import.',
                $periodStart,
                $periodEnd,
                implode(', ', $names)
            ),
        );
    }

    /**
     * Plan kontoplan inserts, updates, and kept accounts.
     *
     * @param array<string, array<string, mixed>> $fileAccounts
     * @param array<string, array<string, mixed>> $existingKontoplan
     * @param list<string> $warnings
     * @return array<string, mixed>
     */
    private function planAccounts(array $fileAccounts, array $existingKontoplan, array &$warnings): array
    {
        $newCount = 0;
        $updatedCount = 0;
        $operations = array();

        foreach ($fileAccounts as $kontonr => $acc) {
            $desc = trim((string) ($acc['account_description'] ?? ''));
            $stdIdRaw = isset($acc['standard_account_id']) ? trim((string) $acc['standard_account_id']) : '';
            $mapTo = ($stdIdRaw !== '' && $this->isValidKontonr($stdIdRaw))
                ? $this->canonicalKontonr($stdIdRaw)
                : null;
            $typeInfo = self::deriveKontotype($stdIdRaw !== '' ? $stdIdRaw : null);

            if (isset($existingKontoplan[$kontonr])) {
                $existing = $existingKontoplan[$kontonr];
                $existingType = strtoupper(trim((string) ($existing['kontotype'] ?? '')));
                if ($typeInfo['derived'] && $existingType !== '' && $existingType !== $typeInfo['kontotype']) {
                    $warnings[] = sprintf(
                        'Konto %s findes allerede med kontotype %s (SAF-T standardkonto %s angiver %s). Eksisterende kontotype bevares.',
                        $kontonr,
                        $existingType,
                        $stdIdRaw,
                        $typeInfo['kontotype']
                    );
                }
                $updatedCount++;
                $operations[] = array(
                    'action' => 'update',
                    'id' => (int) ($existing['id'] ?? 0),
                    'kontonr' => $kontonr,
                    'beskrivelse' => $desc,
                    'map_to' => $mapTo,
                    'kontotype' => $existingType !== '' ? $existingType : $typeInfo['kontotype'],
                );
            } else {
                if (!$typeInfo['derived']) {
                    $warnings[] = sprintf(
                        'Konto %s (%s) har ingen genkendt StandardAccountID (%s); oprettes som driftkonto (D).',
                        $kontonr,
                        $desc,
                        $stdIdRaw !== '' ? $stdIdRaw : 'mangler'
                    );
                }
                $newCount++;
                $operations[] = array(
                    'action' => 'insert',
                    'id' => null,
                    'kontonr' => $kontonr,
                    'beskrivelse' => $desc,
                    'map_to' => $mapTo,
                    'kontotype' => $typeInfo['kontotype'],
                );
            }
        }

        $keptCount = 0;
        foreach ($existingKontoplan as $existingKto => $_) {
            if (!isset($fileAccounts[$existingKto])) {
                $keptCount++;
            }
        }

        return array(
            'new' => $newCount,
            'updated' => $updatedCount,
            'kept' => $keptCount,
            'total_in_file' => count($fileAccounts),
            'operations' => $operations,
        );
    }

    /**
     * Plan customer ('D') or supplier ('K') inserts, skips, and overflow-safe re-numberings.
     *
     * @param list<array<string, mixed>> $parties
     * @param array<string, array{id: int, kontonr: string, firmanavn: string}> $existingByKontonr
     * @param list<string> $warnings
     * @return array<string, mixed>
     */
    private function planParties(
        array $parties,
        string $idKey,
        string $art,
        array $existingByKontonr,
        ?int $groupCode,
        array &$warnings
    ): array {
        $occupied = array();
        $nextCursor = '1000';
        foreach ($existingByKontonr as $kto => $_) {
            $ktoStr = (string) $kto;
            $occupied[$ktoStr] = true;
            // Only advance the sequential auto-numbering cursor for small (<= 9-digit) existing numbers.
            if (preg_match('/^\d{1,9}$/', $ktoStr) === 1 && $this->compareDecimalStrings($ktoStr, $nextCursor) > 0) {
                $nextCursor = $ktoStr;
            }
        }

        $newCount = 0;
        $skippedCount = 0;
        $renumbered = array();
        $operations = array();
        $partyLabel = $art === 'D' ? 'Debitor' : 'Kreditor';

        foreach ($parties as $party) {
            $fileId = trim((string) ($party[$idKey] ?? ''));
            $rawName = trim((string) ($party['name'] ?? ''));

            $isNumericId = preg_match('/^\d{1,30}$/', $fileId) === 1 && ltrim($fileId, '0') !== '';
            $assignedKontonr = null;
            $wasRenumbered = false;

            if ($isNumericId && isset($existingByKontonr[$fileId])) {
                $existingName = trim((string) $existingByKontonr[$fileId]['firmanavn']);
                if (mb_strtolower($existingName, 'UTF-8') === mb_strtolower($rawName, 'UTF-8')) {
                    $skippedCount++;
                    continue;
                }
                $assignedKontonr = $this->allocateNextKontonr($occupied, $nextCursor);
                $wasRenumbered = true;
            } elseif ($isNumericId && !isset($occupied[$fileId])) {
                $assignedKontonr = $fileId;
                $occupied[$assignedKontonr] = true;
                if (strlen($assignedKontonr) <= 9 && $this->compareDecimalStrings($assignedKontonr, $nextCursor) > 0) {
                    $nextCursor = $assignedKontonr;
                }
            } else {
                $assignedKontonr = $this->allocateNextKontonr($occupied, $nextCursor);
                $wasRenumbered = true;
            }

            if ($wasRenumbered) {
                $renumbered[] = array(
                    'file_id' => $fileId,
                    'kontonr' => $assignedKontonr,
                    'name' => $rawName,
                );
            }

            $fields = $this->extractPartyFields($party, $partyLabel, $fileId, $warnings);
            $newCount++;
            $operations[] = array(
                'art' => $art,
                'kontonr' => $assignedKontonr,
                'file_id' => $fileId,
                'gruppe' => $groupCode ?? 1,
                'firmanavn' => $fields['firmanavn'],
                'addr1' => $fields['addr1'],
                'addr2' => $fields['addr2'],
                'postnr' => $fields['postnr'],
                'bynavn' => $fields['bynavn'],
                'land' => $fields['land'],
                'cvrnr' => $fields['cvrnr'],
                'tlf' => $fields['tlf'],
                'email' => $fields['email'],
                'kontakt' => $fields['kontakt'],
            );
        }

        return array(
            'new' => $newCount,
            'skipped' => $skippedCount,
            'renumbered' => $renumbered,
            'total_in_file' => count($parties),
            'group' => $groupCode,
            'operations' => $operations,
        );
    }

    /**
     * Check adresser column limits before allowing an import.
     *
     * @param array<string, mixed> $party
     * @param list<string> $warnings
     * @return array<string, string>
     */
    private function extractPartyFields(array $party, string $partyLabel, string $fileId, array &$warnings): array
    {
        $addr = $party['addresses'][0] ?? array();
        $contact = $party['contacts'][0] ?? array();

        $street = trim((string) ($addr['street_name'] ?? ''));
        $number = trim((string) ($addr['number'] ?? ''));
        $addr1Raw = trim($street . ($number !== '' ? ' ' . $number : ''));

        $building = trim((string) ($addr['building'] ?? ''));
        $extra = trim((string) ($addr['additional_address_detail'] ?? ''));
        $addr2Parts = array_values(array_filter(array($building, $extra), static fn (string $v): bool => $v !== ''));
        $addr2Raw = implode(', ', $addr2Parts);

        $tlfRaw = trim((string) ($contact['telephone'] ?? ''));
        if ($tlfRaw === '') {
            $tlfRaw = trim((string) ($contact['mobile_phone'] ?? ''));
        }

        $rawFields = array(
            'firmanavn' => trim((string) ($party['name'] ?? '')),
            'addr1' => $addr1Raw,
            'addr2' => $addr2Raw,
            'postnr' => trim((string) ($addr['postal_code'] ?? '')),
            'bynavn' => trim((string) ($addr['city'] ?? '')),
            'land' => trim((string) ($addr['country'] ?? '')),
            'cvrnr' => self::extractCvrNumber($party),
            'tlf' => $tlfRaw,
            'email' => trim((string) ($contact['email'] ?? '')),
            'kontakt' => trim((string) ($contact['contact_name'] ?? '')),
        );

        $result = array();
        foreach ($rawFields as $col => $val) {
            $maxLen = self::ADRESSER_LENGTHS[$col];
            $trunc = SaftTextEncoding::truncateUtf8($val, $maxLen);
            $result[$col] = $trunc['value'];
            if ($trunc['truncated']) {
                $warnings[] = sprintf(
                    '%s %s: feltet "%s" overstiger %d tegn. Kontakt Saldi for hjælp.',
                    $partyLabel,
                    $fileId,
                    $col,
                    $maxLen
                );
            }
        }

        return $result;
    }

    /**
     * Build the report-only TaxTable VAT mapping table against Saldi VAT groups in the matched fiscal year.
     *
     * Status is 'entydig' ONLY when both VAT type (SM/KM/EM/YM) and rate match exactly one Saldi group.
     *
     * @param list<array<string, mixed>> $fileTaxCodes
     * @param list<array<string, mixed>> $saldiVatGroups
     * @return list<array{
     *   tax_code: string,
     *   description: string,
     *   tax_percentage: string|null,
     *   standard_tax_code: string|null,
     *   inferred_art: string|null,
     *   matched_groups: list<string>,
     *   status: string,
     * }>
     */
    private function buildVatReport(array $fileTaxCodes, array $saldiVatGroups, ?int $matchedFyCode): array
    {
        $scopedGroups = $this->filterGroupsForFiscalYear($saldiVatGroups, $matchedFyCode);

        $report = array();
        foreach ($fileTaxCodes as $tax) {
            $code = trim((string) ($tax['tax_code'] ?? ''));
            $desc = trim((string) ($tax['description'] ?? ''));
            $stdCode = isset($tax['standard_tax_code']) ? trim((string) $tax['standard_tax_code']) : null;
            $pctStr = isset($tax['tax_percentage']) ? trim((string) $tax['tax_percentage']) : null;
            $pct = $pctStr !== null && $pctStr !== '' && is_numeric($pctStr) ? (float) $pctStr : null;

            $inferredArt = $this->inferSaldiVatArt($stdCode, $code, $desc);
            $matches = array();

            if ($pct !== null) {
                foreach ($scopedGroups as $g) {
                    if ($inferredArt !== null && $g['art'] !== $inferredArt) {
                        continue;
                    }
                    $grpRateRaw = str_replace(',', '.', trim((string) ($g['rate'] ?? '')));
                    if ($grpRateRaw === '' || !is_numeric($grpRateRaw)) {
                        continue;
                    }
                    if (abs(((float) $grpRateRaw) - $pct) < 0.001) {
                        $label = sprintf(
                            '%s%d (%s, %s%%)',
                            $g['kode'] !== '' ? $g['kode'] : substr($g['art'], 0, 1),
                            (int) $g['kodenr'],
                            $g['beskrivelse'],
                            $grpRateRaw
                        );
                        $matches[] = $label;
                    }
                }
            }

            if ($inferredArt !== null && count($matches) === 1) {
                $status = 'entydig';
            } elseif (count($matches) >= 1) {
                $status = 'flertydig';
            } else {
                $status = 'ingen';
            }

            $report[] = array(
                'tax_code' => $code,
                'description' => $desc,
                'tax_percentage' => $pctStr,
                'standard_tax_code' => $stdCode !== '' ? $stdCode : null,
                'inferred_art' => $inferredArt,
                'matched_groups' => $matches,
                'status' => $status,
            );
        }

        return $report;
    }

    /**
     * Infer the Saldi VAT group art ('SM', 'KM', 'EM', 'YM') from ERST StandardTaxCode, TaxCode, or Description.
     */
    private function inferSaldiVatArt(?string $standardTaxCode, string $taxCode, string $description): ?string
    {
        $std = strtoupper(trim((string) $standardTaxCode));
        if ($std !== '') {
            if (str_starts_with($std, 'S')) {
                return 'SM';
            }
            if (str_starts_with($std, 'K') || str_starts_with($std, 'I')) {
                return 'KM';
            }
            if (str_starts_with($std, 'E')) {
                return 'EM';
            }
            if (str_starts_with($std, 'Y')) {
                return 'YM';
            }
        }

        $haystack = mb_strtolower($taxCode . ' ' . $description, 'UTF-8');
        if (str_contains($haystack, 'salg') || str_contains($haystack, 'udgående') || str_contains($haystack, 'output')) {
            return 'SM';
        }
        if (str_contains($haystack, 'køb') || str_contains($haystack, 'indgående') || str_contains($haystack, 'input')) {
            return 'KM';
        }
        if (str_contains($haystack, 'eu') && str_contains($haystack, 'ydelse')) {
            return 'YM';
        }
        if (str_contains($haystack, 'eu')) {
            return 'EM';
        }

        return null;
    }

    /**
     * Filter fiscal-year-scoped grupper rows strictly to the matched fiscal year (never borrowing another year's rows).
     *
     * Legacy unscoped rows (fiscal_year === null) are accepted only when no fiscal-year-scoped rows exist at all.
     *
     * @param list<array<string, mixed>> $groups
     * @return list<array<string, mixed>>
     */
    private function filterGroupsForFiscalYear(array $groups, ?int $matchedFyCode): array
    {
        if ($groups === array() || $matchedFyCode === null) {
            return array();
        }

        $hasAnyScoped = false;
        $forYear = array();
        $unscoped = array();

        foreach ($groups as $g) {
            $fy = $g['fiscal_year'] ?? null;
            if ($fy !== null) {
                $hasAnyScoped = true;
                if ((int) $fy === $matchedFyCode) {
                    $forYear[] = $g;
                }
            } else {
                $unscoped[] = $g;
            }
        }

        if ($forYear !== array()) {
            return $forYear;
        }
        return $hasAnyScoped ? array() : $unscoped;
    }

    /**
     * Return the lowest kodenr from DG or KG groups applicable to the matched fiscal year.
     *
     * @param list<array{kodenr: int, beskrivelse: string, fiscal_year: int|null}> $groups
     */
    private function lowestGroupCode(array $groups, ?int $matchedFyCode): ?int
    {
        $applicable = $this->filterGroupsForFiscalYear($groups, $matchedFyCode);
        if ($applicable === array()) {
            return null;
        }
        $codes = array_column($applicable, 'kodenr');
        sort($codes);
        return $codes[0] ?? null;
    }

    /**
     * Allocate the next free digit-only account number using arbitrary-precision string increment.
     *
     * @param array<string, bool> $occupied
     */
    private function allocateNextKontonr(array &$occupied, string &$cursor): string
    {
        do {
            $cursor = $this->incrementDecimalString($cursor);
        } while (isset($occupied[$cursor]));
        $occupied[$cursor] = true;
        return $cursor;
    }

    private function incrementDecimalString(string $digits): string
    {
        $digits = ltrim(trim($digits), '0');
        if ($digits === '') {
            return '1';
        }
        $chars = str_split($digits);
        $carry = 1;
        for ($i = count($chars) - 1; $i >= 0 && $carry > 0; $i--) {
            $sum = ((int) $chars[$i]) + $carry;
            if ($sum >= 10) {
                $chars[$i] = '0';
                $carry = 1;
            } else {
                $chars[$i] = (string) $sum;
                $carry = 0;
            }
        }
        if ($carry > 0) {
            array_unshift($chars, '1');
        }
        return implode('', $chars);
    }

    private function compareDecimalStrings(string $a, string $b): int
    {
        $a = ltrim($a, '0');
        $b = ltrim($b, '0');
        if (strlen($a) !== strlen($b)) {
            return strlen($a) <=> strlen($b);
        }
        return strcmp($a, $b);
    }

    private function isIsoDate(string $date): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) !== 1) {
            return false;
        }
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    private function isValidKontonr(string $id): bool
    {
        return preg_match('/^\d{1,15}$/', $id) === 1 && ltrim($id, '0') !== '';
    }

    private function canonicalKontonr(string $id): string
    {
        return ltrim(trim($id), '0');
    }
}
