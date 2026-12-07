<?php
// tests/shopify/OrderMoveSyncTest.php
//
// order.move, barrier.sweep and the move list (SD-760, WP10-2) on a test tenant against the
// FakeShopifyStore, through the worker as tools/shopify_worker.php wires them (run_writeback.php).
// Skipped without the test database.
//
// History:
// 20261113 CL/MJ SD-760: created.
// 20261126 CL/MJ SD-760: a move job that died no longer holds saldi-behandlet back, and a bug in the move is a failed attempt.
//                An expired barrier with nothing to move is done without an alarm.
// 20261126 CL/MJ SD-760 (Sol): a move still queued when the sweep ran reads the order and resolves the alarm.
// 20261130 CL/MJ SD-760: an expired barrier whose read ran out of time yields, then is done without an alarm.
//                One whose read keeps running out of time is abandoned after SHOPIFY_MOVE_EXPIRED_READ_YIELDS passes (Sol).
//                A barrier that expires while the read runs out of time yields the same way (Sol).
// 20261204 CL/LH SD-760: an order whose fulfillment orders don't exist yet waits, then moves; abandoned at barrier expiry; a fulfilled line is done.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/ShopifyEnv.php';

final class OrderMoveSyncTest extends TestCase
{
    private const DAY = '2026-11-13';

    private static ?string $skip = null;
    private static string $db = '';
    /** @var resource|\PgSql\Connection|null */
    private $conn = null;
    private string $state = '';
    /** @var list<string> location GIDs: index 0 is lager 91, 1 is 92, 2 is 93 */
    private array $locations = [];
    private int $ordrenr = 7600;

    public static function setUpBeforeClass(): void
    {
        self::$skip = ShopifyEnv::unavailableReason();
        if (self::$skip !== null) {
            return;
        }
        try {
            self::$db = ShopifyEnv::testDb('_fm');
            ShopifyEnv::cloneTenant(self::$db);
            ShopifyEnv::registerTenant(self::$db);
            $run = ShopifyEnv::runSchema(self::$db, 'ensure');
            if ($run['exit'] !== 0) {
                throw new RuntimeException('schema ensure failed: ' . $run['stderr']);
            }
        } catch (Throwable $e) {
            self::tearDownAfterClass();
            throw $e;
        }
    }

    public static function tearDownAfterClass(): void
    {
        ShopifyEnv::unregisterTenants();
        ShopifyEnv::dropOwnedTenants();
    }

    protected function setUp(): void
    {
        if (self::$skip !== null) {
            $this->markTestSkipped(self::$skip);
        }
        $this->conn = ShopifyEnv::connect(self::$db);
        $this->state = tempnam(sys_get_temp_dir(), 'sd760_');
        foreach (['shopify_order_links', 'shopify_jobs', 'shopify_errors', 'shopify_move_barriers', 'shopify_location_map', 'shopify_lager', 'dokument_links', 'shopify_shops'] as $table) {
            $this->sql("DELETE FROM $table");
        }
        $this->sql("DELETE FROM ordrelinjer WHERE ordre_id IN (SELECT id FROM ordrer WHERE firmanavn = 'SD760')");
        $this->sql("DELETE FROM ordrer WHERE firmanavn = 'SD760'");
        $this->sql("DELETE FROM grupper WHERE art = 'LG' AND kodenr::text IN ('91', '92', '93')");
        $this->sql("INSERT INTO grupper (beskrivelse, kodenr, art) VALUES ('Mårum', 91, 'LG'), ('Hillerød', 92, 'LG'), ('Roskilde', 93, 'LG')");
        $this->sql("DELETE FROM settings WHERE var_grp = 'shopify' AND var_name = 'webhook_base_url'");
        $this->sql("INSERT INTO settings (var_grp, var_name, var_value) VALUES ('shopify', 'webhook_base_url', 'https://saldi.example')");
        $this->sql("INSERT INTO shopify_shops (shop_key, domain, is_primary, orders_enabled) VALUES ('hml', 'hml-fake.myshopify.com', true, true)");
        $this->locations = $this->steps(['location', 'Lager 2'], ['location', 'Lager 3'])['locations'];
        $shopId = $this->shopId();
        foreach ([91, 92, 93] as $i => $lager) {
            $this->sql("INSERT INTO shopify_lager (lager, rolle, prioritet) VALUES ($1, 'saelgbar', $2)", [$lager, $i + 1]);
            $this->sql('INSERT INTO shopify_location_map (shop_id, lager, location_gid) VALUES ($1, $2, $3)', [$shopId, $lager, $this->locations[$i]]);
        }
    }

    protected function tearDown(): void
    {
        if ($this->conn) {
            pg_close($this->conn);
        }
        foreach ([$this->state, $this->state . '.heartbeat'] as $file) {
            if ($file !== '' && is_file($file)) {
                unlink($file);
            }
        }
    }

    private function sql(string $sql, array $params = []): array
    {
        return ShopifyEnv::rows($this->conn, $sql, $params);
    }

