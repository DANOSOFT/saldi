<?php
// tests/characterization/debitor/PosGroupDiscountLineTotalsTest.test.php
//
// SST-1115: «Korrektion» of a POS receipt with a rabatgruppe discount refunded too much.
//
// When a sale is closed, settlePOS.php writes a rabatgruppe's amount discount onto the group's lines as rabat
// without VAT and rabatart 'amount' (50 with VAT becomes 40), while the item's own quantity discount (m_rabat)
// stays on the line. krediter_pos() copies those columns to the return. The POS screen's line list
// (showPosLines/ordrelinjerDataII.php) only added VAT to an amount discount when the line had no m_rabat, so it
// took 40 off a gross price: the return of an item at 129.95 with 50 off came to -89.95 instead of -79.95.
//
// Each test draws an open POS order on the POS screen (support/run_pos_order_lines.php) and reads the sum it
// shows. The group lines are fixed; a line outside a rabatgruppe keeps today's sum, also one with both a
// quantity discount and an amount discount (a «*» discount on an item whose quantity discount is an amount).
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261216 CL/MMR Created.

use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class PosGroupDiscountLineTotalsTest extends CharacterizationTestCase
{
    /** @var array{id:int, kontonr:string} */
    private array $debtor;
    /** @var array{id:int, varenr:string, salgspris:float, kostpris:float, gruppe:int} 103.96, 129.95 with VAT */
    private array $item;
    /** ordrer.id before the test: everything above it is the test's own */
    private int $lastOrderId = 0;
    /** grupper id of the test's rabatgruppe */
    private int $discountGroupId = 0;
    /** kodenr of the test's rabatgruppe: 50 kr. with VAT from one piece */
    private int $discountGroup = 0;

    protected function setUp(): void
    {
        $this->debtor = self::$fx->debtor();
        $this->item = self::$fx->item(['salgspris' => 103.96, 'kostpris' => 50]);
        $max = self::one('SELECT COALESCE(max(id), 0) AS id FROM ordrer');
        $this->lastOrderId = (int)$max['id'];
        $max = self::one("SELECT COALESCE(max(kodenr), 0) AS kodenr FROM grupper WHERE art = 'VRG'");
        $this->discountGroup = max(9700, (int)$max['kodenr'] + 1);
        $row = self::one("INSERT INTO grupper (beskrivelse, kodenr, art, box1, box2, box3, fiscal_year) VALUES ('PosGroupDiscountLineTotalsTest', $1, 'VRG', 'amount', '50', '1', $2) RETURNING id",
            [$this->discountGroup, self::$fx->regnaar()]);
        $this->discountGroupId = (int)$row['id'];
    }

    protected function tearDown(): void
    {
        self::rows('DELETE FROM ordrelinjer WHERE ordre_id > $1', [$this->lastOrderId]);
        self::rows('DELETE FROM ordrer WHERE id > $1', [$this->lastOrderId]);
        self::rows('DELETE FROM varer WHERE id = $1', [$this->item['id']]);
        self::rows('DELETE FROM adresser WHERE id = $1', [$this->debtor['id']]);
        self::rows('DELETE FROM grupper WHERE id = $1', [$this->discountGroupId]);
    }

    /**
     * Draws an open POS order with one line of the item (103.96, 129.95 with VAT, 25 % VAT) and $columns on top, and
     * returns the sum the POS screen shows.
     *
     * @param array<string, int|float|string> $columns antal, rabat, rabatart, m_rabat, rabatgruppe
     */
    private function screenSum(array $columns): string
    {
        $orderId = self::$fx->order($this->debtor, [], ['art' => 'PO', 'status' => 0, 'momssats' => 25])['id'];
        $line = $columns + [
            'ordre_id' => $orderId, 'vare_id' => $this->item['id'], 'varenr' => $this->item['varenr'], 'beskrivelse' => 'pos line',
            'enhed' => 'stk', 'antal' => 1, 'pris' => 103.96, 'vat_price' => 129.95, 'kostpris' => 50, 'rabat' => 0,
            'rabatart' => '', 'momssats' => 25, 'procent' => 100, 'momsfri' => '', 'rabatgruppe' => 0, 'm_rabat' => 0,
            'posnr' => 1,
        ];
        $placeholders = array_map(static fn(int $n): string => '$' . $n, range(1, count($line)));
        self::rows('INSERT INTO ordrelinjer (' . implode(', ', array_keys($line)) . ') VALUES (' . implode(', ', $placeholders) . ')',
            array_values($line));
        $res = $this->runChildJson('run_pos_order_lines.php', [CharacterizationEnv::testDb(), $orderId]);
        // vis_pos_linjer() returns "sum rest rounded cost"
        $parts = explode(' ', (string)$res['result']);
        return number_format((float)$parts[0], 2, '.', '');
    }

    public function test_the_return_of_a_group_discount_line_gives_back_the_price_after_the_discount_with_vat(): void
    {
        // What krediter_pos() copies from a closed sale: rabat 40 without VAT, the item's m_rabat 50 and the rabatgruppe
        $sum = $this->screenSum(['antal' => -1, 'rabat' => 40, 'rabatart' => 'amount', 'm_rabat' => 50, 'rabatgruppe' => $this->discountGroup]);

        $this->assertSame('-79.95', $sum, 'the return takes the group discount off without VAT (129.95 - 40)');
    }

    public function test_an_open_group_line_with_a_star_discount_shows_what_the_sale_is_closed_with(): void
    {
        // An open sale: the item's own quantity discount set rabatart 'amount', and a «*» discount of 10 put rabat 10
        // on the line. settlePOS.php closes it at (103.96 - 10) x 1.25 = 117.45 and takes the group's 50 off.
        $sum = $this->screenSum(['antal' => 1, 'rabat' => 10, 'rabatart' => 'amount', 'm_rabat' => 50, 'rabatgruppe' => $this->discountGroup]);

        $this->assertSame('67.45', $sum);
    }

    /** @return array<string, array{array<string, int|float|string>, string}> */
    public static function linesOutsideARabatgruppe(): array
    {
        return [
            'a plain sale' => [[], '129.95'],
            'a plain return' => [['antal' => -1], '-129.95'],
            // 8 without VAT is 10 with VAT
            'an amount discount' => [['rabat' => 8, 'rabatart' => 'amount'], '119.95'],
            'a return with an amount discount' => [['antal' => -1, 'rabat' => 8, 'rabatart' => 'amount'], '-119.95'],
            'a percent discount' => [['rabat' => 20, 'rabatart' => 'percent'], '103.96'],
            // 8 without VAT is 10 with VAT
            'a quantity discount alone' => [['m_rabat' => 8, 'rabatart' => 'amount'], '119.95'],
            // Unchanged on purpose: the amount discount comes off as it is stored
            'a quantity discount and an amount discount' => [['rabat' => 5, 'rabatart' => 'amount', 'm_rabat' => 20], '124.95'],
        ];
    }

    /** @param array<string, int|float|string> $columns */
    #[DataProvider('linesOutsideARabatgruppe')]
    public function test_a_line_outside_a_rabatgruppe_keeps_its_sum(array $columns, string $expected): void
    {
        $this->assertSame($expected, $this->screenSum($columns));
    }
}
