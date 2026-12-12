<?php
// Copyright (c) 2026 Danosoft ApS
// 20261212 CDX/AST Cover streamed ledger rows, voucher grouping and the reviewed ledger-row fallbacks.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/saft/financial/Data.php';
require_once __DIR__ . '/../../includes/saft/financial/Xml.php';
require_once __DIR__ . '/support/SaftFinancialFixture.php';

final class SaftFinancialStreamTest extends TestCase
{
    public function testStreamedEntriesWriteTheSameFileAsAnInMemorySnapshot(): void
    {
        $rows = SaftFinancialFixture::invoiceRows();
        $voucher = array_replace($rows['entries'][2], ['id' => '40', 'bilag' => '7', 'kladde_id' => 2, 'ordre_id' => 0, 'order_account' => 0, 'faktura' => '', 'debet' => '30', 'moms' => '0']);
        $rows['entries'][] = $voucher;
        $rows['entries'][] = array_replace($voucher, ['id' => '41', 'kontonr' => '1100', 'debet' => '0', 'kredit' => '30']);
        $memory = $this->file($this->data($rows));
        $streamed = $this->file($this->data($this->streamed($rows)));
        self::assertSame($memory, $streamed);
        self::assertStringContainsString('<NumberOfEntries>5</NumberOfEntries>', $streamed);
        self::assertStringContainsString('<TransactionID>1-10</TransactionID>', $streamed);
    }

    public function testNumberOfEntriesCountsLedgerLines(): void
    {
        $xml = $this->xml($this->data($this->streamed(SaftFinancialFixture::rows())));
        self::assertSame('3', $xml->evaluate('string(//s:GeneralLedgerEntries/s:NumberOfEntries)'));
        self::assertSame(1, $xml->query('//s:Transaction')->length);
    }

    public function testMixedDateCashVoucherStaysOneBalancedTransactionWithItsLineDates(): void
    {
        $rows = $this->voucherRows();
        $rows['entries'][1]['transdate'] = '2026-02-04';
        foreach ([$rows, $this->streamed($rows)] as $input) {
            $xml = $this->xml($this->data($input));
            self::assertSame(1, $xml->query('//s:Transaction')->length);
            self::assertSame('2026-02-03', $xml->evaluate('string(//s:Transaction/s:TransactionDate)'));
            self::assertSame('2026-02-04', $xml->evaluate('string(//s:Line[s:RecordID="51"]/s:ValueDate)'));
            self::assertSame(0, $xml->query('//s:Line[s:RecordID="50"]/s:ValueDate')->length);
        }
    }

    public function testCashCountMarkerOnAccountZeroIsNotALedgerLine(): void
    {
        $rows = $this->voucherRows();
        $rows['entries'][] = array_replace($rows['entries'][0], ['id' => '52', 'kontonr' => '0', 'bilag' => '0', 'kladde_id' => 0, 'debet' => '0', 'kredit' => '0', 'beskrivelse' => 'Kasseoptaelling,kasse 1']);
        $xml = $this->xml($this->data($this->streamed($rows)));
        self::assertSame('2', $xml->evaluate('string(//s:GeneralLedgerEntries/s:NumberOfEntries)'));
        $rows['entries'][2]['debet'] = '1';
        $this->expectExceptionMessage('ukendt konto 0');
        $this->data($rows);
    }

    public function testMissingEntryDateUsesTheTransactionDateAndMalformedDatesStop(): void
    {
        $rows = $this->voucherRows();
        foreach ($rows['entries'] as &$entry) {
            $entry['logdate'] = null;
        }
        unset($entry);
        $xml = $this->xml($this->data($this->streamed($rows)));
        self::assertSame('2026-02-03', $xml->evaluate('string(//s:Transaction/s:SystemEntryDate)'));
        $rows['entries'][0]['logdate'] = '2026-02-31';
        $this->expectExceptionMessage('Registreringsdatoen er ugyldig på postering 50');
        $this->data($rows);
    }

    public function testCashTransfersFromDifferentRegistersStaySeparate(): void
    {
        $rows = $this->voucherRows();
        foreach ($rows['entries'] as &$entry) {
            $entry = array_replace($entry, ['bilag' => '0', 'kladde_id' => 0, 'kasse_nr' => '1', 'report_number' => 4]);
        }
        unset($entry);
        foreach ($this->voucherRows()['entries'] as $entry) {
            $rows['entries'][] = array_replace($entry, ['id' => (string) ($entry['id'] + 10), 'bilag' => '0', 'kladde_id' => 0, 'kasse_nr' => '2', 'report_number' => 9]);
        }
        $xml = $this->xml($this->data($this->streamed($rows)));
        self::assertSame(2, $xml->query('//s:Transaction')->length);
        self::assertSame(2, $xml->query('//s:Line/s:Analysis[s:AnalysisID="Register:2"]')->length);
    }

