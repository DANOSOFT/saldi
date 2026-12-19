<?php
// --- tests/characterization/finans/SaftImportDatabaseTest.test.php --- ver 5.1.1 --- 2026-12-18 ---
// Copyright (c) 2026 Danosoft ApS
// SPDX-License-Identifier: GPL-2.0-or-later
// 20261128 CL/LH Add DB-backed PHPUnit tests (Tests 3 & 4) for SAF-T import, zero-sum opening kladde, momsfri, double-import refusal, and non-empty transaktioner refusal.
// 20261129 CL/LH Add DB regression tests for bogfor HTML escaping, concurrent posting guard, negative reversals, 1000-line direct bogfor, zero-amount/marker kladder, and web-mode DB rollback.
// 20261129 CL/LH Add B1 regression test verifying settings-backed double-import guard survives kladdenote rename and clears on kladde deletion.
// 20261129 CL/LH Add B2 regression test verifying HTML escaping in finans/kassekladde.php editor and ompost picker.
// 20261129 CL/LH Add B3/B4 regression test verifying soft-deleted and non-active fiscal years are blocked.
// 20261129 CL/LH Add B5 regression test verifying imported bilag numbers start after existing unposted kladder in the matched fiscal year.
// 20261129 CL/LH Add B1 follow-up regression test verifying non-UTF-8 (LATIN9) usernames still persist a valid ASCII JSON import record.
// 20261212 CDX/AST finans/bogfor.php stays as on master: a file with texts it prints unescaped is refused before any write; the kassekladde escaping test seeds its payload after a clean import.
// 20261218 CL/SZ Add regression test: opening balance lines are dated at the file's SelectionStartDate, not the fiscal year start.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../support/CharacterizationEnv.php';
require_once __DIR__ . '/support/saft_import_fixture_helper.php';

final class SaftImportDatabaseTest extends TestCase
{
    /** @var resource|\PgSql\Connection|null */
    private static $tenant = null;

    private static int $fy2026 = 0;

    /** @var list<string> */
    private array $tempFiles = array();

