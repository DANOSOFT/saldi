<?php
// tests/characterization/debitor/PartialInvoiceVatTest.test.php
//
// SST-1162: a sales line can be invoiced in part. ordrelinjer.procent holds the share of the line that is invoiced
// (0-100; NULL or empty means the whole line). momsupdat() gives the order header the sum and VAT of the invoiced
// share, and the posting puts the invoiced share on the sales account. The line's VAT was calculated on the whole
// line, both in the posting and in the balance check before it (sales_invoice_balance_difference() on master,
// forkontrolPosteringsbalance() on live), so an invoice with procent under 100 was refused as out of balance
// ("Bogføring afbrudt: ordren balancerer ikke"), and older code posted too much output VAT.
//
// Each case invoices a synthetic order through support/run_order_invoice.php (levering + bogfor, as remoteBooking
// does) at 25 % VAT and checks the vouchers: the invoiced share on the sales account, 25 % of it on the VAT account
// and the total on the receivable.
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261217 CL/MMR SST-1162 Created.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class PartialInvoiceVatTest extends CharacterizationTestCase
{
    /**
     * Lines as [quantity, price, procent] (procent null = the column left NULL), and the invoiced net they give.
     *
     * @return iterable<string, array{string, list<array{0:float, 1:float, 2:?float}>, float}>
     */
    public static function partialOrders(): iterable
    {
        yield 'procent 0 next to a whole line' => ['DO', [[1, 24000.00, 0], [1, 525.00, 100]], 525.00];
        yield 'procent 90' => ['DO', [[30, 250.00, 90]], 6750.00];
        yield 'procent 100' => ['DO', [[1, 525.00, 100]], 525.00];
        yield 'procent NULL is the whole line' => ['DO', [[2, 312.50, null]], 625.00];
        yield 'mix of 0, 90 and 100' => ['DO', [[1, 24000.00, 0], [30, 250.00, 90], [1, 525.00, 100]], 7275.00];
        yield 'mix with procent 90 first' => ['DO', [[30, 250.00, 90], [1, 4500.00, 0], [30, 25.00, 100]], 7500.00];
        yield 'credit note, mix of 0, 90 and 100' => ['DK', [[-1, 24000.00, 0], [-30, 250.00, 90], [-1, 525.00, 100]], -7275.00];
    }

    /**
     * @param list<array{0:float, 1:float, 2:?float}> $lines
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('partialOrders')]
    public function test_the_vat_of_a_partly_invoiced_line_is_calculated_on_the_invoiced_share(string $art, array $lines, float $net): void
    {
        $debtor = self::$fx->debtor();
        $item = self::$fx->item(['stocked' => false, 'salgspris' => 100.00, 'kostpris' => 0]);
        $spec = [];
        foreach ($lines as [$quantity, $price]) {
            $spec[] = ['item' => $item, 'antal' => $quantity, 'pris' => $price];
        }
        $order = self::$fx->order($debtor, $spec, ['art' => $art]);
        $ids = array_column(self::rows('SELECT id FROM ordrelinjer WHERE ordre_id = $1 ORDER BY posnr', [$order['id']]), 'id');
        foreach ($lines as $i => [, , $procent]) {
            self::rows('UPDATE ordrelinjer SET procent = $1 WHERE id = $2', [$procent, $ids[$i]]);
        }
        $vat = round($net * 25 / 100, 2);
        // The header as momsupdat() saves it: the invoiced share and its VAT.
        self::rows('UPDATE ordrer SET sum = $1, moms = $2, procenttillag = 0 WHERE id = $3', [$net, $vat, $order['id']]);

        $itemGroup = self::one("SELECT box4 FROM grupper WHERE art = 'VG' AND kodenr = $1 AND fiscal_year = $2", [$item['gruppe'], self::$regnaar]);
        $salesAccount = (int)$itemGroup['box4'];
        [, $vatAccount] = self::$fx->vatSalesAccount();
        $receivableAccount = self::$fx->debtorCollectiveAccount();

        $out = $this->runChildJson('run_order_invoice.php', ['invoice', $order['id'], CharacterizationEnv::testDb()]);

        self::assertSame('OK', $out['bogfor'], 'the invoice is posted, not refused as out of balance');
        self::assertSame('4', (string)$out['status']);
        $postings = self::rows('SELECT kontonr, debet, kredit FROM transaktioner WHERE ordre_id = $1', [$order['id']]);
        $credit = static function (int $account) use ($postings): float {
            $amount = 0.0;
            foreach ($postings as $posting) {
                if ((int)$posting['kontonr'] === $account) {
                    $amount += (float)$posting['kredit'] - (float)$posting['debet'];
                }
            }
            return round($amount, 2);
        };
        self::assertEqualsWithDelta(self::sumOf($postings, 'debet'), self::sumOf($postings, 'kredit'), 0.005, 'the voucher balances');
        self::assertEqualsWithDelta($net, $credit($salesAccount), 0.005, 'revenue is the invoiced share');
        self::assertEqualsWithDelta($vat, $credit($vatAccount), 0.005, 'output VAT is 25 % of the invoiced share');
        self::assertEqualsWithDelta(-($net + $vat), $credit($receivableAccount), 0.005, 'the receivable is the header total');
        $open = self::one('SELECT amount FROM openpost WHERE refnr = $1', [$order['id']]);
        self::assertNotNull($open);
        self::assertEqualsWithDelta($net + $vat, (float)$open['amount'], 0.005);
    }
}
