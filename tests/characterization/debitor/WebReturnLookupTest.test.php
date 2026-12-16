<?php
// tests/characterization/debitor/WebReturnLookupTest.test.php
//
// SD-882: "Retur af webordre" in the POS finds an invoiced web order by its Shopify name or invoice number, offers
// the lines with what is left after every credit note, and checks the seller's quantities against it. It starts only
// when the till counts debtor orders handed in at the register (POS box12).
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261215 CL/SS SD-882 Created.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class WebReturnLookupTest extends CharacterizationTestCase
{
    private function run_(string $scenario, array $args): array
    {
        return $this->runChildJson('run_web_return.php', array_merge([$scenario], $args, [CharacterizationEnv::testDb()]));
    }

    private static function regnaar(): int
    {
        return (int)self::one("SELECT kodenr FROM grupper WHERE art = 'RA' ORDER BY kodenr DESC LIMIT 1")['kodenr'];
    }

    private static function lines(int $orderId): array
    {
        return array_map('intval', array_column(self::rows('SELECT id FROM ordrelinjer WHERE ordre_id = $1 ORDER BY posnr, id', [$orderId]), 'id'));
    }

    /** An invoiced web order of 2 chairs and 1 table, drawn from lager 2, as order import and invoicing leave it. */
    private function webOrder(string $name, string $fakturanr, array $chair, array $table, string $art = 'DO', bool $linked = true): array
    {
        $order = self::$fx->order(self::$fx->debtor(), [
            ['item' => $chair, 'antal' => 2, 'pris' => 1000.00],
            ['item' => $table, 'antal' => 1, 'pris' => 3000.00],
        ], ['status' => 3, 'art' => $art]);
        self::rows("UPDATE ordrer SET kundeordnr = $1, fakturanr = $2, fakturadate = current_date WHERE id = $3", [$name, $fakturanr, $order['id']]);
        self::rows('UPDATE ordrelinjer SET lager = 2 WHERE ordre_id = $1', [$order['id']]);
        if ($linked) {
            self::rows("INSERT INTO shopify_order_links (shop_id, order_gid, order_name, ordre_id, direction, state)
                        VALUES (1, $1, $2, $3, 'web', 'imported')", ['gid://shopify/Order/' . $order['id'], $name, $order['id']]);
        }
        return $order;
    }

    private function credit(int $origId, int $origLineId, array $item, float $antal, int $status = 0): void
    {
        $note = self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => $antal, 'pris' => 1000.00]], ['art' => 'DK', 'status' => $status]);
        self::rows("UPDATE ordrelinjer SET kred_linje_id = $1, kredit_art = 'antal' WHERE ordre_id = $2", [$origLineId, $note['id']]);
        self::rows('UPDATE ordrer SET kred_ord_id = $1 WHERE id = $2', [$origId, $note['id']]);
    }

    private function setBox12(string $value): void
    {
        self::rows("DELETE FROM grupper WHERE art = 'POS' AND kodenr = '2'");
        self::rows("INSERT INTO grupper (beskrivelse, art, kodenr, box12, fiscal_year) VALUES ('POS', 'POS', '2', $1, $2)", [$value, self::regnaar()]);
    }

    public function test_it_starts_only_when_the_till_counts_debtor_orders(): void
    {
        $this->setBox12('on');
        $this->assertTrue($this->run_('allowed', [self::regnaar()])['allowed']);
        $this->setBox12('');
        $this->assertFalse($this->run_('allowed', [self::regnaar()])['allowed']);
        self::rows("DELETE FROM grupper WHERE art = 'POS' AND kodenr = '2'");
        $this->assertFalse($this->run_('allowed', [self::regnaar()])['allowed'], 'no POS settings at all');
    }

    public function test_a_web_order_is_found_by_its_shopify_name_or_invoice_number(): void
    {
        $order = $this->webOrder('#WR1240', '91003', self::$fx->item(), self::$fx->item());

        foreach (['WR1240', '#WR1240', 'wr1240', ' WR1240 ', '91003'] as $search) {
            $hits = $this->run_('find', [$search])['hits'];
            $this->assertSame([(int)$order['id']], array_column($hits, 'id'), "search '$search'");
        }
        $this->assertSame('#WR1240', $hits[0]['order_name']);
        $this->assertSame([], $this->run_('find', ['WR124'])['hits'], 'no partial match');
        $this->assertSame([], $this->run_('find', [''])['hits']);
    }

    public function test_only_invoiced_web_orders_are_found(): void
    {
        $chair = self::$fx->item();
        $table = self::$fx->item();
        $this->webOrder('WR2001', '92001', $chair, $table, 'DO', false);
        $draft = $this->webOrder('WR2002', '92002', $chair, $table);
        self::rows('UPDATE ordrer SET status = 1 WHERE id = $1', [$draft['id']]);
        $credit = $this->webOrder('WR2003', '92003', $chair, $table, 'DK');

        $this->assertSame([], $this->run_('find', ['WR2001'])['hits'], 'a shop order without a web link');
        $this->assertSame([], $this->run_('find', ['WR2002'])['hits'], 'not invoiced');
        $this->assertSame([], $this->run_('find', ['WR2003'])['hits'], 'a credit note');
        $this->assertSame([], $this->run_('find', ["WR2001' or '1'='1"])['hits'], 'quotes are escaped');
        $this->assertNull($this->run_('order', [$draft['id']])['order'], 'a picked order is checked again by its id');
        $this->assertNull($this->run_('order', [$credit['id']])['order']);
        $invoiced = $this->webOrder('WR2004', '92004', $chair, $table);
        $this->assertSame((int)$invoiced['id'], $this->run_('order', [$invoiced['id']])['order']['id']);
    }

    public function test_the_lines_show_what_is_left_after_every_credit_note_and_where_they_came_from(): void
    {
        $chair = self::$fx->item();
        $table = self::$fx->item();
        $order = $this->webOrder('WR3001', '93001', $chair, $table);
        [$chairLine, $tableLine] = self::lines((int)$order['id']);
        $this->credit((int)$order['id'], $chairLine, $chair, -1, 3);

        $lines = $this->run_('lines', [$order['id']])['lines'];
        $this->assertSame([$chairLine, $tableLine], array_column($lines, 'line_id'));
        $this->assertEqualsWithDelta(1.0, $lines[0]['remaining_antal'], 0.001, 'one chair credited by the office');
        $this->assertEqualsWithDelta(1.0, $lines[1]['remaining_antal'], 0.001);
        $this->assertSame([2, 2], array_column($lines, 'lager'));

        $this->credit((int)$order['id'], $tableLine, $table, -1);
        $lines = $this->run_('lines', [$order['id']])['lines'];
        $this->assertSame([$chairLine], array_column($lines, 'line_id'), 'a draft credit note counts too');
    }

    public function test_the_picks_are_held_to_what_is_left(): void
    {
        $chair = self::$fx->item();
        $table = self::$fx->item();
        $order = $this->webOrder('WR4001', '94001', $chair, $table);
        [$chairLine, $tableLine] = self::lines((int)$order['id']);
        $this->credit((int)$order['id'], $chairLine, $chair, -1, 3);
        $check = fn(array $picks) => $this->run_('picks', [$order['id'], json_encode($picks)])['result'];

        $ok = $check([$chairLine => ['antal' => '1', 'restock' => '1'], $tableLine => ['antal' => '0']]);
        $this->assertTrue($ok['ok']);
        $this->assertEquals([$chairLine => ['antal' => 1.0, 'restock' => true]], $ok['picks']);

        $this->assertSame(['ok' => false, 'error' => 'too_many', 'line_id' => $chairLine], $check([$chairLine => ['antal' => 2]]));
        $this->assertSame(['ok' => false, 'error' => 'bad_quantity', 'line_id' => $tableLine], $check([$tableLine => ['antal' => -1]]));
        $this->assertSame(['ok' => false, 'error' => 'nothing_picked'], $check([$tableLine => ['antal' => 0]]));
        $other = $this->webOrder('WR4002', '94002', $chair, $table);
        $this->assertSame(['ok' => false, 'error' => 'unknown_line', 'line_id' => self::lines((int)$other['id'])[0]],
            $check([self::lines((int)$other['id'])[0] => ['antal' => 1]]), 'a line of another order');
        $this->assertTrue($check([$tableLine => ['antal' => '1,0']])['ok'], 'a decimal comma');
    }

    public function test_the_refund_counts_the_picked_quantities_at_the_invoice_price_with_vat(): void
    {
        $chair = self::$fx->item();
        $table = self::$fx->item();
        $order = $this->webOrder('WR5001', '95001', $chair, $table);
        [$chairLine, $tableLine] = self::lines((int)$order['id']);
        self::rows('UPDATE ordrelinjer SET rabat = 10, momssats = 25 WHERE id = $1', [$tableLine]);
        self::rows('UPDATE ordrelinjer SET momssats = 25 WHERE id = $1', [$chairLine]);

        $lines = $this->run_('lines', [$order['id']])['lines'];
        $this->assertEqualsWithDelta(1250.0, $lines[0]['unit_amount'], 0.001, 'a chair: 1000 + 25 %');
        $this->assertEqualsWithDelta(3375.0, $lines[1]['unit_amount'], 0.001, 'the table: 3000 - 10 %, + 25 %');

        $picks = [$chairLine => ['antal' => 1, 'restock' => true], $tableLine => ['antal' => 1, 'restock' => false]];
        $this->assertEqualsWithDelta(4625.0, $this->run_('refund', [$order['id'], json_encode($picks)])['amount'], 0.001);
        $this->assertEqualsWithDelta(1250.0, $this->run_('refund', [$order['id'], json_encode([$chairLine => ['antal' => 1]])])['amount'], 0.001);
    }

    public function test_the_refund_methods_are_cash_and_the_cards_the_till_knows(): void
    {
        self::rows("DELETE FROM grupper WHERE art = 'POS' AND kodenr = '1'");
        self::rows("INSERT INTO grupper (beskrivelse, art, kodenr, box4, box5, fiscal_year) VALUES ('POS', 'POS', '1', '2', $1, $2)",
            ["Dankort\tMobilePay\t", self::regnaar()]);
        $this->assertSame(['Kontant', 'Dankort', 'MobilePay'], $this->run_('methods', [self::regnaar()])['methods']);
        self::rows("DELETE FROM grupper WHERE art = 'POS' AND kodenr = '1'");
        $this->assertSame(['Kontant'], $this->run_('methods', [self::regnaar()])['methods']);
    }
}

