<?php
// Copyright (c) 2026 Danosoft ApS
// 20261212 CDX/AST VAT code evidence for ledger rows and posted sales/purchase invoices.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/saft/financial/Data.php';
require_once __DIR__ . '/../../includes/saft/financial/Vat.php';
require_once __DIR__ . '/../../includes/saft/financial/Xml.php';
require_once __DIR__ . '/support/SaftFinancialFixture.php';

final class SaftFinancialVatTest extends TestCase
{
    public function testGrossJournalRoundingAndSharedAcquisitionControl(): void
    {
        $data = $this->taxes();
        $tax = SaftFinancialVat::ledger(['kladde_id' => 12] + $this->row('-20'), SaftFinancialFixture::rows(), $data, $this->line(0, 8002));
        self::assertSame('S1', $tax['id']);
        $rows = $this->reverseRows();
        unset($rows['invoices'], $rows['invoiceLines']);
        $rows['accounts'][1]['moms'] = 'K1';
        $rows['entries'][0]['moms'] = '25';
        foreach ($rows['entries'] as &$entry) {
            $entry['ordre_id'] = 0;
        }
        $xml = $this->xml($rows);
        self::assertSame('P25.0000', $xml->evaluate('string(//s:Line/s:TaxInformation/s:TaxCode)'));
        self::assertSame(0, $xml->query('//s:Line/s:TaxInformation/s:StandardTaxCode')->length);
    }

    public function testTwoProjectsShareAPurchaseAccountWhenVatReconciles(): void
    {
        $rows = $this->purchaseRows();
        $rows['entries'][0]['debet'] = '60';
        $rows['entries'][] = array_replace($rows['entries'][0], ['debet' => '40', 'id' => '25', 'projekt' => 'B']);
        $rows['invoiceLines'][0]['pris'] = '60';
        $rows['invoiceLines'][] = array_replace($rows['invoiceLines'][0], ['pris' => '40', 'id' => 35, 'projekt' => 'B']);
        $xml = $this->xml($rows);
        self::assertSame(2, $xml->query('//s:Journal//s:Line/s:TaxInformation[s:TaxCode="K1"]')->length);
        self::assertEquals(25, $xml->evaluate('sum(//s:Journal//s:TaxAmount/s:Amount)'));
    }

    public function testZeroRateEuGroupNeedsNoAcquisitionControl(): void
    {
        $rows = $this->reverseRows();
        $rows['groups'][array_key_last($rows['groups'])]['box2'] = '0';
        $rows['groups'][array_key_last($rows['groups'])]['box4'] = 'K340';
        $rows['entries'] = [$rows['entries'][0], $rows['entries'][2]];
        self::assertSame('K340', $this->xml($rows)->evaluate('string(//s:Invoice//s:TaxInformation/s:StandardTaxCode)'));
    }

    public function testAccountGroupIsUsedOnlyWhenItsRateReproducesThePostedVat(): void
    {
        $data = $this->taxes();
        $tax = SaftFinancialVat::ledger($this->row('-25'), SaftFinancialFixture::rows(), $data, $this->line(0, 10000));
        self::assertSame(['S1', '', -2500], [$tax['id'], $tax['standard'], $tax['amount']]);

        $tax = SaftFinancialVat::ledger($this->row('-20'), SaftFinancialFixture::rows(), $data, $this->line(0, 10000));
        self::assertSame(['P20.0000', '', -2000], [$tax['id'], $tax['standard'], $tax['amount']], 'Another rate never borrows the account code');
    }

    public function testSubCentRowRoundedByTheWriterStillProvesTheGroup(): void
    {
        $data = $this->taxes();
        // 25 % of 0.02 is 0.005; the writer rounds it to 0.01.
        $tax = SaftFinancialVat::ledger($this->row('-0.01'), SaftFinancialFixture::rows(), $data, $this->line(0, 2));
        self::assertSame(['S1', -1], [$tax['id'], $tax['amount']]);
    }

    public function testEffectiveRateKeyIsTheSameInEveryBatch(): void
    {
        $rows = SaftFinancialFixture::rows();
        $first = $this->taxes();
        SaftFinancialVat::ledger($this->row('-12'), $rows, $first, $this->line(0, 10000));
        $a = SaftFinancialVat::ledger($this->row('-20'), $rows, $first, $this->line(0, 10000));
        $second = $this->taxes();
        $b = SaftFinancialVat::ledger($this->row('-20'), $rows, $second, $this->line(0, 10000));
        self::assertSame($a['id'], $b['id']);
    }

