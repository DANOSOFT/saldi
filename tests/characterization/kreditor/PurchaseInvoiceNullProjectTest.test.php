<?php
// tests/characterization/kreditor/PurchaseInvoiceNullProjectTest.test.php
//
// SST-1170: post_purchase_invoice() (includes/purchaseInvoicePosting.php) groups a supplier invoice's lines by project.
// It read the projects with select distinct(projekt) and then each project's lines with projekt='<project>'.
// A line with no project in the database (NULL, as kreditor/ordre.php and the e-invoice import create it) gave the
// project NULL, which PHP turns into '', and projekt='' never matches NULL. The lines were left out, the posting sum
// check failed, the user got «Der er konstateret en uoverensstemmelse i posteringssummen» and nothing was posted.
// Now NULL and an empty project are the same project ('') in both queries.
//
// Requires the docker-compose stack (or a local PostgreSQL through SALDI_CHAR_*) - skips cleanly otherwise.
//
// History:
// 20261217 CL/MMR SST-1170 Created.
// 20261217 CL/MMR SST-1170 A stock pair without a project, an explicit order project group and an apostrophe in the project (Codex).
// 20261217 CL/MMR SST-1170 Item and stock pair projects vary independently, two stock pairs, and an apostrophe in the invoice number (Codex).
// 20261218 CL/MMR SST-1170 LATIN9 installation: stored values whose bytes are also valid UTF-8 keep them (Saul's review on #1447).

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

use PHPUnit\Framework\Attributes\DataProvider;

final class PurchaseInvoiceNullProjectTest extends CharacterizationTestCase
{
    /** @return array<string, array{0: string, 1: ?string}> Order type and the lines' project. */
    public static function noProject(): array
    {
        return [
            'invoice, NULL' => ['KO', null],
            'credit note, NULL' => ['KK', null],
            'invoice, empty (as before)' => ['KO', ''],
            'credit note, empty (as before)' => ['KK', ''],
        ];
    }

    /** A supplier invoice or credit note of 1 x 100 + 25 % VAT whose line has no project is posted with 125 on each side. */
    #[DataProvider('noProject')]
    public function test_a_purchase_without_a_project_on_its_lines_is_posted(string $art, ?string $lineProject): void
    {
        $sign = $art === 'KK' ? -1 : 1;
        [$order, $purchaseAccount] = $this->receivedPurchase($art, [[$sign, $lineProject]]);

        $res = $this->postPurchase($order['id']);

        $this->assertStringNotContainsString('uoverensstemmelse', $res['stdout'] . $res['stderr'], 'no posting sum mismatch');
        $rows = self::rows('SELECT kontonr, debet, kredit, projekt FROM transaktioner WHERE ordre_id = $1', [$order['id']]);
        $this->assertEqualsWithDelta(125.0, self::sumOf($rows, 'debet'), 0.0001, "125 is debited.\nstdout: {$res['stdout']}");
        $this->assertEqualsWithDelta(125.0, self::sumOf($rows, 'kredit'), 0.0001, '125 is credited');
        $purchase = array_filter($rows, static fn($r) => (int)$r['kontonr'] === $purchaseAccount);
        $this->assertEqualsWithDelta(100.0, abs(self::sumOf($purchase, 'debet') - self::sumOf($purchase, 'kredit')), 0.0001, 'the line amount is on the purchase account');
        $this->assertSame([''], array_values(array_unique(array_map('strval', array_column($rows, 'projekt')))), 'no ledger row has a project');
        $status = self::one('SELECT status FROM ordrer WHERE id = $1', [$order['id']]);
        $this->assertSame('4', (string)$status['status'], 'the order is posted');
    }