    public static function setUpBeforeClass(): void
    {
        $reason = CharacterizationEnv::unavailableReason();
        if ($reason !== null) {
            self::markTestSkipped($reason);
        }
        CharacterizationEnv::bootstrapTenant(static::class);
        self::$tenant = CharacterizationEnv::connect(CharacterizationEnv::testDb());
        self::$fy2026 = self::ensureFiscalYear2026(self::$tenant);
        $master = CharacterizationEnv::connect(CharacterizationEnv::masterDb());
        try {
            CharacterizationEnv::rows(
                $master,
                'UPDATE online SET regnskabsaar = $1 WHERE session_id = $2',
                array(self::$fy2026, CharacterizationEnv::sessionId())
            );
            CharacterizationEnv::rows(self::$tenant, 'UPDATE brugere SET regnskabsaar = $1', array(self::$fy2026));
        } finally {
            pg_close($master);
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$tenant) {
            pg_close(self::$tenant);
            self::$tenant = null;
            CharacterizationEnv::teardownTenant();
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        $this->tempFiles = array();
    }

    /**
     * Unmodified ERST 2.1 example contains real accounting conflicts (2023 dates in 2026 period,
     * unbalanced Tx 3, unknown AccountID 123456) and must be refused cleanly by the dry-run planner.
     */
    public function testRawErst21ExampleRefusedForRealAccountingConflicts(): void
    {
        $rawPath = __DIR__ . '/fixtures/saft/saft_v2_1.xml';
        $plan = $this->runService('plan', $rawPath);

        self::assertTrue($plan['valid_xml']);
        self::assertFalse($plan['can_import']);
        $joined = implode("\n", $plan['blocking_conflicts']);
        self::assertStringContainsString('123456', $joined);
        self::assertStringContainsString('balancerer ikke', $joined);
        self::assertStringContainsString('uden for det valgte regnskabsår', $joined);
    }

    /**
     * Test 3: Import the balanced 2026 ERST 2.1 file into an empty tenant, assert all table counts,
     * opening balance debit == credit, empty transaktioner, momsfri on every line, zero automatic VAT
     * from postingLineAmounts(), and refusal of a second import.
     */
    public function testImportsBalancedSaft21IntoEmptyTenantAndRefusesDoubleImport(): void
    {
        $fixturePath = saft_test_write_balanced_v21_copy(__DIR__ . '/fixtures/saft/saft_v2_1.xml');
        $this->tempFiles[] = $fixturePath;

        $beforeCounts = $this->snapshotCounts(self::$tenant, self::$fy2026);
        self::assertSame(0, $beforeCounts['transaktioner']);
        self::assertSame(0, $beforeCounts['kladdeliste']);

        $result = $this->runService('import', $fixturePath);
        self::assertTrue($result['success'], 'Import failed: ' . (string) ($result['error'] ?? ''));

        $counts = $result['counts'];
        self::assertSame(485, $counts['accounts_inserted'] + $counts['accounts_updated']);
        self::assertSame(1, $counts['customers_inserted']);
        self::assertSame(1, $counts['suppliers_inserted']);
        self::assertSame(2, $counts['opening_lines']);
        self::assertSame(13, $counts['transaction_lines']);
        self::assertSame(4, $counts['kladder_created']);

        // Verify database state directly via PostgreSQL.
        $afterCounts = $this->snapshotCounts(self::$tenant, self::$fy2026);
        self::assertSame($beforeCounts['kontoplan'] + $counts['accounts_inserted'], $afterCounts['kontoplan']);
        self::assertSame($beforeCounts['adresser_D'] + 1, $afterCounts['adresser_D']);
        self::assertSame($beforeCounts['adresser_K'] + 1, $afterCounts['adresser_K']);
        self::assertSame(4, $afterCounts['kladdeliste']);
        self::assertSame(15, $afterCounts['kassekladde']);
        self::assertSame(0, $afterCounts['transaktioner']);

        // Verify map_to set on imported accounts and kontoplan.moms untouched on newly created accounts.
        $acc6480 = CharacterizationEnv::one(
            self::$tenant,
            'SELECT kontonr, beskrivelse, kontotype, map_to, moms FROM kontoplan WHERE regnskabsaar = $1 AND kontonr = 6480',
            array(self::$fy2026)
        );
        self::assertNotNull($acc6480);
        self::assertSame('6480', trim((string) $acc6480['map_to']));
        self::assertSame('S', trim((string) $acc6480['kontotype']));

        // Verify re-numbered customer/supplier saved with stripped CVR number.
        $custRow = CharacterizationEnv::one(
            self::$tenant,
            "SELECT kontonr, firmanavn, cvrnr, postnr, bynavn, gruppe FROM adresser WHERE art = 'D' AND firmanavn = 'Skattestyrelsen' ORDER BY id DESC LIMIT 1"
        );
        self::assertNotNull($custRow);
        self::assertMatchesRegularExpression('/^\d+$/', trim((string) $custRow['kontonr']));
        self::assertSame('19551101', trim((string) $custRow['cvrnr']));
        self::assertSame('4990', trim((string) $custRow['postnr']));

        // Verify opening kladde: sum(debit side) == sum(credit side) == 50000.00.
        $openingKladde = CharacterizationEnv::one(
            self::$tenant,
            "SELECT id, bogfort, kladdenote FROM kladdeliste WHERE kladdenote LIKE 'SAF-T import: Åbningsbalance%' LIMIT 1"
        );
        self::assertNotNull($openingKladde);
        self::assertSame('-', trim((string) $openingKladde['bogfort']));

        $openingSums = CharacterizationEnv::one(
            self::$tenant,
            'SELECT
                COALESCE(SUM(CASE WHEN debet IS NOT NULL THEN amount ELSE 0 END), 0) AS debit_sum,
                COALESCE(SUM(CASE WHEN kredit IS NOT NULL THEN amount ELSE 0 END), 0) AS credit_sum,
                COUNT(*) AS line_cnt
             FROM kassekladde WHERE kladde_id = $1',
            array((int) $openingKladde['id'])
        );
        self::assertSame(2, (int) $openingSums['line_cnt']);
        self::assertEqualsWithDelta(50000.0, (float) $openingSums['debit_sum'], 0.001);
        self::assertEqualsWithDelta((float) $openingSums['debit_sum'], (float) $openingSums['credit_sum'], 0.001);

        // Verify momsfri = 'on' on EVERY imported kassekladde line.
        $nonExempt = CharacterizationEnv::one(
            self::$tenant,
            "SELECT COUNT(*) AS cnt FROM kassekladde WHERE momsfri IS NULL OR TRIM(momsfri) != 'on'"
        );
        self::assertSame(0, (int) $nonExempt['cnt']);

        // Verify Saldi's real postingLineAmounts() computes zero automatic VAT on imported lines.
        $vatCheck = $this->runService('check-vat', (string) ((int) $openingKladde['id']));
        self::assertCount(2, $vatCheck['lines']);
        foreach ($vatCheck['lines'] as $lineCalc) {
            self::assertSame('on', $lineCalc['momsfri']);
            self::assertEqualsWithDelta(0.0, (float) $lineCalc['d_moms'], 0.001);
            self::assertEqualsWithDelta(0.0, (float) $lineCalc['k_moms'], 0.001);
        }

        // Verify second import is refused (double-import guard) and nothing changes.
        $second = $this->runService('import', $fixturePath);
        self::assertFalse($second['success']);
        self::assertStringContainsString('dobbeltimport', strtolower((string) $second['error']));
        self::assertSame($afterCounts, $this->snapshotCounts(self::$tenant, self::$fy2026));
    }

    /**
     * Test 4: Tenant with one transaktioner row -> refused, nothing written (all row counts unchanged).
     */
    public function testRefusesTenantWithExistingPostingAndWritesNothing(): void
    {
        // Clear any kladder from Test 3 so the ONLY blocking condition is the transaktioner row.
        CharacterizationEnv::rows(self::$tenant, 'DELETE FROM kassekladde');
        CharacterizationEnv::rows(self::$tenant, 'DELETE FROM kladdeliste');

        // Insert a single row into transaktioner.
        CharacterizationEnv::rows(
            self::$tenant,
            "INSERT INTO transaktioner (kontonr, bilag, transdate, logdate, logtime, beskrivelse, debet, kredit, kladde_id, afd, ansat, projekt, valuta, valutakurs, ordre_id, moms)
             VALUES (1010, 1, '2026-01-05', '2026-01-05', '12:00', 'Eksisterende postering', 100, 0, 0, 0, '0', '', 0, 100, 0, 0)"
        );

        $before = $this->snapshotCounts(self::$tenant, self::$fy2026);
        self::assertSame(1, $before['transaktioner']);

        $fixturePath = saft_test_write_balanced_v21_copy(__DIR__ . '/fixtures/saft/saft_v2_1.xml');
        $this->tempFiles[] = $fixturePath;

        $result = $this->runService('import', $fixturePath);
        self::assertFalse($result['success']);
        self::assertStringContainsString('posteringer', strtolower((string) $result['error']));

        $after = $this->snapshotCounts(self::$tenant, self::$fy2026);
        self::assertSame($before, $after);
    }

    /**
     * SAFT-02: finans/bogfor.php (unchanged from master) prints kladdenote in value='...' and kontoplan descriptions
     * raw. A file with texts that would break out there is refused before any write; safe texts import and render.
     */
    public function testRefusesTextsBogforPrintsUnescapedAndRendersSafeTexts(): void
    {
        $this->resetLedgerTables();
        $before = $this->snapshotCounts(self::$tenant, self::$fy2026);
        $unsafe = $this->writeCustomSaft21(array(
            'journal_desc' => "O'Brien & Co",
            'accounts' => array(
                array('id' => '1010', 'desc' => 'Salg', 'std' => '1010', 'type' => 'Sale'),
                array('id' => '6480', 'desc' => '<b>REVIEW</b> Bank', 'std' => '6480', 'type' => 'Asset'),
            ),
        ));
        $refused = $this->runService('import', $unsafe);
        self::assertFalse($refused['success']);
        self::assertStringContainsString('Journal O\'Brien & Co; Konto 6480', (string) $refused['error']);
        self::assertSame($before, $this->snapshotCounts(self::$tenant, self::$fy2026));

        $path = $this->writeCustomSaft21(array(
            'journal_desc' => 'Brien & Co',
            'accounts' => array(
                array('id' => '1010', 'desc' => 'Salg', 'std' => '1010', 'type' => 'Sale'),
                array('id' => '6480', 'desc' => 'Brien & Co Bank', 'std' => '6480', 'type' => 'Asset'),
            ),
            'transactions' => array(
                array(
                    'id' => 'XSS1',
                    'lines' => array(
                        array('account' => '6480', 'debit' => '250.00'),
                        array('account' => '1010', 'credit' => '250.00'),
                    ),
                ),
            ),
        ));

        $res = $this->runService('import', $path);
        self::assertTrue($res['success'], 'Import failed: ' . (string) ($res['error'] ?? ''));
        self::assertCount(1, $res['created_kladder']);
        $kladdeId = (int) $res['created_kladder'][0]['id'];

        $this->setSessionFiscalYear(self::$fy2026);
        $bogfor = $this->runService('render-bogfor', (string) $kladdeId);
        $html = (string) $bogfor['html'];

        self::assertStringContainsString('Brien & Co Bank', $html);
        self::assertStringContainsString("name=kladdenote value='SAF-T import: Journal J1 (Brien & Co)'", $html);
    }

    /**
     * SAFT-03: Concurrent posting arriving before commit must cause atomic rollback and refusal with zero imported rows.
     */
    public function testRefusesConcurrentPostingArrivingBeforeCommitAtomically(): void
    {
        $this->resetLedgerTables();
        $before = $this->snapshotCounts(self::$tenant, self::$fy2026);
        $path = $this->writeCustomSaft21();

        $res = $this->runService('import-race', $path);
        self::assertFalse($res['success']);
        self::assertStringContainsString('posteringer', strtolower((string) $res['error']));

        $after = $this->snapshotCounts(self::$tenant, self::$fy2026);
        self::assertSame(1, $after['transaktioner']);
        self::assertSame($before['kladdeliste'], $after['kladdeliste']);
        self::assertSame($before['kassekladde'], $after['kassekladde']);
        self::assertSame($before['adresser_D'], $after['adresser_D']);
    }

    /**
     * SAFT-06: Balanced reversal with negative DebitAmount and negative CreditAmount stays on original debit/credit sides.
     */
    public function testPreservesNegativeSignedReversalAmountsOnOriginalSides(): void
    {
        $this->resetLedgerTables();
        $path = $this->writeCustomSaft21(array(
            'transactions' => array(
                array(
                    'id' => 'REV1',
                    'lines' => array(
                        array('account' => '6480', 'debit' => '-10.25'),
                        array('account' => '1010', 'credit' => '-10.25'),
                    ),
                ),
            ),
        ));

        $res = $this->runService('import', $path);
        self::assertTrue($res['success'], 'Import failed: ' . (string) ($res['error'] ?? ''));
        $kladdeId = (int) $res['created_kladder'][0]['id'];

        $rows = CharacterizationEnv::rows(
            self::$tenant,
            'SELECT debet, kredit, amount, momsfri FROM kassekladde WHERE kladde_id = $1 ORDER BY id',
            array($kladdeId)
        );
        self::assertCount(2, $rows);
        // Line 1: debit side 6480 with -10.25 (NOT flipped to credit!).
        self::assertSame(6480, (int) $rows[0]['debet']);
        self::assertNull($rows[0]['kredit']);
        self::assertEqualsWithDelta(-10.25, (float) $rows[0]['amount'], 0.001);
        // Line 2: credit side 1010 with -10.25 (NOT flipped to debit!).
        self::assertNull($rows[1]['debet']);
        self::assertSame(1010, (int) $rows[1]['kredit']);
        self::assertEqualsWithDelta(-10.25, (float) $rows[1]['amount'], 0.001);

        $vatCheck = $this->runService('check-vat', (string) $kladdeId);
        self::assertEqualsWithDelta(-10.25, (float) $vatCheck['lines'][0]['d_amount'], 0.001);
        self::assertEqualsWithDelta(-10.25, (float) $vatCheck['lines'][1]['k_amount'], 0.001);
    }

    /**
     * SAFT-11: A 1,000-line draft imports cleanly and finans/bogfor.php submits only 3 fields (fitting max_input_vars=1000).
     */
    public function testImports1000LineJournalAndBogforFormFitsWithinMaxInputVars1000(): void
    {
        $this->resetLedgerTables();
        $txs = array();
        for ($i = 1; $i <= 500; $i++) {
            $txs[] = array(
                'id' => 'T' . $i,
                'lines' => array(
                    array('account' => '6480', 'debit' => '10.00'),
                    array('account' => '1010', 'credit' => '10.00'),
                ),
            );
        }
        $path = $this->writeCustomSaft21(array('transactions' => $txs));

        $res = $this->runService('import', $path);
        self::assertTrue($res['success'], 'Import failed: ' . (string) ($res['error'] ?? ''));
        self::assertCount(1, $res['created_kladder']);
        self::assertSame(1000, (int) $res['created_kladder'][0]['line_count']);
        $kladdeId = (int) $res['created_kladder'][0]['id'];

        $this->setSessionFiscalYear(self::$fy2026);
        $bogfor = $this->runService('render-bogfor', (string) $kladdeId);
        $html = (string) $bogfor['html'];
        self::assertStringContainsString('name=kladde_id', $html);
        self::assertStringContainsString('name=kladdenote', $html);
        self::assertStringContainsString('name="bogfor"', $html);
        // Count all form input fields inside bogfor.php's form: well below max_input_vars=1000!
        preg_match_all('/<input\b/i', $html, $inputs);
        self::assertLessThan(20, count($inputs[0]));
    }

    /**
     * SAFT-13: Zero-amount transaction lines are preserved, and a master-data-only import creates a marker kladde that blocks double import.
     */
    public function testPreservesZeroAmountLinesAndCreatesMarkerKladdeForMasterDataOnly(): void
    {
        // Part A: zero-amount transaction lines preserved in kassekladde.
        $this->resetLedgerTables();
        $zeroTxPath = $this->writeCustomSaft21(array(
            'transactions' => array(
                array(
                    'id' => 'ZERO1',
                    'lines' => array(
                        array('account' => '6480', 'debit' => '0.00'),
                        array('account' => '1010', 'credit' => '0.00'),
                    ),
                ),
            ),
        ));
        $resZero = $this->runService('import', $zeroTxPath);
        self::assertTrue($resZero['success'], 'Zero-amount tx import failed: ' . (string) ($resZero['error'] ?? ''));
        self::assertSame(2, (int) $resZero['counts']['transaction_lines']);
        self::assertSame(1, (int) $resZero['counts']['kladder_created']);
        $rows = CharacterizationEnv::rows(
            self::$tenant,
            'SELECT debet, kredit, amount, momsfri FROM kassekladde WHERE kladde_id = $1 ORDER BY id',
            array((int) $resZero['created_kladder'][0]['id'])
        );
        self::assertCount(2, $rows);
        self::assertEqualsWithDelta(0.0, (float) $rows[0]['amount'], 0.001);
        self::assertSame('on', trim((string) $rows[0]['momsfri']));
        self::assertFalse($this->runService('import', $zeroTxPath)['success']);

        // Part B: master-data-only import (zero openings, zero transactions) creates marker kladde and refuses repeat import.
        $this->resetLedgerTables();
        $masterOnlyPath = $this->writeCustomSaft21(array('transactions' => array()));
        $resMaster = $this->runService('import', $masterOnlyPath);
        self::assertTrue($resMaster['success'], 'Master-data-only import failed: ' . (string) ($resMaster['error'] ?? ''));
        self::assertSame(1, (int) $resMaster['counts']['kladder_created']);
        self::assertSame('marker', (string) $resMaster['created_kladder'][0]['kind']);
        self::assertStringContainsString('SAF-T import: Stamdata', (string) $resMaster['created_kladder'][0]['note']);

        $repeat = $this->runService('import', $masterOnlyPath);
        self::assertFalse($repeat['success']);
        self::assertStringContainsString('dobbeltimport', strtolower((string) $repeat['error']));
    }

    /**
     * SAFT-14: A DB write error in web mode ($webservice=false) rolls back atomically and returns a structured error without calling exit().
     */
    public function testWebModeDbWriteErrorRollsBackCleanlyWithoutExiting(): void
    {
        $this->resetLedgerTables();
        $before = $this->snapshotCounts(self::$tenant, self::$fy2026);
        $path = $this->writeCustomSaft21(array(
            'customers' => array(
                array('id' => '7777', 'name' => 'Rollback Test Kunde'),
            ),
        ));

        // Install a temporary BEFORE INSERT trigger directly via PostgreSQL to force a real DB error mid-transaction.
        CharacterizationEnv::rows(
            self::$tenant,
            "CREATE OR REPLACE FUNCTION saft_test_fail_kassekladde() RETURNS trigger AS $$ BEGIN RAISE EXCEPTION 'saft_test_forced_write_failure'; END; $$ LANGUAGE plpgsql"
        );
        CharacterizationEnv::rows(self::$tenant, 'DROP TRIGGER IF EXISTS trg_saft_test_fail_kassekladde ON kassekladde');
        CharacterizationEnv::rows(
            self::$tenant,
            'CREATE TRIGGER trg_saft_test_fail_kassekladde BEFORE INSERT ON kassekladde FOR EACH ROW EXECUTE FUNCTION saft_test_fail_kassekladde()'
        );

        try {
            $res = $this->runService('import-db-error', $path);
        } finally {
            CharacterizationEnv::rows(self::$tenant, 'DROP TRIGGER IF EXISTS trg_saft_test_fail_kassekladde ON kassekladde');
            CharacterizationEnv::rows(self::$tenant, 'DROP FUNCTION IF EXISTS saft_test_fail_kassekladde()');
        }
        self::assertFalse($res['success']);
        self::assertStringContainsString('rullet tilbage', strtolower((string) $res['error']));
        self::assertFalse($res['webservice_after'], '$GLOBALS[webservice] must be restored after import.');

        $after = $this->snapshotCounts(self::$tenant, self::$fy2026);
        self::assertSame($before, $after, 'All partial writes must roll back on DB error.');
    }

    /**
     * B1: Double-import guard tracks created kladde IDs in settings (var_grp='saftImport'),
     * survives renaming every kladde's kladdenote to 'Januar', clears when the kladder are deleted,
     * and does not depend on kladdenote text.
     */
    public function testDoubleImportGuardSurvivesKladdeRenameAndClearsOnDelete(): void
    {
        $this->resetLedgerTables();
        $fixturePath = saft_test_write_balanced_v21_copy(__DIR__ . '/fixtures/saft/saft_v2_1.xml');
        $this->tempFiles[] = $fixturePath;

        $res = $this->runService('import', $fixturePath);
        self::assertTrue($res['success'], 'Import failed: ' . (string) ($res['error'] ?? ''));
        $createdIds = array();
        foreach ($res['created_kladder'] as $k) {
            $createdIds[] = (int) $k['id'];
        }
        self::assertNotEmpty($createdIds);

        // Verify settings metadata row was written inside the import transaction.
        $settingRows = CharacterizationEnv::rows(
            self::$tenant,
            "SELECT var_name, var_value, var_description, user_id FROM settings WHERE var_grp = 'saftImport' ORDER BY id"
        );
        self::assertCount(1, $settingRows);
        self::assertSame('import', (string) $settingRows[0]['var_name']);
        $meta = json_decode((string) $settingRows[0]['var_value'], true);
        self::assertIsArray($meta);
        self::assertSame(hash_file('sha256', $fixturePath), $meta['sha256'] ?? null);
        self::assertSame($createdIds, $meta['kladde_ids'] ?? null);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string) ($meta['date'] ?? ''));
        self::assertNotSame('', trim((string) ($meta['user'] ?? '')));

