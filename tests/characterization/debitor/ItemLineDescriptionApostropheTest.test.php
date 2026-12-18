<?php
// tests/characterization/debitor/ItemLineDescriptionApostropheTest.test.php
//
// Regression test for SST-1177: an apostrophe in an item line's description.
//
// opret_ordrelinje() (includes/ordrefunc.php) puts an item line's description into its INSERT as the caller
// hands it over, so the callers escape it. Two callers handed the item's description over raw:
//
//  - the Stripe paid-invoice import, ExternalPaidInvoiceImportService::insertOrderLines(), with the line's
//    description from the request or, without one, the item's own. The INSERT failed, the VAT update after it
//    failed on the aborted transaction, and the import answered 422 and rolled everything back;
//  - the Porto line debitor/ordre.php adds to a new order from the item in «Varenr. for porto» (settings
//    porto_varnr), on an order opened from the customer (ordre.php?konto_id=) and on an order saved from the
//    customer form. The line was not stored.
//
// Both now escape the description, and the line is stored exactly as the item or the request has it. The Porto
// item number from the settings is escaped too, so an alias with an apostrophe finds its item. An item
// line typed on the order page, a caller that already escapes, still stores one apostrophe, not two.
//
// The import runs in a child process (support/run_external_paid_invoice.php), the order page through
// support/run_debitor_order_page.php. Every value is made up; nothing is sent to Stripe or anywhere else.
//
// Requires the docker-compose stack (or the local test PostgreSQL) - skips cleanly otherwise.
//
// History:
// 20261217 CL/MMR SST-1177 Created.
//                 «Varenr. for porto» with an apostrophe (an item alias) finds its item on both Porto paths (Codex review).
// 20261218 CL/MMR SST-1177 LATIN9 installation: stored text whose bytes are also valid UTF-8 (C6 A7) keeps them on both Porto paths and in the import's fallback to the item's description (Saul's review).

use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/../support/CharacterizationTestCase.php';
require_once __DIR__ . '/../support/PageForm.php';

