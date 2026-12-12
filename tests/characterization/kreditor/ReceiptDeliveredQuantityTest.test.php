<?php
// tests/characterization/kreditor/ReceiptDeliveredQuantityTest.test.php
//
// A goods receipt records what arrived on the purchase order line
// (ordrelinjer.leveret), so the purchase suggestion (Lager > Indkøb) and the
// other "on order" figures stop counting it as still on its way.
//
// Both receipt paths are covered: the purchase order's Modtag
// (kreditor/modtag.php) and the receipt list (lager/modtagelse.php). Before
// SD-908 neither touched leveret; it was only written when the purchase order
// was saved again, from the batch_kob rows (kreditor/ordre.php). The receipt
// now writes that same batch_kob sum.
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261212 CL/SZ SD-908 Created.
// 20261212 CL/SZ SD-908 Review: an item with batch control (box9), received through reservation().

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class ReceiptDeliveredQuantityTest extends CharacterizationTestCase
{
    /**
     * Receive on the purchase order page: stage leveres the way
     * kreditor/ordre.php leaves it, then run kreditor/modtag.php.
     */
    private function receiveOnOrder(int $orderId, float $qty): void
    {
        self::rows(
            'UPDATE ordrelinjer SET leveres = $1 WHERE ordre_id = $2 AND vare_id > 0',
            [$qty, $orderId]
        );
        self::runChild('run_modtag_page.php', [$orderId, CharacterizationEnv::sessionId()]);
    }

    /** Receive through a receipt list (Lager > Varemodtagelse) and return modtag()'s result. */
    private function receiveOnList(array $item, float $qty): bool
    {
        $list = self::one("INSERT INTO modtageliste (initdate, modtaget, init_af) VALUES (CURRENT_DATE, '-', 'chartest') RETURNING id");
        self::rows(
            'INSERT INTO modtagelser (liste_id, vare_id, varenr, antal, lager) VALUES ($1, $2, $3, $4, 1)',
            [$list['id'], $item['id'], $item['varenr'], $qty]
        );
        $out = $this->runChildJson('run_modtagelse_receipt.php', [(int)$list['id'], CharacterizationEnv::testDb()]);
        return $out['result'];
    }

    private function delivered(int $orderId): float
    {
        $r = self::one('SELECT leveret FROM ordrelinjer WHERE ordre_id = $1 AND vare_id > 0', [$orderId]);
        return (float)$r['leveret'];
    }

    /** The Indkøbsordre figure of lager/lister/indkøb.php (and ordrestatus.php) for one order. */
    private function stillOnOrder(int $orderId): float
    {
        $r = self::one(
            'SELECT COALESCE(SUM(antal - COALESCE(leveret, 0)), 0) AS open FROM ordrelinjer WHERE ordre_id = $1 AND vare_id > 0',
            [$orderId]
        );
        return (float)$r['open'];
    }

    private function stockOf(array $item): float
    {
        $r = self::one('SELECT beholdning FROM varer WHERE id = $1', [$item['id']]);
        return (float)$r['beholdning'];
    }

    /** The ticket's own steps: order 10, receive 10, nothing is left on order. */
    public function test_a_full_receipt_leaves_nothing_on_order(): void
    {
        $item = self::$fx->item(['beholdning' => 0.0, 'min_lager' => 5, 'max_lager' => 20]);
        $order = self::$fx->creditorOrder(self::$fx->creditor(), [['item' => $item, 'antal' => 10, 'pris' => 60.00]]);

        $this->receiveOnOrder($order['id'], 10);

        $this->assertEqualsWithDelta(10.0, $this->stockOf($item), 0.0005, 'the ten are on the shelf');
        $this->assertEqualsWithDelta(10.0, $this->delivered($order['id']), 0.0005, 'the line records the ten as received');
        $this->assertEqualsWithDelta(0.0, $this->stillOnOrder($order['id']), 0.0005, 'and none are still on order');
    }

    /**
     * Two receipts without a save in between add up, to three decimals:
     * 1250.500 and then 0.005 of 2000.
     */
    public function test_successive_partial_receipts_add_up_to_three_decimals(): void
    {
        $item = self::$fx->item(['beholdning' => 0.0]);
        $order = self::$fx->creditorOrder(self::$fx->creditor(), [['item' => $item, 'antal' => 2000, 'pris' => 1250.50]]);

        $this->receiveOnOrder($order['id'], 1250.5);
        $this->assertEqualsWithDelta(1250.5, $this->delivered($order['id']), 0.0005, 'first receipt');
        $this->assertEqualsWithDelta(749.5, $this->stillOnOrder($order['id']), 0.0005, 'the rest is still on order');

        $this->receiveOnOrder($order['id'], 0.005);
        $this->assertEqualsWithDelta(1250.505, $this->delivered($order['id']), 0.0005, 'second receipt is added, not swapped in');
        $this->assertEqualsWithDelta(749.495, $this->stillOnOrder($order['id']), 0.0005);
    }

    /** A line with nothing to receive is left alone. */
    public function test_receiving_zero_changes_nothing(): void
    {
        $item = self::$fx->item(['beholdning' => 3.0]);
        $order = self::$fx->creditorOrder(self::$fx->creditor(), [['item' => $item, 'antal' => 6, 'pris' => 60.00]]);

        $this->receiveOnOrder($order['id'], 0);

        $this->assertEqualsWithDelta(0.0, $this->delivered($order['id']), 0.0005);
        $this->assertEqualsWithDelta(3.0, $this->stockOf($item), 0.0005);
        $this->assertSame([], self::rows('SELECT id FROM batch_kob WHERE ordre_id = $1', [$order['id']]));
    }

    /** A purchase credit note (KK) sending goods back records the negative quantity. */
    public function test_a_credit_note_return_records_a_negative_quantity(): void
    {
        $item = self::$fx->item(['beholdning' => 10.0]);
        $credit = self::$fx->creditorOrder(
            self::$fx->creditor(),
            [['item' => $item, 'antal' => -3, 'pris' => 60.00]],
            ['art' => 'KK']
        );

        $this->receiveOnOrder($credit['id'], -3);

        $this->assertEqualsWithDelta(7.0, $this->stockOf($item), 0.0005, 'three went back');
        $this->assertEqualsWithDelta(-3.0, $this->delivered($credit['id']), 0.0005, 'the credit line records the return');
    }

    /** A purchase order in a foreign currency records quantities the same way. */
    public function test_a_foreign_currency_order_records_the_receipt(): void
    {
        $item = self::$fx->item(['beholdning' => 0.0]);
        $order = self::$fx->creditorOrder(
            self::$fx->creditor(),
            [['item' => $item, 'antal' => 8, 'pris' => 12.25]],
            ['valuta' => 'EUR']
        );

        $this->receiveOnOrder($order['id'], 5);

        $this->assertEqualsWithDelta(5.0, $this->delivered($order['id']), 0.0005);
        $this->assertEqualsWithDelta(3.0, $this->stillOnOrder($order['id']), 0.0005);
    }

    /**
     * An item with batch control (item group box9 on) is received through reservation(),
     * which writes its own batch_kob row; the line records the receipt all the same.
     */
    public function test_a_batch_controlled_item_records_the_receipt(): void
    {
        $item = self::$fx->item(['beholdning' => 0.0]);
        $group = self::one(
            "SELECT * FROM grupper WHERE art = 'VG' AND fiscal_year = $1 AND kodenr = $2",
            [self::$regnaar, (string)$item['gruppe']]
        );
        $batchGroup = (string)(9000 + (int)$item['gruppe']);
        if (!self::one("SELECT id FROM grupper WHERE art = 'VG' AND fiscal_year = $1 AND kodenr = $2", [self::$regnaar, $batchGroup])) {
            unset($group['id']);
            $group['kodenr'] = $batchGroup;
            $group['beskrivelse'] = 'SD-908 batchstyret';
            $group['box9'] = 'on';
            $columns = array_keys($group);
            $placeholders = array_map(fn ($n) => '$' . $n, range(1, count($columns)));
            self::rows(
                'INSERT INTO grupper (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $placeholders) . ')',
                array_values($group)
            );
        }
        self::rows('UPDATE varer SET gruppe = $1 WHERE id = $2', [(int)$batchGroup, $item['id']]);
        $order = self::$fx->creditorOrder(self::$fx->creditor(), [['item' => $item, 'antal' => 10, 'pris' => 60.00]]);
        self::rows("UPDATE ordrelinjer SET batch_batch_no = 'LOT-908' WHERE ordre_id = $1", [$order['id']]);

        $this->receiveOnOrder($order['id'], 10);

        $batches = self::rows('SELECT antal, batch_no FROM batch_kob WHERE ordre_id = $1', [$order['id']]);
        $this->assertCount(1, $batches, 'reservation() wrote the purchase batch');
        $this->assertSame('LOT-908', $batches[0]['batch_no']);
        $this->assertEqualsWithDelta(10.0, $this->stockOf($item), 0.0005);
        $this->assertEqualsWithDelta(10.0, $this->delivered($order['id']), 0.0005, 'the line records the ten as received');
        $this->assertEqualsWithDelta(0.0, $this->stillOnOrder($order['id']), 0.0005);
    }

    /** The receipt list books onto the oldest open purchase order line and records it there too. */
    public function test_a_receipt_list_records_the_receipt_on_the_order_line(): void
    {
        $item = self::$fx->item(['beholdning' => 0.0]);
        $order = self::$fx->creditorOrder(self::$fx->creditor(), [['item' => $item, 'antal' => 10, 'pris' => 60.00]]);

        $this->assertTrue($this->receiveOnList($item, 6), 'first list is received');
        $this->assertEqualsWithDelta(6.0, $this->stockOf($item), 0.0005);
        $this->assertEqualsWithDelta(6.0, $this->delivered($order['id']), 0.0005);

        $this->assertTrue($this->receiveOnList($item, 4), 'second list is received');
        $this->assertEqualsWithDelta(10.0, $this->delivered($order['id']), 0.0005);
        $this->assertEqualsWithDelta(0.0, $this->stillOnOrder($order['id']), 0.0005);
    }
}