    private function steps(array ...$steps): array
    {
        $run = ShopifyEnv::waitChild(ShopifyEnv::startChild('run_writeback.php', [self::$db, $this->state, json_encode($steps)]));
        $this->assertSame(0, $run['exit'], $run['stderr'] . $run['stdout']);
        return $run['result'];
    }

    private function shopId(): int
    {
        return (int)$this->sql("SELECT id FROM shopify_shops WHERE shop_key = 'hml'")[0]['id'];
    }

    /**
     * An invoiced web order as the import leaves it: its Saldi lines, allocation_v1, a barrier per
     * item, and order.tags queued. The barriers expire in a day rather than 30 minutes: expires_at has
     * no time zone, and this connection's zone may not be the worker's.
     *
     * @param list<array{gid: string, rows: list<array{0: string, 1: int, 2: int}>, set?: array{0: string, 1: int}}> $lines
     *   rows: [varenr, lager, antal]; set: [varenr, lager] of the set's own line
     */
    private function invoiced(string $gid, array $lines, ?int $shipLager = 91, string $day = self::DAY): int
    {
        $ordreId = (int)$this->sql("INSERT INTO ordrer (ordrenr, fakturanr, art, status, firmanavn, ordredate) VALUES ($1, $2, 'DO', 4, 'SD760', $3) RETURNING id",
            [$this->ordrenr, (string)$this->ordrenr++, $day])[0]['id'];
        $insert = 'INSERT INTO ordrelinjer (ordre_id, posnr, varenr, beskrivelse, antal, lager) VALUES ($1, $2, $3, $4, $5, $6) RETURNING id';
        $alloc = [];
        $posnr = 0;
        foreach ($lines as $line) {
            $rows = [];
            foreach ($line['rows'] as [$varenr, $lager, $antal]) {
                $id = (int)$this->sql($insert, [$ordreId, ++$posnr, $varenr, "Vare $varenr", $antal, $lager])[0]['id'];
                $rows[] = ['ordrelinje_id' => $id, 'vare_id' => $posnr, 'lager' => $lager, 'quantity_milli' => 1000 * $antal];
            }
            $quantity = isset($line['set']) ? $rows[0]['quantity_milli'] / 1000 : array_sum(array_column($rows, 'quantity_milli')) / 1000;
            if (isset($line['set'])) {
                $id = (int)$this->sql($insert, [$ordreId, ++$posnr, $line['set'][0], "Sæt {$line['set'][0]}", $quantity, $line['set'][1]])[0]['id'];
                $rows[] = ['ordrelinje_id' => $id, 'vare_id' => $posnr, 'lager' => $line['set'][1], 'quantity_milli' => 1000 * $quantity, 'set_line' => true];
            }
            $alloc[] = ['line_gid' => $line['gid'], 'vare_id' => $posnr, 'quantity' => $quantity, 'set' => isset($line['set']),
                'split' => count(array_unique(array_column($rows, 'lager'))) > 1, 'lager' => $line['set'][1] ?? $rows[0]['lager'], 'rows' => $rows];
        }
        $flags = json_encode(['intake' => ['tags' => [], 'total_diff' => 0], 'allocation_v1' => ['lines' => $alloc]]);
        $linkSql = "INSERT INTO shopify_order_links (shop_id, order_gid, order_name, ordre_id, direction, state, ship_lager, flags) VALUES ($1, $2, $3, $4, 'web', 'invoiced', $5, $6::jsonb) RETURNING id";
        $linkId = (int)$this->sql($linkSql, [$this->shopId(), $gid, '#' . $this->ordrenr, $ordreId, $shipLager, $flags])[0]['id'];
        $this->sql("INSERT INTO shopify_move_barriers (shop_id, vare_id, ordre_id, expires_at) SELECT $1, v, $2, now() + interval '1 day' FROM generate_series(1, $3) v",
            [$this->shopId(), $ordreId, $posnr]);
        $payload = json_encode(['link_id' => $linkId, 'ordre_id' => $ordreId, 'order_gid' => $gid]);
        $this->sql("INSERT INTO shopify_jobs (type, shop_id, dedupe_key, payload, priority) VALUES ('order.tags', $1, $2, $3::jsonb, 10)", [$this->shopId(), "hml:$gid", $payload]);
        return $ordreId;
    }

    private function writeback(string $gid): array
    {
        return json_decode($this->sql('SELECT flags FROM shopify_order_links WHERE order_gid = $1', [$gid])[0]['flags'], true)['writeback_v1'] ?? [];
    }

    /** @return list<string> */
    private function barriers(int $ordreId): array
    {
        return array_values(array_unique(array_column($this->sql('SELECT state FROM shopify_move_barriers WHERE ordre_id = $1', [$ordreId]), 'state')));
    }

    /** @return list<string> the mutations sent, in order */
    private static function mutations(array $run): array
    {
        return array_values(array_filter(array_merge([], ...array_column($run['calls'], 'roots')), fn(string $r): bool => $r !== 'order'));
    }

