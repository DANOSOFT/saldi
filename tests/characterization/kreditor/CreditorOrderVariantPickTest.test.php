<?php
// tests/characterization/kreditor/CreditorOrderVariantPickTest.test.php
//
// SST-1042: a variant picked in the «Varenr.» search list of a purchase order.
//
// The search list (javascript/kreditorOrdreAutocomplete.js) opens ordre.php?id=…&vare_id=… for the row that was picked.
// A variant row carried only the item's id, so the line was saved as the plain item: no variant_id and no variant text,
// and «Modtag» put the goods on the item instead of the variant. The variant barcode typed in «Varenr.» + Enter has
// always given the variant. A variant row now also sends its barcode (variant_stregkode), and the GET vare_id branch
// of kreditor/ordre.php gives the line the variant, when the barcode is a variant of the picked item.
//
// Each test drives kreditor/ordre.php in a child process (support/run_kreditor_ordre_page.php) against its own tenant,
// with made-up items and variants, and reads the line back. A request fails the test on an SQL error, a fatal, or a
// PHP diagnostic in the code SST-1042 added.
//
// Requires the test PostgreSQL server - skips cleanly otherwise.
//
// History:
// 20261217 CL/MMR SST-1042 Created: variant pick on a draft, on an approved order with «Modtag», on a new order without a supplier, the barcode + Enter path for comparison, and a barcode that is not a variant of the item.
//                 Live twin: live has no SST-1024, so a line added to an approved order starts with «Modtag» empty.
//                 The Modtag test fills it in as the user does before it receives.
// 20261217 CL/MMR SST-1042 Codex round 1: two variants of one item whose barcodes differ only in case; the picked one is stored and received, and a barcode matching both only regardless of case gives the plain item.
// 20261217 CL/MMR SST-1042 Codex round 2: a stored barcode with a space at the end, alone or beside a barcode that differs only in case, and two barcodes that are the same once trimmed.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';
require_once __DIR__ . '/../support/PageForm.php';

final class CreditorOrderVariantPickTest extends CharacterizationTestCase
{
    private static int $request = 0;

