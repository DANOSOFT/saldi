<?php
// tests/characterization/includes/BatchStockStatusRepairTest.test.php
//
// SST-1029: before SST-960 a sale of an item with batch control was taken off lagerstatus twice, so lagerstatus
// is too low on existing ledgers. includes/opdat_func/repairBatchStockStatus.php (called from betweenUpdates.php)
// sets lagerstatus per warehouse and variant to the rest of the item's batches there, once, and only where the
// batches' rest equals varer.beholdning. Other items are left alone and listed in the flag system/batch_stock_status.
//
// Each run is a child process (support/run_batch_stock_repair.php), i.e. one login. The tests share one tenant, so
// each test removes the flag before it runs the repair and only asserts on its own items. All data is made up.
//
// Requires the docker-compose stack (or SALDI_CHAR_PG* pointing at a PostgreSQL) - skips cleanly otherwise.
//
// History:
// 20261217 CL/MMR SST-1029 Created.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class BatchStockStatusRepairTest extends CharacterizationTestCase
{
    /** An item group with stock and batch control, copied from the fixture's stock group. */
    private static int $batchGroup = 0;

    private string $log = '';

    protected function setUp(): void
    {
        $this->log = (string)tempnam(sys_get_temp_dir(), 'sst1029');
    }

    protected function tearDown(): void
    {
        if (is_file($this->log)) {
            unlink($this->log);
        }
    }

    /** A stock item in an item group with batch control, with $stock on the item card. */
    private function batchItem(float $stock): array
    {
        $item = self::$fx->item(['beholdning' => $stock, 'kostpris' => 50.00]);
        if (self::$batchGroup === 0) {
            $from = self::one("SELECT * FROM grupper WHERE art = 'VG' AND kodenr::text = $1 AND fiscal_year = $2", [(string)$item['gruppe'], self::$regnaar]);
            unset($from['id']);
            $from['kodenr'] = (string)(9340 + random_int(0, 99));
            $from['beskrivelse'] = 'Batch-kontrol (test)';
            $from['box9'] = 'on';
            $cols = array_keys($from);
            $marks = implode(', ', array_map(fn (int $i): string => '$' . ($i + 1), array_keys($cols)));
            self::rows('INSERT INTO grupper (' . implode(', ', $cols) . ") VALUES ($marks)", array_values($from));
            self::$batchGroup = (int)$from['kodenr'];
        }
        self::rows('UPDATE varer SET gruppe = $1 WHERE id = $2', [self::$batchGroup, $item['id']]);
        $item['gruppe'] = self::$batchGroup;
        return $item;
    }

    /** A batch of the item with $rest left (null: a purchase not received yet). */
    private static function batch(array $item, ?float $rest, ?int $warehouse = 1, int $variant = 0): void
    {
        self::rows('INSERT INTO batch_kob (vare_id, variant_id, lager, antal, rest, kobsdate) VALUES ($1, $2, $3, 10, $4, now())',
            [$item['id'], $variant, $warehouse, $rest]);
    }

    /** A lagerstatus row of the item; returns its id. */
    private static function statusRow(array $item, float $stock, ?int $warehouse = 1, int $variant = 0): int
    {
        return (int)self::one('INSERT INTO lagerstatus (vare_id, variant_id, lager, beholdning) VALUES ($1, $2, $3, $4) RETURNING id',
            [$item['id'], $variant, $warehouse, $stock])['id'];
    }

    private static function stockOf(int $statusId): float
    {
        return (float)self::one('SELECT beholdning FROM lagerstatus WHERE id = $1', [$statusId])['beholdning'];
    }

    /** One login running the repair, as betweenUpdates.php does; the flag is removed first unless $keepFlag. */
    private function repair(bool $keepFlag = false): string
    {
        if (!$keepFlag) {
            self::rows("DELETE FROM settings WHERE var_grp = 'system' AND var_name = 'batch_stock_status'");
        }
        return $this->runChildJson('run_batch_stock_repair.php', [$this->log, CharacterizationEnv::testDb()])['result'];
    }

    private static function flagDescription(): string
    {
        $flag = self::one("SELECT var_description FROM settings WHERE var_grp = 'system' AND var_name = 'batch_stock_status'");
        self::assertNotNull($flag, 'the flag system/batch_stock_status is written');
        return (string)$flag['var_description'];
    }

    public function test_a_sale_taken_off_twice_before_sst960_is_repaired_from_the_batches(): void
    {
        $item = $this->batchItem(0.0);
        $purchase = self::$fx->creditorOrder(self::$fx->creditor(), [['item' => $item, 'antal' => 10, 'pris' => 100.00]]);
        self::rows("UPDATE ordrelinjer SET leveres = 10, batch_batch_no = 'BATCH-' || id WHERE ordre_id = $1 AND vare_id > 0", [$purchase['id']]);
        self::runChild('run_modtag_page.php', [$purchase['id'], CharacterizationEnv::sessionId()]);
        $sale = self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => 4]]);
        $this->runChildJson('run_order_lifecycle.php', ['deliver', $sale['id'], 4, CharacterizationEnv::testDb()]);
        $row = self::one('SELECT id, beholdning FROM lagerstatus WHERE vare_id = $1', [$item['id']]);
        $this->assertEqualsWithDelta(6.0, (float)$row['beholdning'], 0.001, 'with SST-960 the sale is counted once');
        // What batch_salg_lev() did before SST-960: the 4 taken off lagerstatus a second time.
        self::rows('UPDATE lagerstatus SET beholdning = beholdning - 4 WHERE id = $1', [$row['id']]);

        $this->assertSame('done', $this->repair());

        $this->assertEqualsWithDelta(6.0, self::stockOf((int)$row['id']), 0.001, 'lagerstatus is the rest of the batch again');
        $this->assertEqualsWithDelta(6.0, (float)self::one('SELECT beholdning FROM varer WHERE id = $1', [$item['id']])['beholdning'], 0.001, 'the item card is not touched');
        $this->assertMatchesRegularExpression('/item ' . preg_quote($item['varenr'], '/') . " \\(vare_id {$item['id']}\\) id {$row['id']} 2(\\.0+)? -> 6(\\.0+)?/", (string)file_get_contents($this->log), 'the change is logged');
    }

    public function test_each_warehouse_and_variant_gets_the_rest_of_its_own_batches(): void
    {
        $item = $this->batchItem(14.0);
        self::batch($item, 5.0, 1);
        self::batch($item, 1.0, 1);
        self::batch($item, 3.0, 2);
        self::batch($item, 4.0, 2, 7);
        self::batch($item, 1.0, 2, 7);
        $first = self::statusRow($item, 2.0, 1);
        $second = self::statusRow($item, 3.0, 2);
        $variant = self::statusRow($item, -1.0, 2, 7);

        $this->assertSame('done', $this->repair());

        $this->assertEqualsWithDelta(6.0, self::stockOf($first), 0.001, 'warehouse 1: 5 + 1');
        $this->assertEqualsWithDelta(3.0, self::stockOf($second), 0.001, 'warehouse 2 was right and stays');
        $this->assertEqualsWithDelta(5.0, self::stockOf($variant), 0.001, 'warehouse 2, variant 7: 4 + 1');
    }

    public function test_no_warehouse_counts_as_warehouse_1_and_the_row_keeps_its_number(): void
    {
        $item = $this->batchItem(7.0);
        self::batch($item, 4.0, null);
        self::batch($item, 2.0, 0);
        self::batch($item, 1.0, 1);
        $row = self::statusRow($item, 1.0, 0);

        $this->assertSame('done', $this->repair());

        $this->assertEqualsWithDelta(7.0, self::stockOf($row), 0.001, 'batches without a warehouse count as warehouse 1');
        $this->assertSame(0, (int)self::one('SELECT lager FROM lagerstatus WHERE id = $1', [$row])['lager'], 'the row stays on warehouse 0');
    }

    public function test_a_warehouse_without_rest_gets_0_and_a_purchase_not_received_does_not_count(): void
    {
        $item = $this->batchItem(4.0);
        self::batch($item, 4.0, 1);
        self::batch($item, null, 2);
        $first = self::statusRow($item, 1.0, 1);
        $second = self::statusRow($item, 3.0, 2);

        $this->assertSame('done', $this->repair());

        $this->assertEqualsWithDelta(4.0, self::stockOf($first), 0.001);
        $this->assertEqualsWithDelta(0.0, self::stockOf($second), 0.001, 'no batch has rest in warehouse 2');
    }

    public function test_an_item_whose_batches_do_not_match_the_item_card_is_left_alone_and_listed(): void
    {
        $item = $this->batchItem(9.0);
        self::batch($item, 6.0, 1);
        $row = self::statusRow($item, 2.0, 1);

        $this->assertSame('done', $this->repair());

        $this->assertEqualsWithDelta(2.0, self::stockOf($row), 0.001, 'not touched');
        $this->assertStringContainsString($item['varenr'], self::flagDescription(), 'listed for a manual check');
        $this->assertMatchesRegularExpression('/item ' . preg_quote($item['varenr'], '/') . " \\(vare_id {$item['id']}\\) left alone: the batches' rest 6 is not the item card's 9(\\.0+)?/", (string)file_get_contents($this->log));
    }

    public function test_an_item_with_two_rows_for_a_warehouse_with_stock_is_left_alone_and_listed(): void
    {
        $item = $this->batchItem(6.0);
        self::batch($item, 4.0, 1);
        self::batch($item, 2.0, 2);
        $first = self::statusRow($item, 1.0, 1);
        $double = self::statusRow($item, 1.0, 1);
        $second = self::statusRow($item, 1.0, 2);

        $this->assertSame('done', $this->repair());

        $this->assertEqualsWithDelta(1.0, self::stockOf($first), 0.001);
        $this->assertEqualsWithDelta(1.0, self::stockOf($double), 0.001);
        $this->assertEqualsWithDelta(1.0, self::stockOf($second), 0.001, 'nothing of the item is changed, not even warehouse 2');
        $this->assertStringContainsString($item['varenr'], self::flagDescription());
    }

    public function test_an_item_with_stock_in_a_warehouse_without_a_row_is_left_alone_and_listed(): void
    {
        $item = $this->batchItem(5.0);
        self::batch($item, 3.0, 1);
        self::batch($item, 2.0, 3);
        $row = self::statusRow($item, 1.0, 1);

        $this->assertSame('done', $this->repair());

        $this->assertEqualsWithDelta(1.0, self::stockOf($row), 0.001);
        $this->assertNull(self::one('SELECT id FROM lagerstatus WHERE vare_id = $1 AND lager = 3', [$item['id']]), 'no row is made');
        $this->assertStringContainsString($item['varenr'], self::flagDescription());
    }

    public function test_an_item_without_batch_control_is_not_touched(): void
    {
        $item = self::$fx->item(['beholdning' => 8.0]);
        self::batch($item, 8.0, 1);
        $row = self::statusRow($item, 3.0, 1);

        $this->assertSame('done', $this->repair());

        $this->assertEqualsWithDelta(3.0, self::stockOf($row), 0.001);
        $this->assertStringNotContainsString($item['varenr'], self::flagDescription());
    }

    public function test_a_second_run_changes_nothing_and_the_flag_stops_it(): void
    {
        $item = $this->batchItem(5.0);
        self::batch($item, 5.0, 1);
        $row = self::statusRow($item, 1.0, 1);
        $this->assertSame('done', $this->repair());
        $this->assertEqualsWithDelta(5.0, self::stockOf($row), 0.001);

        // With the flag kept, the next login does nothing at all, even where something would be repaired.
        self::rows('UPDATE lagerstatus SET beholdning = 1 WHERE id = $1', [$row]);
        $this->assertSame('done', $this->repair(true));
        $this->assertEqualsWithDelta(1.0, self::stockOf($row), 0.001, 'the flag says it has run');

        // Without the flag, a run over repaired figures changes nothing of the item.
        self::rows('UPDATE lagerstatus SET beholdning = 5 WHERE id = $1', [$row]);
        file_put_contents($this->log, '');
        $this->assertSame('done', $this->repair());
        $this->assertEqualsWithDelta(5.0, self::stockOf($row), 0.001);
        $this->assertStringNotContainsString("item {$item['varenr']} ", (string)file_get_contents($this->log), 'nothing to log for the item');
    }

    public function test_a_login_that_finds_the_flag_does_not_wait_for_the_lock(): void
    {
        self::rows("DELETE FROM settings WHERE var_grp = 'system' AND var_name = 'batch_stock_status'");
        self::rows("INSERT INTO settings (var_name, var_grp, var_value, var_description, user_id) VALUES ('batch_stock_status', 'system', '20261217', 'done by another login', 0)");
        self::one("SELECT pg_advisory_lock(hashtext('saldi_batch_stock_status')) AS l");
        try {
            $child = CharacterizationEnv::runChild(__DIR__ . '/../support/run_batch_stock_repair.php', [$this->log, CharacterizationEnv::testDb()]);
        } finally {
            self::one("SELECT pg_advisory_unlock(hashtext('saldi_batch_stock_status')) AS l");
        }
        $this->assertStringContainsString('"result":"done"', $child['stdout'], 'the flag is read before the lock is asked for');
        $this->assertSame('done by another login', self::flagDescription());
    }
}