    private function retryNow(): void
    {
        $this->sql("UPDATE shopify_jobs SET next_run_at = now() WHERE state = 'queued'");
    }

    /** K17: 2 of 3 from Mårum, 1 from Hillerød; Shopify put all 3 on Lager 1. */
    public function testALineDrawnFromAnotherLagerIsMovedThereBeforeSaldiBehandletAndTheBarrierIsReleased(): void
    {
        $order = $this->steps(['web_order', [['STOL-X', 3, [0 => 5, 1 => 5]]]])['results'][0];
        $line = $order['lines']['STOL-X'];
        $ordreId = $this->invoiced($order['order'], [['gid' => $line, 'rows' => [['STOL-X', 91, 2], ['STOL-X', 92, 1]]]]);

        $run = $this->steps(['pass']);

        $this->assertSame([['order.tags', 'done'], ['order.move', 'done'], ['order.references', 'done'], ['order.note', 'done'], ['order.processed', 'done']], $run['results'][0]);
        $this->assertSame(['fulfillmentOrderMove', 'metafieldsSet', 'tagsAdd'], self::mutations($run), 'the move, then the numbers and saldi-behandlet');
        $this->assertSame([[0, $line, 2], [1, $line, 1]], $run['orders'][$order['order']]['open'], 'one card per location');
        $this->assertSame(['released'], $this->barriers($ordreId), 'released at once, not held until expiry');
        $this->assertSame('done', $this->writeback($order['order'])['order.move']);
    }

    public function testAnOrderWhereShopifyAlreadyHasItMovesNothingAndReleasesTheBarrierAtOnce(): void
    {
        $order = $this->steps(['web_order', [['STOL-X', 2, [0 => 5]]]])['results'][0];
        $ordreId = $this->invoiced($order['order'], [['gid' => $order['lines']['STOL-X'], 'rows' => [['STOL-X', 91, 2]]]]);

        $run = $this->steps(['pass']);

        $this->assertSame(['metafieldsSet', 'tagsAdd'], self::mutations($run), 'no fulfillmentOrderMove');
        $this->assertSame(['released'], $this->barriers($ordreId));
        $this->assertSame('done', $this->writeback($order['order'])['order.move']);
    }

    /**
     * A lost move answer: nothing is read, sent, released or expired until Shopify can no longer apply
     * the move, then the fresh read finds it done. Not sent a second time, and the hold outlasts it.
     */
    public function testALostMoveAnswerHoldsTheOrderUntilItsLateWindowIsOverThenIsReadNotSentAgain(): void
    {
        $order = $this->steps(['web_order', [['STOL-X', 1, [0 => 5, 1 => 5]]]])['results'][0];
        $line = $order['lines']['STOL-X'];
        $ordreId = $this->invoiced($order['order'], [['gid' => $line, 'rows' => [['STOL-X', 92, 1]]]]);

        $lost = $this->steps(['fail', 'fulfillmentOrderMove', 'timeout_after_apply'], ['pass']);
        $this->retryNow();
        $waiting = $this->steps(['pass']);
        $held = $this->barriers($ordreId);
        $this->sql("UPDATE shopify_order_links SET flags = jsonb_set(flags, '{move_v1,pending_until}', '\"1\"') WHERE order_gid = $1", [$order['order']]);
        $this->retryNow();
        $after = $this->steps(['pass']);

        $this->assertSame(['fulfillmentOrderMove', 'metafieldsSet'], self::mutations($lost), 'the move run ends at the lost answer');
        $this->assertContains(['order.move', 'yielded'], $lost['results'][1]);
        $this->assertSame([], $waiting['calls'], 'nothing read or sent inside the late window');
        $this->assertSame(['open'], $held, 'held while the move may still land');
        $this->assertSame(['tagsAdd'], self::mutations($after), 'read and found done, not moved again; then saldi-behandlet');
        $this->assertSame([[1, $line, 1]], $after['orders'][$order['order']]['open']);
        $this->assertSame(['released'], $this->barriers($ordreId));
    }

    /**
     * Imported before Shopify made the order's fulfillment orders: the move is not done, the barriers stay and
     * saldi-behandlet waits. The next pass after Shopify made them moves the line and is done.
     */
    public function testAnOrderWithoutFulfillmentOrdersYetWaitsThenMovesOnceShopifyMakesThem(): void
    {
        $order = $this->steps(['web_order', [['STOL-X', 1, [0 => 5, 1 => 5]]]])['results'][0];
        $line = $order['lines']['STOL-X'];
        $ordreId = $this->invoiced($order['order'], [['gid' => $line, 'rows' => [['STOL-X', 92, 1]]]]);

        $first = $this->steps(['fos_later', $order['order']], ['pass']);

        $this->assertContains(['order.move', 'yielded'], $first['results'][1]);
        $this->assertContains(['order.processed', 'yielded'], $first['results'][1], 'saldi-behandlet waits for the move');
        $this->assertSame(['metafieldsSet'], self::mutations($first), 'no move, no saldi-behandlet');
        $this->assertSame(['open'], $this->barriers($ordreId), 'still held');
        $this->assertSame('pending', $this->writeback($order['order'])['order.move']);
        $this->assertSame([], $this->sql("SELECT ref FROM shopify_errors WHERE kind = 'order.move'"));
        $this->assertSame([['queued', '0']], array_map('array_values', $this->sql("SELECT state, attempts::text FROM shopify_jobs WHERE type = 'order.move'")),
            'queued again without using up an attempt');

        $this->retryNow();
        $run = $this->steps(['fos_now', $order['order']], ['pass']);

        $this->assertContains(['order.move', 'done'], $run['results'][1]);
        $this->assertSame(['fulfillmentOrderMove', 'tagsAdd'], self::mutations($run));
        $this->assertSame([[1, $line, 1]], $run['orders'][$order['order']]['open']);
        $this->assertSame(['released'], $this->barriers($ordreId));
        $this->assertSame('done', $this->writeback($order['order'])['order.move']);
    }

