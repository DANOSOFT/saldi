<?php
// tests/characterization/debitor/PosDifferenceAccountTest.test.php
//
// SST-1090: the till's difference account (POS setup, grupper art POS kodenr 2, box9, one account per till) for an
// øre difference on a POS sale. Runs the real bogfor_nu() (includes/ordrefunc.php -> includes/salesInvoicePosting.php)
// and posbogfor() (debitor/pos_ordre.php) against a fresh test tenant, in a child process (support/run_pos_day_close.php).
// The sales are written as settlePOS.php leaves them for posting: status 3, the payment rows in pos_betalinger.
//
// A sale whose total is 100.00 + 25.00 VAT, paid 125.00 in cash, with a line of 99.99 posts 125.00 on the till, 99.99 on sales
// and 25.00 VAT: the 0.01 left goes to the till's difference account (a line of 100.01 leaves -0.01).
// - A valid account takes the difference as before, in both directions.
// - A value that is not a posting account (D or S) in the year's chart (not digits, digits not in the chart, a heading or a
//   sum account) refuses the sale before anything is written, also when bogfor_nu() is called without a transaction around
//   it, and without a database error.
// - An empty value is only needed for a sale with an øre difference: such a sale is refused before it is marked posted,
//   and a sale without a difference is posted as before.
// - The day close refuses the count for a till whose value is not an account, and rolls back when bogfor_nu() refuses a
//   sale, so nothing is saved, not the POS event either.
// - The day close of a till without a difference account refuses a count with a cash difference before anything is posted
//   (SST-1172: the difference was left out without a word); a count without a difference closes as before.
// - The closing øre correction (# 201701004) of a POS sale is posted only on a D or S account in the year's chart.
// - bogfor_nu() called without a transaction of the caller's own posts in one of its own: a refusal at any point leaves the
//   sale, its payment rows (also those it writes for a sale without them), the postings and the balances as they were. A
//   failed write is reported instead of OK, and an exception rolls back and leaves the connection usable.
// - A batch (comma list) is from one till, and that till's difference account is checked before anything is written.
//
// History:
// 20261216 CL/MMR Created (SST-1090).
// 20261216 CL/MMR A sale without payment rows, and a refusal after the sale's rows were written leaves nothing (Codex round 1).
// 20261216 CL/MMR Batches from one and from several tills, a failed write and an exception in a direct call (Codex round 2).
// 20261216 CL/MMR A COMMIT the database refuses (Codex round 3).
// 20261217 CL/MMR A heading (H) or sum account (Z) as the difference or øre account is refused (review on PR #1404).
// 20261219 CL/MMR SST-1172 The day close of a till without a difference account: a cash difference refuses the count, none posts as before.

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../support/CharacterizationEnv.php';
require_once __DIR__ . '/../support/AppTimezone.php';

final class PosDifferenceAccountTest extends TestCase
{
    use AppTimezone;

    private const RUNNER = __DIR__ . '/../support/run_pos_day_close.php';
    private const TILL = 59101;
    private const DANKORT = 59103;
    private const DIFFERENCE = 59104;
    private const SALES = 59110;
    private const ORE = 59120;
    private const HEADING = 59100;
    private const SUM = 59190;
    /**
     * Till 1: valid difference account. Till 2: not digits. Till 3: digits, not in the chart. Till 4: none.
     * Till 5: a heading (kontotype H). Till 6: a sum account (kontotype Z).
     */
    private const BOX9 = [self::DIFFERENCE, '2720x', '59199', '', self::HEADING, self::SUM];

    /** @var resource|\PgSql\Connection */
    private static $tenant;
    private static int $year;
    private static int $vatAccount;

