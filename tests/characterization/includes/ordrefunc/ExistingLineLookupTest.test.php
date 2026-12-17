<?php
// tests/characterization/includes/ordrefunc/ExistingLineLookupTest.test.php
//
// SST-1131: opret_ordrelinje() builds the lookup of the line a new line is added to (the edited
// line on a debtor order, an identical line on a POS order) from a variable that only some
// earlier blocks set. A new line that skipped them, such as a VAT-free item without a stock
// warning, raised «Undefined variable $tmp»; with display_errors on, the booking pages printed it
// before their JSON answer. The lookup now has its own variable. Adding to an edited debtor line
// and merging identical POS lines work as before.
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261216 CL/MMR SST-1131 Created.
// 20261217 CL/MMR SST-1131 POS lines with the same add-on selection merge, a different selection stays its own line (Codex).

require_once __DIR__ . '/../../support/CharacterizationTestCase.php';

final class ExistingLineLookupTest extends CharacterizationTestCase
{
    /**
     * Calls opret_ordrelinje() through the runner with warnings visible.
     * $tilfravalg is the POS add-on selection, item ids separated by '|' (sent on with tabs).
     *
     * @return array{answer: mixed, warnings: list<string>}
     */
    private function add(int $orderId, int $itemId, float $antal, float $pris, string $art, string $momsfri, int $lineId, string $tilfravalg = ''): array
    {
        $out = $this->runChildJson('run_order_line_existing_line.php', [
            'add', $orderId, $itemId, (string)$antal, (string)$pris, $art, $momsfri, $lineId, $tilfravalg, CharacterizationEnv::testDb(),
        ]);
        return ['answer' => $out['answer'] ?? null, 'warnings' => $out['warnings'] ?? []];
    }

    /** @param list<string> $warnings */
    private function assertNoUndefinedLookupVariable(array $warnings): void
    {
        $hits = array_values(array_filter($warnings, static fn(string $w): bool => str_contains($w, 'Undefined variable $tmp') || str_contains($w, 'Undefined variable $existingLineWhere')));
        $this->assertSame([], $hits, 'no undefined variable in the lookup of the existing line');
    }

    public function test_a_new_vat_free_line_raises_no_undefined_variable(): void
    {
        $item = self::$fx->item(['salgspris' => 100.00, 'stocked' => false]);
        $order = self::$fx->order(self::$fx->debtor(), []);

        $res = $this->add($order['id'], $item['id'], 1, 100, 'DO', 'on', 0);

        $this->assertNoUndefinedLookupVariable($res['warnings']);
        $lines = self::rows('SELECT antal, pris FROM ordrelinjer WHERE ordre_id = $1 AND vare_id = $2', [$order['id'], $item['id']]);
        $this->assertCount(1, $lines, 'the line is written');
        $this->assertEqualsWithDelta(1.0, (float)$lines[0]['antal'], 0.0001);
    }

    /** The booking pages' CreateOrder() passes art 'D' and no line id. */
    public function test_a_booking_line_raises_no_undefined_variable(): void
    {
        $item = self::$fx->item(['salgspris' => 250.00, 'stocked' => false]);
        $order = self::$fx->order(self::$fx->debtor(), []);

        $res = $this->add($order['id'], $item['id'], 1, 250, 'D', 'on', 0);

        $this->assertNoUndefinedLookupVariable($res['warnings']);
        $this->assertCount(1, self::rows('SELECT id FROM ordrelinjer WHERE ordre_id = $1 AND vare_id = $2', [$order['id'], $item['id']]));
    }

    /** A line id on a debtor order: the quantity goes on that line, no new line. */
    public function test_adding_to_an_edited_debtor_line_still_raises_its_quantity(): void
    {
        $item = self::$fx->item(['salgspris' => 100.00, 'stocked' => false]);
        $order = self::$fx->order(self::$fx->debtor(), []);
        $this->add($order['id'], $item['id'], 2, 100, 'DO', '', 0);
        $first = self::one('SELECT id FROM ordrelinjer WHERE ordre_id = $1 AND vare_id = $2', [$order['id'], $item['id']]);
        $this->assertNotNull($first);

        $res = $this->add($order['id'], $item['id'], 3, 100, 'DO', '', (int)$first['id']);

        $this->assertNoUndefinedLookupVariable($res['warnings']);
        $lines = self::rows('SELECT id, antal FROM ordrelinjer WHERE ordre_id = $1 AND vare_id = $2', [$order['id'], $item['id']]);
        $this->assertCount(1, $lines, 'no second line');
        $this->assertSame((int)$first['id'], (int)$lines[0]['id']);
        $this->assertEqualsWithDelta(5.0, (float)$lines[0]['antal'], 0.0001, '2 + 3 on the edited line');
    }

    /** POS: the same item at the same price twice becomes one line with quantity 2. */
    public function test_identical_pos_lines_are_still_merged(): void
    {
        $item = self::$fx->item(['salgspris' => 60.00, 'stocked' => false]);
        $order = self::$fx->order(self::$fx->debtor(), [], ['art' => 'PO']);

        $this->add($order['id'], $item['id'], 1, 60, 'PO', '', 0);
        $res = $this->add($order['id'], $item['id'], 1, 60, 'PO', '', 0);

        $this->assertNoUndefinedLookupVariable($res['warnings']);
        $lines = self::rows('SELECT antal FROM ordrelinjer WHERE ordre_id = $1 AND vare_id = $2', [$order['id'], $item['id']]);
        $this->assertCount(1, $lines, 'one line');
        $this->assertEqualsWithDelta(2.0, (float)$lines[0]['antal'], 0.0001);
    }

    /** POS with add-ons: the same tab-separated selection twice is one line, another selection of the same item and price is its own line. */
    public function test_pos_lines_with_the_same_add_on_selection_are_merged(): void
    {
        $item = self::$fx->item(['salgspris' => 60.00, 'stocked' => false]);
        $addOnA = self::$fx->item(['salgspris' => 5.00, 'stocked' => false]);
        $addOnB = self::$fx->item(['salgspris' => 7.00, 'stocked' => false]);
        $order = self::$fx->order(self::$fx->debtor(), [], ['art' => 'PO']);
        $same = $addOnA['id'] . '|' . $addOnB['id'];
        $other = $addOnB['id'] . '|' . $addOnA['id'];

        $this->add($order['id'], $item['id'], 1, 60, 'PO', '', 0, $same);
        $second = $this->add($order['id'], $item['id'], 1, 60, 'PO', '', 0, $same);
        $third = $this->add($order['id'], $item['id'], 1, 60, 'PO', '', 0, $other);

        $this->assertNoUndefinedLookupVariable($second['warnings']);
        $this->assertNoUndefinedLookupVariable($third['warnings']);
        $lines = self::rows('SELECT antal, tilfravalg FROM ordrelinjer WHERE ordre_id = $1 AND vare_id = $2 ORDER BY id', [$order['id'], $item['id']]);
        $this->assertCount(2, $lines, 'one line per selection');
        $this->assertSame($addOnA['id'] . "\t" . $addOnB['id'], (string)$lines[0]['tilfravalg'], 'the selection is stored with its tabs and order');
        $this->assertEqualsWithDelta(2.0, (float)$lines[0]['antal'], 0.0001, 'the same selection twice');
        $this->assertSame($addOnB['id'] . "\t" . $addOnA['id'], (string)$lines[1]['tilfravalg']);
        $this->assertEqualsWithDelta(1.0, (float)$lines[1]['antal'], 0.0001, 'the other selection');
    }
}