    /** Shopify never makes the fulfillment orders: once the barrier expires the move is abandoned with the alarm, as any other. */
    public function testAnOrderWhoseFulfillmentOrdersNeverAppearIsAbandonedWithAnAlarmWhenTheBarrierExpires(): void
    {
        $order = $this->steps(['web_order', [['STOL-X', 1, [0 => 5, 1 => 5]]]])['results'][0];
        $ordreId = $this->invoiced($order['order'], [['gid' => $order['lines']['STOL-X'], 'rows' => [['STOL-X', 92, 1]]]]);
        $first = $this->steps(['fos_later', $order['order']], ['pass']);
        $this->sql("UPDATE shopify_move_barriers SET expires_at = now() - interval '1 day'");
        $this->retryNow();

        $run = $this->steps(['pass']);
        $this->retryNow();
        $after = $this->steps(['pass']);

        $this->assertContains(['order.move', 'yielded'], $first['results'][1]);
        $this->assertContains(['order.move', 'done'], $run['results'][0]);
        $this->assertSame('abandoned', $this->writeback($order['order'])['order.move']);
        $this->assertSame(['abandoned'], $this->barriers($ordreId));
        $this->assertSame([(string)$ordreId], array_column($this->sql("SELECT ref FROM shopify_errors WHERE kind = 'order.move' AND resolved_at IS NULL"), 'ref'));
        $this->assertNotContains('fulfillmentOrderMove', array_merge(self::mutations($run), self::mutations($after)), 'nothing moved');
        $this->assertSame('done', $this->writeback($order['order'])['order.processed'] ?? null, 'saldi-behandlet is not held back');
    }

    /** The sweep expires the barrier first while the waiting move is queued: the move then reads, still finds no fulfillment order, and abandons with the alarm open. */
    public function testTheSweepFirstThenAMoveStillWithoutFulfillmentOrdersIsAbandonedAndKeepsTheAlarm(): void
    {
        $order = $this->steps(['web_order', [['STOL-X', 1, [0 => 5, 1 => 5]]]])['results'][0];
        $ordreId = $this->invoiced($order['order'], [['gid' => $order['lines']['STOL-X'], 'rows' => [['STOL-X', 92, 1]]]]);
        $this->steps(['fos_later', $order['order']], ['pass']);
        $this->sql("UPDATE shopify_jobs SET next_run_at = now() + interval '2 days' WHERE state = 'queued'");
        $this->sql("UPDATE shopify_move_barriers SET expires_at = now() - interval '1 day'");
        $this->sql("INSERT INTO shopify_jobs (type, shop_id, dedupe_key, payload, priority) VALUES ('barrier.sweep', $1, 'hml:sweep', '{}'::jsonb, 15)", [$this->shopId()]);

        $swept = $this->steps(['pass']);
        $pending = $this->writeback($order['order'])['order.move'] ?? null;
        $sweptBarriers = $this->barriers($ordreId);
        $sweptAlarm = $this->sql("SELECT id, ref FROM shopify_errors WHERE kind = 'order.move' AND resolved_at IS NULL");
        $this->retryNow();
        $run = $this->steps(['pass']);

        $this->assertSame([['barrier.sweep', 'done']], $swept['results'][0]);
        $this->assertSame('pending', $pending, 'the sweep leaves a queued move to decide');
        $this->assertSame(['abandoned'], $sweptBarriers, 'the sweep expired the barrier');
        $this->assertSame([(string)$ordreId], array_column($sweptAlarm, 'ref'), 'the sweep alarms');
        $this->assertContains(['order.move', 'done'], $run['results'][0]);
        $this->assertSame('abandoned', $this->writeback($order['order'])['order.move']);
        $this->assertSame(['abandoned'], $this->barriers($ordreId));
        $this->assertNotContains('fulfillmentOrderMove', self::mutations($run));
        $this->assertSame(array_column($sweptAlarm, 'id'), array_column($this->sql("SELECT id FROM shopify_errors WHERE kind = 'order.move' AND resolved_at IS NULL"), 'id'),
            'the same alarm stays open');
    }

