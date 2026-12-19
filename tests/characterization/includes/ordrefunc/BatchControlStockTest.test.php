<?php
// tests/characterization/includes/ordrefunc/BatchControlStockTest.test.php
//
// SST-960: an item with batch control (the item group's box9) is counted once in lagerstatus when it is
// delivered or returned. linjeopdat() updates lagerstatus itself; batch_salg_lev() and krediter() used to
// do it again. After a sale and after a credit note, the item card, the stock status and the batches agree.
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261110 CL/MJ SST-960 Created.
// 20261110 CL/MJ SST-924 Returns typed by hand and "Opret som indkøb" go back on a batch of the same item.
// 20261111 CL/MJ SST-924 A typed return passes over the batch of a purchase that is not received yet.
// 20261111 CL/MJ SST-960 The session id comes from CharacterizationEnv::sessionId(), as master's test database now gives one per run.
// 20261112 CL/MJ SST-924 A credit note against a sale from a batch not received yet; "Opret som indkøb" names the new batch (CodeRabbit).
// 20261215 CL/MJ SST-883 A credit note against a sale from a warehouse taken out of use goes back on a batch in the warehouse it is posted to (CodeRabbit).
// 20261217 CL/MMR SST-1004 A delivery from a batch in another warehouse than the line's takes the stock off the batch's warehouse in lagerstatus.
//                 A credit note against such a sale puts it back there, and an account without warehouses is left as it was (Codex).
//                 A batch of another variant than the line's moves nothing (Codex).

require_once __DIR__ . '/../../support/CharacterizationTestCase.php';

final class BatchControlStockTest extends CharacterizationTestCase
{
    /** An item group with stock and batch control, copied from the fixture's stock group. */
    private static int $batchGroup = 0;

    private function deliver(int $orderId, float $qty): array
    {
        return $this->runChildJson('run_order_lifecycle.php', ['deliver', $orderId, $qty, CharacterizationEnv::testDb()]);
    }

    /** Receives the purchase with a batch number on each line, as batch control asks for. */
    private function receive(int $orderId, float $qty): void
    {
        self::rows("UPDATE ordrelinjer SET leveres = $1, batch_batch_no = 'BATCH-' || id WHERE ordre_id = $2 AND vare_id > 0", [$qty, $orderId]);
        self::runChild('run_modtag_page.php', [$orderId, CharacterizationEnv::sessionId()]);
    }

    private static function lineId(int $orderId): int
    {
        return (int)self::one('SELECT id FROM ordrelinjer WHERE ordre_id = $1 AND vare_id > 0', [$orderId])['id'];
    }

    /** A stock item in an item group with batch control. */
    private function batchItem(): array
    {
        $item = self::$fx->item(['beholdning' => 0.0, 'kostpris' => 50.00]);
        if (self::$batchGroup === 0) {
            $from = self::one("SELECT * FROM grupper WHERE art = 'VG' AND kodenr::text = $1 AND fiscal_year = $2", [(string)$item['gruppe'], self::$regnaar]);
            unset($from['id']);
            $from['kodenr'] = (string)(9240 + random_int(0, 99));
            $from['beskrivelse'] = 'Batch-kontrol (test)';
            $from['box9'] = 'on';
            $cols = array_keys($from);
            $marks = implode(', ', array_map(fn (int $i): string => '$' . ($i + 1), array_keys($cols)));
            self::rows('INSERT INTO grupper (' . implode(', ', $cols) . ") VALUES ($marks)", array_values($from));
            self::$batchGroup = (int)$from['kodenr'];
        }
        self::rows('UPDATE varer SET gruppe = $1 WHERE id = $2', [self::$batchGroup, $item['id']]);
        $item['gruppe'] = self::$batchGroup;
        return $item;
    }

