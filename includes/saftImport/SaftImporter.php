<?php
// --- includes/saftImport/SaftImporter.php --- ver 5.1.1 --- 2026-12-18 ---
// Copyright (c) 2026 Danosoft ApS
// SPDX-License-Identifier: GPL-2.0-or-later
// 20261128 CL/LH Implement transactional Danish SAF-T importer (master data + unposted opening and journal kladder).
// 20261129 CL/LH Serialize import with db_lock and locked in-transaction eligibility check, preserve signed amounts and zero-amount lines, guarantee prior-import marker kladde, verify BEGIN/COMMIT and webservice-safe db_modify error handling.
// 20261129 CL/LH Record imported kladde IDs and file metadata in settings (var_grp='saftImport') inside the import transaction.
// 20261129 CL/LH Pass active fiscal year ($activeRegnaar) into locked in-transaction re-plan so year mismatches are refused.
// 20261129 CL/LH Start imported bilag numbering after the fiscal year's highest existing kassekladde bilag via bilagNextNumberForJournal().
// 20261129 CL/LH Substitute invalid UTF-8 bytes when JSON-encoding SAF-T import settings metadata so non-UTF-8 usernames do not fail.
// 20261212 CDX/AST Always stage transaction kladder; the planner now refuses files over the volume cap instead of skipping them.
// 20261218 CL/SZ Date the opening balance lines at the file's period start (SelectionStartDate), not the fiscal year start.

require_once __DIR__ . '/SaftReader.php';
require_once __DIR__ . '/SaftImportPlan.php';
require_once __DIR__ . '/SaftTextEncoding.php';
require_once __DIR__ . '/../database/compatibility.php';
require_once __DIR__ . '/../../finans/kassekladde_includes/bilagNumber.php';

/**
 * Executes a Danish SAF-T import into a Saldi tenant with no postings, in ONE serialized database transaction.
 *
 * Acquires a per-tenant database lock (db_lock) and opens the database transaction BEFORE running the
 * final SaftImportPlan eligibility check and writes, preventing double imports and racing postings.
 * Preserves signed line amounts on their original debit/credit side, keeps zero-amount lines, sets
 * momsfri = 'on' on every kassekladde line, guarantees a durable prior-import kladdeliste marker even
 * for master-data-only files, and never writes to transaktioner.
 */
final class SaftImporter
{
    private SaftReader $reader;
    private SaftImportPlan $planner;

    public function __construct(?SaftReader $reader = null, ?SaftImportPlan $planner = null)
    {
        $this->reader = $reader ?? new SaftReader();
        $this->planner = $planner ?? new SaftImportPlan($this->reader);
    }