    /** A line already fulfilled from where Shopify had it: nothing to move, done at once, no wait. */
    public function testAFulfilledLineIsDoneAtOnceWithoutWaiting(): void
    {
        $order = $this->steps(['web_order', [['STOL-X', 1, [0 => 5, 1 => 5]]]])['results'][0];
        $ordreId = $this->invoiced($order['order'], [['gid' => $order['lines']['STOL-X'], 'rows' => [['STOL-X', 92, 1]]]]);

        $run = $this->steps(['fulfil', $order['order']], ['pass']);

        $this->assertContains(['order.move', 'done'], $run['results'][1]);
        $this->assertSame(['fulfillmentCreate', 'metafieldsSet', 'tagsAdd'], self::mutations($run), 'no fulfillmentOrderMove');
        $this->assertSame(['released'], $this->barriers($ordreId));
        $this->assertSame('done', $this->writeback($order['order'])['order.move']);
    }

    /** A partial move makes a new fulfillment order; the next move is planned from a fresh read, not from the ids before it. */
    public function testAMoveThatMakesANewFulfillmentOrderIsFollowedByTheNextFromAFreshRead(): void
    {
        $order = $this->steps(['web_order', [['STOL-X', 3, [0 => 5, 1 => 5, 2 => 5]], ['BORD-Y', 1, [0 => 5, 1 => 5, 2 => 5]]]])['results'][0];
        [$stol, $bord] = [$order['lines']['STOL-X'], $order['lines']['BORD-Y']];
        $this->invoiced($order['order'], [
            ['gid' => $stol, 'rows' => [['STOL-X', 91, 1], ['STOL-X', 92, 1], ['STOL-X', 93, 1]]],
            ['gid' => $bord, 'rows' => [['BORD-Y', 92, 1]]],
        ]);

        $run = $this->steps(['pass']);

        $this->assertSame(['fulfillmentOrderMove', 'fulfillmentOrderMove', 'metafieldsSet', 'tagsAdd'], self::mutations($run));
        $expected = [[0, $stol, 1], [1, $bord, 1], [1, $stol, 1], [2, $stol, 1]];
        sort($expected);
        $this->assertSame($expected, $run['orders'][$order['order']]['open']);
    }

    /** A destination that does not stock the item refuses; the third failed attempt abandons the move. */
    public function testARefusedMoveIsAbandonedOnTheThirdAttemptWithAnAlarmAndTheStockPushGoesAhead(): void
    {
        $order = $this->steps(['web_order', [['STOL-X', 1, [0 => 5, 1 => 5]]]])['results'][0];
        $ordreId = $this->invoiced($order['order'], [['gid' => $order['lines']['STOL-X'], 'rows' => [['STOL-X', 92, 1]]]]);
        $this->steps(['unstock', 'STOL-X', 1]);

        $first = $this->steps(['pass']);
        $held = $this->barriers($ordreId);
        $this->retryNow();
        $second = $this->steps(['pass']);
        $this->retryNow();
        $third = $this->steps(['pass']);

        $this->assertContains(['order.move', 'failed'], $first['results'][0]);
        $this->assertContains(['order.processed', 'yielded'], $first['results'][0], 'saldi-behandlet waits for the move');
        $this->assertSame(['open'], $held, 'held while the move is retried');
        $this->assertContains(['order.move', 'failed'], $second['results'][0]);
        $this->assertSame([['order.move', 'done'], ['order.processed', 'done']], $third['results'][0]);
        $this->assertSame(['abandoned'], $this->barriers($ordreId));
        $this->assertSame('abandoned', $this->writeback($order['order'])['order.move']);
        $this->assertSame(['saldi-behandlet'], $third['orders'][$order['order']]['tags']);
        $alarm = $this->sql("SELECT ref, message FROM shopify_errors WHERE kind = 'order.move' AND resolved_at IS NULL");
        $this->assertSame((string)$ordreId, $alarm[0]['ref']);
        $this->assertStringContainsString("doesn't stock", $alarm[0]['message']);
    }

    /** Once the barrier has expired its stock is published again: the move is abandoned before anything is sent. */
    public function testAMoveWhoseBarrierHasExpiredIsAbandonedWithoutMoving(): void
    {
        $order = $this->steps(['web_order', [['STOL-X', 1, [0 => 5, 1 => 5]]]])['results'][0];
        $line = $order['lines']['STOL-X'];
        $ordreId = $this->invoiced($order['order'], [['gid' => $line, 'rows' => [['STOL-X', 92, 1]]]]);
        $this->sql("UPDATE shopify_move_barriers SET expires_at = now() - interval '1 day'");

        $run = $this->steps(['pass']);

        $this->assertContains(['order.move', 'done'], $run['results'][0]);
        $this->assertSame(['metafieldsSet', 'tagsAdd'], self::mutations($run), 'no fulfillmentOrderMove');
        $this->assertSame([[0, $line, 1]], $run['orders'][$order['order']]['open']);
        $this->assertSame(['abandoned'], $this->barriers($ordreId));
        $this->assertSame('abandoned', $this->writeback($order['order'])['order.move']);
    }

