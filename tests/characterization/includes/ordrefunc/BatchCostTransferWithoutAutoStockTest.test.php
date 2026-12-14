<?php
// tests/characterization/includes/ordrefunc/BatchCostTransferWithoutAutoStockTest.test.php
//
// SST-1008: in a fiscal year that started before 2015 Saldi does not post the stock value automatically. When such
// a year invoices an item with batch control, batch_salg() moves the cost from the group's stock account to its
// purchase account with two order lines (posnr -1). Those two INSERTs named 7 columns and gave 8 values, so the
// invoice stopped on a database error. Now they name the saet column like the lines for stock items without batches.
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261118 CL/MMR SST-1008 Created.
// 20261118 CL/MMR SST-1008 A project text on the sale line is kept on the cost lines (Codex).
// 20261118 CL/MMR SST-1008 An item group without a purchase account stops the invoice with a message and changes nothing (Codex).
// 20261118 CL/MMR SST-1008 Each case gets an unused item group code (Codex).
// 20261118 CL/MMR SST-1008 In a page the missing purchase account ends the page; a webservice caller gets the message (Codex).
// 20261123 CL/MMR SST-1008 A sale against a purchase reservation posts the cost lines under the sale line's project (Codex).
// 20261123 CL/MMR SST-1008 The reservation test makes the tenant temp folder bogfor_nu() logs to; fixture return shape documented (Codex).
// 20261130 CL/MMR SST-1008 A stopped invoice leaves the order's status, invoice number and invoice date as they were (CodeRabbit).
// 20261130 CL/MMR SST-1008 saleWithoutPurchaseAccount() documents its return shape, incl. the state reader (Codex).
// 20261201 CL/MMR SST-1008 The written cost rows are asserted for 1250,500, 0,005, a foreign currency, zero cost and a credit note (review).
//                 The webservice stop leaves no open transaction, and the page alert escapes «ø» for LATIN9 pages (review).
// 20261201 CL/MMR SST-1008 A malformed stock or purchase account stops the invoice for batch items and stock items without batches (Codex).
//                 A stock item without batches still moves its cost; costRows() documents its integer keys and full rows.
// 20261201 CL/MMR SST-1008 «+1100» and «00000001100» still post (page and webservice); «abc» and «0.5» are invalid, not missing (Codex).

require_once __DIR__ . '/../../support/CharacterizationTestCase.php';

use PHPUnit\Framework\Attributes\DataProvider;

