<?php
// --- tests/characterization/finans/SaftImportReaderTest.test.php --- ver 5.1.1 --- 2026-12-12 ---
// Copyright (c) 2026 Danosoft ApS
// SPDX-License-Identifier: GPL-2.0-or-later
// 20261128 CL/LH Add PHPUnit tests for Danish SAF-T 1.0/2.0/2.1 XSD validation and streaming reader.
// 20261129 CL/LH Add single-transaction 100k-line streaming memory test measuring both PHP peak usage and OS peak RSS.
// 20261212 CDX/AST Files over the 50,000-line cap are refused as a whole (no skipped transactions).

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../includes/saftImport/SaftReader.php';

final class SaftImportReaderTest extends TestCase
{
    private const FIXTURE_DIR = __DIR__ . '/fixtures/saft';

    /** @var list<string> */
    private array $tempFiles = array();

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
     * Test 1a: ERST SAF-T v1.0 header example validates and yields exact metadata and zero master/GL counts.
     */
    public function testParsesErstVersion10ExampleWithExactCounts(): void
    {
        $reader = new SaftReader();
        $path = self::FIXTURE_DIR . '/saft_v1_0_header.xml';

        $validation = $reader->validate($path);
        self::assertTrue($validation['valid'], json_encode($validation['errors']));
        self::assertSame('1.0', $validation['version']);
        self::assertSame(SaftReader::SAFT_NAMESPACE, $validation['namespace']);
        self::assertSame(array(), $validation['errors']);

        $summary = $reader->summarize($path);
        self::assertSame('1.0', $summary['version']);
        self::assertSame(array(
            'accounts' => 0,
            'customers' => 0,
            'suppliers' => 0,
            'tax_codes' => 0,
            'journals' => 0,
            'transactions' => 0,
            'lines' => 0,
        ), $summary['counts']);

        self::assertIsArray($summary['header']);
        self::assertSame('DKK', $summary['header']['default_currency_code']);
        self::assertSame('2026-01-01', $summary['header']['selection_criteria']['selection_start_date']);
        self::assertSame('2026-12-31', $summary['header']['selection_criteria']['selection_end_date']);
        self::assertSame('10150817', $summary['header']['company']['cvr']);
        self::assertSame('10150817', $summary['header']['company']['registration_number']);
        self::assertSame('Erhversstyrelsen', $summary['header']['company']['name']);
    }

    /**
     * Test 1b: ERST SAF-T v2.0 example validates and yields exact object counts and parsed details.
     */
    public function testParsesErstVersion20ExampleWithExactCounts(): void
    {
        $reader = new SaftReader();
        $path = self::FIXTURE_DIR . '/saft_v2_0.xml';

        $validation = $reader->validate($path);
        self::assertTrue($validation['valid'], json_encode($validation['errors']));
        self::assertSame('2.0', $validation['version']);

        $customers = array();
        $suppliers = array();
        $taxCodes = array();
        $journals = array();
        $transactions = array();

        $summary = $reader->stream($path, array(
            'onCustomer' => static function (array $c) use (&$customers): void {
                $customers[] = $c;
            },
            'onSupplier' => static function (array $s) use (&$suppliers): void {
                $suppliers[] = $s;
            },
            'onTaxCode' => static function (array $t) use (&$taxCodes): void {
                $taxCodes[] = $t;
            },
            'onJournal' => static function (array $j) use (&$journals): void {
                $journals[] = $j;
            },
            'onTransaction' => static function (array $tx) use (&$transactions): void {
                $transactions[] = $tx;
            },
        ));

        self::assertSame('2.0', $summary['version']);
        self::assertSame(array(
            'accounts' => 485,
            'customers' => 1,
            'suppliers' => 1,
            'tax_codes' => 1,
            'journals' => 2,
            'transactions' => 2,
            'lines' => 6,
        ), $summary['counts']);

        self::assertSame('DK-12345', $customers[0]['customer_id']);
        self::assertSame('19552101', $customers[0]['cvr']);
        self::assertSame('39914158', $customers[0]['se_nr']);
        self::assertSame('Skattestyrelsen', $customers[0]['name']);
        self::assertSame('4990', $customers[0]['addresses'][0]['postal_code']);
        self::assertSame('Jens Jensen', $customers[0]['contacts'][0]['contact_name']);
        self::assertSame('digitalbogfoering@erst.dk', $customers[0]['contacts'][0]['email']);
        self::assertSame('DK19551101', $customers[0]['tax_registrations'][0]['tax_registration_number']);

        self::assertSame('DK-12345', $suppliers[0]['supplier_id']);
        self::assertNull($suppliers[0]['cvr']);
        self::assertSame('ABCDEFG19552101', $suppliers[0]['registration_number']);
        self::assertSame('39914158', $suppliers[0]['se_nr']);

        self::assertSame('VAT', $taxCodes[0]['tax_type']);
        self::assertSame('Salg25', $taxCodes[0]['tax_code']);
        self::assertSame('S1', $taxCodes[0]['standard_tax_code']);
        self::assertSame('25', $taxCodes[0]['tax_percentage']);

        self::assertSame(array('01', '1'), array_column($journals, 'journal_id'));
        self::assertCount(3, $transactions[0]['lines']);
        self::assertCount(3, $transactions[1]['lines']);
        self::assertSame(array('8462'), $transactions[0]['system_ids']);
    }