    /**
     * Validate, acquire per-tenant lock, re-plan atomically inside a transaction, and import the SAF-T file.
     *
     * @param string $filePath Absolute path to the SAF-T XML file.
     * @param string $username Logged-in Saldi username for kladdeliste.oprettet_af/hvem.
     * @param string $dbEncode Tenant encoding ('UTF8' or 'LATIN9').
     * @param string $dbType Active database driver ('postgresql' or 'mysqli').
     * @param callable|null $beforeWriteHook Optional test hook invoked after planning and before acquiring the lock/writing.
     * @param int $activeRegnaar Active session fiscal year kodenr ($regnaar); defaults to 0 (blocks unless matched).
     *
     * @return array{
     *   success: bool,
     *   error: string|null,
     *   plan: array<string, mixed>,
     *   created_kladder: list<array{
     *     id: int,
     *     note: string,
     *     kind: string,
     *     line_count: int,
     *   }>,
     *   counts: array{
     *     accounts_inserted: int,
     *     accounts_updated: int,
     *     accounts_kept: int,
     *     customers_inserted: int,
     *     customers_skipped: int,
     *     suppliers_inserted: int,
     *     suppliers_skipped: int,
     *     opening_lines: int,
     *     transaction_lines: int,
     *     kladder_created: int,
     *   },
     * }
     */
    public function import(
        string $filePath,
        string $username = 'saft',
        string $dbEncode = 'UTF8',
        string $dbType = 'postgresql',
        ?callable $beforeWriteHook = null,
        int $activeRegnaar = 0
    ): array {
        if (!mb_check_encoding($username, 'UTF-8')) {
            $username = SaftTextEncoding::fromDb($username, 'LATIN9');
        }
        // Validate XML structure and XSD outside the DB lock so invalid uploads never hold a lock.
        $validation = $this->reader->validate($filePath);
        if (!$validation['valid']) {
            $plan = $this->planner->build($filePath, null, $dbEncode, $dbType, true, $activeRegnaar);
            return array(
                'success' => false,
                'error' => 'Filen bestod ikke XSD-valideringen.',
                'plan' => $plan,
                'created_kladder' => array(),
                'counts' => $this->emptyCounts($plan),
            );
        }

        $lockName = 'saft_import:' . ((string) ($GLOBALS['db'] ?? 'default'));
        $lockHeld = false;
        $inTransaction = false;
        $prevWebservice = $GLOBALS['webservice'] ?? null;
        $plan = null;

        try {
            // Enable webservice mode so db_modify() reports failures via return value / $db_modify_fejl instead of calling exit().
            $GLOBALS['webservice'] = true;

            if (function_exists('db_lock')) {
                if (!db_lock($lockName, 30)) {
                    $fallbackPlan = $this->planner->build($filePath, null, $dbEncode, $dbType, false, $activeRegnaar);
                    return array(
                        'success' => false,
                        'error' => 'En anden SAF-T import kører allerede for dette regnskab. Prøv igen om et øjeblik.',
                        'plan' => $fallbackPlan,
                        'created_kladder' => array(),
                        'counts' => $this->emptyCounts($fallbackPlan),
                    );
                }
                $lockHeld = true;
            }

            $GLOBALS['db_modify_fejl'] = false;
            $this->beginTransaction($dbType);
            $inTransaction = true;

            // Final eligibility check and snapshot happen INSIDE the locked transaction (atomic against concurrent imports/postings).
            $plan = $this->planner->build($filePath, null, $dbEncode, $dbType, false, $activeRegnaar);
            if (!$plan['can_import']) {
                $this->rollbackTransaction($dbType);
                $inTransaction = false;
                $reason = !$plan['valid_xml']
                    ? 'Filen bestod ikke XSD-valideringen.'
                    : implode(' ', $plan['blocking_conflicts']);

                return array(
                    'success' => false,
                    'error' => $reason,
                    'plan' => $plan,
                    'created_kladder' => array(),
                    'counts' => $this->emptyCounts($plan),
                );
            }

            $fyCode = (int) $plan['fiscal_year']['kodenr'];
            $fyStart = (string) $plan['fiscal_year']['start'];
            $today = date('Y-m-d');
            $createdKladder = array();
            $accountsInserted = 0;
            $accountsUpdated = 0;
            $customersInserted = 0;
            $suppliersInserted = 0;
            $openingLinesWritten = 0;
            $transactionLinesWritten = 0;

            // 1. Upsert chart of accounts (kontoplan) for the matched regnskabsaar.
            foreach ($plan['accounts']['operations'] as $op) {
                $descDb = SaftTextEncoding::toDb((string) $op['beskrivelse'], $dbEncode);
                $mapTo = $op['map_to'];

                if ($op['action'] === 'update') {
                    if ($mapTo !== null) {
                        $p1 = SaftTextEncoding::placeholder(1, $dbType);
                        $p2 = SaftTextEncoding::placeholder(2, $dbType);
                        $p3 = SaftTextEncoding::placeholder(3, $dbType);
                        $this->execModify(
                            "UPDATE kontoplan SET beskrivelse = {$p1}, map_to = {$p2} WHERE id = {$p3}",
                            __FILE__ . ' linje ' . __LINE__,
                            array($descDb, $mapTo, (int) $op['id'])
                        );
                    } else {
                        $p1 = SaftTextEncoding::placeholder(1, $dbType);
                        $p2 = SaftTextEncoding::placeholder(2, $dbType);
                        $this->execModify(
                            "UPDATE kontoplan SET beskrivelse = {$p1} WHERE id = {$p2}",
                            __FILE__ . ' linje ' . __LINE__,
                            array($descDb, (int) $op['id'])
                        );
                    }
                    $accountsUpdated++;
                } else {
                    $cols = 'kontonr, beskrivelse, kontotype, moms, primo, saldo, regnskabsaar, lukket';
                    $params = array(
                        $op['kontonr'],
                        $descDb,
                        $op['kontotype'],
                        '',
                        0,
                        0,
                        $fyCode,
                        '',
                    );
                    if ($mapTo !== null) {
                        $cols .= ', map_to';
                        $params[] = $mapTo;
                    }
                    $ph = SaftTextEncoding::placeholderList(count($params), $dbType);
                    $this->execModify(
                        "INSERT INTO kontoplan ({$cols}) VALUES ({$ph})",
                        __FILE__ . ' linje ' . __LINE__,
                        $params
                    );
                    $accountsInserted++;
                }
            }

            // 2. Insert new customers (art 'D') and suppliers (art 'K').
            foreach ($plan['customers']['operations'] as $op) {
                $this->insertParty($op, $today, $dbEncode, $dbType);
                $customersInserted++;
            }

            foreach ($plan['suppliers']['operations'] as $op) {
                $this->insertParty($op, $today, $dbEncode, $dbType);
                $suppliersInserted++;
            }

            // Allocate sequential kladdeliste IDs and next free bilag inside the locked transaction.
            $maxRow = db_fetch_array(db_select('SELECT COALESCE(MAX(id), 0) AS max_id FROM kladdeliste', __FILE__ . ' linje ' . __LINE__));
            $nextKladdeId = (is_array($maxRow) ? (int) ($maxRow['max_id'] ?? 0) : 0) + 1;
            $fyEnd = (string) $plan['fiscal_year']['end'];
            /** @see finans/kassekladde_includes/bilagNumber.php */
            $nextBilag = bilagNextNumberForJournal(0, $fyStart, $fyEnd);

            $periodLabel = trim((string) ($plan['period']['start'] ?? $fyStart))
                . ' - '
                . trim((string) ($plan['period']['end'] ?? $fyEnd));

            // 3. Opening balance kladde (ONE unposted kladde, all lines share the first allocated bilag and transdate = period start).
            // Only a SelectionStartDate from the file header is used; the planner's other period sources (first transaction
            // date, PeriodYear) are guesses, so those files keep $fyStart. The planner only matches a period inside one
            // fiscal year, so the selection start is inside $fyStart..$fyEnd.
            $openingDate = $fyStart;
            if (($plan['period']['source'] ?? null) === 'SelectionCriteria' && trim((string) ($plan['period']['start'] ?? '')) !== '') {
                $openingDate = trim((string) $plan['period']['start']);
            }
            $openingLines = $plan['opening_balance']['lines'];
            if ($openingLines !== array()) {
                $kladdeId = $nextKladdeId++;
                $noteUtf8 = SaftImportPlan::IMPORT_MARKER . ': Åbningsbalance ' . $periodLabel;
                $this->insertKladde($kladdeId, $noteUtf8, $today, $username, $dbEncode, $dbType);

                $openingBilag = $nextBilag++;
                foreach ($openingLines as $line) {
                    $amount = SaftImportPlan::formatCents((int) $line['amount_cents']);
                    $descUtf8 = 'Åbningsbalance ' . $line['kontonr'];
                    if ($line['description'] !== '') {
                        $descUtf8 .= ' ' . $line['description'];
                    }
                    $this->insertKassekladdeLine(
                        $kladdeId,
                        $openingBilag,
                        $openingDate,
                        $descUtf8,
                        $line['side'],
                        $line['kontonr'],
                        $amount,
                        $dbEncode,
                        $dbType
                    );
                    $openingLinesWritten++;
                }

                $createdKladder[] = array(
                    'id' => $kladdeId,
                    'note' => $noteUtf8,
                    'kind' => 'opening',
                    'line_count' => count($openingLines),
                );
            }

            // 4. Transaction kladder per SAF-T Journal (the planner refuses files over the volume cap).
            if ($plan['transactions']['line_count'] > 0) {
                $activeJournalMeta = null;
                $activeKladdeId = null;
                $activeKladdeLines = 0;
                $activeKladdePart = 0;
                $activeKladdeIndex = null;
                $txPreparedLines = array();

                $openJournalKladde = function (array $journalMeta) use (
                    &$nextKladdeId,
                    &$activeKladdeId,
                    &$activeKladdeLines,
                    &$activeKladdePart,
                    &$activeKladdeIndex,
                    &$createdKladder,
                    $today,
                    $username,
                    $dbEncode,
                    $dbType
                ): void {
                    $activeKladdePart++;
                    $kladdeId = $nextKladdeId++;
                    $jId = trim((string) ($journalMeta['journal_id'] ?? ''));
                    $jDesc = trim((string) ($journalMeta['description'] ?? ''));
                    $noteUtf8 = SaftImportPlan::IMPORT_MARKER . ': Journal ' . ($jId !== '' ? $jId : 'ukendt');
                    if ($jDesc !== '') {
                        $noteUtf8 .= ' (' . $jDesc . ')';
                    }
                    if ($activeKladdePart > 1) {
                        $noteUtf8 .= ' - del ' . $activeKladdePart;
                    }
                    $this->insertKladde($kladdeId, $noteUtf8, $today, $username, $dbEncode, $dbType);

                    $activeKladdeId = $kladdeId;
                    $activeKladdeLines = 0;
                    $activeKladdeIndex = count($createdKladder);
                    $createdKladder[] = array(
                        'id' => $kladdeId,
                        'note' => $noteUtf8,
                        'kind' => 'journal',
                        'line_count' => 0,
                    );
                };

                // Stream line-by-line (each transaction is already validated to have <= 1,000 lines).
                $this->reader->stream($filePath, array(
                    'onJournal' => function (array $journal) use (
                        &$activeJournalMeta,
                        &$activeKladdeId,
                        &$activeKladdeLines,
                        &$activeKladdePart,
                        &$activeKladdeIndex
                    ): void {
                        $activeJournalMeta = $journal;
                        $activeKladdeId = null;
                        $activeKladdeLines = 0;
                        $activeKladdePart = 0;
                        $activeKladdeIndex = null;
                    },
                    'onTransactionStart' => function () use (&$txPreparedLines): void {
                        $txPreparedLines = array();
                    },
                    'onTransactionLine' => function (array $line, array $tx) use (&$txPreparedLines): void {
                        if (count($txPreparedLines) >= SaftImportPlan::MAX_LINES_PER_KLADDE) {
                            throw new RuntimeException(sprintf(
                                'Transaktion %s overstiger maksimum på %d linjer pr. kassekladde.',
                                (string) ($tx['transaction_id'] ?? ''),
                                SaftImportPlan::MAX_LINES_PER_KLADDE
                            ));
                        }

                        $parsedD = SaftImportPlan::parseAmountCents($line['debit_amount'] ?? null);
                        $parsedC = SaftImportPlan::parseAmountCents($line['credit_amount'] ?? null);
                        if (!$parsedD['ok'] || !$parsedC['ok']) {
                            throw new RuntimeException(sprintf(
                                'Beløb på linje %s i transaktion %s overstiger kolonnegrænsen.',
                                (string) ($line['record_id'] ?? ''),
                                (string) ($tx['transaction_id'] ?? '')
                            ));
                        }

                        // Preserve original debit/credit side AND sign (including negative reversals and zero-amount lines).
                        if ($parsedD['present']) {
                            $side = 'D';
                            $cents = $parsedD['cents'];
                        } elseif ($parsedC['present']) {
                            $side = 'K';
                            $cents = $parsedC['cents'];
                        } else {
                            $side = 'D';
                            $cents = 0;
                        }

                        $txId = trim((string) ($tx['transaction_id'] ?? ''));
                        $txDesc = trim((string) ($tx['description'] ?? ''));
                        $txCust = trim((string) ($tx['customer_id'] ?? ''));
                        $txSupp = trim((string) ($tx['supplier_id'] ?? ''));

                        $lineDesc = trim((string) ($line['description'] ?? ''));
                        $baseDesc = $lineDesc !== '' ? $lineDesc : $txDesc;
                        $tags = array();
                        if ($txId !== '') {
                            $tags[] = 'TxID: ' . $txId;
                        }
                        $custId = trim((string) ($line['customer_id'] ?? '')) !== ''
                            ? trim((string) $line['customer_id'])
                            : $txCust;
                        $suppId = trim((string) ($line['supplier_id'] ?? '')) !== ''
                            ? trim((string) $line['supplier_id'])
                            : $txSupp;
                        if ($custId !== '') {
                            $tags[] = 'Kunde: ' . $custId;
                        }
                        if ($suppId !== '') {
                            $tags[] = 'Leverandør: ' . $suppId;
                        }
                        $fullDesc = $baseDesc;
                        if ($tags !== array()) {
                            $fullDesc = ($fullDesc !== '' ? $fullDesc . ' ' : '') . '[' . implode(', ', $tags) . ']';
                        }

                        $txPreparedLines[] = array(
                            'kontonr' => ltrim(trim((string) ($line['account_id'] ?? '')), '0'),
                            'side' => $side,
                            'amount' => SaftImportPlan::formatCents($cents),
                            'description' => $fullDesc,
                        );
                    },
                    'onTransactionEnd' => function (array $tx) use (
                        &$txPreparedLines,
                        &$activeJournalMeta,
                        &$activeKladdeId,
                        &$activeKladdeLines,
                        &$activeKladdeIndex,
                        &$createdKladder,
                        &$nextBilag,
                        &$transactionLinesWritten,
                        $openJournalKladde,
                        $dbEncode,
                        $dbType
                    ): void {
                        if ($txPreparedLines === array()) {
                            return;
                        }

                        $needed = count($txPreparedLines);
                        $journalMeta = $activeJournalMeta ?? array(
                            'journal_id' => (string) ($tx['journal_id'] ?? ''),
                            'description' => (string) ($tx['journal_description'] ?? ''),
                            'type' => (string) ($tx['journal_type'] ?? ''),
                        );

                        if ($activeKladdeId === null
                            || ($activeKladdeLines > 0 && ($activeKladdeLines + $needed) > SaftImportPlan::MAX_LINES_PER_KLADDE)
                        ) {
                            $openJournalKladde($journalMeta);
                        }

                        $bilag = $nextBilag++;
                        $txDate = trim((string) ($tx['transaction_date'] ?? ''));
                        foreach ($txPreparedLines as $pLine) {
                            $this->insertKassekladdeLine(
                                (int) $activeKladdeId,
                                $bilag,
                                $txDate,
                                $pLine['description'],
                                $pLine['side'],
                                $pLine['kontonr'],
                                $pLine['amount'],
                                $dbEncode,
                                $dbType
                            );
                            $activeKladdeLines++;
                            $transactionLinesWritten++;
                            $createdKladder[$activeKladdeIndex]['line_count']++;
                        }
                        $txPreparedLines = array();
                    },
                ), false);
            }

            // 5. Ensure every successful import leaves at least one kladde even when no opening/tx lines exist.
            if ($createdKladder === array()) {
                $kladdeId = $nextKladdeId++;
                $noteUtf8 = SaftImportPlan::IMPORT_MARKER . ': Stamdata ' . $periodLabel;
                $this->insertKladde($kladdeId, $noteUtf8, $today, $username, $dbEncode, $dbType);
                $createdKladder[] = array(
                    'id' => $kladdeId,
                    'note' => $noteUtf8,
                    'kind' => 'marker',
                    'line_count' => 0,
                );
            }

            // 6. Record the import in settings (var_grp='saftImport') so double-import detection does not rely on kladdenote.
            $fileSha256 = hash_file('sha256', $filePath);
            if ($fileSha256 === false) {
                throw new RuntimeException('Kunne ikke beregne SHA-256 hash for SAF-T-filen.');
            }
            $createdKladdeIds = array();
            foreach ($createdKladder as $created) {
                $createdKladdeIds[] = (int) $created['id'];
            }
            $this->insertImportSetting($fileSha256, $createdKladdeIds, $username, $dbEncode, $dbType);

            if ($beforeWriteHook !== null) {
                $beforeWriteHook();
            }

            // Final atomic guard right before COMMIT: refuse if a concurrent posting reached transaktioner.
            $txRowAfter = db_fetch_array(db_select('SELECT COUNT(*) AS cnt FROM transaktioner', __FILE__ . ' linje ' . __LINE__));
            if (is_array($txRowAfter) && ((int) ($txRowAfter['cnt'] ?? 0)) > 0) {
                throw new RuntimeException('Regnskabet fik posteringer under importen; importen er rullet tilbage.');
            }

            $this->commitTransaction($dbType);
            $inTransaction = false;

            return array(
                'success' => true,
                'error' => null,
                'plan' => $plan,
                'created_kladder' => $createdKladder,
                'counts' => array(
                    'accounts_inserted' => $accountsInserted,
                    'accounts_updated' => $accountsUpdated,
                    'accounts_kept' => (int) $plan['accounts']['kept'],
                    'customers_inserted' => $customersInserted,
                    'customers_skipped' => (int) $plan['customers']['skipped'],
                    'suppliers_inserted' => $suppliersInserted,
                    'suppliers_skipped' => (int) $plan['suppliers']['skipped'],
                    'opening_lines' => $openingLinesWritten,
                    'transaction_lines' => $transactionLinesWritten,
                    'kladder_created' => count($createdKladder),
                ),
            );
        } catch (Throwable $e) {
            if ($inTransaction) {
                $this->rollbackTransaction($dbType);
            }
            $planOut = $plan ?? array();
            return array(
                'success' => false,
                'error' => 'SAF-T import fejlede og blev rullet tilbage: ' . $e->getMessage(),
                'plan' => $planOut,
                'created_kladder' => array(),
                'counts' => $this->emptyCounts($planOut),
            );
        } finally {
            $GLOBALS['webservice'] = $prevWebservice;
            if ($lockHeld && function_exists('db_unlock')) {
                db_unlock($lockName);
            }
        }
    }