    /** Ten bought at 100 and $sold of them delivered to $debtor. */
    private function boughtAndSold(array $item, array $debtor, float $sold): array
    {
        $purchase = self::$fx->creditorOrder(self::$fx->creditor(), [['item' => $item, 'antal' => 10, 'pris' => 100.00]]);
        $this->receive($purchase['id'], 10);
        $sale = self::$fx->order($debtor, [['item' => $item, 'antal' => $sold]]);
        $this->deliver($sale['id'], $sold);
        return ['sale' => $sale, 'batch' => self::rows('SELECT id, rest FROM batch_kob WHERE vare_id = $1 ORDER BY id', [$item['id']])[0]];
    }

    /** @return list<array<string,string>> */
    private static function batches(array $item): array
    {
        return self::rows('SELECT id, antal, rest, lager FROM batch_kob WHERE vare_id = $1 ORDER BY id', [$item['id']]);
    }

    private static function rest(int $batchId): float
    {
        return (float)self::one('SELECT rest FROM batch_kob WHERE id = $1', [$batchId])['rest'];
    }

    /** The item card, the stock status and the batches must give the same stock. */
    private function assertStockAgrees(array $item, float $expected): void
    {
        $card = (float)self::one('SELECT beholdning FROM varer WHERE id = $1', [$item['id']])['beholdning'];
        $status = (float)self::one('SELECT COALESCE(sum(beholdning), 0) AS b FROM lagerstatus WHERE vare_id = $1', [$item['id']])['b'];
        $rest = (float)self::one('SELECT COALESCE(sum(rest), 0) AS r FROM batch_kob WHERE vare_id = $1', [$item['id']])['r'];
        $this->assertEqualsWithDelta($expected, $card, 0.001, 'varer.beholdning');
        $this->assertEqualsWithDelta($expected, $status, 0.001, 'lagerstatus, counted once');
        $this->assertEqualsWithDelta($expected, $rest, 0.001, 'the sum of the batches\' rest');
    }

    private function manualReturn(array $debtor, array $item, float $qty): array
    {
        $return = self::$fx->order($debtor, [['item' => $item, 'antal' => -$qty]]);
        self::rows('UPDATE ordrelinjer SET kred_linje_id = 0 WHERE ordre_id = $1', [$return['id']]); # as debitor/ordre.php saves a typed line
        $this->deliver($return['id'], -$qty);
        return $return;
    }

    public function test_a_sale_is_counted_once_in_lagerstatus(): void
    {
        $item = $this->batchItem();

        $this->boughtAndSold($item, self::$fx->debtor(), 4);

        $this->assertStockAgrees($item, 6.0);
    }

    public function test_a_manual_return_goes_back_on_the_batch_the_item_was_sold_from(): void
    {
        $debtor = self::$fx->debtor();
        $item = $this->batchItem();
        ['batch' => $batch] = $this->boughtAndSold($item, $debtor, 4);
        $other = $this->batchItem();
        ['batch' => $otherBatch] = $this->boughtAndSold($other, self::$fx->debtor(), 3);

        $return = $this->manualReturn($debtor, $item, 2);

        $this->assertEqualsWithDelta(8.0, self::rest((int)$batch['id']), 0.001, 'six left plus the two returned');
        $this->assertEqualsWithDelta(7.0, self::rest((int)$otherBatch['id']), 0.001, 'another item\'s batch is not touched');
        $row = self::one('SELECT batch_kob_id, antal FROM batch_salg WHERE linje_id = $1', [self::lineId($return['id'])]);
        $this->assertSame((int)$batch['id'], (int)$row['batch_kob_id'], 'the return row names the batch');
        $this->assertEqualsWithDelta(-2.0, (float)$row['antal'], 0.001);
        $this->assertStockAgrees($item, 8.0);
    }

