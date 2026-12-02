<?php
// tests/characterization/kreditor/ModtagDeficitCostTest.test.php
//
// SST-1033 (review): a sale from negative stock writes a hole (batch_kob antal 0, ordre_id 0, negative rest) at an
// estimated cost. When the item's group later gets batch control, a receipt keeps its units on its own lot, and
// the hole must still get the purchase invoice's price, because cost reports read it through batch_salg.
// Runs the real pages: delivery (levering), kreditor/modtag.php and kreditor/bogfor.php.
//
// Requires the PostgreSQL test stack - skips cleanly otherwise.
//
// History:
// 20261202 CL/MMR SST-1033 Created.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class ModtagDeficitCostTest extends CharacterizationTestCase
{
    private function deliver(int $orderId, float $qty): void
    {
        $this->runChildJson('run_order_lifecycle.php', ['deliver', $orderId, $qty, CharacterizationEnv::testDb()]);
    }

    private function receive(int $orderId, float $qty): void
    {
        self::rows('UPDATE ordrelinjer SET leveres = $1 WHERE ordre_id = $2 AND vare_id > 0', [$qty, $orderId]);
        self::runChild('run_modtag_page.php', [$orderId, CharacterizationEnv::sessionId()]);
    }

    private function postInvoice(int $orderId): void
    {
        // The order form saves projekt as '' and kreditor/bogfor.php posts the lines per projekt with projekt='...'.
        self::rows("UPDATE ordrer SET fakturanr = 'SST1033-' || id WHERE id = $1", [$orderId]);
        self::rows("UPDATE ordrelinjer SET projekt = '' WHERE ordre_id = $1 AND projekt IS NULL", [$orderId]);
        $res = self::runChild('run_kreditor_bogfor_page.php', [$orderId, CharacterizationEnv::sessionId()]);
        $status = self::one('SELECT status FROM ordrer WHERE id = $1', [$orderId]);
        $this->assertSame(4, (int)$status['status'], "the purchase invoice is posted\n" . $res['stdout'] . $res['stderr']);
    }

    private static function lineId(int $orderId): int
    {
        return (int)self::one('SELECT id FROM ordrelinjer WHERE ordre_id = $1 AND vare_id > 0', [$orderId])['id'];
    }

    /** Moves the item to a copy of its group with batch control on (box9), as when a group gets batch control later. */
    private static function giveBatchControl(array $item): void
    {
        $cols = array_column(self::rows(
            "SELECT column_name FROM information_schema.columns
             WHERE table_name = 'grupper' AND column_name NOT IN ('id', 'kodenr', 'box9') ORDER BY ordinal_position"
        ), 'column_name');
        $list = implode(', ', $cols);
        $next = (int)self::one("SELECT max(kodenr) + 1 AS k FROM grupper WHERE art = 'VG'")['k'];
        self::rows(
            "INSERT INTO grupper ($list, kodenr, box9)
             SELECT $list, $1, 'on' FROM grupper WHERE art = 'VG' AND kodenr = $2 AND fiscal_year = $3",
            [$next, $item['gruppe'], self::$regnaar]
        );
        self::rows('UPDATE varer SET gruppe = $1 WHERE id = $2', [$next, $item['id']]);
    }

    /** @return list<array<string,string>> */
    private static function batches(array $item): array
    {
        return self::rows('SELECT id, ordre_id, linje_id, antal, rest, pris FROM batch_kob WHERE vare_id = $1 ORDER BY id', [$item['id']]);
    }

    /** The sale's cost as finans/provisionsrapport.php reads it: batch_salg.antal times batch_kob.pris. */
    private static function saleCost(int $saleLineId): float
    {
        $r = self::one(
            'SELECT coalesce(sum(bs.antal * bk.pris), 0) AS cost FROM batch_salg bs JOIN batch_kob bk ON bk.id = bs.batch_kob_id
             WHERE bs.linje_id = $1',
            [$saleLineId]
        );
        return (float)$r['cost'];
    }

    public function test_a_batch_receipt_keeps_its_units_and_the_invoice_prices_the_earlier_deficit_sale(): void
    {
        $item = self::$fx->item(['beholdning' => 0.0, 'kostpris' => 50.00]);
        $sale = self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => 2]]);
        $this->deliver($sale['id'], 2);
        $hole = self::batches($item)[0];
        $this->assertEqualsWithDelta(-2.0, (float)$hole['rest'], 0.001, 'the sale left a hole');
        $this->assertEqualsWithDelta(50.0, (float)$hole['pris'], 0.001, 'at the estimated cost');
        $this->assertEqualsWithDelta(100.0, self::saleCost(self::lineId($sale['id'])), 0.001);

        self::giveBatchControl($item);
        $purchase = self::$fx->creditorOrder(self::$fx->creditor(), [['item' => $item, 'antal' => 3, 'pris' => 75.00]], ['momssats' => 0]);
        $purchaseLine = self::lineId($purchase['id']);
        self::rows("UPDATE ordrelinjer SET batch_batch_no = 'T1033', batch_due_date = current_date + 60 WHERE id = $1", [$purchaseLine]);
        $this->receive($purchase['id'], 3);

        $rows = self::rows('SELECT id, antal, rest FROM batch_kob WHERE linje_id = $1 ORDER BY id', [$purchaseLine]);
        $lot = self::one('SELECT id, antal, rest, batch_no FROM batch_kob WHERE linje_id = $1 AND id <> $2', [$purchaseLine, $hole['id']]);
        $this->assertSame('T1033', $lot['batch_no']);
        $this->assertEqualsWithDelta(3.0, (float)$lot['antal'], 0.001, 'the lot keeps the received quantity');
        $this->assertEqualsWithDelta(3.0, (float)$lot['rest'], 0.001, 'and all of it is available');
        $tied = self::one('SELECT ordre_id, linje_id, antal, rest FROM batch_kob WHERE id = $1', [$hole['id']]);
        $this->assertSame($purchase['id'], (int)$tied['ordre_id'], 'the hole is tied to the purchase order');
        $this->assertSame($purchaseLine, (int)$tied['linje_id'], 'and to its line');
        $this->assertEqualsWithDelta(0.0, (float)$tied['antal'], 0.001, 'without taking units');
        $this->assertEqualsWithDelta(-2.0, (float)$tied['rest'], 0.001, 'its rest stays negative');
        $this->assertCount(2, $rows);

        $this->postInvoice($purchase['id']);
        $this->assertEqualsWithDelta(75.0, (float)self::one('SELECT pris FROM batch_kob WHERE id = $1', [$hole['id']])['pris'], 0.001,
            'the hole has the invoice price');
        $this->assertEqualsWithDelta(150.0, self::saleCost(self::lineId($sale['id'])), 0.001, 'so the earlier sale costs 2 x 75');

        $next = self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => 3]]);
        $this->deliver($next['id'], 3);
        $sold = self::rows('SELECT batch_kob_id, antal FROM batch_salg WHERE linje_id = $1', [self::lineId($next['id'])]);
        $this->assertCount(1, $sold, 'all three come from one lot');
        $this->assertSame((int)$lot['id'], (int)$sold[0]['batch_kob_id']);
        $this->assertEqualsWithDelta(3.0, (float)$sold[0]['antal'], 0.001, 'the next delivery gets all three units');
    }

    public function test_two_partial_receipts_do_not_pool_their_lots_for_a_hole(): void
    {
        // The old receipt code tried each lot on its own: neither 2 fits a hole of 3, so it stayed at its estimate.
        $item = self::$fx->item(['beholdning' => 0.0, 'kostpris' => 50.00]);
        $sale = self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => 3]]);
        $this->deliver($sale['id'], 3);
        $hole = self::batches($item)[0];

        self::giveBatchControl($item);
        $purchase = self::$fx->creditorOrder(self::$fx->creditor(), [['item' => $item, 'antal' => 4, 'pris' => 75.00]], ['momssats' => 0]);
        self::rows("UPDATE ordrelinjer SET batch_batch_no = 'T1033', batch_due_date = current_date + 60 WHERE id = $1", [self::lineId($purchase['id'])]);
        $this->receive($purchase['id'], 2);
        $this->receive($purchase['id'], 2);
        $lots = self::rows('SELECT antal, rest FROM batch_kob WHERE linje_id = $1 AND id <> $2 ORDER BY id', [self::lineId($purchase['id']), $hole['id']]);
        $this->assertSame([['antal' => '2.000', 'rest' => '2.000'], ['antal' => '2.000', 'rest' => '2.000']], $lots, 'two lots, each with its own units');
        $this->postInvoice($purchase['id']);

        $after = self::one('SELECT ordre_id, rest, pris FROM batch_kob WHERE id = $1', [$hole['id']]);
        $this->assertSame(0, (int)$after['ordre_id'], 'the hole is not tied');
        $this->assertEqualsWithDelta(-3.0, (float)$after['rest'], 0.001);
        $this->assertEqualsWithDelta(50.0, (float)$after['pris'], 0.001, 'and keeps its estimate, as before the change');
    }

    public function test_an_earlier_lot_that_later_fits_the_hole_still_prices_it(): void
    {
        $item = self::$fx->item(['beholdning' => 0.0, 'kostpris' => 50.00]);
        $sale = self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => 3]]);
        $this->deliver($sale['id'], 3);
        $hole = self::batches($item)[0];

        self::giveBatchControl($item);
        $purchase = self::$fx->creditorOrder(self::$fx->creditor(), [['item' => $item, 'antal' => 4, 'pris' => 75.00]], ['momssats' => 0]);
        $line = self::lineId($purchase['id']);
        self::rows("UPDATE ordrelinjer SET batch_batch_no = 'T1033', batch_due_date = current_date + 60 WHERE id = $1", [$line]);
        $this->receive($purchase['id'], 2);
        $first = self::one('SELECT id, rest FROM batch_kob WHERE linje_id = $1 AND id <> $2', [$line, $hole['id']]);
        $this->assertEqualsWithDelta(2.0, (float)$first['rest'], 0.001);
        $this->assertSame(0, (int)self::one('SELECT ordre_id FROM batch_kob WHERE id = $1', [$hole['id']])['ordre_id'], '2 does not fit 3');
        // The first lot gets a unit back, as a credit note on a sale from it would do; it now fits the hole of 3.
        self::rows('UPDATE batch_kob SET rest = 3 WHERE id = $1', [$first['id']]);
        $this->receive($purchase['id'], 2);
        $this->postInvoice($purchase['id']);

        $after = self::one('SELECT ordre_id, linje_id, rest, pris FROM batch_kob WHERE id = $1', [$hole['id']]);
        $this->assertSame($line, (int)$after['linje_id'], 'the earlier lot ties the hole, as the old receipt code did');
        $this->assertEqualsWithDelta(-3.0, (float)$after['rest'], 0.001, 'without taking units');
        $this->assertEqualsWithDelta(75.0, (float)$after['pris'], 0.001, 'so the invoice prices it');
        $lots = self::rows('SELECT rest FROM batch_kob WHERE linje_id = $1 AND id <> $2 ORDER BY id', [$line, $hole['id']]);
        $this->assertSame(['3.000', '2.000'], array_column($lots, 'rest'), 'both lots keep their units');
    }

    public function test_a_hole_bigger_than_the_receipt_stays_at_its_estimate(): void
    {
        $item = self::$fx->item(['beholdning' => 0.0, 'kostpris' => 50.00]);
        $sale = self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => 4]]);
        $this->deliver($sale['id'], 4);
        $hole = self::batches($item)[0];

        self::giveBatchControl($item);
        $purchase = self::$fx->creditorOrder(self::$fx->creditor(), [['item' => $item, 'antal' => 3, 'pris' => 75.00]], ['momssats' => 0]);
        self::rows("UPDATE ordrelinjer SET batch_batch_no = 'T1033', batch_due_date = current_date + 60 WHERE id = $1", [self::lineId($purchase['id'])]);
        $this->receive($purchase['id'], 3);
        $lot = self::one('SELECT antal, rest FROM batch_kob WHERE linje_id = $1 AND id <> $2', [self::lineId($purchase['id']), $hole['id']]);
        $this->assertEqualsWithDelta(3.0, (float)$lot['rest'], 0.001, 'the receipt ran and the lot keeps its units');
        $this->postInvoice($purchase['id']);

        $after = self::one('SELECT ordre_id, linje_id, rest, pris FROM batch_kob WHERE id = $1', [$hole['id']]);
        $this->assertSame(0, (int)$after['ordre_id'], 'as before the change, a hole the receipt cannot fill is not tied');
        $this->assertEqualsWithDelta(-4.0, (float)$after['rest'], 0.001);
        $this->assertEqualsWithDelta(50.0, (float)$after['pris'], 0.001);
    }
}