    /**
     * Execute db_modify() and throw immediately if the statement failed.
     *
     * @param list<mixed> $params
     */
    private function execModify(string $sql, string $spor, array $params): void
    {
        $res = db_modify($sql, $spor, false, $params);
        if (!empty($GLOBALS['db_modify_fejl']) || (is_string($res) && str_starts_with($res, '1' . "\t"))) {
            $detail = is_string($res) ? trim(substr($res, 2)) : 'Databasefejl under skrivning.';
            throw new RuntimeException($detail !== '' ? $detail : 'Databasefejl under skrivning.');
        }
    }

    private function beginTransaction(string $dbType): void
    {
        transaktion('begin');
        $conn = $GLOBALS['connection'] ?? null;
        $isMysql = in_array(strtolower(trim($dbType)), array('mysql', 'mysqli'), true);
        if ($isMysql) {
            if ($conn instanceof mysqli && mysqli_errno($conn) !== 0) {
                throw new RuntimeException('Kunne ikke starte databasetransaktion: ' . mysqli_error($conn));
            }
        } elseif ($conn !== null && function_exists('pg_transaction_status')) {
            if (pg_transaction_status($conn) !== PGSQL_TRANSACTION_INTRANS) {
                throw new RuntimeException('Kunne ikke starte databasetransaktion.');
            }
        }
    }