    public function testRowWithoutVatHasNoTaxAndVatWithoutNetStops(): void
    {
        $data = $this->taxes();
        self::assertNull(SaftFinancialVat::ledger($this->row('0'), SaftFinancialFixture::rows(), $data, $this->line(0, 10000)));
        $this->expectExceptionMessage('Postering 10 har moms uden et nettobeløb');
        SaftFinancialVat::ledger($this->row('-25'), SaftFinancialFixture::rows(), $data, $this->line(0, 0));
    }

    public function testSaleDoesNotReinstateAGroupWithAMissingControlAccount(): void
    {
        $rows = SaftFinancialFixture::invoiceRows();
        $rows['groups'][0]['box1'] = '9999';
        $rows['groups'][0]['box4'] = 'S01';
        $xml = $this->xml($rows);
        self::assertSame('I25.000', $xml->evaluate('string(//s:SalesInvoices//s:Line/s:TaxInformation/s:TaxCode)'));
        self::assertSame('I25.000', $xml->evaluate('string(//s:Journal//s:Line[s:RecordID="10"]/s:TaxInformation/s:TaxCode)'));
    }

    public function testReverseChargeConflictingWithSupplierStops(): void
    {
        $rows = $this->reverseRows();
        $rows['groups'][2]['box1'] = 'K1';
        $this->expectExceptionMessage('Faktura 21: bogført erhvervelsesmoms E1');
        $this->xml($rows);
    }

    public function testDomesticPurchaseRowGetsTheSavedLineRateAsItsGroupCode(): void
    {
        $xml = $this->xml($this->purchaseRows());
        self::assertSame('K1', $xml->evaluate('string(//s:Journal//s:Line[s:AccountID="1100"]/s:TaxInformation/s:TaxCode)'));
        self::assertSame('K010', $xml->evaluate('string(//s:Journal//s:Line[s:AccountID="1100"]/s:TaxInformation/s:StandardTaxCode)'));
        self::assertSame('25.00', $xml->evaluate('string(//s:Journal//s:Line[s:AccountID="1100"]/s:TaxInformation/s:TaxAmount/s:Amount)'));
        self::assertSame('K1', $xml->evaluate('string(//s:PurchaseInvoices//s:Line/s:TaxInformation/s:TaxCode)'));
    }

    public function testExemptFractionalPurchaseRoundsBeforeCurrencyConversion(): void
    {
        $rows = $this->purchaseRows();
        $rows['invoices'][0] = array_replace($rows['invoices'][0], ['valuta' => 'EUR', 'valutakurs' => '800', 'sum' => '3.30', 'moms' => '0']);
        $rows['invoiceLines'][0] = array_replace($rows['invoiceLines'][0], ['pris' => '10.01', 'antal' => '0.33', 'momsfri' => 'on']);
        $rows['entries'][0]['debet'] = '26.40';
        $rows['entries'][2]['kredit'] = '26.40';
        unset($rows['entries'][1]);
        $xml = $this->xml($rows);
        self::assertSame('26.40', $xml->evaluate('string(//s:PurchaseInvoices//s:InvoiceLineAmount/s:Amount)'));
        self::assertSame('3.30', $xml->evaluate('string(//s:PurchaseInvoices//s:InvoiceLineAmount/s:CurrencyAmount)'));
    }

    public function testFxPurchaseUsesThePostedVatRowNotASecondConversion(): void
    {
        $rows = $this->purchaseRows();
        $rows['invoices'][0] = array_replace($rows['invoices'][0], ['valuta' => 'EUR', 'valutakurs' => '745.5', 'sum' => '10.01', 'moms' => '2.50']);
        $rows['invoiceLines'][0]['pris'] = '10.01';
        // Writer: 10.01 * 7.455 = 74.62; VAT 2.50 * 7.455 = 18.64; creditor 12.51 * 7.455 = 93.26.
        $rows['entries'][0] = array_replace($rows['entries'][0], ['debet' => '74.62']);
        $rows['entries'][1] = array_replace($rows['entries'][1], ['debet' => '18.64']);
        $rows['entries'][2] = array_replace($rows['entries'][2], ['kredit' => '93.26']);
        $xml = $this->xml($rows);
        self::assertSame('18.64', $xml->evaluate('string(//s:Journal//s:Line[s:AccountID="1100"]/s:TaxInformation/s:TaxAmount/s:Amount)'));
    }