    /**
     * Test 1c: ERST SAF-T v2.1 example validates and yields exact object counts including multi-SystemID transactions.
     */
    public function testParsesErstVersion21ExampleWithExactCounts(): void
    {
        $reader = new SaftReader();
        $path = self::FIXTURE_DIR . '/saft_v2_1.xml';

        $validation = $reader->validate($path);
        self::assertTrue($validation['valid'], json_encode($validation['errors']));
        self::assertSame('2.1', $validation['version']);

        $journals = array();
        $transactions = array();
        $firstAccount = null;

        $summary = $reader->stream($path, array(
            'onAccount' => static function (array $acc) use (&$firstAccount): void {
                if ($firstAccount === null) {
                    $firstAccount = $acc;
                }
            },
            'onJournal' => static function (array $j) use (&$journals): void {
                $journals[] = $j;
            },
            'onTransaction' => static function (array $tx) use (&$transactions): void {
                $transactions[] = $tx;
            },
        ));

        self::assertSame('2.1', $summary['version']);
        self::assertSame(array(
            'accounts' => 485,
            'customers' => 1,
            'suppliers' => 1,
            'tax_codes' => 1,
            'journals' => 3,
            'transactions' => 3,
            'lines' => 13,
        ), $summary['counts']);

        self::assertIsArray($firstAccount);
        self::assertSame('1010', $firstAccount['account_id']);
        self::assertSame('1010', $firstAccount['standard_account_id']);
        self::assertSame('Salg af varer og ydelser', $firstAccount['account_description']);
        self::assertSame('0', $firstAccount['opening_debit_balance']);

        self::assertSame(array('01', '2', '03'), array_column($journals, 'journal_id'));
        self::assertSame(array(3, 3, 7), array_map(static fn (array $tx): int => count($tx['lines']), $transactions));
        self::assertSame(array('8462', '8463'), $transactions[0]['system_ids']);
        self::assertSame('03', $transactions[2]['journal_id']);
        self::assertSame('Restaurant Østerbro', $transactions[2]['journal_description']);
        self::assertSame('13', (string) $summary['general_ledger_meta']['number_of_entries']);
        self::assertSame('61100', $summary['general_ledger_meta']['total_debit']);
        self::assertSame('61100', $summary['general_ledger_meta']['total_credit']);
    }