    public function testJournalPartyUsesVoucherReferenceNotTheKassekladdeRowId(): void
    {
        $rows = SaftFinancialFixture::rows();
        foreach ($rows['entries'] as &$entry) {
            $entry['ordre_id'] = $entry['order_account'] = 0;
        }
        unset($entry);
        $rows['openposts'][0] += ['refnr' => 1, 'bilag_id' => 91, 'kladde_id' => 1, 'faktnr' => 'F1'];
        $rows['journals'][0]['kladdenote'] = 'Salg februar';
        $xml = $this->xml($this->data($this->streamed($rows)));
        self::assertSame('Salg februar', $xml->evaluate('string(//s:Journal/s:Description)'));
        self::assertSame('100', $xml->evaluate('string(//s:Transaction/s:CustomerID)'));
        $journal = current($this->data($rows)['journals']);
        self::assertSame(['', '', '100'], array_column(current($journal['transactions'])['lines'], 'customer'));
    }

    public function testStockAdjustmentUsesBaseCurrencyDespiteLegacyOneMarker(): void
    {
        $rows = SaftFinancialFixture::rows();
        foreach ($rows['entries'] as &$entry) {
            $entry['ordre_id'] = $entry['order_account'] = $entry['kladde_id'] = 0;
            $entry['valuta'] = '1';
            $entry['beskrivelse'] = 'Lagerregulering varenr: 100';
        }
        unset($entry);
        $journal = current($this->data($rows)['journals']);
        self::assertSame(['DKK', 'DKK', 'DKK'], array_column(current($journal['transactions'])['lines'], 'currency'));
    }

    public function testPrimoCarryForwardOnTheFirstDayIsPartOfTheOpeningBalance(): void
    {
        $rows = SaftFinancialFixture::rows();
        $rows['openposts'] = [
            ['id' => 1, 'konto_id' => 2, 'amount' => '125', 'valutakurs' => '100', 'transdate' => '2026-01-01', 'beskrivelse' => 'Primo'],
            ['id' => 2, 'konto_id' => 2, 'amount' => '50', 'valutakurs' => '100', 'transdate' => '2026-01-01', 'beskrivelse' => 'Faktura 9'],
        ];
        $data = $this->data($rows);
        self::assertSame(12500, $data['customers']['100']['opening']);
        self::assertSame(17500, $data['customers']['100']['closing']);
    }

    public function testRowsOfOneVoucherThatArriveApartStopTheExport(): void
    {
        $rows = $this->voucherRows();
        $other = array_replace($rows['entries'][0], ['id' => '60', 'bilag' => '9', 'debet' => '0', 'kredit' => '0']);
        $rows['entries'] = [$rows['entries'][0], $other, $rows['entries'][1]];
        $this->expectExceptionMessage('kom ikke samlet fra databasen');
        $this->file($this->data($this->streamed($rows)));
    }

    /** @return array<string,mixed> One balanced, order-free cash-journal voucher on 3 February. */
    private function voucherRows(): array
    {
        $rows = SaftFinancialFixture::rows();
        $line = array_replace($rows['entries'][2], [
            'id' => '50', 'bilag' => '5', 'transdate' => '2026-02-03', 'logdate' => '2026-02-05', 'kladde_id' => 1,
            'ordre_id' => 0, 'order_account' => 0, 'faktura' => '', 'debet' => '40', 'kredit' => '0', 'moms' => '0',
        ]);
        $rows['entries'] = [$line, array_replace($line, ['id' => '51', 'kontonr' => '1100', 'debet' => '0', 'kredit' => '40'])];
        $rows['openposts'] = [];
        return $rows;
    }

    /** @param array<string,mixed> $rows @return array<string,mixed> Entries replaced by a re-readable generator, as the repository supplies them. */
    private function streamed(array $rows): array
    {
        $entries = $rows['entries'];
        $rows['entries'] = static function () use ($entries): Generator {
            yield from $entries;
        };
        return $rows;
    }

    /** @param array<string,mixed> $rows @return array<string,mixed> */
    private function data(array $rows): array
    {
        return SaftFinancialData::prepare($rows, ['year' => 7, 'start' => '2026-01-01', 'end' => '2026-12-31', 'standardVersion' => '20230131'], '5.1.1', 'test-user');
    }

    /** @param array<string,mixed> $data @return string The validated file's contents. */
    private function file(array $data): string
    {
        $path = (new SaftFinancialXml())->writeFile($data);
        try {
            return (string) file_get_contents($path);
        } finally {
            unlink($path);
        }
    }

    /** @param array<string,mixed> $data @return DOMXPath */
    private function xml(array $data): DOMXPath
    {
        $xpath = new DOMXPath((new SaftFinancialXml())->build($data));
        $xpath->registerNamespace('s', SaftFinancialXml::NS);
        return $xpath;
    }
}