    /** The orders whose move never ran (the write-back stopped earlier) still get their stock pushed. */
    public function testTheSweepAbandonsAnExpiredBarrierWhoseMoveNeverRanWithAnAlarm(): void
    {
        $order = $this->steps(['web_order', [['STOL-X', 1, [0 => 5]]]])['results'][0];
        $ordreId = $this->invoiced($order['order'], [['gid' => $order['lines']['STOL-X'], 'rows' => [['STOL-X', 91, 1]]]]);
        $this->sql("UPDATE shopify_jobs SET state = 'dead'");
        $this->sql("UPDATE shopify_move_barriers SET expires_at = now() - interval '1 day'");
        $this->sql("INSERT INTO shopify_jobs (type, shop_id, dedupe_key, payload, priority) VALUES ('barrier.sweep', $1, 'hml:sweep', '{}'::jsonb, 15)", [$this->shopId()]);

        $run = $this->steps(['pass']);

        $this->assertSame([['barrier.sweep', 'done']], $run['results'][0]);
        $this->assertSame(['abandoned'], $this->barriers($ordreId));
        $this->assertSame([(string)$ordreId], array_column($this->sql("SELECT ref FROM shopify_errors WHERE kind = 'order.move'"), 'ref'));
    }

    /** The move job died: the sweep abandons its barriers and its order.move, so saldi-behandlet is written after all. */
    public function testTheSweepAbandonsTheMoveOfAnOrderWhoseMoveJobDied(): void
    {
        $order = $this->steps(['web_order', [['STOL-X', 1, [0 => 5, 1 => 5]]]])['results'][0];
        $ordreId = $this->invoiced($order['order'], [['gid' => $order['lines']['STOL-X'], 'rows' => [['STOL-X', 92, 1]]]]);
        $this->steps(['unstock', 'STOL-X', 1]);
        $first = $this->steps(['pass']);
        $this->sql("UPDATE shopify_jobs SET state = 'dead' WHERE type = 'order.move'");
        $this->sql("UPDATE shopify_move_barriers SET expires_at = now() - interval '1 day'");
        $this->sql("INSERT INTO shopify_jobs (type, shop_id, dedupe_key, payload, priority) VALUES ('barrier.sweep', $1, 'hml:sweep', '{}'::jsonb, 15)", [$this->shopId()]);
        $this->retryNow();

        $run = $this->steps(['pass']);

        $this->assertContains(['order.processed', 'yielded'], $first['results'][0]);
        $this->assertSame([['barrier.sweep', 'done'], ['order.processed', 'done']], $run['results'][0]);
        $this->assertSame(['abandoned'], $this->barriers($ordreId));
        $this->assertSame('abandoned', $this->writeback($order['order'])['order.move']);
        $this->assertSame(['saldi-behandlet'], $run['orders'][$order['order']]['tags']);
    }

    /** The sweep ran first while the move job was still queued: the job still reads, finds nothing to move, and resolves the alarm. */
    public function testAMoveQueuedWhenTheSweepRanStillFindsNothingToMoveAndResolvesTheAlarm(): void
    {
        $order = $this->steps(['web_order', [['STOL-X', 1, [0 => 5]]]])['results'][0];
        $ordreId = $this->invoiced($order['order'], [['gid' => $order['lines']['STOL-X'], 'rows' => [['STOL-X', 91, 1]]]]);
        $linkId = (int)$this->sql('SELECT id FROM shopify_order_links WHERE order_gid = $1', [$order['order']])[0]['id'];
        $this->sql("DELETE FROM shopify_jobs");
        $this->sql("UPDATE shopify_order_links SET flags = flags || '{\"writeback_v1\": {\"order.tags\": \"done\", \"order.move\": \"pending\"}}'::jsonb");
        $this->sql("INSERT INTO shopify_jobs (type, shop_id, dedupe_key, payload, priority, next_run_at) VALUES ('order.move', $1, $2, $3::jsonb, 15, now() + interval '2 days')",
            [$this->shopId(), "hml:{$order['order']}", json_encode(['link_id' => $linkId, 'ordre_id' => $ordreId, 'order_gid' => $order['order']])]);
        $this->sql("UPDATE shopify_move_barriers SET expires_at = now() - interval '1 day'");
        $this->sql("INSERT INTO shopify_jobs (type, shop_id, dedupe_key, payload, priority) VALUES ('barrier.sweep', $1, 'hml:sweep', '{}'::jsonb, 15)", [$this->shopId()]);

        $swept = $this->steps(['pass']);
        $alarmed = $this->sql("SELECT ref FROM shopify_errors WHERE kind = 'order.move' AND resolved_at IS NULL");
        $this->retryNow();
        $run = $this->steps(['pass']);

        $this->assertSame([['barrier.sweep', 'done']], $swept['results'][0]);
        $this->assertSame([(string)$ordreId], array_column($alarmed, 'ref'), 'the sweep alarms');
        $this->assertSame([['order.move', 'done']], $run['results'][0]);
        $this->assertSame('done', $this->writeback($order['order'])['order.move']);
        $this->assertSame([], $this->sql("SELECT ref FROM shopify_errors WHERE kind = 'order.move' AND resolved_at IS NULL"), 'resolved by the move');
    }