    public function testReverseChargePurchaseGetsTheGroupProvenByItsAcquisitionVatRow(): void
    {
        $rows = $this->reverseRows();
        $xml = $this->xml($rows);
        self::assertSame('E1', $xml->evaluate('string(//s:Journal//s:Line[s:AccountID="1100"]/s:TaxInformation/s:TaxCode)'));
        self::assertSame('K210', $xml->evaluate('string(//s:Journal//s:Line[s:AccountID="1100"]/s:TaxInformation/s:StandardTaxCode)'));
        self::assertSame('25.00', $xml->evaluate('string(//s:Journal//s:Line[s:AccountID="1100"]/s:TaxInformation/s:TaxAmount/s:Amount)'));
        self::assertSame('E1', $xml->evaluate('string(//s:PurchaseInvoices//s:Line/s:TaxInformation/s:TaxCode)'));
        self::assertSame('100.00', $xml->evaluate('string(//s:PurchaseInvoices//s:DocumentTotals/s:GrossTotal)'), 'Reverse-charge VAT is not invoiced');
    }

    public function testFxSubCentTaxableLineIsNotExemptEvenWhenTheVatRoundsToZero(): void
    {
        $rows = $this->purchaseRows();
        $rows['invoices'][0] = array_replace($rows['invoices'][0], ['valuta' => 'EUR', 'valutakurs' => '48', 'sum' => '50.01', 'moms' => '0']);
        $rows['invoiceLines'][0]['pris'] = '0.005';
        $rows['invoiceLines'][] = array_replace($rows['invoiceLines'][0], ['id' => 31, 'bogf_konto' => 1000, 'pris' => '50', 'momsfri' => 'on']);
        $rows['entries'][0]['debet'] = '0.01';
        $rows['entries'][1] = array_replace($rows['entries'][1], ['kontonr' => '1000', 'debet' => '24']);
        $rows['entries'][2]['kredit'] = '24.01';
        $xml = $this->xml($rows);
        self::assertSame('K1', $xml->evaluate('string(//s:Journal//s:Line[s:AccountID="1100"]/s:TaxInformation/s:TaxCode)'));
        self::assertSame('0.01', $xml->evaluate('string(//s:PurchaseInvoices//s:Line/s:InvoiceLineAmount/s:Amount)'));
    }

    public function testReverseServiceNonEuAndExemptFreightFollowThePostedAcquisitionTax(): void
    {
        $rows = $this->reverseRows();
        foreach ($rows['groups'] as $index => $group) {
            if ($group['art'] === 'EM') {
                $rows['groups'][$index]['art'] = 'YM';
                $rows['groups'][$index]['box4'] = 'K460';
            } elseif ($group['art'] === 'KG') {
                $rows['groups'][$index]['box1'] = 'Y1';
            }
        }
        $rows['invoices'][0]['land'] = 'US';
        $rows['invoiceLines'][0]['momsfri'] = 'on';
        $xml = $this->xml($rows);
        self::assertSame('K460', $xml->evaluate('string(//s:PurchaseInvoices//s:Line/s:TaxInformation/s:StandardTaxCode)'));
        $rows['entries'][1]['kredit'] = '24';
        $rows['entries'][3]['debet'] = '24';
        $this->expectExceptionMessage('Faktura 21: købsmoms');
        $this->xml($rows);
    }

    public function testPartialDeductionUsesSupplierMappingRatherThanExpenseDefault(): void
    {
        $rows = $this->purchaseRows();
        $rows['accounts'][1]['moms'] = 'S1';
        foreach ($rows['groups'] as $index => $group) {
            if ($group['art'] === 'KM') {
                $rows['groups'][$index]['box4'] = 'K040';
            }
        }
        $xml = $this->xml($rows);
        self::assertSame('K040', $xml->evaluate('string(//s:Journal//s:Line[s:AccountID="1100"]/s:TaxInformation/s:StandardTaxCode)'));
        self::assertSame('25.00', $xml->evaluate('string(//s:Journal//s:Line[s:AccountID="1100"]/s:TaxInformation/s:TaxAmount/s:Amount)'));
    }

    public function testSharedReverseChargeAccountNeedsTheSupplierGroupToChoose(): void
    {
        $rows = $this->reverseRows();
        $rows['groups'][] = ['art' => 'YM', 'kodenr' => 1, 'box1' => '2630', 'box2' => '25', 'box3' => '2620', 'beskrivelse' => 'Ydelseskøb udland'];
        $xml = $this->xml($rows);
        self::assertSame('E1', $xml->evaluate('string(//s:Journal//s:Line[s:AccountID="1100"]/s:TaxInformation/s:TaxCode)'));
        foreach ($rows['groups'] as $index => $group) {
            if ($group['art'] === 'KG') {
                $rows['groups'][$index]['box1'] = '';
            }
        }
        $this->expectExceptionMessage('Faktura 21: flere grupper for udenlandsk moms (E1, Y1)');
        SaftFinancialData::prepare($rows, $this->selection(), '5.1.1', 'test-user');
    }