    /**
     * One request to kreditor/ordre.php; returns the page it rendered.
     *
     * @param array<string, mixed> $get
     * @param array<string, mixed> $post
     */
    private static function page(array $get, array $post = []): string
    {
        $dir = sys_get_temp_dir() . '/chartest-sst1042-' . getmypid();
        if (!is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $n = ++self::$request;
        $requestFile = "$dir/request$n.json";
        $pageFile = "$dir/page$n.html";
        file_put_contents($requestFile, json_encode(['get' => $get, 'post' => $post]));
        $res = self::runChild('run_kreditor_ordre_page.php', [$requestFile, CharacterizationEnv::sessionId(), $pageFile]);
        self::assertStringContainsString('CHARTEST_PAGE_DONE', $res['stdout'], "the page did not finish.\nstderr: {$res['stderr']}");
        $page = (string)file_get_contents($pageFile);
        $diagnostics = json_decode((string)file_get_contents("$pageFile.diagnostics.json"), true);
        self::assertIsArray($diagnostics, 'the runner wrote no diagnostics');
        foreach ([$requestFile, $pageFile, "$pageFile.diagnostics.json"] as $file) {
            self::assertTrue(unlink($file), "could not remove $file");
        }
        self::assertTrue(rmdir($dir), "could not remove $dir");

        $request = json_encode(['get' => $get, 'post' => array_keys($post)]);
        self::assertStringNotContainsString('db_select failed', $res['stderr'], "SQL error in $request");
        self::assertStringNotContainsString('db_modify failed', $res['stderr'], "SQL error in $request");
        $ticketLines = self::ticketLines();
        foreach ($diagnostics as $d) {
            $where = "{$d['message']} at {$d['file']}:{$d['line']} in $request";
            self::assertStringNotContainsString('Query failed', $d['message'], "SQL error: $where");
            self::assertNotContains($d['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], "fatal: $where");
            $file = realpath($d['file']) ?: $d['file'];
            self::assertFalse(isset($ticketLines[$file][$d['line']]), "diagnostic in the code SST-1042 added: $where");
        }
        return $page;
    }

    /** @var array<string, array<int, true>>|null */
    private static ?array $ticketLines = null;

    /**
     * The lines of kreditor/ordre.php that SST-1042 added: pickedItemVariant() and every line that uses its result.
     *
     * @return array<string, array<int, true>> realpath => line number => true
     */
    private static function ticketLines(): array
    {
        if (self::$ticketLines !== null) {
            return self::$ticketLines;
        }
        $ordre = realpath(CharacterizationEnv::repoRoot() . '/kreditor/ordre.php');
        $result = [$ordre => []];
        $inFunction = false;
        foreach (explode("\n", (string)file_get_contents($ordre)) as $i => $text) {
            if (str_starts_with($text, 'function pickedItemVariant(')) {
                $inFunction = true;
            }
            if ($inFunction || str_contains($text, '$pickedVariant')) {
                $result[$ordre][$i + 1] = true;
            }
            if ($inFunction && rtrim($text) === '}') {
                $inFunction = false;
            }
        }
        return self::$ticketLines = $result;
    }

    /** The diagnostics check above only means something while it finds the code SST-1042 added. */
    public function test_the_diagnostics_check_finds_the_ticket_code(): void
    {
        $this->assertGreaterThan(20, count(array_values(self::ticketLines())[0]), 'the SST-1042 code is no longer found in kreditor/ordre.php');
    }

    /**
     * An item with the variant group «Farve» and the variants «Rød» and «Blå», each with its own barcode.
     *
     * @return array{item: array, red: array{id: int, barcode: string}, blue: array{id: int, barcode: string}}
     */
    private static function itemWithVariants(string $tag): array
    {
        $item = self::$fx->item(['beskrivelse' => "Kuffert $tag"]);
        $group = self::one('INSERT INTO varianter (beskrivelse) VALUES ($1) RETURNING id', ['Farve']);
        $variants = [];
        foreach (['red' => 'Rød', 'blue' => 'Blå'] as $key => $value) {
            $type = self::one('INSERT INTO variant_typer (variant_id, beskrivelse) VALUES ($1, $2) RETURNING id', [$group['id'], $value]);
            $barcode = strtoupper("VAR$tag$key");
            $row = self::one(
                'INSERT INTO variant_varer (vare_id, variant_type, variant_stregkode, variant_beholdning) VALUES ($1, $2, $3, 0) RETURNING id',
                [$item['id'], $type['id'], $barcode]
            );
            $variants[$key] = ['id' => (int)$row['id'], 'barcode' => $barcode];
        }
        return ['item' => $item] + $variants;
    }

    /** @return array{variant_id: ?string, beskrivelse: string, antal: float, leveres: ?float} the line of an item on an order */
    private static function line(int $orderId, array $item): array
    {
        $rows = self::rows('SELECT variant_id, beskrivelse, antal, leveres FROM ordrelinjer WHERE ordre_id = $1 AND vare_id = $2', [$orderId, $item['id']]);
        self::assertCount(1, $rows, "expected one line for item {$item['varenr']} on order $orderId");
        $r = $rows[0];
        return [
            'variant_id' => $r['variant_id'],
            'beskrivelse' => (string)$r['beskrivelse'],
            'antal' => (float)$r['antal'],
            'leveres' => $r['leveres'] === null ? null : (float)$r['leveres'],
        ];
    }

    /** A pick in the search list, as kreditorOrdreAutocomplete.js sends it; a variant row adds its barcode. */
    private static function pick($orderId, array $item, ?string $barcode): string
    {
        $get = ['id' => (string)$orderId, 'vare_id' => (string)$item['id']];
        if ($barcode !== null) {
            $get['variant_stregkode'] = $barcode;
        }
        return self::page($get);
    }

    public function test_a_variant_row_gives_the_line_the_variant_and_its_text(): void
    {
        $v = self::itemWithVariants('A');
        $order = self::$fx->creditorOrder(self::$fx->creditor(), [], ['status' => 0])['id'];

        self::pick($order, $v['item'], $v['red']['barcode']);

        $line = self::line($order, $v['item']);
        $this->assertSame((string)$v['red']['id'], $line['variant_id'], 'the line does not carry the picked variant');
        $this->assertSame('Kuffert A, Farve:Rød', $line['beskrivelse']);
        $this->assertSame(1.0, $line['antal']);
    }

    /** The barcode + Enter path, which already gave the variant, and the pick now store the same line. */
    public function test_the_pick_stores_the_same_line_as_the_barcode_and_enter(): void
    {
        $v = self::itemWithVariants('B');
        $creditor = self::$fx->creditor();
        $typed = self::$fx->creditorOrder($creditor, [], ['status' => 0])['id'];
        $picked = self::$fx->creditorOrder($creditor, [], ['status' => 0])['id'];

        $form = PageForm::fields(self::page(['id' => (string)$typed]), 'ordre');
        $form['vare0'] = $v['blue']['barcode'];
        $form['save'] = 'Gem';
        self::page([], $form);
        self::pick($picked, $v['item'], $v['blue']['barcode']);

        $enter = self::line($typed, $v['item']);
        $this->assertSame((string)$v['blue']['id'], $enter['variant_id'], 'precondition: barcode + Enter gives the variant');
        $this->assertSame('Kuffert B, Farve:Blå', $enter['beskrivelse']);
        $this->assertSame($enter, self::line($picked, $v['item']));
    }

    /** The barcode is matched as the Enter path matches it, whatever its case. */
    public function test_the_barcode_is_matched_without_regard_to_case(): void
    {
        $v = self::itemWithVariants('C');
        $order = self::$fx->creditorOrder(self::$fx->creditor(), [], ['status' => 0])['id'];

        self::pick($order, $v['item'], strtolower($v['red']['barcode']));

        $this->assertSame((string)$v['red']['id'], self::line($order, $v['item'])['variant_id']);
    }

    /** A row without a variant, and a barcode that is not a variant of the picked item, give the plain item as before. */
    public function test_a_plain_row_or_another_items_barcode_gives_the_plain_item(): void
    {
        $v = self::itemWithVariants('D');
        $other = self::itemWithVariants('E');
        $creditor = self::$fx->creditor();
        $plain = self::$fx->creditorOrder($creditor, [], ['status' => 0])['id'];
        $foreign = self::$fx->creditorOrder($creditor, [], ['status' => 0])['id'];

        self::pick($plain, $v['item'], null);
        self::pick($foreign, $v['item'], $other['red']['barcode']);

        foreach ([$plain, $foreign] as $order) {
            $line = self::line($order, $v['item']);
            $this->assertNull($line['variant_id'], 'a line without a variant of its own item got one');
            $this->assertSame('Kuffert D', $line['beskrivelse']);
        }
    }

    /** On an approved order «Modtag» of the picked variant puts it on the variant's stock. */
    public function test_modtag_of_a_picked_variant_adds_to_the_variants_stock(): void
    {
        $v = self::itemWithVariants('F');
        $order = self::$fx->creditorOrder(self::$fx->creditor(), [], ['status' => 1])['id'];

        self::pick($order, $v['item'], $v['red']['barcode']);
        $this->assertSame((string)$v['red']['id'], self::line($order, $v['item'])['variant_id']);
        // Live has no SST-1024: the user types 1 in «Modtag» before receiving.
        self::rows('UPDATE ordrelinjer SET leveres = antal WHERE ordre_id = $1', [$order]);

        self::runChild('run_modtag_page.php', [$order, CharacterizationEnv::sessionId()]);

        $stock = self::one('SELECT variant_beholdning FROM variant_varer WHERE id = $1', [$v['red']['id']]);
        $this->assertSame(1.0, (float)$stock['variant_beholdning'], 'the received goods did not go to the variant');
        $other = self::one('SELECT variant_beholdning FROM variant_varer WHERE id = $1', [$v['blue']['id']]);
        $this->assertSame(0.0, (float)$other['variant_beholdning'], 'the other variant was received too');
        $batch = self::one('SELECT variant_id FROM batch_kob WHERE ordre_id = $1 AND vare_id = $2', [$order, $v['item']['id']]);
        $this->assertNotNull($batch, 'the receipt wrote no batch_kob row');
        $this->assertSame((string)$v['red']['id'], (string)$batch['variant_id']);
    }

    /**
     * Codex round 1: the item card lets two variants of one item have barcodes that differ only in case. The list shows
     * both rows and sends the picked row's barcode as stored, so the exact match is the variant, received on its stock.
     */
    public function test_two_barcodes_that_differ_only_in_case_give_the_picked_variant(): void
    {
        $v = self::itemWithVariants('H');
        $blueBarcode = strtolower($v['red']['barcode']); // the red barcode in lower case, on the blue variant (the higher id)
        self::rows('UPDATE variant_varer SET variant_stregkode = $1 WHERE id = $2', [$blueBarcode, $v['blue']['id']]);
        $creditor = self::$fx->creditor();
        $draft = self::$fx->creditorOrder($creditor, [], ['status' => 0])['id'];
        $approved = self::$fx->creditorOrder($creditor, [], ['status' => 1])['id'];

        self::pick($draft, $v['item'], $v['red']['barcode']);
        self::pick($approved, $v['item'], $blueBarcode);

        $red = self::line($draft, $v['item']);
        $this->assertSame((string)$v['red']['id'], $red['variant_id']);
        $this->assertSame('Kuffert H, Farve:Rød', $red['beskrivelse']);
        $blue = self::line($approved, $v['item']);
        $this->assertSame((string)$v['blue']['id'], $blue['variant_id'], 'the lower-case barcode gave the other variant');
        $this->assertSame('Kuffert H, Farve:Blå', $blue['beskrivelse']);

        self::rows('UPDATE ordrelinjer SET leveres = antal WHERE ordre_id = $1', [$approved]); // live has no SST-1024: the user types «Modtag»
        self::runChild('run_modtag_page.php', [$approved, CharacterizationEnv::sessionId()]);

        $this->assertSame(1.0, (float)self::one('SELECT variant_beholdning FROM variant_varer WHERE id = $1', [$v['blue']['id']])['variant_beholdning']);
        $this->assertSame(0.0, (float)self::one('SELECT variant_beholdning FROM variant_varer WHERE id = $1', [$v['red']['id']])['variant_beholdning']);
        $this->assertSame((string)$v['blue']['id'], (string)self::one('SELECT variant_id FROM batch_kob WHERE ordre_id = $1', [$approved])['variant_id']);
        $this->assertSame((string)$v['blue']['id'], (string)self::one('SELECT variant_id FROM lagerstatus WHERE vare_id = $1 AND beholdning <> 0', [$v['item']['id']])['variant_id']);
    }

    /** A barcode that matches two variants of the item only regardless of case is not guessed: the plain item. */
    public function test_a_barcode_matching_two_variants_only_regardless_of_case_gives_the_plain_item(): void
    {
        $v = self::itemWithVariants('I');
        self::rows('UPDATE variant_varer SET variant_stregkode = $1 WHERE id = $2', ['VARIX', $v['red']['id']]);
        self::rows('UPDATE variant_varer SET variant_stregkode = $1 WHERE id = $2', ['varix', $v['blue']['id']]);
        $order = self::$fx->creditorOrder(self::$fx->creditor(), [], ['status' => 0])['id'];

        self::pick($order, $v['item'], 'VarIx');

        $line = self::line($order, $v['item']);
        $this->assertNull($line['variant_id']);
        $this->assertSame('Kuffert I', $line['beskrivelse']);
    }

    /**
     * Codex round 2: the item card can store a barcode with a space at the end. The search list trims it before it shows
     * and sends it (debitor/itemSearch.php), so the variant is found with the trimmed barcode, also beside another variant
     * whose barcode differs only in case; the picked one is stored and received.
     */
    public function test_a_stored_barcode_with_a_trailing_space_gives_its_variant(): void
    {
        $v = self::itemWithVariants('J');
        self::rows('UPDATE variant_varer SET variant_stregkode = $1 WHERE id = $2', ['VARJBLUE ', $v['blue']['id']]);
        $w = self::itemWithVariants('K');
        self::rows('UPDATE variant_varer SET variant_stregkode = $1 WHERE id = $2', ['VARKRED', $w['red']['id']]);
        self::rows('UPDATE variant_varer SET variant_stregkode = $1 WHERE id = $2', ['varkred ', $w['blue']['id']]);
        $creditor = self::$fx->creditor();
        $unique = self::$fx->creditorOrder($creditor, [], ['status' => 0])['id'];
        $approved = self::$fx->creditorOrder($creditor, [], ['status' => 1])['id'];

        self::pick($unique, $v['item'], 'VARJBLUE');
        self::pick($approved, $w['item'], 'varkred');

        $this->assertSame((string)$v['blue']['id'], self::line($unique, $v['item'])['variant_id'], 'a unique barcode with a trailing space gave no variant');
        $blue = self::line($approved, $w['item']);
        $this->assertSame((string)$w['blue']['id'], $blue['variant_id'], 'the padded lower-case barcode gave the other variant');
        $this->assertSame('Kuffert K, Farve:Blå', $blue['beskrivelse']);

        self::rows('UPDATE ordrelinjer SET leveres = antal WHERE ordre_id = $1', [$approved]); // live has no SST-1024: the user types «Modtag»
        self::runChild('run_modtag_page.php', [$approved, CharacterizationEnv::sessionId()]);

        $this->assertSame(1.0, (float)self::one('SELECT variant_beholdning FROM variant_varer WHERE id = $1', [$w['blue']['id']])['variant_beholdning']);
        $this->assertSame(0.0, (float)self::one('SELECT variant_beholdning FROM variant_varer WHERE id = $1', [$w['red']['id']])['variant_beholdning']);
        $this->assertSame((string)$w['blue']['id'], (string)self::one('SELECT variant_id FROM batch_kob WHERE ordre_id = $1', [$approved])['variant_id']);
        $this->assertSame((string)$w['blue']['id'], (string)self::one('SELECT variant_id FROM lagerstatus WHERE vare_id = $1 AND beholdning <> 0', [$w['item']['id']])['variant_id']);
    }

    /** Two variants of one item whose barcodes are the same once trimmed cannot be told apart: the plain item, not a guess. */
    public function test_two_barcodes_that_are_the_same_once_trimmed_give_the_plain_item(): void
    {
        $v = self::itemWithVariants('L');
        self::rows('UPDATE variant_varer SET variant_stregkode = $1 WHERE id = $2', ['VARL', $v['red']['id']]);
        self::rows('UPDATE variant_varer SET variant_stregkode = $1 WHERE id = $2', ['VARL ', $v['blue']['id']]);
        $order = self::$fx->creditorOrder(self::$fx->creditor(), [], ['status' => 0])['id'];

        self::pick($order, $v['item'], 'VARL');

        $line = self::line($order, $v['item']);
        $this->assertNull($line['variant_id']);
        $this->assertSame('Kuffert L', $line['beskrivelse']);
    }

    /** SST-1041: a pick on a new order without a supplier creates the order with the item's supplier; the variant comes along. */
    public function test_a_variant_picked_on_a_new_order_without_a_supplier(): void
    {
        $v = self::itemWithVariants('G');
        $creditor = self::$fx->creditor();
        self::rows('INSERT INTO vare_lev (posnr, lev_id, vare_id, lev_varenr, kostpris) VALUES (1, $1, $2, $3, 40)', [$creditor['id'], $v['item']['id'], 'LEV-G']);

        self::pick('', $v['item'], $v['blue']['barcode']);

        $order = self::one("SELECT id FROM ordrer WHERE konto_id = $1 AND art = 'KO' ORDER BY id DESC LIMIT 1", [$creditor['id']]);
        $this->assertNotNull($order, 'no order was created for the item\'s supplier');
        $line = self::line((int)$order['id'], $v['item']);
        $this->assertSame((string)$v['blue']['id'], $line['variant_id']);
        $this->assertSame('Kuffert G, Farve:Blå', $line['beskrivelse']);
    }
}
