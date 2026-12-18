<?php
// tests/characterization/includes/ordrefunc/BatchKobInvoiceTest.test.php
//
// SST-1171: bogfor() calls batch_kob() when an order is invoiced. batch_kob() goes through the batch_kob rows whose
// ordre_id is the order's id. For such a row it read the order line's price as $row2[pris] (no quotes), which stops
// PHP 8 with the fatal error Undefined constant "pris", so the invoice was never posted. It also read the project
// from the batch_kob row, which has no projekt column, so the stock lines it makes had no project.
// Now the price is read with a quoted key and the stock lines take the order line's project.
//
// Requires the docker-compose stack (or a local PostgreSQL through SALDI_CHAR_*) - skips cleanly otherwise.
//
// History:
// 20261217 CL/MMR SST-1171 Created.
// 20261217 CL/MMR SST-1171 The item group's box3 is restored too, and the restore is checked (Codex).
// 20261217 CL/MMR SST-1171 Large quantities on both stock paths are checked digit for digit; prices as before the fix, also at a half step (Codex, Morten).
// 20261218 CL/MMR SST-1171 LATIN9 installation: a stored project whose bytes are also valid UTF-8 keeps them (Saul's review on #1447).
//                 The 'box3 blank' data set is named for what it checks: the restore of a blank box3 (Saul).

require_once __DIR__ . '/../../support/CharacterizationTestCase.php';

use PHPUnit\Framework\Attributes\DataProvider;

final class BatchKobInvoiceTest extends CharacterizationTestCase
{
    private static string $tempDir = '';
    private static bool $madeTempDir = false;
    /** @var array{0: string, 1: ?string}|null Item group and its installed box3, put back after the blank-box3 case. */
    private ?array $restoreCostAccount = null;

