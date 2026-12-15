<?php
// Copyright (c) 2026 Danosoft ApS
// 20261212 CDX/AST Reconcile SAF-T Financial XML GL balances from real postings against Saldi's regnskab report.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';
require_once __DIR__ . '/../../../includes/saft/financial/Xml.php';

final class SaftFinancialReconcileTest extends CharacterizationTestCase
{
    private const BANK = 6480;
    private const RETAINED = 6940;
    private const SALES = 1010;
    private const PURCHASES_GOODS = 1610;
    private const PURCHASES_SERVICES = 1660;
    private const OFFICE_EXPENSE = 2720;
    private const DEBTOR_CONTROL = 6190;
    private const CREDITOR_CONTROL = 7440;
    private const OUTPUT_VAT = 7680;
    private const INPUT_VAT = 7740;

    /** @var array{box1:string,box2:string,box3:string,box4:string} */
    private static array $year = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        CharacterizationEnv::resyncSequences(self::$tenant);
        self::$year = self::one(
            "SELECT box1, box2, box3, box4 FROM grupper WHERE art = 'RA' AND kodenr = $1",
            [self::$regnaar]
        );

        self::configureTenantForSaft();
        self::seedOpeningBalances();
        self::postRealJournalEntriesInMonthOne();
        self::postRealSalesAndPurchaseInvoicesInMonthTwo();
        self::postRealJournalSettlementsInMonthThree();
    }

    public static function tearDownAfterClass(): void
    {
        $tempDir = (isset(self::$tenant) && self::$tenant)
            ? dirname(__DIR__, 3) . '/temp/' . CharacterizationEnv::testDb()
            : null;
        parent::tearDownAfterClass();
        if ($tempDir !== null && is_dir($tempDir)) {
            foreach (scandir($tempDir) ?: [] as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }
                $path = $tempDir . '/' . $entry;
                if (is_file($path)) {
                    unlink($path);
                }
            }
            @rmdir($tempDir);
        }
    }

    public function test_full_year_saft_xml_reconciles_to_saldobalance_report(): void
    {
        $start = self::monthStart(1);
        $end = self::monthEnd(12);

        $report = self::saldobalanceReport(1, 12);
        $xml = $this->generateSaftXml($start, $end);

        $this->assertXmlReconcilesToReport($xml, $report);

        $xpath = self::xpath($xml);
        self::assertSame('1', $xpath->evaluate('string(//s:SalesInvoices/s:NumberOfEntries)'));
        self::assertSame('20001', $xpath->evaluate('string(//s:SalesInvoices/s:Invoice/s:InvoiceNo)'));
        self::assertSame('1', $xpath->evaluate('string(//s:PurchaseInvoices/s:NumberOfEntries)'));
        self::assertSame('70001', $xpath->evaluate('string(//s:PurchaseInvoices/s:Invoice/s:InvoiceNo)'));
        self::assertSame(2, $xpath->query('//s:Payment[s:PaymentMethod="Bank"]/s:TransactionID')->length);
        self::assertSame('91001', $xpath->evaluate('string(//s:Payment/s:Line[s:DebitCreditIndicator="Debit"]/s:CustomerID)'));
        self::assertSame('81001', $xpath->evaluate('string(//s:Payment/s:Line[s:DebitCreditIndicator="Credit"]/s:SupplierID)'));
        self::assertSame('2000.00', $xpath->evaluate('string(//s:Payments/s:TotalDebit)'));
        self::assertSame('1000.00', $xpath->evaluate('string(//s:Payments/s:TotalCredit)'));

        $accounts = self::xmlAccountBalances($xml);
        // Opening balances from kontoplan.primo remain intact on status accounts.
        self::assertSame(2500000, $accounts[(string) self::BANK]['opening']);
        self::assertSame(-2500000, $accounts[(string) self::RETAINED]['opening']);
        // Customer receivable (6190) and supplier payable (7440) opened at 0, moved in M2, settled in M3.
        self::assertSame(0, $accounts[(string) self::DEBTOR_CONTROL]['closing']);
        self::assertSame(0, $accounts[(string) self::CREDITOR_CONTROL]['closing']);
        // Sales (1010): -2000.00 (M1 cash journal) + -1600.00 (M2 sales invoice) = -3600.00.
        self::assertSame(-360000, $accounts[(string) self::SALES]['closing']);
        // Purchases: 1000.00 on 1610 (M1 journal) and 800.00 on 1660 (M2 purchase invoice).
        self::assertSame(100000, $accounts[(string) self::PURCHASES_GOODS]['closing']);
        self::assertSame(80000, $accounts[(string) self::PURCHASES_SERVICES]['closing']);
        // VAT: output VAT 7680 = -500.00 (M1) - 400.00 (M2) = -900.00; input VAT 7740 = 250.00 (M1) + 200.00 (M2) = 450.00.
        self::assertSame(-90000, $accounts[(string) self::OUTPUT_VAT]['closing']);
        self::assertSame(45000, $accounts[(string) self::INPUT_VAT]['closing']);
    }

    public function test_sub_period_saft_xml_reconciles_opening_and_closing_to_saldobalance_report(): void
    {
        $start = self::monthStart(2);
        $end = self::monthEnd(3);

        $report = self::saldobalanceReport(2, 3);
        $xml = $this->generateSaftXml($start, $end);

        $this->assertXmlReconcilesToReport($xml, $report);

        $accounts = self::xmlAccountBalances($xml);
        // Month 1 real journal postings roll into Month 2 opening balances on both status and operating accounts.
        // Bank: 25000.00 primo - 1250.00 expense + 2500.00 cash sale - 375.50 office expense = 25874.50.
        self::assertSame(2587450, $accounts[(string) self::BANK]['opening']);
        // Bank closing after M3 settlements (+2000.00 customer, -1000.00 supplier) = 26874.50.
        self::assertSame(2687450, $accounts[(string) self::BANK]['closing']);
        self::assertSame(-200000, $accounts[(string) self::SALES]['opening']);
        self::assertSame(-360000, $accounts[(string) self::SALES]['closing']);
        self::assertSame(100000, $accounts[(string) self::PURCHASES_GOODS]['opening']);
        self::assertSame(100000, $accounts[(string) self::PURCHASES_GOODS]['closing']);
        self::assertSame(0, $accounts[(string) self::PURCHASES_SERVICES]['opening']);
        self::assertSame(80000, $accounts[(string) self::PURCHASES_SERVICES]['closing']);
        self::assertSame(37550, $accounts[(string) self::OFFICE_EXPENSE]['opening']);
        self::assertSame(37550, $accounts[(string) self::OFFICE_EXPENSE]['closing']);
        self::assertSame(-50000, $accounts[(string) self::OUTPUT_VAT]['opening']);
        self::assertSame(-90000, $accounts[(string) self::OUTPUT_VAT]['closing']);
        self::assertSame(25000, $accounts[(string) self::INPUT_VAT]['opening']);
        self::assertSame(45000, $accounts[(string) self::INPUT_VAT]['closing']);
    }

    private static function configureTenantForSaft(): void
    {
        self::rows(
            "UPDATE adresser
             SET firmanavn = $1, addr1 = $2, postnr = $3, bynavn = $4, land = $5,
                 cvrnr = $6, bank_reg = $7, bank_konto = $8
             WHERE art = 'S'",
            ['Reconcile Test ApS', 'Testvej 1', '2100', 'København Ø', 'DK', '12345678', '1234', '1234567890']
        );
        self::rows(
            "UPDATE kontoplan SET map_to = kontonr WHERE regnskabsaar = $1 AND kontotype IN ('D', 'S')",
            [self::$regnaar]
        );
        self::rows(
            "UPDATE grupper SET box5 = CASE WHEN kodenr = 1 THEN 'ydelser' ELSE 'varer' END
             WHERE art = 'VG' AND fiscal_year = $1",
            [self::$regnaar]
        );
    }

    private static function seedOpeningBalances(): void
    {
        self::rows(
            'UPDATE kontoplan SET primo = $3 WHERE regnskabsaar = $1 AND kontonr = $2',
            [self::$regnaar, self::BANK, 25000]
        );
        self::rows(
            'UPDATE kontoplan SET primo = $3 WHERE regnskabsaar = $1 AND kontonr = $2',
            [self::$regnaar, self::RETAINED, -25000]
        );
    }

    private static function postRealJournalEntriesInMonthOne(): void
    {
        $date = self::dateInMonth(1, 15);
        $kladdeId = self::createJournalDraft($date, 'M1 real journal postings');
        $lines = [
            [1, $date, 'Varekøb med indgående moms', 'F', self::PURCHASES_GOODS, 'F', self::BANK, 1250.00, '', ''],
            [2, $date, 'Kontantsalg med salgsmoms', 'F', self::BANK, 'F', self::SALES, 2500.00, '', ''],
            [3, $date, 'Momsfri kontorudgift', 'F', self::OFFICE_EXPENSE, 'F', self::BANK, 375.50, 'on', ''],
        ];
        foreach ($lines as [$bilag, $transdate, $beskrivelse, $dType, $debet, $kType, $kredit, $amount, $momsfri, $faktura]) {
            self::rows(
                "INSERT INTO kassekladde
                 (bilag, transdate, beskrivelse, d_type, debet, k_type, kredit, amount, kladde_id, momsfri, faktura, afd, ansat, projekt, valuta, ordre_id)
                 VALUES ($1, $2, $3, $4, $5, $6, $7, $8, $9, $10, $11, 0, '0', '', 0, 0)",
                [$bilag, $transdate, $beskrivelse, $dType, $debet, $kType, $kredit, $amount, $kladdeId, $momsfri, $faktura]
            );
        }
        self::postJournalDraft($kladdeId);
    }

    private static function postRealSalesAndPurchaseInvoicesInMonthTwo(): void
    {
        $customer = self::one(
            "INSERT INTO adresser (kontonr, firmanavn, addr1, postnr, bynavn, land, art, gruppe, betalingsbet, betalingsdage)
             VALUES ('91001', 'Reconcile Kunde ApS', 'Kundevej 10', '8000', 'Aarhus C', 'DK', 'D', 1, 'Netto', 14)
             RETURNING id"
        );
        $supplier = self::one(
            "INSERT INTO adresser (kontonr, firmanavn, addr1, postnr, bynavn, land, art, gruppe, betalingsbet, betalingsdage)
             VALUES ('81001', 'Reconcile Leverandør ApS', 'Leverandørvej 5', '5000', 'Odense C', 'DK', 'K', 1, 'Netto', 14)
             RETURNING id"
        );
        $item = self::one("SELECT id, varenr, beskrivelse FROM varer ORDER BY id LIMIT 1");
        self::assertIsArray($item, 'Installed tenant must seed at least one product in varer');

        // Real sales invoice (DO) posted through includes/salesInvoicePosting.php.
        $salesDate = self::dateInMonth(2, 10);
        $salesOrder = self::one(
            "INSERT INTO ordrer
             (art, konto_id, kontonr, firmanavn, addr1, postnr, bynavn, land, betalingsbet, betalingsdage,
              valuta, valutakurs, ordredate, levdate, fakturadate, ordrenr, fakturanr, sum, moms, momssats, status, projekt)
             VALUES ('DO', $1, '91001', 'Reconcile Kunde ApS', 'Kundevej 10', '8000', 'Aarhus C', 'DK', 'Netto', 14,
                     'DKK', 100, $2, $2, $2, 20001, '20001', 1600.00, 400.00, 25, 3, '')
             RETURNING id",
            [$customer['id'], $salesDate]
        );
        self::rows(
            "INSERT INTO ordrelinjer
             (ordre_id, vare_id, varenr, beskrivelse, posnr, antal, pris, rabat, momssats, momsfri, procent, projekt, bogf_konto, vat_account, leveret)
             VALUES ($1, $2, $3, $4, 1, 2, 800.00, 0, 25, '', 100, '', $5, $6, 2)",
            [$salesOrder['id'], $item['id'], $item['varenr'], 'Konsulentydelse', self::SALES, self::OUTPUT_VAT]
        );
        $salesRes = self::runChild(
            'run_invoice_posting_adapter.php',
            [(int) $salesOrder['id'], CharacterizationEnv::testDb(), self::$regnaar]
        );
        $salesLines = array_values(array_filter(explode("\n", trim($salesRes['stdout']))));
        $salesJson = $salesLines !== [] ? json_decode(end($salesLines), true) : null;
        self::assertIsArray($salesJson, 'Sales posting output: ' . $salesRes['stdout'] . $salesRes['stderr']);
        self::assertSame('OK', $salesJson['result']);
        $salesHeader = self::one('SELECT status FROM ordrer WHERE id = $1', [$salesOrder['id']]);
        self::assertSame('4', (string) $salesHeader['status']);

        // Real purchase invoice (KO) posted through includes/purchaseInvoicePosting.php.
        $purchaseDate = self::dateInMonth(2, 18);
        $purchaseOrder = self::one(
            "INSERT INTO ordrer
             (art, konto_id, kontonr, firmanavn, addr1, postnr, bynavn, land, ref,
              ordredate, levdate, fakturadate, ordrenr, fakturanr, modtagelse, sum, moms, momssats, valuta, valutakurs, status, projekt)
             VALUES ('KO', $1, '81001', 'Reconcile Leverandør ApS', 'Leverandørvej 5', '5000', 'Odense C', 'DK', '',
                     $2, $2, $2, 70001, '70001', 1, 800.00, 200.00, 25, 'DKK', 100, 3, '0')
             RETURNING id",
            [$supplier['id'], $purchaseDate]
        );
        self::rows(
            "INSERT INTO ordrelinjer
             (ordre_id, vare_id, varenr, beskrivelse, posnr, antal, pris, rabat, momssats, momsfri, procent, bogf_konto, projekt)
             VALUES ($1, $2, $3, $4, 1, 1, 800.00, 0, 25, '', 100, $5, '0')",
            [$purchaseOrder['id'], $item['id'], $item['varenr'], 'Indkøbt ydelse', self::PURCHASES_SERVICES]
        );
        $purchaseRes = CharacterizationEnv::runChild(
            __DIR__ . '/../kreditor/support/run_purchase_posting.php',
            [(int) $purchaseOrder['id'], CharacterizationEnv::testDb(), self::$regnaar]
        );
        self::assertSame(0, $purchaseRes['exit'], 'Purchase posting failed: ' . $purchaseRes['stdout'] . $purchaseRes['stderr']);
        $purchaseHeader = self::one('SELECT status FROM ordrer WHERE id = $1', [$purchaseOrder['id']]);
        self::assertSame('4', (string) $purchaseHeader['status']);
    }

    private static function postRealJournalSettlementsInMonthThree(): void
    {
        $date = self::dateInMonth(3, 5);
        $kladdeId = self::createJournalDraft($date, 'M3 real subledger settlements');
        $lines = [
            [4, $date, 'Indbetaling fra kunde 91001', 'F', self::BANK, 'D', 91001, 2000.00, 'on', '20001'],
            [5, $date, 'Betaling til leverandør 81001', 'K', 81001, 'F', self::BANK, 1000.00, 'on', '70001'],
        ];
        foreach ($lines as [$bilag, $transdate, $beskrivelse, $dType, $debet, $kType, $kredit, $amount, $momsfri, $faktura]) {
            self::rows(
                "INSERT INTO kassekladde
                 (bilag, transdate, beskrivelse, d_type, debet, k_type, kredit, amount, kladde_id, momsfri, faktura, afd, ansat, projekt, valuta, ordre_id)
                 VALUES ($1, $2, $3, $4, $5, $6, $7, $8, $9, $10, $11, 0, '0', '', 0, 0)",
                [$bilag, $transdate, $beskrivelse, $dType, $debet, $kType, $kredit, $amount, $kladdeId, $momsfri, $faktura]
            );
        }
        self::postJournalDraft($kladdeId);
    }

    private static function createJournalDraft(string $date, string $note): int
    {
        $kladdeId = CharacterizationEnv::nextId(self::$tenant, 'kladdeliste');
        self::rows(
            "INSERT INTO kladdeliste (id, kladdedate, bogfort, kladdenote, oprettet_af)
             VALUES ($1, $2, '', $3, 'reconcile')",
            [$kladdeId, $date, $note]
        );
        return $kladdeId;
    }

    private static function postJournalDraft(int $kladdeId): void
    {
        $res = self::runChild('run_bogfor_page.php', ['bogfor', $kladdeId, CharacterizationEnv::sessionId()]);
        self::assertSame(0, $res['exit'], "bogfor failed:\n" . $res['stdout'] . $res['stderr']);
        $header = self::one('SELECT bogfort FROM kladdeliste WHERE id = $1', [$kladdeId]);
        self::assertSame('V', $header['bogfort'] ?? null, "Journal draft $kladdeId was not posted:\n" . $res['stdout']);
    }

    private function generateSaftXml(string $start, string $end): DOMDocument
    {
        $outputFile = tempnam(sys_get_temp_dir(), 'saft-reconcile-xml-');
        self::assertIsString($outputFile);
        try {
            $meta = $this->runChildJson('saft_reconcile_export.php', [
                CharacterizationEnv::testDb(),
                self::$regnaar,
                $start,
                $end,
                $outputFile,
            ]);
            self::assertGreaterThan(0, $meta['bytes']);
            self::assertSame(PGSQL_TRANSACTION_IDLE, $meta['transaction']);
            self::assertTrue($meta['tempCleaned']);

            $document = new DOMDocument('1.0', 'UTF-8');
            self::assertTrue($document->load($outputFile, LIBXML_NONET), 'Generated SAF-T XML must parse');
            return $document;
        } finally {
            if (is_file($outputFile)) {
                unlink($outputFile);
            }
        }
    }

    /**
     * Run Saldi's independent trial balance report (finans/rapport.php -> regnskab()) and parse regnskab.csv.
     *
     * @return array<string,array{period:int,closing:int,opening:int}> Account number => integer øre sums.
     */
    private static function saldobalanceReport(int $fromMonth, int $toMonth): array
    {
        [$startYear, $startMonth] = self::fiscalMonth($fromMonth);
        [$endYear, $endMonth] = self::fiscalMonth($toMonth);
        $csvPath = dirname(__DIR__, 3) . '/temp/' . CharacterizationEnv::testDb() . '/regnskab.csv';
        if (!is_dir(dirname($csvPath))) {
            mkdir(dirname($csvPath), 0770, true);
        }
        if (is_file($csvPath)) {
            unlink($csvPath);
        }

        $form = [
            'regnaar' => (string) self::$regnaar,
            'rapportart' => 'regnskab',
            'maaned_fra' => $startYear . '|' . $startMonth,
            'dato_fra' => '1',
            'maaned_til' => $endYear . '|' . $endMonth,
            'dato_til' => '31',
            'submit' => ' OK ',
        ];
        $res = self::runChild(
            'run_finans_rapport_page.php',
            [CharacterizationEnv::sessionId(), '', http_build_query($form)]
        );
        self::assertStringContainsString(
            '<!--Function regnskab slut-->',
            $res['stdout'],
            "Saldi regnskab report did not complete:\n" . substr($res['stdout'], 0, 2000)
        );
        self::assertFileExists($csvPath, 'Saldi regnskab report must write regnskab.csv');

        $glAccounts = [];
        foreach (self::rows("SELECT kontonr FROM kontoplan WHERE regnskabsaar = $1 AND kontotype IN ('D', 'S')", [self::$regnaar]) as $row) {
            $glAccounts[(string) $row['kontonr']] = true;
        }

        $balances = [];
        $handle = fopen($csvPath, 'rb');
        self::assertIsResource($handle);
        try {
            while (($row = fgetcsv($handle, 0, ';', '"', '\\')) !== false) {
                $accountId = trim((string) ($row[0] ?? ''));
                if ($accountId === '' || !isset($glAccounts[$accountId])) {
                    continue;
                }
                $period = self::dkMoneyToCents((string) ($row[2] ?? '0,00'));
                $closing = self::dkMoneyToCents((string) ($row[3] ?? '0,00'));
                $balances[$accountId] = [
                    'period' => $period,
                    'closing' => $closing,
                    'opening' => $closing - $period,
                ];
            }
        } finally {
            fclose($handle);
        }
        return $balances;
    }

    /**
     * @param array<string,array{period:int,closing:int,opening:int}> $report
     */
    private function assertXmlReconcilesToReport(DOMDocument $xml, array $report): void
    {
        $xmlAccounts = self::xmlAccountBalances($xml);
        self::assertNotEmpty($report, 'Saldi regnskab report must contain active accounts');
        self::assertNotEmpty($xmlAccounts, 'SAF-T XML must contain GeneralLedgerAccounts');

        foreach ($report as $accountId => $expected) {
            self::assertArrayHasKey($accountId, $xmlAccounts, "Account $accountId from Saldi report missing in SAF-T XML");
            $actual = $xmlAccounts[$accountId];
            self::assertSame(
                $expected['opening'],
                $actual['opening'],
                "Opening balance mismatch on account $accountId (SAF-T XML vs Saldi regnskab)"
            );
            self::assertSame(
                $expected['period'],
                $actual['closing'] - $actual['opening'],
                "Period movement mismatch on account $accountId (SAF-T XML vs Saldi regnskab)"
            );
            self::assertSame(
                $expected['closing'],
                $actual['closing'],
                "Closing balance mismatch on account $accountId (SAF-T XML vs Saldi regnskab)"
            );
        }

        foreach ($xmlAccounts as $accountId => $actual) {
            if (isset($report[$accountId])) {
                continue;
            }
            self::assertSame(0, $actual['opening'], "Unlisted account $accountId has non-zero SAF-T opening balance");
            self::assertSame(0, $actual['closing'], "Unlisted account $accountId has non-zero SAF-T closing balance");
        }

        // Verify GeneralLedgerEntries lines also reconcile per account and in total to the report.
        $xpath = self::xpath($xml);
        $lineMovements = [];
        $sumDebit = 0;
        $sumCredit = 0;
        foreach ($xpath->query('//s:GeneralLedgerEntries/s:Journal/s:Transaction/s:Line') as $line) {
            $accountId = $xpath->evaluate('string(s:AccountID)', $line);
            $debitStr = $xpath->evaluate('string(s:DebitAmount/s:Amount)', $line);
            $creditStr = $xpath->evaluate('string(s:CreditAmount/s:Amount)', $line);
            $debit = $debitStr !== '' ? self::xmlMoneyToCents($debitStr) : 0;
            $credit = $creditStr !== '' ? self::xmlMoneyToCents($creditStr) : 0;
            $sumDebit += $debit;
            $sumCredit += $credit;
            $lineMovements[$accountId] = ($lineMovements[$accountId] ?? 0) + ($debit - $credit);
        }
        self::assertSame($sumDebit, $sumCredit, 'SAF-T XML ledger lines must balance');
        self::assertGreaterThan(0, $sumDebit, 'SAF-T XML must contain real posted ledger movements');
        self::assertSame(
            $sumDebit,
            self::xmlMoneyToCents($xpath->evaluate('string(//s:GeneralLedgerEntries/s:TotalDebit)'))
        );
        self::assertSame(
            $sumCredit,
            self::xmlMoneyToCents($xpath->evaluate('string(//s:GeneralLedgerEntries/s:TotalCredit)'))
        );
        $lineCount = $xpath->query('//s:GeneralLedgerEntries/s:Journal/s:Transaction/s:Line')->length;
        self::assertSame(
            (string) $lineCount,
            $xpath->evaluate('string(//s:GeneralLedgerEntries/s:NumberOfEntries)')
        );

        foreach ($xmlAccounts as $accountId => $actual) {
            $expectedPeriod = $report[$accountId]['period'] ?? 0;
            $actualLineNet = $lineMovements[$accountId] ?? 0;
            self::assertSame(
                $expectedPeriod,
                $actualLineNet,
                "SAF-T XML ledger line sum mismatch on account $accountId vs Saldi regnskab"
            );
        }
    }

    /**
     * @return array<string,array{opening:int,closing:int}>
     */
    private static function xmlAccountBalances(DOMDocument $xml): array
    {
        $xpath = self::xpath($xml);
        $accounts = [];
        foreach ($xpath->query('//s:MasterFiles/s:GeneralLedgerAccounts/s:Account') as $node) {
            $id = $xpath->evaluate('string(s:AccountID)', $node);
            $openDebit = $xpath->evaluate('string(s:OpeningDebitBalance)', $node);
            $openCredit = $xpath->evaluate('string(s:OpeningCreditBalance)', $node);
            $closeDebit = $xpath->evaluate('string(s:ClosingDebitBalance)', $node);
            $closeCredit = $xpath->evaluate('string(s:ClosingCreditBalance)', $node);

            $opening = $openDebit !== '' ? self::xmlMoneyToCents($openDebit) : -self::xmlMoneyToCents($openCredit);
            $closing = $closeDebit !== '' ? self::xmlMoneyToCents($closeDebit) : -self::xmlMoneyToCents($closeCredit);
            $accounts[$id] = ['opening' => $opening, 'closing' => $closing];
        }
        return $accounts;
    }

    private static function xpath(DOMDocument $xml): DOMXPath
    {
        $xpath = new DOMXPath($xml);
        $xpath->registerNamespace('s', SaftFinancialXml::NS);
        return $xpath;
    }

    private static function xmlMoneyToCents(string $value): int
    {
        $value = trim($value);
        self::assertMatchesRegularExpression('/^-?[0-9]+\.[0-9]{2}$/', $value, "Unexpected SAF-T money value: '$value'");
        $negative = str_starts_with($value, '-');
        [$whole, $frac] = explode('.', ltrim($value, '-'), 2);
        $cents = ((int) $whole * 100) + (int) $frac;
        return $negative ? -$cents : $cents;
    }

    private static function dkMoneyToCents(string $value): int
    {
        $normalized = str_replace(['.', ' ', ','], ['', '', '.'], trim($value));
        return self::xmlMoneyToCents($normalized);
    }

    /** @return array{int,int} [year, month] for fiscal month index 1..12 */
    private static function fiscalMonth(int $offset): array
    {
        $month = (int) self::$year['box1'] + $offset - 1;
        $year = (int) self::$year['box2'] + intdiv($month - 1, 12);
        return [$year, (($month - 1) % 12) + 1];
    }

    private static function dateInMonth(int $offset, int $day): string
    {
        [$year, $month] = self::fiscalMonth($offset);
        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    private static function monthStart(int $offset): string
    {
        return self::dateInMonth($offset, 1);
    }

    private static function monthEnd(int $offset): string
    {
        return (new DateTimeImmutable(self::monthStart($offset)))->format('Y-m-t');
    }
}
