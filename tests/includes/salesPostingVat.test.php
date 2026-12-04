<?php
// tests/includes/salesPostingVat.test.php
//
// MB-80: the grouping and VAT allocation in includes/salesPostingVat.php, without a database.
// The cases are Lui's from tests/test_sales_posting_precision.php in #657 (62bdc0d1); the posted
// rows themselves are pinned in tests/characterization/includes/ordrefunc/SalesPostingPrecisionTest.test.php.
//
// History:
// 20261125 CL/MMR MB-80: created.
// 20261130 CL/MMR MB-80 (review): lines without a VAT account are split per the VAT account their revenue account posts on.
//                 The tolerance is the most that per-line rounding of the header VAT can give.
// 20261130 CL/MMR MB-80 (CodeRabbit): VAT on the billed part of a line (procent); no øre is allocated across zero.
// 20261130 CL/MMR MB-80 (Codex round 11): lines billed at 0% or priced 0 do not widen the tolerance.
// 20261130 CL/MMR MB-80 (Codex round 12): nor do lines with a zero VAT rate read as '0.000'.
// 20261201 CL/MMR MB-80 (review): an allocation that could only take a share across zero is declined (null).
// 20261203 CL/MMR MB-80 (review): no øre is allocated to a VAT account whose groups net to 0; salesPostingSqlText() on MySQL/MariaDB.
// 20261204 CL/MMR MB-80 (Codex round 23): salesPostingProjectOrderSql() on MySQL/MariaDB (PostgreSQL: SalesPostingPrecisionTest).

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/salesPostingVat.php';

final class salesPostingVat extends TestCase
{
    /** @return array<string, mixed> An ordrelinjer row as bogfor_nu() reads it. */
    private static function line(int $account, int $vatAccount, float $price, float $rate = 25, float $qty = 1, array $extra = []): array
    {
        return array_merge([
            'bogf_konto' => (string)$account, 'vat_account' => (string)$vatAccount, 'rabatart' => '',
            'pris' => $price, 'antal' => $qty, 'rabat' => 0, 'procent' => '100',
            'momssats' => $rate, 'momsfri' => '',
        ], $extra);
    }

    /**
     * @param array<int, array<int, array<string, mixed>>> $linesPerProject 1-based projects.
     * @return array<int, array<int, float>>|null
     */
    private static function allocate(array $linesPerProject, float $invoiceVat, float $rate): ?array
    {
        $groups = [];
        foreach ($linesPerProject as $p => $lines) {
            $groups[$p] = salesPostingGroupLines($lines);
        }
        return salesPostingVatAllocations($groups, $invoiceVat, $rate);
    }

    /** @return array<string, array{float, float, float, float, float}> net, quantity, VAT rate, expected net, expected VAT */
    public static function singleLineInvoices(): array
    {
        return [
            'MB-80 acceptance' => [999.99, 3, 25, 7449.93, 1862.50],
            'credit note' => [-999.99, 3, 25, -7449.93, -1862.50],
            'round amount' => [1000, 1, 25, 7450.00, 1862.50],
            'no VAT' => [999.99, 3, 0, 7449.93, 0.00],
            'VAT below half an øre' => [0.01, 1, 25, 0.07, 0.00],
            'VAT just above half an øre' => [0.03, 1, 25, 0.22, 0.07],
        ];
    }

    #[DataProvider('singleLineInvoices')]
    public function testSingleLineEurInvoicePostsTheConvertedInvoiceVat(float $net, float $qty, float $rate, float $expectedNet, float $expectedVat): void
    {
        $invoiceVat = afrund($net * $rate / 100, 2);
        $groups = salesPostingGroupLines([self::line(1010, 7680, $net / $qty, $rate, $qty)]);
        $allocation = salesPostingVatAllocations([1 => $groups], $invoiceVat, 745);

        self::assertCount(1, $groups);
        self::assertEqualsWithDelta($expectedNet, salesPostingAmount($groups[1]['pris'], 745), 0.00001);
        self::assertEqualsWithDelta($expectedVat, $allocation[1][1], 0.00001);
    }

