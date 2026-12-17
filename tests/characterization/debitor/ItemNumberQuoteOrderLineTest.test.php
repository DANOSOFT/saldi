<?php
// tests/characterization/debitor/ItemNumberQuoteOrderLineTest.test.php
//
// SST-1063: an item whose number holds a quote, a backslash or æøå (e.g. ABC'1) is added to a sales order on
// debitor/ordre.php, typed into the new line's Varenr field or picked in the item lookup (ordre.php?vare_id=).
//
// Typed, the page escaped the number when it read the form and opret_ordrelinje() escaped it again, so the line
// lookup searched for ABC''1, found nothing and Gem added no line. Picked, the page put the raw number into an SQL
// query of its own (a syntax error) and into the field's value="..." (a double quote cut it off).
// The contract is now: opret_ordrelinje() gets the raw number and escapes it once itself.
//
// Each case is driven as a user drives it, through support/run_debitor_order_page.php.
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261217 CL/MMR SST-1063 Created.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';
require_once __DIR__ . '/../support/PageForm.php';

final class ItemNumberQuoteOrderLineTest extends CharacterizationTestCase
{
    /** @var list<int> varer.id of the items a test made */
    private array $items = [];
    /** @var list<int> adresser.id of the customers a test made */
    private array $debtors = [];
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
            self::rows('DELETE FROM varer WHERE id = ANY($1::int[])', [$ids]);
        }
        if ($this->debtors) {
            self::rows('DELETE FROM adresser WHERE id = ANY($1::int[])', ['{' . implode(',', $this->debtors) . '}']);
        }
        $this->items = $this->debtors = [];
    }

    /** @return array<string, array{string}> item numbers a user can type, each with a character SQL or HTML quotes */
    public static function itemNumbers(): array
    {
        return [
            'apostrophe'          => ["SST1063'1"],
            'double quote'        => ['SST1063"2'],
            'backslash'           => ['SST1063\\3'],
            'apostrophe and æøå'  => ["Æble'ø-å4"],
            'plain, as before'    => ['SST1063PLAIN5'],
        ];
    }

    /** @return array{id:int, varenr:string} an item with this number, in the tenant's encoding */
    private function item(string $varenr): array
    {
        $item = self::$fx->item(['varenr' => self::stored($varenr), 'salgspris' => 40.00, 'beholdning' => 10]);
        $this->items[] = (int)$item['id'];
        return ['id' => (int)$item['id'], 'varenr' => self::stored($varenr)];
    }

    /** The text as the tenant stores and the browser posts it: UTF-8, or Windows-1252 in a LATIN9 regnskab. */
    private static function stored(string $text): string
    {
        $encoding = self::one('SELECT pg_encoding_to_char(encoding) AS e FROM pg_database WHERE datname = current_database()');
        return ($encoding['e'] ?? 'UTF8') === 'UTF8' ? $text : mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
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

    /** @return list<array{vare_id:string, varenr:string, antal:string}> the order's item lines */
    private static function lines(int $orderId): array
    {
        return self::rows('SELECT vare_id, varenr, antal::float8 AS antal FROM ordrelinjer WHERE ordre_id = $1 AND posnr > 0 ORDER BY id', [$orderId]);
    }

    /** The SQL errors the request ran into, as db_select()/db_modify() report them on the page. */
    private static function sqlErrors(array $page): array
    {
        $errors = array_filter($page['warnings'], static fn(string $w): bool => stripos($w, 'pg_query') !== false || stripos($w, 'syntax') !== false);
        if (preg_match_all('/(syntax error[^<"\n]*|unterminated quoted string[^<"\n]*)/i', $page['html'], $m)) {
            $errors = array_merge($errors, $m[1]);
        }
        return array_values($errors);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('itemNumbers')]
    public function test_an_item_number_typed_into_the_new_line_adds_the_line(string $varenr): void
    {
        $item = $this->item($varenr);
        $orderId = $this->emptyOrder();
        $form = PageForm::fields($this->page("id=$orderId")['html'], 'ordre');

        $form['vare0'] = $item['varenr'];
        $form['dkan0'] = '2';
        $form['save'] = 'Gem';
        $saved = $this->page("id=$orderId", $form);

        $this->assertSame([], self::sqlErrors($saved), 'Gem runs no broken SQL');
        $this->assertSame([['vare_id' => (string)$item['id'], 'varenr' => $item['varenr'], 'antal' => '2']],
            self::lines($orderId), 'Gem adds the item as one line, with its number stored as it is');

        $form = PageForm::fields($saved['html'], 'ordre');
        $form['save'] = 'Gem';
        $again = $this->page("id=$orderId", $form);
        $this->assertSame([], self::sqlErrors($again), 'a second Gem runs no broken SQL');
        $this->assertSame([['vare_id' => (string)$item['id'], 'varenr' => $item['varenr'], 'antal' => '2']],
            self::lines($orderId), 'a second Gem keeps the line as it is');

        $form = PageForm::fields($again['html'], 'ordre');
        $this->assertArrayHasKey('dkan1', $form, 'the line shows its Antal field');
        $form['dkan1'] = '3';
        $form['save'] = 'Gem';
        $this->assertSame([], self::sqlErrors($this->page("id=$orderId", $form)), 'changing Antal runs no broken SQL');
        $this->assertSame([['vare_id' => (string)$item['id'], 'varenr' => $item['varenr'], 'antal' => '3']],
            self::lines($orderId), 'changing Antal changes the line, not its item');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('itemNumbers')]
    public function test_an_item_picked_in_the_lookup_is_shown_and_saved_as_a_line(string $varenr): void
    {
        $item = $this->item($varenr);
        $orderId = $this->emptyOrder();

        $picked = $this->page("id=$orderId&vare_id={$item['id']}");
        $this->assertSame([], self::sqlErrors($picked), 'opening the order with the picked item runs no broken SQL');
        $form = PageForm::fields($picked['html'], 'ordre');
        $this->assertSame($item['varenr'], $form['vare0'] ?? '', 'the new line shows the picked item number as it is');

        $form['save'] = 'Gem';
        $saved = $this->page("id=$orderId", $form);

        $this->assertSame([], self::sqlErrors($saved), 'Gem runs no broken SQL');
        $this->assertSame([['vare_id' => (string)$item['id'], 'varenr' => $item['varenr'], 'antal' => '1']],
            self::lines($orderId), 'Gem adds the picked item as one line');
    }

    public function test_the_alert_for_a_line_that_cannot_be_added_is_valid_javascript(): void
    {
        $item = $this->item("SST1063'GRP");
        self::rows('UPDATE varer SET gruppe = 0 WHERE id = $1', [$item['id']]);
        $orderId = $this->emptyOrder();
        $form = PageForm::fields($this->page("id=$orderId")['html'], 'ordre');

        $form['vare0'] = $item['varenr'];
        $form['dkan0'] = '1';
        $form['save'] = 'Gem';
        $html = $this->page("id=$orderId", $form)['html'];

        $this->assertSame([], self::lines($orderId), 'an item without an item group is not added');
        $this->assertSame(1, preg_match('/onLoad="javascript:alert\(([^"]*)\)"/', $html, $m), 'the page alerts why');
        $message = json_decode(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'));
        $this->assertIsString($message, 'the alert gets one quoted string, which an apostrophe in the item number does not end');
        $this->assertStringContainsString('SST1063', $message);
    }
}