final class ItemLineDescriptionApostropheTest extends CharacterizationTestCase
{
    /** @var list<array{0:string, 1:array}> the statements that put back what a test changed */
    private array $restore = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        // The import reads adresser.sprog; a fresh test installation may lack the column (and oprettet_af, which a
        // new debtor needs). The tenant belongs to this class and is dropped afterwards.
        self::rows("ALTER TABLE adresser ADD COLUMN IF NOT EXISTS sprog varchar(10)");
        self::rows("ALTER TABLE adresser ADD COLUMN IF NOT EXISTS oprettet_af varchar(64)");
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->restore) as [$sql, $params]) {
            self::rows($sql, $params);
        }
        $this->restore = [];
    }

    /** @param string $charset The installation's charset (e.g. LATIN9), or '' for the stack's own. */
    private function page(string $query, array $post = [], string $charset = ''): string
    {
        $args = [$query, CharacterizationEnv::sessionId(), $post === [] ? '' : http_build_query($post), 'debitor/ordre.php'];
        if ($charset !== '') {
            $args[] = $charset;
        }
        $res = $this->runChildJson('run_debitor_order_page.php', $args);
        $this->assertStringNotContainsString('Fatal error', $res['html'], "debitor/ordre.php?$query crashed");
        return $res['html'];
    }

    /** settings porto_varnr (group ordre) set to $varenr until tearDown(). */
    private function portoItem(string $varenr): void
    {
        $old = self::one("SELECT id, var_value FROM settings WHERE var_name = 'porto_varnr' AND var_grp = 'ordre'");
        if ($old) {
            self::rows('UPDATE settings SET var_value = $1 WHERE id = $2', [$varenr, $old['id']]);
            $this->restore[] = ['UPDATE settings SET var_value = $1 WHERE id = $2', [$old['var_value'], $old['id']]];
        } else {
            self::rows("INSERT INTO settings (var_name, var_grp, var_value, var_description, user_id) VALUES ('porto_varnr', 'ordre', $1, 'chartest', 0)", [$varenr]);
            $this->restore[] = ["DELETE FROM settings WHERE var_name = 'porto_varnr' AND var_grp = 'ordre'", []];
        }
    }

    /** @return list<string> the descriptions of the order's lines, in position order */
    private static function descriptions(int $orderId): array
    {
        return array_column(self::rows('SELECT beskrivelse FROM ordrelinjer WHERE ordre_id = $1 ORDER BY posnr, id', [$orderId]), 'beskrivelse');
    }

    private static function newestOrderFor(int $debtorId): int
    {
        return (int)self::one('SELECT coalesce(max(id), 0) AS id FROM ordrer WHERE konto_id = $1', [$debtorId])['id'];
    }

    /** @return array<string, array{0:string}> the item's description, which the Porto line must keep */
    public static function portoDescriptions(): array
    {
        return [
            'one apostrophe' => ["Men's T-shirt"],
            'two apostrophes in a row' => ["Rock ''n'' roll"],
            'no apostrophe' => ['Plain porto'],
        ];
    }

    /**
     * An order opened from the customer (ordre.php?konto_id=) gets the Porto line with the porto item's description
     * exactly as the item has it.
     */
    #[DataProvider('portoDescriptions')]
    public function test_the_porto_line_of_an_order_opened_from_the_customer_keeps_the_description(string $description): void
    {
        $item = self::$fx->item(['beskrivelse' => $description, 'stocked' => false]);
        $this->portoItem($item['varenr']);
        $debtor = self::$fx->debtor();

        $this->page("konto_id={$debtor['id']}");

        $orderId = self::newestOrderFor($debtor['id']);
        $this->assertGreaterThan(0, $orderId, 'the order page made an order for the customer');
        $this->assertSame([$description], self::descriptions($orderId), 'the Porto line is stored with the item description, once');
    }

    /**
     * The order form as the page draws it for the customer, saved without an order id (debitor/ordre.php's second
     * Porto caller), with «Varenr. for porto» set to $setting only for the save.
     *
     * @param array{id:int, kontonr:string} $debtor
     * @param string $charset The installation's charset (e.g. LATIN9), or '' for the stack's own.
     * @return int the order the save made
     */
    private function orderSavedFromTheForm(array $debtor, string $setting, string $charset = ''): int
    {
        // The order that drawing the form made is removed again, so the save has no order id and creates the order.
        $form = PageForm::fields($this->page("konto_id={$debtor['id']}", [], $charset), 'ordre');
        self::rows('DELETE FROM ordrelinjer WHERE ordre_id IN (SELECT id FROM ordrer WHERE konto_id = $1)', [$debtor['id']]);
        self::rows('DELETE FROM ordrer WHERE konto_id = $1', [$debtor['id']]);
        $this->portoItem($setting);
        unset($form['id']);
        $form['konto_id'] = (string)$debtor['id'];
        $form['kontonr'] = $debtor['kontonr'];
        $form['firmanavn'] = 'Chartest Form ApS';
        $form['save'] = 'Gem';
        $this->page('', $form, $charset);

        $orderId = self::newestOrderFor($debtor['id']);
        $this->assertGreaterThan(0, $orderId, 'saving the form made an order for the customer');
        return $orderId;
    }

    /**
     * An order saved from the customer form without an order id (debitor/ordre.php's second Porto caller) gets the
     * Porto line too.
     */
    public function test_the_porto_line_of_an_order_saved_from_the_form_keeps_the_description(): void
    {
        $item = self::$fx->item(['beskrivelse' => "D'Angelo porto", 'stocked' => false]);
        $debtor = self::$fx->debtor(['firmanavn' => 'Chartest Form ApS']);

        $orderId = $this->orderSavedFromTheForm($debtor, $item['varenr']);

        $this->assertSame(["D'Angelo porto"], self::descriptions($orderId), 'the Porto line is stored with the item description, once');
    }

    /** An item whose alias (varenr_alias) has an apostrophe, for «Varenr. for porto». */
    private function itemWithQuotedAlias(string $description): string
    {
        $item = self::$fx->item(['beskrivelse' => $description, 'stocked' => false]);
        $alias = "O'Porto " . $item['id'];
        self::rows('UPDATE varer SET varenr_alias = $1 WHERE id = $2', [$alias, $item['id']]);
        return $alias;
    }

    /** «Varenr. for porto» with an apostrophe finds its item on an order opened from the customer. */
    public function test_a_porto_item_number_with_an_apostrophe_finds_the_item_on_an_order_opened_from_the_customer(): void
    {
        $this->portoItem($this->itemWithQuotedAlias('Alias porto'));
        $debtor = self::$fx->debtor();

        $this->page("konto_id={$debtor['id']}");

        $orderId = self::newestOrderFor($debtor['id']);
        $this->assertGreaterThan(0, $orderId, 'the order page made an order for the customer');
        $this->assertSame(['Alias porto'], self::descriptions($orderId), 'the Porto item is found by its quoted alias');
    }

    /** «Varenr. for porto» with an apostrophe finds its item on an order saved from the form. */
    public function test_a_porto_item_number_with_an_apostrophe_finds_the_item_on_an_order_saved_from_the_form(): void
    {
        $alias = $this->itemWithQuotedAlias("Men's alias porto");
        $debtor = self::$fx->debtor(['firmanavn' => 'Chartest Form ApS']);

        $orderId = $this->orderSavedFromTheForm($debtor, $alias);

        $this->assertSame(["Men's alias porto"], self::descriptions($orderId), 'the Porto item is found by its quoted alias');
    }

    /** @return array<string, array{0:string}> the two Porto paths: an order opened from the customer, an order saved from the form */
    public static function portoPaths(): array
    {
        return [
            'order opened from the customer' => ['opened'],
            'order saved from the form' => ['saved'],
        ];
    }

    /**
     * On a LATIN9 installation the Porto item number (an alias) and the item's description are read from the database
     * in the connection's encoding. Their bytes can also be valid UTF-8: Æ§ is C6 A7 (U+01A7). Escaped as typed input
     * (db_escape_string() without false) they were converted to Windows-1252: the description was stored as «Gebyr ?2»
     * and the alias found no item. Escaped with false, the line keeps the description exactly, apostrophe included.
     */
    #[DataProvider('portoPaths')]
    public function test_the_porto_line_on_a_latin9_installation_keeps_the_stored_text(string $path): void
    {
        $item = self::$fx->item(['beskrivelse' => "Gebyr Æ§2 D'Angelo", 'stocked' => false]);
        $alias = 'Æ§porto' . $item['id'];
        self::rows('UPDATE varer SET varenr_alias = $1 WHERE id = $2', [$alias, $item['id']]);
        $debtor = self::$fx->debtor(['firmanavn' => 'Chartest Form ApS']);

        if ($path === 'opened') {
            $this->portoItem($alias);
            $this->page("konto_id={$debtor['id']}", [], 'LATIN9');
            $orderId = self::newestOrderFor($debtor['id']);
            $this->assertGreaterThan(0, $orderId, 'the order page made an order for the customer');
        } else {
            $orderId = $this->orderSavedFromTheForm($debtor, $alias, 'LATIN9');
        }

        $this->assertSame(["Gebyr Æ§2 D'Angelo"], self::descriptions($orderId), 'the Porto item is found by its alias and its description is stored exactly');
    }

    /**
     * The control: an item typed into the new line on the order page is escaped by the page itself, and its
     * description is still stored with one apostrophe, not two.
     */
    public function test_an_item_typed_on_the_order_page_keeps_one_apostrophe(): void
    {
        $item = self::$fx->item(['beskrivelse' => "Men's T-shirt", 'stocked' => false]);
        $debtor = self::$fx->debtor();
        $order = self::$fx->order($debtor, []);

        $form = PageForm::fields($this->page("id={$order['id']}"), 'ordre');
        $form['vare0'] = $item['varenr'];
        $form['dkan0'] = '1';
        $form['save'] = 'Gem';
        $this->page("id={$order['id']}", $form);

        $this->assertSame(["Men's T-shirt"], self::descriptions($order['id']), 'the typed item line keeps one apostrophe');
    }

    // ------------------------------------------------------------------ Stripe paid-invoice import

    /** The card clearing account (grupper DIV 3 box10) set to a finance account until tearDown(). */
    private function cardClearingAccount(): void
    {
        $account = self::$fx->plainAccounts(1)[0];
        $div = self::one("SELECT id, box10 FROM grupper WHERE art = 'DIV' AND kodenr = '3'");
        if ($div) {
            self::rows('UPDATE grupper SET box10 = $1 WHERE id = $2', [(string)$account, $div['id']]);
            $this->restore[] = ['UPDATE grupper SET box10 = $1 WHERE id = $2', [$div['box10'], $div['id']]];
        } else {
            self::rows("INSERT INTO grupper (beskrivelse, kodenr, art, box10) VALUES ('chartest', '3', 'DIV', $1)", [(string)$account]);
            $this->restore[] = ["DELETE FROM grupper WHERE art = 'DIV' AND kodenr = '3' AND beskrivelse = 'chartest'", []];
        }
    }

    /** A date inside the test's fiscal year. */
    private static function invoiceDate(): string
    {
        $ra = self::one("SELECT box1, box2 FROM grupper WHERE art = 'RA' AND kodenr = $1", [(string)self::$regnaar]);
        return sprintf('%04d-%02d-15', (int)$ra['box2'], (int)$ra['box1']);
    }

    /**
     * One paid invoice for 1 x the item, 100,00 + 25 % VAT, from a made-up customer.
     *
     * @param array{varenr:string} $item
     */
    private static function payload(string $externalId, array $item, ?string $description): array
    {
        $group = self::one("SELECT kodenr FROM grupper WHERE art = 'DG' AND fiscal_year = $1 ORDER BY kodenr LIMIT 1", [self::$regnaar]);
        $line = ['sku' => $item['varenr'], 'quantity' => '1', 'netOre' => 10000, 'vatOre' => 2500, 'grossOre' => 12500];
        if ($description !== null) {
            $line['description'] = $description;
        }
        return [
            'externalInvoiceId' => $externalId,
            'payloadHash' => 'hash-' . $externalId,
            'invoiceDate' => self::invoiceDate(),
            'currency' => 'DKK',
            'totals' => ['netOre' => 10000, 'vatOre' => 2500, 'grossOre' => 12500],
            'customer' => [
                'companyName' => 'Chartest Stripe ApS',
                'contactName' => 'Test Person',
                'address1' => 'Testvej 1',
                'address2' => '',
                'postalCode' => '8000',
                'city' => 'Aarhus',
                'country' => 'Denmark',
                'cvr' => '11223344',
                'email' => 'stripe@example.invalid',
                'phone' => '11223344',
                'groupCode' => (int)$group['kodenr'],
            ],
            'lines' => [$line],
        ];
    }

    /** @return array<string, array{0:?string, 1:string}> the description sent (null: the item's own is used), and what the line must store */
    public static function importDescriptions(): array
    {
        return [
            "the item's description with an apostrophe" => [null, "Men's T-shirt"],
            'a sent description with an apostrophe' => ["D'Angelo", "D'Angelo"],
            'a sent description with two apostrophes in a row' => ["Rock ''n'' roll", "Rock ''n'' roll"],
            'a sent description without an apostrophe' => ['Consulting July', 'Consulting July'],
        ];
    }

    /**
     * The import stores the line with the description exactly as sent, or as the item has it, and posts the invoice.
     */
    #[DataProvider('importDescriptions')]
    public function test_the_stripe_import_stores_the_description_as_sent(?string $sent, string $stored): void
    {
        $this->cardClearingAccount();
        $item = self::$fx->item(['beskrivelse' => "Men's T-shirt", 'stocked' => false, 'salgspris' => 100.00]);
        $externalId = 'in_chartest' . bin2hex(random_bytes(6));

        $answer = $this->runChildJson('run_external_paid_invoice.php',
            [CharacterizationEnv::testDb(), json_encode(self::payload($externalId, $item, $sent))]);

        $this->assertTrue($answer['ok'], 'the import is accepted: ' . json_encode($answer));
        $order = self::one("SELECT id, status FROM ordrer WHERE kundeordnr = $1 AND shop_status = 'stripe_paid_bridge'", [$externalId]);
        $this->assertNotNull($order, 'the imported invoice is stored');
        $this->assertSame([$stored], self::descriptions((int)$order['id']), 'the line keeps the description exactly');
    }

    /** @return array<string, array{0:?string, 1:string}> on a LATIN9 installation: the description sent (null: the item's own), and what the line must store */
    public static function latin9ImportDescriptions(): array
    {
        return [
            "the item's stored description with C6 A7" => [null, "Gebyr Æ§2 D'Angelo"],
            'a sent description with Danish letters' => ["Æble D'Angelo", "Æble D'Angelo"],
        ];
    }

    /**
     * On a LATIN9 installation the import escapes the request's text as typed input (UTF-8 from the API, converted to
     * the connection's encoding) and the item's own description, read from the database, with false. Both lines keep
     * the text exactly.
     */
    #[DataProvider('latin9ImportDescriptions')]
    public function test_the_stripe_import_on_a_latin9_installation_keeps_the_description(?string $sent, string $stored): void
    {
        $this->cardClearingAccount();
        $item = self::$fx->item(['beskrivelse' => "Gebyr Æ§2 D'Angelo", 'stocked' => false, 'salgspris' => 100.00]);
        $externalId = 'in_chartest' . bin2hex(random_bytes(6));

        $answer = $this->runChildJson('run_external_paid_invoice.php',
            [CharacterizationEnv::testDb(), json_encode(self::payload($externalId, $item, $sent)), 'LATIN9']);

        $this->assertTrue($answer['ok'], 'the import is accepted: ' . json_encode($answer));
        $order = self::one("SELECT id FROM ordrer WHERE kundeordnr = $1 AND shop_status = 'stripe_paid_bridge'", [$externalId]);
        $this->assertNotNull($order, 'the imported invoice is stored');
        $this->assertSame([$stored], self::descriptions((int)$order['id']), 'the line keeps the description exactly');
    }
}