    /**
     * Lines with NULL (2 x 100), an empty project (1 x 100) and P1 (1 x 100): the NULL and empty lines post once
     * together, P1 on its own. Before the fix the empty line was posted twice (once for NULL, once for '') and the
     * NULL line never, so the amounts differ to show it.
     */
    public function test_mixed_line_projects_each_post_once_with_their_project(): void
    {
        [$order, $purchaseAccount] = $this->receivedPurchase('KO', [[2, null], [1, ''], [1, 'P1']]);

        $res = $this->postPurchase($order['id']);

        $this->assertStringNotContainsString('uoverensstemmelse', $res['stdout'] . $res['stderr'], 'no posting sum mismatch');
        $rows = self::rows('SELECT kontonr, debet, kredit, projekt FROM transaktioner WHERE ordre_id = $1', [$order['id']]);
        $this->assertEqualsWithDelta(500.0, self::sumOf($rows, 'debet'), 0.0001, "4 x 100 + 25 % VAT is debited.\nstdout: {$res['stdout']}");
        $this->assertEqualsWithDelta(500.0, self::sumOf($rows, 'kredit'), 0.0001, 'and credited to the supplier');
        $byProject = [];
        foreach ($rows as $r) {
            if ((int)$r['kontonr'] === $purchaseAccount) {
                $byProject[(string)$r['projekt']] = ($byProject[(string)$r['projekt']] ?? 0) + (float)$r['debet'] - (float)$r['kredit'];
            }
        }
        ksort($byProject);
        $this->assertEqualsWithDelta(['' => 300.0, 'P1' => 100.0], $byProject, 0.0001, 'the NULL and empty lines post 300 without a project, the P1 line 100 on P1');
    }

    /**
     * @return array<string, array{0: ?string, 1: ?string, 2: string}> Project of the item line, of the stock pair, and of the order.
     */
    public static function adjustmentPairs(): array
    {
        return [
            'NULL item and pair, no order project' => [null, null, ''],
            'empty item and pair, no order project' => ['', '', ''],
            'NULL item and pair, order project H1' => [null, null, 'H1'],
            'empty item and pair, order project H1' => ['', '', 'H1'],
            'empty item, pair on H1, order project H1' => ['', 'H1', 'H1'],
            'NULL item, pair on H1, order project H1' => [null, 'H1', 'H1'],
            'item on H1, NULL pair, order project H1' => ['H1', null, 'H1'],
            'NULL item, pair on P2, no order project' => [null, 'P2', ''],
        ];
    }

    /**
     * A received purchase of 1 x 100 + 25 % VAT with a stock pair (posnr -1, +40 and -40 on two accounts, no item).
     * Before, the second pass only looked for the stock pair under the item lines' projects (after the first pass had
     * replaced an empty one by the order's project). A pair under another project was not posted, and, as it nets to
     * zero, the sum check let the invoice through and the pair was deleted. Now the second pass groups the pair by
     * its own project, every row is posted once, and a row without a project posts on the order's project.
     */
    #[DataProvider('adjustmentPairs')]
    public function test_a_stock_pair_is_posted_in_the_second_pass(?string $itemProject, ?string $pairProject, string $orderProject): void
    {
        [$order, $purchaseAccount] = $this->receivedPurchase('KO', [[1, $itemProject]], $orderProject);
        [$stockAccount, $costAccount] = $this->addStockPair($order['id'], $pairProject, 40.0);
        $itemLedger = ($itemProject ?? '') !== '' ? $itemProject : $orderProject;
        $pairLedger = ($pairProject ?? '') !== '' ? $pairProject : $orderProject;

        $res = $this->postPurchase($order['id']);

        $this->assertStringNotContainsString('uoverensstemmelse', $res['stdout'] . $res['stderr'], 'no posting sum mismatch');
        $rows = self::rows('SELECT kontonr, debet, kredit, projekt FROM transaktioner WHERE ordre_id = $1', [$order['id']]);
        $this->assertEqualsWithDelta(165.0, self::sumOf($rows, 'debet'), 0.0001, "100 + 25 VAT + 40 stock is debited.\nstdout: {$res['stdout']}");
        $this->assertEqualsWithDelta(165.0, self::sumOf($rows, 'kredit'), 0.0001, '125 to the supplier + 40 stock is credited');
        $this->assertSame([[$pairLedger, 40.0, 0.0]], $this->postedOn($rows, $costAccount), 'the +40 stock line is posted once');
        $this->assertSame([[$pairLedger, 0.0, 40.0]], $this->postedOn($rows, $stockAccount), 'the -40 stock line is posted once');
        $this->assertSame([[$itemLedger, 100.0, 0.0]], $this->postedOn($rows, $purchaseAccount), 'the item line is posted once');
        $this->assertSame('4', (string)self::one('SELECT status FROM ordrer WHERE id = $1', [$order['id']])['status'], 'the order is posted');
        $left = self::one('SELECT count(*) AS n FROM ordrelinjer WHERE ordre_id = $1 AND posnr < 0', [$order['id']]);
        $this->assertSame('0', (string)$left['n'], 'the stock pair is removed after posting');
    }

