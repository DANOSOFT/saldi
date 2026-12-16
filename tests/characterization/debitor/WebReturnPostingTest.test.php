<?php
// tests/characterization/debitor/WebReturnPostingTest.test.php
//
// SD-882, doc/shopify/procedure-delkreditering.md Eksempel B: web order HML1240, 2 chairs at 1.000 + 25 % moms, is
// invoiced; the customer brings 1 chair back to the store. "Retur af webordre" writes a DK credit note on the web order,
// pays 1.250 back at the register and posts it on the real engine: debit sales 1.000, debit VAT 250, credit the till's
// cash account 1.250, on the web order's department; the chair goes back on the lager it was drawn from; the till's
// payment row holds the refund; the customer's account is not touched. What is left to credit counts the return, so
// neither another till nor the office can credit the same chair again.
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261215 CL/SS SD-882 Created.
// 20261216 CL/SS SD-882 A follow item goes back with its item.
// 20261216 CL/SS SD-882 After an office dekort the till refunds only what is left of the line.

declare(strict_types=1);

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class WebReturnPostingTest extends CharacterizationTestCase
{
    private const TILL_ACCOUNT = '6480';
    private const DEPARTMENT = 3;
    private const LAGER = 2;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::rows("DELETE FROM grupper WHERE art = 'POS'");
        self::rows("INSERT INTO grupper (art, kodenr, fiscal_year, box1, box2, box3, box4, box5, box6, box7, box9)
            VALUES ('POS', '1', $1, '1', $2, '1', '1', 'Dankort', $2, '1', '')", [self::$regnaar, self::TILL_ACCOUNT]);
        self::rows("INSERT INTO grupper (art, kodenr, fiscal_year, box3, box12) VALUES ('POS', '2', $1, 'localhost', 'on')", [self::$regnaar]);
        self::rows("DELETE FROM grupper WHERE art = 'AFD' AND kodenr = '1'");
        self::rows("INSERT INTO grupper (art, kodenr, beskrivelse, box1) VALUES ('AFD', '1', 'Ballerup', '1')");
    }

    private function return_(int $orderId, array $picks, string $method = 'Kontant'): array
    {
        return $this->runChildJson('run_web_return.php', ['create', $orderId, json_encode($picks), $method, 1, CharacterizationEnv::testDb()])['result'];
    }

    /** HML1240: 2 chairs drawn from lager 2 on department 3, invoiced, imported from the shop. With $follow, each chair
     *  brings that item along at 100 (varer.folgevare), on its own line marked folgevare = -the chair's line. */
    private function invoicedWebOrder(array $chair, ?array $follow = null): array
    {
        $lines = [['item' => $chair, 'antal' => 2, 'pris' => 1000.00]];
        if ($follow) {
            $lines[] = ['item' => $follow, 'antal' => 2, 'pris' => 100.00];
        }
        $order = self::$fx->order(self::$fx->debtor(), $lines);
        if ($follow) {
            $ids = array_column(self::rows('SELECT id FROM ordrelinjer WHERE ordre_id = $1 ORDER BY posnr, id', [$order['id']]), 'id');
            self::rows('UPDATE ordrelinjer SET folgevare = $1 WHERE id = $2', [-(int)$ids[0], $ids[1]]);
            self::rows('UPDATE ordrelinjer SET folgevare = $1 WHERE id = $2', [$follow['id'], $ids[0]]);
            self::rows('UPDATE varer SET folgevare = $1 WHERE id = $2', [$follow['id'], $chair['id']]);
        }
        self::rows('UPDATE ordrer SET afd = $1, kundeordnr = $2 WHERE id = $3', [self::DEPARTMENT, 'HML' . $order['id'], $order['id']]);
        self::rows('UPDATE ordrelinjer SET lager = $1, momssats = 25 WHERE ordre_id = $2', [self::LAGER, $order['id']]);
        $invoice = $this->runChildJson('run_order_invoice.php', ['invoice', $order['id'], CharacterizationEnv::testDb()]);
        self::assertSame('OK', $invoice['bogfor']);
        self::rows("INSERT INTO shopify_order_links (shop_id, order_gid, order_name, ordre_id, direction, state)
                    VALUES (1, $1, $2, $3, 'web', 'imported')", ['gid://shopify/Order/' . $order['id'], 'HML' . $order['id'], $order['id']]);
        $order['line_id'] = (int)self::one('SELECT id FROM ordrelinjer WHERE ordre_id = $1 ORDER BY posnr, id LIMIT 1', [$order['id']])['id'];
        return $order;
    }

    private static function stock(array $item): float
    {
        return (float)(self::one('SELECT coalesce(sum(beholdning), 0) AS qty FROM lagerstatus WHERE vare_id = $1 AND lager = $2', [$item['id'], self::LAGER])['qty']);
    }

    private static function credits(int $orderId): int
    {
        return (int)self::one("SELECT count(*) AS n FROM ordrer WHERE kred_ord_id = $1 AND art = 'DK'", [$orderId])['n'];
    }

    public function test_eksempel_b_one_chair_back_on_stock_refunded_in_cash(): void
    {
        $chair = self::$fx->item();
        $order = $this->invoicedWebOrder($chair);
        $stockBefore = self::stock($chair);
        $debtorRows = (int)self::one('SELECT count(*) AS n FROM openpost')['n'];

        $result = $this->return_($order['id'], [$order['line_id'] => ['antal' => 1, 'restock' => 1]]);

        $this->assertTrue($result['ok'], json_encode($result));
        $this->assertEqualsWithDelta(-1250.0, $result['amount'], 0.001);
        $note = self::one('SELECT * FROM ordrer WHERE id = $1', [$result['credit_id']]);
        $this->assertSame('DK', $note['art']);
        $this->assertSame((string)$order['id'], $note['kred_ord_id']);
        $this->assertGreaterThanOrEqual(3, (int)$note['status']);
        $this->assertSame($result['fakturanr'], $note['fakturanr']);
        $this->assertSame(['Kontant', '-1250', '1'], [$note['felt_1'], $note['felt_2'], $note['felt_5']], 'paid back at register 1');
        $this->assertSame('', (string)$note['mail_fakt'], 'no invoice mail');

        $line = self::one('SELECT * FROM ordrelinjer WHERE ordre_id = $1', [$result['credit_id']]);
        $this->assertEqualsWithDelta(-1.0, (float)$line['antal'], 0.001);
        $this->assertSame((string)$order['line_id'], $line['kred_linje_id']);
        $this->assertSame(['antal', 'on'], [trim($line['kredit_art']), trim($line['retur_lager'])]);

        $ledger = self::rows('SELECT kontonr, debet::numeric(12,2) AS debet, kredit::numeric(12,2) AS kredit, afd, kasse_nr
                              FROM transaktioner WHERE ordre_id = $1 ORDER BY kontonr, debet', [$result['credit_id']]);
        $sale = self::rows('SELECT kontonr FROM transaktioner WHERE ordre_id = $1 AND kredit > 0 ORDER BY kredit DESC', [$order['id']]);
        $salesAccount = $sale[0]['kontonr'];
        $vatAccount = $sale[1]['kontonr'];
        $expected = [
            [$salesAccount, '1000.00', '0.00'],
            [self::TILL_ACCOUNT, '0.00', '1250.00'],
            [$vatAccount, '250.00', '0.00'],
        ];
        usort($expected, static fn($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        $this->assertSame($expected, array_map(static fn($r) => [$r['kontonr'], $r['debet'], $r['kredit']], $ledger));
        $this->assertSame([(string)self::DEPARTMENT], array_values(array_unique(array_column($ledger, 'afd'))), 'Q5: the web order\'s department');
        $this->assertSame(['1'], array_values(array_unique(array_column($ledger, 'kasse_nr'))), 'on the till that paid it back');

        $payment = self::rows('SELECT betalingstype, amount::numeric(12,2) AS amount FROM pos_betalinger WHERE ordre_id = $1', [$result['credit_id']]);
        $this->assertSame([['betalingstype' => 'Kontant', 'amount' => '-1250.00']], $payment, 'the till count reads this row');

        $this->assertEqualsWithDelta($stockBefore + 1, self::stock($chair), 0.001, 'back on the lager it was drawn from');
        $this->assertSame($debtorRows, (int)self::one('SELECT count(*) AS n FROM openpost')['n'], 'no open item on the customer');

        $flags = json_decode(self::one("SELECT flags FROM shopify_order_links WHERE ordre_id = $1", [$order['id']])['flags'], true);
        $this->assertEquals(['kasse' => 1, 'butik' => 'Ballerup'], $flags['store_returns_v1'][(string)$result['credit_id']],
            'credit.publish words it "Returneret i butik Ballerup"');

        $left = $this->runChildJson('run_web_return.php', ['lines', $order['id'], CharacterizationEnv::testDb()])['lines'];
        $this->assertEqualsWithDelta(1.0, $left[0]['remaining_antal'], 0.001, 'one chair left to return');
    }

    public function test_a_follow_item_is_returned_with_its_item_as_the_office_credits_it(): void
    {
        $chair = self::$fx->item();
        $fee = self::$fx->item(['stocked' => false]);
        $order = $this->invoicedWebOrder($chair, $fee);
        $feeLine = (int)self::one('SELECT id FROM ordrelinjer WHERE ordre_id = $1 AND folgevare < 0', [$order['id']])['id'];

        $lines = $this->runChildJson('run_web_return.php', ['lines', $order['id'], CharacterizationEnv::testDb()])['lines'];
        $this->assertSame([$order['line_id']], array_column($lines, 'line_id'), 'the follow item is not picked on its own');
        $picks = [$order['line_id'] => ['antal' => 1, 'restock' => 1]];
        $quoted = $this->runChildJson('run_web_return.php', ['refund', $order['id'], json_encode($picks), CharacterizationEnv::testDb()])['amount'];
        $this->assertEqualsWithDelta(1375.0, $quoted, 0.001, 'the seller is shown chair + follow item');

        $result = $this->return_($order['id'], $picks);

        $this->assertTrue($result['ok'], json_encode($result));
        $this->assertEqualsWithDelta(-1375.0, $result['amount'], 0.001, '1.000 + 100, plus 25 % moms');
        $credit = self::rows('SELECT id, kred_linje_id, antal::numeric(12,3) AS antal, folgevare FROM ordrelinjer WHERE ordre_id = $1 ORDER BY posnr, id', [$result['credit_id']]);
        $this->assertCount(2, $credit);
        $this->assertSame([(string)$order['line_id'], '-1.000'], [$credit[0]['kred_linje_id'], $credit[0]['antal']]);
        $this->assertSame([(string)$feeLine, '-1.000', (string)-(int)$credit[0]['id']], [$credit[1]['kred_linje_id'], $credit[1]['antal'], $credit[1]['folgevare']],
            'the follow item rides on the returned chair, as on the invoice');
    }

    public function test_a_return_kept_off_stock_moves_no_stock(): void
    {
        $chair = self::$fx->item();
        $order = $this->invoicedWebOrder($chair);
        $stockBefore = self::stock($chair);

        $result = $this->return_($order['id'], [$order['line_id'] => ['antal' => 1, 'restock' => '']], 'Dankort');

        $this->assertTrue($result['ok'], json_encode($result));
        $this->assertEqualsWithDelta($stockBefore, self::stock($chair), 0.001);
        $this->assertSame('of', trim(self::one('SELECT retur_lager FROM ordrelinjer WHERE ordre_id = $1', [$result['credit_id']])['retur_lager']));
        $this->assertSame('Dankort', self::one('SELECT betalingstype FROM pos_betalinger WHERE ordre_id = $1', [$result['credit_id']])['betalingstype']);
    }

    public function test_nothing_is_returned_twice_whoever_credits_first(): void
    {
        $chair = self::$fx->item();
        $order = $this->invoicedWebOrder($chair);
        $this->assertTrue($this->return_($order['id'], [$order['line_id'] => ['antal' => 1, 'restock' => 1]])['ok']);

        $this->assertSame(['ok' => false, 'error' => 'too_many', 'line_id' => $order['line_id']],
            $this->return_($order['id'], [$order['line_id'] => ['antal' => 2, 'restock' => 1]]), 'only one chair is left');

        $office = self::$fx->order(self::$fx->debtor(), [['item' => $chair, 'antal' => -1, 'pris' => 1000.00]], ['art' => 'DK', 'status' => 0]);
        self::rows("UPDATE ordrelinjer SET kred_linje_id = $1, kredit_art = 'antal' WHERE ordre_id = $2", [$order['line_id'], $office['id']]);
        self::rows('UPDATE ordrer SET kred_ord_id = $1 WHERE id = $2', [$order['id'], $office['id']]);
        $this->assertSame(['ok' => false, 'error' => 'too_many', 'line_id' => $order['line_id']],
            $this->return_($order['id'], [$order['line_id'] => ['antal' => 1, 'restock' => 1]]), 'the office has a draft for the last chair');
        $this->assertSame(2, self::credits($order['id']), 'the till wrote nothing more');
    }

    public function test_after_an_office_dekort_the_till_refunds_only_what_is_left(): void
    {
        $chair = self::$fx->item();
        $order = $this->invoicedWebOrder($chair);
        $office = self::$fx->order(self::$fx->debtor(), [['item' => $chair, 'antal' => -1, 'pris' => 200.00]], ['art' => 'DK', 'status' => 0]);
        self::rows("UPDATE ordrelinjer SET kred_linje_id = $1, kredit_art = 'dekort', retur_lager = 'of' WHERE ordre_id = $2", [$order['line_id'], $office['id']]);
        self::rows('UPDATE ordrer SET kred_ord_id = $1, status = 4 WHERE id = $2', [$order['id'], $office['id']]);
        $picks = [$order['line_id'] => ['antal' => 2, 'restock' => 1]];

        $summary = $this->runChildJson('run_web_return.php', ['refund', $order['id'], json_encode($picks), CharacterizationEnv::testDb()])['amount'];
        $this->assertEqualsWithDelta(2250.0, $summary, 0.001, 'the screen shows 2 x 1.000 less the 200 dekort, with VAT');

        $result = $this->return_($order['id'], $picks);
        $this->assertTrue($result['ok'], json_encode($result));
        $this->assertEqualsWithDelta(-2250.0, $result['amount'], 0.001, 'the invoice was 2.500 and 250 of it is credited already');
        $ledger = self::rows('SELECT debet::numeric(12,2) AS debet, kredit::numeric(12,2) AS kredit FROM transaktioner WHERE ordre_id = $1 AND kontonr = $2',
            [$result['credit_id'], self::TILL_ACCOUNT]);
        $this->assertSame([['debet' => '0.00', 'kredit' => '2250.00']], $ledger);
        $this->assertEqualsWithDelta(-2.0, (float)self::one('SELECT antal FROM ordrelinjer WHERE ordre_id = $1', [$result['credit_id']])['antal'], 0.001,
            'both chairs come back');
        $this->assertSame([], $this->runChildJson('run_web_return.php', ['lines', $order['id'], CharacterizationEnv::testDb()])['lines'], 'nothing is left');
    }

    public function test_a_refused_return_writes_nothing(): void
    {
        $chair = self::$fx->item();
        $order = $this->invoicedWebOrder($chair);
        $pick = [$order['line_id'] => ['antal' => 1, 'restock' => 1]];

        $this->assertSame(['ok' => false, 'error' => 'unknown_method'], $this->return_($order['id'], $pick, 'Gavekort'));
        $this->assertSame(['ok' => false, 'error' => 'no_register'],
            $this->runChildJson('run_web_return.php', ['create', $order['id'], json_encode($pick), 'Kontant', 0, CharacterizationEnv::testDb()])['result']);
        self::rows("UPDATE grupper SET box12 = '' WHERE art = 'POS' AND kodenr = '2'");
        try {
            $this->assertSame(['ok' => false, 'error' => 'not_allowed'], $this->return_($order['id'], $pick));
        } finally {
            self::rows("UPDATE grupper SET box12 = 'on' WHERE art = 'POS' AND kodenr = '2'");
        }
        self::rows('DELETE FROM shopify_order_links WHERE ordre_id = $1', [$order['id']]);
        $this->assertSame(['ok' => false, 'error' => 'not_a_web_order'], $this->return_($order['id'], $pick));
        $this->assertSame(0, self::credits($order['id']));
    }

    public function test_a_posting_that_fails_leaves_no_credit_note_behind(): void
    {
        $chair = self::$fx->item();
        $order = $this->invoicedWebOrder($chair);
        $stockBefore = self::stock($chair);
        self::rows('CREATE TABLE IF NOT EXISTS moms_periode_luk (kalender_aar int, kalender_maaned int, status varchar(10))');
        self::rows("INSERT INTO moms_periode_luk VALUES (extract(year from current_date), extract(month from current_date), 'closed')");
        try {
            $result = $this->return_($order['id'], [$order['line_id'] => ['antal' => 1, 'restock' => 1]]);
        } finally {
            self::rows('DROP TABLE moms_periode_luk');
        }

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('lukket', $result['error']);
        $this->assertSame(0, self::credits($order['id']));
        $this->assertSame(0, (int)self::one('SELECT count(*) AS n FROM ordrelinjer WHERE kred_linje_id = $1', [$order['line_id']])['n']);
        $this->assertSame('{}', self::one("SELECT flags FROM shopify_order_links WHERE ordre_id = $1", [$order['id']])['flags'], 'no store-return mark');
        $this->assertEqualsWithDelta($stockBefore, self::stock($chair), 0.001);
    }
}
