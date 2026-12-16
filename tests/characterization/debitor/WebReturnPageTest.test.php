<?php
// tests/characterization/debitor/WebReturnPageTest.test.php
//
// SD-882: the till's "Retur af webordre" page. The seller searches the web order, picks quantities and whether they go
// back on stock, chooses how the customer is paid back and sees the amount. The page refuses to start when the till
// does not settle debtor orders (POS box12).
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261215 CL/SS SD-882 Created.

declare(strict_types=1);

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class WebReturnPageTest extends CharacterizationTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::rows("DELETE FROM grupper WHERE art='POS'");
        self::rows("INSERT INTO grupper (art,kodenr,fiscal_year,box1,box2,box3,box4,box5,box6,box7,box9)
            VALUES ('POS','1',$1,'1','6480','1','1','Dankort','6480','1','')", [self::$regnaar]);
        self::rows("INSERT INTO grupper (art,kodenr,fiscal_year,box3,box12) VALUES ('POS','2',$1,'localhost','on')", [self::$regnaar]);
    }

    private function page(array $post = []): string
    {
        $output = (string)tempnam(sys_get_temp_dir(), 'web-return-page-');
        try {
            $request = json_encode(['post' => $post, 'cookie' => ['saldi_pos' => '1']], JSON_THROW_ON_ERROR);
            $result = CharacterizationEnv::runChild(__DIR__ . '/../support/run_web_return_page.php',
                [CharacterizationEnv::sessionId(), $request, $output]);
            self::assertSame(0, $result['exit'], $result['stderr']);
            $html = (string)file_get_contents($output);
            self::assertStringNotContainsString('Warning:', $html);
            self::assertStringNotContainsString('Fatal error', $html);
            return $html;
        } finally {
            unlink($output);
        }
    }

    private static function text(string $html): string
    {
        return preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8'));
    }

    /** An invoiced web order of 2 chairs at 1.000 + 25 % moms, imported from the shop. */
    private function webOrder(string $name, string $fakturanr): array
    {
        $chair = self::$fx->item(['varenr' => 'STOL' . $fakturanr, 'beskrivelse' => 'Havestol']);
        $order = self::$fx->order(self::$fx->debtor(), [['item' => $chair, 'antal' => 2, 'pris' => 1000.00]], ['status' => 3, 'firmanavn' => 'Webkunde ' . $fakturanr]);
        self::rows("UPDATE ordrer SET kundeordnr = $1, fakturanr = $2, fakturadate = current_date WHERE id = $3", [$name, $fakturanr, $order['id']]);
        self::rows('UPDATE ordrelinjer SET momssats = 25 WHERE ordre_id = $1', [$order['id']]);
        self::rows("INSERT INTO shopify_order_links (shop_id, order_gid, order_name, ordre_id, direction, state)
                    VALUES (1, $1, $2, $3, 'web', 'imported')", ['gid://shopify/Order/' . $order['id'], $name, $order['id']]);
        $order['line_id'] = (int)self::one('SELECT id FROM ordrelinjer WHERE ordre_id = $1', [$order['id']])['id'];
        return $order;
    }

    public function test_the_search_finds_the_order_and_shows_its_lines(): void
    {
        $order = $this->webOrder('#WP1240', '96001');
        $html = $this->page(['search' => 'wp1240']);
        $text = self::text($html);

        $this->assertStringContainsString('#WP1240', $text);
        $this->assertStringContainsString('Webkunde 96001', $text);
        $this->assertStringContainsString('STOL96001', $text);
        $this->assertStringContainsString('1.250,00', $text, 'the price with VAT');
        $this->assertStringContainsString('name="picks[' . $order['line_id'] . '][antal]"', $html);
        $this->assertMatchesRegularExpression('/name="picks\[' . $order['line_id'] . '\]\[restock\]" value="1" checked/', $html, 'back on stock by default');
        $this->assertStringContainsString('<option value="Dankort"', $html);
    }

    public function test_an_unknown_order_says_so(): void
    {
        $this->assertStringContainsString('Ingen fakturerede webordrer fundet', self::text($this->page(['search' => 'NOPE999'])));
    }

    public function test_the_summary_shows_what_the_customer_gets_back(): void
    {
        $order = $this->webOrder('WP2000', '96002');
        $text = self::text($this->page(['ordre_id' => $order['id'], 'step' => 'check', 'method' => 'Dankort',
            'picks' => [$order['line_id'] => ['antal' => '1', 'restock' => '1']]]));

        $this->assertStringContainsString('Udbetales til kunden: 1.250,00 (Dankort)', $text);
    }

    public function test_more_than_is_left_is_refused_and_the_picks_are_kept(): void
    {
        $order = $this->webOrder('WP3000', '96003');
        $html = $this->page(['ordre_id' => $order['id'], 'step' => 'check',
            'picks' => [$order['line_id'] => ['antal' => '3']]]);

        $this->assertStringContainsString('Mere end der er tilbage på linjen', self::text($html));
        $this->assertStringContainsString('name="picks[' . $order['line_id'] . '][antal]" value="3"', $html);
        $this->assertStringNotContainsString('Udbetales til kunden', self::text($html));
    }

    public function test_an_order_id_that_is_not_an_invoiced_web_order_is_not_shown(): void
    {
        $order = $this->webOrder('WP4000', '96004');
        self::rows("DELETE FROM shopify_order_links WHERE ordre_id = $1", [$order['id']]);
        $html = $this->page(['ordre_id' => $order['id']]);

        $this->assertStringNotContainsString('STOL96004', self::text($html));
        $this->assertStringContainsString('name="search"', $html);
    }

    public function test_the_page_refuses_when_the_till_does_not_settle_debtor_orders(): void
    {
        self::rows("UPDATE grupper SET box12 = '' WHERE art = 'POS' AND kodenr = '2'");
        try {
            $html = $this->page(['search' => 'WP1240']);
        } finally {
            self::rows("UPDATE grupper SET box12 = 'on' WHERE art = 'POS' AND kodenr = '2'");
        }
        $this->assertStringContainsString('kræver, at kassen afregner debitorordrer', self::text($html));
        $this->assertStringNotContainsString('name="search"', $html);
    }

    private static function token(string $html): string
    {
        self::assertSame(1, preg_match('/name="token" value="([0-9a-f]+)"/', $html, $m), 'the summary carries a one-time token');
        return $m[1];
    }

    private static function credits(int $orderId): int
    {
        return (int)self::one("SELECT count(*) AS n FROM ordrer WHERE kred_ord_id = $1 AND art = 'DK'", [$orderId])['n'];
    }

    public function test_udfoer_posts_the_return_once_even_when_clicked_twice(): void
    {
        $order = $this->webOrder('WP5000', '96005');
        $form = ['ordre_id' => $order['id'], 'method' => 'Kontant', 'picks' => [$order['line_id'] => ['antal' => '1', 'restock' => '1']]];
        $token = self::token($this->page($form + ['step' => 'check']));

        $first = self::text($this->page($form + ['step' => 'finish', 'token' => $token]));
        $this->assertSame(1, self::credits((int)$order['id']));
        $fakturanr = self::one("SELECT fakturanr FROM ordrer WHERE kred_ord_id = $1", [$order['id']])['fakturanr'];
        $this->assertStringContainsString("Returneringen er bogført: WP5000, Kreditnota $fakturanr, 1.250,00 (Kontant)", $first);

        $second = self::text($this->page($form + ['step' => 'finish', 'token' => $token]));
        $this->assertSame(1, self::credits((int)$order['id']), 'the second click writes nothing');
        $this->assertStringContainsString("Kreditnota $fakturanr, 1.250,00", $second, 'and shows the same return');
    }

    public function test_udfoer_without_a_fresh_summary_writes_nothing(): void
    {
        $order = $this->webOrder('WP6000', '96006');
        $form = ['ordre_id' => $order['id'], 'method' => 'Kontant', 'picks' => [$order['line_id'] => ['antal' => '1', 'restock' => '1']]];

        $text = self::text($this->page($form + ['step' => 'finish', 'token' => 'feedbeef']));

        $this->assertSame(0, self::credits((int)$order['id']));
        $this->assertStringContainsString('Siden er udløbet', $text);
        $this->assertStringContainsString('Udbetales til kunden: 1.250,00', $text, 'the summary is shown again to confirm');
    }
}