    /** Two stock pairs, one without a project (±40) and one on H1 (±30), order project H1: each row posts once on H1. */
    public function test_a_blank_and_a_project_stock_pair_are_both_posted(): void
    {
        [$order, $purchaseAccount] = $this->receivedPurchase('KO', [[1, '']], 'H1');
        [$stockAccount, $costAccount] = $this->addStockPair($order['id'], null, 40.0);
        $this->addStockPair($order['id'], 'H1', 30.0);

        $res = $this->postPurchase($order['id']);

        $this->assertStringNotContainsString('uoverensstemmelse', $res['stdout'] . $res['stderr'], 'no posting sum mismatch');
        $rows = self::rows('SELECT kontonr, debet, kredit, projekt FROM transaktioner WHERE ordre_id = $1', [$order['id']]);
        $this->assertEqualsWithDelta(195.0, self::sumOf($rows, 'debet'), 0.0001, "100 + 25 VAT + 40 + 30 stock is debited.\nstdout: {$res['stdout']}");
        $this->assertEqualsWithDelta(195.0, self::sumOf($rows, 'kredit'), 0.0001, '125 to the supplier + 40 + 30 stock is credited');
        $this->assertSame([['H1', 30.0, 0.0], ['H1', 40.0, 0.0]], $this->postedOn($rows, $costAccount), 'both + stock lines are posted once on H1');
        $this->assertSame([['H1', 0.0, 30.0], ['H1', 0.0, 40.0]], $this->postedOn($rows, $stockAccount), 'both - stock lines are posted once on H1');
        $left = self::one('SELECT count(*) AS n FROM ordrelinjer WHERE ordre_id = $1 AND posnr < 0', [$order['id']]);
        $this->assertSame('0', (string)$left['n'], 'both stock pairs are removed after posting');
    }

    /** A supplier invoice number with an apostrophe posts and is stored as typed in the open item and the ledger. */
    public function test_an_invoice_number_with_an_apostrophe_is_posted_as_typed(): void
    {
        [$order] = $this->receivedPurchase('KO', [[1, null]]);
        self::rows("UPDATE ordrer SET fakturanr = 'INV''42', modtagelse = 7 WHERE id = $1", [$order['id']]);

        $res = $this->postPurchase($order['id']);

        $rows = self::rows('SELECT debet, kredit, faktura, beskrivelse FROM transaktioner WHERE ordre_id = $1', [$order['id']]);
        $this->assertEqualsWithDelta(125.0, self::sumOf($rows, 'debet'), 0.0001, "125 is debited.\nstdout: {$res['stdout']}\nstderr: {$res['stderr']}");
        $this->assertEqualsWithDelta(125.0, self::sumOf($rows, 'kredit'), 0.0001, '125 is credited');
        $this->assertSame(["INV'42"], array_values(array_unique(array_column($rows, 'faktura'))), 'every ledger row has the invoice number as typed');
        $this->assertSame(["Lev. fakt.nr:INV'42, modt.nr: 7"], array_values(array_unique(array_column($rows, 'beskrivelse'))), 'the description has the invoice number as typed');
        $open = self::one('SELECT faktnr, beskrivelse FROM openpost WHERE refnr = $1', [$order['id']]);
        $this->assertSame("INV'42", $open['faktnr'], 'the open item has the invoice number as typed');
        $this->assertSame("Lev. fakt.nr:INV'42, modt.nr: 7", $open['beskrivelse'], 'the open item description has it as typed');
    }

    /**
     * Order project H1 with an item line on H1 and one without a project, plus a stock pair without a project: the
     * H1 group is not counted twice and the stock pair is posted once.
     */
    public function test_an_explicit_order_project_group_is_not_counted_twice(): void
    {
        [$order, $purchaseAccount] = $this->receivedPurchase('KO', [[1, null], [1, 'H1']], 'H1');
        [$stockAccount, $costAccount] = $this->addStockPair($order['id'], null, 40.0);

        $res = $this->postPurchase($order['id']);

        $this->assertStringNotContainsString('uoverensstemmelse', $res['stdout'] . $res['stderr'], 'no posting sum mismatch');
        $rows = self::rows('SELECT kontonr, debet, kredit, projekt FROM transaktioner WHERE ordre_id = $1', [$order['id']]);
        $this->assertEqualsWithDelta(290.0, self::sumOf($rows, 'debet'), 0.0001, "200 + 50 VAT + 40 stock is debited.\nstdout: {$res['stdout']}");
        $this->assertEqualsWithDelta(290.0, self::sumOf($rows, 'kredit'), 0.0001, '250 to the supplier + 40 stock is credited');
        $this->assertSame([['H1', 40.0, 0.0]], $this->postedOn($rows, $costAccount), 'the +40 stock line is posted once');
        $this->assertSame([['H1', 0.0, 40.0]], $this->postedOn($rows, $stockAccount), 'the -40 stock line is posted once');
        $purchase = $this->postedOn($rows, $purchaseAccount);
        $this->assertEqualsWithDelta(200.0, array_sum(array_column($purchase, 1)) - array_sum(array_column($purchase, 2)), 0.0001, 'both item lines are posted once');
        $this->assertSame(['H1'], array_values(array_unique(array_column($purchase, 0))), 'both item lines are posted on H1');
    }