    /**
     * Test 1d: Version 1.0 schema differences (CompanyStructure order, SENR, period-only SelectionCriteria, no whitespace).
     */
    public function testParsesMinifiedVersion10FullDocumentWithSchemaSpecificFields(): void
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<AuditFile xmlns="urn:StandardAuditFile-Taxation-Financial:DK">'
            . '<Header>'
            . '<AuditFileVersion>1.0</AuditFileVersion>'
            . '<AuditFileCountry>DK</AuditFileCountry>'
            . '<AuditFileDateCreated>2025-01-15</AuditFileDateCreated>'
            . '<SoftwareCompanyName>Saldi Test</SoftwareCompanyName>'
            . '<SoftwareID>Saldi</SoftwareID>'
            . '<SoftwareVersion>5.1.1</SoftwareVersion>'
            . '<Company>'
            . '<RegistrationNumber>10150817</RegistrationNumber>'
            . '<Name>Test ApS</Name>'
            . '<Address><StreetName>Hovedgade</StreetName><Number>1</Number><City>Aarhus</City><PostalCode>8000</PostalCode><Country>DK</Country></Address>'
            . '<Contact><ContactPerson><FirstName>Mads</FirstName><LastName>Holm</LastName></ContactPerson><Telephone>12345678</Telephone></Contact>'
            . '<TaxRegistration><TaxRegistrationNumber>DK10150817</TaxRegistrationNumber></TaxRegistration>'
            . '<BankAccount><IBANNumber>DK5000400440116243</IBANNumber></BankAccount>'
            . '</Company>'
            . '<DefaultCurrencyCode>DKK</DefaultCurrencyCode>'
            . '<SelectionCriteria><PeriodStart>1</PeriodStart><PeriodStartYear>2025</PeriodStartYear><PeriodEnd>12</PeriodEnd><PeriodEndYear>2025</PeriodEndYear></SelectionCriteria>'
            . '<TaxAccountingBasis>Regnskabsdata</TaxAccountingBasis>'
            . '<TaxEntity>DFV</TaxEntity>'
            . '</Header>'
            . '<MasterFiles>'
            . '<GeneralLedgerAccounts>'
            . '<Account><AccountID>1000</AccountID><AccountDescription>Omsætning</AccountDescription><StandardAccountID>1010</StandardAccountID><AccountType>Sale</AccountType><OpeningCreditBalance>0.00</OpeningCreditBalance><ClosingCreditBalance>100.00</ClosingCreditBalance></Account>'
            . '<Account><AccountID>5800</AccountID><AccountDescription>Bank</AccountDescription><StandardAccountID>6810</StandardAccountID><AccountType>Asset</AccountType><OpeningDebitBalance>0.00</OpeningDebitBalance><ClosingDebitBalance>100.00</ClosingDebitBalance></Account>'
            . '</GeneralLedgerAccounts>'
            . '<Customers><Customer>'
            . '<RegistrationNumber>12345678</RegistrationNumber>'
            . '<EntityType>Company</EntityType>'
            . '<SENR>87654321</SENR>'
            . '<Name>Kunde A/S</Name>'
            . '<Address><StreetName>Industrivej</StreetName><Number>2</Number><City>Odense</City><PostalCode>5000</PostalCode><Country>DK</Country></Address>'
            . '<CustomerID>C100</CustomerID>'
            . '<OpeningDebitBalance>0.00</OpeningDebitBalance>'
            . '<ClosingDebitBalance>0.00</ClosingDebitBalance>'
            . '</Customer></Customers>'
            . '<TaxTable><TaxTableEntry><TaxType>VAT</TaxType><Description>Moms</Description><TaxCodeDetails>'
            . '<TaxCode>S25</TaxCode><EffectiveDate>2020-01-01</EffectiveDate><Description>Salgsmoms</Description><TaxPercentage>25</TaxPercentage><Country>DK</Country>'
            . '</TaxCodeDetails></TaxTableEntry></TaxTable>'
            . '</MasterFiles>'
            . '<GeneralLedgerEntries>'
            . '<NumberOfEntries>2</NumberOfEntries><TotalDebit>100.00</TotalDebit><TotalCredit>100.00</TotalCredit>'
            . '<Journal><JournalID>J1</JournalID><Description>Finans</Description><Type>GL</Type>'
            . '<Transaction><TransactionID>T1</TransactionID><Period>1</Period><PeriodYear>2025</PeriodYear><TransactionDate>2025-01-10</TransactionDate><Description>Salg</Description><SystemEntryDate>2025-01-10</SystemEntryDate><GLPostingDate>2025-01-10</GLPostingDate>'
            . '<Line><RecordID>1</RecordID><AccountID>5800</AccountID><Description>Indbetaling</Description><DebitAmount><Amount>100.00</Amount></DebitAmount></Line>'
            . '<Line><RecordID>2</RecordID><AccountID>1000</AccountID><Description>Salg</Description><CreditAmount><Amount>100.00</Amount></CreditAmount></Line>'
            . '</Transaction></Journal>'
            . '</GeneralLedgerEntries>'
            . '</AuditFile>';

        $path = $this->writeTempXml($xml);
        $reader = new SaftReader();

        $validation = $reader->validate($path);
        self::assertTrue($validation['valid'], json_encode($validation['errors']));
        self::assertSame('1.0', $validation['version']);

        $customers = array();
        $taxCodes = array();
        $summary = $reader->stream($path, array(
            'onCustomer' => static function (array $c) use (&$customers): void {
                $customers[] = $c;
            },
            'onTaxCode' => static function (array $t) use (&$taxCodes): void {
                $taxCodes[] = $t;
            },
        ));

        self::assertSame(array(
            'accounts' => 2,
            'customers' => 1,
            'suppliers' => 0,
            'tax_codes' => 1,
            'journals' => 1,
            'transactions' => 1,
            'lines' => 2,
        ), $summary['counts']);

        self::assertNull($summary['header']['selection_criteria']['selection_start_date']);
        self::assertSame('1', $summary['header']['selection_criteria']['period_start']);
        self::assertSame('2025', $summary['header']['selection_criteria']['period_start_year']);