    public function testTheOldThreeDecimalVatIsWhatMadeTheAcceptanceInvoiceOreShort(): void
    {
        $groups = salesPostingGroupLines([self::line(1010, 7680, 333.33, 25, 3)]);

        self::assertEqualsWithDelta(249.998, $groups[1]['linjemoms'], 0.000001);
        self::assertEqualsWithDelta(1862.49, salesPostingAmount($groups[1]['linjemoms'], 745), 0.00001);
    }

    /** (a) Until MB-80 the second line was dropped because its revenue account was already grouped. */
    public function testLinesOnTheSameRevenueAccountWithAnotherVatAccountGetTheirOwnGroup(): void
    {
        $groups = salesPostingGroupLines([self::line(1010, 7680, 1000.02), self::line(1010, 7700, 1000.02, 10)]);

        self::assertCount(2, $groups);
        self::assertSame(7680, $groups[1]['vat_account']);
        self::assertSame(7700, $groups[2]['vat_account']);
        self::assertEqualsWithDelta(1000.02, $groups[2]['pris'], 0.000001);
    }

    public function testLinesOnTheSameAccountsAreSummedAsBefore(): void
    {
        $groups = salesPostingGroupLines([
            self::line(1010, 7680, 199.95, 25, 3, ['rabat' => 10]),
            self::line(1010, 7680, 49.99, 25, 2, ['rabat' => 5, 'rabatart' => 'amount']),
            self::line(1010, 7680, -25.00),
            self::line(1010, 7680, 80.00, 25, 1, ['momsfri' => 'on']),
        ]);

        self::assertCount(1, $groups);
        self::assertEqualsWithDelta(684.845, $groups[1]['pris'], 0.000001);
        self::assertEqualsWithDelta(151.211, $groups[1]['linjemoms'], 0.000001);
        self::assertSame(3, $groups[1]['vatLines']);
    }

    /** @return array<string, array{array<int, array<int, array<string, mixed>>>, float, array<int, float>}> */
    public static function multiGroupInvoices(): array
    {
        $exemptCredit = self::line(1200, 7680, -100, 25, 1, ['momsfri' => 'on']);
        return [
            '(b) net 0 with VAT' => [[1 => [self::line(1200, 7680, 100), $exemptCredit]], 25.00, [7680 => 186.25]],
            'two revenue accounts, one VAT account' => [[1 => [self::line(1200, 7680, 1000.02), self::line(1210, 7680, 1000.02)]], 500.01, [7680 => 3725.07]],
            'the same as a credit note' => [[1 => [self::line(1200, 7680, -1000.02), self::line(1210, 7680, -1000.02)]], -500.01, [7680 => -3725.07]],
            '(a) one revenue account, two VAT accounts' => [[1 => [self::line(1200, 7680, 1000.02), self::line(1200, 7700, 1000.02, 10)]], 350.01, [7680 => 1862.57, 7700 => 745.00]],
            'the same as a credit note ' => [[1 => [self::line(1200, 7680, -1000.02), self::line(1200, 7700, -1000.02, 10)]], -350.01, [7680 => -1862.57, 7700 => -745.00]],
            'two rates on one VAT account' => [[1 => [self::line(1200, 7680, 1000.02), self::line(1210, 7680, 1000.02, 10)]], 350.01, [7680 => 2607.57]],
            'two projects' => [[1 => [self::line(1200, 7680, 1000.02)], 2 => [self::line(1200, 7680, 1000.02)]], 500.01, [7680 => 3725.07]],
        ];
    }