    /** What MEDSHOP hit: a delivery row elsewhere with linje_id 0 and no batch stopped the delivery. */
    public function test_a_manual_return_is_delivered_when_rows_without_a_line_or_batch_exist(): void
    {
        $debtor = self::$fx->debtor();
        $item = $this->batchItem();
        ['batch' => $batch] = $this->boughtAndSold($item, $debtor, 4);
        $stray = self::$fx->item();
        self::rows("INSERT INTO batch_salg (batch_kob_id, vare_id, linje_id, salgsdate, ordre_id, antal) VALUES (0, $1, 0, now(), 0, 1)", [$stray['id']]);

        $return = $this->manualReturn($debtor, $item, 2);

        $this->assertNotNull(self::one('SELECT id FROM batch_salg WHERE linje_id = $1', [self::lineId($return['id'])]), 'the return is delivered');
        $this->assertEqualsWithDelta(8.0, self::rest((int)$batch['id']), 0.001);
        $this->assertStockAgrees($item, 8.0);
    }

    public function test_a_manual_return_of_an_item_never_sold_to_the_customer_uses_the_items_latest_batch(): void
    {
        $item = $this->batchItem();
        ['batch' => $batch] = $this->boughtAndSold($item, self::$fx->debtor(), 4);

        $this->manualReturn(self::$fx->debtor(), $item, 2);

        $this->assertEqualsWithDelta(8.0, self::rest((int)$batch['id']), 0.001);
        $this->assertCount(1, self::batches($item), 'no new batch');
        $this->assertStockAgrees($item, 8.0);
    }

    /** A sale before the purchase is received leaves a batch with rest NULL; a return put there would be lost. */
    public function test_a_manual_return_passes_over_the_batch_of_a_purchase_not_received_yet(): void
    {
        $item = $this->batchItem();
        ['batch' => $batch] = $this->boughtAndSold($item, self::$fx->debtor(), 4);
        self::rows(
            'INSERT INTO batch_kob (linje_id, vare_id, ordre_id, pris, lager, variant_id) SELECT 0, vare_id, 0, 100, lager, 0 FROM batch_kob WHERE id = $1',
            [$batch['id']]
        );

        $this->manualReturn(self::$fx->debtor(), $item, 2);

        $this->assertEqualsWithDelta(8.0, self::rest((int)$batch['id']), 0.001, 'back on the received batch');
        $this->assertCount(2, self::batches($item), 'no new batch');
    }

    /** A batch saved without a warehouse (older data, stock regulation) counts as the main warehouse's. */
    public function test_a_manual_return_finds_a_batch_saved_without_a_warehouse(): void
    {
        $debtor = self::$fx->debtor();
        $item = $this->batchItem();
        ['batch' => $batch] = $this->boughtAndSold($item, $debtor, 4);
        self::rows('UPDATE batch_kob SET lager = NULL WHERE id = $1', [$batch['id']]);

        $this->manualReturn($debtor, $item, 2);

        $this->assertEqualsWithDelta(8.0, self::rest((int)$batch['id']), 0.001);
        $this->assertCount(1, self::batches($item), 'no new batch');
    }

    public function test_a_manual_return_of_an_item_without_batches_gets_a_new_batch(): void
    {
        $item = $this->batchItem();

        $return = $this->manualReturn(self::$fx->debtor(), $item, 2);

        $batches = self::batches($item);
        $this->assertCount(1, $batches, 'a batch for the returned units');
        $this->assertEqualsWithDelta(2.0, (float)$batches[0]['rest'], 0.001);
        $row = self::one('SELECT batch_kob_id FROM batch_salg WHERE linje_id = $1', [self::lineId($return['id'])]);
        $this->assertSame((int)$batches[0]['id'], (int)$row['batch_kob_id']);
        $this->assertStockAgrees($item, 2.0);
    }

    /** "Opret som indkøb" in the batch window (kred_linje_id -1): the return becomes a batch of its own. */
    public function test_a_return_booked_as_a_purchase_in_the_batch_window_gets_a_new_batch(): void
    {
        $debtor = self::$fx->debtor();
        $item = $this->batchItem();
        ['batch' => $batch] = $this->boughtAndSold($item, $debtor, 4);
        $return = self::$fx->order($debtor, [['item' => $item, 'antal' => -2]]);
        self::rows('UPDATE ordrelinjer SET kred_linje_id = -1 WHERE ordre_id = $1', [$return['id']]);

        $this->deliver($return['id'], -2);

        $this->assertEqualsWithDelta(6.0, self::rest((int)$batch['id']), 0.001, 'the sold batch is left alone');
        $batches = self::batches($item);
        $this->assertCount(2, $batches);
        $row = self::one('SELECT batch_kob_id FROM batch_salg WHERE linje_id = $1', [self::lineId($return['id'])]);
        $this->assertSame((int)$batches[1]['id'], (int)$row['batch_kob_id'], 'the return row names the new batch');
        $this->assertStockAgrees($item, 8.0);
    }

