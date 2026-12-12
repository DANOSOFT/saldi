<?php
// --- tests/characterization/finans/SaftImportPageTest.test.php --- ver 5.1.1 --- 2026-12-12 ---
// Copyright (c) 2026 Danosoft ApS
// SPDX-License-Identifier: GPL-2.0-or-later
// 20261128 CL/LH Add page-level PHPUnit test (Test 7) covering finans/saftImport.php upload, preview, confirm, PRG result, temp cleanup, and importer.php form target.
// 20261129 CL/LH Add page regression tests for cross-company token isolation, mismatched fiscal-year switching/direct bogfor, permission-gate alignment, and TTL/logout cleanup.
// 20261129 CL/LH Update page tests for B3 active-fiscal-year enforcement, confirm refusal after year switch, and direct kassekladde/bogfor links.
// 20261129 CL/LH Add B6 page test verifying private pending-upload path/permissions and cleanup on cancel and confirm (success and failure).
// 20261212 CDX/AST Verify preview, confirmation, tenant switching and cleanup.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../support/CharacterizationEnv.php';
require_once __DIR__ . '/support/saft_import_fixture_helper.php';

final class SaftImportPageTest extends TestCase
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

        $existing = CharacterizationEnv::one(
            self::$tenant,
            "SELECT kodenr FROM grupper WHERE art = 'RA' AND TRIM(box2) = '2026' AND TRIM(box4) = '2026' LIMIT 1"
        );
        if ($existing !== null) {
            self::$fy2026 = (int) $existing['kodenr'];
        } else {
            $max = CharacterizationEnv::one(self::$tenant, "SELECT COALESCE(MAX(kodenr), 0) AS mx FROM grupper WHERE art = 'RA'");
            self::$fy2026 = ((int) $max['mx']) + 1;
            CharacterizationEnv::rows(
                self::$tenant,
                "INSERT INTO grupper (beskrivelse, kode, kodenr, art, box1, box2, box3, box4, box5)
                 VALUES ('2026', '', $1, 'RA', '01', '2026', '12', '2026', 'on')",
                array(self::$fy2026)
            );
        }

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

    public function testImporterFormTargetsSaftImportPhp(): void
    {
        $importerSrc = file_get_contents(__DIR__ . '/../../../finans/importer.php');
        self::assertIsString($importerSrc);
        self::assertStringContainsString('action=\"saftImport.php\"', $importerSrc);
        self::assertStringNotContainsString('action=\"xmlimport.php\"', $importerSrc);
    }

    /**
     * Test 7: Full page flow on finans/saftImport.php: POST upload -> PRG -> GET preview -> POST confirm -> PRG -> GET result.
     */
    public function testUploadPreviewConfirmAndPrgResultFlow(): void
    {
        $fixturePath = saft_test_write_balanced_v21_copy(__DIR__ . '/fixtures/saft/saft_v2_1.xml');
        $this->tempFiles[] = $fixturePath;
        $csrf = bin2hex(random_bytes(16));

        // 1. POST upload -> PRG redirect to preview with a session-bound token.
        $uploadRes = $this->runPage(array(
            'method' => 'POST',
            'post' => array('action' => 'upload', 'csrf_token' => $csrf),
            'csrf_token' => $csrf,
            'upload_file' => $fixturePath,
        ));
        self::assertIsString($uploadRes['redirect']);
        self::assertStringContainsString('saftImport.php?step=preview&token=', $uploadRes['redirect']);
        parse_str((string) parse_url($uploadRes['redirect'], PHP_URL_QUERY), $previewQuery);
        $token = (string) ($previewQuery['token'] ?? '');
        self::assertNotSame('', $token);
        self::assertTrue($uploadRes['tokens'][$token]['exists'] ?? false, 'Uploaded temp file should exist before confirm.');
        $storedTempFile = (string) $uploadRes['tokens'][$token]['file'];

        // Confirm DB is still untouched before user confirms.
        $klBefore = CharacterizationEnv::one(self::$tenant, 'SELECT COUNT(*) AS c FROM kladdeliste');
        self::assertSame(0, (int) $klBefore['c']);

        // 2. GET preview -> renders dry-run counts, VAT report, renumbered table, and Confirm button.
        $previewRes = $this->runPage(array(
            'method' => 'GET',
            'get' => array('step' => 'preview', 'token' => $token),
        ));
        self::assertNull($previewRes['redirect']);
        self::assertStringContainsString('SAF-T DK v2.1', $previewRes['html']);
        self::assertStringContainsString('Momsrapport (TaxTable)', $previewRes['html']);
        self::assertStringContainsString('DK-12345', $previewRes['html']);
        self::assertStringContainsString('name="action" value="confirm"', $previewRes['html']);
        self::assertStringNotContainsString('Blokerende konflikter', $previewRes['html']);

        // Still zero rows written after preview.
        $klAfterPreview = CharacterizationEnv::one(self::$tenant, 'SELECT COUNT(*) AS c FROM kladdeliste');
        self::assertSame(0, (int) $klAfterPreview['c']);

        // 3. POST confirm -> runs transactional import, deletes temp file, PRG-redirects to result.
        $confirmRes = $this->runPage(array(
            'method' => 'POST',
            'post' => array('action' => 'confirm', 'token' => $token, 'csrf_token' => $csrf),
            'csrf_token' => $csrf,
        ));
        self::assertIsString($confirmRes['redirect']);
        self::assertStringContainsString('saftImport.php?step=result&rid=', $confirmRes['redirect']);
        self::assertFalse(is_file($storedTempFile), 'Temp SAF-T file must be deleted after import.');

        parse_str((string) parse_url($confirmRes['redirect'], PHP_URL_QUERY), $resultQuery);
        $rid = (string) ($resultQuery['rid'] ?? '');
        self::assertNotSame('', $rid);

        // 4. GET result -> shows success summary and direct links to created kladder and bogfor/simuler; transaktioner remains empty.
        $resultRes = $this->runPage(array(
            'method' => 'GET',
            'get' => array('step' => 'result', 'rid' => $rid),
        ));
        self::assertNull($resultRes['redirect']);
        self::assertStringContainsString('SAF-T import gennemf', $resultRes['html']);
        self::assertStringContainsString('kassekladde.php?kladde_id=', $resultRes['html']);
        self::assertStringNotContainsString('aktiver_regnaar=', $resultRes['html']);
        self::assertStringContainsString('bogfor.php?kladde_id=', $resultRes['html']);
        self::assertStringContainsString('&amp;funktion=bogfor', $resultRes['html']);
        self::assertStringContainsString('&amp;funktion=simuler', $resultRes['html']);
        self::assertStringNotContainsString('step=open_bogfor', $resultRes['html']);

        $klAfter = CharacterizationEnv::one(self::$tenant, 'SELECT COUNT(*) AS c FROM kladdeliste');
        $kkAfter = CharacterizationEnv::one(self::$tenant, 'SELECT COUNT(*) AS c FROM kassekladde');
        $trAfter = CharacterizationEnv::one(self::$tenant, 'SELECT COUNT(*) AS c FROM transaktioner');
        self::assertSame(4, (int) $klAfter['c']);
        self::assertSame(15, (int) $kkAfter['c']);
        self::assertSame(0, (int) $trAfter['c']);

        // SAFT-01 (result side): mutating result DB owner to another company refuses GET ?step=result.
        $crossResult = $this->runPage(array(
            'method' => 'GET',
            'get' => array('step' => 'result', 'rid' => $rid),
            'mutate_result_db' => array('rid' => $rid, 'db' => 'other_company_db'),
        ));
        self::assertStringNotContainsString('SAF-T import gennemf', $crossResult['html']);
        self::assertStringContainsString('saft-err', $crossResult['html']);
    }

    /**
     * SAFT-01: Token created in company A cannot be previewed, confirmed, or cancelled after switching to company B.
     */
    public function testRefusesCrossCompanyTokenReplayAndCancel(): void
    {
        CharacterizationEnv::rows(self::$tenant, 'DELETE FROM kassekladde');
        CharacterizationEnv::rows(self::$tenant, 'DELETE FROM kladdeliste');

        $fixturePath = saft_test_write_balanced_v21_copy(__DIR__ . '/fixtures/saft/saft_v2_1.xml');
        $this->tempFiles[] = $fixturePath;
        $csrf = bin2hex(random_bytes(16));

        $uploadRes = $this->runPage(array(
            'method' => 'POST',
            'post' => array('action' => 'upload', 'csrf_token' => $csrf),
            'csrf_token' => $csrf,
            'upload_file' => $fixturePath,
        ));
        parse_str((string) parse_url((string) $uploadRes['redirect'], PHP_URL_QUERY), $q);
        $token = (string) ($q['token'] ?? '');
        self::assertNotSame('', $token);
        $storedFile = (string) $uploadRes['tokens'][$token]['file'];
        $this->tempFiles[] = $storedFile;
        self::assertSame(CharacterizationEnv::testDb(), (string) $uploadRes['tokens'][$token]['db']);

        // Simulate active company mismatch: mark token as owned by company A while active DB is testDb (company B).
        $previewMismatch = $this->runPage(array(
            'method' => 'GET',
            'get' => array('step' => 'preview', 'token' => $token),
            'mutate_token_db' => array('token' => $token, 'db' => 'company_a_other_db'),
        ));
        self::assertStringNotContainsString('SAF-T DK v2.1', $previewMismatch['html']);
        self::assertStringContainsString('saft-err', $previewMismatch['html']);
        self::assertFileExists($storedFile, 'Cross-company preview refusal must not delete company A temp file.');

        // Cross-company confirm must refuse before writing anything.
        $confirmMismatch = $this->runPage(array(
            'method' => 'POST',
            'post' => array('action' => 'confirm', 'token' => $token, 'csrf_token' => $csrf),
            'csrf_token' => $csrf,
        ));
        self::assertSame('saftImport.php', $confirmMismatch['redirect']);
        $klCount = CharacterizationEnv::one(self::$tenant, 'SELECT COUNT(*) AS c FROM kladdeliste');
        self::assertSame(0, (int) $klCount['c']);
        self::assertFileExists($storedFile, 'Cross-company confirm refusal must not delete company A temp file.');

        // Cross-company cancel must also leave company A's file intact.
        $this->runPage(array(
            'method' => 'POST',
            'post' => array('action' => 'cancel', 'token' => $token, 'csrf_token' => $csrf),
            'csrf_token' => $csrf,
        ));
        self::assertFileExists($storedFile);

        // Restore ownership to testDb and cancel cleanly.
        $this->runPage(array(
            'method' => 'POST',
            'post' => array('action' => 'cancel', 'token' => $token, 'csrf_token' => $csrf),
            'csrf_token' => $csrf,
            'mutate_token_db' => array('token' => $token, 'db' => CharacterizationEnv::testDb()),
        ));
        self::assertFileDoesNotExist($storedFile);
    }

    /**
     * B3: When the active session fiscal year differs from the matched SAF-T year, preview blocks import
     * without a confirm button; switching the active year between preview and confirm causes confirm to refuse.
     */
    public function testMismatchedActiveFiscalYearBlockedOnPreviewAndRefusedIfSwitchedBeforeConfirm(): void
    {
        CharacterizationEnv::rows(self::$tenant, 'DELETE FROM kassekladde');
        CharacterizationEnv::rows(self::$tenant, 'DELETE FROM kladdeliste');
        CharacterizationEnv::rows(self::$tenant, "DELETE FROM settings WHERE var_grp = 'saftImport'");

        // Verify fiscal-year switching helpers and params have been removed from finans/saftImport.php.
        $saftSrc = file_get_contents(__DIR__ . '/../../../finans/saftImport.php');
        self::assertIsString($saftSrc);
        self::assertStringNotContainsString('saft_import_switch_fiscal_year', $saftSrc);
        self::assertStringNotContainsString('target_regnaar', $saftSrc);
        self::assertStringNotContainsString('aktiver_regnaar', $saftSrc);
        self::assertStringNotContainsString('fy_mismatch_notice', $saftSrc);

        // Ensure a second open fiscal year (2027) exists.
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

        $master = CharacterizationEnv::connect(CharacterizationEnv::masterDb());
        try {
            $fixturePath = saft_test_write_balanced_v21_copy(__DIR__ . '/fixtures/saft/saft_v2_1.xml');
            $this->tempFiles[] = $fixturePath;
            $csrf = bin2hex(random_bytes(16));

            // Part A: Active year is 2027, upload 2026 file -> preview blocks with exact message and hides confirm button.
            CharacterizationEnv::rows(
                $master,
                'UPDATE online SET regnskabsaar = $1 WHERE session_id = $2',
                array($fy2027, CharacterizationEnv::sessionId())
            );
            CharacterizationEnv::rows(self::$tenant, 'UPDATE brugere SET regnskabsaar = $1', array($fy2027));

            $uploadRes = $this->runPage(array(
                'method' => 'POST',
                'post' => array('action' => 'upload', 'csrf_token' => $csrf),
                'csrf_token' => $csrf,
                'upload_file' => $fixturePath,
            ));
            parse_str((string) parse_url((string) $uploadRes['redirect'], PHP_URL_QUERY), $q);
            $tokenMismatch = (string) ($q['token'] ?? '');
            $mismatchFile = (string) ($uploadRes['tokens'][$tokenMismatch]['file'] ?? '');
            if ($mismatchFile !== '') {
                $this->tempFiles[] = $mismatchFile;
            }

            $previewMismatch = $this->runPage(array(
                'method' => 'GET',
                'get' => array('step' => 'preview', 'token' => $tokenMismatch),
            ));
            $decodedPreviewMismatch = html_entity_decode((string) $previewMismatch['html'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            self::assertStringContainsString('Blokerende konflikter', $decodedPreviewMismatch);
            self::assertStringContainsString(
                'Filen hører til regnskabsår ' . self::$fy2026 . ' (2026). Skift til dette regnskabsår først, og upload filen igen.',
                $decodedPreviewMismatch
            );
            self::assertStringNotContainsString('name="action" value="confirm"', $previewMismatch['html']);

            // Clean up mismatch token via cancel.
            $this->runPage(array(
                'method' => 'POST',
                'post' => array('action' => 'cancel', 'token' => $tokenMismatch, 'csrf_token' => $csrf),
                'csrf_token' => $csrf,
            ));

            // Part B: Preview succeeds in active year 2026, then active year changes to 2027 before confirm -> refused.
            CharacterizationEnv::rows(
                $master,
                'UPDATE online SET regnskabsaar = $1 WHERE session_id = $2',
                array(self::$fy2026, CharacterizationEnv::sessionId())
            );
            CharacterizationEnv::rows(self::$tenant, 'UPDATE brugere SET regnskabsaar = $1', array(self::$fy2026));

            $upload2 = $this->runPage(array(
                'method' => 'POST',
                'post' => array('action' => 'upload', 'csrf_token' => $csrf),
                'csrf_token' => $csrf,
                'upload_file' => $fixturePath,
            ));
            parse_str((string) parse_url((string) $upload2['redirect'], PHP_URL_QUERY), $q2);
            $token2 = (string) ($q2['token'] ?? '');
            $file2 = (string) ($upload2['tokens'][$token2]['file'] ?? '');
            if ($file2 !== '') {
                $this->tempFiles[] = $file2;
            }

            $previewOk = $this->runPage(array(
                'method' => 'GET',
                'get' => array('step' => 'preview', 'token' => $token2),
            ));
            self::assertStringContainsString('name="action" value="confirm"', $previewOk['html']);
            self::assertStringNotContainsString('Blokerende konflikter', $previewOk['html']);

            // Switch active session fiscal year to 2027 AFTER preview, BEFORE confirm.
            CharacterizationEnv::rows(
                $master,
                'UPDATE online SET regnskabsaar = $1 WHERE session_id = $2',
                array($fy2027, CharacterizationEnv::sessionId())
            );
            CharacterizationEnv::rows(self::$tenant, 'UPDATE brugere SET regnskabsaar = $1', array($fy2027));

            $confirmAfterSwitch = $this->runPage(array(
                'method' => 'POST',
                'post' => array('action' => 'confirm', 'token' => $token2, 'csrf_token' => $csrf),
                'csrf_token' => $csrf,
            ));
            self::assertIsString($confirmAfterSwitch['redirect']);
            self::assertStringNotContainsString('step=result', $confirmAfterSwitch['redirect']);

            $klCount = CharacterizationEnv::one(self::$tenant, 'SELECT COUNT(*) AS c FROM kladdeliste');
            self::assertSame(0, (int) $klCount['c'], 'No kladder may be written when active year changed before confirm.');

            // Follow redirect to observe the refusal message.
            parse_str((string) parse_url($confirmAfterSwitch['redirect'], PHP_URL_QUERY), $errQuery);
            $afterErrPage = $this->runPage(array(
                'method' => 'GET',
                'get' => $errQuery,
            ));
            $decodedAfterErr = html_entity_decode((string) $afterErrPage['html'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            self::assertStringContainsString(
                'Filen hører til regnskabsår ' . self::$fy2026 . ' (2026).',
                $decodedAfterErr
            );
        } finally {
            CharacterizationEnv::rows(
                $master,
                'UPDATE online SET regnskabsaar = $1 WHERE session_id = $2',
                array(self::$fy2026, CharacterizationEnv::sessionId())
            );
            CharacterizationEnv::rows(self::$tenant, 'UPDATE brugere SET regnskabsaar = $1', array(self::$fy2026));
            pg_close($master);
        }
    }

    /**
     * SAFT-20: finans/saftImport.php must match finans/importer.php's permission gate (no legacy $modulnr = 2).
     */
    public function testPermissionGateRejectsMissingJournalRightsEvenInLogMode(): void
    {
        $saftSrc = file_get_contents(__DIR__ . '/../../../finans/saftImport.php');
        self::assertIsString($saftSrc);
        self::assertStringContainsString("\$permission_key = 'finans.kassekladde';", $saftSrc);
        self::assertDoesNotMatchRegularExpression('/^\s*\$modulnr\s*=/m', $saftSrc);

        $userRow = CharacterizationEnv::one(self::$tenant, "SELECT id, rettigheder FROM brugere WHERE brugernavn = 'chartest' LIMIT 1");
        if ($userRow === null) {
            $userRow = CharacterizationEnv::one(self::$tenant, 'SELECT id, rettigheder FROM brugere ORDER BY id LIMIT 1');
        }
        self::assertNotNull($userRow);
        $origRights = (string) $userRow['rettigheder'];
        $userId = (int) $userRow['id'];
        $modifiedRights = $origRights;
        if (strlen($modifiedRights) < 3) {
            $modifiedRights = str_pad($modifiedRights, 20, '1');
        }
        $modifiedRights[2] = '0';
        $master = CharacterizationEnv::connect(CharacterizationEnv::masterDb());
        $sessionId = CharacterizationEnv::sessionId();
        $session = CharacterizationEnv::one($master, 'SELECT rettigheder FROM online WHERE session_id = $1', [$sessionId]);
        self::assertNotNull($session);
        $updateSession = 'UPDATE online SET rettigheder = $1 WHERE session_id = $2';

        try {
            CharacterizationEnv::rows($master, $updateSession, [$modifiedRights, $sessionId]);
            CharacterizationEnv::rows(
                self::$tenant,
                'UPDATE brugere SET rettigheder = $1 WHERE id = $2',
                array($modifiedRights, $userId)
            );
            foreach (['GET', 'POST'] as $method) {
                $denied = CharacterizationEnv::runChild(__DIR__ . '/support/run_saft_import_page.php', [CharacterizationEnv::sessionId(), json_encode(['method' => $method])]);
                self::assertStringContainsString('403', $denied['stdout']);
                self::assertStringNotContainsString('name="action" value="upload"', $denied['stdout']);
            }
        } finally {
            CharacterizationEnv::rows(
                self::$tenant,
                'UPDATE brugere SET rettigheder = $1 WHERE id = $2',
                array($origRights, $userId)
            );
            CharacterizationEnv::rows($master, $updateSession, [$session['rettigheder'], $sessionId]);
            pg_close($master);
        }
    }

    /**
     * SAFT-21: Expired upload tokens are refused and unlinked on preview, and index/logud.php removes pending uploads on logout.
     */
    public function testExpiredTokenAndLogoutCleanUpPendingUploads(): void
    {
        $fixturePath = saft_test_write_balanced_v21_copy(__DIR__ . '/fixtures/saft/saft_v2_1.xml');
        $this->tempFiles[] = $fixturePath;
        $csrf = bin2hex(random_bytes(16));

        // 1. Upload and backdate token created_at past 3600s TTL -> preview refuses and deletes temp file.
        $uploadRes = $this->runPage(array(
            'method' => 'POST',
            'post' => array('action' => 'upload', 'csrf_token' => $csrf),
            'csrf_token' => $csrf,
            'upload_file' => $fixturePath,
        ));
        parse_str((string) parse_url((string) $uploadRes['redirect'], PHP_URL_QUERY), $q);
        $token = (string) ($q['token'] ?? '');
        $expiredFile = (string) $uploadRes['tokens'][$token]['file'];
        $this->tempFiles[] = $expiredFile;
        self::assertFileExists($expiredFile);

        $expiredPreview = $this->runPage(array(
            'method' => 'GET',
            'get' => array('step' => 'preview', 'token' => $token),
            'mutate_token_created_at' => array('token' => $token, 'created_at' => time() - 4000),
        ));
        self::assertStringContainsString('saft-err', $expiredPreview['html']);
        self::assertFileDoesNotExist($expiredFile, 'Expired SAF-T upload file must be deleted.');

        // 2. Upload under a throwaway session, then run index/logud.php -> pending upload file is deleted on logout.
        $logoutSid = 'saftlogud' . bin2hex(random_bytes(6));
        $master = CharacterizationEnv::connect(CharacterizationEnv::masterDb());
        try {
            $origOnline = CharacterizationEnv::one(
                $master,
                'SELECT brugernavn, db, regnskabsaar, rettigheder, language_id FROM online WHERE session_id = $1',
                array(CharacterizationEnv::sessionId())
            );
            self::assertNotNull($origOnline);
            CharacterizationEnv::rows(
                $master,
                'INSERT INTO online (session_id, brugernavn, db, dbuser, rettigheder, regnskabsaar, logtime, revisor, language_id)
                 VALUES ($1, $2, $3, $4, $5, $6, $7, false, $8)',
                array(
                    $logoutSid,
                    (string) $origOnline['brugernavn'],
                    (string) $origOnline['db'],
                    CharacterizationEnv::pgUser(),
                    (string) $origOnline['rettigheder'],
                    (int) $origOnline['regnskabsaar'],
                    (string) time(),
                    (int) ($origOnline['language_id'] ?? 0),
                )
            );

            $logoutUpload = $this->runPageWithSession($logoutSid, array(
                'method' => 'POST',
                'post' => array('action' => 'upload', 'csrf_token' => $csrf),
                'csrf_token' => $csrf,
                'upload_file' => $fixturePath,
            ));
            parse_str((string) parse_url((string) $logoutUpload['redirect'], PHP_URL_QUERY), $lq);
            $logoutToken = (string) ($lq['token'] ?? '');
            $logoutFile = (string) $logoutUpload['tokens'][$logoutToken]['file'];
            $this->tempFiles[] = $logoutFile;
            self::assertFileExists($logoutFile);

            $logudRes = CharacterizationEnv::runChild(
                __DIR__ . '/support/run_saft_import_page.php',
                array($logoutSid, json_encode(array('run_logud' => true), JSON_UNESCAPED_SLASHES))
            );
            self::assertSame(0, $logudRes['exit'], "logud runner failed:\n{$logudRes['stdout']}\n{$logudRes['stderr']}");
            self::assertFileDoesNotExist($logoutFile, 'index/logud.php must delete pending SAF-T upload files.');
        } finally {
            CharacterizationEnv::rows($master, 'DELETE FROM online WHERE session_id = $1', array($logoutSid));
            pg_close($master);
        }
    }

    /**
     * B6: Page uploads land in the private 0700/0600 directory outside the install root and temp/,
     * and the pending file is deleted on cancel and after confirm (both failure and success).
     */
    public function testPendingUploadsStoredPrivatelyOutsideInstallRootAndDeletedOnCancelAndConfirm(): void
    {
        CharacterizationEnv::rows(self::$tenant, 'DELETE FROM kassekladde');
        CharacterizationEnv::rows(self::$tenant, 'DELETE FROM kladdeliste');
        CharacterizationEnv::rows(self::$tenant, 'DELETE FROM transaktioner');
        CharacterizationEnv::rows(self::$tenant, "DELETE FROM settings WHERE var_grp = 'saftImport'");

        $installRoot = realpath(__DIR__ . '/../../..');
        self::assertIsString($installRoot);
        $fixturePath = saft_test_write_balanced_v21_copy(__DIR__ . '/fixtures/saft/saft_v2_1.xml');
        $this->tempFiles[] = $fixturePath;
        $csrf = bin2hex(random_bytes(16));

        // 1. Upload -> check path is outside install root & temp/ with 0700 dir / 0600 file, then cancel -> file gone.
        $uploadCancel = $this->runPage(array(
            'method' => 'POST',
            'post' => array('action' => 'upload', 'csrf_token' => $csrf),
            'csrf_token' => $csrf,
            'upload_file' => $fixturePath,
        ));
        parse_str((string) parse_url((string) $uploadCancel['redirect'], PHP_URL_QUERY), $qCancel);
        $tokCancel = (string) ($qCancel['token'] ?? '');
        self::assertNotSame('', $tokCancel);
        $fileCancel = (string) ($uploadCancel['tokens'][$tokCancel]['file'] ?? '');
        self::assertNotSame('', $fileCancel);
        $this->tempFiles[] = $fileCancel;
        self::assertFileExists($fileCancel);

        $fileCancelReal = realpath($fileCancel);
        self::assertIsString($fileCancelReal);
        self::assertFalse(
            str_starts_with($fileCancelReal, rtrim($installRoot, '/') . '/'),
            'Uploaded pending file must not be inside install root: ' . $fileCancelReal
        );
        self::assertStringNotContainsString(rtrim($installRoot, '/') . '/temp', $fileCancelReal);
        clearstatcache(true, $fileCancelReal);
        clearstatcache(true, dirname($fileCancelReal));
        self::assertSame(0700, fileperms(dirname($fileCancelReal)) & 0777);
        self::assertSame(0600, fileperms($fileCancelReal) & 0777);

        $this->runPage(array(
            'method' => 'POST',
            'post' => array('action' => 'cancel', 'token' => $tokCancel, 'csrf_token' => $csrf),
            'csrf_token' => $csrf,
        ));
        self::assertFileDoesNotExist($fileCancel, 'Pending upload must be deleted on cancel.');

        // 2. Upload -> force confirm failure (existing posting in transaktioner) -> file gone after failed confirm.
        $uploadFail = $this->runPage(array(
            'method' => 'POST',
            'post' => array('action' => 'upload', 'csrf_token' => $csrf),
            'csrf_token' => $csrf,
            'upload_file' => $fixturePath,
        ));
        parse_str((string) parse_url((string) $uploadFail['redirect'], PHP_URL_QUERY), $qFail);
        $tokFail = (string) ($qFail['token'] ?? '');
        $fileFail = (string) ($uploadFail['tokens'][$tokFail]['file'] ?? '');
        self::assertNotSame('', $fileFail);
        $this->tempFiles[] = $fileFail;
        self::assertFileExists($fileFail);

        CharacterizationEnv::rows(
            self::$tenant,
            "INSERT INTO transaktioner (kontonr, bilag, transdate, logdate, logtime, beskrivelse, debet, kredit, kladde_id, afd, ansat, projekt, valuta, valutakurs, ordre_id, moms)
             VALUES (1010, 1, '2026-01-05', '2026-01-05', '12:00', 'Blocker', 100, 0, 0, 0, '0', '', 0, 100, 0, 0)"
        );
        try {
            $confirmFail = $this->runPage(array(
                'method' => 'POST',
                'post' => array('action' => 'confirm', 'token' => $tokFail, 'csrf_token' => $csrf),
                'csrf_token' => $csrf,
            ));
            self::assertIsString($confirmFail['redirect']);
            self::assertStringNotContainsString('step=result', $confirmFail['redirect']);
            self::assertFileDoesNotExist($fileFail, 'Pending upload must be deleted after a failed confirm.');

            parse_str((string) parse_url($confirmFail['redirect'], PHP_URL_QUERY), $errQuery);
            $errPage = $this->runPage(array('method' => 'GET', 'get' => $errQuery));
            self::assertStringContainsString('saft-err', $errPage['html']);
        } finally {
            CharacterizationEnv::rows(self::$tenant, 'DELETE FROM transaktioner');
        }

        // 3. Upload -> confirm succeeds -> file gone after successful confirm.
        $uploadOk = $this->runPage(array(
            'method' => 'POST',
            'post' => array('action' => 'upload', 'csrf_token' => $csrf),
            'csrf_token' => $csrf,
            'upload_file' => $fixturePath,
        ));
        parse_str((string) parse_url((string) $uploadOk['redirect'], PHP_URL_QUERY), $qOk);
        $tokOk = (string) ($qOk['token'] ?? '');
        $fileOk = (string) ($uploadOk['tokens'][$tokOk]['file'] ?? '');
        self::assertNotSame('', $fileOk);
        $this->tempFiles[] = $fileOk;
        self::assertFileExists($fileOk);

        $confirmOk = $this->runPage(array(
            'method' => 'POST',
            'post' => array('action' => 'confirm', 'token' => $tokOk, 'csrf_token' => $csrf),
            'csrf_token' => $csrf,
        ));
        self::assertIsString($confirmOk['redirect']);
        self::assertStringContainsString('step=result', $confirmOk['redirect']);
        self::assertFileDoesNotExist($fileOk, 'Pending upload must be deleted after a successful confirm.');
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function runPage(array $payload): array
    {
        return $this->runPageWithSession(CharacterizationEnv::sessionId(), $payload);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function runPageWithSession(string $sessionId, array $payload): array
    {
        $res = CharacterizationEnv::runChild(
            __DIR__ . '/support/run_saft_import_page.php',
            array($sessionId, json_encode($payload, JSON_UNESCAPED_SLASHES))
        );
        self::assertSame(
            0,
            $res['exit'],
            "Page runner failed:\nSTDOUT:\n{$res['stdout']}\nSTDERR:\n{$res['stderr']}"
        );
        $decoded = json_decode(trim($res['stdout']), true);
        self::assertIsArray($decoded, "Invalid JSON from page runner:\n{$res['stdout']}\n{$res['stderr']}");
        return $decoded;
    }
}
