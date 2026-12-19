<?php
// tests/characterization/kreditor/BatchReceiptLotTest.test.php
//
// SST-1084: goods receipt of a batch-controlled item (item group with stock and batch control, box8/box9)
// goes through reservation() in kreditor/modtag.php, which creates the receipt's lot (batch_kob) or takes
// over the placeholder lot a reservation points at.
//
// 1. Two receipts on the same purchase line, the same day, with the same quantity and rest: the second
//    lot's id came from a lookup on line, order, date, quantity and rest, which matched the first lot too.
//    Pending reservations then went to the wrong lot.
// 2. Serial numbers: every serial number on the purchase line was moved to the lot just written, also the
//    ones an earlier receipt had put on its own lot.
// 3. A reservation that points at a lot that was really received (not a placeholder with antal NULL) made
//    the next receipt overwrite that lot's quantity, rest, batch number and expiry date.
// 4. Which lot the receipt took over and which reservations it ended depended on the order of the line's
//    reservation rows: a pending reservation could be deleted, or a delivered sale counted by two receipts.
//
// The pages run for real (support/run_modtag_page.php); reservation rows are written directly, as the
// batch window's "Varer på vej" would write them (the ticket's own fixture does the same).
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261218 CL/MMR SST-1084 Created.
// 20261219 CL/MMR SST-1084 A pending reservation on the received lot is moved, not deleted, and a delivered sale is counted by one receipt only (Codex r1).
// 20261219 CL/MMR SST-1084 A sale reserved against two purchase lines keeps the other line's reservation until that line's own receipt (Codex r2).

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class BatchReceiptLotTest extends CharacterizationTestCase
{
    /** An item group with stock and batch control, copied from the fixture's stock group. */
    private static int $batchGroup = 0;

    /** A stock item in an item group with batch control. */
    private function batchItem(): array
    {
        $item = self::$fx->item(['beholdning' => 0.0, 'kostpris' => 50.00]);
        if (self::$batchGroup === 0) {
            $from = self::one("SELECT * FROM grupper WHERE art = 'VG' AND kodenr::text = $1 AND fiscal_year = $2", [(string)$item['gruppe'], self::$regnaar]);
            unset($from['id']);
            $from['kodenr'] = (string)(9340 + random_int(0, 99));
            $from['beskrivelse'] = 'Batch-kontrol SST-1084 (test)';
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

    /** A purchase order with one line of $qty; returns the order id and the line id. */
    private function purchase(array $item, float $qty, bool $serial = false): array
    {
        $order = self::$fx->creditorOrder(self::$fx->creditor(), [['item' => $item, 'antal' => $qty, 'pris' => 75.00]]);
        $line = (int)self::one('SELECT id FROM ordrelinjer WHERE ordre_id = $1 AND vare_id > 0', [$order['id']])['id'];
        if ($serial) {
            self::rows("UPDATE ordrelinjer SET serienr = 'on' WHERE id = $1", [$line]);
        }
        return ['order' => (int)$order['id'], 'line' => $line];
    }

    /** Receives $qty on the line with batch number $batchNo (and expiry date $due), as kreditor/ordre.php leaves the line. */
    private function receive(array $po, float $qty, string $batchNo, ?string $due = null): void
    {
        self::rows(
            'UPDATE ordrelinjer SET leveres = $1, batch_batch_no = $2, batch_due_date = $3 WHERE id = $4',
            [$qty, $batchNo, $due, $po['line']]
        );
        $res = self::runChild('run_modtag_page.php', [$po['order'], CharacterizationEnv::sessionId()]);
        $this->assertStringContainsString('CHARTEST_PAGE_DONE', $res['stdout'], $res['stderr']);
        $this->assertEqualsWithDelta(0, (float)self::one('SELECT leveres FROM ordrelinjer WHERE id = $1', [$po['line']])['leveres'], 0.001, 'the receipt went through: ' . $res['stdout']);
    }

    /** Serial numbers typed for the next receipt (not on a lot yet). */
    private function serials(array $item, array $po, array $numbers): void
    {
        foreach ($numbers as $number) {
            self::rows(
                'INSERT INTO serienr (vare_id, kobslinje_id, salgslinje_id, batch_kob_id, batch_salg_id, serienr) VALUES ($1, $2, 0, 0, 0, $3)',
                [$item['id'], $po['line'], $number]
            );
        }
    }

    /** @return array<string, array<string,string>> the line's lots by batch number */
    private static function lots(array $po): array
    {
        $out = [];
        foreach (self::rows('SELECT id, antal, rest, batch_no, due_date FROM batch_kob WHERE linje_id = $1 ORDER BY id', [$po['line']]) as $row) {
            $out[$row['batch_no']] = $row;
        }
        return $out;
    }

    public function test_two_receipts_on_the_same_day_with_the_same_quantity_get_two_lots_and_the_pending_reservation_the_new_one(): void
    {
        $item = $this->batchItem();
        $po = $this->purchase($item, 4);
        $this->receive($po, 2, 'LOT-A');
        $saleLine = 987654; // a sale line id; reservation() only moves the row onto it
        self::rows(
            'INSERT INTO reservation (linje_id, batch_kob_id, batch_salg_id, vare_id, antal, lager) VALUES ($1, 0, $2, $3, 2, 1)',
            [$po['line'], -$saleLine, $item['id']]
        );
        $this->receive($po, 2, 'LOT-B');

        $lots = self::lots($po);
        $this->assertCount(2, $lots, 'two lots');
        $this->assertSame(['LOT-A', 'LOT-B'], array_keys($lots));
        $this->assertNotSame($lots['LOT-A']['id'], $lots['LOT-B']['id']);
        $reservation = self::rows('SELECT linje_id, batch_kob_id, batch_salg_id FROM reservation WHERE vare_id = $1', [$item['id']]);
        $this->assertCount(1, $reservation);
        $this->assertSame((string)$saleLine, $reservation[0]['linje_id'], 'the reservation moved to the sale line');
        $this->assertSame($lots['LOT-B']['id'], $reservation[0]['batch_kob_id'], 'the pending reservation is on the lot just received');
    }

    public function test_serial_numbers_of_an_earlier_receipt_stay_on_their_lot(): void
    {
        $item = $this->batchItem();
        $po = $this->purchase($item, 4, true);
        $this->serials($item, $po, ['S1', 'S2']);
        $this->receive($po, 2, 'LOT-A');
        $this->serials($item, $po, ['S3']);
        $this->receive($po, 1, 'LOT-B');

        $lots = self::lots($po);
        $this->assertCount(2, $lots);
        $onLot = [];
        foreach (self::rows('SELECT serienr, batch_kob_id FROM serienr WHERE kobslinje_id = $1 ORDER BY serienr', [$po['line']]) as $row) {
            $onLot[$row['serienr']] = $row['batch_kob_id'];
        }
        $this->assertSame(
            ['S1' => $lots['LOT-A']['id'], 'S2' => $lots['LOT-A']['id'], 'S3' => $lots['LOT-B']['id']],
            $onLot
        );
    }

    public function test_serial_numbers_go_on_the_right_lot_when_both_receipts_have_the_same_quantity(): void
    {
        $item = $this->batchItem();
        $po = $this->purchase($item, 4, true);
        $this->serials($item, $po, ['S1', 'S2']);
        $this->receive($po, 2, 'LOT-A');
        $this->serials($item, $po, ['S3', 'S4']);
        $this->receive($po, 2, 'LOT-B');

        $lots = self::lots($po);
        $this->assertCount(2, $lots);
        $onLot = [];
        foreach (self::rows('SELECT serienr, batch_kob_id FROM serienr WHERE kobslinje_id = $1 ORDER BY serienr', [$po['line']]) as $row) {
            $onLot[$row['serienr']] = $row['batch_kob_id'];
        }
        $a = $lots['LOT-A']['id'];
        $b = $lots['LOT-B']['id'];
        $this->assertSame(['S1' => $a, 'S2' => $a, 'S3' => $b, 'S4' => $b], $onLot);
    }

    public function test_a_reservation_on_a_received_lot_does_not_let_the_next_receipt_overwrite_it(): void
    {
        $item = $this->batchItem();
        $po = $this->purchase($item, 5);
        $this->receive($po, 3, 'LOT-A', '2027-06-30');
        $lotA = self::lots($po)['LOT-A'];
        // The three are sold (rest 0), and a sale of one, reserved against the purchase line, was delivered and
        // invoiced: batch_salg() wrote the received lot into its reservation (ticket point 3).
        self::rows("UPDATE batch_kob SET rest = 0 WHERE id = $1", [$lotA['id']]);
        self::rows(
            'INSERT INTO reservation (linje_id, batch_kob_id, batch_salg_id, vare_id, antal, lager) VALUES ($1, $2, 2, $3, 1, 1)',
            [$po['line'], $lotA['id'], $item['id']]
        );
        $this->receive($po, 2, 'LOT-B', '2027-09-30');

        $lots = self::lots($po);
        $this->assertSame(['LOT-A', 'LOT-B'], array_keys($lots), 'a new lot, the received one kept');
        $this->assertSame($lotA['id'], $lots['LOT-A']['id']);
        $this->assertEqualsWithDelta(3, (float)$lots['LOT-A']['antal'], 0.001, 'LOT-A keeps its quantity');
        $this->assertEqualsWithDelta(0, (float)$lots['LOT-A']['rest'], 0.001, 'and its rest');
        $this->assertSame('2027-06-30', $lots['LOT-A']['due_date'], 'and its expiry date');
        $this->assertEqualsWithDelta(2, (float)$lots['LOT-B']['antal'], 0.001);
        $this->assertEqualsWithDelta(1, (float)$lots['LOT-B']['rest'], 0.001, 'the delivered sale of one is counted, as for a placeholder lot');
        $this->assertSame('2027-09-30', $lots['LOT-B']['due_date']);
        $this->assertSame([], self::rows('SELECT * FROM reservation WHERE vare_id = $1', [$item['id']]), 'the fulfilled reservation ended');
    }

    public function test_a_placeholder_lot_is_still_taken_over_by_the_receipt(): void
    {
        $item = $this->batchItem();
        $po = $this->purchase($item, 2);
        // ordrefunc.php writes a placeholder (antal NULL) when a sale is delivered against a purchase line not received yet.
        $placeholder = (int)self::one(
            'INSERT INTO batch_kob (linje_id, vare_id, ordre_id, pris, lager, variant_id) VALUES ($1, $2, $3, 75, 1, 0) RETURNING id',
            [$po['line'], $item['id'], $po['order']]
        )['id'];
        self::rows(
            'INSERT INTO reservation (linje_id, batch_kob_id, batch_salg_id, vare_id, antal, lager) VALUES ($1, $2, 3, $3, 1, 1)',
            [$po['line'], $placeholder, $item['id']]
        );
        $this->receive($po, 2, 'LOT-A');

        $lots = self::rows('SELECT id, antal, rest, batch_no FROM batch_kob WHERE linje_id = $1 ORDER BY id', [$po['line']]);
        $this->assertCount(1, $lots, 'no second lot');
        $this->assertSame((string)$placeholder, $lots[0]['id']);
        $this->assertEqualsWithDelta(2, (float)$lots[0]['antal'], 0.001);
        $this->assertEqualsWithDelta(1, (float)$lots[0]['rest'], 0.001);
        $this->assertSame('LOT-A', $lots[0]['batch_no']);
        $this->assertSame([], self::rows('SELECT * FROM reservation WHERE vare_id = $1', [$item['id']]));
    }

    /** A received LOT-A of three, all sold (rest 0), and a sale of one delivered against the purchase line and invoiced onto LOT-A. */
    private function receivedLotWithDeliveredSale(array $item, array $po): array
    {
        $this->receive($po, 3, 'LOT-A', '2027-06-30');
        $lotA = self::lots($po)['LOT-A'];
        self::rows("UPDATE batch_kob SET rest = 0 WHERE id = $1", [$lotA['id']]);
        self::rows(
            'INSERT INTO reservation (linje_id, batch_kob_id, batch_salg_id, vare_id, antal, lager) VALUES ($1, $2, 2, $3, 1, 1)',
            [$po['line'], $lotA['id'], $item['id']]
        );
        return $lotA;
    }

    public function test_a_pending_reservation_that_points_at_the_received_lot_is_moved_not_deleted(): void
    {
        $item = $this->batchItem();
        $po = $this->purchase($item, 5);
        $lotA = $this->receivedLotWithDeliveredSale($item, $po);
        // A second sale, reserved before the first was invoiced: batch_salg() wrote LOT-A on its row too.
        $saleLine = 987655;
        self::rows(
            'INSERT INTO reservation (linje_id, batch_kob_id, batch_salg_id, vare_id, antal, lager) VALUES ($1, $2, $3, $4, 1, 1)',
            [$po['line'], $lotA['id'], -$saleLine, $item['id']]
        );
        $this->receive($po, 2, 'LOT-B');

        $lots = self::lots($po);
        $this->assertSame(['LOT-A', 'LOT-B'], array_keys($lots));
        $this->assertEqualsWithDelta(3, (float)$lots['LOT-A']['antal'], 0.001, 'LOT-A kept');
        $this->assertEqualsWithDelta(1, (float)$lots['LOT-B']['rest'], 0.001, 'the delivered sale counted once');
        $this->assertSame(
            [['linje_id' => (string)$saleLine, 'batch_kob_id' => $lots['LOT-B']['id'], 'batch_salg_id' => '0']],
            self::rows('SELECT linje_id, batch_kob_id, batch_salg_id FROM reservation WHERE vare_id = $1', [$item['id']]),
            'the pending reservation moved onto LOT-B; the delivered one ended'
        );
    }

    public function test_a_delivered_sale_is_counted_by_one_receipt_only_whatever_order_the_reservations_come_in(): void
    {
        $item = $this->batchItem();
        $po = $this->purchase($item, 6);
        $this->receivedLotWithDeliveredSale($item, $po);
        // A second sale reserved after the first was invoiced: its row has no lot yet, and it comes last.
        $saleLine = 987656;
        self::rows(
            'INSERT INTO reservation (linje_id, batch_kob_id, batch_salg_id, vare_id, antal, lager) VALUES ($1, NULL, $2, $3, 1, 1)',
            [$po['line'], -$saleLine, $item['id']]
        );
        $this->receive($po, 2, 'LOT-B');
        $this->receive($po, 1, 'LOT-C');

        $lots = self::lots($po);
        $this->assertSame(['LOT-A', 'LOT-B', 'LOT-C'], array_keys($lots));
        $this->assertEqualsWithDelta(3, (float)$lots['LOT-A']['antal'], 0.001);
        $this->assertEqualsWithDelta(0, (float)$lots['LOT-A']['rest'], 0.001);
        $this->assertEqualsWithDelta(1, (float)$lots['LOT-B']['rest'], 0.001, 'LOT-B counts the delivered sale');
        $this->assertEqualsWithDelta(1, (float)$lots['LOT-C']['rest'], 0.001, 'LOT-C does not count it again');
        $this->assertSame(
            [['linje_id' => (string)$saleLine, 'batch_kob_id' => $lots['LOT-B']['id'], 'batch_salg_id' => '0']],
            self::rows('SELECT linje_id, batch_kob_id, batch_salg_id FROM reservation WHERE vare_id = $1', [$item['id']]),
            'no reservation left on the purchase line; the pending one is on LOT-B'
        );
    }

    public function test_a_sale_reserved_against_two_purchase_lines_keeps_the_other_lines_reservation_until_its_own_receipt(): void
    {
        $item = $this->batchItem();
        $p1 = $this->purchase($item, 5);
        $p2 = $this->purchase($item, 1);
        $this->receivedLotWithDeliveredSale($item, $p1);
        // Sale Y reserves one incoming unit on each purchase line: two pending rows with the same sale line id.
        $saleLine = 987657;
        foreach ([$p1, $p2] as $po) {
            self::rows(
                'INSERT INTO reservation (linje_id, batch_kob_id, batch_salg_id, vare_id, antal, lager) VALUES ($1, NULL, $2, $3, 1, 1)',
                [$po['line'], -$saleLine, $item['id']]
            );
        }
        $this->receive($p1, 2, 'LOT-B');

        $lotB = self::lots($p1)['LOT-B'];
        $this->assertEqualsWithDelta(1, (float)$lotB['rest'], 0.001, 'LOT-B counts the delivered sale once');
        $rows = self::rows('SELECT linje_id, batch_kob_id, batch_salg_id FROM reservation WHERE vare_id = $1 ORDER BY linje_id', [$item['id']]);
        $expected = [
            ['linje_id' => (string)$p2['line'], 'batch_kob_id' => null, 'batch_salg_id' => (string)-$saleLine],
            ['linje_id' => (string)$saleLine, 'batch_kob_id' => $lotB['id'], 'batch_salg_id' => '0'],
        ];
        usort($expected, fn (array $a, array $b): int => (int)$a['linje_id'] <=> (int)$b['linje_id']);
        $this->assertSame($expected, $rows, 'P1\'s unit of Y is on LOT-B; P2\'s row still waits for P2');

        $this->receive($p2, 1, 'LOT-C');
        $lotC = self::lots($p2)['LOT-C'];
        $this->assertSame(
            [$lotB['id'], $lotC['id']],
            array_column(self::rows('SELECT batch_kob_id FROM reservation WHERE vare_id = $1 AND linje_id = $2 AND batch_salg_id = 0 ORDER BY batch_kob_id', [$item['id'], $saleLine]), 'batch_kob_id'),
            'one unit of Y on each lot'
        );
        $this->assertSame([], self::rows('SELECT * FROM reservation WHERE linje_id IN ($1, $2)', [$p1['line'], $p2['line']]), 'nothing left on the purchase lines');
    }
}