    /**
     * @param array<int, array<int, array<string, mixed>>> $linesPerProject
     * @param array<int, float> $expectedPerVatAccount
     */
    #[DataProvider('multiGroupInvoices')]
    public function testInvoiceVatIsSplitWithoutExtraOre(array $linesPerProject, float $invoiceVat, array $expectedPerVatAccount): void
    {
        $allocation = self::allocate($linesPerProject, $invoiceVat, 745);
        self::assertNotNull($allocation);

        $perVatAccount = [];
        foreach ($linesPerProject as $p => $lines) {
            foreach (salesPostingGroupLines($lines) as $y => $group) {
                $perVatAccount[$group['vat_account']] = ($perVatAccount[$group['vat_account']] ?? 0) + $allocation[$p][$y];
            }
        }
        foreach ($expectedPerVatAccount as $vatAccount => $expected) {
            self::assertEqualsWithDelta($expected, $perVatAccount[$vatAccount] ?? 0, 0.00001, "VAT account $vatAccount");
        }
        self::assertEqualsWithDelta(afrund($invoiceVat * 7.45, 2), array_sum($perVatAccount), 0.00001, 'total is the converted invoice VAT');
    }

    /** #657 refused such an invoice; here bogfor_nu() posts the lines' VAT as before and the pre-flight check decides. */
    public function testAMaterialVatDifferenceIsNotRedistributed(): void
    {
        $projects = [1 => [self::line(1200, 7680, 1000.02)], 2 => [self::line(1200, 7680, 1000.02)]];

        self::assertNull(self::allocate($projects, 510, 745));
        self::assertNull(self::allocate([1 => [self::line(1200, 0, 100, 0)]], 25, 745), 'invoice VAT without any VAT on the lines');
        self::assertSame([1 => [1 => 0]], self::allocate([1 => [self::line(1200, 0, 100, 0)]], 0, 745), 'no VAT at all');
    }

    /**
     * Review (Hugin, risk 1): lines with VAT account 0 get their revenue account's VAT account, as bogfor_nu() posts
     * them, before the VAT is rounded per VAT account. Without it both shared one bucket: 1862.55 + 745.02.
     */
    public function testLinesWithoutAVatAccountAreSplitPerTheVatAccountTheyPostOn(): void
    {
        $groups = [1 => salesPostingGroupLines([self::line(1010, 0, 1000.02), self::line(1200, 0, 1000.02, 10)])];
        $asked = [];
        $vatAccountOf = function (string $account) use (&$asked) {
            $asked[] = $account;
            return ['1010' => '7680', '1200' => '7700'][$account];
        };

        self::assertEqualsWithDelta([1 => [1 => 1862.57, 2 => 745.00]], salesPostingVatAllocations($groups, 350.01, 745, $vatAccountOf), 0.00001);
        self::assertSame(['1010', '1200'], $asked, 'each revenue account is looked up once');
        self::assertEqualsWithDelta([1 => [1 => 1862.55, 2 => 745.02]], salesPostingVatAllocations($groups, 350.01, 745), 0.00001, 'without the lookup');

        $asked = [];
        $explicit = [1 => salesPostingGroupLines([self::line(1010, 7680, 1000.02), self::line(1200, 7700, 1000.02, 10)])];
        self::assertEqualsWithDelta([1 => [1 => 1862.57, 2 => 745.00]], salesPostingVatAllocations($explicit, 350.01, 745, $vatAccountOf), 0.00001);
        self::assertSame([], $asked, 'a line with its own VAT account is not looked up');
    }

    /**
     * Review (Hugin, risk 3): on a mixed-rate order the invoice VAT is the lines' VAT each rounded to 2 decimals
     * (momsupdat() leaves it so), up to 0.005 from the 3-decimal line VAT bogfor_nu() sums. 50 lines of 0.02 at 25%
     * carry 0.005 each: 0.25 on the lines, 0.50 on the invoice, which is within the tolerance and is allocated.
     * A header 0.02 further off is not rounding and is left to the control check, as before.
     */
    public function testTheToleranceIsWhatPerLineRoundingOfTheInvoiceVatCanGive(): void
    {
        $lines = array_fill(0, 50, self::line(1010, 7680, 0.02));
        $groups = [1 => salesPostingGroupLines($lines)];

        self::assertEqualsWithDelta(0.25, $groups[1][1]['linjemoms'], 0.000001);
        self::assertEqualsWithDelta([1 => [1 => 3.73]], salesPostingVatAllocations($groups, 0.50, 745), 0.00001);
        self::assertNull(salesPostingVatAllocations($groups, 0.52, 745));
    }