    /** A credit note against the sale line (Kreditér, or the sale chosen in the batch window). */
    public function test_a_credit_note_puts_the_units_back_and_counts_them_once(): void
    {
        $debtor = self::$fx->debtor();
        $item = $this->batchItem();
        ['sale' => $sale, 'batch' => $batch] = $this->boughtAndSold($item, $debtor, 4);
        $note = self::$fx->order($debtor, [['item' => $item, 'antal' => -2]], ['art' => 'DK']);
        self::rows('UPDATE ordrelinjer SET kred_linje_id = $1 WHERE ordre_id = $2', [self::lineId($sale['id']), $note['id']]);

        $this->deliver($note['id'], -2);

        $this->assertEqualsWithDelta(8.0, self::rest((int)$batch['id']), 0.001);
        $this->assertStockAgrees($item, 8.0);
    }

    /** The sale took units from a purchase not received yet (rest NULL); the credit note goes on a received batch. */
    public function test_a_credit_note_against_a_sale_from_a_batch_not_received_yet_takes_a_received_batch(): void
    {
        $debtor = self::$fx->debtor();
        $item = $this->batchItem();
        ['sale' => $sale, 'batch' => $batch] = $this->boughtAndSold($item, $debtor, 4);
        self::rows(
            'INSERT INTO batch_kob (linje_id, vare_id, ordre_id, pris, lager, variant_id) SELECT 0, vare_id, 0, 100, lager, 0 FROM batch_kob WHERE id = $1',
            [$batch['id']]
        );
        $pending = (int)self::one('SELECT max(id) AS id FROM batch_kob WHERE vare_id = $1', [$item['id']])['id'];
        self::rows('UPDATE batch_salg SET batch_kob_id = $1 WHERE linje_id = $2', [$pending, self::lineId($sale['id'])]);
        $note = self::$fx->order($debtor, [['item' => $item, 'antal' => -2]], ['art' => 'DK']);
        self::rows('UPDATE ordrelinjer SET kred_linje_id = $1 WHERE ordre_id = $2', [self::lineId($sale['id']), $note['id']]);

        $this->deliver($note['id'], -2);

        $this->assertEqualsWithDelta(8.0, self::rest((int)$batch['id']), 0.001, 'six left plus the two returned');
        $this->assertNull(self::one('SELECT rest FROM batch_kob WHERE id = $1', [$pending])['rest'], 'the batch not received yet is left alone');
        $row = self::one('SELECT batch_kob_id FROM batch_salg WHERE linje_id = $1', [self::lineId($note['id'])]);
        $this->assertSame((int)$batch['id'], (int)$row['batch_kob_id'], 'the return row names the received batch');
    }

