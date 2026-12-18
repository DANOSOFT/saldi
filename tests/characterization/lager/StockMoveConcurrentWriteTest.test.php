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
// 20261217 CL/MMR Codex round 1: a warehouse with two rows, consecutive moves with the form's own values; a source sold out or removed while the move waits.
// 20261217 CL/MMR Codex round 2: Antal with a decimal comma or point, over the stock and not a figure.
// 20261217 CL/MMR Codex round 3: Antal with more than 3 decimals is refused; moves keep the warehouses' and batches' total at the item's stock.
// 20261217 CL/MMR Review #1415/#1416: batches that add up to the move at 3 decimals (0,7 + 0,6 for 1,3) are moved; Antal 0,5 is moved, 0 gets a message.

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
     * Open the move page for warehouse 1 and return the Beh. figure the form posts as max_antal.
     *
     * @return string
     */
    private function formMax(): string
    {
        $html = $this->runChildJson('run_lagerflyt_page.php', [sprintf('lager=1&vare_id=%d', $this->itemId), '', CharacterizationEnv::sessionId()])['html'];
        $this->assertSame(1, preg_match("/<input type=hidden name='max_antal' value='([^']*)'>/", $html, $m), 'the form carries max_antal');
        return $m[1];
    }

    /**
     * Post a move from warehouse 1 to 2 with the given max_antal, as the form does; returns the page's HTML.
     *
     * @return string
     */
    private function post(string $maxAntal, int|string $antal): string
    {
        $body = http_build_query(['vare_id' => $this->itemId, 'lager' => 1, 'max_antal' => $maxAntal, 'antal' => $antal, 'nyt_lager' => 2, 'opdater' => 'Opdater']);
        return $this->runChildJson('run_lagerflyt_page.php', [sprintf('lager=1&vare_id=%d', $this->itemId), $body, CharacterizationEnv::sessionId()])['html'];
    }

    /** @return string sum of batch rest in $lager */
    private function batchRest(int $lager): string
    {
        return (string)self::one('SELECT coalesce(sum(rest), 0) AS r FROM batch_kob WHERE vare_id = $1 AND lager = $2', [$this->itemId, $lager])['r'];
    }

    /** Every warehouse row and every batch rest of the item adds up to the item card's 6, which a move does not change. */
    private function assertTotalKept(string $when, string $total = '6.000'): void
    {
        $this->assertSame($total, self::one('SELECT sum(beholdning) AS b FROM lagerstatus WHERE vare_id = $1', [$this->itemId])['b'], "stock rows $when");
        $this->assertSame($total, self::one('SELECT sum(rest) AS r FROM batch_kob WHERE vare_id = $1', [$this->itemId])['r'], "batch rest $when");
        $this->assertSame($total, self::one('SELECT beholdning FROM varer WHERE id = $1', [$this->itemId])['beholdning'], "the item card $when");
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

    public function test_a_warehouse_with_two_rows_moves_from_the_row_the_form_shows(): void
    {
        // Warehouse 1 has two rows (2 and 4, oldest first) and one batch of 6. The form shows and the move takes the oldest row.
        self::rows('UPDATE lagerstatus SET beholdning = 2 WHERE vare_id = $1 AND lager = 1', [$this->itemId]);
        self::rows('INSERT INTO lagerstatus (vare_id, lager, variant_id, beholdning) VALUES ($1, 1, 0, 4)', [$this->itemId]);

        $this->assertSame('2.000', $this->formMax());
        $this->assertStringContainsString("alert('1 flyttet fra lager 1 til lager 2')", $this->post('2.000', 1));
        $this->assertSame([1 => [1.0, 4.0], 2 => 1.0], $this->stockByWarehouse());
        $this->assertSame('1.000', $this->formMax(), 'the form shows the row the move took the stock from');

        // A form drawn before the first move still says 4 (or was changed by hand): the row holds 1, so 3 is refused.
        $this->assertStringContainsString("alert('Du kan maks flytte 1,00')", $this->post('4.000', 3));
        $this->assertSame([1 => [1.0, 4.0], 2 => 1.0], $this->stockByWarehouse(), 'nothing is moved');
        $this->assertSame('5.000', $this->batchRest(1));
        $this->assertSame('1.000', $this->batchRest(2));
    }

    /**
     * @return array<string, array{0: list<array{0: string, 1: list<int>}>}>
     */
    public static function sourceGoneWhileWaiting(): array
    {
        return [
            'sold out' => [[['UPDATE lagerstatus SET beholdning = 0 WHERE vare_id = $1 AND lager = 1', []], ['UPDATE batch_kob SET rest = 0 WHERE vare_id = $1 AND lager = 1', []]]],
            'row removed' => [[['DELETE FROM lagerstatus WHERE vare_id = $1 AND lager = 1', []]]],
        ];
    }

    /**
     * @param list<array{0: string, 1: list<int>}> $otherWrite
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('sourceGoneWhileWaiting')]
    public function test_a_move_of_stock_that_is_gone_when_it_gets_the_row_writes_nothing(array $otherWrite): void
    {
        $otherWrite = array_map(fn (array $w): array => [$w[0], [$this->itemId]], $otherWrite);
        $move = $this->moveDuring($otherWrite, 1);

        $this->assertTrue($move['waited'], 'the move waits for the other change');
        $this->assertStringContainsString("alert('Du kan maks flytte 0,00')", $move['html']);
        $this->assertArrayNotHasKey(2, $this->stockByWarehouse(), 'no stock arrives in warehouse 2');
        $this->assertSame('0', $this->batchRest(2));
        $this->assertSame([], self::rows('SELECT id FROM batch_salg WHERE vare_id = $1', [$this->itemId]), 'no batch is taken off');
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}> Antal typed, the alert, what warehouse 1 holds after
     */
    public static function quantities(): array
    {
        return [
            'decimal comma' => ['1,5', "alert('1,5 flyttet fra lager 1 til lager 2')", '4.500'],
            'decimal point' => ['1.5', "alert('1.5 flyttet fra lager 1 til lager 2')", '4.500'],
            'over the stock' => ['6,5', "alert('Du kan maks flytte 6,00')", '6.000'],
            'not a figure' => ['abc', "alert('Antal skal være et tal med højst 3 decimaler, fx 2 eller 1,5')", '6.000'],
            'two separators' => ['1.000,5', "alert('Antal skal være et tal med højst 3 decimaler, fx 2 eller 1,5')", '6.000'],
            'figure then text' => ['2 stk', "alert('Antal skal være et tal med højst 3 decimaler, fx 2 eller 1,5')", '6.000'],
            'four decimals, comma' => ['1,2345', "alert('Antal skal være et tal med højst 3 decimaler, fx 2 eller 1,5')", '6.000'],
            'four decimals, point' => ['1.2345', "alert('Antal skal være et tal med højst 3 decimaler, fx 2 eller 1,5')", '6.000'],
            'four decimals, last one 5' => ['1,0005', "alert('Antal skal være et tal med højst 3 decimaler, fx 2 eller 1,5')", '6.000'],
            'under 1' => ['0,5', "alert('0,5 flyttet fra lager 1 til lager 2')", '5.500'],
            'nothing to move' => ['0', "alert('Skriv det antal, der skal flyttes, fx 2 eller 0,5')", '6.000'],
            'three decimals, comma' => ['1,125', "alert('1,125 flyttet fra lager 1 til lager 2')", '4.875'],
            'three decimals, point' => ['1.999', "alert('1.999 flyttet fra lager 1 til lager 2')", '4.001'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('quantities')]
    public function test_antal_is_moved_as_typed_or_refused(string $antal, string $alert, string $left): void
    {
        $html = $this->post($this->formMax(), $antal);

        $this->assertStringContainsString($alert, $html);
        $this->assertSame($left, $this->batchRest(1));
        $this->assertSame((string)self::one('SELECT beholdning FROM lagerstatus WHERE vare_id = $1 AND lager = 1', [$this->itemId])['beholdning'], $left);
        $moved = number_format(6 - (float)$left, 3, '.', '');
        $this->assertSame($moved === '0.000' ? '0' : $moved, $this->batchRest(2));
        $sold = self::one('SELECT coalesce(sum(antal), 0) AS a FROM batch_salg WHERE vare_id = $1', [$this->itemId])['a'];
        $this->assertSame($moved === '0.000' ? 0.0 : (float)$moved, (float)$sold, 'the batches give up what is moved, nothing when refused');
        if ($moved === '0.000') {
            $this->assertArrayNotHasKey(2, $this->stockByWarehouse());
        } else {
            $this->assertSame([1 => (float)$left, 2 => (float)$moved], $this->stockByWarehouse());
        }
        $this->assertTotalKept("after Antal $antal");
    }

    public function test_moves_with_three_decimals_keep_the_total(): void
    {
        // Three moves with three decimals, comma and point; the second and third go onto the row the first made.
        foreach (['1,125', '1.999', '1,125'] as $n => $antal) {
            $this->assertStringContainsString("alert('$antal flyttet fra lager 1 til lager 2')", $this->post($this->formMax(), $antal));
            $this->assertTotalKept('after move ' . ($n + 1));
        }
        $this->assertSame([1 => 1.751, 2 => 4.249], $this->stockByWarehouse());
        $this->assertSame('1.751', $this->formMax(), 'the form offers what is left');

        // Four decimals onto the existing row is refused too, and nothing changes.
        $this->assertStringContainsString("alert('Antal skal være et tal med højst 3 decimaler, fx 2 eller 1,5')", $this->post('1.751', '1,0005'));
        $this->assertSame([1 => 1.751, 2 => 4.249], $this->stockByWarehouse());
        $this->assertTotalKept('after the refused move');
    }

    /**
     * @return array<string, array{0: list<string>, 1: string, 2: string}> batch rests in warehouse 1, Antal typed, their sum
     */
    public static function splitBatches(): array
    {
        return [
            '0,7 and 0,6 for 1,3' => [['0.7', '0.6'], '1,3', '1.300'],
            '0,001 and 1,001 for 1,002' => [['0.001', '1.001'], '1,002', '1.002'],
            '0,7 and 0,6 for 1.3' => [['0.7', '0.6'], '1.3', '1.300'],
        ];
    }

    /**
     * Batches whose rests add up to the move only at 3 decimals (0.7 + 0.6 - 1.3 is 2.2e-16 as floats): the move is committed.
     *
     * @param list<string> $rests
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('splitBatches')]
    public function test_batches_that_add_up_to_the_move_are_moved(array $rests, string $antal, string $total): void
    {
        self::rows('DELETE FROM batch_kob WHERE vare_id = $1', [$this->itemId]);
        foreach ($rests as $rest) {
            self::rows(
                "INSERT INTO batch_kob (kobsdate, fakturadate, vare_id, variant_id, linje_id, ordre_id, pris, antal, rest, lager)
                 VALUES ('2026-01-05', '2026-01-05', $1, 0, 0, 0, $2, $3, $3, 1)",
                [$this->itemId, self::PRIS, $rest]
            );
        }
        self::rows('UPDATE lagerstatus SET beholdning = $2 WHERE vare_id = $1 AND lager = 1', [$this->itemId, $total]);
        self::rows('UPDATE varer SET beholdning = $2 WHERE id = $1', [$this->itemId, $total]);

        $this->assertStringContainsString("alert('$antal flyttet fra lager 1 til lager 2')", $this->post($this->formMax(), $antal));
        $this->assertSame([1 => 0.0, 2 => (float)$total], $this->stockByWarehouse());
        $this->assertSame('0.000', $this->batchRest(1));
        $this->assertSame($total, $this->batchRest(2));
        $this->assertSame($total, self::one('SELECT sum(antal) AS a FROM batch_salg WHERE vare_id = $1', [$this->itemId])['a']);
        $this->assertTotalKept("after moving $antal", $total);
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