    /** A bug in the move (here an order id that is no Order gid) is a failed attempt, retried and abandoned like any other. */
    public function testAMoveThatThrowsALogicExceptionIsAFailedAttemptNotADeadJob(): void
    {
        $order = $this->steps(['web_order', [['STOL-X', 1, [0 => 5, 1 => 5]]]])['results'][0];
        $this->invoiced($order['order'], [['gid' => $order['lines']['STOL-X'], 'rows' => [['STOL-X', 92, 1]]]]);
        $this->steps(['unstock', 'STOL-X', 1]);
        $this->steps(['pass']);
        $this->sql("UPDATE shopify_order_links SET order_gid = 'gid://shopify/Product/1'");
        $this->retryNow();

        $second = $this->steps(['pass']);

        $this->assertContains(['order.move', 'failed'], $second['results'][0]);
        $this->assertSame('queued', $this->sql("SELECT state FROM shopify_jobs WHERE type = 'order.move'")[0]['state']);
    }

    /** The barrier expired, but Shopify already has every line where Saldi drew it from: done, with no alarm. */
    public function testAnExpiredBarrierWithNothingToMoveIsDoneWithoutAnAlarm(): void
    {
        $order = $this->steps(['web_order', [['STOL-X', 1, [0 => 5]]]])['results'][0];
        $this->invoiced($order['order'], [['gid' => $order['lines']['STOL-X'], 'rows' => [['STOL-X', 91, 1]]]]);
        $this->sql("UPDATE shopify_move_barriers SET expires_at = now() - interval '1 day'");

        $run = $this->steps(['pass']);

        $this->assertContains(['order.move', 'done'], $run['results'][0]);
        $this->assertSame(['metafieldsSet', 'tagsAdd'], self::mutations($run));
        $this->assertSame('done', $this->writeback($order['order'])['order.move']);
        $this->assertSame([], $this->sql("SELECT ref FROM shopify_errors WHERE kind = 'order.move'"));
    }

    /** The barrier expired and the read ran out of time: not abandoned, the next pass reads and is done without an alarm. */
    public function testAnExpiredBarrierWhoseReadRunsOutOfTimeYieldsAndIsDoneOnTheNextPass(): void
    {
        $order = $this->steps(['web_order', [['STOL-X', 1, [0 => 5]]]])['results'][0];
        $ordreId = $this->invoiced($order['order'], [['gid' => $order['lines']['STOL-X'], 'rows' => [['STOL-X', 91, 1]]]]);
        $this->sql("UPDATE shopify_move_barriers SET expires_at = now() - interval '1 day'");

        $late = $this->steps(['pass', 'move_out_of_time']);

        $this->assertContains(['order.move', 'yielded'], $late['results'][0]);
        $this->assertNotSame('abandoned', $this->writeback($order['order'])['order.move'] ?? null);
        $this->assertNotContains('abandoned', $this->barriers($ordreId));
        $this->assertSame([], $this->sql("SELECT ref FROM shopify_errors WHERE kind = 'order.move'"));

        $this->retryNow();
        $run = $this->steps(['pass']);

        $this->assertContains(['order.move', 'done'], $run['results'][0]);
        $this->assertSame('done', $this->writeback($order['order'])['order.move']);
        $this->assertSame([], $this->sql("SELECT ref FROM shopify_errors WHERE kind = 'order.move'"));
    }

    /** The barrier expires while a throttled read runs out of time: the pass yields, and the next is done without an alarm. */
    public function testABarrierThatExpiresDuringAnOutOfTimeReadYieldsAndIsDoneOnTheNextPass(): void
    {
        $order = $this->steps(['web_order', [['STOL-X', 1, [0 => 5]]]])['results'][0];
        $ordreId = $this->invoiced($order['order'], [['gid' => $order['lines']['STOL-X'], 'rows' => [['STOL-X', 91, 1]]]]);

        $late = $this->steps(['pass', 'move_out_of_time', 'expire_during_read']);

        $this->assertContains(['order.move', 'yielded'], $late['results'][0]);
        $this->assertNotSame('abandoned', $this->writeback($order['order'])['order.move'] ?? null);
        $this->assertNotContains('abandoned', $this->barriers($ordreId));
        $this->assertSame([], $this->sql("SELECT ref FROM shopify_errors WHERE kind = 'order.move'"));

        $this->retryNow();
        $run = $this->steps(['pass']);

        $this->assertContains(['order.move', 'done'], $run['results'][0]);
        $this->assertSame('done', $this->writeback($order['order'])['order.move']);
        $this->assertSame([], $this->sql("SELECT ref FROM shopify_errors WHERE kind = 'order.move'"));
    }

