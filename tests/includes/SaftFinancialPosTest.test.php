<?php
// Copyright (c) 2026 Danosoft ApS
// 20261212 CDX/AST POS payments mirror the till cash the posting writes: no change or øre-rounding lines, FX split tenders, receipt linkage.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/saft/financial/Data.php';
require_once __DIR__ . '/../../includes/saft/financial/Payments.php';

final class SaftFinancialPosTest extends TestCase
{
    public function testCashTenderAboveTheTotalExportsTheCashTheTillKeeps(): void
    {
        foreach (['Kontant', 'kontant', 'Cash', 'Cash on amount'] as $label) {
            $payment = $this->single([$this->tender($label, '150')]);
            self::assertSame([['Kontant', 12500, 'D']], $this->lines($payment));
        }
    }

    public function testOereRoundingIsNotExportedAsChange(): void
    {
        // A 100.26 sale settled with 100.50 at the till: the posting debits the till 100.26; the count books the 0.24.
        $payment = $this->single([$this->tender('Kontant', '100.50', ['order_net' => '80.208', 'order_tax' => '20.052'])]);
        self::assertSame([['Kontant', 10026, 'D']], $this->lines($payment));
    }

    public function testForeignSplitCashTendersEqualToTheTotalLeaveNoChange(): void
    {
        $eur = ['valuta' => 'EUR', 'valutakurs' => 745, 'order_currency' => 'EUR', 'order_rate' => 745, 'order_net' => '1.60', 'order_tax' => '0.40'];
        $payment = $this->single([$this->tender('Kontant', '1', $eur), $this->tender('Kontant', '1', ['id' => 51] + $eur)]);
        self::assertSame([['Kontant', 1490, 'D']], $this->lines($payment));
    }

    public function testCardAndCashSplitExportsWhatEachAccountIsDebited(): void
    {
        $payment = $this->single([$this->tender('Dankort', '50'), $this->tender('Kontant', '100', ['id' => 51])]);
        self::assertSame([['Dankort', 5000, 'D'], ['Kontant', 7500, 'D']], $this->lines($payment));
    }

    public function testCashWithdrawalOnACardCreditsTheTill(): void
    {
        $payment = $this->single([$this->tender('Dankort', '400', ['order_net' => '0', 'order_tax' => '0'])]);
        self::assertSame([['Dankort', 40000, 'D'], ['Kontant', 40000, 'C']], $this->lines($payment));
    }

    public function testKontoIsAReceivableAndOnlyTheRestIsTillCash(): void
    {
        $customer = ['konto_id' => 2];
        $data = $this->append([$this->tender('Konto', '125', $customer)]);
        self::assertSame([], $data['payments'], 'Konto only is a receivable, not a received payment');
        $payment = $this->single([$this->tender('Konto', '25', $customer), $this->tender('Kontant', '200', ['id' => 51] + $customer)]);
        self::assertSame([['Kontant', 10000, 'D']], $this->lines($payment));
        self::assertSame('C2', $payment['customer']);
        $payment = $this->single([$this->tender('Konto', '25', $customer + ['betalingsbet' => 'Kontant']), $this->tender('Kontant', '200', ['id' => 51, 'betalingsbet' => 'Kontant'] + $customer)]);
        self::assertSame([['Kontant', 12500, 'D']], $this->lines($payment), 'Cash terms zero the customer, so the till takes all of it');
    }

    public function testForeignCardTenderStopsTheExport(): void
    {
        $this->expectExceptionMessage('POS-kvittering 20 har Visa i fremmed valuta');
        $this->append([$this->tender('Visa', '10', ['valuta' => 'EUR', 'valutakurs' => 745])]);
    }

    public function testReceiptLinksToItsOwnPostingButNotToADayEndPosting(): void
    {
        $journals = ['GL' => ['transactions' => [
            ['id' => 'T1', 'lines' => [['order' => '20', 'document' => '--']]],
            ['id' => 'T2', 'lines' => [['order' => '20', 'document' => 'P1'], ['order' => '20', 'document' => 'P1']]],
            ['id' => 'T3', 'lines' => [['order' => '', 'document' => '0']]],
        ]]];
        $tender = $this->tender('Kontant', '125');
        self::assertSame('T2', $this->append([$tender], $journals)['payments'][0]['transaction']);
        self::assertSame('', $this->append([['ordre_id' => 21] + $tender], $journals)['payments'][0]['transaction']);
    }

    /** @param array<string,mixed> $override @return array<string,mixed> */
    private function tender(string $method, string $amount, array $override = []): array
    {
        return $override + [
            'id' => 50, 'ordre_id' => 20, 'betalingstype' => $method, 'amount' => $amount, 'valuta' => 'DKK', 'valutakurs' => 100,
            'fakturadate' => '2026-02-01', 'fakturanr' => 'P1', 'konto_id' => 0, 'hvem' => '', 'betalingsbet' => '',
            'order_net' => '100', 'order_tax' => '25', 'order_currency' => 'DKK', 'order_rate' => 100,
        ];
    }

    /** @param list<array<string,mixed>> $tenders @param array<string,mixed> $journals @return array<string,mixed> */
    private function append(array $tenders, array $journals = []): array
    {
        $data = ['currency' => 'DKK', 'journals' => $journals];
        SaftFinancialPayments::append(['posPayments' => $tenders], $data, static fn($value): string => (string) $value, ['2' => ['key' => 'customers', 'id' => 'C2']], []);
        return $data;
    }

    /** @param list<array<string,mixed>> $tenders @return array<string,mixed> */
    private function single(array $tenders): array
    {
        $payments = $this->append($tenders)['payments'];
        self::assertCount(1, $payments);
        return $payments[0];
    }

    /** @param array<string,mixed> $payment @return list<array{0:string,1:int,2:string}> */
    private function lines(array $payment): array
    {
        return array_map(static fn(array $line): array => [$line['description'], $line['amount'], $line['side']], $payment['lines']);
    }
}