    /** @return array<string,mixed> */
    private function taxes(): array
    {
        return ['taxes' => ['S1' => ['id' => 'S1', 'standard' => '', 'description' => 'Salgsmoms', 'rate' => '25', 'effective' => '2026-01-01', 'country' => 'DK']]];
    }

    /** @return array<string,mixed> */
    private function row(string $vat): array
    {
        return ['id' => '10', 'moms' => $vat, 'transdate' => '2026-02-01'];
    }

    /** @return array{account:string,debit:int,credit:int} */
    private function line(int $debit, int $credit): array
    {
        return ['account' => '1000', 'debit' => $debit, 'credit' => $credit];
    }

    /** @return array<string,mixed> A posted domestic purchase: expense 1100 (K1), VAT 2620, creditor 5500. */
    private function purchaseRows(): array
    {
        $rows = SaftFinancialFixture::invoiceRows();
        $rows['accounts'][1]['moms'] = 'K1';
        $rows['accounts'][] = ['kontonr' => '2620', 'kontotype' => 'D', 'beskrivelse' => 'Købsmoms', 'map_to' => '1010', 'primo' => '0.000', 'moms' => ''];
        $rows['groups'][] = ['art' => 'KM', 'kodenr' => 1, 'box1' => '2620', 'box2' => '25', 'box4' => 'K010', 'beskrivelse' => 'Købsmoms'];
        foreach ($rows['groups'] as $index => $group) {
            if ($group['art'] === 'KG') {
                $rows['groups'][$index]['box1'] = 'K1';
            }
        }
        $rows['invoices'][0] = array_replace($rows['invoices'][0], ['id' => 21, 'konto_id' => 3, 'art' => 'KO', 'fakturanr' => 'K-7']);
        $rows['invoiceLines'][0] = array_replace($rows['invoiceLines'][0], ['ordre_id' => 21, 'bogf_konto' => 1100]);
        $entry = array_replace($rows['entries'][0], ['ordre_id' => 21, 'order_account' => 3, 'faktura' => 'K-7', 'moms' => '0']);
        $rows['entries'] = [
            array_replace($entry, ['id' => '20', 'kontonr' => '1100', 'debet' => '100.00', 'kredit' => '0']),
            array_replace($entry, ['id' => '21', 'kontonr' => '2620', 'debet' => '25.00', 'kredit' => '0']),
            array_replace($entry, ['id' => '22', 'kontonr' => '5500', 'debet' => '0', 'kredit' => '125.00']),
        ];
        $rows['openposts'] = [];
        return $rows;
    }

    /** @return array<string,mixed> An EU goods purchase: 0 % lines, E1 acquisition VAT 2630 credit, deduction 2620 debit. */
    private function reverseRows(): array
    {
        $rows = $this->purchaseRows();
        $rows['accounts'][1]['moms'] = '';
        $rows['accounts'][] = ['kontonr' => '2630', 'kontotype' => 'D', 'beskrivelse' => 'Erhvervelsesmoms', 'map_to' => '1010', 'primo' => '0.000', 'moms' => ''];
        $rows['groups'][] = ['art' => 'EM', 'kodenr' => 1, 'box1' => '2630', 'box2' => '25', 'box3' => '2620', 'box4' => 'K210', 'beskrivelse' => 'Varekøb udland'];
        foreach ($rows['groups'] as $index => $group) {
            if ($group['art'] === 'KG') {
                $rows['groups'][$index]['box1'] = 'E1';
            }
        }
        $rows['invoices'][0]['moms'] = '0';
        $rows['invoiceLines'][0]['momssats'] = '0';
        $rows['entries'][1] = array_replace($rows['entries'][1], ['kontonr' => '2630', 'debet' => '0', 'kredit' => '25.00']);
        $rows['entries'][2] = array_replace($rows['entries'][2], ['kredit' => '100.00']);
        $rows['entries'][] = array_replace($rows['entries'][1], ['id' => '23', 'kontonr' => '2620', 'debet' => '25.00', 'kredit' => '0']);
        return $rows;
    }

    /** @return array{year:int,start:string,end:string,standardVersion:string} */
    private function selection(): array
    {
        return ['year' => 7, 'start' => '2026-01-01', 'end' => '2026-12-31', 'standardVersion' => '20230131'];
    }

    /** @return DOMXPath */
    private function xml(array $rows): DOMXPath
    {
        $document = (new SaftFinancialXml())->build(SaftFinancialData::prepare($rows, $this->selection(), '5.1.1', 'test-user'));
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('s', SaftFinancialXml::NS);
        return $xpath;
    }
}
