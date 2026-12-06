<?php
// Copyright (c) 2026 Danosoft ApS
// 20261206 CDX/ASR Validate financial exports against ERST 2.1 and accounting invariants.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/saft/financial/Data.php';
require_once __DIR__ . '/../../includes/saft/financial/Xml.php';
require_once __DIR__ . '/../../includes/saft/financial/Repository.php';

require_once __DIR__ . '/support/SaftFinancialFixture.php';
require_once __DIR__ . '/../../includes/saft/financial/Export.php';
require_once __DIR__ . '/../../includes/saft/financial/Form.php';

final class SaftFinancialTest extends TestCase
{
    /** @return array<string,mixed> */
    private function data(?array $rows = null, string $start = '2026-01-01', string $end = '2026-12-31'): array
    {
        return SaftFinancialData::prepare($rows ?? SaftFinancialFixture::rows(), ['year' => 7, 'start' => $start, 'end' => $end, 'standardVersion' => '20230131'], '5.1.1', 'test-user');
    }

    /** @return DOMXPath */
    private function xml(array $data): DOMXPath
    {
        $document = (new SaftFinancialXml())->build($data);
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('s', SaftFinancialXml::NS);
        return $xpath;
    }

    public function testFullExportValidatesAndPreservesLocalAccountsAndVat(): void
    {
        $xml = $this->xml($this->data());
        self::assertSame('2.1', $xml->evaluate('string(//s:AuditFileVersion)'));
        self::assertSame('Test & Søn <ApS>', $xml->evaluate('string(//s:Header/s:Company/s:Name)'));
        self::assertSame('1000', $xml->evaluate('string(//s:Account[1]/s:AccountID)'));
        self::assertSame('1010', $xml->evaluate('string(//s:Account[1]/s:StandardAccountID)'));
        self::assertSame('125.00', $xml->evaluate('string(//s:GeneralLedgerEntries/s:TotalDebit)'));
        self::assertSame('125.00', $xml->evaluate('string(//s:GeneralLedgerEntries/s:TotalCredit)'));
        self::assertSame('1', $xml->evaluate('string(//s:NumberOfEntries)'));
        self::assertSame(3, $xml->query('//s:Transaction/s:SystemID')->length);
        self::assertSame('25.00', $xml->evaluate('string(//s:Line/s:TaxInformation/s:TaxAmount/s:Amount)'));
        self::assertSame('100', $xml->evaluate('string(//s:Customer/s:CustomerID)'));
        self::assertSame('100', $xml->evaluate('string(//s:Supplier/s:SupplierID)'));
        self::assertSame('tester', $xml->evaluate('string(//s:SourceID)'));
    }

    public function testBalancesIncludePrimoAndOnlyEarlierPostedRows(): void
    {
        $rows = SaftFinancialFixture::rows();
        $rows['accounts'][0]['primo'] = '-10';
        $rows['accounts'][3]['primo'] = '10';
        $earlier = [];
        foreach ($rows['entries'] as $entry) {
            $earlier[] = array_replace($entry, ['id' => (string) ((int) $entry['id'] + 100), 'transdate' => '2026-01-31']);
        }
        $rows['entries'] = array_merge($earlier, $rows['entries']);
        $xml = $this->xml($this->data($rows, '2026-02-01', '2026-02-28'));
        self::assertSame('110.00', $xml->evaluate('string(//s:Account[s:AccountID="1000"]/s:OpeningCreditBalance)'));
        self::assertSame('210.00', $xml->evaluate('string(//s:Account[s:AccountID="1000"]/s:ClosingCreditBalance)'));
        self::assertSame(3, $xml->query('//s:Line')->length);
    }

    public function testEmptyPeriodProducesAValidEmptyJournal(): void
    {
        $rows = SaftFinancialFixture::rows();
        $rows['entries'] = [];
        $rows['openposts'] = [];
        $xml = $this->xml($this->data($rows));
        self::assertSame('0', $xml->evaluate('string(//s:NumberOfEntries)'));
        self::assertSame('0.00', $xml->evaluate('string(//s:TotalDebit)'));
        self::assertSame(1, $xml->query('//s:Journal')->length);
    }

    public function testRepeatedVoucherNumbersInDifferentJournalsStaySeparate(): void
    {
        $rows = SaftFinancialFixture::rows();
        foreach ($rows['entries'] as $entry) {
            $rows['entries'][] = array_replace($entry, ['id' => (string) ((int) $entry['id'] + 100), 'kladde_id' => 2]);
        }
        $xml = $this->xml($this->data($rows));
        self::assertSame('2', $xml->evaluate('string(//s:NumberOfEntries)'));
        self::assertSame(2, $xml->query('//s:Journal')->length);
        self::assertSame('250.00', $xml->evaluate('string(//s:TotalDebit)'));
    }