    /**
     * CodeRabbit: a line's VAT is on its billed part (procent), as momsupdat() computes ordrer.moms. A line billed at
     * 0% adds neither net nor VAT, so its group is not posted; before, its full VAT made a VAT-only group.
     */
    public function testVatIsOnTheBilledPartOfTheLine(): void
    {
        $groups = salesPostingGroupLines([
            self::line(1010, 7680, 100, 25, 1, ['procent' => '100']),
            self::line(1200, 7680, 100, 25, 1, ['procent' => '0']),
            self::line(1050, 7680, 200, 25, 1, ['procent' => '50']),
            self::line(1300, 7680, 100, 25, 1, ['procent' => '']),
        ]);

        self::assertEqualsWithDelta([100, 0, 100, 100], array_column($groups, 'pris'), 0.000001);
        self::assertEqualsWithDelta([25, 0, 25, 25], array_column($groups, 'linjemoms'), 0.000001);
    }

    /**
     * CodeRabbit: four lines of 6.254 EUR VAT on one account and 0.001 on another, invoice VAT 25.00. The two øre
     * taken off must not make the second account's share negative (it was 25.01 and -0.01 EUR, -0.07 DKK).
     */
    public function testAnOreIsNeverAllocatedAcrossZero(): void
    {
        self::assertEqualsWithDelta(['a' => 25.00, 'b' => 0.00], salesPostingAllocateCents(['a' => 25.016, 'b' => 0.001], 25.00), 0.000001);
        self::assertEqualsWithDelta(['a' => -25.00, 'b' => 0.00], salesPostingAllocateCents(['a' => -25.016, 'b' => -0.001], -25.00), 0.000001);
        self::assertNull(salesPostingAllocateCents(['a' => 0.004, 'b' => 0.003], -0.01), 'only a share taken across zero could take it');

        $lines = array_fill(0, 4, self::line(1010, 7680, 25.016));
        $lines[] = self::line(1200, 7700, 0.004);
        $allocation = salesPostingVatAllocations([1 => salesPostingGroupLines($lines)], 25.00, 745);
        self::assertEqualsWithDelta([1 => [1 => 186.25, 2 => 0.00]], $allocation, 0.000001);

        // Review (CodeRabbit r4737397630): two positive VAT groups of 0.004 and 0.003 EUR over five VAT lines against
        // an invoice VAT of -0.01 EUR. Only a share taken across zero could absorb the øre, so the VAT is not
        // allocated and the control check decides (before, the second group got -0.07 DKK).
        $lines = [
            self::line(1010, 7680, 0.008), self::line(1010, 7680, 0.008),
            self::line(1200, 7700, 0.004), self::line(1200, 7700, 0.004), self::line(1200, 7700, 0.004),
        ];
        $groups = salesPostingGroupLines($lines);
        self::assertEqualsWithDelta([0.004, 0.003], array_column($groups, 'linjemoms'), 0.000001);
        self::assertSame(5, array_sum(array_column($groups, 'vatLines')));
        self::assertNull(salesPostingVatAllocations([1 => $groups], -0.01, 745));
    }