    /** A project with an apostrophe on the order and the line posts and is stored as typed. */
    public function test_a_project_with_an_apostrophe_is_posted_as_typed(): void
    {
        [$order, $purchaseAccount] = $this->receivedPurchase('KO', [[1, "P'1"]], "P'1");

        $res = $this->postPurchase($order['id']);

        $rows = self::rows('SELECT kontonr, debet, kredit, projekt FROM transaktioner WHERE ordre_id = $1', [$order['id']]);
        $this->assertEqualsWithDelta(125.0, self::sumOf($rows, 'debet'), 0.0001, "125 is debited.\nstdout: {$res['stdout']}\nstderr: {$res['stderr']}");
        $this->assertEqualsWithDelta(125.0, self::sumOf($rows, 'kredit'), 0.0001, '125 is credited');
        $this->assertSame(["P'1"], array_values(array_unique(array_column($rows, 'projekt'))), 'every ledger row has the project as typed');
        $open = self::one('SELECT projekt FROM openpost WHERE refnr = $1', [$order['id']]);
        $this->assertSame("P'1", $open['projekt'], 'the open item lists the project as typed');
    }

    /**
     * On a LATIN9 installation the values read from the database are already in the connection's encoding. Their
     * bytes can also be valid UTF-8: Æ§1 is C6 A7 31 (U+01A7) and ÃŠble is C3 A6 ... ("æble"). Escaped as typed input
     * (db_escape_string() without false) they were converted to Windows-1252 and stopped matching their own lines;
     * now the invoice posts and every row keeps the invoice number and the projects as stored.
     */
    public function test_a_latin9_installation_keeps_the_stored_values(): void
    {
        [$order, $purchaseAccount] = $this->receivedPurchase('KO', [[1, 'Æ§1']], 'Æ§1');
        [$stockAccount, $costAccount] = $this->addStockPair($order['id'], 'ÃŠble', 40.0);
        self::rows("UPDATE ordrer SET fakturanr = 'Æ§42', modtagelse = 7 WHERE id = $1", [$order['id']]);

        $res = $this->postPurchase($order['id'], 'LATIN9');

        $this->assertStringNotContainsString('uoverensstemmelse', $res['stdout'] . $res['stderr'], 'no posting sum mismatch');
        $rows = self::rows('SELECT kontonr, debet, kredit, projekt, faktura, beskrivelse FROM transaktioner WHERE ordre_id = $1', [$order['id']]);
        $this->assertEqualsWithDelta(165.0, self::sumOf($rows, 'debet'), 0.0001, "100 + 25 VAT + 40 stock is debited.\nstdout: {$res['stdout']}\nstderr: {$res['stderr']}");
        $this->assertEqualsWithDelta(165.0, self::sumOf($rows, 'kredit'), 0.0001, '125 to the supplier + 40 stock is credited');
        $this->assertSame([['Æ§1', 100.0, 0.0]], $this->postedOn($rows, $purchaseAccount), 'the item line is posted once on its project');
        $this->assertSame([['ÃŠble', 40.0, 0.0]], $this->postedOn($rows, $costAccount), 'the +40 stock line is posted once on its project');
        $this->assertSame([['ÃŠble', 0.0, 40.0]], $this->postedOn($rows, $stockAccount), 'the -40 stock line is posted once on its project');
        $this->assertSame(['Æ§42'], array_values(array_unique(array_column($rows, 'faktura'))), 'every ledger row has the invoice number as stored');
        $open = self::one('SELECT faktnr, beskrivelse, projekt FROM openpost WHERE refnr = $1', [$order['id']]);
        $this->assertSame('Æ§42', $open['faktnr'], 'the open item has the invoice number as stored');
        $this->assertSame('Lev. fakt.nr:Æ§42, modt.nr: 7', $open['beskrivelse'], 'the open item description has it as stored');
        $this->assertSame('Æ§1', $open['projekt'], 'the open item lists the project as stored');
    }