    private function commitTransaction(string $dbType): void
    {
        $conn = $GLOBALS['connection'] ?? null;
        $isMysql = in_array(strtolower(trim($dbType)), array('mysql', 'mysqli'), true);
        if (!empty($GLOBALS['db_modify_fejl'])) {
            throw new RuntimeException('Databasefejl før commit (db_modify_fejl).');
        }
        if (!$isMysql && $conn !== null && function_exists('pg_transaction_status')) {
            if (pg_transaction_status($conn) !== PGSQL_TRANSACTION_INTRANS) {
                throw new RuntimeException('Databasetransaktionen var allerede afbrudt før commit.');
            }
        }
        transaktion('commit');
        if ($isMysql) {
            if ($conn instanceof mysqli && mysqli_errno($conn) !== 0) {
                throw new RuntimeException('Commit fejlede: ' . mysqli_error($conn));
            }
        } elseif ($conn !== null && function_exists('pg_transaction_status')) {
            if (pg_transaction_status($conn) !== PGSQL_TRANSACTION_IDLE) {
                throw new RuntimeException('Commit afsluttede ikke transaktionen rent.');
            }
        }
    }

    private function rollbackTransaction(string $dbType): void
    {
        try {
            transaktion('rollback');
        } catch (Throwable $_) {
            // Best-effort rollback cleanup.
        }
        $GLOBALS['db_modify_fejl'] = false;
    }

