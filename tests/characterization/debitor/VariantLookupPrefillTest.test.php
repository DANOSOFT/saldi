<?php
// tests/characterization/debitor/VariantLookupPrefillTest.test.php
//
// SST-1176: a variant picked in the item lookup on a sales order opens debitor/ordre.php with
// ?vare_id=<item>&vsc=<the variant's barcode>. The barcode is only in variant_varer, but ordreside()
// prefilled the new line by looking it up in varer: three PHP warnings and a line without description
// or price, and on an order with prices incl. VAT an item group query with kodenr='' (an SQL error,
// «Uforudset hændelse» and an error mail). The line is now prefilled from the picked item, the
// variant's text and its own price, as opret_ordrelinje() saves it on Gem.
// The same block read the VAT-free flag of an ordinary item from the unset $r2.
//
// Each case is driven as a user drives it, through support/run_debitor_order_page.php.
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261219 CL/MMR SST-1176 Created.
// 20261219 CL/MMR SST-1176 A variant text with a double quote is shown and saved in full (Codex r1).

require_once __DIR__ . '/../support/CharacterizationTestCase.php';
require_once __DIR__ . '/../support/PageForm.php';

final class VariantLookupPrefillTest extends CharacterizationTestCase
{
    /** @var list<int> varer.id of the items a test made */
    private array $items = [];
    /** @var list<int> adresser.id of the customers a test made */
    private array $debtors = [];
    /** @var list<int> variant_typer.id of the variant types a test made */
    private array $variantTypes = [];
    /** @var array<int, string> item group kodenr => its box7 before a test made it VAT-free */
    private array $groupBox7 = [];
    /** ordrer.id before the test: everything above it is the test's own */
    private int $lastOrderId = 0;

    protected function setUp(): void
    {
        $max = self::one('SELECT COALESCE(max(id), 0) AS id FROM ordrer');
        $this->lastOrderId = (int)$max['id'];
    }

    protected function tearDown(): void
    {
        self::rows('DELETE FROM ordrelinjer WHERE ordre_id > $1', [$this->lastOrderId]);
        self::rows('DELETE FROM ordrer WHERE id > $1', [$this->lastOrderId]);
        if ($this->items) {
            $ids = '{' . implode(',', $this->items) . '}';
            self::rows('DELETE FROM batch_salg WHERE vare_id = ANY($1::int[])', [$ids]);
            self::rows('DELETE FROM reservation WHERE vare_id = ANY($1::int[])', [$ids]);
            self::rows('DELETE FROM variant_varer WHERE vare_id = ANY($1::int[])', [$ids]);
            self::rows('DELETE FROM varer WHERE id = ANY($1::int[])', [$ids]);
        }
        if ($this->variantTypes) {
            self::rows('DELETE FROM variant_typer WHERE id = ANY($1::int[])', ['{' . implode(',', $this->variantTypes) . '}']);
        }
        if ($this->debtors) {
            self::rows('DELETE FROM adresser WHERE id = ANY($1::int[])', ['{' . implode(',', $this->debtors) . '}']);
        }
        foreach ($this->groupBox7 as $kodenr => $box7) {
            self::rows("UPDATE grupper SET box7 = $1 WHERE art = 'VG' AND kodenr = $2 AND fiscal_year = $3", [$box7, (string)$kodenr, self::$fx->regnaar()]);
        }
        self::rows("DELETE FROM settings WHERE var_name = 'vatPrivateCustomers' AND var_grp = 'ordre'");
        $this->items = $this->debtors = $this->variantTypes = $this->groupBox7 = [];
    }

    /** @return array{id:int, varenr:string, gruppe:int, barcode:string} an item at 40 kr. with one variant ($text) at 80 kr. */
    private function itemWithVariant(string $text = 'Rød'): array
    {
        $item = self::$fx->item(['beskrivelse' => 'SST1176 bluse', 'salgspris' => 40.00, 'beholdning' => 10]);
        $this->items[] = (int)$item['id'];
        $type = self::one("INSERT INTO variant_typer (variant_id, shop_id, beskrivelse) VALUES (0, 0, $1) RETURNING id", [$text]);
        $this->variantTypes[] = (int)$type['id'];
        $barcode = 'SST1176V' . $item['id'];
        self::rows(
            'INSERT INTO variant_varer (vare_id, variant_type, variant_beholdning, variant_stregkode, lager, variant_salgspris, variant_kostpris) VALUES ($1, $2, 0, $3, 0, 80, 0)',
            [$item['id'], $type['id'], $barcode]
        );
        return $item + ['barcode' => $barcode];
    }

