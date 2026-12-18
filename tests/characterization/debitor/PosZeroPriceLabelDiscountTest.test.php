<?php
// tests/characterization/debitor/PosZeroPriceLabelDiscountTest.test.php
//
// SST-886: POS with «hop til pris» (settings jump2price = on). A Mit salg label with price 0 is scanned, the
// cashier types a price (100) and then «r» in the quantity field (or «100r» in the price field) to give a
// discount. The discount field never came: varescan() looked the label up again, found the label's price 0
// and jumped back to the price field, so the focus became pris_ny instead of rabat_ny and the typed price was
// dropped from the screen.
//
// What pos_ordre.php hands varescan() after it has read the form is fixed by the page:
// - the first scan: fokus varenr_ny, varenr_ny = the label's barcode, nothing else;
// - «r» in the quantity field after a typed price: pos_ordre.php turns antal_ny «r» (or «2r») into
//   fokus rabat_ny and antal_ny 1 (or 2), and pris_ny is the typed price («100r» in the price field ends the same way).
// Each test calls the real varescan() with that state (support/run_pos_item_scan.php) and reads the entry
// line it draws: the focus, and the inputs the next submit will send.
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261218 CL/MMR Created.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

/**
 * What support/run_pos_item_scan.php reports for one varescan() call.
 *
 * @phpstan-type ScanResult array{
 *   fokus: string,  The field the screen puts the focus on (antal_ny, pris_ny, rabat_ny ...).
 *   fields: array<string, array{
 *     type: string,          The input's type: text or hidden.
 *     value: string,         Its value.
 *     placeholder: ?string,  Its placeholder, or null when it has none.
 *   }>,  Every input on the entry line by name, the last one for a name that occurs twice (what PHP reads).
 *   returned: list<string>,  What varescan() returned: varenr, price and status.
 * }
 */
final class PosZeroPriceLabelDiscountTest extends CharacterizationTestCase
{
    /** @var array{id:int, kontonr:string} the seller who owns the labels */
    private array $seller;
    /** @var array{id:int, varenr:string} the seller's kommission item, without a price of its own */
    private array $commissionItem;
    /** @var array{id:int, varenr:string} a «div» item without a price */
    private array $divItem;
    private int $orderId = 0;
    /** ordrer.id before the test: everything above it is the test's own */
    private int $lastOrderId = 0;
    /** @var list<int> mylabel ids the test made */
    private array $labels = [];

    protected function setUp(): void
    {
        $this->seller = self::$fx->debtor();
        $this->commissionItem = self::$fx->item([
            'varenr' => 'kb001' . $this->seller['kontonr'], 'beskrivelse' => 'Kommission', 'salgspris' => 0, 'kostpris' => 0,
            'stocked' => false,
        ]);
        $this->divItem = self::$fx->item([
            'varenr' => 'div' . $this->seller['id'], 'beskrivelse' => 'Diverse', 'salgspris' => 0, 'kostpris' => 0, 'stocked' => false,
        ]);
        $max = self::one('SELECT COALESCE(max(id), 0) AS id FROM ordrer');
        $this->lastOrderId = (int)$max['id'];
        $this->orderId = self::$fx->order(['id' => 0, 'kontonr' => ''], [], ['art' => 'PO', 'status' => 0, 'momssats' => 25])['id'];
        self::rows('UPDATE ordrer SET konto_id = 0, kontonr = NULL, firmanavn = NULL WHERE id = $1', [$this->orderId]);
        $this->setJump2price('on');
    }

    protected function tearDown(): void
    {
        self::rows("DELETE FROM settings WHERE var_name = 'jump2price'");
        foreach ($this->labels as $label) {
            self::rows('DELETE FROM mylabel WHERE id = $1', [$label]);
        }
        self::rows('DELETE FROM ordrelinjer WHERE ordre_id > $1', [$this->lastOrderId]);
        self::rows('DELETE FROM ordrer WHERE id > $1', [$this->lastOrderId]);
        self::rows('DELETE FROM varer WHERE id IN ($1, $2)', [$this->commissionItem['id'], $this->divItem['id']]);
        self::rows('DELETE FROM adresser WHERE id = $1', [$this->seller['id']]);
    }

    private function setJump2price(string $value): void
    {
        self::rows("DELETE FROM settings WHERE var_name = 'jump2price'");
        if ($value !== '') {
            self::rows("INSERT INTO settings (var_name, var_grp, var_value) VALUES ('jump2price', 'POS', $1)", [$value]);
        }
    }

    /** A Mit salg label of the seller with $price, and its barcode: the label id (7 digits) and the price in øre (6 hex digits). */
    private function label(float $price): string
    {
        $row = self::one(
            "INSERT INTO mylabel (account_id, price, description, barcode, hidden, created) VALUES ($1, $2, 'Blå kjole', '', false, '') RETURNING id",
            [$this->seller['id'], $price]
        );
        $id = (int)$row['id'];
        $this->labels[] = $id;
        $barcode = str_pad((string)$id, 7, '0', STR_PAD_LEFT) . str_pad(strtoupper(dechex((int)round($price * 100))), 6, '0', STR_PAD_LEFT);
        self::rows('UPDATE mylabel SET barcode = $1 WHERE id = $2', [$barcode, $id]);
        return $barcode;
    }

