<?php
// tests/characterization/debitor/CreditNotePaymentSignTest.test.php
//
// SST-1018: with Brug samlet pris (POS/2 box12) felt_2 and felt_4 on an order are the two payment amounts. Kredit on a
// posted order inserted the credit note with the order's positive amounts, because the sign change in debitor/ordre.php
// ran only after the insert. On a cash-paid order the credit note got cash +3.999, the page computed the card amount as
// the total minus that (-7.998), and Kreditér booked both, since they add up to the total.
// The helper in debitor/orderIncludes/orderPayment.php is tested here, the page is checked to call it before the
// credit note is inserted, and the unchanged payment check is checked to let mixed refunds that add up through.
//
// History:
// 20261117 CL/MMR SST-1018 Created.
// 20261130 CL/MMR SST-1018 The sum check runs the real afrund() from includes/std_func.php in its own process, with the 0,00495 boundary.
//                 The Kred check needs both fields turned, and the account-card fallback is checked to turn its copied fields too (CodeRabbit).
// 20261203 CL/MMR SST-1018 The account-card fallback is checked to leave a credit note's turned payments alone (Saul).
//                 Its copy of Ekstrafelt 2 and 4 is lifted from debitor/ordre.php and run for a credit note and another order, with equal and different labels.
// 20261203 LOE SST-967 The snippet is lifted up to the guard's own closing brace, so the branch's one-level-out structure reads; no fixed three-tab indent.

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class CreditNotePaymentSignTest extends TestCase
{
    private const HELPER = __DIR__ . '/../../../debitor/orderIncludes/orderPayment.php';
    private const ORDRE = __DIR__ . '/../../../debitor/ordre.php';
    private const STD_FUNC = __DIR__ . '/../../../includes/std_func.php';
    private const FALLBACK_GUARD = "if (!(\$creditNotePaymentsTurned ?? false)) {";

    public static function setUpBeforeClass(): void
    {
        require_once self::HELPER;
    }

    /** @return array<string, array{mixed, mixed}> amount on the credited order, amount on the credit note */
    public static function creditedPayments(): array
    {
        return [
            'cash from usdecimal()'          => [3999.0, -3999.0],
            'card as stored text'            => ['13999', -13999.0],
            'amount with øre'                => [1457.28, -1457.28],
            'negative amount (change given)' => [-1.0, 1.0],
            'zero from usdecimal()'          => ['0.00', '0.00'],
            'zero as number'                 => [0, 0],
            'empty field'                    => ['', ''],
            'text in the field'              => ['Kontant', 'Kontant'],
        ];
    }

    #[DataProvider('creditedPayments')]
    public function testACreditNotePaysBackWhatTheOrderTookIn(mixed $order, mixed $creditNote): void
    {
        self::assertSame($creditNote, credit_note_payment_amount($order));
    }

    /**
     * The payment sum check before Fakturér/Kreditér is unchanged: afrund($sum + $r['moms'] - ($felt_2 + $felt_4), 2)
     * flags only payments that do not add up to the total. Mixed refunds that add up (a smaller card payment taken
     * while a larger cash amount is paid back, as used in real credit notes) are not flagged by it.
     * Only this predicate is covered. Whether the page then posts also depends on the Konto branch just above it
     * (felt_1 Konto with betalingsbet Kontant or Kreditkort turns $b_submit into Gem), which is not covered here.
     *
     * @return array<string, array{mixed, mixed, float, string, bool}> felt_2, felt_4, sum, moms, stopped
     */
    public static function paymentChecks(): array
    {
        return [
            'mixed refund, card +1 / cash -1.000'          => [1.0, -1000.0, -799.2, '-199.800', false],
            'mixed refund, card +5.249,20 / cash -5.599,20' => [5249.2, -5599.2, -280.0, '-70.000', false],
            'mixed refund, card +200,20 / cash -1.000'     => [200.2, -1000.0, -639.84, '-159.960', false],
            'mixed refund, card +0,09 / cash -799,99'      => [0.09, -799.99, -639.92, '-159.980', false],
            'cash refund after the fix'                    => ['0.00', -3999.0, -3199.2, '-799.800', false],
            'amounts do not add up'                        => [-1000.0, -1000.0, -3199.2, '-799.800', true],
            'sale that adds up'                            => [699.0, 1000.0, 1359.2, '339.800', false],
            'difference +0,00495 rounds to 0,01'           => [0.0, -100.0, -80.0, '-19.99505', true],
            'difference -0,00495 rounds to -0,01'          => [0.0, -100.0, -80.0, '-20.00495', true],
        ];
    }

    /** Runs in its own process, so afrund() is the one in includes/std_func.php and not a stub from another test. */
    #[DataProvider('paymentChecks')]
    #[RunInSeparateProcess]
    public function testThePaymentSumCheckFlagsOnlyPaymentsThatDoNotAddUp(mixed $felt_2, mixed $felt_4, float $sum, string $moms, bool $stop): void
    {
        require_once self::STD_FUNC;
        self::assertSame(realpath(self::STD_FUNC), (new ReflectionFunction('afrund'))->getFileName());
        $src = (string)file_get_contents(self::ORDRE);
        $condition = "afrund(\$sum + \$r['moms'] - (\$felt_2 + \$felt_4), 2)";
        self::pos($src, "if ($condition) {");
        $r = ['moms' => $moms];
        $stopped = (bool)eval("return $condition;");
        self::assertSame($stop, $stopped);
    }

    public function testKreditTurnsThePaymentsBeforeTheCreditNoteIsInserted(): void
    {
        $src = (string)file_get_contents(self::ORDRE);
        $kred = self::pos($src, "\$kred_ord_id = \$id;\n\t\t\t\$id = '';");
        $turn = self::pos($src, "\$felt_2 = credit_note_payment_amount(\$felt_2);\n\t\t\t\$felt_4 = credit_note_payment_amount(\$felt_4);\n\t\t\t\$creditNotePaymentsTurned = true;");
        $insert = self::pos($src, '# Opretter ny ordre fra konto id');

        self::assertLessThan($turn, $kred, 'the payments are turned in the Kred setup');
        self::assertLessThan($insert, $turn, 'the payments are turned before the credit note is inserted');
        self::assertStringContainsString("if (\$vis_saet && !(\$creditNotePaymentsTurned ?? false)) {", $src, 'the later sign change does not turn them back');
        self::assertStringNotContainsString('$felt_4 *= -1;', $src);
    }

    public function testTheAccountCardFallbackLeavesTheCreditNotesPaymentsAlone(): void
    {
        $src = (string)file_get_contents(self::ORDRE);
        $fallback = self::pos($src, 'if ($kontonr && !$firmanavn) {');
        $guard = self::pos($src, self::FALLBACK_GUARD);
        $insert = self::pos($src, '# Opretter ny ordre fra konto id');

        self::assertLessThan($guard, $fallback, 'the guard is in the account-card fallback');
        self::assertLessThan($insert, $guard, 'the guard is before the credit note is inserted');
        self::assertSame(2, substr_count($src, '$felt_2 = credit_note_payment_amount($felt_2);'), 'turned in the Kred setup and the late Kopi/Kred block only');
        self::assertSame(2, substr_count($src, '$felt_4 = credit_note_payment_amount($felt_4);'), 'turned in the Kred setup and the late Kopi/Kred block only');
    }

    /**
     * The account-card fallback's copy of Ekstrafelt 2 and 4, lifted from debitor/ordre.php and run with the card's
     * values: a credit note keeps its turned payments, any other order gets the card's fields as before.
     *
     * @return array<string, array{bool, bool, mixed, mixed}> credit note, labels equal, expected felt_2, expected felt_4
     */
    public static function accountCardFallbacks(): array
    {
        return [
            'credit note, labels equal'       => [true, true, -699.0, -1000.0],
            'credit note, labels differ'      => [true, false, -699.0, -1000.0],
            'not a credit note, labels equal'  => [false, true, '250', 'Kontant'],
            'not a credit note, labels differ' => [false, false, '', ''],
        ];
    }

    #[DataProvider('accountCardFallbacks')]
    #[RunInSeparateProcess]
    public function testTheAccountCardFallbackKeepsTheCreditNotesTurnedPayments(bool $creditNote, bool $labelsEqual, mixed $felt2, mixed $felt4): void
    {
        $src = (string)file_get_contents(self::ORDRE);
        $start = self::pos($src, self::FALLBACK_GUARD);
        # SST-967: the block is lifted up to its own closing brace, not a fixed three-tab indent; the
        # branch moved the account-card fallback one level out of master's nesting.
        self::assertSame(1, preg_match('/\n[ \t]*\}\n/', $src, $close, PREG_OFFSET_CAPTURE, $start));
        $block = substr($src, $start, $close[0][1] + strlen($close[0][0]) - $start);
        self::assertStringContainsString("\$felt_2 = db_escape_string(\$row['felt_2'])", $block);
        self::assertStringContainsString("\$felt_4 = db_escape_string(\$row['felt_4'])", $block);

        $GLOBALS['sst1018LabelsEqual'] = $labelsEqual;
        eval('function findtekst($tekst, $sprog) { return $GLOBALS["sst1018LabelsEqual"] ? "Betaling" : (string)$tekst; }');
        eval('function db_escape_string($text) { return $text; }');
        $sprog_id = 1;
        $row = ['felt_2' => '250', 'felt_4' => 'Kontant'];
        $felt_2 = -699.0;
        $felt_4 = -1000.0;
        if ($creditNote) {
            $creditNotePaymentsTurned = true;
        }
        eval($block);

        self::assertSame($felt2, $felt_2);
        self::assertSame($felt4, $felt_4);
    }

    /** Position of the one occurrence of $needle in debitor/ordre.php. */
    private static function pos(string $src, string $needle): int
    {
        self::assertSame(1, substr_count($src, $needle), "expected one occurrence of: $needle");
        return (int)strpos($src, $needle);
    }
}