    public function testCreditNotePreservesTaxSignAndBothSides(): void
    {
        $rows = SaftFinancialFixture::rows();
        foreach ($rows['entries'] as &$entry) {
            [$entry['debet'], $entry['kredit']] = [$entry['kredit'], $entry['debet']];
            $entry['moms'] = (string) -(float) $entry['moms'];
        }
        unset($entry);
        $xml = $this->xml($this->data($rows));
        self::assertSame('25.00', $xml->evaluate('string(//s:TaxAmount/s:Amount)'));
        self::assertSame('100.00', $xml->evaluate('string(//s:Line[s:RecordID="10"]/s:DebitAmount/s:Amount)'));
    }

    public function testForeignCurrencyUsesTheStoredRatePerHundred(): void
    {
        $rows = SaftFinancialFixture::rows();
        foreach ($rows['entries'] as &$entry) {
            $entry['valuta'] = 'EUR';
            $entry['valutakurs'] = '750';
        }
        unset($entry);
        $xml = $this->xml($this->data($rows));
        self::assertSame('7.50000000', $xml->evaluate('string(//s:CreditAmount/s:ExchangeRate)'));
        self::assertSame('13.33', $xml->evaluate('string(//s:CreditAmount/s:CurrencyAmount)'));
        self::assertSame('100.00', $xml->evaluate('string(//s:CreditAmount/s:Amount)'));
    }

    public function testBrokenAccountReferenceCannotBecomeAnExport(): void
    {
        $rows = SaftFinancialFixture::rows();
        $rows['entries'][0]['kontonr'] = '99999';
        $this->expectExceptionMessage('ukendt konto 99999');
        $this->data($rows);
    }

    public function testImbalanceCannotBecomeAnExport(): void
    {
        $rows = SaftFinancialFixture::rows();
        $rows['entries'][0]['kredit'] = '101';
        $this->expectExceptionMessage('balancerer ikke');
        $this->xml($this->data($rows));
    }

    public function testRejectsDanglingCustomerReferenceEvenWhereSchemaDoesNot(): void
    {
        $data = $this->data();
        $data['customers'] = [];
        $this->expectExceptionMessage('manglende debitor/kreditor');
        $this->xml($data);
    }

    public function testHistoricalVatDoesNotUseTheCurrentAccountCode(): void
    {
        $rows = SaftFinancialFixture::rows();
        $rows['accounts'][0]['moms'] = '';
        $xml = $this->xml($this->data($rows));
        self::assertSame('P1', $xml->evaluate('string(//s:Line/s:TaxInformation/s:TaxCode)'));
        self::assertSame('25.00000000', $xml->evaluate('string(//s:Line/s:TaxInformation/s:TaxPercentage)'));
        self::assertStringContainsString('Historisk momskode ikke gemt', $xml->evaluate('string(//s:TaxCodeDetails[s:TaxCode="P1"]/s:Description)'));
    }

    public function testMissingSystemEntryDateIsNotReplacedByVoucherDate(): void
    {
        $rows = SaftFinancialFixture::rows();
        $rows['entries'][0]['logdate'] = null;
        $this->expectExceptionMessage('Registreringsdatoen mangler');
        $this->data($rows);
    }

    public function testSelectionSupportsDanishMonthsAndRejectsImpossibleDates(): void
    {
        $request = ['regnaar' => '7', 'maaned_fra' => 'februar', 'dato_fra' => '1', 'aar_fra' => '2026', 'maaned_til' => 'februar', 'dato_til' => '28', 'aar_til' => '2026'];
        self::assertSame('2026-02-01', SaftFinancialData::selection($request)['start']);
        $request['dato_til'] = '31';
        $this->expectException(InvalidArgumentException::class);
        SaftFinancialData::selection($request);
    }

    public function testSelectionRejectsCrossYearDataFromAnotherChart(): void
    {
        $this->expectExceptionMessage('inden for det valgte regnskabsår');
        $this->data(null, '2025-12-31');
    }

    public function testCentsRoundingIsSymmetricAndDoesNotUseFloatSummation(): void
    {
        self::assertSame(101, SaftFinancialData::cents('1.005'));
        self::assertSame(-101, SaftFinancialData::cents('-1.005'));
        self::assertSame(100000000000001, SaftFinancialData::cents('1000000000000.01'));
        self::assertSame('-0.01', SaftFinancialXml::money(-1));
    }