    /**
     * SST-883: the sale came from warehouse 7, which has since been taken out of use. linjeopdat() posts the
     * credit note's stock to warehouse 1, so the units go back on the batch there, not on the one in warehouse 7.
     */
    public function test_a_credit_note_against_a_sale_from_a_removed_warehouse_takes_a_batch_in_the_warehouse_it_is_posted_to(): void
    {
        $debtor = self::$fx->debtor();
        $item = $this->batchItem();
        ['sale' => $sale, 'batch' => $batch] = $this->boughtAndSold($item, $debtor, 4);
        self::rows('UPDATE batch_kob SET lager = 7 WHERE id = $1', [$batch['id']]);
        self::rows('UPDATE batch_salg SET lager = 7 WHERE batch_kob_id = $1', [$batch['id']]);
        self::rows(
            'INSERT INTO batch_kob (linje_id, vare_id, ordre_id, antal, rest, pris, lager, variant_id) VALUES (0, $1, 0, 5, 5, 100, 1, 0)',
            [$item['id']]
        );
        $inOne = (int)self::one('SELECT max(id) AS id FROM batch_kob WHERE vare_id = $1', [$item['id']])['id'];
        $note = self::$fx->order($debtor, [['item' => $item, 'antal' => -2]], ['art' => 'DK']);
        self::rows('UPDATE ordrelinjer SET kred_linje_id = $1, lager = 7 WHERE ordre_id = $2', [self::lineId($sale['id']), $note['id']]);
        # Warehouse 1 is the only one left; 7 has no art='LG' row any more.
        self::rows("INSERT INTO grupper (beskrivelse, kodenr, art, box1, fiscal_year) VALUES ('Lager 1 (test)', '1', 'LG', '', $1)", [self::$regnaar]);

        try {
            $this->deliver($note['id'], -2);
        } finally {
            self::rows("DELETE FROM grupper WHERE art = 'LG' AND beskrivelse = 'Lager 1 (test)'");
        }

        $this->assertEqualsWithDelta(6.0, self::rest((int)$batch['id']), 0.001, 'the batch in the removed warehouse is left alone');
        $this->assertEqualsWithDelta(7.0, self::rest($inOne), 0.001, 'the batch in warehouse 1 takes the two back');
        $row = self::one('SELECT batch_kob_id, lager FROM batch_salg WHERE linje_id = $1', [self::lineId($note['id'])]);
        $this->assertSame($inOne, (int)$row['batch_kob_id'], 'the return row names the batch in warehouse 1');
        $this->assertSame(1, (int)$row['lager']);
    }

    /**
     * SST-1004: an item with batch control in two warehouses. Batch one holds 5 in warehouse 1, batch two
     * holds 4 in warehouse 2, and lagerstatus says the same. Warehouses 1 and 2 exist (art='LG') while
     * $test runs, which gets the item and the two batch ids. Without $defined the account has no warehouses.
     */
    private function inTwoWarehouses(callable $test, bool $defined = true): void
    {
        $item = $this->batchItem();
        self::rows('UPDATE varer SET beholdning = 9 WHERE id = $1', [$item['id']]);
        $batch = [];
        foreach ([1 => 5, 2 => 4] as $lager => $qty) {
            $batch[$lager] = (int)self::one(
                'INSERT INTO batch_kob (linje_id, vare_id, ordre_id, kobsdate, antal, rest, pris, lager, variant_id) VALUES (0, $1, 0, $2, $3, $3, 100, $4, 0) RETURNING id',
                [$item['id'], date('Y-m-d', strtotime($lager === 1 ? '-2 days' : '-1 day')), $qty, $lager]
            )['id'];
            self::rows('INSERT INTO lagerstatus (vare_id, variant_id, beholdning, lager) VALUES ($1, 0, $2, $3)', [$item['id'], $qty, $lager]);
            if ($defined) {
                self::rows("INSERT INTO grupper (beskrivelse, kodenr, art, box1, fiscal_year) VALUES ($1, $2, 'LG', '', $3)", ["Lager $lager (SST-1004 test)", $lager, self::$regnaar]);
            }
        }
        try {
            $test($item, $batch[1], $batch[2]);
        } finally {
            self::rows("DELETE FROM grupper WHERE art = 'LG' AND beskrivelse LIKE '% (SST-1004 test)'");
        }
    }