final class BatchCostTransferWithoutAutoStockTest extends CharacterizationTestCase
{
    private static string $startYear = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        // The fiscal year's start year (grupper RA box2) decides automatic stock posting: 2015 or later = on.
        $ra = self::one("SELECT box2 FROM grupper WHERE art = 'RA' AND kodenr::text = $1", [(string)self::$regnaar]);
        self::$startYear = (string)($ra['box2'] ?? '');
        self::rows("UPDATE grupper SET box2 = '2014' WHERE art = 'RA' AND kodenr::text = $1", [(string)self::$regnaar]);
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$startYear !== '') {
            self::rows("UPDATE grupper SET box2 = $1 WHERE art = 'RA' AND kodenr::text = $2", [self::$startYear, (string)self::$regnaar]);
        }
        parent::tearDownAfterClass();
    }

    /** A stock item in a group with batch control and a stock account (box2) and a purchase account (box3). */
    private function batchItem(float $kostpris, bool $purchaseAccount = true): array
    {
        $item = self::$fx->item(['beholdning' => 0.0, 'kostpris' => $kostpris]);
        [$stock, $purchase] = self::$fx->plainAccounts(2);
        $from = self::one("SELECT * FROM grupper WHERE art = 'VG' AND kodenr::text = $1 AND fiscal_year = $2", [(string)$item['gruppe'], self::$regnaar]);
        unset($from['id']);
        // A group code no other row uses in this fiscal year, so every case gets its own group (Codex).
        $free = self::one("SELECT COALESCE(max(kodenr), 0) + 1 AS n FROM grupper WHERE art = 'VG' AND fiscal_year = $1", [self::$regnaar]);
        $from['kodenr'] = (string)max(10080, (int)$free['n']);
        $from['beskrivelse'] = 'Batch-kontrol uden automatisk lagerbogføring (test)';
        $from['box1'] = (string)($from['box1'] ?: $stock);
        $from['box2'] = (string)$stock;
        $from['box3'] = $purchaseAccount ? (string)$purchase : '';
        $from['box8'] = 'on';
        $from['box9'] = 'on';
        $cols = array_keys($from);
        $marks = implode(', ', array_map(fn (int $i): string => '$' . ($i + 1), array_keys($cols)));
        self::rows('INSERT INTO grupper (' . implode(', ', $cols) . ") VALUES ($marks)", array_values($from));
        self::rows('UPDATE varer SET gruppe = $1 WHERE id = $2', [(int)$from['kodenr'], $item['id']]);
        $item['gruppe'] = (int)$from['kodenr'];
        $item['stock'] = (string)$stock;
        $item['purchase'] = (string)$purchase;
        return $item;
    }

    /** Ten received on a purchase at $price each with a batch number, as batch control asks for. */
    private function receive(array $item, float $price = 50.00): void
    {
        $purchase = self::$fx->creditorOrder(self::$fx->creditor(), [['item' => $item, 'antal' => 10, 'pris' => $price]]);
        self::rows("UPDATE ordrelinjer SET leveres = 10, batch_batch_no = 'BATCH-' || id WHERE ordre_id = $1 AND vare_id > 0", [$purchase['id']]);
        self::runChild('run_modtag_page.php', [$purchase['id'], CharacterizationEnv::sessionId()]);
    }

    public function test_invoicing_a_batch_item_moves_the_cost_without_a_database_error(): void
    {
        $this->invoiceAndAssertCostMoved('');
    }

    public function test_the_project_text_is_kept_on_the_cost_lines(): void
    {
        $this->invoiceAndAssertCostMoved('Projekt Æblehave');
    }

    private function invoiceAndAssertCostMoved(string $project): void
    {
        $item = $this->batchItem(50.00);
        $this->receive($item);
        $sale = self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => 4]]);
        if ($project !== '') {
            self::rows('UPDATE ordrelinjer SET projekt = $1 WHERE ordre_id = $2', [$project, $sale['id']]);
        }

        $out = $this->runChildJson('run_order_invoice.php', ['invoice', $sale['id'], CharacterizationEnv::testDb()]);

        $this->assertSame('OK', $out['bogfor'], 'the invoice is booked');
        // bogfor_nu() posts the two cost lines (posnr -1) and then deletes them from ordrelinjer.
        $moved = static fn (string $account): array => self::one(
            'SELECT COALESCE(sum(debet), 0) AS debet, COALESCE(sum(kredit), 0) AS kredit FROM transaktioner WHERE ordre_id = $1 AND kontonr::text = $2',
            [$sale['id'], $account]
        );
        $stock = $moved($item['stock']);
        $purchase = $moved($item['purchase']);
        $this->assertEqualsWithDelta(200.0, (float)$stock['kredit'] - (float)$stock['debet'], 0.001, 'four at cost 50 leave the stock account');
        $this->assertEqualsWithDelta(200.0, (float)$purchase['debet'] - (float)$purchase['kredit'], 0.001, 'and go to the purchase account');
        if ($project !== '') {
            $projects = self::rows('SELECT DISTINCT projekt FROM transaktioner WHERE ordre_id = $1 AND kontonr::text IN ($2, $3)', [$sale['id'], $item['stock'], $item['purchase']]);
            $this->assertSame([$project], array_column($projects, 'projekt'), 'the project is stored as typed');
        }
    }

    /**
     * The order's rows on the item group's stock and purchase accounts, by account.
     *
     * @return array<int, array{
     *   konto: string,        transaktioner.kontonr as text.
     *   debet: string,        The row's debit.
     *   kredit: string,       The row's credit.
     *   projekt: string|null, The row's project.
     * }> Keyed by account number (PHP turns the numeric konto into an integer key).
     */
    private static function costRows(int $orderId, array $item): array
    {
        $rows = self::rows(
            'SELECT kontonr::text AS konto, debet, kredit, projekt FROM transaktioner WHERE ordre_id = $1 AND kontonr::text IN ($2, $3) ORDER BY id',
            [$orderId, $item['stock'], $item['purchase']]
        );
        $byAccount = [];
        foreach ($rows as $row) {
            self::assertArrayNotHasKey($row['konto'], $byAccount, "one row per account on order $orderId");
            $byAccount[$row['konto']] = $row;
        }
        return $byAccount;
    }

    /** Exactly one row leaving the stock account and one reaching the purchase account, both $amount kroner. */
    private function assertCostMoved(array $rows, array $item, float $amount, string $case): void
    {
        $this->assertCount(2, $rows, "$case: one stock row and one purchase row");
        $this->assertEqualsWithDelta(0.0, (float)$rows[$item['stock']]['debet'], 0.0001, "$case: nothing debited on the stock account");
        $this->assertEqualsWithDelta($amount, (float)$rows[$item['stock']]['kredit'], 0.0001, "$case: the cost leaves the stock account");
        $this->assertEqualsWithDelta($amount, (float)$rows[$item['purchase']]['debet'], 0.0001, "$case: and reaches the purchase account");
        $this->assertEqualsWithDelta(0.0, (float)$rows[$item['purchase']]['kredit'], 0.0001, "$case: nothing credited on the purchase account");
    }

    /** @return array<string, array{0: float, 1: float, 2: float}> Cost per unit, quantity sold, kroner posted each way. */
    public static function costAmounts(): array
    {
        return [
            '1250,500 x 1' => [1250.5, 1.0, 1250.5],
            '0,005 x 1, posted rounded to 0,01 on both sides' => [0.005, 1.0, 0.01],
            '50 x 4' => [50.0, 4.0, 200.0],
        ];
    }

    /** On the base the INSERT of the first cost line fails, so the invoice stops and none of these rows exist. */
    #[DataProvider('costAmounts')]
    public function test_the_cost_transfer_writes_the_amount_on_both_accounts(float $cost, float $qty, float $posted): void
    {
        $item = $this->batchItem($cost);
        $this->receive($item, $cost);
        $sale = self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => $qty]]);

        $out = $this->runChildJson('run_order_invoice.php', ['invoice', $sale['id'], CharacterizationEnv::testDb()]);

        $this->assertSame('OK', $out['bogfor'], 'the invoice is booked');
        $this->assertCostMoved(self::costRows($sale['id'], $item), $item, $posted, "cost $cost x $qty");
    }

    /** A sale in a foreign currency: the revenue is converted, the cost (kroner on the item card) is not. */
    public function test_a_foreign_currency_sale_moves_the_cost_in_kroner(): void
    {
        $item = $this->batchItem(50.00);
        $this->receive($item);
        [, , $exchangeDiff] = self::$fx->plainAccounts(3);
        $code = self::one("SELECT COALESCE(max(kodenr::int), 9900) + 1 AS n FROM grupper WHERE art = 'VK'")['n'];
        // XTS is the ISO 4217 code reserved for tests, so no rate of the tenant's own currencies interferes.
        self::rows(
            "INSERT INTO grupper (beskrivelse, art, kodenr, box1, box3, fiscal_year) VALUES ('Testvaluta', 'VK', $1, 'XTS', $2, $3)",
            [(string)$code, (string)$exchangeDiff, self::$regnaar]
        );
        self::rows("INSERT INTO valuta (gruppe, valdate, kurs) VALUES ($1, '2000-01-01', 750)", [(int)$code]);
        $sale = self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => 4, 'pris' => 125.00]], ['valuta' => 'XTS']);

        $out = $this->runChildJson('run_order_invoice.php', ['invoice', $sale['id'], CharacterizationEnv::testDb()]);

        $this->assertSame('OK', $out['bogfor'], 'the invoice is booked');
        $revenue = self::one('SELECT COALESCE(sum(kredit), 0) AS k FROM transaktioner WHERE ordre_id = $1 AND kontonr::text NOT IN ($2, $3)', [$sale['id'], $item['stock'], $item['purchase']]);
        $this->assertEqualsWithDelta(3750.0 + 937.5, (float)$revenue['k'], 0.0001, '500 XTS + 25 % VAT at 7,50 are posted in kroner');
        $this->assertCostMoved(self::costRows($sale['id'], $item), $item, 200.0, 'XTS sale');
    }

    /** Zero cost writes no cost rows at all. This case also passes on the base: it never reaches the cost INSERT. */
    public function test_a_zero_cost_writes_no_cost_rows(): void
    {
        $item = $this->batchItem(0.0);
        $this->receive($item, 0.0);
        $sale = self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => 4]]);

        $out = $this->runChildJson('run_order_invoice.php', ['invoice', $sale['id'], CharacterizationEnv::testDb()]);

        $this->assertSame('OK', $out['bogfor'], 'the invoice is booked');
        $this->assertSame([], self::costRows($sale['id'], $item), 'no cost rows');
        $this->assertSame(0, (int)self::one('SELECT count(*) AS n FROM ordrelinjer WHERE ordre_id = $1 AND posnr < 0', [$sale['id']])['n'], 'no cost lines are left');
    }

    /**
     * A credit note on a batch item. krediter() writes the return's batch_salg row without a batch, so batch_salg()
     * finds no cost and the credit note moves no cost back: the sale's 200 stay on the purchase account. That is the
     * open half of SST-1008 (sale and return move the same cost per unit), which waits for SST-924's krediter() change;
     * this case pins today's behaviour so that change shows up here. On the base the sale itself already stops.
     */
    public function test_a_credit_note_on_a_batch_item_moves_no_cost_back_yet(): void
    {
        $item = $this->batchItem(50.00);
        $this->receive($item);
        $sale = self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => 4]]);
        $out = $this->runChildJson('run_order_invoice.php', ['invoice', $sale['id'], CharacterizationEnv::testDb()]);
        $this->assertSame('OK', $out['bogfor'], 'the sale is booked');
        $saleLine = self::one('SELECT id FROM ordrelinjer WHERE ordre_id = $1 AND vare_id = $2', [$sale['id'], $item['id']]);
        $note = self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => -2, 'kostpris' => 50.00]], ['art' => 'DK']);
        self::rows('UPDATE ordrelinjer SET kred_linje_id = $1 WHERE ordre_id = $2', [$saleLine['id'], $note['id']]);

        $out = $this->runChildJson('run_order_invoice.php', ['invoice', $note['id'], CharacterizationEnv::testDb()]);

        $this->assertSame('OK', $out['bogfor'], 'the credit note is booked');
        $this->assertSame('4', trim((string)self::one('SELECT status FROM ordrer WHERE id = $1', [$note['id']])['status']), 'and invoiced');
        $this->assertSame([], self::costRows($note['id'], $item), 'the credit note writes no cost rows');
        $this->assertCostMoved(self::costRows($sale['id'], $item), $item, 200.0, 'the sale');
    }

    /**
     * A sale of 4 delivered against an open purchase order (reservation, nothing received yet) whose line already has
     * a used-up batch. The purchase line is on project «BUY» and the sale line on $saleProject.
     *
     * @return array{
     *   0: array{
     *     id: int,         The item (varer.id); the other keys come from Fixtures::item().
     *     gruppe: int,     Its own item group (VG kodenr) with batch control.
     *     stock: string,   The group's stock account (box2).
     *     purchase: string, The group's purchase account (box3).
     *   },
     *   1: array{
     *     id: int,         The sale order (ordrer.id); the other keys come from Fixtures::order().
     *   },
     * }
     */
    private function saleAgainstPurchaseReservation(string $saleProject): array
    {
        $item = $this->batchItem(50.00);
        $purchase = self::$fx->creditorOrder(self::$fx->creditor(), [['item' => $item, 'antal' => 10, 'pris' => 50.00]]);
        $purchaseLine = self::one('SELECT id FROM ordrelinjer WHERE ordre_id = $1 AND vare_id = $2', [$purchase['id'], $item['id']]);
        self::rows("UPDATE ordrelinjer SET projekt = 'BUY' WHERE id = $1", [$purchaseLine['id']]);
        self::rows(
            'INSERT INTO batch_kob (linje_id, vare_id, ordre_id, pris, antal, rest, lager, variant_id) VALUES ($1, $2, $3, 50, 0, 0, 0, 0)',
            [$purchaseLine['id'], $item['id'], $purchase['id']]
        );
        $sale = self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => 4]]);
        $saleLine = self::one('SELECT id FROM ordrelinjer WHERE ordre_id = $1 AND vare_id = $2', [$sale['id'], $item['id']]);
        self::rows('UPDATE ordrelinjer SET projekt = $1 WHERE id = $2', [$saleProject, $saleLine['id']]);
        // As «Reserver» on the sale line does for goods on order: batch_salg_id = minus the sale line until delivery.
        self::rows(
            'INSERT INTO reservation (linje_id, vare_id, batch_salg_id, antal, lager) VALUES ($1, $2, $3, 4, 0)',
            [$purchaseLine['id'], $item['id'], -(int)$saleLine['id']]
        );
        return [$item, $sale];
    }

    public function test_a_sale_against_a_purchase_reservation_posts_the_cost_under_the_sale_project(): void
    {
        // bogfor_nu() appends to ../temp/<tenant db>/hmlog.log. A receipt through modtag creates that folder; this
        // fixture never receives, so the test makes it, and removes it again if it was not there (Codex).
        $tempDir = dirname(__DIR__, 4) . '/temp/' . CharacterizationEnv::testDb();
        $madeTempDir = !is_dir($tempDir) && mkdir($tempDir, 0700, true);
        try {
            $this->assertDirectoryExists($tempDir, 'the tenant folder bogfor_nu() writes its log to');
            foreach (['SALE', 'BUY'] as $saleProject) {
                $this->invoiceAgainstPurchaseReservation($saleProject);
            }
        } finally {
            if ($madeTempDir) {
                // The logs written there include hidden ones (.ht_select.log), so not glob('*').
                foreach (array_diff(scandir($tempDir) ?: [], ['.', '..']) as $name) {
                    if (is_file($tempDir . '/' . $name)) {
                        unlink($tempDir . '/' . $name);
                    }
                }
                rmdir($tempDir);
            }
        }
    }

    private function invoiceAgainstPurchaseReservation(string $saleProject): void
    {
        [$item, $sale] = $this->saleAgainstPurchaseReservation($saleProject);

        $out = $this->runChildJson('run_order_invoice.php', ['invoice', $sale['id'], CharacterizationEnv::testDb()]);

        $this->assertSame('OK', $out['bogfor'], "the invoice is booked (sale project $saleProject)");
        $rows = self::rows(
            'SELECT kontonr::text AS konto, debet, kredit, projekt FROM transaktioner WHERE ordre_id = $1 AND kontonr::text IN ($2, $3) ORDER BY kontonr',
            [$sale['id'], $item['stock'], $item['purchase']]
        );
        $this->assertCount(2, $rows, "both cost lines are posted (sale project $saleProject)");
        $byAccount = array_column($rows, null, 'konto');
        $this->assertEqualsWithDelta(200.0, (float)$byAccount[$item['stock']]['kredit'], 0.001, 'four at cost 50 leave the stock account');
        $this->assertEqualsWithDelta(200.0, (float)$byAccount[$item['purchase']]['debet'], 0.001, 'and go to the purchase account');
        $this->assertSame([$saleProject, $saleProject], array_column($rows, 'projekt'), "under the sale line's project");
    }

    /**
     * A sale of 4 of an item whose group is then changed by $set, and a reader of its stock and the order's invoice state.
     * $set maps a grupper column to the SQL expression it gets (fixed values from the tests, e.g. box3 => '').
     *
     * @return array{
     *   0: array{
     *     id: int,         The item (varer.id); the other keys come from Fixtures::item().
     *     gruppe: int,     Its own item group (VG kodenr), changed by $set after the receipt.
     *     stock: string,   The stock account the fixture gave the group (box2 before $set).
     *     purchase: string, The purchase account the fixture gave the group (box3 before $set).
     *   },
     *   1: array{
     *     id: int,         The sale order (ordrer.id); the other keys come from Fixtures::order().
     *   },
     *   2: callable(): array{
     *     0: float,        varer.beholdning of the item.
     *     1: float,        The item's summed lagerstatus.beholdning.
     *     2: float,        The item's summed batch_kob.rest.
     *     3: array{
     *       status: string|null,      ordrer.status of the sale.
     *       fakturanr: string|null,   ordrer.fakturanr of the sale.
     *       fakturadate: string|null, ordrer.fakturadate of the sale.
     *     },
     *   },
     * }
     */
    private function saleInBrokenGroup(array $set): array
    {
        $item = $this->batchItem(50.00);
        $this->receive($item);
        foreach ($set as $column => $expression) {
            self::rows("UPDATE grupper SET $column = $expression WHERE art = 'VG' AND kodenr::text = $1 AND fiscal_year = $2", [(string)$item['gruppe'], self::$regnaar]);
        }
        $sale = self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => 4]]);
        $state = static fn (): array => [
            (float)self::one('SELECT beholdning FROM varer WHERE id = $1', [$item['id']])['beholdning'],
            (float)self::one('SELECT COALESCE(sum(beholdning), 0) AS b FROM lagerstatus WHERE vare_id = $1', [$item['id']])['b'],
            (float)self::one('SELECT COALESCE(sum(rest), 0) AS r FROM batch_kob WHERE vare_id = $1', [$item['id']])['r'],
            self::one('SELECT status, fakturanr, fakturadate FROM ordrer WHERE id = $1', [$sale['id']]),
        ];
        return [$item, $sale, $state];
    }

    private function assertNothingPosted(array $sale, callable $state, array $before): void
    {
        $this->assertSame(0, (int)self::one('SELECT count(*) AS n FROM transaktioner WHERE ordre_id = $1', [$sale['id']])['n'], 'nothing is posted');
        $this->assertSame(0, (int)self::one('SELECT count(*) AS n FROM ordrelinjer WHERE ordre_id = $1 AND posnr < 0', [$sale['id']])['n'], 'no cost lines are left');
        $this->assertSame($before, $state(), "the stock and the order's status, invoice number and invoice date are unchanged");
    }

    public function test_a_group_without_a_purchase_account_stops_the_invoice_and_changes_nothing(): void
    {
        [$item, $sale, $state] = $this->saleInBrokenGroup(['box3' => "''"]);
        $before = $state();

        $out = $this->runChildJson('run_order_invoice.php', ['invoice-webservice', $sale['id'], CharacterizationEnv::testDb()]);

        $this->assertSame("Varegruppe {$item['gruppe']} mangler kontonummer for varekøb", $out['bogfor'], 'a webservice caller gets the message back');
        $this->assertSame(0, $out['transactionDepth'], 'the runner closed its transaction scope, as remoteBooking does');
        $this->assertTrue($out['connectionIdle'], 'and the connection has no open transaction');
        $this->assertNothingPosted($sale, $state, $before);
    }

    public function test_in_a_page_the_missing_purchase_account_ends_the_page_like_a_database_error(): void
    {
        [$item, $sale, $state] = $this->saleInBrokenGroup(['box3' => "''"]);
        $before = $state();

        $res = self::runChild('run_order_invoice.php', ['invoice', $sale['id'], CharacterizationEnv::testDb()]);

        $this->assertStringContainsString("alert('Varegruppe {$item['gruppe']} mangler kontonummer for varek\\u00f8b')", $res['stdout'], 'the page shows the message; «ø» is escaped for ISO-8859-1 pages');
        $this->assertStringNotContainsString('"bogfor"', $res['stdout'], 'and stops: the caller never gets an answer to go on with (massefakt.php would print the order)');
        $this->assertNothingPosted($sale, $state, $before);
    }

    /** @return array<string, array{0: array<string, string>, 1: string}> The group change and the end of the expected message. */
    public static function malformedAccounts(): array
    {
        return [
            'batch item, purchase account 1100.5' => [['box3' => "box3 || '.5'"], 'har et ugyldigt kontonummer for varekøb'],
            'batch item, stock account 1050.5' => [['box2' => "box2 || '.5'"], 'har et ugyldigt kontonummer for varelager'],
            'stock item without batch, purchase account 1100.5' => [['box9' => "''", 'box3' => "box3 || '.5'"], 'har et ugyldigt kontonummer for varekøb'],
            'stock item without batch, stock account 1050.5' => [['box9' => "''", 'box2' => "box2 || '.5'"], 'har et ugyldigt kontonummer for varelager'],
            'batch item, purchase account abc' => [['box3' => "'abc'"], 'har et ugyldigt kontonummer for varekøb'],
            'stock item without batch, purchase account 0.5' => [['box9' => "''", 'box3' => "'0.5'"], 'har et ugyldigt kontonummer for varekøb'],
            'stock item without batch, purchase account 0' => [['box9' => "''", 'box3' => "'0'"], 'mangler kontonummer for varekøb'],
        ];
    }

    /**
     * A stored account that is not a whole number stops the invoice before either cost line, like a missing one.
     * The base also stops (PostgreSQL rejects the value); a cast would have posted the cost on the group's account without the «.5».
     */
    #[DataProvider('malformedAccounts')]
    public function test_a_malformed_group_account_stops_the_invoice_and_changes_nothing(array $set, string $message): void
    {
        [$item, $sale, $state] = $this->saleInBrokenGroup($set);
        $before = $state();

        $out = $this->runChildJson('run_order_invoice.php', ['invoice-webservice', $sale['id'], CharacterizationEnv::testDb()]);

        $this->assertSame("Varegruppe {$item['gruppe']} $message", $out['bogfor'], 'a webservice caller gets the message back');
        $this->assertSame(0, $out['transactionDepth'], 'the runner closed its transaction scope');
        $this->assertTrue($out['connectionIdle'], 'and the connection has no open transaction');
        $this->assertNothingPosted($sale, $state, $before);
    }

    /** A stock item without batches in the same year: its own two cost lines (same helper) still move 200. Passes on the base too. */
    public function test_a_stock_item_without_batches_still_moves_the_cost(): void
    {
        $item = $this->batchItem(50.00);
        self::rows("UPDATE grupper SET box9 = '' WHERE art = 'VG' AND kodenr::text = $1 AND fiscal_year = $2", [(string)$item['gruppe'], self::$regnaar]);
        $this->receive($item);
        $sale = self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => 4]]);
        self::rows("UPDATE ordrelinjer SET projekt = 'Lager' WHERE ordre_id = $1", [$sale['id']]);

        $out = $this->runChildJson('run_order_invoice.php', ['invoice', $sale['id'], CharacterizationEnv::testDb()]);

        $this->assertSame('OK', $out['bogfor'], 'the invoice is booked');
        $rows = self::costRows($sale['id'], $item);
        $this->assertCostMoved($rows, $item, 200.0, 'stock item without batch');
        $this->assertSame(['Lager', 'Lager'], array_column($rows, 'projekt'), "under the sale line's project");
    }

    /** @return array<string, array{0: string, 1: string}> The SQL expression for box3 and the runner scenario. */
    public static function acceptedAccountForms(): array
    {
        return [
            '+1100 in a page' => ["'+' || box3", 'invoice'],
            '+1100 as a webservice' => ["'+' || box3", 'invoice-webservice'],
            '00000001100 in a page' => ["'0000000' || box3", 'invoice'],
            '00000001100 as a webservice' => ["'0000000' || box3", 'invoice-webservice'],
        ];
    }

    /** An account stored with a plus sign or leading zeros is the same account to the database, and the base posted it; so does the fix. */
    #[DataProvider('acceptedAccountForms')]
    public function test_a_signed_or_zero_padded_account_still_posts_on_that_account(string $box3, string $scenario): void
    {
        $item = $this->batchItem(50.00);
        self::rows("UPDATE grupper SET box9 = '', box3 = $box3 WHERE art = 'VG' AND kodenr::text = $1 AND fiscal_year = $2", [(string)$item['gruppe'], self::$regnaar]);
        $this->receive($item);
        $sale = self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => 4]]);

        $out = $this->runChildJson('run_order_invoice.php', [$scenario, $sale['id'], CharacterizationEnv::testDb()]);

        $this->assertSame('OK', $out['bogfor'], 'the invoice is booked');
        $this->assertCostMoved(self::costRows($sale['id'], $item), $item, 200.0, "box3 = $box3 ($scenario)");
    }
}