    /** A read that never finishes in time (a long Retry-After) waits a bounded number of passes, then the move is abandoned. */
    public function testAnExpiredBarrierWhoseReadKeepsRunningOutOfTimeIsAbandonedInTheEnd(): void
    {
        $order = $this->steps(['web_order', [['STOL-X', 1, [0 => 5]]]])['results'][0];
        $ordreId = $this->invoiced($order['order'], [['gid' => $order['lines']['STOL-X'], 'rows' => [['STOL-X', 91, 1]]]]);
        $this->sql("UPDATE shopify_move_barriers SET expires_at = now() - interval '1 day'");

        for ($pass = 1; $pass <= 3; $pass++) { // SHOPIFY_MOVE_EXPIRED_READ_YIELDS, in the child
            $late = $this->steps(['pass', 'move_out_of_time']);
            $this->assertContains(['order.move', 'yielded'], $late['results'][0], "pass $pass");
            $this->retryNow();
        }
        $last = $this->steps(['pass', 'move_out_of_time']);

        $this->assertContains(['order.move', 'done'], $last['results'][0]);
        $this->assertSame('abandoned', $this->writeback($order['order'])['order.move']);
        $this->assertContains('abandoned', $this->barriers($ordreId));
        $this->assertSame([(string)$ordreId], array_column($this->sql("SELECT ref FROM shopify_errors WHERE kind = 'order.move'"), 'ref'));
        $this->retryNow();
        $this->steps(['pass']);
        $this->assertSame('done', $this->writeback($order['order'])['order.processed'] ?? null, 'saldi-behandlet is not held back');
    }

    /** A cancelled order has no move to wait for: its barriers go, but nobody is alarmed. */
    public function testTheSweepRaisesNoAlarmForACancelledOrder(): void
    {
        $ordreId = $this->invoiced('gid://shopify/Order/9', [['gid' => 'gid://shopify/LineItem/9', 'rows' => [['STOL-X', 91, 1]]]]);
        $this->sql("UPDATE shopify_jobs SET state = 'dead'");
        $this->sql("UPDATE shopify_order_links SET cancelled_at = now()");
        $this->sql("UPDATE shopify_move_barriers SET expires_at = now() - interval '1 day'");
        $this->sql("INSERT INTO shopify_jobs (type, shop_id, dedupe_key, payload, priority) VALUES ('barrier.sweep', $1, 'hml:sweep', '{}'::jsonb, 15)", [$this->shopId()]);

        $this->steps(['pass']);

        $this->assertSame(['abandoned'], $this->barriers($ordreId));
        $this->assertSame([], $this->sql("SELECT ref FROM shopify_errors WHERE kind = 'order.move'"));
    }

    /** K17 and K55: three held orders give exactly the lines drawn from another lager than the order ships from. */
    public function testTheMoveListShowsExactlyTheCrossLocationLinesOfThreeOrders(): void
    {
        $this->invoiced('gid://shopify/Order/1', [['gid' => 'gid://shopify/LineItem/1', 'rows' => [['STOL-X', 91, 2]]]]);
        $plain = $this->invoiced('gid://shopify/Order/2', [['gid' => 'gid://shopify/LineItem/2', 'rows' => [['STOL-X', 91, 2], ['STOL-X', 92, 1]]]]);
        // K55's worked example: a split set whose 2 Y come from lager 92
        $set = $this->invoiced('gid://shopify/Order/3', [['gid' => 'gid://shopify/LineItem/3', 'rows' => [['X', 91, 2], ['Y', 92, 2]], 'set' => ['SAET-XY', 91]]]);
        $this->invoiced('gid://shopify/Order/4', [['gid' => 'gid://shopify/LineItem/4', 'rows' => [['STOL-X', 93, 1]]]], 91, '2026-11-12');
        $this->invoiced('gid://shopify/Order/5', [['gid' => 'gid://shopify/LineItem/5', 'rows' => [['STOL-X', 93, 1]]]], null);
        $this->sql("UPDATE shopify_order_links SET cancelled_at = now() WHERE order_gid = 'gid://shopify/Order/1'");

        $run = $this->steps(['movelist', self::DAY, null], ['movelist', self::DAY, 92]);

        $row = fn(int $ordreId, ?string $saet, string $varenr, float $antal): array => ['ordre_id' => $ordreId, 'saet' => $saet, 'varenr' => $varenr, 'antal' => $antal,
            'fra_lager' => 92, 'fra_navn' => 'Hillerød', 'til_lager' => 91, 'til_navn' => 'Mårum'];
        $keep = fn(array $r): array => array_intersect_key($r, array_flip(['ordre_id', 'saet', 'varenr', 'antal', 'fra_lager', 'fra_navn', 'til_lager', 'til_navn']));
        $this->assertEquals([$row($plain, null, 'STOL-X', 1), $row($set, 'SAET-XY', 'Y', 2)], array_map($keep, $run['results'][0]));
        $this->assertSame([], $run['results'][1], 'no order ships from lager 92');
    }
}