        // Rename every created kladde's kladdenote to "Januar" via SQL -> planner must still block with those IDs.
        CharacterizationEnv::rows(self::$tenant, "UPDATE kladdeliste SET kladdenote = 'Januar'");

        $planAfterRename = $this->runService('plan', $fixturePath);
        self::assertFalse($planAfterRename['can_import'], 'Re-plan after renaming kladdenote must still be blocked.');
        $conflictsAfterRename = implode("\n", $planAfterRename['blocking_conflicts']);
        self::assertStringContainsString('dobbeltimport', strtolower($conflictsAfterRename));
        foreach ($createdIds as $id) {
            self::assertStringContainsString('#' . $id, $conflictsAfterRename);
        }

        // Delete all created kladder (without touching settings) -> block clears.
        CharacterizationEnv::rows(self::$tenant, 'DELETE FROM kassekladde');
        CharacterizationEnv::rows(self::$tenant, 'DELETE FROM kladdeliste');

        // Also insert an unrelated kladde with a 'SAF-T import' note (id=9999) to prove kladdenote text is ignored.
        CharacterizationEnv::rows(
            self::$tenant,
            "INSERT INTO kladdeliste (id, kladdenote, kladdedate, bogfort, hvem, oprettet_af, tidspkt)
             VALUES (9999, 'SAF-T import: manuel kladde', '2026-01-10', '-', 'chartest', 'chartest', '')"
        );