    /**
     * Codex round 11: lines that carry no VAT on their billed part (billed at 0%, or priced 0) do not widen the
     * tolerance. One line of 100.00 at 25% against an invoice VAT of 25.25 is a real 0.25 difference: declined
     * with or without 50 unbilled lines on the same accounts. A tiny billed amount whose VAT rounds to 0 counts.
     */
    public function testLinesWithoutVatOnTheirBilledPartDoNotWidenTheTolerance(): void
    {
        $billed = self::line(1010, 7680, 100);
        self::assertNull(self::allocate([1 => [$billed]], 25.25, 745));

        $groups = salesPostingGroupLines(array_merge([$billed], array_fill(0, 50, self::line(1010, 7680, 100, 25, 1, ['procent' => '0']))));
        self::assertSame(1, $groups[1]['vatLines']);
        self::assertNull(salesPostingVatAllocations([1 => $groups], 25.25, 745));

        $groups = salesPostingGroupLines(array_merge([$billed], array_fill(0, 50, self::line(1010, 7680, 0))));
        self::assertSame(1, $groups[1]['vatLines'], 'a line priced 0 carries no VAT');

        $groups = salesPostingGroupLines([$billed, self::line(1010, 7680, 0.001)]);
        self::assertSame(2, $groups[1]['vatLines'], 'a tiny billed amount still counts');

        // Codex round 12: PostgreSQL returns a zero rate as '0.000' (true in PHP) with momsfri blank
        $zeroRate = [];
        for ($n = 0; $n < 25; $n++) {
            $zeroRate[] = self::line(1010, 7680, 1, 25, 1, ['momssats' => '0.000', 'momsfri' => '']);
            $zeroRate[] = self::line(1010, 7680, -1, 25, 1, ['momssats' => '0.000', 'momsfri' => '']);
        }
        $groups = salesPostingGroupLines(array_merge([$billed], $zeroRate));
        self::assertSame(1, $groups[1]['vatLines'], 'a zero rate read as 0.000 carries no VAT');
        self::assertEqualsWithDelta(25, $groups[1]['linjemoms'], 0.000001);
        self::assertNull(salesPostingVatAllocations([1 => $groups], 25.25, 745));
    }

    /**
     * Review (Hugin): a VAT account whose groups net to 0 (25.00 on 1010 and -25.00 on 1200, both on 7680) takes no
     * øre. The invoice VAT of 0.02 EUR against 0.006 on 7700 goes to 7700 only; before, the 7680 bucket (remainder 0)
     * beat 7700 (remainder -0.4) and got a phantom 0.01.
     */
    public function testAnOreIsNeverAllocatedToAnAmountOfZero(): void
    {
        self::assertEqualsWithDelta(['a' => 0.0, 'b' => 0.02], salesPostingAllocateCents(['a' => 0.0, 'b' => 0.006], 0.02), 0.000001);
        self::assertEqualsWithDelta(['a' => 0.0, 'b' => -0.02], salesPostingAllocateCents(['a' => 0.0, 'b' => -0.006], -0.02), 0.000001);
        self::assertNull(salesPostingAllocateCents(['a' => 0.0], 0.01), 'only the amount of 0 could take the øre');

        $groups = salesPostingGroupLines([
            self::line(1010, 7680, 100),
            self::line(1200, 7680, -100),
            self::line(1100, 7700, 0.06, 10),
        ]);
        self::assertSame(3, array_sum(array_column($groups, 'vatLines')));
        self::assertEqualsWithDelta([1 => [1 => 186.25, 2 => -186.25, 3 => 0.15]], salesPostingVatAllocations([1 => $groups], 0.02, 745), 0.000001);
    }