    /**
     * Ledger rows on one account as [project, debet, kredit], sorted.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array{0: string, 1: float, 2: float}>
     */
    private function postedOn(array $rows, int $account): array
    {
        $out = [];
        foreach ($rows as $r) {
            if ((int)$r['kontonr'] === $account) {
                $out[] = [(string)$r['projekt'], (float)$r['debet'], (float)$r['kredit']];
            }
        }
        sort($out);
        return $out;
    }

    /**
     * Add a stock pair to the order as batch_kob() and the older stock posting leave it: two posnr -1 lines of
     * +$amount and -$amount on two operating accounts other than the purchase account, with $project.
     *
     * @return array{0: int, 1: int} [stock account (credited), cost account (debited)]
     */
    private function addStockPair(int $orderId, ?string $project, float $amount): array
    {
        [$purchaseAccount] = self::$fx->vatPurchaseAccount();
        $accounts = self::rows(
            "SELECT kontonr FROM kontoplan WHERE regnskabsaar = $1 AND kontotype = 'D' AND kontonr <> $2 AND COALESCE(moms, '') = '' ORDER BY kontonr LIMIT 2",
            [self::$regnaar, $purchaseAccount]
        );
        $this->assertCount(2, $accounts, 'the chart of accounts has two more operating accounts without VAT');
        [$stockAccount, $costAccount] = [(int)$accounts[0]['kontonr'], (int)$accounts[1]['kontonr']];
        foreach ([[$costAccount, $amount], [$stockAccount, -$amount]] as [$account, $price]) {
            self::rows(
                "INSERT INTO ordrelinjer (posnr, antal, pris, rabat, ordre_id, bogf_konto, projekt, saet) VALUES (-1, 1, $1, 0, $2, $3, $4, 0)",
                [$price, $orderId, $account, $project]
            );
        }
        return [$stockAccount, $costAccount];
    }

    /**
     * Post the order with post_purchase_invoice() through the kreditor runner (kreditor/bogfor.php's call), and fail
     * when the child crashed.
     *
     * @param string $charset The installation's charset (e.g. LATIN9), or '' for the stack's own.
     * @return array{exit: int, stdout: string, stderr: string}
     */
    private function postPurchase(int $orderId, string $charset = ''): array
    {
        $args = [$orderId, CharacterizationEnv::testDb(), self::$regnaar];
        if ($charset !== '') {
            $args[] = $charset;
        }
        $res = CharacterizationEnv::runChild(__DIR__ . '/support/run_purchase_posting.php', $args);
        $this->assertStringNotContainsString('Fatal error', $res['stdout'] . $res['stderr'], "the posting did not crash.\nstderr: {$res['stderr']}");
        return $res;
    }

    /**
     * A received supplier order (KO) or credit note (KK) with $orderProject on the header (default none), one line per entry in
     * $lines: [quantity, line project]. Each line is 100 + 25 % VAT on the template's purchase account.
     *
     * @param list<array{0: int, 1: ?string}> $lines
     * @param string $orderProject The order header's project.
     * @return array{0: array{id: int, ordrenr: int, sum: float, moms: float}, 1: int} [order, purchase account]
     */
    private function receivedPurchase(string $art, array $lines, string $orderProject = ''): array
    {
        $item = self::$fx->item(['stocked' => false, 'salgspris' => 100.00, 'kostpris' => 0]);
        $order = self::$fx->order(
            self::$fx->creditor(),
            array_map(static fn($l) => ['item' => $item, 'antal' => $l[0]], $lines),
            ['art' => $art, 'status' => 3]
        );
        [$purchaseAccount, $vatAccount] = self::$fx->vatPurchaseAccount();
        self::rows("UPDATE ordrer SET fakturanr = 'K' || id, fakturadate = CURRENT_DATE, projekt = $2 WHERE id = $1", [$order['id'], $orderProject]);
        self::rows('UPDATE ordrelinjer SET bogf_konto = $2, vat_account = $3, leveret = antal WHERE ordre_id = $1', [$order['id'], $purchaseAccount, $vatAccount]);
        foreach ($lines as $i => $line) {
            self::rows('UPDATE ordrelinjer SET projekt = $3 WHERE ordre_id = $1 AND posnr = $2', [$order['id'], $i + 1, $line[1]]);
        }
        return [$order, $purchaseAccount];
    }
}
