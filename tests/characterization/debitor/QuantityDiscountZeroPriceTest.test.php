<?php
// tests/characterization/debitor/QuantityDiscountZeroPriceTest.test.php
//
// SST-1144: an item with a quantity discount in kroner (40 kr. from 1 unit) on an order at 40 kr., and the same item
// added again at 0 kr. m_rabat() wrote the 40 kr. discount on the 0 kr. line, and debitor/ordre.php then divided the
// discount by the line's price to show it as a percentage: "Division by zero", and the order could not be opened.
// The print of the order (formularprint()) divided the same way. bogfor() never invoices a discount on a line priced 0.
// Now m_rabat() leaves a line priced 0 alone, and the order page and the print show no discount line for it; the
// order page says that price 0 kr. and the quantity discount cannot go together.
//
// Requires the characterization DB env - skips cleanly otherwise.
//
// History:
// 20261216 CL/MMR SST-1144 Created.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';
require_once __DIR__ . '/../support/PageForm.php';

final class QuantityDiscountZeroPriceTest extends CharacterizationTestCase
{
    /** The message as jsString() writes it into alert(): non-ASCII as \u escapes. */
    private const MESSAGE = 'alert("Prisen 0 kr. og samtidig en m\u00e6ngderabat p\u00e5 40,00 kr. kan ikke lade sig g\u00f8re.")';