    /**
     * Calls varescan() with the state pos_ordre.php hands it and returns the focus and the entry line's inputs.
     *
     * @param array<string, string> $post the submitted form
     * @return ScanResult
     */
    private function scan(string $fokus, string $varenr, string $antal, string $pris, array $post): array
    {
        return $this->runChildJson('run_pos_item_scan.php', [CharacterizationEnv::testDb(), $this->orderId, json_encode([
            'fokus' => $fokus, 'varenr_ny' => $varenr, 'antal_ny' => $antal, 'pris_ny' => $pris, 'post' => $post,
        ])]);
    }

    /**
     * The first scan, as the empty POS screen submits it.
     *
     * @return ScanResult
     */
    private function firstScan(string $barcode): array
    {
        return $this->scan('varenr_ny', $barcode, '', '', ['fokus' => 'varenr_ny', 'varenr_ny' => $barcode, 'pris_old' => '0', 'sum' => '0']);
    }

    /**
     * The submit after the first scan: the form the first scan drew, with $price typed in the price field and
     * $qty (fx «r» or «2r») in the quantity field, passed on in the state pos_ordre.php then hands varescan().
     *
     * @param ScanResult $first the first scan
     * @return ScanResult
     */
    private function discountAfterTypedPrice(array $first, string $varenr, string $price, string $qty): array
    {
        $post = [];
        foreach ($first['fields'] as $name => $field) {
            $post[$name] = $field['value'];
        }
        $post['pris_ny'] = $price;
        $post['antal_ny'] = $qty;
        // pos_ordre.php: a typed price sets fokus antal_ny, and «r» at the end of the quantity makes it rabat_ny
        $antal = strlen($qty) > 1 ? substr($qty, 0, -1) : '1';
        return $this->scan('rabat_ny', $varenr, $antal, $price, $post);
    }

    /** @param ScanResult $res */
    private function assertDiscountFieldOpen(array $res, string $price, string $qty): void
    {
        $this->assertSame('rabat_ny', $res['fokus'], 'the focus goes to the discount field');
        $this->assertSame('text', $res['fields']['rabat_ny']['type'] ?? null, 'the discount field is drawn');
        $this->assertSame($price, $res['fields']['pris_old']['value'] ?? null, 'the typed price is sent on with the discount');
        $this->assertSame($price, $res['fields']['pris_ny']['placeholder'] ?? null, 'the typed price is shown');
        $this->assertSame($qty, $res['fields']['antal_ny']['value'] ?? null, 'the quantity is kept');
    }

    public function test_the_first_scan_of_a_zero_price_label_still_jumps_to_the_price_field(): void
    {
        $res = $this->firstScan($this->label(0));

        $this->assertSame('pris_ny', $res['fokus']);
        $this->assertSame('text', $res['fields']['pris_ny']['type'] ?? null);
        $this->assertSame('1', $res['fields']['antal_ny']['value'] ?? null);
        $this->assertNotSame('text', $res['fields']['rabat_ny']['type'] ?? null, 'no discount field');
    }

    public function test_r_after_a_typed_price_on_a_zero_price_label_opens_the_discount_field(): void
    {
        $barcode = $this->label(0);
        $first = $this->firstScan($barcode);

        $res = $this->discountAfterTypedPrice($first, $barcode, '100', 'r');

        $this->assertDiscountFieldOpen($res, '100', '1');
        $this->assertSame($barcode, $res['fields']['barcodeNew']['value'] ?? null, "the label's barcode stays on the line");
        $this->assertSame($this->commissionItem['varenr'], $res['fields']['varenr_ny']['value'] ?? null, "the seller's kommission item");
        $this->assertSame('Blå kjole', $res['fields']['beskrivelse_ny']['value'] ?? null, "the label's description stays on the line");
    }

    public function test_a_quantity_typed_with_r_is_kept_on_a_zero_price_label(): void
    {
        $barcode = $this->label(0);
        $first = $this->firstScan($barcode);

        $this->assertDiscountFieldOpen($this->discountAfterTypedPrice($first, $barcode, '100', '2r'), '100', '2');
    }

    public function test_r_without_a_price_on_a_zero_price_label_goes_to_the_price_field(): void
    {
        $barcode = $this->label(0);
        $first = $this->firstScan($barcode);

        $res = $this->discountAfterTypedPrice($first, $barcode, '', 'r');

        $this->assertSame('pris_ny', $res['fokus'], 'there is no price to give a discount on yet');
        $this->assertNotSame('text', $res['fields']['rabat_ny']['type'] ?? null, 'no discount field');
    }

    public function test_r_after_a_typed_price_on_a_div_item_opens_the_discount_field(): void
    {
        $varenr = $this->divItem['varenr'];
        $first = $this->firstScan($varenr);
        $this->assertSame('pris_ny', $first['fokus']);

        $this->assertDiscountFieldOpen($this->discountAfterTypedPrice($first, $varenr, '100', 'r'), '100', '1');
    }

    public function test_r_on_a_label_with_a_price_opens_the_discount_field(): void
    {
        $barcode = $this->label(50);
        $first = $this->firstScan($barcode);
        $this->assertSame('antal_ny', $first['fokus'], 'a label with a price does not jump');

        $res = $this->discountAfterTypedPrice($first, $barcode, '50', 'r');

        $this->assertSame('rabat_ny', $res['fokus']);
        $this->assertSame('text', $res['fields']['rabat_ny']['type'] ?? null);
    }

    public function test_without_jump2price_a_zero_price_label_is_not_moved_to_the_price_field(): void
    {
        $this->setJump2price('');
        $barcode = $this->label(0);

        $first = $this->firstScan($barcode);
        $this->assertSame('antal_ny', $first['fokus']);

        $this->assertDiscountFieldOpen($this->discountAfterTypedPrice($first, $barcode, '100', 'r'), '100', '1');
    }
}
