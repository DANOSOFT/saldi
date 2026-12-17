<?php
// tests/characterization/lager/StockMoveConcurrentWriteTest.test.php
//
// A stock move (Lager » Lagerflyt, lager/lagerflyt.php) read lagerstatus.beholdning for the warehouse it moves from
// and the one it moves to, and then wrote back «the figure it read - antal» and «+ antal». Another stock write to
// the same row between that read and that write (a sale, a receipt, another move) was lost.
//
// Each test makes the other write deterministic with a second database connection: it opens a transaction that
// changes the row and keeps it open, posts the move in a child process (support/run_lagerflyt_page.php), waits until
// pg_stat_activity shows the move waiting on that transaction's lock, and then commits. The stock must end as both
// writes together. All data is made up.
//
// Requires the docker-compose stack (or SALDI_CHAR_PG* pointing at a PostgreSQL) - skips cleanly otherwise.
//
// History:
// 20261217 CL/MMR Created.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class StockMoveConcurrentWriteTest extends CharacterizationTestCase
{
    private const PRIS = 12.5;

    private int $itemId = 0;
    /** @var list<int> the warehouse groups (grupper art 'LG') this test added */
    private array $warehouses = [];

    protected function setUp(): void
    {
        foreach ([1 => 'Hovedlager', 2 => 'Filial'] as $kodenr => $name) {
            if (self::one("SELECT id FROM grupper WHERE art = 'LG' AND kodenr = $1", [$kodenr]) === null) {
                $row = self::one(
                    "INSERT INTO grupper (beskrivelse, art, kodenr, fiscal_year) VALUES ($1, 'LG', $2, $3) RETURNING id",
                    [$name, $kodenr, self::$regnaar]
                );
                $this->warehouses[] = (int)$row['id'];
            }
        }
        $item = self::$fx->item(['varenr' => 'lflc' . bin2hex(random_bytes(4)), 'beholdning' => 6, 'kostpris' => self::PRIS]);
        $this->itemId = $item['id'];
        self::rows(
            "INSERT INTO batch_kob (kobsdate, fakturadate, vare_id, variant_id, linje_id, ordre_id, pris, antal, rest, lager)
             VALUES ('2026-01-05', '2026-01-05', $1, 0, 0, 0, $2, 6, 6, 1)",
            [$this->itemId, self::PRIS]
        );
        self::rows('INSERT INTO lagerstatus (vare_id, lager, variant_id, beholdning) VALUES ($1, 1, 0, 6)', [$this->itemId]);
    }

    protected function tearDown(): void
    {
        self::rows('DELETE FROM batch_salg WHERE vare_id = $1', [$this->itemId]);
        self::rows('DELETE FROM batch_kob WHERE vare_id = $1', [$this->itemId]);
        self::rows('DELETE FROM lagerstatus WHERE vare_id = $1', [$this->itemId]);
        self::rows('DELETE FROM varer WHERE id = $1', [$this->itemId]);
        foreach ($this->warehouses as $id) {
            self::rows('DELETE FROM grupper WHERE id = $1', [$id]);
        }
        $this->warehouses = [];
    }

    /**
     * lagerstatus by warehouse; a warehouse with two rows is listed as an array of both.
     *
     * @return array<int, float|list<float>>
     */
    private function stockByWarehouse(): array
    {
        $stock = [];
        foreach (self::rows('SELECT lager, beholdning FROM lagerstatus WHERE vare_id = $1 AND variant_id = 0 ORDER BY lager, id', [$this->itemId]) as $row) {
            $lager = (int)$row['lager'];
            if (isset($stock[$lager])) {
                $stock[$lager] = array_merge((array)$stock[$lager], [(float)$row['beholdning']]);
            } else {
                $stock[$lager] = (float)$row['beholdning'];
            }
        }
        return $stock;
    }

    /**
     * Move $antal from warehouse 1 to 2 while a second connection holds $otherWrite uncommitted. The move is posted
     * once the other write holds its locks; the other write commits once the move waits on them.
     *
     * @param list<array{0: string, 1: list<int|float|string>}> $otherWrite statements run inside the other transaction
     * @return array{waited: bool, html: string} whether the move waited on the other write, and what the page printed
     */
    private function moveDuring(array $otherWrite, int $antal): array
    {
        $other = CharacterizationEnv::connect(CharacterizationEnv::testDb());
        $watch = CharacterizationEnv::connect(CharacterizationEnv::testDb());
        $errFile = tmpfile();
        try {
            CharacterizationEnv::rows($other, 'BEGIN');
            foreach ($otherWrite as [$sql, $params]) {
                CharacterizationEnv::rows($other, $sql, $params);
            }
            $otherPid = (int)CharacterizationEnv::one($other, 'SELECT pg_backend_pid() AS pid')['pid'];

            $query = sprintf('lager=1&vare_id=%d', $this->itemId);
            $body = http_build_query(['vare_id' => $this->itemId, 'lager' => 1, 'max_antal' => 6, 'antal' => $antal, 'nyt_lager' => 2, 'opdater' => 'Opdater']);
            $child = proc_open(
                [PHP_BINARY, dirname(__DIR__) . '/support/run_lagerflyt_page.php', $query, $body, CharacterizationEnv::sessionId()],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => $errFile],
                $pipes
            );
            $this->assertIsResource($child);
            fclose($pipes[0]);
            // The move is blocked by the other transaction when a backend waits on a lock that $otherPid holds.
            $waited = false;
            for ($i = 0; $i < 100 && !$waited; $i++) {
                usleep(50000);
                $waited = CharacterizationEnv::one($watch, 'SELECT pid FROM pg_stat_activity WHERE datname = current_database()
                    AND wait_event_type = $1 AND $2 = ANY(pg_blocking_pids(pid))', ['Lock', $otherPid]) !== null;
                $status = proc_get_status($child);
                if (!$status['running']) {
                    break;
                }
            }
            CharacterizationEnv::rows($other, 'COMMIT');
            $stdout = (string)stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            proc_close($child);
            rewind($errFile);
            $stderr = (string)stream_get_contents($errFile);
            $lines = array_values(array_filter(explode("\n", trim($stdout))));
            $json = $lines !== [] ? json_decode(end($lines), true) : null;
            $this->assertIsArray($json, "stdout: $stdout\nstderr: $stderr");
            return ['waited' => $waited, 'html' => (string)$json['html']];
        } finally {
            fclose($errFile);
            pg_close($other);
            pg_close($watch);
        }
    }

    public function test_a_stock_change_on_the_warehouse_moved_from_is_kept(): void
    {
        // A receipt of 4 into warehouse 1, not committed yet when the move of 1 reads the row.
        $move = $this->moveDuring([
            ['UPDATE lagerstatus SET beholdning = beholdning + 4 WHERE vare_id = $1 AND lager = 1 AND variant_id = 0', [$this->itemId]],
        ], 1);

        $this->assertTrue($move['waited'], 'the move waits for the other stock change');
        $this->assertStringContainsString("alert('1 flyttet fra lager 1 til lager 2')", $move['html']);
        $this->assertSame([1 => 9.0, 2 => 1.0], $this->stockByWarehouse(), '6 + 4 received - 1 moved; the receipt is not lost');
    }

    public function test_a_stock_change_on_the_warehouse_moved_to_is_kept(): void
    {
        self::rows('INSERT INTO lagerstatus (vare_id, lager, variant_id, beholdning) VALUES ($1, 2, 0, 2)', [$this->itemId]);
        // A receipt of 4 into warehouse 2, not committed yet when the move of 1 reads the row.
        $move = $this->moveDuring([
            ['UPDATE lagerstatus SET beholdning = beholdning + 4 WHERE vare_id = $1 AND lager = 2 AND variant_id = 0', [$this->itemId]],
        ], 1);

        $this->assertTrue($move['waited'], 'the move waits for the other stock change');
        $this->assertSame([1 => 5.0, 2 => 7.0], $this->stockByWarehouse(), '2 + 4 received + 1 moved; the receipt is not lost');
    }

    public function test_a_receipt_that_makes_the_row_of_the_warehouse_moved_to_is_added_to(): void
    {
        // Warehouse 2 has no row yet. A receipt (lager/modtagelse.php, lagerreguler()) locks the item, then makes the
        // row; the move must not make a second row next to it.
        $move = $this->moveDuring([
            ['SELECT id FROM varer WHERE id = $1 FOR UPDATE', [$this->itemId]],
            ['INSERT INTO lagerstatus (vare_id, lager, variant_id, beholdning) VALUES ($1, 2, 0, 4)', [$this->itemId]],
        ], 1);

        $this->assertTrue($move['waited'], 'the move waits for the receipt, which holds the item');
        $this->assertSame([1 => 5.0, 2 => 5.0], $this->stockByWarehouse(), 'one row for warehouse 2: 4 received + 1 moved');
    }

    public function test_a_sale_from_the_batch_moved_from_is_kept(): void
    {
        // A sale of 2 taken off the batch in warehouse 1, not committed yet when the move of 1 reads the batch.
        $move = $this->moveDuring([
            ['UPDATE batch_kob SET rest = rest - 2 WHERE vare_id = $1 AND lager = 1', [$this->itemId]],
        ], 1);

        $this->assertTrue($move['waited'], 'the move waits for the sale');
        $this->assertSame('3.000', self::one('SELECT sum(rest) AS r FROM batch_kob WHERE vare_id = $1 AND lager = 1', [$this->itemId])['r'],
            '6 - 2 sold - 1 moved; the sale is not lost');
    }

    public function test_a_move_without_other_writes_moves_the_stock(): void
    {
        $move = $this->moveDuring([], 2);

        $this->assertFalse($move['waited']);
        $this->assertStringContainsString("alert('2 flyttet fra lager 1 til lager 2')", $move['html']);
        $this->assertSame([1 => 4.0, 2 => 2.0], $this->stockByWarehouse());
        $this->assertSame('4.000', self::one('SELECT sum(rest) AS r FROM batch_kob WHERE vare_id = $1 AND lager = 1', [$this->itemId])['r']);
        $this->assertSame('2.000', self::one('SELECT sum(rest) AS r FROM batch_kob WHERE vare_id = $1 AND lager = 2', [$this->itemId])['r']);
    }
}
