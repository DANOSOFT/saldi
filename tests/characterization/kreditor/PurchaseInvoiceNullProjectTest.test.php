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
     * Post the order with post_purchase_invoice() through the kreditor runner (kreditor/bogfor.php's call), and fail
     * when the child crashed.
     *
     * @return array{exit: int, stdout: string, stderr: string}
     */
    private function postPurchase(int $orderId): array
    {
        $res = CharacterizationEnv::runChild(__DIR__ . '/support/run_purchase_posting.php', [$orderId, CharacterizationEnv::testDb(), self::$regnaar]);
        $this->assertStringNotContainsString('Fatal error', $res['stdout'] . $res['stderr'], "the posting did not crash.\nstderr: {$res['stderr']}");
        return $res;
    }

    /**
     * A received supplier order (KO) or credit note (KK) without a project on the header, one line per entry in
     * $lines: [quantity, line project]. Each line is 100 + 25 % VAT on the template's purchase account.
     *
     * @param list<array{0: int, 1: ?string}> $lines
     * @return array{0: array{id: int, ordrenr: int, sum: float, moms: float}, 1: int} [order, purchase account]
     */
    private function receivedPurchase(string $art, array $lines): array
    {
        $item = self::$fx->item(['stocked' => false, 'salgspris' => 100.00, 'kostpris' => 0]);
        $order = self::$fx->order(
            self::$fx->creditor(),
            array_map(static fn($l) => ['item' => $item, 'antal' => $l[0]], $lines),
            ['art' => $art, 'status' => 3]
        );
        [$purchaseAccount, $vatAccount] = self::$fx->vatPurchaseAccount();
        self::rows("UPDATE ordrer SET fakturanr = 'K' || id, fakturadate = CURRENT_DATE, projekt = '' WHERE id = $1", [$order['id']]);
        self::rows('UPDATE ordrelinjer SET bogf_konto = $2, vat_account = $3, leveret = antal WHERE ordre_id = $1', [$order['id'], $purchaseAccount, $vatAccount]);
        foreach ($lines as $i => $line) {
            self::rows('UPDATE ordrelinjer SET projekt = $3 WHERE ordre_id = $1 AND posnr = $2', [$order['id'], $i + 1, $line[1]]);
        }
        return [$order, $purchaseAccount];
    }
}