        try {
            $planAfterDelete = $this->runService('plan', $fixturePath);
            self::assertTrue(
                $planAfterDelete['can_import'],
                'Deleting imported kladder should clear the double-import block; got: ' . implode('; ', $planAfterDelete['blocking_conflicts'])
            );
        } finally {
            CharacterizationEnv::rows(self::$tenant, 'DELETE FROM kladdeliste WHERE id = 9999');
        }
    }

    /**
     * B2: finans/kassekladde.php editor and ompost destination picker must HTML-escape
     * file-derived account descriptions and kladdenote values without double-escaping.
     */
    public function testKassekladdeEditorAndOmpostPickerHtmlEscapeImportedStrings(): void
    {
        $this->resetLedgerTables();
        $accPayload = "O'Brien <script>x</script>";
        $notePayload = '\'"><img src=x onerror=1>';

        // The planner refuses '<' in these texts, so the payload is seeded after a clean import (hand-typed data).
        $path = $this->writeCustomSaft21(array(
            'accounts' => array(
                array('id' => '1010', 'desc' => 'Salg', 'std' => '1010', 'type' => 'Sale'),
                array('id' => '6480', 'desc' => 'Bank', 'std' => '6480', 'type' => 'Asset'),
            ),
            'transactions' => array(
                array(
                    'id' => 'XSS-KK',
                    'lines' => array(
                        array('account' => '6480', 'debit' => '125.00'),
                        array('account' => '1010', 'credit' => '125.00'),
                    ),
                ),
            ),
        ));

        $res = $this->runService('import', $path);
        self::assertTrue($res['success'], 'Import failed: ' . (string) ($res['error'] ?? ''));
        self::assertCount(1, $res['created_kladder']);
        $kladdeId = (int) $res['created_kladder'][0]['id'];
        CharacterizationEnv::rows(
            self::$tenant,
            "UPDATE kontoplan SET beskrivelse = $1 WHERE kontonr IN ('1010', '6480') AND regnskabsaar = $2",
            array($accPayload, self::$fy2026)
        );
        CharacterizationEnv::rows(self::$tenant, 'UPDATE kladdeliste SET kladdenote = $1 WHERE id = $2', array($notePayload, $kladdeId));

        $this->setSessionFiscalYear(self::$fy2026);

        // 1. Kassekladde editor renders debit/credit account tooltips and kladdenote safely.
        $editor = $this->runService('render-kassekladde', (string) $kladdeId);
        $editorHtml = (string) $editor['html'];
        self::assertStringContainsString("name='debe1'", $editorHtml);
        self::assertStringContainsString("name='kred2'", $editorHtml);
        self::assertStringNotContainsString($accPayload, $editorHtml, 'Raw account description payload must not appear in editor HTML.');
        self::assertStringNotContainsString($notePayload, $editorHtml, 'Raw kladdenote payload must not appear in editor HTML.');
        $escapedAcc = htmlspecialchars($accPayload, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $escapedNote = htmlspecialchars($notePayload, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        self::assertStringContainsString("title='{$escapedAcc}", $editorHtml);
        self::assertStringContainsString("title= '{$escapedAcc}", $editorHtml);
        self::assertStringContainsString($escapedNote, $editorHtml);

        // 2. Reversal destination picker (ompost) renders kladdenote safely.
        $ompost = $this->runService('render-kassekladde-ompost', (string) $kladdeId);
        $ompostHtml = (string) $ompost['html'];
        self::assertStringContainsString('ompost_til=' . $kladdeId, $ompostHtml);
        self::assertStringNotContainsString($notePayload, $ompostHtml, 'Raw kladdenote payload must not appear in ompost picker HTML.');
        self::assertStringContainsString($escapedNote, $ompostHtml);
    }

    /**
     * B3 + B4: Planner excludes soft-deleted fiscal years (box10 set), requires the matched year to be
     * the session's active fiscal year, allows import when active, and importer refuses if active year changed.
     */
    public function testRefusesSoftDeletedAndNonActiveFiscalYears(): void
    {
        $this->resetLedgerTables();
        $path = $this->writeCustomSaft21();

        // Ensure a second open fiscal year (2027) exists for mismatch tests.
        $existing2027 = CharacterizationEnv::one(
            self::$tenant,
            "SELECT kodenr FROM grupper WHERE art = 'RA' AND TRIM(box2) = '2027' AND TRIM(box4) = '2027' LIMIT 1"
        );
        if ($existing2027 !== null) {
            $fy2027 = (int) $existing2027['kodenr'];
        } else {
            $max = CharacterizationEnv::one(self::$tenant, "SELECT COALESCE(MAX(kodenr), 0) AS mx FROM grupper WHERE art = 'RA'");
            $fy2027 = ((int) $max['mx']) + 1;
            CharacterizationEnv::rows(
                self::$tenant,
                "INSERT INTO grupper (beskrivelse, kode, kodenr, art, box1, box2, box3, box4, box5)
                 VALUES ('2027', '', $1, 'RA', '01', '2027', '12', '2027', 'on')",
                array($fy2027)
            );
        }

        try {
            // B4: Soft-deleted fiscal year (box10 = 'on' and timestamp) must not match.
            $this->setSessionFiscalYear(self::$fy2026);
            foreach (array('on', '1760000000') as $deletedMarker) {
                CharacterizationEnv::rows(
                    self::$tenant,
                    "UPDATE grupper SET box10 = $1 WHERE art = 'RA' AND kodenr = $2",
                    array($deletedMarker, self::$fy2026)
                );
                $deletedPlan = $this->runService('plan', $path);
                self::assertFalse($deletedPlan['can_import'], "Deleted fiscal year (box10={$deletedMarker}) must block import.");
                self::assertNull($deletedPlan['fiscal_year'], "Deleted fiscal year (box10={$deletedMarker}) must not match.");
            }
            CharacterizationEnv::rows(
                self::$tenant,
                "UPDATE grupper SET box10 = '' WHERE art = 'RA' AND kodenr = $1",
                array(self::$fy2026)
            );

            // B3: Matching year exists (2026) but session active year is 2027 -> blocked with year in message.
            $this->setSessionFiscalYear($fy2027);
            $mismatchPlan = $this->runService('plan', $path);
            self::assertFalse($mismatchPlan['can_import'], 'Non-active matched fiscal year must be blocked.');
            $mismatchConflicts = implode("\n", $mismatchPlan['blocking_conflicts']);
            self::assertStringContainsString(
                'Filen hører til regnskabsår ' . self::$fy2026 . ' (2026). Skift til dette regnskabsår først, og upload filen igen.',
                $mismatchConflicts
            );

            // B3: Importer also refuses when active year is not the matched year.
            $mismatchImport = $this->runService('import', $path);
            self::assertFalse($mismatchImport['success']);
            self::assertStringContainsString(
                'Filen hører til regnskabsår ' . self::$fy2026 . ' (2026).',
                (string) $mismatchImport['error']
            );

            // B3: Active year matches 2026 -> allowed.
            $this->setSessionFiscalYear(self::$fy2026);
            $activePlan = $this->runService('plan', $path);
            self::assertTrue(
                $activePlan['can_import'],
                'Active fiscal year should be allowed; got: ' . implode('; ', $activePlan['blocking_conflicts'])
            );
        } finally {
            CharacterizationEnv::rows(
                self::$tenant,
                "UPDATE grupper SET box10 = '' WHERE art = 'RA' AND kodenr = $1",
                array(self::$fy2026)
            );
            $this->setSessionFiscalYear(self::$fy2026);
        }
    }

    /**
     * B5: When an unposted manual kladde already uses bilag 1-3 in the matched fiscal year,
     * imported opening and journal vouchers must start at 4 with zero collisions.
     */
    public function testBilagNumbersStartAfterExistingUnpostedKladderInFiscalYear(): void
    {
        $this->resetLedgerTables();
        $this->setSessionFiscalYear(self::$fy2026);

        // Create an unposted manual kladde with bilag 1..3 inside 2026 (plus an older 2025 line with bilag 50).
        CharacterizationEnv::rows(
            self::$tenant,
            "INSERT INTO kladdeliste (id, kladdenote, kladdedate, bogfort, hvem, oprettet_af, tidspkt)
             VALUES (1, 'Manuel kladde', '2026-01-10', '-', 'chartest', 'chartest', '')"
        );
        foreach (array(
            array(1, '2026-01-05'),
            array(2, '2026-01-06'),
            array(3, '2026-01-07'),
            array(50, '2025-12-31'),
        ) as $seed) {
            CharacterizationEnv::rows(
                self::$tenant,
                "INSERT INTO kassekladde (bilag, transdate, beskrivelse, d_type, debet, k_type, kredit, faktura, amount, kladde_id, momsfri, valuta, afd, ansat, projekt, ordre_id)
                 VALUES ($1, $2, 'Eksisterende manuel linje', 'F', 6480, 'F', 1010, '', 100.00, 1, 'on', 0, 0, '0', '', 0)",
                $seed
            );
        }

        $fixturePath = saft_test_write_balanced_v21_copy(__DIR__ . '/fixtures/saft/saft_v2_1.xml');
        $this->tempFiles[] = $fixturePath;

        $res = $this->runService('import', $fixturePath);
        self::assertTrue($res['success'], 'Import failed: ' . (string) ($res['error'] ?? ''));

        $createdIds = array();
        foreach ($res['created_kladder'] as $k) {
            $createdIds[] = (int) $k['id'];
        }
        self::assertNotEmpty($createdIds);
        self::assertNotContains(1, $createdIds);

        $idList = implode(',', $createdIds);
        $importedRows = CharacterizationEnv::rows(
            self::$tenant,
            "SELECT DISTINCT bilag FROM kassekladde WHERE kladde_id IN ({$idList}) ORDER BY bilag"
        );
        $importedBilags = array();
        foreach ($importedRows as $r) {
            $importedBilags[] = (int) $r['bilag'];
        }

        self::assertNotEmpty($importedBilags);
        self::assertSame(4, min($importedBilags), 'Imported vouchers must start at 4 (after existing bilag 1-3 in 2026).');
        self::assertSame(array(), array_values(array_intersect(array(1, 2, 3), $importedBilags)));
        self::assertSame(array(4, 5, 6, 7), $importedBilags);
    }

    /**
     * A file whose SelectionStartDate lies after the fiscal year start gets its opening balance lines
     * dated at the selection start, so the balance is not booked before the period the file covers.
     */
    public function testOpeningBalanceIsDatedAtSelectionStartNotFiscalYearStart(): void
    {
        $this->resetLedgerTables();
        $this->setSessionFiscalYear(self::$fy2026);

        $fixturePath = saft_test_write_balanced_v21_copy(__DIR__ . '/fixtures/saft/saft_v2_1.xml');
        $this->tempFiles[] = $fixturePath;
        $xml = (string) file_get_contents($fixturePath);
        $replaced = 0;
        $xml = str_replace(
            '<SelectionStartDate>2026-01-01</SelectionStartDate>',
            '<SelectionStartDate>2026-02-01</SelectionStartDate>',
            $xml,
            $replaced
        );
        self::assertSame(1, $replaced);
        file_put_contents($fixturePath, $xml);

        $res = $this->runService('import', $fixturePath);
        self::assertTrue($res['success'], 'Import failed: ' . (string) ($res['error'] ?? ''));

        $openingKladde = CharacterizationEnv::one(
            self::$tenant,
            "SELECT id FROM kladdeliste WHERE kladdenote LIKE 'SAF-T import: Åbningsbalance%' LIMIT 1"
        );
        self::assertNotNull($openingKladde);
        $dates = CharacterizationEnv::rows(
            self::$tenant,
            'SELECT DISTINCT transdate FROM kassekladde WHERE kladde_id = $1',
            array((int) $openingKladde['id'])
        );
        self::assertCount(1, $dates);
        self::assertSame('2026-02-01', trim((string) $dates[0]['transdate']));
    }

    /**
     * B1 follow-up: A username containing a non-UTF-8 (LATIN9) byte such as "\xE6ble" must not make
     * SaftImporter::insertImportSetting()'s json_encode() fail; the settings row must be written as valid ASCII JSON.
     */
    public function testImportSucceedsAndWritesAsciiSettingsRowForNonUtf8Username(): void
    {
        $this->resetLedgerTables();
        $this->setSessionFiscalYear(self::$fy2026);

        $path = $this->writeCustomSaft21();
        $latin9Username = "\xE6ble";
        $res = $this->runService('import', $path, base64_encode($latin9Username));
        self::assertTrue($res['success'], 'Import with non-UTF-8 username failed: ' . (string) ($res['error'] ?? ''));

        $createdIds = array();
        foreach ($res['created_kladder'] as $k) {
            $createdIds[] = (int) $k['id'];
        }
        self::assertNotEmpty($createdIds);

        $settingRows = CharacterizationEnv::rows(
            self::$tenant,
            "SELECT var_value FROM settings WHERE var_grp = 'saftImport' AND var_name = 'import'"
        );
        self::assertCount(1, $settingRows, 'Expected one settings row recording the SAF-T import.');

        $rawJson = (string) $settingRows[0]['var_value'];
        self::assertMatchesRegularExpression('/^[\x20-\x7E]+$/', $rawJson, 'Stored settings var_value must be pure ASCII JSON.');
        $meta = json_decode($rawJson, true);
        self::assertIsArray($meta);
        self::assertSame($createdIds, array_map('intval', $meta['kladde_ids'] ?? array()));
        self::assertNotSame('', (string) ($meta['sha256'] ?? ''));
        self::assertStringContainsString('ble', (string) ($meta['user'] ?? ''));

        // Confirm the written settings row activates the B1 double-import guard on re-plan.
        $replan = $this->runService('plan', $path);
        self::assertFalse($replan['can_import']);
        self::assertStringContainsString('dobbeltimport', strtolower(implode("\n", $replan['blocking_conflicts'])));
    }

    private function resetLedgerTables(): void
    {
        CharacterizationEnv::rows(self::$tenant, 'DELETE FROM kassekladde');
        CharacterizationEnv::rows(self::$tenant, 'DELETE FROM kladdeliste');
        CharacterizationEnv::rows(self::$tenant, 'DELETE FROM transaktioner');
        CharacterizationEnv::rows(self::$tenant, "DELETE FROM settings WHERE var_grp = 'saftImport'");
    }

    private function setSessionFiscalYear(int $fyCode): void
    {
        $master = CharacterizationEnv::connect(CharacterizationEnv::masterDb());
        try {
            CharacterizationEnv::rows(
                $master,
                'UPDATE online SET regnskabsaar = $1 WHERE session_id = $2',
                array($fyCode, CharacterizationEnv::sessionId())
            );
        } finally {
            pg_close($master);
        }
    }

    /**
     * Write a minimal XSD-valid 2026 SAF-T 2.1 file for DB tests.
     *
     * @param array<string, mixed> $opts
     */
    private function writeCustomSaft21(array $opts = array()): string
    {
        $journalDesc = htmlspecialchars((string) ($opts['journal_desc'] ?? 'Finans'), ENT_XML1);
        $accounts = $opts['accounts'] ?? array(
            array('id' => '1010', 'desc' => 'Salg', 'std' => '1010', 'type' => 'Sale'),
            array('id' => '6480', 'desc' => 'Bank', 'std' => '6480', 'type' => 'Asset'),
        );
        $customers = $opts['customers'] ?? array();
        $transactions = $opts['transactions'] ?? array(
            array(
                'id' => 'T1',
                'lines' => array(
                    array('account' => '6480', 'debit' => '100.00'),
                    array('account' => '1010', 'credit' => '100.00'),
                ),
            ),
        );

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<AuditFile xmlns="urn:StandardAuditFile-Taxation-Financial:DK">' . "\n";
        $xml .= "<Header>\n";
        $xml .= "  <AuditFileVersion>2.1</AuditFileVersion>\n";
        $xml .= "  <AuditFileCountry>DK</AuditFileCountry>\n";
        $xml .= "  <AuditFileDateCreated>2026-12-31</AuditFileDateCreated>\n";
        $xml .= "  <SoftwareCompanyName>Saldi Test</SoftwareCompanyName>\n";
        $xml .= "  <SoftwareID>Saldi</SoftwareID>\n";
        $xml .= "  <SoftwareVersion>5.1.1</SoftwareVersion>\n";
        $xml .= "  <Company>\n";
        $xml .= "    <CVR>10150817</CVR>\n";
        $xml .= "    <Name>Test ApS</Name>\n";
        $xml .= "    <Address><StreetName>Vej</StreetName><Number>1</Number><City>Aarhus</City><PostalCode>8000</PostalCode><Country>DK</Country></Address>\n";
        $xml .= "    <BankAccount><IBANNumber>DK5000400440116243</IBANNumber></BankAccount>\n";
        $xml .= "  </Company>\n";
        $xml .= "  <DefaultCurrencyCode>DKK</DefaultCurrencyCode>\n";
        $xml .= "  <SelectionCriteria><SelectionStartDate>2026-01-01</SelectionStartDate><SelectionEndDate>2026-12-31</SelectionEndDate></SelectionCriteria>\n";
        $xml .= "  <TaxAccountingBasis>Regnskabsdata</TaxAccountingBasis>\n";
        $xml .= "  <TaxEntity>DFV</TaxEntity>\n";
        $xml .= "</Header>\n";
        $xml .= "<MasterFiles>\n";
        $xml .= "  <GeneralLedgerAccounts>\n";
        $xml .= "    <NameOfStandardAccount>Standardkontoplanen</NameOfStandardAccount>\n";
        $xml .= "    <VersionOfStandardAccount>20260101</VersionOfStandardAccount>\n";
        foreach ($accounts as $acc) {
            $id = htmlspecialchars((string) $acc['id'], ENT_XML1);
            $desc = htmlspecialchars((string) $acc['desc'], ENT_XML1);
            $std = htmlspecialchars((string) ($acc['std'] ?? '1010'), ENT_XML1);
            $type = htmlspecialchars((string) ($acc['type'] ?? 'Other'), ENT_XML1);
            $xml .= "    <Account><AccountID>{$id}</AccountID><AccountDescription>{$desc}</AccountDescription><StandardAccountID>{$std}</StandardAccountID><AccountType>{$type}</AccountType><OpeningDebitBalance>0.00</OpeningDebitBalance><ClosingDebitBalance>0.00</ClosingDebitBalance></Account>\n";
        }
        $xml .= "  </GeneralLedgerAccounts>\n";
        if ($customers !== array()) {
            $xml .= "  <Customers>\n";
            foreach ($customers as $c) {
                $cid = htmlspecialchars((string) $c['id'], ENT_XML1);
                $cname = htmlspecialchars((string) $c['name'], ENT_XML1);
                $xml .= "    <Customer><CustomerID>{$cid}</CustomerID><CVR>12345678</CVR><Name>{$cname}</Name><Address><StreetName>Vej</StreetName><Number>2</Number><City>Odense</City><PostalCode>5000</PostalCode><Country>DK</Country></Address><OpeningDebitBalance>0.00</OpeningDebitBalance><ClosingDebitBalance>0.00</ClosingDebitBalance></Customer>\n";
            }
            $xml .= "  </Customers>\n";
        }
        $xml .= "  <TaxTable><TaxTableEntry><TaxType>VAT</TaxType><Description>VAT</Description>\n";
        $xml .= "    <TaxCodeDetails><TaxCode>Salg25</TaxCode><StandardTaxCode>S1</StandardTaxCode><EffectiveDate>2020-01-01</EffectiveDate><Description>Salgsmoms</Description><TaxPercentage>25</TaxPercentage><Country>DK</Country></TaxCodeDetails>\n";
        $xml .= "  </TaxTableEntry></TaxTable>\n";
        $xml .= "</MasterFiles>\n";
        $lineTotal = 0;
        foreach ($transactions as $t) {
            $lineTotal += count($t['lines']);
        }
        $xml .= "<GeneralLedgerEntries>\n";
        $xml .= "  <NumberOfEntries>{$lineTotal}</NumberOfEntries>\n";
        $xml .= "  <TotalDebit>0.00</TotalDebit>\n";
        $xml .= "  <TotalCredit>0.00</TotalCredit>\n";
        $xml .= "  <Journal><JournalID>J1</JournalID><Description>{$journalDesc}</Description><Type>GL</Type>\n";
        $recId = 1;
        foreach ($transactions as $t) {
            $tid = htmlspecialchars((string) $t['id'], ENT_XML1);
            $xml .= "    <Transaction><TransactionID>{$tid}</TransactionID><Period>1</Period><PeriodYear>2026</PeriodYear><TransactionDate>2026-02-01</TransactionDate><Description>Post</Description><SystemEntryDate>2026-02-01</SystemEntryDate><GLPostingDate>2026-02-01</GLPostingDate><SystemID>{$tid}</SystemID>\n";
            foreach ($t['lines'] as $l) {
                $accId = htmlspecialchars((string) $l['account'], ENT_XML1);
                $xml .= "      <Line><RecordID>{$recId}</RecordID><AccountID>{$accId}</AccountID><Description>Linje {$recId}</Description>";
                if (isset($l['debit'])) {
                    $amt = htmlspecialchars((string) $l['debit'], ENT_XML1);
                    $xml .= "<DebitAmount><Amount>{$amt}</Amount><CurrencyCode>DKK</CurrencyCode><CurrencyAmount>{$amt}</CurrencyAmount><ExchangeRate>1.0</ExchangeRate></DebitAmount>";
                } else {
                    $amt = htmlspecialchars((string) ($l['credit'] ?? '0.00'), ENT_XML1);
                    $xml .= "<CreditAmount><Amount>{$amt}</Amount><CurrencyCode>DKK</CurrencyCode><CurrencyAmount>{$amt}</CurrencyAmount><ExchangeRate>1.0</ExchangeRate></CreditAmount>";
                }
                $xml .= "</Line>\n";
                $recId++;
            }
            $xml .= "    </Transaction>\n";
        }
        $xml .= "  </Journal>\n";
        $xml .= "</GeneralLedgerEntries>\n";
        $xml .= "</AuditFile>\n";

        $path = sys_get_temp_dir() . '/saldi-saft-db-' . bin2hex(random_bytes(8)) . '.xml';
        file_put_contents($path, $xml);
        $this->tempFiles[] = $path;
        return $path;
    }

    /**
     * Ensure fiscal year 2026 (2026-01-01..2026-12-31) exists in grupper art='RA' and return its kodenr.
     *
     * @param resource|\PgSql\Connection $conn
     */
    private static function ensureFiscalYear2026($conn): int
    {
        $existing = CharacterizationEnv::one(
            $conn,
            "SELECT kodenr FROM grupper WHERE art = 'RA' AND TRIM(box2) = '2026' AND TRIM(box4) = '2026' LIMIT 1"
        );
        if ($existing !== null) {
            return (int) $existing['kodenr'];
        }
        $max = CharacterizationEnv::one($conn, "SELECT COALESCE(MAX(kodenr), 0) AS mx FROM grupper WHERE art = 'RA'");
        $fyCode = ((int) $max['mx']) + 1;
        CharacterizationEnv::rows(
            $conn,
            "INSERT INTO grupper (beskrivelse, kode, kodenr, art, box1, box2, box3, box4, box5)
             VALUES ('2026', '', $1, 'RA', '01', '2026', '12', '2026', 'on')",
            array($fyCode)
        );
        return $fyCode;
    }

    /**
     * @param resource|\PgSql\Connection $conn
     * @return array<string, int>
     */
    private function snapshotCounts($conn, int $fyCode): array
    {
        $konto = CharacterizationEnv::one($conn, 'SELECT COUNT(*) AS c FROM kontoplan WHERE regnskabsaar = $1', array($fyCode));
        $deb = CharacterizationEnv::one($conn, "SELECT COUNT(*) AS c FROM adresser WHERE art = 'D'");
        $kred = CharacterizationEnv::one($conn, "SELECT COUNT(*) AS c FROM adresser WHERE art = 'K'");
        $kl = CharacterizationEnv::one($conn, 'SELECT COUNT(*) AS c FROM kladdeliste');
        $kk = CharacterizationEnv::one($conn, 'SELECT COUNT(*) AS c FROM kassekladde');
        $tr = CharacterizationEnv::one($conn, 'SELECT COUNT(*) AS c FROM transaktioner');

        return array(
            'kontoplan' => (int) $konto['c'],
            'adresser_D' => (int) $deb['c'],
            'adresser_K' => (int) $kred['c'],
            'kladdeliste' => (int) $kl['c'],
            'kassekladde' => (int) $kk['c'],
            'transaktioner' => (int) $tr['c'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function runService(string $mode, string $arg, ?string $extraArg = null): array
    {
        $args = array($mode, CharacterizationEnv::sessionId(), $arg);
        if ($extraArg !== null) {
            $args[] = $extraArg;
        }
        $res = CharacterizationEnv::runChild(
            __DIR__ . '/support/run_saft_import_service.php',
            $args
        );
        self::assertSame(
            0,
            $res['exit'],
            "Service runner failed ({$mode}):\nSTDOUT:\n{$res['stdout']}\nSTDERR:\n{$res['stderr']}"
        );
        $decoded = json_decode(trim($res['stdout']), true);
        self::assertIsArray($decoded, "Invalid JSON from service runner ({$mode}):\n{$res['stdout']}\n{$res['stderr']}");
        return $decoded;
    }
}