    /**
     * Gives the item variants: the stock and batch in warehouse 1 become variant A, those in warehouse 2
     * variant B, or A as well when $sameVariant. Returns the variant ids by warehouse.
     *
     * @return array<int,int>
     */
    private static function variantsByWarehouse(array $item, bool $sameVariant): array
    {
        $variant = [];
        foreach ([1 => 5, 2 => 4] as $lager => $qty) {
            if ($lager === 2 && $sameVariant) {
                $variant[2] = $variant[1];
                self::rows('UPDATE variant_varer SET variant_beholdning = 9 WHERE id = $1', [$variant[1]]);
            } else {
                $variant[$lager] = (int)self::one(
                    'INSERT INTO variant_varer (vare_id, variant_type, variant_beholdning, variant_stregkode, lager) VALUES ($1, 0, $2, $3, 0) RETURNING id',
                    [$item['id'], $qty, "SST1004-{$item['id']}-$lager"]
                )['id'];
            }
            foreach (['batch_kob', 'lagerstatus'] as $table) {
                self::rows("UPDATE $table SET variant_id = $1 WHERE vare_id = $2 AND lager = $3", [$variant[$lager], $item['id'], $lager]);
            }
        }
        return $variant;
    }

    private static function variantStockIn(array $item, int $variant, int $lager): ?float
    {
        $r = self::one('SELECT sum(beholdning) AS b FROM lagerstatus WHERE vare_id = $1 AND variant_id = $2 AND lager = $3', [$item['id'], $variant, $lager]);
        return $r['b'] === null ? null : (float)$r['b'];
    }