    /**
     * Review (Hugin): salesPostingSqlText() on MySQL/MariaDB, for $db_type 'mysqli' and 'mysql' (db_connect() opens a
     * mysqli connection for both). The server reads the text with its bytes unchanged (a latin1 'Å1' too), with quotes
     * and backslashes escaped and a NUL dropped. Needs a MySQL/MariaDB server: CI has none, so this test is on the
     * skip allowlist in tools/ci/check-skips.php and runs where SALDI_TEST_MYSQL_SOCKET is set.
     */
    public function testSqlTextOnMysqlKeepsTheBytesAndEscapesQuotes(): void
    {
        $socket = getenv('SALDI_TEST_MYSQL_SOCKET');
        if (!extension_loaded('mysqli') || $socket === false || $socket === '') {
            self::markTestSkipped('needs the mysqli extension and SALDI_TEST_MYSQL_SOCKET (a MySQL/MariaDB test server)');
        }
        $user = getenv('SALDI_TEST_MYSQL_USER') ?: 'root';
        $password = getenv('SALDI_TEST_MYSQL_PASS') ?: '';
        $db = new mysqli('localhost', $user, $password, '', 0, $socket);
        $saved = [$GLOBALS['connection'] ?? null, $GLOBALS['db_type'] ?? null];
        try {
            $GLOBALS['connection'] = $db;
            foreach (['mysqli', 'mysql'] as $type) {
                $GLOBALS['db_type'] = $type;
                foreach (['utf8mb4' => "O'Brien \\ \"\u{00C5}\"", 'latin1' => "\xC5" . "1 O'Brien"] as $charset => $text) {
                    self::assertTrue($db->set_charset($charset));
                    $result = $db->query("SELECT HEX('" . salesPostingSqlText($text . "\0") . "') AS h");
                    self::assertNotFalse($result, "$type, $charset: " . $db->error);
                    self::assertSame(strtoupper(bin2hex($text)), $result->fetch_assoc()['h'], "$type, $charset");
                }
            }
        } finally {
            [$GLOBALS['connection'], $GLOBALS['db_type']] = $saved;
            $db->close();
        }
    }

    /**
     * Codex round 23: on MySQL/MariaDB the project codes are sorted by the connection's collation, then by bytes, then
     * by position. Runs where SALDI_TEST_MYSQL_SOCKET is set (on the CI skip allowlist, like the test above).
     */
    public function testProjectOrderSqlOnMysql(): void
    {
        $socket = getenv('SALDI_TEST_MYSQL_SOCKET');
        if (!extension_loaded('mysqli') || $socket === false || $socket === '') {
            self::markTestSkipped('needs the mysqli extension and SALDI_TEST_MYSQL_SOCKET (a MySQL/MariaDB test server)');
        }
        $db = new mysqli('localhost', getenv('SALDI_TEST_MYSQL_USER') ?: 'root', getenv('SALDI_TEST_MYSQL_PASS') ?: '', '', 0, $socket);
        $saved = [$GLOBALS['connection'] ?? null, $GLOBALS['db_type'] ?? null];
        try {
            $GLOBALS['connection'] = $db;
            $GLOBALS['db_type'] = 'mysqli';
            self::assertTrue($db->set_charset('utf8mb4'));
            $projects = ['b', "O'B", 'B', '', 'a', 'A'];
            $result = $db->query(salesPostingProjectOrderSql($projects, 'mysqli'));
            self::assertNotFalse($result, $db->error);
            $sorted = [];
            while ($row = $result->fetch_assoc()) {
                $sorted[] = $projects[(int)$row['pos']];
            }
            // the connection's case-insensitive collation puts a/A before b/B; bytes break the ties (A before a)
            self::assertSame(['', 'A', 'a', 'B', 'b', "O'B"], $sorted);
        } finally {
            [$GLOBALS['connection'], $GLOBALS['db_type']] = $saved;
            $db->close();
        }
    }

    public function testAllocateCentsKeepsTheTotal(): void
    {
        self::assertSame(['a' => 0.34, 'b' => 0.33, 'c' => 0.33], salesPostingAllocateCents(['a' => 1 / 3, 'b' => 1 / 3, 'c' => 1 / 3], 1.00));
        self::assertSame(['a' => -0.34, 'b' => -0.33, 'c' => -0.33], salesPostingAllocateCents(['a' => -1 / 3, 'b' => -1 / 3, 'c' => -1 / 3], -1.00));
        self::assertSame([], salesPostingAllocateCents([], 0));
    }
}