    /**
     * Insert one customer ('D') or supplier ('K') row into adresser.
     *
     * @param array<string, mixed> $op
     */
    private function insertParty(array $op, string $today, string $dbEncode, string $dbType): void
    {
        $params = array(
            $op['kontonr'],
            SaftTextEncoding::toDb((string) $op['firmanavn'], $dbEncode),
            SaftTextEncoding::toDb((string) $op['addr1'], $dbEncode),
            SaftTextEncoding::toDb((string) $op['addr2'], $dbEncode),
            SaftTextEncoding::toDb((string) $op['postnr'], $dbEncode),
            SaftTextEncoding::toDb((string) $op['bynavn'], $dbEncode),
            SaftTextEncoding::toDb((string) $op['land'], $dbEncode),
            SaftTextEncoding::toDb((string) $op['cvrnr'], $dbEncode),
            SaftTextEncoding::toDb((string) $op['tlf'], $dbEncode),
            SaftTextEncoding::toDb((string) $op['email'], $dbEncode),
            SaftTextEncoding::toDb((string) $op['kontakt'], $dbEncode),
            $op['art'],
            (int) $op['gruppe'],
            $today,
            '',
        );
        $ph = SaftTextEncoding::placeholderList(count($params), $dbType);
        $this->execModify(
            "INSERT INTO adresser (kontonr, firmanavn, addr1, addr2, postnr, bynavn, land, cvrnr, tlf, email, kontakt, art, gruppe, oprettet, lukket) VALUES ({$ph})",
            __FILE__ . ' linje ' . __LINE__,
            $params
        );
    }