    public static function setUpBeforeClass(): void
    {
        $reason = CharacterizationEnv::unavailableReason();
        if ($reason !== null) {
            self::markTestSkipped($reason);
        }
        self::useAppTimezone();
        CharacterizationEnv::bootstrapTenant(static::class);
        $t = self::$tenant = CharacterizationEnv::connect(CharacterizationEnv::testDb());

        $today = date('Ym');
        foreach (CharacterizationEnv::rows($t, "SELECT kodenr, box1, box2, box3, box4 FROM grupper WHERE art = 'RA'") as $ra) {
            if (sprintf('%04d%02d', $ra['box2'], $ra['box1']) <= $today && sprintf('%04d%02d', $ra['box4'], $ra['box3']) >= $today) {
                self::$year = (int)$ra['kodenr'];
            }
        }
        $y = self::$year;
        $sm = CharacterizationEnv::one($t, "SELECT kodenr, box1 FROM grupper WHERE art = 'SM' AND fiscal_year = $y AND box2 = '25' ORDER BY kodenr LIMIT 1");
        self::$vatAccount = (int)$sm['box1'];
        self::assertGreaterThan(0, self::$vatAccount, 'the installed 25 % VAT code has an account');

        $tills = count(self::BOX9);
        $list = static fn($v): string => implode(chr(9), array_fill(0, $tills, (string)$v));
        CharacterizationEnv::rows($t, "DELETE FROM grupper WHERE art = 'POS' AND fiscal_year = $y");
        // POS 1: tills, till account, department, one named card (Dankort), VAT code, box9 '' = posted at the day close.
        CharacterizationEnv::rows($t, "INSERT INTO grupper (beskrivelse, kode, kodenr, art, box1, box2, box3, box4, box5, box6, box7, box9, fiscal_year)
            VALUES ('Kasseopsætning', '', 1, 'POS', '$tills', $1, $2, '1', 'Dankort', '" . self::DANKORT . "', $3, '', $y)",
            [$list(self::TILL), $list(0), $list($sm['kodenr'])]);
        // POS 2: the difference account per till under test, no safe.
        CharacterizationEnv::rows($t, "INSERT INTO grupper (beskrivelse, kode, kodenr, art, box1, box6, box8, box9, box12, fiscal_year)
            VALUES ('Kasseopsætning 2', '', 2, 'POS', '', '', '', $1, '', $y)", [implode(chr(9), self::BOX9)]);
        CharacterizationEnv::rows($t, "INSERT INTO kontoplan (kontonr, beskrivelse, kontotype, moms, regnskabsaar, primo, saldo) VALUES
            (" . self::TILL . ", 'Kasse', 'S', '', $y, 0, 0), (" . self::DANKORT . ", 'Dankort', 'S', '', $y, 0, 0), (" . self::DIFFERENCE . ", 'Kassedifference', 'S', '', $y, 0, 0),
            (" . self::SALES . ", 'Salg', 'D', 'S{$sm['kodenr']}', $y, 0, 0), (" . self::ORE . ", 'Øredifferencer', 'D', '', $y, 0, 0)");
        CharacterizationEnv::rows($t, "INSERT INTO kontoplan (kontonr, beskrivelse, kontotype, moms, fra_kto, til_kto, regnskabsaar, primo, saldo) VALUES
            (" . self::HEADING . ", 'Kasser', 'H', '', 0, 0, $y, 0, 0),
            (" . self::SUM . ", 'Kasser i alt', 'Z', '', " . self::TILL . ", " . self::DIFFERENCE . ", $y, 0, 0)");
        CharacterizationEnv::rows($t, "UPDATE kontoplan SET saldo = 0 WHERE regnskabsaar = $y AND saldo IS NULL");
        CharacterizationEnv::rows($t, "DELETE FROM grupper WHERE art = 'OreDif'");
        CharacterizationEnv::rows($t, "INSERT INTO grupper (beskrivelse, kode, kodenr, art, box1, box2) VALUES ('Oredifferencer', '', 1, 'OreDif', '0.05', $1)",
            [(string)self::ORE]);
    }

    public static function tearDownAfterClass(): void
    {
        self::restoreTimezone();
        if (isset(self::$tenant) && self::$tenant) {
            pg_close(self::$tenant);
            self::$tenant = null;
            $temp = CharacterizationEnv::repoRoot() . '/temp/' . CharacterizationEnv::testDb();
            if (is_dir($temp)) {
                foreach (glob($temp . '/{,.}[!.]*', GLOB_BRACE) ?: [] as $file) {
                    unlink($file);
                }
                rmdir($temp);
            }
            CharacterizationEnv::teardownTenant();
        }
    }

    protected function setUp(): void
    {
        // Each case starts from a till without unposted sales or postings.
        CharacterizationEnv::rows(self::$tenant, "DELETE FROM pos_betalinger WHERE ordre_id IN (SELECT id FROM ordrer WHERE art = 'PO')");
        CharacterizationEnv::rows(self::$tenant, "DELETE FROM ordrelinjer WHERE ordre_id IN (SELECT id FROM ordrer WHERE art = 'PO')");
        CharacterizationEnv::rows(self::$tenant, "DELETE FROM ordrer WHERE art = 'PO'");
        CharacterizationEnv::rows(self::$tenant, 'DELETE FROM transaktioner');
        CharacterizationEnv::rows(self::$tenant, 'DELETE FROM pos_events');
        CharacterizationEnv::rows(self::$tenant, 'UPDATE kontoplan SET saldo = 0 WHERE regnskabsaar = ' . self::$year);
        CharacterizationEnv::rows(self::$tenant, "UPDATE grupper SET box2 = $1 WHERE art = 'OreDif'", [(string)self::ORE]);
    }

    /**
     * A cash sale at status 3 on the till, as settlePOS.php leaves it for posting: total 100.00 + 25.00 VAT, paid 125.00, one line.
     * The till gets the total, sales the line, so a line other than 100.00 leaves an øre difference.
     */
    private function sale(int $till, float $line): int
    {
        $t = self::$tenant;
        $date = date('Y-m-d');
        [$exVat, $vat, $paid] = [100.00, 25.00, 125.00];
        $id = CharacterizationEnv::nextId($t, 'ordrer');
        CharacterizationEnv::rows($t, "INSERT INTO ordrer (id, ordrenr, art, status, konto_id, kontonr, firmanavn, betalingsbet, betalingsdage,
                ordredate, levdate, fakturadate, fakturanr, sum, moms, momssats, felt_1, felt_2, felt_3, felt_4, felt_5, valuta, valutakurs, ref)
            VALUES ($1, $1, 'PO', 3, 0, '', '', 'Kontant', 0, $2, $2, $2, $7, $3, $4, 25, 'Kontant', $5, '', '0', $6, 'DKK', 100, 'chartest')",
            [$id, $date, $exVat, $vat, (string)$paid, (string)$till, (string)$id]);
        CharacterizationEnv::rows($t, "INSERT INTO ordrelinjer (ordre_id, posnr, vare_id, varenr, beskrivelse, antal, pris, rabat, momssats, bogf_konto, vat_account)
            VALUES ($1, 1, 0, 'T1', 'Testvare', 1, $2, 0, 25, " . self::SALES . ", " . self::$vatAccount . ")", [$id, $line]);
        CharacterizationEnv::rows($t, "INSERT INTO pos_betalinger (ordre_id, betalingstype, amount, valuta, valutakurs) VALUES ($1, 'Kontant', $2, 'DKK', 100)",
            [$id, $paid]);
        return $id;
    }

    /** @return array<string, mixed> */
    private function runner(string ...$args): array
    {
        $res = CharacterizationEnv::runChild(self::RUNNER, array_merge([CharacterizationEnv::testDb()], $args));
        $lines = array_values(array_filter(explode("\n", trim($res['stdout']))));
        $json = $lines !== [] ? json_decode(end($lines), true) : null;
        self::assertIsArray($json, "runner must emit JSON (stdout: {$res['stdout']} stderr: {$res['stderr']})");
        return $json;
    }

    private function regnstart(): string
    {
        $ra = CharacterizationEnv::one(self::$tenant, "SELECT box1, box2 FROM grupper WHERE art = 'RA' AND kodenr = '" . self::$year . "'");
        return $ra['box2'] . '-' . $ra['box1'] . '-01';
    }

    /**
     * Debit minus credit per account, for everything posted on the till.
     *
     * @return array<int, float>
     */
    private function postings(int $till): array
    {
        $net = [];
        foreach (CharacterizationEnv::rows(self::$tenant, "SELECT kontonr, sum(debet) - sum(kredit) AS net FROM transaktioner
            WHERE kasse_nr = $1 GROUP BY kontonr ORDER BY kontonr", [$till]) as $row) {
            $net[(int)$row['kontonr']] = round((float)$row['net'], 2);
        }
        return $net;
    }

    /** @return array<int, float> kontoplan.saldo of every account in the year that is not 0 */
    private function balances(): array
    {
        $saldo = [];
        foreach (CharacterizationEnv::rows(self::$tenant, 'SELECT kontonr, saldo FROM kontoplan WHERE regnskabsaar = $1 AND saldo <> 0 ORDER BY kontonr',
            [self::$year]) as $row) {
            $saldo[(int)$row['kontonr']] = round((float)$row['saldo'], 2);
        }
        return $saldo;
    }

    private function orderStatus(int $orderId): int
    {
        return (int)CharacterizationEnv::one(self::$tenant, 'SELECT status FROM ordrer WHERE id = $1', [$orderId])['status'];
    }

    private function rowCount(string $sql, array $params = []): int
    {
        return (int)CharacterizationEnv::one(self::$tenant, $sql, $params)['n'];
    }

    /**
     * Nothing of the sale is written: status 3, its payment rows as they were, no postings (but $rows already there), no balances.
     */
    private function assertNothingWritten(int $orderId, int $till, array $out, int $payments = 1, int $rows = 0): void
    {
        self::assertSame(3, $this->orderStatus($orderId), 'the sale is not marked as posted');
        self::assertSame($rows, $this->rowCount('SELECT count(*) AS n FROM transaktioner'), 'no postings but those already there');
        if ($rows === 0) {
            self::assertSame([], $this->postings($till), 'no postings on the till');
        }
        self::assertSame([], $this->balances(), 'no account balance moved');
        self::assertSame(1, $this->rowCount('SELECT count(*) AS n FROM ordrelinjer WHERE ordre_id = $1', [$orderId]), 'the sale\'s line is kept');
        self::assertSame($payments, $this->rowCount('SELECT count(*) AS n FROM pos_betalinger WHERE ordre_id = $1', [$orderId]), 'the payment rows are as they were');
        self::assertSame(0, $this->rowCount('SELECT count(*) AS n FROM openpost'), 'no open post');
        self::assertArrayNotHasKey('plainAlerts', $out, 'no database error box');
    }

    private static function invalidText(string $account, int $till): string
    {
        return "Salget er ikke bogført: differencekontoen $account for kasse $till er ikke en drifts- eller statuskonto i kontoplanen for regnskabsåret. "
            . 'Ret kassens differencekonto under Kasser & konti.';
    }

    // ------------------------------------------------------------------ bogfor_nu() directly

    /** @return array<string, array{0: float, 1: float}> the sale's line, the difference account's debit minus credit */
    public static function differences(): array
    {
        return ['0.01 debit' => [99.99, -0.01], '0.01 credit' => [100.01, 0.01]];
    }

    #[DataProvider('differences')]
    public function testAValidDifferenceAccountTakesTheOreDifferenceAsBefore(float $line, float $difference): void
    {
        $id = $this->sale(1, $line);
        $out = $this->runner('direct', (string)$id, 'Dagsafslutning');
        self::assertSame('OK', $out['svar']);
        self::assertSame(4, $this->orderStatus($id));
        $postings = $this->postings(1);
        self::assertSame($difference, $postings[self::DIFFERENCE] ?? null, 'the øre difference is on the till\'s difference account');
        self::assertSame(0.0, round(array_sum($postings), 2), 'the sale balances');
        self::assertSame($difference, $this->balances()[self::DIFFERENCE] ?? null);
    }

    /** @return array<string, array{0: int, 1: string, 2: float}> till, its box9 value, the sale's line */
    public static function invalidAccounts(): array
    {
        return [
            'not digits, 0.01 debit' => [2, '2720x', 99.99],
            'not digits, 0.01 credit' => [2, '2720x', 100.01],
            'not in the chart, 0.01 debit' => [3, '59199', 99.99],
            'not in the chart, 0.01 credit' => [3, '59199', 100.01],
            'not digits, no difference' => [2, '2720x', 100.00],
            'a heading, 0.01 debit' => [5, (string)self::HEADING, 99.99],
            'a heading, no difference' => [5, (string)self::HEADING, 100.00],
            'a sum account, 0.01 credit' => [6, (string)self::SUM, 100.01],
            'a sum account, no difference' => [6, (string)self::SUM, 100.00],
        ];
    }

    #[DataProvider('invalidAccounts')]
    public function testADifferenceAccountThatIsNotAnAccountRefusesTheSaleBeforeAnythingIsWritten(int $till, string $account, float $line): void
    {
        $id = $this->sale($till, $line);
        $out = $this->runner('direct', (string)$id, 'Dagsafslutning');
        self::assertSame(self::invalidText($account, $till), $out['svar']);
        $this->assertNothingWritten($id, $till, $out);
    }

    /** A sale that settlePOS.php left without payment rows: bogfor_nu() writes them from felt_1/felt_2 (#20171004). */
    public function testADifferenceAccountThatIsNotAnAccountRefusesASaleWithoutPaymentRowsWithoutWritingThem(): void
    {
        $id = $this->sale(2, 99.99);
        CharacterizationEnv::rows(self::$tenant, 'DELETE FROM pos_betalinger WHERE ordre_id = $1', [$id]);
        $out = $this->runner('direct', (string)$id, 'Dagsafslutning');
        self::assertSame(self::invalidText('2720x', 2), $out['svar']);
        $this->assertNothingWritten($id, 2, $out, 0);
    }

    public function testAValidDifferenceAccountPostsASaleWithoutPaymentRowsAsBefore(): void
    {
        $id = $this->sale(1, 99.99);
        CharacterizationEnv::rows(self::$tenant, 'DELETE FROM pos_betalinger WHERE ordre_id = $1', [$id]);
        $out = $this->runner('direct', (string)$id, 'Dagsafslutning');
        self::assertSame('OK', $out['svar']);
        self::assertSame(4, $this->orderStatus($id));
        self::assertSame(1, $this->rowCount('SELECT count(*) AS n FROM pos_betalinger WHERE ordre_id = $1', [$id]), 'the payment row is written');
        self::assertSame(-0.01, $this->postings(1)[self::DIFFERENCE] ?? null);
    }

    public function testWithoutADifferenceAccountASaleWithAnOreDifferenceIsRefusedAndNothingIsWritten(): void
    {
        $id = $this->sale(4, 99.99);
        $out = $this->runner('direct', (string)$id, 'Dagsafslutning');
        self::assertSame('Salget er ikke bogført: kasse 4 har ingen differencekonto til øredifferencen. Angiv kassens differencekonto under Kasser & konti.',
            $out['svar']);
        $this->assertNothingWritten($id, 4, $out);

        // bogfor() posts a sale inside its transaction and rolls it back on the answer: nothing is saved.
        $out = $this->runner('post', (string)$id);
        self::assertStringStartsWith('Salget er ikke bogført: kasse 4 har ingen differencekonto', $out['svar']);
        $this->assertNothingWritten($id, 4, $out);
    }

    public function testWithoutADifferenceAccountASaleWithoutADifferenceIsPostedAsBefore(): void
    {
        $id = $this->sale(4, 100.00);
        $out = $this->runner('direct', (string)$id, 'Dagsafslutning');
        self::assertSame('OK', $out['svar']);
        self::assertSame(4, $this->orderStatus($id));
        $expected = [self::TILL => 125.0, self::SALES => -100.0, self::$vatAccount => -25.0];
        ksort($expected);
        self::assertSame($expected, $this->postings(4));
    }

    // ------------------------------------------------------------------ batches (a comma list, as posbogfor() passes it)

    /** @return array<string, array{0: int, 1: int}> the tills of the first and the second sale */
    public static function mixedTills(): array
    {
        return ['invalid till first' => [2, 1], 'invalid till last' => [1, 2]];
    }

    #[DataProvider('mixedTills')]
    public function testABatchWithSalesFromSeveralTillsIsRefusedBeforeAnythingIsWritten(int $first, int $second): void
    {
        $a = $this->sale($first, 99.99);
        $b = $this->sale($second, 99.99);
        $out = $this->runner('direct', "$a,$b", 'Dagsafslutning');
        self::assertSame('Salgene er ikke bogført: de er fra flere kasser (1, 2), og en bogføring kan kun tage salg fra én kasse.', $out['svar']);
        $this->assertNothingWritten($a, $first, $out);
        $this->assertNothingWritten($b, $second, $out);
    }

    public function testABatchFromATillWithAnInvalidDifferenceAccountIsRefused(): void
    {
        $a = $this->sale(2, 99.99);
        $b = $this->sale(2, 100.00);
        $out = $this->runner('direct', "$a,$b", 'Dagsafslutning');
        self::assertSame(self::invalidText('2720x', 2), $out['svar']);
        $this->assertNothingWritten($a, 2, $out);
        $this->assertNothingWritten($b, 2, $out);
    }

    public function testABatchFromOneTillWithAValidDifferenceAccountIsPostedAsBefore(): void
    {
        $a = $this->sale(1, 99.99);
        $b = $this->sale(1, 99.99);
        $out = $this->runner('direct', "$a,$b", 'Dagsafslutning');
        self::assertSame('OK', $out['svar']);
        self::assertSame([4, 4], [$this->orderStatus($a), $this->orderStatus($b)]);
        $postings = $this->postings(1);
        self::assertSame(-0.02, $postings[self::DIFFERENCE] ?? null);
        self::assertSame(250.0, $postings[self::TILL] ?? null);
        self::assertSame(0.0, round(array_sum($postings), 2));
    }

    // ------------------------------------------------------------------ a write that fails inside a direct call

    /** Runs the posting with the difference row refused by the database (a check constraint), as a failed write. */
    private function withFailingDifferenceRow(callable $run): void
    {
        CharacterizationEnv::rows(self::$tenant, 'ALTER TABLE transaktioner ADD CONSTRAINT chartest_failing_write CHECK (kontonr <> ' . self::DIFFERENCE . ')');
        try {
            $run();
        } finally {
            CharacterizationEnv::rows(self::$tenant, 'ALTER TABLE transaktioner DROP CONSTRAINT chartest_failing_write');
        }
    }

    public function testAFailedWriteIsReportedAndNothingIsWritten(): void
    {
        $id = $this->sale(1, 99.99);
        $this->withFailingDifferenceRow(function () use ($id): void {
            $out = $this->runner('direct-web', (string)$id, 'Dagsafslutning');
            self::assertTrue($out['dbModifyFejl'], 'the write failed');
            self::assertSame("Database write failed while posting order $id", $out['svar']);
            unset($out['plainAlerts']); // the injected failure: db_select() alerts for the statements after it in the aborted transaction
            $this->assertNothingWritten($id, 1, $out);
        });
        // The same sale posts once the write works.
        $out = $this->runner('direct', (string)$id, 'Dagsafslutning');
        self::assertSame('OK', $out['svar']);
        self::assertSame(4, $this->orderStatus($id));
    }

    public function testACommitTheDatabaseRefusesIsReportedAndNothingIsWritten(): void
    {
        $id = $this->sale(1, 99.99);
        // A deferred foreign key that leaves out the difference account: the rows are written, the COMMIT is refused.
        $t = self::$tenant;
        CharacterizationEnv::rows($t, 'CREATE TABLE chartest_allowed AS SELECT DISTINCT kontonr FROM kontoplan WHERE kontonr <> ' . self::DIFFERENCE);
        CharacterizationEnv::rows($t, 'ALTER TABLE chartest_allowed ADD PRIMARY KEY (kontonr)');
        CharacterizationEnv::rows($t, 'ALTER TABLE transaktioner ADD CONSTRAINT chartest_commit FOREIGN KEY (kontonr) REFERENCES chartest_allowed (kontonr)
            DEFERRABLE INITIALLY DEFERRED');
        try {
            $out = $this->runner('direct', (string)$id, 'Dagsafslutning');
            self::assertSame("Database write failed while posting order $id", $out['svar']);
            $this->assertNothingWritten($id, 1, $out);
            // The same sale posts once the account is allowed.
            CharacterizationEnv::rows($t, 'INSERT INTO chartest_allowed (kontonr) VALUES (' . self::DIFFERENCE . ')');
            $out = $this->runner('direct', (string)$id, 'Dagsafslutning');
            self::assertSame('OK', $out['svar']);
            self::assertSame(4, $this->orderStatus($id));
            self::assertSame(-0.01, $this->postings(1)[self::DIFFERENCE] ?? null);
        } finally {
            CharacterizationEnv::rows($t, 'ALTER TABLE transaktioner DROP CONSTRAINT chartest_commit');
            CharacterizationEnv::rows($t, 'DROP TABLE chartest_allowed');
        }
    }

    public function testAnExceptionRollsBackAndTheConnectionStaysUsable(): void
    {
        $id = $this->sale(1, 99.99);
        $this->withFailingDifferenceRow(function () use ($id): void {
            $out = $this->runner('direct-throw', (string)$id, 'Dagsafslutning');
            self::assertSame('RuntimeException', $out['exception'] ?? null, json_encode($out));
            self::assertSame(0, $out['depth'], 'no transaction left open');
            self::assertSame(PGSQL_TRANSACTION_IDLE, $out['txStatus'], 'the connection is idle, not in a failed transaction');
            self::assertTrue($out['selectAfter'], 'the connection takes the next query');
            self::assertSame(3, $this->orderStatus($id));
            self::assertSame(0, $this->rowCount('SELECT count(*) AS n FROM transaktioner'), 'no postings');
            self::assertSame([], $this->balances(), 'no account balance moved');
        });
    }

    // ------------------------------------------------------------------ the closing øre correction (# 201701004)

    /** A row of another posting with the day close's description, date, minute and till, so the till's rows are 0.01 off. */
    private function strayRow(int $till): void
    {
        if ((int)date('s') > 45) {
            sleep(16); // the row and the posting must share the minute
        }
        CharacterizationEnv::rows(self::$tenant, "INSERT INTO transaktioner (bilag, transdate, beskrivelse, kontonr, faktura, debet, kredit,
                kladde_id, afd, logdate, logtime, projekt, ansat, ordre_id, kasse_nr)
            VALUES ('0', $1, $2, $3, '0', 0.01, 0, '0', '0', $1, $4, '', '0', '0', $5)",
            [date('Y-m-d'), "Dagsafslutning - kassenr: $till", self::TILL, date('H:i'), $till]);
    }

    public function testTheClosingOreCorrectionOfAPosSaleGoesToTheOreAccountAsBefore(): void
    {
        $id = $this->sale(4, 100.00);
        $this->strayRow(4);
        $out = $this->runner('direct', (string)$id, 'Dagsafslutning');
        self::assertSame('OK', $out['svar']);
        self::assertSame(-0.01, $this->postings(4)[self::ORE] ?? null, 'the correction is on the øre account');
    }

    public function testTheClosingOreCorrectionOfAPosSaleIsRefusedOnAnAccountThatIsNotInTheChart(): void
    {
        CharacterizationEnv::rows(self::$tenant, "UPDATE grupper SET box2 = '999999' WHERE art = 'OreDif'");
        $id = $this->sale(4, 100.00);
        $this->strayRow(4);
        $out = $this->runner('direct', (string)$id, 'Dagsafslutning');
        self::assertSame('Salget er ikke bogført: kontoen 999999 til øredifferencer er ikke en drifts- eller statuskonto i kontoplanen for regnskabsåret.', $out['svar']);
        self::assertSame(0, $this->rowCount("SELECT count(*) AS n FROM transaktioner WHERE kontonr = '999999'"), 'nothing is posted on 999999');
        // Only the stray row that was there before: the sale's rows, status and balances are rolled back.
        $this->assertNothingWritten($id, 4, $out, 1, 1);
        self::assertSame([self::TILL => 0.01], $this->postings(4), 'the row that was there before is untouched');
    }

    /** @return array<string, array{0: int}> */
    public static function nonPostingAccounts(): array
    {
        return ['a heading' => [self::HEADING], 'a sum account' => [self::SUM]];
    }

    #[DataProvider('nonPostingAccounts')]
    public function testTheClosingOreCorrectionOfAPosSaleIsRefusedOnAHeadingOrSumAccount(int $account): void
    {
        CharacterizationEnv::rows(self::$tenant, "UPDATE grupper SET box2 = $1 WHERE art = 'OreDif'", [(string)$account]);
        $id = $this->sale(4, 100.00);
        $this->strayRow(4);
        $out = $this->runner('direct', (string)$id, 'Dagsafslutning');
        self::assertSame("Salget er ikke bogført: kontoen $account til øredifferencer er ikke en drifts- eller statuskonto i kontoplanen for regnskabsåret.", $out['svar']);
        self::assertSame(0, $this->rowCount('SELECT count(*) AS n FROM transaktioner WHERE kontonr = $1', [$account]), 'nothing is posted on the account');
        $this->assertNothingWritten($id, 4, $out, 1, 1);
        self::assertSame([self::TILL => 0.01], $this->postings(4), 'the row that was there before is untouched');
    }

    // ------------------------------------------------------------------ the day close (posbogfor())

    public function testTheDayCloseOfATillWithAValidDifferenceAccountPostsAsBefore(): void
    {
        $id = $this->sale(1, 99.99);
        $close = $this->runner('close', '1', $this->regnstart(), '0');
        self::assertFalse($close['exit'], 'the close returns: ' . json_encode($close));
        self::assertSame(4, $this->orderStatus($id));
        self::assertSame(-0.01, $this->postings(1)[self::DIFFERENCE] ?? null);
        self::assertGreaterThan(0, $this->rowCount('SELECT count(*) AS n FROM pos_events WHERE cash_register_id = 1'), 'the close saves its POS events');
    }

    /** @return array<string, array{0: int, 1: string}> */
    public static function invalidTills(): array
    {
        return ['not digits' => [2, '2720x'], 'not in the chart' => [3, '59199'], 'a heading' => [5, (string)self::HEADING], 'a sum account' => [6, (string)self::SUM]];
    }

    #[DataProvider('invalidTills')]
    public function testTheDayCloseOfATillWhoseDifferenceAccountIsNotAnAccountIsRefusedAndSavesNothing(int $till, string $account): void
    {
        $id = $this->sale($till, 100.00);
        $close = $this->runner('close', (string)$till, $this->regnstart(), '0');
        self::assertTrue($close['exit'], 'the close stops with a message');
        self::assertSame(["Kasseoptællingen er ikke bogført. Kasse $till: differencekontoen $account er ikke en drifts- eller statuskonto i kontoplanen for regnskabsåret.\n"
            . 'Intet er bogført. Ret kassens differencekonto under Kasser & konti, og godkend kasseoptællingen igen.'], $close['alerts'] ?? null);
        $this->assertNothingWritten($id, $till, $close);
        self::assertSame(0, $this->rowCount('SELECT count(*) AS n FROM pos_events'), 'not the POS event either');
    }

    public function testTheDayCloseRollsBackWhenASaleIsRefused(): void
    {
        $id = $this->sale(4, 99.99);
        $close = $this->runner('close', '4', $this->regnstart(), '0');
        self::assertTrue($close['exit'], 'the close stops with bogfor_nu()\'s answer');
        self::assertSame(['Salget er ikke bogført: kasse 4 har ingen differencekonto til øredifferencen. Angiv kassens differencekonto under Kasser & konti.'],
            $close['alerts'] ?? null);
        $this->assertNothingWritten($id, 4, $close);
        self::assertSame(0, $this->rowCount('SELECT count(*) AS n FROM pos_events'), 'not the POS event either');
    }

    // ------------------------------------------------------------------ SST-1172: a cash difference without a difference account

    public function testTheDayCloseOfATillWithoutADifferenceAccountRefusesACashDifferenceAndSavesNothing(): void
    {
        $id = $this->sale(4, 100.00);
        $close = $this->runner('close', '4', $this->regnstart(), '10');
        self::assertTrue($close['exit'], 'the close stops with a message');
        self::assertSame(["Kasseoptællingen er ikke bogført. Kasse 4 har en kassedifference på 10,00, men ingen differencekonto.\n"
            . 'Intet er bogført. Angiv kassens differencekonto under Kasser & konti, og godkend kasseoptællingen igen.'], $close['alerts'] ?? null);
        $this->assertNothingWritten($id, 4, $close);
        self::assertSame(0, $this->rowCount('SELECT count(*) AS n FROM pos_events'), 'not the POS event either');
    }

    public function testTheDayCloseOfATillWithoutADifferenceAccountAndWithoutACashDifferencePostsAsBefore(): void
    {
        $id = $this->sale(4, 100.00);
        $close = $this->runner('close', '4', $this->regnstart(), '0');
        self::assertFalse($close['exit'], 'the close returns: ' . json_encode($close));
        self::assertSame(4, $this->orderStatus($id), 'the sale is posted');
        self::assertSame(125.00, $this->postings(4)[self::TILL] ?? null, 'the till takes the sale');
        self::assertGreaterThan(0, $this->rowCount('SELECT count(*) AS n FROM pos_events WHERE cash_register_id = 4'), 'the close saves its POS events');
    }

    public function testTheDayCloseOfATillWithAValidDifferenceAccountPostsTheCashDifferenceAsBefore(): void
    {
        $id = $this->sale(1, 100.00);
        $close = $this->runner('close', '1', $this->regnstart(), '10');
        self::assertFalse($close['exit'], 'the close returns: ' . json_encode($close));
        self::assertSame(4, $this->orderStatus($id));
        self::assertSame(-10.00, $this->postings(1)[self::DIFFERENCE] ?? null, 'the difference account takes the 10.00 counted too much');
        self::assertSame(135.00, $this->postings(1)[self::TILL] ?? null, 'the till takes the sale and the difference');
    }
}
