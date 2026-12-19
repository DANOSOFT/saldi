<?php
// tests/characterization/includes/ordrefunc/ProjectNumberPostingTest.test.php
//
// SST-1037: a project number is free text (Indstillinger > Projekter), so it can hold an apostrophe, like P'1.
// The invoice posting put the project into its SQL without escaping it, so invoicing an order with such a project
// stopped with «Uforudset hændelse» (PostgreSQL: syntax error at or near "1") and nothing was posted.
// Now batch_salg(), post_sales_invoice(), sales_invoice_balance_difference() and post_purchase_invoice() escape
// the project number where they read it, and the ledger rows and the open item carry it as typed.
//
// Requires the docker-compose stack (or a local PostgreSQL through SALDI_CHAR_*) - skips cleanly otherwise.
//
// History:
// 20261217 CL/MMR SST-1037 Created.
// 20261217 CL/MMR SST-1037 No project (NULL or empty) posts as before and adds no null-to-string diagnostics (Codex).
// 20261218 CL/MMR SST-1037 LATIN9 installation: stored project numbers whose bytes are also valid UTF-8 keep them (Saul's review).

require_once __DIR__ . '/../../support/CharacterizationTestCase.php';

use PHPUnit\Framework\Attributes\DataProvider;

final class ProjectNumberPostingTest extends CharacterizationTestCase
{
    private static string $tempDir = '';
    private static bool $madeTempDir = false;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        // post_sales_invoice() appends to ../temp/<tenant db>/hmlog.log; this fixture never receives goods, so no
        // other page has made that folder. The test makes it, and removes it again if it was not there.
        self::$tempDir = dirname(__DIR__, 4) . '/temp/' . CharacterizationEnv::testDb();
        self::$madeTempDir = !is_dir(self::$tempDir) && mkdir(self::$tempDir, 0700, true);
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$madeTempDir) {
            // The logs written there include hidden ones (.ht_select.log), so not glob('*').
            foreach (array_diff(scandir(self::$tempDir) ?: [], ['.', '..']) as $name) {
                if (is_file(self::$tempDir . '/' . $name)) {
                    unlink(self::$tempDir . '/' . $name);
                }
            }
            rmdir(self::$tempDir);
        }
        parent::tearDownAfterClass();
    }

    /** @return array<string, array{0: string}> Project numbers as a user can type them. */
    public static function projects(): array
    {
        return [
            'apostrophe' => ["P'1"],
            'Danish letters and an apostrophe' => ["Æblø'å 2"],
            'Danish letters' => ['Projekt æøå'],
        ];
    }

    /**
     * A debtor order whose header and line carry the project is invoiced as remoteBooking does it
     * (levering() + bogfor()), so batch_salg() and post_sales_invoice() both see the project.
     */
    #[DataProvider('projects')]
    public function test_a_sales_invoice_with_the_project_is_posted(string $project): void
    {
        $item = self::$fx->item(['beholdning' => 10.0, 'salgspris' => 100.00, 'kostpris' => 40.00]);
        $sale = self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => 2]]);
        self::rows('UPDATE ordrer SET projekt = $1 WHERE id = $2', [$project, $sale['id']]);
        self::rows('UPDATE ordrelinjer SET projekt = $1 WHERE ordre_id = $2', [$project, $sale['id']]);

        $out = $this->runChildJson('run_order_invoice.php', ['invoice', $sale['id'], CharacterizationEnv::testDb()]);

        $this->assertSame('OK', $out['bogfor'], 'the invoice is booked');
        $order = self::one('SELECT status FROM ordrer WHERE id = $1', [$sale['id']]);
        $this->assertSame('4', (string)$order['status'], 'the order is an invoice');
        $rows = self::rows('SELECT debet, kredit, projekt FROM transaktioner WHERE ordre_id = $1', [$sale['id']]);
        $this->assertNotEmpty($rows, 'the invoice is in the ledger');
        $this->assertEqualsWithDelta(self::sumOf($rows, 'debet'), self::sumOf($rows, 'kredit'), 0.0001, 'the posting balances');
        $this->assertSame([$project], array_values(array_unique(array_column($rows, 'projekt'))), 'every ledger row has the project as typed');
        $line = self::one('SELECT projekt FROM ordrelinjer WHERE ordre_id = $1 AND posnr > 0', [$sale['id']]);
        $this->assertSame($project, $line['projekt'], 'batch_salg() keeps the project on the line');
        $open = self::one('SELECT amount, projekt FROM openpost WHERE refnr = $1', [$sale['id']]);
        $this->assertEqualsWithDelta(250.0, (float)$open['amount'], 0.0001, 'the open item has the invoice total');
        $this->assertSame($project, $open['projekt'], 'the open item lists the project as typed');
    }

    /** Two lines with different projects: the open item lists both, joined by <br>, each as typed. */
    public function test_the_open_item_lists_two_projects_with_apostrophes(): void
    {
        $item = self::$fx->item(['beholdning' => 10.0, 'salgspris' => 100.00, 'kostpris' => 40.00]);
        $sale = self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => 1], ['item' => $item, 'antal' => 1]]);
        self::rows("UPDATE ordrelinjer SET projekt = CASE WHEN posnr = 1 THEN 'P''1' ELSE 'Q''2' END WHERE ordre_id = $1", [$sale['id']]);

        $out = $this->runChildJson('run_order_invoice.php', ['invoice', $sale['id'], CharacterizationEnv::testDb()]);

        $this->assertSame('OK', $out['bogfor'], 'the invoice is booked');
        $open = self::one('SELECT projekt FROM openpost WHERE refnr = $1', [$sale['id']]);
        $listed = explode('<br>', (string)$open['projekt']);
        sort($listed);
        $this->assertSame(["P'1", "Q'2"], $listed, 'both projects are on the open item as typed');
        $projects = self::rows("SELECT DISTINCT projekt FROM transaktioner WHERE ordre_id = $1 AND projekt <> '' ORDER BY projekt", [$sale['id']]);
        $this->assertSame(["P'1", "Q'2"], array_column($projects, 'projekt'), 'each revenue row carries its own line project');
    }

    /** @return array<string, array{0: ?string}> No project: NULL as the fixtures leave it, and an empty text. */
    public static function noProject(): array
    {
        return [
            'NULL' => [null],
            'empty' => [''],
        ];
    }

    /**
     * An order without a project is posted as before, and escaping the missing project adds no PHP diagnostics
     * (db_escape_string(null) would pass null to str_replace() in includes/db_query.php).
     */
    #[DataProvider('noProject')]
    public function test_a_sales_invoice_without_a_project_posts_without_new_diagnostics(?string $project): void
    {
        $item = self::$fx->item(['beholdning' => 10.0, 'salgspris' => 100.00, 'kostpris' => 40.00]);
        $sale = self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => 2]]);
        self::rows('UPDATE ordrer SET projekt = $1 WHERE id = $2', [$project, $sale['id']]);
        self::rows('UPDATE ordrelinjer SET projekt = $1 WHERE ordre_id = $2', [$project, $sale['id']]);

        $out = $this->runWithoutNullDiagnostics('run_order_invoice.php', ['invoice', $sale['id'], CharacterizationEnv::testDb()]);

        $this->assertSame('OK', $out['bogfor'], 'the invoice is booked');
        $rows = self::rows('SELECT debet, kredit, projekt FROM transaktioner WHERE ordre_id = $1', [$sale['id']]);
        $this->assertNotEmpty($rows, 'the invoice is in the ledger');
        $this->assertEqualsWithDelta(self::sumOf($rows, 'debet'), self::sumOf($rows, 'kredit'), 0.0001, 'the posting balances');
        $this->assertSame([''], array_values(array_unique(array_map('strval', array_column($rows, 'projekt')))), 'the ledger rows have no project');
        $open = self::one('SELECT amount FROM openpost WHERE refnr = $1', [$sale['id']]);
        $this->assertEqualsWithDelta(250.0, (float)$open['amount'], 0.0001, 'the open item has the invoice total');
    }

    /**
     * The purchase posting without a project on the header adds no PHP diagnostics either. The lines get an empty
     * project: post_purchase_invoice() selects each project's lines with projekt='...', which a NULL line never
     * matches, so NULL lines stop with a sum mismatch on master too (not this ticket).
     */
    #[DataProvider('noProject')]
    public function test_a_purchase_invoice_without_a_project_posts_without_new_diagnostics(?string $project): void
    {
        $order = $this->receivedPurchase($project, '');

        $out = $this->runWithoutNullDiagnostics('run_invoice_posting_adapter.php', [$order['id'], CharacterizationEnv::testDb(), self::$regnaar]);

        $this->assertNull($out['result'], 'the purchase posting ran to its end');
        $rows = self::rows('SELECT debet, kredit FROM transaktioner WHERE ordre_id = $1', [$order['id']]);
        $this->assertEqualsWithDelta(125.0, self::sumOf($rows, 'debet'), 0.0001, '100 + 25 % VAT are debited');
        $this->assertEqualsWithDelta(125.0, self::sumOf($rows, 'kredit'), 0.0001, 'and credited to the supplier');
    }

    /** A received purchase order whose header and line carry the project is posted through post_purchase_invoice(). */
    #[DataProvider('projects')]
    public function test_a_purchase_invoice_with_the_project_is_posted(string $project): void
    {
        $order = $this->receivedPurchase($project);

        $out = $this->runChildJson('run_invoice_posting_adapter.php', [$order['id'], CharacterizationEnv::testDb(), self::$regnaar]);

        // post_purchase_invoice() returns nothing; a failed write would leave no ledger rows (the runner commits).
        $this->assertNull($out['result'], 'the purchase posting ran to its end');
        $rows = self::rows('SELECT debet, kredit, projekt FROM transaktioner WHERE ordre_id = $1', [$order['id']]);
        $this->assertNotEmpty($rows, 'the purchase is in the ledger');
        $this->assertEqualsWithDelta(125.0, self::sumOf($rows, 'debet'), 0.0001, '100 + 25 % VAT are debited');
        $this->assertEqualsWithDelta(125.0, self::sumOf($rows, 'kredit'), 0.0001, 'and credited to the supplier');
        $this->assertSame([$project], array_values(array_unique(array_column($rows, 'projekt'))), 'every ledger row has the project as typed');
        $open = self::one('SELECT projekt FROM openpost WHERE refnr = $1', [$order['id']]);
        $this->assertSame($project, $open['projekt'], 'the open item lists the project as typed');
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
     * On a LATIN9 installation the project read from the database is already in the connection's encoding. Escaped as
     * typed input (db_escape_string() without false) it would be converted to Windows-1252 and stop matching its own
     * lines; escaped with false the sales invoice posts and every row keeps the project as stored.
     */
    #[DataProvider('latin9ProjectsThatLookLikeUtf8')]
    public function test_a_sales_invoice_on_a_latin9_installation_keeps_the_stored_project(string $project): void
    {
        $item = self::$fx->item(['beholdning' => 10.0, 'salgspris' => 100.00, 'kostpris' => 40.00]);
        $sale = self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => 2]]);
        self::rows('UPDATE ordrer SET projekt = $1 WHERE id = $2', [$project, $sale['id']]);
        self::rows('UPDATE ordrelinjer SET projekt = $1 WHERE ordre_id = $2', [$project, $sale['id']]);

        $out = $this->runChildJson('run_order_invoice.php', ['invoice', $sale['id'], CharacterizationEnv::testDb(), 'LATIN9']);

        $this->assertSame('OK', $out['bogfor'], 'the invoice is booked');
        $rows = self::rows('SELECT debet, kredit, projekt FROM transaktioner WHERE ordre_id = $1', [$sale['id']]);
        $this->assertNotEmpty($rows, 'the invoice is in the ledger');
        $this->assertEqualsWithDelta(self::sumOf($rows, 'debet'), self::sumOf($rows, 'kredit'), 0.0001, 'the posting balances');
        $this->assertSame([$project], array_values(array_unique(array_column($rows, 'projekt'))), 'every ledger row has the project as stored');
        $line = self::one('SELECT projekt FROM ordrelinjer WHERE ordre_id = $1 AND posnr > 0', [$sale['id']]);
        $this->assertSame($project, $line['projekt'], 'batch_salg() keeps the project on the line');
        $open = self::one('SELECT amount, projekt FROM openpost WHERE refnr = $1', [$sale['id']]);
        $this->assertEqualsWithDelta(250.0, (float)$open['amount'], 0.0001, 'the open item has the invoice total');
        $this->assertSame($project, $open['projekt'], 'the open item lists the project as stored');
    }

    /** The same stored LATIN9 projects on a purchase invoice: post_purchase_invoice() still finds the project's lines. */
    #[DataProvider('latin9ProjectsThatLookLikeUtf8')]
    public function test_a_purchase_invoice_on_a_latin9_installation_keeps_the_stored_project(string $project): void
    {
        $order = $this->receivedPurchase($project);

        $out = $this->runChildJson('run_invoice_posting_adapter.php', [$order['id'], CharacterizationEnv::testDb(), self::$regnaar, 'LATIN9']);

        $this->assertNull($out['result'], 'the purchase posting ran to its end');
        $rows = self::rows('SELECT debet, kredit, projekt FROM transaktioner WHERE ordre_id = $1', [$order['id']]);
        $this->assertEqualsWithDelta(125.0, self::sumOf($rows, 'debet'), 0.0001, '100 + 25 % VAT are debited');
        $this->assertEqualsWithDelta(125.0, self::sumOf($rows, 'kredit'), 0.0001, 'and credited to the supplier');
        $this->assertSame([$project], array_values(array_unique(array_column($rows, 'projekt'))), 'every ledger row has the project as stored');
        $open = self::one('SELECT projekt FROM openpost WHERE refnr = $1', [$order['id']]);
        $this->assertSame($project, $open['projekt'], 'the open item lists the project as stored');
    }

    /**
     * A received purchase of 1 x 100 + 25 % VAT, ready for post_purchase_invoice(), with $project on the header and
     * $lineProject (default: the same) on the line.
     *
     * @return array{id: int, ordrenr: int, sum: float, moms: float} The fixture order.
     */
    private function receivedPurchase(?string $project, ?string $lineProject = null): array
    {
        $lineProject ??= $project;
        $item = self::$fx->item(['stocked' => false, 'salgspris' => 100.00, 'kostpris' => 0]);
        $order = self::$fx->creditorOrder(self::$fx->creditor(), [['item' => $item, 'antal' => 1]], ['status' => 3]);
        [$purchaseAccount, $vatAccount] = self::$fx->vatPurchaseAccount();
        self::rows("UPDATE ordrer SET fakturanr = 'K' || id, fakturadate = CURRENT_DATE, projekt = $2 WHERE id = $1", [$order['id'], $project]);
        self::rows('UPDATE ordrelinjer SET bogf_konto = $2, vat_account = $3, leveret = antal, projekt = $4 WHERE ordre_id = $1', [$order['id'], $purchaseAccount, $vatAccount, $lineProject]);
        return $order;
    }

    /**
     * Run a JSON child runner and fail when its output has a null passed to a string parameter in db_query.php,
     * where db_escape_string(null) would land (the posting code's older diagnostics are not this ticket's).
     *
     * @param list<int|string> $args
     * @return array<string, mixed> The runner's JSON answer.
     */
    private function runWithoutNullDiagnostics(string $runner, array $args): array
    {
        $res = self::runChild($runner, $args);
        $output = $res['stdout'] . "\n" . $res['stderr'];
        $this->assertDoesNotMatchRegularExpression(
            '/Passing null to parameter.*db_query\.php on line/',
            $output,
            "no null-to-string diagnostics from db_escape_string().\nstderr: {$res['stderr']}"
        );
        $lines = array_values(array_filter(explode("\n", trim($res['stdout']))));
        $json = $lines !== [] ? json_decode(end($lines), true) : null;
        $this->assertIsArray($json, "$runner must emit JSON on its last stdout line.\nstdout: {$res['stdout']}\nstderr: {$res['stderr']}");
        return $json;
    }
}