    /** Prices on the order page incl. VAT for private customers (the test's customers are private). */
    private static function pricesInclVat(): void
    {
        self::rows("INSERT INTO settings (var_name, var_grp, var_value) VALUES ('vatPrivateCustomers', 'ordre', 'on')");
    }

    /** @return int ordrer.id of a new open order without lines */
    private function emptyOrder(): int
    {
        $debtor = self::$fx->debtor();
        $this->debtors[] = (int)$debtor['id'];
        return (int)self::$fx->order($debtor, [], ['status' => 0])['id'];
    }

    /**
     * debitor/ordre.php: a GET of this query, or a POST of the order form to ordre.php?id=.
     *
     * @param array<string, string> $post
     * @return array{html:string, warnings:list<string>}
     */
    private function page(string $query, array $post = []): array
    {
        $res = $this->runChildJson(
            'run_debitor_order_page.php',
            [$query, CharacterizationEnv::sessionId(), $post === [] ? '' : http_build_query($post)]
        );
        $this->assertStringNotContainsString('Fatal error', $res['html'], "ordre.php?$query crashed");
        return ['html' => (string)$res['html'], 'warnings' => $res['warnings'] ?? []];
    }

    /** The request's warnings raised in debitor/ordre.php itself, and the SQL errors it ran into. */
    private static function pageProblems(array $page): array
    {
        $problems = array_values(array_filter($page['warnings'], static fn(string $w): bool =>
            str_starts_with($w, 'debitor/ordre.php:') || stripos($w, 'pg_query') !== false));
        if (stripos($page['html'], 'Uforudset') !== false) {
            $problems[] = 'the page shows «Uforudset hændelse»';
        }
        if (preg_match_all('/(invalid input syntax[^<"\n]*|syntax error[^<"\n]*)/i', $page['html'], $m)) {
            $problems = array_merge($problems, $m[1]);
        }
        return $problems;
    }

    /** @return array{beskrivelse:string, pris:string} the placeholders of the new line's Beskrivelse and Pris fields */
    private static function newLine(string $html): array
    {
        preg_match('/<textarea[^>]*name="beskrivelse0"[^>]*placeholder="([^"]*)"/', $html, $b);
        preg_match('/name="pris0" placeholder="([^"]*)"/', $html, $p);
        return ['beskrivelse' => html_entity_decode($b[1] ?? '', ENT_QUOTES, 'UTF-8'), 'pris' => $p[1] ?? ''];
    }

    /** @return list<array{vare_id:string, variant_id:string, pris:string, beskrivelse:string}> the order's item lines */
    private static function lines(int $orderId): array
    {
        return self::rows('SELECT vare_id, variant_id, pris::float8 AS pris, beskrivelse FROM ordrelinjer WHERE ordre_id = $1 AND posnr > 0 ORDER BY id', [$orderId]);
    }