    /** An item priced 319.96 with a quantity discount of 40 kr. from 1 unit, on an open order at 40 kr. */
    private function orderAt40(): array
    {
        $item = self::$fx->item(['salgspris' => 319.96, 'kostpris' => 200.00]);
        self::rows("UPDATE varer SET m_antal = '1', m_rabat = '40', m_type = 'amount' WHERE id = $1", [$item['id']]);
        $order = self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => 1, 'pris' => 40.00]]);
        return ['order' => $order, 'item' => $item];
    }

    /** Adds the item at $pris through opret_ordrelinje(), as the order page does when a line is typed in. */
    private function addLine(array $order, array $item, float $pris): void
    {
        $this->runChildJson('run_order_lifecycle.php', ['addline', $order['id'], $item['id'], 1, $pris, 0, CharacterizationEnv::testDb()]);
    }

    /**
     * The HTML of debitor/ordre.php?id= opened with a GET, or with its form posted; the page must draw its line form to the end.
     *
     * @param array<string, string> $post the form's fields, or [] for a GET
     */
    private function orderPage(int $orderId, array $post = []): string
    {
        $res = $this->runChildJson('run_debitor_order_page.php', ["id=$orderId", CharacterizationEnv::sessionId(), $post === [] ? '' : http_build_query($post)]);
        $this->assertStringNotContainsString('Fatal error', $res['html'], "debitor/ordre.php?id=$orderId stopped (Division by zero)");
        $this->assertStringContainsString('</form>', $res['html'], 'the order page is drawn to the end');
        return $res['html'];
    }

    /** The customer's order: the item at 40 kr. and at 0 kr., the 0 kr. line with the 40 kr. discount (what m_rabat() wrote). */
    private function orderWithDiscountOnZeroLine(): array
    {
        ['order' => $order, 'item' => $item] = $this->orderAt40();
        self::rows(
            "INSERT INTO ordrelinjer (ordre_id, vare_id, varenr, beskrivelse, enhed, posnr, antal, pris, rabat, m_rabat, rabatart, momssats, procent, kostpris)
             SELECT ordre_id, vare_id, varenr, beskrivelse, enhed, posnr + 1, 1, 0, 0, 40, 'amount', momssats, 100, kostpris
             FROM ordrelinjer WHERE ordre_id = $1 AND vare_id = $2",
            [$order['id'], $item['id']]
        );
        return ['order' => $order, 'item' => $item];
    }

    public function test_adding_the_item_at_0_kr_gives_that_line_no_quantity_discount(): void
    {
        ['order' => $order, 'item' => $item] = $this->orderAt40();

        $this->addLine($order, $item, 0.0);

        $zero = self::one('SELECT m_rabat FROM ordrelinjer WHERE ordre_id = $1 AND vare_id = $2 AND pris = 0', [$order['id'], $item['id']]);
        $this->assertNotNull($zero, 'precondition: the 0 kr. line was added');
        $this->assertEqualsWithDelta(0.0, (float)$zero['m_rabat'], 0.001, 'the 0 kr. line has no quantity discount (it got 40)');
        $this->orderPage($order['id']);
    }

    public function test_typing_the_item_at_0_kr_on_the_order_page_says_why_it_gets_no_discount(): void
    {
        ['order' => $order, 'item' => $item] = $this->orderAt40();
        $form = PageForm::fields($this->orderPage($order['id']), 'ordre');
        $form['vare0'] = $item['varenr'];
        $form['dkan0'] = '1';
        $form['pris0'] = '0';
        $form['save'] = 'Gem';

        $html = $this->orderPage($order['id'], $form);

        $this->assertStringContainsString(self::MESSAGE, $html, 'Gem says that price 0 kr. and the quantity discount cannot go together');
        $zero = self::one('SELECT m_rabat FROM ordrelinjer WHERE ordre_id = $1 AND vare_id = $2 AND pris = 0', [$order['id'], $item['id']]);
        $this->assertNotNull($zero, 'precondition: Gem added the 0 kr. line');
        $this->assertEqualsWithDelta(0.0, (float)$zero['m_rabat'], 0.001, 'and that line has no quantity discount');
    }

    /**
     * A VAT-exempt item group (VG box7): opret_ordrelinje() hands m_rabat() the typed 0 as the string '0.000', which PHP
     * takes as true, so m_rabat() put the item's price in its place, skipped the 0 kr. check and discounted the lines at
     * the item's price instead.
     */
    public function test_typing_a_vat_exempt_item_at_0_kr_says_why_and_leaves_the_other_lines_alone(): void
    {
        ['order' => $order, 'item' => $item] = $this->orderAt40();
        self::rows(
            "INSERT INTO ordrelinjer (ordre_id, vare_id, varenr, beskrivelse, enhed, posnr, antal, pris, rabat, m_rabat, momssats, procent, kostpris)
             SELECT ordre_id, vare_id, varenr, beskrivelse, enhed, posnr + 1, 1, 319.96, 0, 0, momssats, 100, kostpris
             FROM ordrelinjer WHERE ordre_id = $1 AND vare_id = $2",
            [$order['id'], $item['id']]
        );
        $groups = self::rows("SELECT id, box7 FROM grupper WHERE art = 'VG' AND kodenr = $1", [(string)$item['gruppe']]);
        self::rows("UPDATE grupper SET box7 = 'on' WHERE art = 'VG' AND kodenr = $1", [(string)$item['gruppe']]);
        try {
            $form = PageForm::fields($this->orderPage($order['id']), 'ordre');
            $form['vare0'] = $item['varenr'];
            $form['dkan0'] = '1';
            $form['pris0'] = '0';
            $form['save'] = 'Gem';

            $html = $this->orderPage($order['id'], $form);
        } finally {
            foreach ($groups as $group) {
                self::rows('UPDATE grupper SET box7 = $1 WHERE id = $2', [$group['box7'], $group['id']]);
            }
        }

        $this->assertSame(1, substr_count($html, self::MESSAGE), 'Gem says once that price 0 kr. and the quantity discount cannot go together');
        $lines = self::rows('SELECT pris, m_rabat FROM ordrelinjer WHERE ordre_id = $1 AND vare_id = $2 ORDER BY pris', [$order['id'], $item['id']]);
        $this->assertCount(3, $lines, 'precondition: Gem added the 0 kr. line');
        foreach ($lines as $line) {
            $this->assertEqualsWithDelta(0.0, (float)$line['m_rabat'], 0.001, "no line got the discount (line at {$line['pris']})");
        }
        $sum = self::one('SELECT sum FROM ordrer WHERE id = $1', [$order['id']]);
        $this->assertEqualsWithDelta(359.96, (float)$sum['sum'], 0.005, 'the total is 40 + 319,96 + 0 (not 279,96 with 40 off the 319,96 line)');
    }

    public function test_an_order_with_a_discount_on_a_0_kr_line_opens_and_says_why(): void
    {
        ['order' => $order] = $this->orderWithDiscountOnZeroLine();

        $html = $this->orderPage($order['id']);

        $this->assertStringContainsString(self::MESSAGE, $html, 'the page says that price 0 kr. and the quantity discount cannot go together');
    }

    public function test_the_discount_on_a_0_kr_line_is_not_counted_in_the_order_total(): void
    {
        ['order' => $order] = $this->orderWithDiscountOnZeroLine();

        $this->orderPage($order['id']);

        $sum = self::one('SELECT sum FROM ordrer WHERE id = $1', [$order['id']]);
        $this->assertEqualsWithDelta(40.0, (float)$sum['sum'], 0.005, 'the total is the 40 kr. line, as bogfor() invoices it (not 40 less 40)');
    }

    public function test_a_quantity_discount_on_a_priced_line_is_still_shown(): void
    {
        $item = self::$fx->item(['salgspris' => 200.00, 'kostpris' => 100.00]);
        $order = self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => 2, 'pris' => 200.00]]);
        self::rows("UPDATE ordrelinjer SET m_rabat = 20, rabatart = 'percent' WHERE ordre_id = $1", [$order['id']]);

        $html = $this->orderPage($order['id']);

        $this->assertStringContainsString('10 %', $html, 'the 20 kr. discount on 200 kr. still shows as 10 %');
        $this->assertStringNotContainsString('alert("Prisen 0 kr.', $html);
        $sum = self::one('SELECT sum FROM ordrer WHERE id = $1', [$order['id']]);
        $this->assertEqualsWithDelta(360.0, (float)$sum['sum'], 0.005, '2 x 200 less 2 x 20');
    }

    public function test_a_line_at_the_items_price_still_gets_its_quantity_discount(): void
    {
        $item = self::$fx->item(['salgspris' => 200.00, 'kostpris' => 100.00]);
        self::rows("UPDATE varer SET m_antal = '2', m_rabat = '15', m_type = 'amount' WHERE id = $1", [$item['id']]);
        $order = self::$fx->order(self::$fx->debtor(), []);

        $this->addLine($order, $item, 200.0);
        $this->addLine($order, $item, 200.0);

        $discounts = self::rows('SELECT m_rabat FROM ordrelinjer WHERE ordre_id = $1 AND vare_id = $2', [$order['id'], $item['id']]);
        $this->assertNotSame([], $discounts, 'precondition: the lines were added');
        foreach ($discounts as $line) {
            $this->assertEqualsWithDelta(15.0, (float)$line['m_rabat'], 0.001, 'm_rabat() still gives a line at the item\'s price its discount');
        }
    }

    public function test_the_order_with_a_discount_on_a_0_kr_line_prints(): void
    {
        ['order' => $order] = $this->orderWithDiscountOnZeroLine();

        $res = CharacterizationEnv::runChild(__DIR__ . '/../support/run_formularprint.php', [$order['id'], 2, CharacterizationEnv::testDb(), 'PDF']);

        $this->assertStringNotContainsString('DivisionByZeroError', $res['stdout'] . $res['stderr'], 'the order confirmation prints (it stopped with Division by zero)');
        $lines = array_values(array_filter(explode("\n", trim($res['stdout']))));
        $this->assertIsArray($lines !== [] ? json_decode(end($lines), true) : null, "the print must finish (stderr: {$res['stderr']})");
    }
}