    /** A sale of $qty on warehouse 1, with $reserve as batch id => quantity picked in the batch window. */
    private function saleOnWarehouseOne(array $item, float $qty, array $reserve, int $variant = 0): int
    {
        $sale = self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => $qty]]);
        $line = self::lineId($sale['id']);
        self::rows('UPDATE ordrelinjer SET lager = 1, variant_id = $1 WHERE id = $2', [$variant, $line]);
        foreach ($reserve as $batchId => $antal) {
            # as debitor/batch.php saves it: the warehouse is the user's department's, 0 when it has none
            self::rows('INSERT INTO reservation (linje_id, vare_id, batch_kob_id, antal, lager) VALUES ($1, $2, $3, $4, 0)', [$line, $item['id'], $batchId, $antal]);
        }
        $this->deliver($sale['id'], $qty);
        return $sale['id'];
    }

    /** A credit note of $qty on warehouse 1 against the sale's line (Kreditér). */
    private function creditOnWarehouseOne(array $item, int $saleId, float $qty, int $variant = 0): void
    {
        $note = self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => -$qty]], ['art' => 'DK']);
        self::rows('UPDATE ordrelinjer SET kred_linje_id = $1, lager = 1, variant_id = $2 WHERE ordre_id = $3', [self::lineId($saleId), $variant, $note['id']]);
        $this->deliver($note['id'], -$qty);
    }

    private static function stockIn(array $item, int $lager): float
    {
        return (float)self::one('SELECT COALESCE(sum(beholdning), 0) AS b FROM lagerstatus WHERE vare_id = $1 AND lager = $2', [$item['id'], $lager])['b'];
    }

    public function test_a_delivery_from_a_batch_in_another_warehouse_takes_the_stock_off_that_warehouse(): void
    {
        $this->inTwoWarehouses(function (array $item, int $one, int $two): void {
            $this->saleOnWarehouseOne($item, 3, [$two => 3]);

            $this->assertEqualsWithDelta(5.0, self::rest($one), 0.001);
            $this->assertEqualsWithDelta(1.0, self::rest($two), 0.001, 'the batch in warehouse 2 was sold from');
            $this->assertEqualsWithDelta(5.0, self::stockIn($item, 1), 0.001, 'warehouse 1 still has its 5');
            $this->assertEqualsWithDelta(1.0, self::stockIn($item, 2), 0.001, 'warehouse 2 follows its batch');
            $this->assertStockAgrees($item, 6.0);
        });
    }

    public function test_a_delivery_from_batches_in_both_warehouses_takes_each_part_off_its_own_warehouse(): void
    {
        $this->inTwoWarehouses(function (array $item, int $one, int $two): void {
            $this->saleOnWarehouseOne($item, 4, [$one => 1, $two => 3]);

            $this->assertEqualsWithDelta(4.0, self::stockIn($item, 1), 0.001);
            $this->assertEqualsWithDelta(1.0, self::stockIn($item, 2), 0.001);
            $this->assertEqualsWithDelta(4.0, self::rest($one), 0.001);
            $this->assertEqualsWithDelta(1.0, self::rest($two), 0.001);
            $this->assertStockAgrees($item, 5.0);
        });
    }

    public function test_a_delivery_from_a_batch_in_the_lines_own_warehouse_is_as_after_sst_960(): void
    {
        $this->inTwoWarehouses(function (array $item, int $one, int $two): void {
            $this->saleOnWarehouseOne($item, 3, [$one => 3]);

            $this->assertEqualsWithDelta(2.0, self::stockIn($item, 1), 0.001);
            $this->assertEqualsWithDelta(4.0, self::stockIn($item, 2), 0.001, 'warehouse 2 is not touched');
            $this->assertEqualsWithDelta(2.0, self::rest($one), 0.001);
            $this->assertStockAgrees($item, 6.0);
        });
    }

    /** No batch picked: batch() reserves from every warehouse when the user's department has none. */
    public function test_an_automatic_reservation_in_another_warehouse_takes_the_stock_off_that_warehouse(): void
    {
        $this->inTwoWarehouses(function (array $item, int $one, int $two): void {
            self::rows('UPDATE batch_kob SET rest = 0 WHERE id = $1', [$one]);
            self::rows('UPDATE lagerstatus SET beholdning = 0 WHERE vare_id = $1 AND lager = 1', [$item['id']]);
            self::rows('UPDATE varer SET beholdning = 4 WHERE id = $1', [$item['id']]);

            $this->saleOnWarehouseOne($item, 3, []);

            $this->assertEqualsWithDelta(1.0, self::rest($two), 0.001, 'batch() picked the batch in warehouse 2');
            $this->assertEqualsWithDelta(0.0, self::stockIn($item, 1), 0.001, 'warehouse 1 does not go negative');
            $this->assertEqualsWithDelta(1.0, self::stockIn($item, 2), 0.001);
            $this->assertStockAgrees($item, 1.0);
        });
    }

    /** A batch in a warehouse that was taken out of use: the stock stays on the line's warehouse, as SST-883 posts it. */
    public function test_a_delivery_from_a_batch_in_a_removed_warehouse_leaves_the_stock_on_the_lines_warehouse(): void
    {
        $this->inTwoWarehouses(function (array $item, int $one, int $two): void {
            self::rows('UPDATE batch_kob SET lager = 7 WHERE id = $1', [$two]);
            self::rows('UPDATE lagerstatus SET lager = 7 WHERE vare_id = $1 AND lager = 2', [$item['id']]);

            $this->saleOnWarehouseOne($item, 3, [$two => 3]);

            $this->assertEqualsWithDelta(2.0, self::stockIn($item, 1), 0.001);
            $this->assertEqualsWithDelta(4.0, self::stockIn($item, 7), 0.001, 'nothing is posted to warehouse 7');
            $this->assertEqualsWithDelta(1.0, self::rest($two), 0.001);
        });
    }

    public function test_a_credit_note_against_a_sale_from_a_batch_in_another_warehouse_puts_the_stock_back_there(): void
    {
        $this->inTwoWarehouses(function (array $item, int $one, int $two): void {
            $sale = $this->saleOnWarehouseOne($item, 3, [$two => 3]);

            $this->creditOnWarehouseOne($item, $sale, 3);

            $this->assertEqualsWithDelta(5.0, self::rest($one), 0.001);
            $this->assertEqualsWithDelta(4.0, self::rest($two), 0.001, 'the batch in warehouse 2 takes the three back');
            $this->assertEqualsWithDelta(5.0, self::stockIn($item, 1), 0.001);
            $this->assertEqualsWithDelta(4.0, self::stockIn($item, 2), 0.001, 'warehouse 2 follows its batch');
            $this->assertStockAgrees($item, 9.0);
        });
    }

    public function test_a_partial_credit_note_against_a_sale_from_a_batch_in_another_warehouse_puts_the_part_back_there(): void
    {
        $this->inTwoWarehouses(function (array $item, int $one, int $two): void {
            $sale = $this->saleOnWarehouseOne($item, 3, [$two => 3]);

            $this->creditOnWarehouseOne($item, $sale, 1);

            $this->assertEqualsWithDelta(2.0, self::rest($two), 0.001);
            $this->assertEqualsWithDelta(5.0, self::stockIn($item, 1), 0.001);
            $this->assertEqualsWithDelta(2.0, self::stockIn($item, 2), 0.001);
            $this->assertStockAgrees($item, 7.0);
        });
    }

    /** No art='LG' rows: the stock stays on the line's warehouse, as before SST-1004. */
    public function test_an_account_without_warehouses_keeps_the_stock_on_the_lines_warehouse(): void
    {
        $this->inTwoWarehouses(function (array $item, int $one, int $two): void {
            $this->assertNull(self::one("SELECT id FROM grupper WHERE art = 'LG' LIMIT 1"), 'the template has no warehouses');

            $this->saleOnWarehouseOne($item, 3, [$two => 3]);

            $this->assertEqualsWithDelta(1.0, self::rest($two), 0.001);
            $this->assertEqualsWithDelta(2.0, self::stockIn($item, 1), 0.001);
            $this->assertEqualsWithDelta(4.0, self::stockIn($item, 2), 0.001);
        }, false);
    }

    /**
     * Variant A sold on warehouse 1 from variant B's batch in warehouse 2 (the batch window and batch() do
     * not filter on the variant): nothing moves, so A is not posted to a warehouse it was never in.
     */
    public function test_a_delivery_from_another_variants_batch_moves_nothing(): void
    {
        foreach (['automatic' => false, 'picked' => true] as $how => $picked) {
            $this->inTwoWarehouses(function (array $item, int $one, int $two) use ($how, $picked): void {
                $variant = self::variantsByWarehouse($item, false);
                self::rows('UPDATE batch_kob SET kobsdate = now() WHERE id = $1', [$one]); # batch() takes the oldest: B's

                $this->saleOnWarehouseOne($item, 3, $picked ? [$two => 3] : [], $variant[1]);

                $this->assertEqualsWithDelta(1.0, self::rest($two), 0.001, "$how: B's batch was sold from");
                $this->assertEqualsWithDelta(2.0, self::variantStockIn($item, $variant[1], 1), 0.001, "$how: A in warehouse 1");
                $this->assertNull(self::variantStockIn($item, $variant[1], 2), "$how: no A in warehouse 2");
                $this->assertEqualsWithDelta(4.0, self::variantStockIn($item, $variant[2], 2), 0.001, "$how: B in warehouse 2");
            });
        }
    }

    public function test_a_variant_sold_and_credited_from_its_batch_in_another_warehouse_follows_the_batch(): void
    {
        $this->inTwoWarehouses(function (array $item, int $one, int $two): void {
            $variant = self::variantsByWarehouse($item, true);
            $sale = $this->saleOnWarehouseOne($item, 3, [$two => 3], $variant[1]);

            $this->assertEqualsWithDelta(5.0, self::variantStockIn($item, $variant[1], 1), 0.001);
            $this->assertEqualsWithDelta(1.0, self::variantStockIn($item, $variant[1], 2), 0.001);

            $this->creditOnWarehouseOne($item, $sale, 1, $variant[1]);

            $this->assertEqualsWithDelta(5.0, self::variantStockIn($item, $variant[1], 1), 0.001);
            $this->assertEqualsWithDelta(2.0, self::variantStockIn($item, $variant[1], 2), 0.001);
            $this->assertEqualsWithDelta(2.0, self::rest($two), 0.001);
            $this->assertEqualsWithDelta(7.0, (float)self::one('SELECT variant_beholdning FROM variant_varer WHERE id = $1', [$variant[1]])['variant_beholdning'], 0.001);
            $this->assertStockAgrees($item, 7.0);
        });
    }
}