    private function insertKladde(
        int $kladdeId,
        string $noteUtf8,
        string $today,
        string $username,
        string $dbEncode,
        string $dbType
    ): void {
        $params = array(
            $kladdeId,
            SaftTextEncoding::toDb($noteUtf8, $dbEncode),
            $today,
            '-',
            SaftTextEncoding::toDb($username, $dbEncode),
            SaftTextEncoding::toDb($username, $dbEncode),
            microtime(),
        );
        $ph = SaftTextEncoding::placeholderList(count($params), $dbType);
        $this->execModify(
            "INSERT INTO kladdeliste (id, kladdenote, kladdedate, bogfort, hvem, oprettet_af, tidspkt) VALUES ({$ph})",
            __FILE__ . ' linje ' . __LINE__,
            $params
        );
    }

    /**
     * Record one company-level settings row capturing the SAF-T file hash and created kladde IDs.
     *
     * @param list<int> $kladdeIds
     */
    private function insertImportSetting(
        string $sha256,
        array $kladdeIds,
        string $username,
        string $dbEncode,
        string $dbType
    ): void {
        $payload = json_encode(array(
            'sha256' => $sha256,
            'kladde_ids' => array_values($kladdeIds),
            'date' => date('Y-m-d H:i:s'),
            'user' => $username,
        ), JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($payload === false) {
            throw new RuntimeException('Kunne ikke serialisere SAF-T import-metadata.');
        }

        $params = array(
            SaftImportPlan::SETTINGS_GROUP,
            SaftImportPlan::SETTINGS_NAME,
            $payload,
            SaftTextEncoding::toDb('SAF-T import registrering', $dbEncode),
            0,
        );
        $ph = SaftTextEncoding::placeholderList(count($params), $dbType);
        $this->execModify(
            "INSERT INTO settings (var_grp, var_name, var_value, var_description, user_id) VALUES ({$ph})",
            __FILE__ . ' linje ' . __LINE__,
            $params
        );
    }

    /**
     * Insert one single-sided GL kassekladde line with momsfri = 'on'.
     */
    private function insertKassekladdeLine(
        int $kladdeId,
        int $bilag,
        string $transdate,
        string $descriptionUtf8,
        string $side,
        string $kontonr,
        string $amount,
        string $dbEncode,
        string $dbType
    ): void {
        $descDb = SaftTextEncoding::toDb($descriptionUtf8, $dbEncode);
        if ($side === 'D') {
            $params = array($bilag, $transdate, $descDb, 'F', $kontonr, '', null, '', $amount, $kladdeId, 'on', 0, 0, '0', '', 0);
        } else {
            $params = array($bilag, $transdate, $descDb, '', null, 'F', $kontonr, '', $amount, $kladdeId, 'on', 0, 0, '0', '', 0);
        }
        $ph = SaftTextEncoding::placeholderList(count($params), $dbType);
        $this->execModify(
            "INSERT INTO kassekladde (bilag, transdate, beskrivelse, d_type, debet, k_type, kredit, faktura, amount, kladde_id, momsfri, valuta, afd, ansat, projekt, ordre_id) VALUES ({$ph})",
            __FILE__ . ' linje ' . __LINE__,
            $params
        );
    }

    /**
     * @param array<string, mixed> $plan
     * @return array<string, int>
     */
    private function emptyCounts(array $plan): array
    {
        return array(
            'accounts_inserted' => 0,
            'accounts_updated' => 0,
            'accounts_kept' => (int) ($plan['accounts']['kept'] ?? 0),
            'customers_inserted' => 0,
            'customers_skipped' => 0,
            'suppliers_inserted' => 0,
            'suppliers_skipped' => 0,
            'opening_lines' => 0,
            'transaction_lines' => 0,
            'kladder_created' => 0,
        );
    }
}