    public function testProductsUnitsAndHistoricalStockValidate(): void
    {
        $rows = SaftFinancialFixture::rows();
        $rows['groups'][] = ['art' => 'VG', 'kodenr' => 1, 'box5' => 'varer'];
        $rows['products'] = [['id' => 7, 'varenr' => 'A & B', 'beskrivelse' => 'Testvare', 'gruppe' => 1, 'enhed' => 'stk', 'stregkode' => '123']];
        $rows['units'] = [['betegnelse' => 'stk', 'beskrivelse' => 'Styk']];
        $rows['purchases'] = [
            ['id' => 1, 'vare_id' => 7, 'variant_id' => 3, 'lager' => 0, 'antal' => '12.125', 'kobsdate' => '2025-12-01'],
            ['id' => 2, 'vare_id' => 7, 'variant_id' => 3, 'lager' => 1, 'antal' => '2.000', 'kobsdate' => '2026-03-01'],
        ];
        $rows['sales'] = [['id' => 1, 'vare_id' => 7, 'variant_id' => 3, 'lager' => 1, 'antal' => '3.250', 'salgsdate' => '2026-04-01']];
        $xml = $this->xml($this->data($rows));
        self::assertSame('12.125', $xml->evaluate('string(//s:OpeningStockQuantity)'));
        self::assertSame('10.875', $xml->evaluate('string(//s:ClosingStockQuantity)'));
        self::assertSame('A & B', $xml->evaluate('string(//s:Product/s:ProductCode)'));
        self::assertSame('Goods', $xml->evaluate('string(//s:GoodsServicesID)'));
        self::assertSame('stk', $xml->evaluate('string(//s:UOMBase)'));
        self::assertSame('3', $xml->evaluate('string(//s:StockCharacteristicValue)'));
    }

    public function testInvoiceCurrencySurvivesMissingTransactionCurrency(): void
    {
        $rows = SaftFinancialFixture::rows();
        foreach ($rows['entries'] as &$row) {
            $row['valuta'] = null;
            $row['order_currency'] = 'EUR';
            $row['order_rate'] = '750';
        }
        unset($row);
        $xml = $this->xml($this->data($rows));
        self::assertSame('EUR', $xml->evaluate('string(//s:CreditAmount/s:CurrencyCode)'));
        self::assertSame('7.50000000', $xml->evaluate('string(//s:CreditAmount/s:ExchangeRate)'));
    }

    public function testForeignOpenpostWithoutRateCannotProduceWrongBalances(): void
    {
        $rows = SaftFinancialFixture::rows();
        $rows['openposts'][0]['valuta'] = 'EUR';
        $rows['openposts'][0]['valutakurs'] = null;
        $this->expectExceptionMessage('Valutakursen mangler på åben post');
        $this->data($rows);
    }

    public function testSplitFiscalYearAndLegacyEncoding(): void
    {
        $rows = SaftFinancialFixture::rows();
        $rows['fiscal'] = [['box1' => 7, 'box2' => 2025, 'box3' => 6, 'box4' => 2026]];
        $convert = static function (&$value): void {
            if (is_string($value)) {
                $value = mb_convert_encoding($value, 'ISO-8859-15', 'UTF-8');
            }
        };
        array_walk_recursive($rows, $convert);
        $data = SaftFinancialData::prepare($rows, ['year' => 7, 'start' => '2025-07-01', 'end' => '2026-06-30', 'standardVersion' => '20260101'], '5.1.1', 'tester', 'ISO-8859-15');
        $xml = $this->xml($data);
        self::assertSame('Test & Søn <ApS>', $xml->evaluate('string(//s:Header/s:Company/s:Name)'));
        self::assertSame('20260101', $xml->evaluate('string(//s:VersionOfStandardAccount)'));
    }

    public function testSchemaRejectsOverlongValuesInsteadOfTruncating(): void
    {
        $data = $this->data();
        $data['company']['name'] = str_repeat('a', 1000);
        $this->expectExceptionMessage('SAF-T 2.1-validering fejlede');
        $this->xml($data);
    }

    public function testXmlControlCharactersAreRejected(): void
    {
        $data = $this->data();
        $data['company']['name'] = "Firma\x01";
        $this->expectExceptionMessage('Ugyldige tegn i Name');
        $this->xml($data);
    }

    public function testFormAndAuthorizationUseResolvedDatesAndIgnorePostedAmounts(): void
    {
        $token = bin2hex(random_bytes(32));
        $form = saftFinancialForm(['year' => 7, 'start' => '2026-02-01', 'end' => '2026-02-28'], $token, ['description' => 'Test & demo', 'version' => 'Version', 'download' => 'Hent']);
        $document = new DOMDocument();
        $document->loadHTML($form);
        $request = [];
        foreach ($document->getElementsByTagName('input') as $input) {
            $request[$input->getAttribute('name')] = $input->getAttribute('value');
        }
        $request['openingDbCrString'] = 'malicious serialized payload';
        $request['konto_fra'] = '999999';
        $selection = SaftFinancialExport::authorize('POST', $request, ['saft_financial_token' => $token]);
        self::assertSame(['year' => 7, 'start' => '2026-02-01', 'end' => '2026-02-28', 'standardVersion' => '20230131'], $selection);
        self::assertStringNotContainsString('openingDbCrString', $form);
        self::assertStringContainsString('Test &amp; demo', $form);
        $this->expectExceptionMessage('Formularen er udløbet');
        SaftFinancialExport::authorize('POST', $request, ['saft_financial_token' => bin2hex(random_bytes(32))]);
    }

    public function testGetCannotTriggerAnExport(): void
    {
        $this->expectExceptionMessage('formular');
        SaftFinancialExport::authorize('GET', [], []);
    }
}
