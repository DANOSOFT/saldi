<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * SST-913: a booking is invoiced for exactly the amount its payment link charged, and no payment link is handed out for
 * an order that could be paid but not invoiced.
 * Codex round 9: a link made from an older, unrounded header charged 140.72 while the invoice came to 140.71; and
 * without an øre-difference account a paid booking of 125.08 kr. less 10 % could not be invoiced.
 *
 * The database layer is a double: db_select() answers the rows queued for the first matching query fragment.
 *
 * History:
 * 20261203 CL/MMR Created (SST-913, Codex round 9).
 */
#[RunTestsInSeparateProcesses]
final class bookingPaymentAmount extends TestCase
{
    /**
     * @param array<string, list<array<string, mixed>>> $rows  Rows per query fragment; the first fragment found in a query answers it.
     */
    private static function boot(array $rows): void
    {
        $GLOBALS['__sql'] = [];
        $GLOBALS['__rows'] = $rows;
        eval('
            function db_escape_string($s) { return addslashes((string) $s); }
            function db_select($q, $where = "") {
                $GLOBALS["__sql"][] = $q;
                foreach ($GLOBALS["__rows"] as $fragment => $rows) {
                    if (strpos($q, $fragment) !== false) {
                        return new ArrayIterator($rows);
                    }
                }
                return new ArrayIterator(array());
            }
            function db_modify($q, $where = "") { $GLOBALS["__sql"][] = $q; return true; }
            function db_fetch_array($it) {
                if (!$it instanceof ArrayIterator || !$it->valid()) {
                    return false;
                }
                $r = $it->current();
                $it->next();
                return $r;
            }
        ');
        require_once __DIR__ . '/../../includes/std_func.php';
        require_once __DIR__ . '/../../includes/vibrantPayment.php';
    }

    /** One booking item line as CreateOrder() writes it, plus the zero-price text line without an account. */
    private static function lines(float $price, float $discount, string $discountType, float $vatRate): array
    {
        return [
            ['antal' => '1', 'pris' => (string) $price, 'rabat' => (string) $discount, 'rabatart' => $discountType, 'procent' => '100',
                'momssats' => (string) $vatRate, 'momsfri' => $vatRate ? '' : 'on', 'bogf_konto' => '1010'],
        ];
    }

    public function testThePaymentAmountIsTheHeaderInOere(): void
    {
        self::boot([]);
        $this->assertSame(14071, booking_payment_amount('112.57', '28.14'));
        $this->assertSame(14072, booking_payment_amount('112.572', '28.143'), 'an unrounded header as an older link charged it');
        $this->assertSame(12500, booking_payment_amount('125', '0'));
    }

    public function testAnOreDifferenceIsFoundForTheRound9Booking(): void
    {
        // 125.08 kr. less 10 %: lines 112.572 + 28.143 = 140.715, header 112.57 + 28.14 = 140.71
        self::boot([
            'FROM ordrer WHERE' => [['sum' => '112.57', 'moms' => '28.14']],
            'FROM ordrelinjer' => self::lines(125.08, 10, 'percent', 25),
        ]);
        $this->assertTrue(booking_needs_rounding_posting(7));
    }

    /** @return array<string, array{float, float, string, float, string, string}> */
    public static function postableOrders(): array
    {
        return [
            '125 kr., 25 % VAT' => [125, 0, '', 25, '125', '31.25'],
            '125 kr. less 10 %' => [125, 10, 'percent', 25, '112.5', '28.13'],
            '125 kr. less 10 kr.' => [125, 10, 'amount', 25, '115', '28.75'],
            '125 kr. VAT-free' => [125, 0, '', 0, '125', '0'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('postableOrders')]
    public function testOrdinaryBookingsPostWithoutAnOreDifference(float $price, float $discount, string $type, float $vat, string $sum, string $moms): void
    {
        self::boot([
            'FROM ordrer WHERE' => [['sum' => $sum, 'moms' => $moms]],
            'FROM ordrelinjer' => self::lines($price, $discount, $type, $vat),
        ]);
        $this->assertFalse(booking_needs_rounding_posting(7));
    }

    public function testOnlyLinesWithAnAccountArePosted(): void
    {
        self::boot([
            'FROM ordrer WHERE' => [['sum' => '125', 'moms' => '31.25']],
            'FROM ordrelinjer' => self::lines(125, 0, '', 25),
        ]);
        booking_needs_rounding_posting(7);
        $lineQuery = array_values(array_filter($GLOBALS['__sql'], static fn ($q) => strpos($q, 'FROM ordrelinjer') !== false));
        $this->assertStringContainsString('posnr >= 0 AND bogf_konto > 0', $lineQuery[0], 'as bogfor_nu() selects the lines it posts');
    }

    public function testAMissingOrderNeedsNoOreDifference(): void
    {
        self::boot([]);
        $this->assertFalse(booking_needs_rounding_posting(7));
    }

    public function testTheOreDifferenceAccountMustExistInTheFiscalYear(): void
    {
        self::boot([
            "art = 'OreDif'" => [['box2' => '2030']],
            'FROM kontoplan' => [['id' => '55']],
        ]);
        $this->assertTrue(booking_rounding_account_ready(3));
        $kontoplan = array_values(array_filter($GLOBALS['__sql'], static fn ($q) => strpos($q, 'FROM kontoplan') !== false));
        $this->assertStringContainsString("kontotype = 'D' AND kontonr = '2030' AND regnskabsaar = '3'", $kontoplan[0]);
    }

    public function testNoOreDifferenceAccountIsNotReady(): void
    {
        self::boot(['FROM kontoplan' => [['id' => '55']]]);
        $this->assertFalse(booking_rounding_account_ready(3), 'no OreDif row');
    }

    public function testAnOreDifferenceAccountMissingFromTheChartIsNotReady(): void
    {
        self::boot(["art = 'OreDif'" => [['box2' => '2030']]]);
        $this->assertFalse(booking_rounding_account_ready(3));
    }

    public function testWithoutAFiscalYearTheAccountIsNotReady(): void
    {
        self::boot([
            "art = 'OreDif'" => [['box2' => '2030']],
            'FROM kontoplan' => [['id' => '55']],
        ]);
        $this->assertFalse(booking_rounding_account_ready(0));
    }

    public function testTheFiscalYearIsTheOneHoldingThisMonth(): void
    {
        $year = (int) date('Y');
        self::boot([
            "art = 'RA'" => [
                ['box1' => '1', 'box2' => (string) ($year - 1), 'box3' => '12', 'box4' => (string) ($year - 1), 'kodenr' => '6'],
                ['box1' => '1', 'box2' => (string) $year, 'box3' => '12', 'box4' => (string) $year, 'kodenr' => '7'],
                ['box1' => '1', 'box2' => (string) ($year + 1), 'box3' => '12', 'box4' => (string) ($year + 1), 'kodenr' => '8'],
            ],
        ]);
        $this->assertSame(7, booking_fiscal_year());
    }

    public function testNoFiscalYearGivesZero(): void
    {
        self::boot([]);
        $this->assertSame(0, booking_fiscal_year());
    }

    public function testAnInvoiceForAnotherAmountThanThePaidOneIsNotPosted(): void
    {
        // momsupdat() rounds the round-8 header 112.572 + 28.143 (link 14072) to 112.57 + 28.14
        self::boot(['FROM ordrer WHERE' => [['sum' => '112.57', 'moms' => '28.14']]]);
        eval('function momsupdat($id) { $GLOBALS["__momsupdat"] = $id; return "OK"; }');
        $svar = booking_invoice_matches_payment(7, '112.572', '28.143');
        $this->assertSame(7, $GLOBALS['__momsupdat'], 'the header is set as the invoice posts it');
        $this->assertSame('Error in amount: the invoice (140.71) is not the paid amount (140.72)', $svar);
    }

    public function testAnInvoiceForThePaidAmountIsPosted(): void
    {
        self::boot(['FROM ordrer WHERE' => [['sum' => '112.57', 'moms' => '28.14']]]);
        eval('function momsupdat($id) { return "OK"; }');
        $this->assertSame('OK', booking_invoice_matches_payment(7, '112.57', '28.14'));
    }

    public function testAFailedMomsupdatIsAFailedInvoice(): void
    {
        self::boot(['FROM ordrer WHERE' => [['sum' => '112.57', 'moms' => '28.14']]]);
        eval('function momsupdat($id) { return "Database write failed while updating moms for order $id"; }');
        $this->assertSame('Database write failed while updating moms for order 7', booking_invoice_matches_payment(7, '112.57', '28.14'));
    }
}