    /** @return array<string, array{bool, string}> prices excl. or incl. VAT, and the variant's price as the new line shows it */
    public static function vatModes(): array
    {
        return [
            'prices excl. VAT' => [false, '80,00'],
            'prices incl. VAT' => [true, '100,00'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('vatModes')]
    public function test_a_variant_picked_in_the_lookup_prefills_its_text_and_price(bool $inclVat, string $shownPrice): void
    {
        if ($inclVat) {
            self::pricesInclVat();
        }
        $item = $this->itemWithVariant();
        $orderId = $this->emptyOrder();

        $picked = $this->page("id=$orderId&vare_id={$item['id']}&vsc=" . urlencode($item['barcode']));

        $this->assertSame([], self::pageProblems($picked), 'opening the order with the picked variant raises no warning or SQL error');
        $this->assertSame(['beskrivelse' => 'SST1176 bluse Rød', 'pris' => $shownPrice], self::newLine($picked['html']),
            'the new line shows the item\'s description with the variant\'s text, and the variant\'s own price');
        $form = PageForm::fields($picked['html'], 'ordre');
        $this->assertSame($item['barcode'], $form['vare0'] ?? '', 'the new line holds the variant\'s barcode');

        $form['save'] = 'Gem';
        $saved = $this->page("id=$orderId", $form);

        $this->assertSame([], array_filter(self::pageProblems($saved), static fn(string $p): bool => stripos($p, 'pg_query') !== false || stripos($p, 'syntax') !== false),
            'Gem runs no broken SQL');
        $lines = self::lines($orderId);
        $this->assertCount(1, $lines, 'Gem adds the variant as one line');
        $this->assertSame((string)$item['id'], $lines[0]['vare_id']);
        $this->assertGreaterThan(0, (int)$lines[0]['variant_id'], 'the line is the variant');
        $this->assertEqualsWithDelta(80.0, (float)$lines[0]['pris'], 0.001, 'the line keeps the variant\'s price, 80 excl. VAT');
    }

    /** An item with a quantity discount keeps the item's price, as opret_ordrelinje() saves it (SST-959). */
    public function test_a_variant_of_an_item_with_a_quantity_discount_shows_the_items_price(): void
    {
        $item = $this->itemWithVariant();
        self::rows("UPDATE varer SET m_antal = '2', m_rabat = '5', m_type = 'amount' WHERE id = $1", [$item['id']]);
        $orderId = $this->emptyOrder();

        $picked = $this->page("id=$orderId&vare_id={$item['id']}&vsc=" . urlencode($item['barcode']));

        $this->assertSame([], self::pageProblems($picked));
        $this->assertSame(['beskrivelse' => 'SST1176 bluse Rød', 'pris' => '40,00'], self::newLine($picked['html']));
    }

    public function test_an_ordinary_item_picked_in_the_lookup_is_prefilled_as_before(): void
    {
        self::pricesInclVat();
        $item = self::$fx->item(['beskrivelse' => 'SST1176 almindelig', 'salgspris' => 40.00]);
        $this->items[] = (int)$item['id'];
        $orderId = $this->emptyOrder();

        $picked = $this->page("id=$orderId&vare_id={$item['id']}");

        $this->assertSame([], self::pageProblems($picked));
        $this->assertSame(['beskrivelse' => 'SST1176 almindelig', 'pris' => '50,00'], self::newLine($picked['html']), 'the item\'s price incl. 25 % VAT');
    }

    public function test_a_vat_free_item_on_an_order_incl_vat_raises_no_warning(): void
    {
        self::pricesInclVat();
        $item = self::$fx->item(['beskrivelse' => 'SST1176 momsfri', 'salgspris' => 40.00]);
        $this->items[] = (int)$item['id'];
        $group = self::one("SELECT box7 FROM grupper WHERE art = 'VG' AND kodenr = $1 AND fiscal_year = $2", [(string)$item['gruppe'], self::$fx->regnaar()]);
        $this->groupBox7[$item['gruppe']] = (string)($group['box7'] ?? '');
        self::rows("UPDATE grupper SET box7 = 'on' WHERE art = 'VG' AND kodenr = $1 AND fiscal_year = $2", [(string)$item['gruppe'], self::$fx->regnaar()]);
        $orderId = $this->emptyOrder();

        $picked = $this->page("id=$orderId&vare_id={$item['id']}");

        $this->assertSame([], self::pageProblems($picked), 'no «Undefined variable $r2»');
        $this->assertSame(['beskrivelse' => 'SST1176 momsfri', 'pris' => '40,00'], self::newLine($picked['html']), 'no VAT on a VAT-free item');
    }

    /** The description is an attribute value: a double quote in the variant's text (an inch mark) does not end it. */
    public function test_a_variant_text_with_a_double_quote_is_shown_and_saved_in_full(): void
    {
        $item = $this->itemWithVariant('12" Rød');
        $orderId = $this->emptyOrder();

        $picked = $this->page("id=$orderId&vare_id={$item['id']}&vsc=" . urlencode($item['barcode']));

        $this->assertSame([], self::pageProblems($picked));
        $this->assertSame(['beskrivelse' => 'SST1176 bluse 12" Rød', 'pris' => '80,00'], self::newLine($picked['html']),
            'the placeholder holds the whole text');

        $form = PageForm::fields($picked['html'], 'ordre');
        $form['save'] = 'Gem';
        $this->page("id=$orderId", $form);
        $lines = self::lines($orderId);
        $this->assertCount(1, $lines);
        $this->assertSame('SST1176 bluse 12" Rød', $lines[0]['beskrivelse'], 'Gem saves the whole text, raw');
    }
}
