<?php
// tests/characterization/kreditor/ModtagDeficitCostTest.test.php
//
// SST-1033 (review): a sale from negative stock writes a hole (batch_kob antal 0, ordre_id 0, negative rest) at an
// estimated cost. When the item's group later gets batch control, a receipt keeps its units on its own lot, and
// the holes that fit in what it received must still get the purchase invoice's price, because cost reports read
// it through batch_salg. Only the receipt's own lot is offered, oldest hole first, each must fit whole.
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

    public function test_an_earlier_lot_is_not_offered_the_hole_again(): void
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
        // The first lot now has 3 (for example after a credit note); it is not offered again at the next receipt.
        self::rows('UPDATE batch_kob SET rest = 3 WHERE id = $1', [$first['id']]);
        $this->receive($purchase['id'], 2);
        $this->postInvoice($purchase['id']);

        $after = self::one('SELECT ordre_id, rest, pris FROM batch_kob WHERE id = $1', [$hole['id']]);
        $this->assertSame(0, (int)$after['ordre_id'], 'the second receipt\'s 2 does not fit 3, and the first lot is not offered again');
        $this->assertEqualsWithDelta(-3.0, (float)$after['rest'], 0.001);
        $this->assertEqualsWithDelta(50.0, (float)$after['pris'], 0.001, 'so the sale keeps its estimate after the invoice');
        $lots = self::rows('SELECT rest FROM batch_kob WHERE linje_id = $1 AND id <> $2 ORDER BY id', [$line, $hole['id']]);
        $this->assertSame(['3.000', '2.000'], array_column($lots, 'rest'), 'both lots keep their units');
    }

    public function test_a_second_receipt_prices_another_hole_with_its_own_lot(): void
    {
        // Holes of 2 and 3. The first receipt of 2 ties the hole of 2; the second receipt of 3 must still tie the 3.
        $item = self::$fx->item(['beholdning' => 0.0, 'kostpris' => 50.00]);
        $first = self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => 2]]);
        $this->deliver($first['id'], 2);
        $second = self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => 3]]);
        $this->deliver($second['id'], 3);
        [$hole2, $hole3] = self::batches($item);
        $this->assertEqualsWithDelta(-2.0, (float)$hole2['rest'], 0.001);
        $this->assertEqualsWithDelta(-3.0, (float)$hole3['rest'], 0.001);

        self::giveBatchControl($item);
        $purchase = self::$fx->creditorOrder(self::$fx->creditor(), [['item' => $item, 'antal' => 5, 'pris' => 75.00]], ['momssats' => 0]);
        $line = self::lineId($purchase['id']);
        self::rows("UPDATE ordrelinjer SET batch_batch_no = 'T1033', batch_due_date = current_date + 60 WHERE id = $1", [$line]);
        $this->receive($purchase['id'], 2);
        $this->assertSame($line, (int)self::one('SELECT linje_id FROM batch_kob WHERE id = $1', [$hole2['id']])['linje_id'], 'the first lot ties the hole of 2');
        $this->assertSame(0, (int)self::one('SELECT ordre_id FROM batch_kob WHERE id = $1', [$hole3['id']])['ordre_id'], 'but not the hole of 3');
        $this->receive($purchase['id'], 3);
        $this->postInvoice($purchase['id']);

        foreach ([$hole2, $hole3] as $hole) {
            $after = self::one('SELECT linje_id, rest, pris FROM batch_kob WHERE id = $1', [$hole['id']]);
            $this->assertSame($line, (int)$after['linje_id']);
            $this->assertEqualsWithDelta((float)$hole['rest'], (float)$after['rest'], 0.001, 'no units moved');
            $this->assertEqualsWithDelta(75.0, (float)$after['pris'], 0.001, 'priced by the invoice');
        }
        $lots = self::rows('SELECT rest FROM batch_kob WHERE linje_id = $1 AND antal <> 0 ORDER BY id', [$line]);
        $this->assertSame(['2.000', '3.000'], array_column($lots, 'rest'), 'both lots keep their units');
    }

    /**
     * Sells 3 from zero stock (a hole of -3), then on a purchase order with lines A and B receives 2 on A, empties that
     * lot, gives line B a negative rest (as a delivery made before its goods arrive leaves it) and receives 3 more on A.
     *
     * @return array{hole: array<string,string>, line: int, lots: list<array<string,string>>}
     */
    private function exhaustedFirstLotWithStepA(bool $batch): array
    {
        $item = self::$fx->item(['beholdning' => 0.0, 'kostpris' => 50.00]);
        $sale = self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => 3]]);
        $this->deliver($sale['id'], 3);
        $hole = self::batches($item)[0];
        if ($batch) {
            self::giveBatchControl($item);
        }
        $purchase = self::$fx->creditorOrder(self::$fx->creditor(), [
            ['item' => $item, 'antal' => 5, 'pris' => 75.00],
            ['item' => $item, 'antal' => 1, 'pris' => 75.00],
        ], ['momssats' => 0]);
        [$lineA, $lineB] = array_map('intval', array_column(self::rows('SELECT id FROM ordrelinjer WHERE ordre_id = $1 ORDER BY posnr', [$purchase['id']]), 'id'));
        self::rows("UPDATE ordrelinjer SET batch_batch_no = 'T1033', batch_due_date = current_date + 60 WHERE ordre_id = $1", [$purchase['id']]);
        $receiveA = function (float $qty) use ($purchase, $lineA): void {
            self::rows('UPDATE ordrelinjer SET leveres = CASE WHEN id = $1 THEN $2::numeric ELSE 0 END WHERE ordre_id = $3', [$lineA, $qty, $purchase['id']]);
            self::runChild('run_modtag_page.php', [$purchase['id'], CharacterizationEnv::sessionId()]);
        };
        $receiveA(2);
        $this->assertSame(0, (int)self::one('SELECT ordre_id FROM batch_kob WHERE id = $1', [$hole['id']])['ordre_id'], '2 does not fit 3');
        self::rows('UPDATE batch_kob SET rest = 0 WHERE linje_id = $1', [$lineA]);
        self::rows("INSERT INTO batch_kob (vare_id, linje_id, ordre_id, kobsdate, antal, rest, lager) VALUES ($1, $2, $3, current_date, 1, -1, 1)",
            [$item['id'], $lineB, $purchase['id']]);
        $receiveA(3);
        return [
            'hole' => self::one('SELECT ordre_id, linje_id, antal, rest FROM batch_kob WHERE id = $1', [$hole['id']]),
            'line' => $lineA,
            'lots' => self::rows('SELECT antal, rest FROM batch_kob WHERE linje_id = $1 AND id <> $2 ORDER BY id', [$lineA, $hole['id']]),
        ];
    }

    public function test_without_batch_control_an_exhausted_first_lot_takes_step_a_and_the_next_lot_fills_the_hole(): void
    {
        // The old receipt branch, unchanged for items without batch control: it reads rest '0.000' for the empty lot,
        // which PHP takes as true, so that lot runs step a and the new lot then fills the hole.
        $r = $this->exhaustedFirstLotWithStepA(false);
        $this->assertSame($r['line'], (int)$r['hole']['linje_id'], 'the hole is filled from line A');
        $this->assertEqualsWithDelta(3.0, (float)$r['hole']['antal'], 0.001);
        $this->assertEqualsWithDelta(0.0, (float)$r['hole']['rest'], 0.001);
    }

    public function test_with_batch_control_nothing_is_tied_while_another_line_of_the_order_has_negative_rest(): void
    {
        $r = $this->exhaustedFirstLotWithStepA(true);
        $this->assertSame(0, (int)$r['hole']['ordre_id'], 'line B has negative rest, so the receipt ties nothing');
        $this->assertEqualsWithDelta(-3.0, (float)$r['hole']['rest'], 0.001);
        $this->assertSame(['3.000'], array_column(array_slice($r['lots'], -1), 'rest'), 'the new lot keeps its 3');
    }

    public function test_a_sale_made_before_the_next_receipt_never_takes_the_tied_hole_as_its_lot(): void
    {
        // A hole of 2 is tied to the purchase line by the first receipt of 3. The lot is then sold out, and a sale of 1
        // is reserved against the purchase line (as the batch window does when the goods are on order), delivered and
        // invoiced before the next receipt. batch_salg() must find a real lot or a placeholder on the line, not the hole,
        // because the next receipt writes its quantity into that row through the reservation.
        $item = self::$fx->item(['beholdning' => 0.0, 'kostpris' => 50.00]);
        $first = self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => 2]]);
        $this->deliver($first['id'], 2);
        $hole = self::batches($item)[0];

        self::giveBatchControl($item);
        $purchase = self::$fx->creditorOrder(self::$fx->creditor(), [['item' => $item, 'antal' => 5, 'pris' => 75.00]], ['momssats' => 0]);
        $line = self::lineId($purchase['id']);
        self::rows("UPDATE ordrelinjer SET batch_batch_no = 'T1033', batch_due_date = current_date + 60 WHERE id = $1", [$line]);
        $this->receive($purchase['id'], 3);
        $lot = self::one('SELECT id FROM batch_kob WHERE linje_id = $1 AND antal <> 0', [$line]);
        $this->assertSame($line, (int)self::one('SELECT linje_id FROM batch_kob WHERE id = $1', [$hole['id']])['linje_id'], 'the hole is tied');

        $soldOut = self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => 3]]);
        $this->deliver($soldOut['id'], 3);
        $this->assertEqualsWithDelta(0.0, (float)self::one('SELECT rest FROM batch_kob WHERE id = $1', [$lot['id']])['rest'], 0.001, 'lot sold out');

        $ahead = self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => 1]]);
        $aheadLine = self::lineId($ahead['id']);
        self::rows('INSERT INTO reservation (linje_id, vare_id, batch_salg_id, antal, lager) VALUES ($1, $2, $3, 1, 1)', [$line, $item['id'], -$aheadLine]);
        // The lookup has no order by and goes through the vare_id index, whose entries follow the rows' place on disk.
        // Moving the lot row (two updates of an indexed column) puts it after the hole, so the lookup meets the hole
        // first, as it can on a live database.
        self::rows('UPDATE batch_kob SET vare_id = -vare_id WHERE id = $1', [$lot['id']]);
        self::rows('UPDATE batch_kob SET vare_id = -vare_id WHERE id = $1', [$lot['id']]);
        self::runChild('run_order_invoice.php', ['invoice', $ahead['id'], CharacterizationEnv::testDb()]);
        $aheadRow = self::one('SELECT batch_kob_id FROM batch_salg WHERE linje_id = $1', [$aheadLine]);
        $this->assertNotNull($aheadRow, 'the sale made before the goods arrived was delivered');
        $this->assertNotSame((int)$hole['id'], (int)$aheadRow['batch_kob_id'], 'its lot is not the tied hole');

        $this->receive($purchase['id'], 2);
        $after = self::one('SELECT ordre_id, linje_id, antal, rest FROM batch_kob WHERE id = $1', [$hole['id']]);
        $this->assertSame($line, (int)$after['linje_id']);
        $this->assertEqualsWithDelta(0.0, (float)$after['antal'], 0.001, 'the next receipt did not write into the hole');
        $this->assertEqualsWithDelta(-2.0, (float)$after['rest'], 0.001);
        $holeSale = self::one('SELECT batch_kob_id FROM batch_salg WHERE linje_id = $1', [self::lineId($first['id'])]);
        $this->assertSame((int)$hole['id'], (int)$holeSale['batch_kob_id'], 'the first sale still points to the hole');
        $this->postInvoice($purchase['id']);
        $this->assertEqualsWithDelta(75.0, (float)self::one('SELECT pris FROM batch_kob WHERE id = $1', [$hole['id']])['pris'], 0.001);
    }

    public function test_a_sale_before_the_first_receipt_gets_a_placeholder_lot_that_the_receipt_fills(): void
    {
        // No row on the purchase line yet: batch_salg() inserts a placeholder (antal NULL) with the purchase line's
        // warehouse and variant, reads it back through the same filter, and the receipt then turns it into the lot.
        $item = self::$fx->item(['beholdning' => 0.0, 'kostpris' => 50.00]);
        self::giveBatchControl($item);
        $purchase = self::$fx->creditorOrder(self::$fx->creditor(), [['item' => $item, 'antal' => 3, 'pris' => 75.00]], ['momssats' => 0]);
        $line = self::lineId($purchase['id']);
        self::rows("UPDATE ordrelinjer SET batch_batch_no = 'T1033', batch_due_date = current_date + 60 WHERE id = $1", [$line]);

        $ahead = self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => 1]]);
        $aheadLine = self::lineId($ahead['id']);
        self::rows('INSERT INTO reservation (linje_id, vare_id, batch_salg_id, antal, lager) VALUES ($1, $2, $3, 1, 1)', [$line, $item['id'], -$aheadLine]);
        $res = self::runChild('run_order_invoice.php', ['invoice', $ahead['id'], CharacterizationEnv::testDb()]);
        $placeholder = self::one('SELECT id, antal, pris, lager, variant_id FROM batch_kob WHERE linje_id = $1', [$line]);
        $this->assertNotNull($placeholder, "batch_salg() wrote a placeholder on the purchase line\n" . $res['stdout']);
        $this->assertNull($placeholder['antal']);
        $this->assertEqualsWithDelta(75.0, (float)$placeholder['pris'], 0.001, 'at the purchase line price');
        $this->assertSame('1', (string)$placeholder['lager']);
        $this->assertSame('0', (string)$placeholder['variant_id'], 'the purchase line has no variant');
        $sold = self::one('SELECT batch_kob_id FROM batch_salg WHERE linje_id = $1', [$aheadLine]);
        $this->assertSame((int)$placeholder['id'], (int)$sold['batch_kob_id'], 'and found it again through the filter');

        $this->receive($purchase['id'], 3);
        $lot = self::one('SELECT antal, rest, batch_no FROM batch_kob WHERE id = $1', [$placeholder['id']]);
        $this->assertEqualsWithDelta(3.0, (float)$lot['antal'], 0.001, 'the receipt turned the placeholder into the lot');
        $this->assertEqualsWithDelta(2.0, (float)$lot['rest'], 0.001, 'less the unit sold before it arrived');
        $this->assertSame('T1033', $lot['batch_no']);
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