        self::assertSame('C100', $customers[0]['customer_id']);
        self::assertSame('12345678', $customers[0]['cvr']);
        self::assertSame('87654321', $customers[0]['se_nr']);
        self::assertNull($taxCodes[0]['standard_tax_code']);
    }

    /**
     * Test 2a: Mutated XSD-invalid file (missing required element and bad date) is refused with line-numbered errors.
     */
    public function testRefusesXsdInvalidFileWithFirstErrorsAndLineNumbers(): void
    {
        $source = file_get_contents(self::FIXTURE_DIR . '/saft_v2_1.xml');
        self::assertIsString($source);

        // Mutation 1: corrupt a date field (AuditFileDateCreated).
        $mutated = preg_replace(
            '/<AuditFileDateCreated>[^<]+<\/AuditFileDateCreated>/',
            '<AuditFileDateCreated>2027-99-99</AuditFileDateCreated>',
            $source,
            1
        );
        self::assertIsString($mutated);

        // Mutation 2: remove a required element (DefaultCurrencyCode).
        $mutated = preg_replace(
            '/<DefaultCurrencyCode>[^<]+<\/DefaultCurrencyCode>/',
            '',
            $mutated,
            1
        );
        self::assertIsString($mutated);

        $path = $this->writeTempXml($mutated);
        $reader = new SaftReader();

        $validation = $reader->validate($path);
        self::assertFalse($validation['valid']);
        self::assertSame('2.1', $validation['version']);
        self::assertGreaterThanOrEqual(2, count($validation['errors']));
        self::assertLessThanOrEqual(SaftReader::DEFAULT_MAX_ERRORS, count($validation['errors']));
        self::assertGreaterThan(0, $validation['errors'][0]['line']);

        $joined = implode("\n", array_column($validation['errors'], 'message'));
        self::assertStringContainsString('AuditFileDateCreated', $joined);
        self::assertStringContainsString('DefaultCurrencyCode', $joined);

        try {
            $reader->summarize($path);
            self::fail('Expected SaftValidationException for XSD-invalid file.');
        } catch (SaftValidationException $e) {
            self::assertSame('2.1', $e->getVersion());
            self::assertGreaterThanOrEqual(2, count($e->getErrors()));
            self::assertStringContainsString('Line ', $e->getMessage());
        }
    }

    /**
     * Test 2b: Unknown version, wrong namespace, and DOCTYPE declarations are refused clearly.
     */
    public function testRefusesUnknownVersionWrongNamespaceAndDoctype(): void
    {
        $reader = new SaftReader();

        $wrongNsPath = $this->writeTempXml(
            '<?xml version="1.0" encoding="UTF-8"?><AuditFile xmlns="urn:example:other"><Header><AuditFileVersion>2.1</AuditFileVersion></Header></AuditFile>'
        );
        $resNs = $reader->validate($wrongNsPath);
        self::assertFalse($resNs['valid']);
        self::assertStringContainsString('namespace', strtolower($resNs['errors'][0]['message']));

        $unknownVerPath = $this->writeTempXml(
            '<?xml version="1.0" encoding="UTF-8"?><AuditFile xmlns="urn:StandardAuditFile-Taxation-Financial:DK"><Header><AuditFileVersion>9.9</AuditFileVersion></Header></AuditFile>'
        );
        $resVer = $reader->validate($unknownVerPath);
        self::assertFalse($resVer['valid']);
        self::assertSame('9.9', $resVer['version']);
        self::assertStringContainsString('9.9', $resVer['errors'][0]['message']);

        $doctypePath = $this->writeTempXml(
            '<?xml version="1.0" encoding="UTF-8"?><!DOCTYPE AuditFile [<!ENTITY test "x">]><AuditFile xmlns="urn:StandardAuditFile-Taxation-Financial:DK"><Header><AuditFileVersion>2.1</AuditFileVersion></Header></AuditFile>'
        );
        $resDoc = $reader->validate($doctypePath);
        self::assertFalse($resDoc['valid']);
        self::assertStringContainsString('DOCTYPE', $resDoc['errors'][0]['message']);
    }

    /**
     * Test 5: Generated 100k-line XSD-valid SAF-T 2.1 file validates and streams under 256 MB in a child process.
     */
    public function testValidatesAndStreams100kLineFileUnder256MbMemoryLimit(): void
    {
        $txCount = 50000;
        $expectedLines = $txCount * 2;
        $path = $this->generateLargeValidSaft21File($txCount);

        $runner = __DIR__ . '/support/run_saft_reader_stream.php';
        $cmd = array(
            PHP_BINARY,
            '-d',
            'memory_limit=256M',
            $runner,
            $path,
        );

        $process = proc_open(
            $cmd,
            array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
            $pipes
        );
        self::assertIsResource($process);
        fclose($pipes[0]);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        self::assertSame(0, $exitCode, "Child process failed.\nSTDOUT:\n{$stdout}\nSTDERR:\n{$stderr}");

        $result = json_decode(trim($stdout), true);
        self::assertIsArray($result, "Invalid JSON from child process: {$stdout}");
        self::assertTrue($result['valid']);
        self::assertSame('2.1', $result['version']);
        self::assertSame(2, $result['counts']['accounts']);
        self::assertSame(1, $result['counts']['journals']);
        self::assertSame($txCount, $result['counts']['transactions']);
        self::assertSame($expectedLines, $result['counts']['lines']);
        self::assertSame($txCount * 10000, $result['debit_cents']);
        self::assertSame($txCount * 10000, $result['credit_cents']);
        self::assertFalse($result['plan_can_import']);
        self::assertSame($expectedLines, $result['plan_line_count']);
        self::assertStringContainsString('over grænsen på 50000 for import her. Intet fra filen importeres', implode("\n", $result['plan_conflicts']));
        self::assertLessThan(256 * 1024 * 1024, $result['peak_memory_bytes']);
        self::assertGreaterThan(0, $result['os_peak_rss_bytes']);
        self::assertLessThan(256 * 1024 * 1024, $result['os_peak_rss_bytes']);
    }

    /**
     * SAFT-12: A single balanced 100,000-line transaction with 250-char descriptions and TaxInformation
     * must validate, stream, and dry-run plan inside a 256 MB PHP/OS RSS ceiling without DOM-expanding <Transaction>.
     */
    public function testValidatesAndStreamsSingle100kLineTransactionUnder256MbRss(): void
    {
        $pairCount = 50000;
        $expectedLines = $pairCount * 2;
        $path = $this->generateSingleHugeTransactionSaft21File($pairCount);

        $runner = __DIR__ . '/support/run_saft_reader_stream.php';
        $cmd = array(
            PHP_BINARY,
            '-d',
            'memory_limit=256M',
            $runner,
            $path,
        );

        $process = proc_open(
            $cmd,
            array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
            $pipes
        );
        self::assertIsResource($process);
        fclose($pipes[0]);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        self::assertSame(0, $exitCode, "Child process failed.\nSTDOUT:\n{$stdout}\nSTDERR:\n{$stderr}");

        $result = json_decode(trim($stdout), true);
        self::assertIsArray($result, "Invalid JSON from child process: {$stdout}");
        self::assertTrue($result['valid']);
        self::assertSame('2.1', $result['version']);
        self::assertSame(1, $result['counts']['transactions']);
        self::assertSame($expectedLines, $result['counts']['lines']);
        self::assertSame($pairCount * 10000, $result['debit_cents']);
        self::assertSame($pairCount * 10000, $result['credit_cents']);
        self::assertFalse($result['plan_can_import']);
        self::assertSame($expectedLines, $result['plan_line_count']);
        self::assertStringContainsString('over grænsen på 50000 for import her. Intet fra filen importeres', implode("\n", $result['plan_conflicts']));
        self::assertLessThan(256 * 1024 * 1024, $result['peak_memory_bytes']);
        self::assertGreaterThan(0, $result['os_peak_rss_bytes']);
        self::assertLessThan(256 * 1024 * 1024, $result['os_peak_rss_bytes']);
    }

    private function writeTempXml(string $xml): string
    {
        $path = sys_get_temp_dir() . '/saldi-saft-test-' . bin2hex(random_bytes(8)) . '.xml';
        $written = file_put_contents($path, $xml);
        self::assertNotFalse($written);
        $this->tempFiles[] = $path;
        return $path;
    }

    /**
     * Stream-generate a valid SAF-T 2.1 file with `$txCount` balanced 2-line transactions (`2 * $txCount` lines).
     */
    private function generateLargeValidSaft21File(int $txCount): string
    {
        $path = sys_get_temp_dir() . '/saldi-saft-100k-' . bin2hex(random_bytes(8)) . '.xml';
        $this->tempFiles[] = $path;

        $fp = fopen($path, 'wb');
        self::assertIsResource($fp);

        $lineCount = $txCount * 2;
        $totalAmount = sprintf('%.2f', $txCount * 100.00);

        fwrite($fp, '<?xml version="1.0" encoding="UTF-8"?>' . "\n");
        fwrite($fp, '<AuditFile xmlns="urn:StandardAuditFile-Taxation-Financial:DK">' . "\n");
        fwrite($fp, "<Header>\n");
        fwrite($fp, "  <AuditFileVersion>2.1</AuditFileVersion>\n");
        fwrite($fp, "  <AuditFileCountry>DK</AuditFileCountry>\n");
        fwrite($fp, "  <AuditFileDateCreated>2026-12-31</AuditFileDateCreated>\n");
        fwrite($fp, "  <SoftwareCompanyName>Saldi Test</SoftwareCompanyName>\n");
        fwrite($fp, "  <SoftwareID>Saldi</SoftwareID>\n");
        fwrite($fp, "  <SoftwareVersion>5.1.1</SoftwareVersion>\n");
        fwrite($fp, "  <Company>\n");
        fwrite($fp, "    <CVR>10150817</CVR>\n");
        fwrite($fp, "    <Name>Volume Test ApS</Name>\n");
        fwrite($fp, "    <Address><StreetName>Testvej</StreetName><Number>1</Number><City>København</City><PostalCode>1000</PostalCode><Country>DK</Country></Address>\n");
        fwrite($fp, "    <BankAccount><IBANNumber>DK5000400440116243</IBANNumber></BankAccount>\n");
        fwrite($fp, "  </Company>\n");
        fwrite($fp, "  <DefaultCurrencyCode>DKK</DefaultCurrencyCode>\n");
        fwrite($fp, "  <SelectionCriteria><SelectionStartDate>2026-01-01</SelectionStartDate><SelectionEndDate>2026-12-31</SelectionEndDate></SelectionCriteria>\n");
        fwrite($fp, "  <TaxAccountingBasis>Regnskabsdata</TaxAccountingBasis>\n");
        fwrite($fp, "  <TaxEntity>DFV</TaxEntity>\n");
        fwrite($fp, "</Header>\n");
        fwrite($fp, "<MasterFiles>\n");
        fwrite($fp, "  <GeneralLedgerAccounts>\n");
        fwrite($fp, "    <NameOfStandardAccount>Standardkontoplanen</NameOfStandardAccount>\n");
        fwrite($fp, "    <VersionOfStandardAccount>20260101</VersionOfStandardAccount>\n");
        fwrite($fp, "    <Account><AccountID>1010</AccountID><AccountDescription>Salg</AccountDescription><StandardAccountID>1010</StandardAccountID><AccountType>Sale</AccountType><OpeningCreditBalance>0.00</OpeningCreditBalance><ClosingCreditBalance>{$totalAmount}</ClosingCreditBalance></Account>\n");
        fwrite($fp, "    <Account><AccountID>6810</AccountID><AccountDescription>Bank</AccountDescription><StandardAccountID>6810</StandardAccountID><AccountType>Asset</AccountType><OpeningDebitBalance>0.00</OpeningDebitBalance><ClosingDebitBalance>{$totalAmount}</ClosingDebitBalance></Account>\n");
        fwrite($fp, "  </GeneralLedgerAccounts>\n");
        fwrite($fp, "  <TaxTable>\n");
        fwrite($fp, "    <TaxTableEntry>\n");
        fwrite($fp, "      <TaxType>VAT</TaxType>\n");
        fwrite($fp, "      <Description>VAT</Description>\n");
        fwrite($fp, "      <TaxCodeDetails>\n");
        fwrite($fp, "        <TaxCode>Salg25</TaxCode>\n");
        fwrite($fp, "        <StandardTaxCode>S1</StandardTaxCode>\n");
        fwrite($fp, "        <EffectiveDate>2020-01-01</EffectiveDate>\n");
        fwrite($fp, "        <Description>Salgsmoms</Description>\n");
        fwrite($fp, "        <TaxPercentage>25</TaxPercentage>\n");
        fwrite($fp, "        <Country>DK</Country>\n");
        fwrite($fp, "      </TaxCodeDetails>\n");
        fwrite($fp, "    </TaxTableEntry>\n");
        fwrite($fp, "  </TaxTable>\n");
        fwrite($fp, "</MasterFiles>\n");
        fwrite($fp, "<GeneralLedgerEntries>\n");
        fwrite($fp, "  <NumberOfEntries>{$lineCount}</NumberOfEntries>\n");
        fwrite($fp, "  <TotalDebit>{$totalAmount}</TotalDebit>\n");
        fwrite($fp, "  <TotalCredit>{$totalAmount}</TotalCredit>\n");
        fwrite($fp, "  <Journal>\n");
        fwrite($fp, "    <JournalID>J1</JournalID>\n");
        fwrite($fp, "    <Description>Hovedjournal</Description>\n");
        fwrite($fp, "    <Type>GL</Type>\n");

        $recId = 1;
        for ($i = 1; $i <= $txCount; $i++) {
            $r1 = $recId++;
            $r2 = $recId++;
            fwrite(
                $fp,
                "<Transaction>"
                . "<TransactionID>{$i}</TransactionID>"
                . "<Period>1</Period>"
                . "<PeriodYear>2026</PeriodYear>"
                . "<TransactionDate>2026-01-15</TransactionDate>"
                . "<Description>Postering {$i}</Description>"
                . "<SystemEntryDate>2026-01-15</SystemEntryDate>"
                . "<GLPostingDate>2026-01-15</GLPostingDate>"
                . "<SystemID>{$i}</SystemID>"
                . "<Line><RecordID>{$r1}</RecordID><AccountID>6810</AccountID><Description>Bank {$i}</Description><DebitAmount><Amount>100.00</Amount><CurrencyCode>DKK</CurrencyCode><CurrencyAmount>100.00</CurrencyAmount><ExchangeRate>1.0</ExchangeRate></DebitAmount></Line>"
                . "<Line><RecordID>{$r2}</RecordID><AccountID>1010</AccountID><Description>Salg {$i}</Description><CreditAmount><Amount>100.00</Amount><CurrencyCode>DKK</CurrencyCode><CurrencyAmount>100.00</CurrencyAmount><ExchangeRate>1.0</ExchangeRate></CreditAmount></Line>"
                . "</Transaction>\n"
            );
        }

        fwrite($fp, "  </Journal>\n");
        fwrite($fp, "</GeneralLedgerEntries>\n");
        fwrite($fp, "</AuditFile>\n");
        fclose($fp);

        return $path;
    }

    /**
     * Stream-generate a valid SAF-T 2.1 file containing ONE Transaction with `2 * $pairCount` lines,
     * each carrying a 250-character Description and TaxInformation.
     */
    private function generateSingleHugeTransactionSaft21File(int $pairCount): string
    {
        $path = sys_get_temp_dir() . '/saldi-saft-single-100k-' . bin2hex(random_bytes(8)) . '.xml';
        $this->tempFiles[] = $path;

        $fp = fopen($path, 'wb');
        self::assertIsResource($fp);

        $lineCount = $pairCount * 2;
        $totalAmount = sprintf('%.2f', $pairCount * 100.00);
        $longDesc = str_repeat('Beskrivelse med detaljer ', 10); // 250 bytes

        fwrite($fp, '<?xml version="1.0" encoding="UTF-8"?>' . "\n");
        fwrite($fp, '<AuditFile xmlns="urn:StandardAuditFile-Taxation-Financial:DK">' . "\n");
        fwrite($fp, "<Header>\n");
        fwrite($fp, "  <AuditFileVersion>2.1</AuditFileVersion>\n");
        fwrite($fp, "  <AuditFileCountry>DK</AuditFileCountry>\n");
        fwrite($fp, "  <AuditFileDateCreated>2026-12-31</AuditFileDateCreated>\n");
        fwrite($fp, "  <SoftwareCompanyName>Saldi Test</SoftwareCompanyName>\n");
        fwrite($fp, "  <SoftwareID>Saldi</SoftwareID>\n");
        fwrite($fp, "  <SoftwareVersion>5.1.1</SoftwareVersion>\n");
        fwrite($fp, "  <Company>\n");
        fwrite($fp, "    <CVR>10150817</CVR>\n");
        fwrite($fp, "    <Name>Single Tx Volume Test ApS</Name>\n");
        fwrite($fp, "    <Address><StreetName>Testvej</StreetName><Number>1</Number><City>København</City><PostalCode>1000</PostalCode><Country>DK</Country></Address>\n");
        fwrite($fp, "    <BankAccount><IBANNumber>DK5000400440116243</IBANNumber></BankAccount>\n");
        fwrite($fp, "  </Company>\n");
        fwrite($fp, "  <DefaultCurrencyCode>DKK</DefaultCurrencyCode>\n");
        fwrite($fp, "  <SelectionCriteria><SelectionStartDate>2026-01-01</SelectionStartDate><SelectionEndDate>2026-12-31</SelectionEndDate></SelectionCriteria>\n");
        fwrite($fp, "  <TaxAccountingBasis>Regnskabsdata</TaxAccountingBasis>\n");
        fwrite($fp, "  <TaxEntity>DFV</TaxEntity>\n");
        fwrite($fp, "</Header>\n");
        fwrite($fp, "<MasterFiles>\n");
        fwrite($fp, "  <GeneralLedgerAccounts>\n");
        fwrite($fp, "    <NameOfStandardAccount>Standardkontoplanen</NameOfStandardAccount>\n");
        fwrite($fp, "    <VersionOfStandardAccount>20260101</VersionOfStandardAccount>\n");
        fwrite($fp, "    <Account><AccountID>1010</AccountID><AccountDescription>Salg</AccountDescription><StandardAccountID>1010</StandardAccountID><AccountType>Sale</AccountType><OpeningCreditBalance>0.00</OpeningCreditBalance><ClosingCreditBalance>{$totalAmount}</ClosingCreditBalance></Account>\n");
        fwrite($fp, "    <Account><AccountID>6810</AccountID><AccountDescription>Bank</AccountDescription><StandardAccountID>6810</StandardAccountID><AccountType>Asset</AccountType><OpeningDebitBalance>0.00</OpeningDebitBalance><ClosingDebitBalance>{$totalAmount}</ClosingDebitBalance></Account>\n");
        fwrite($fp, "  </GeneralLedgerAccounts>\n");
        fwrite($fp, "  <TaxTable>\n");
        fwrite($fp, "    <TaxTableEntry>\n");
        fwrite($fp, "      <TaxType>VAT</TaxType>\n");
        fwrite($fp, "      <Description>VAT</Description>\n");
        fwrite($fp, "      <TaxCodeDetails>\n");
        fwrite($fp, "        <TaxCode>Salg25</TaxCode>\n");
        fwrite($fp, "        <StandardTaxCode>S1</StandardTaxCode>\n");
        fwrite($fp, "        <EffectiveDate>2020-01-01</EffectiveDate>\n");
        fwrite($fp, "        <Description>Salgsmoms</Description>\n");
        fwrite($fp, "        <TaxPercentage>25</TaxPercentage>\n");
        fwrite($fp, "        <Country>DK</Country>\n");
        fwrite($fp, "      </TaxCodeDetails>\n");
        fwrite($fp, "    </TaxTableEntry>\n");
        fwrite($fp, "  </TaxTable>\n");
        fwrite($fp, "</MasterFiles>\n");
        fwrite($fp, "<GeneralLedgerEntries>\n");
        fwrite($fp, "  <NumberOfEntries>{$lineCount}</NumberOfEntries>\n");
        fwrite($fp, "  <TotalDebit>{$totalAmount}</TotalDebit>\n");
        fwrite($fp, "  <TotalCredit>{$totalAmount}</TotalCredit>\n");
        fwrite($fp, "  <Journal>\n");
        fwrite($fp, "    <JournalID>J1</JournalID>\n");
        fwrite($fp, "    <Description>Aarsjournal</Description>\n");
        fwrite($fp, "    <Type>GL</Type>\n");
        fwrite($fp, "    <Transaction>\n");
        fwrite($fp, "      <TransactionID>BIG-1</TransactionID>\n");
        fwrite($fp, "      <Period>1</Period>\n");
        fwrite($fp, "      <PeriodYear>2026</PeriodYear>\n");
        fwrite($fp, "      <TransactionDate>2026-01-15</TransactionDate>\n");
        fwrite($fp, "      <Description>Samlepostering</Description>\n");
        fwrite($fp, "      <SystemEntryDate>2026-01-15</SystemEntryDate>\n");
        fwrite($fp, "      <GLPostingDate>2026-01-15</GLPostingDate>\n");
        fwrite($fp, "      <SystemID>BIG-1</SystemID>\n");

        $recId = 1;
        for ($i = 1; $i <= $pairCount; $i++) {
            $r1 = $recId++;
            $r2 = $recId++;
            fwrite(
                $fp,
                "<Line><RecordID>{$r1}</RecordID><AccountID>6810</AccountID><Description>{$longDesc}</Description>"
                . "<DebitAmount><Amount>100.00</Amount><CurrencyCode>DKK</CurrencyCode><CurrencyAmount>100.00</CurrencyAmount><ExchangeRate>1.0</ExchangeRate></DebitAmount>"
                . "<TaxInformation><TaxType>VAT</TaxType><TaxCode>Salg25</TaxCode><TaxPercentage>25</TaxPercentage><TaxAmount><Amount>20.00</Amount><CurrencyCode>DKK</CurrencyCode><CurrencyAmount>20.00</CurrencyAmount><ExchangeRate>1.0</ExchangeRate></TaxAmount></TaxInformation>"
                . "</Line>\n"
                . "<Line><RecordID>{$r2}</RecordID><AccountID>1010</AccountID><Description>{$longDesc}</Description>"
                . "<CreditAmount><Amount>100.00</Amount><CurrencyCode>DKK</CurrencyCode><CurrencyAmount>100.00</CurrencyAmount><ExchangeRate>1.0</ExchangeRate></CreditAmount>"
                . "<TaxInformation><TaxType>VAT</TaxType><TaxCode>Salg25</TaxCode><TaxPercentage>25</TaxPercentage><TaxAmount><Amount>20.00</Amount><CurrencyCode>DKK</CurrencyCode><CurrencyAmount>20.00</CurrencyAmount><ExchangeRate>1.0</ExchangeRate></TaxAmount></TaxInformation>"
                . "</Line>\n"
            );
        }

        fwrite($fp, "    </Transaction>\n");
        fwrite($fp, "  </Journal>\n");
        fwrite($fp, "</GeneralLedgerEntries>\n");
        fwrite($fp, "</AuditFile>\n");
        fclose($fp);

        return $path;
    }
}