    protected function tearDown(): void
    {
        if ($this->restoreCostAccount !== null) {
            self::rows(
                "UPDATE grupper SET box3 = $3 WHERE art = 'VG' AND kodenr = $1 AND fiscal_year = $2",
                [$this->restoreCostAccount[0], self::$regnaar, $this->restoreCostAccount[1]]
            );
            $this->restoreCostAccount = null;
        }
        parent::tearDown();
    }

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        // The invoice posting appends to ../temp/<tenant db>/hmlog.log; the test makes that folder if it is missing,
        // and removes it again afterwards.
        self::$tempDir = dirname(__DIR__, 4) . '/temp/' . CharacterizationEnv::testDb();
        self::$madeTempDir = !is_dir(self::$tempDir) && mkdir(self::$tempDir, 0700, true);
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$madeTempDir) {
            foreach (array_diff(scandir(self::$tempDir) ?: [], ['.', '..']) as $name) {
                if (is_file(self::$tempDir . '/' . $name)) {
                    unlink(self::$tempDir . '/' . $name);
                }
            }
            rmdir(self::$tempDir);
        }
        parent::tearDownAfterClass();
    }

    /**
     * A sales order with a batch_kob row on its own id is invoiced as remoteBooking does it (levering() + bogfor()).
     * Before the fix the child stopped with the fatal error and printed no JSON.
     */
    public function test_an_order_with_a_batch_kob_row_on_it_is_invoiced(): void
    {
        [$sale, $lineId, $batchId] = $this->saleWithBatchKobRow('P1');

        $out = $this->runChildJson('run_order_invoice.php', ['invoice', $sale['id'], CharacterizationEnv::testDb()]);

        $this->assertSame('OK', $out['bogfor'], 'the invoice is booked');
        $this->assertSame('4', (string)$out['status'], 'the order is an invoice');
        $rows = self::rows('SELECT debet, kredit FROM transaktioner WHERE ordre_id = $1', [$sale['id']]);
        $this->assertNotEmpty($rows, 'the invoice is in the ledger');
        $this->assertEqualsWithDelta(self::sumOf($rows, 'debet'), self::sumOf($rows, 'kredit'), 0.0001, 'the posting balances');
        $batch = self::one('SELECT pris FROM batch_kob WHERE id = $1', [$batchId]);
        $this->assertEqualsWithDelta(100.0, (float)$batch['pris'], 0.0001, 'batch_kob() stored the order line price on the batch row');
    }

    /**
     * Where batch_kob() makes stock lines (an item group that carries stock value, in a fiscal year before 2015),
     * they take the order line's project, as typed, and batch_kob() raises no PHP diagnostics.
     * The test changes the fiscal year and the item group and puts them back exactly, also when box3 was blank.
     */
    #[DataProvider('costAccountBefore')]
    public function test_the_stock_lines_take_the_order_line_project(bool $blankCostAccount): void
    {
        $project = "P'1";
        [$sale, $lineId, $batchId, $item] = $this->saleWithBatchKobRow($project);
        if ($blankCostAccount) {
            $installed = self::one("SELECT box3 FROM grupper WHERE art = 'VG' AND kodenr = $1 AND fiscal_year = $2", [(string)$item['gruppe'], self::$regnaar]);
            $this->restoreCostAccount = [(string)$item['gruppe'], $installed['box3']];
            self::rows("UPDATE grupper SET box3 = '' WHERE art = 'VG' AND kodenr = $1 AND fiscal_year = $2", [(string)$item['gruppe'], self::$regnaar]);
        }

        [$out, $stockAccount, $costAccount] = $this->runBatchKobBefore2015($sale['id'], $item, 'box8');

        $this->assertSame([], $out['diagnostics'], 'batch_kob() raises no PHP warnings or notices');
        $lines = self::rows('SELECT pris, bogf_konto, projekt FROM ordrelinjer WHERE ordre_id = $1 AND posnr = -1 ORDER BY pris', [$sale['id']]);
        $this->assertCount(2, $lines, 'batch_kob() made the two stock lines');
        $this->assertSame([$project, $project], array_column($lines, 'projekt'), 'both stock lines have the order line project as typed');
        $this->assertEqualsWithDelta(-40.0, (float)$lines[0]['pris'], 0.0001, 'the stock account is credited the cost price');
        $this->assertEqualsWithDelta(40.0, (float)$lines[1]['pris'], 0.0001, 'the cost account is debited the cost price');
        $this->assertSame($stockAccount, trim((string)$lines[0]['bogf_konto']), 'the credit line goes to the stock account');
        $this->assertSame($costAccount, trim((string)$lines[1]['bogf_konto']), 'the debit line goes to the cost account');
    }

    /**
     * @return array<string, array{0: string}> Project numbers whose LATIN9 bytes are also valid UTF-8: Æ§1 is C6 A7 31
     *                                         (U+01A7 in UTF-8) and ÃŠble is C3 A6 62 6C 65 ("æble" in UTF-8).
     */
    public static function latin9ProjectsThatLookLikeUtf8(): array
    {
        return [
            'C6 A7' => ['Æ§1'],
            'C3 A6' => ['ÃŠble'],
        ];
    }

    /**
     * On a LATIN9 installation the order line's project is read in the connection's encoding. Escaped as typed input
     * (db_escape_string() without false) it would be converted to Windows-1252; escaped with false both stock lines keep
     * it exactly as stored.
     */
    #[DataProvider('latin9ProjectsThatLookLikeUtf8')]
    public function test_the_stock_lines_keep_a_stored_latin9_project(string $project): void
    {
        [$sale, $lineId, $batchId, $item] = $this->saleWithBatchKobRow($project);

        [$out] = $this->runBatchKobBefore2015($sale['id'], $item, 'box8', 'LATIN9');

        $this->assertSame([], $out['diagnostics'], 'batch_kob() raises no PHP warnings or notices');
        $lines = self::rows('SELECT projekt FROM ordrelinjer WHERE ordre_id = $1 AND posnr = -1', [$sale['id']]);
        $this->assertCount(2, $lines, 'batch_kob() made the two stock lines');
        $this->assertSame([$project, $project], array_column($lines, 'projekt'), 'both stock lines have the order line project as stored');
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string}>
     *         [stock path, quantity, line price, discount %, cost price, expected stock line and batch price], as numeric(15,3) text
     */
    public static function quantitiesAndPrices(): array
    {
        return [
            'box8, largest quantity' => ['box8', '999999999999.999', '100.000', '0', '40.000', '40.000'],
            'box9, large quantity' => ['box9', '123456789012.345', '100.000', '0', '40.000', '100.000'],
            'box9, 100.375 less 20 %' => ['box9', '2.000', '100.375', '20', '40.000', '80.300'],
            'box9, 5.050 less 85 % (half step)' => ['box9', '1.000', '5.050', '85', '40.000', '0.758'],
            'box9, -5.050 less 85 % (half step)' => ['box9', '1.000', '-5.050', '85', '40.000', '-0.758'],
        ];
    }

    /**
     * The quantity reaches both stock lines exactly as stored, up to the column's numeric(15,3) limit. The prices are
     * computed as before the fix (Morten 17/12): the net line price, rounded by the database to 3 decimals, also at a
     * half step.
     */
    #[DataProvider('quantitiesAndPrices')]
    public function test_the_quantity_is_copied_as_stored_and_prices_as_before(string $path, string $quantity, string $linePrice, string $discount, string $costPrice, string $price): void
    {
        [$sale, $lineId, $batchId, $item] = $this->saleWithBatchKobRow('P1');
        self::rows('UPDATE ordrelinjer SET antal = $2, pris = $3, rabat = $4 WHERE id = $1', [$lineId, $quantity, $linePrice, $discount]);
        self::rows('UPDATE batch_kob SET antal = $2, pris = NULL WHERE id = $1', [$batchId, $quantity]);
        self::rows('UPDATE varer SET kostpris = $2 WHERE id = $1', [$item['id'], $costPrice]);

        [$out] = $this->runBatchKobBefore2015($sale['id'], $item, $path);

        $this->assertSame([], $out['diagnostics'], 'batch_kob() raises no PHP warnings or notices');
        $lines = self::rows('SELECT antal::text AS antal, pris::text AS pris FROM ordrelinjer WHERE ordre_id = $1 AND posnr = -1 ORDER BY pris::numeric', [$sale['id']]);
        $stockPrice = $path === 'box8' ? $costPrice : $price;
        $negative = str_starts_with($stockPrice, '-') ? substr($stockPrice, 1) : '-' . $stockPrice;
        $expected = [['antal' => $quantity, 'pris' => $negative], ['antal' => $quantity, 'pris' => $stockPrice]];
        usort($expected, static fn($x, $y) => (float)$x['pris'] <=> (float)$y['pris']);
        $this->assertSame($expected, $lines, 'both stock lines carry the quantity exactly and the price');
        $batch = self::one('SELECT pris::text AS pris FROM batch_kob WHERE id = $1', [$batchId]);
        $this->assertSame($path === 'box8' ? $linePrice : $price, $batch['pris'], 'the batch row gets the net line price');
    }

    /**
     * Call batch_kob() for the order in a fiscal year starting 2014 with the item group carrying stock value through
     * $path (box8: stock value, box9: batch control and stock value), then put the fiscal year and the item group
     * back exactly and check that they are.
     *
     * @param array<string, mixed> $item
     * @param string $charset The installation's charset (e.g. LATIN9), or '' for the stack's own.
     * @return array{0: array<string, mixed>, 1: string, 2: string} [runner answer, stock account, cost account]
     */
    private function runBatchKobBefore2015(int $orderId, array $item, string $path, string $charset = ''): array
    {
        $where = "art = 'VG' AND kodenr = $1 AND fiscal_year = $2";
        $groupKey = [(string)$item['gruppe'], self::$regnaar];
        $group = self::one("SELECT box1, box2, box3, box8, box9 FROM grupper WHERE $where", $groupKey);
        $this->assertNotNull($group, 'the item group exists');
        $accounts = self::rows(
            "SELECT kontonr FROM kontoplan WHERE regnskabsaar = $1 AND kontotype = 'D' ORDER BY kontonr LIMIT 2",
            [self::$regnaar]
        );
        $this->assertCount(2, $accounts, 'the chart of accounts has two operating accounts');
        $stockAccount = trim((string)$group['box2']) ?: (string)$accounts[0]['kontonr'];
        $costAccount = trim((string)$group['box3']) ?: (string)$accounts[1]['kontonr'];
        $ra = self::one("SELECT box2 FROM grupper WHERE art = 'RA' AND kodenr = $1", [(string)self::$regnaar]);
        try {
            // batch_kob() leaves stock value to the newer stock posting from fiscal years starting 2015 or later.
            self::rows("UPDATE grupper SET box2 = '2014' WHERE art = 'RA' AND kodenr = $1", [(string)self::$regnaar]);
            self::rows(
                "UPDATE grupper SET box1 = COALESCE(NULLIF(trim(box1), ''), $3), box2 = $4, box3 = $5, box8 = $6, box9 = $7 WHERE $where",
                [...$groupKey, $stockAccount, $stockAccount, $costAccount, $path === 'box8' ? 'on' : '', $path === 'box9' ? 'on' : '']
            );

            $out = $this->runChildJson('run_batch_kob.php', array_merge([$orderId, CharacterizationEnv::testDb(), 'DO'], $charset !== '' ? [$charset] : []));
        } finally {
            self::rows("UPDATE grupper SET box2 = $2 WHERE art = 'RA' AND kodenr = $1", [(string)self::$regnaar, $ra['box2']]);
            self::rows(
                "UPDATE grupper SET box1 = $3, box2 = $4, box3 = $5, box8 = $6, box9 = $7 WHERE $where",
                [...$groupKey, $group['box1'], $group['box2'], $group['box3'], $group['box8'], $group['box9']]
            );
        }
        $this->assertSame($group, self::one("SELECT box1, box2, box3, box8, box9 FROM grupper WHERE $where", $groupKey), 'the item group is restored exactly');
        $this->assertSame($ra, self::one("SELECT box2 FROM grupper WHERE art = 'RA' AND kodenr = $1", [(string)self::$regnaar]), 'the fiscal year is restored');
        return [$out, $stockAccount, $costAccount];
    }

    /** @return array<string, array{0: bool}> Whether the item group's box3 is blank before the test fills it. */
    public static function costAccountBefore(): array
    {
        return [
            'box3 as installed' => [false],
            'box3 blank before the test, restored blank' => [true],
        ];
    }

    /**
     * A sales order with one stocked item line (1 x 100, cost price 40) whose line carries $project, and a batch_kob
     * row that points at the order and its line.
     *
     * @return array{0: array{id: int, ordrenr: int, sum: float, moms: float}, 1: int, 2: int, 3: array<string, mixed>}
     *         [order, order line id, batch_kob id, item]
     */
    private function saleWithBatchKobRow(string $project): array
    {
        $item = self::$fx->item(['beholdning' => 10.0, 'salgspris' => 100.00, 'kostpris' => 40.00]);
        $sale = self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => 1]]);
        self::rows('UPDATE ordrelinjer SET projekt = $1 WHERE ordre_id = $2', [$project, $sale['id']]);
        $line = self::one('SELECT id FROM ordrelinjer WHERE ordre_id = $1 AND posnr = 1', [$sale['id']]);
        $batch = self::one(
            'INSERT INTO batch_kob (vare_id, linje_id, ordre_id, kobsdate, fakturadate, antal, rest, pris, lager)
             VALUES ($1, $2, $3, CURRENT_DATE, CURRENT_DATE, 1, 0, 40, 0) RETURNING id',
            [$item['id'], $line['id'], $sale['id']]
        );
        return [$sale, (int)$line['id'], (int)$batch['id'], $item];
    }
}
