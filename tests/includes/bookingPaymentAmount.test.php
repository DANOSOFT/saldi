<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * SST-913: a booking is invoiced for exactly the amount its payment link charged (stored with the binding), and no payment link is handed out for
 * an order that could be paid but not invoiced.
 * Codex round 9: a link made from an older, unrounded header charged 140.72 while the invoice came to 140.71; and
 * without an øre-difference account a paid booking of 125.08 kr. less 10 % could not be invoiced.
 *
 * The database layer is a double: db_select() answers the rows queued for the first matching query fragment.
 *
 * History:
 * 20261203 CL/MMR Created (SST-913, Codex round 9).
 * 20261203 CL/MMR Codex round 10: the paid amount is the one stored with the payment binding; an order changed after the link is not invoiced.
 * 20261203 CL/MMR Codex round 11: an order switched from DKK to another currency is not invoiced.
 * 20261203 CL/MMR Codex round 12: booking_currency_error(): an order not in DKK gets no payment link either.
 * 20261203 CL/MMR Codex round 20: the rounding check groups lines per project and posnr as bogfor_nu() does.
 * 20261203 CL/MMR Codex round 21: booking_posting_check(): lines without a position are not posted; such an order is unbalanced.
 * 20261203 CL/MMR Codex round 22: booking_invoice_preview(): the amount momsupdat() gives, inside a rolled-back transaction.
 * 20261203 CL/MMR Codex round 23: the server log goes to a temp file, and a failed preview's logged momsupdat() answer is checked.
 * 20261203 CL/MMR Codex round 24: booking_header_matches_lines() cases; an order invoicing would refuse gets no preview and momsupdat() never runs.
 * 20261203 CL/MMR Codex round 25: the helpers read through booking_query_quiet() (a double here); a failed read is answered, not printed.
 * 20261204 CL/MMR Codex round 27: the preview locks the order before its checks, and takes charge and currency from the locked header.
 * 20261204 CL/MMR Codex round 30: a later line on the same account with another VAT account is not posted; the posting engine's dry run decides.
 * 20261204 CL/MMR Codex round 31: a project with a quote cannot be posted; an unreadable base currency makes the posting check fail.
 * 20261204 CL/MMR Codex round 32: a project with a backslash is posted as it is.
 * 20261204 CL/MMR Codex round 46: an order dated in a closed VAT period gets period_error and no momsupdat(); open, no table, no date or an unreadable period.
 * 20261210 CL/MMR SST-913 Review (CodeRabbit, PR #971): the header check applies a line's invoice percentage (procent), also 0; an unset one counts in full.
 * 20261217 CL/MMR SST-913 Review (PR #971): the preview sets its lock timeout before the locks; a surcharge or a base currency other than DKK gives no link, and a surcharge is not invoiced.
 */
#[RunTestsInSeparateProcesses]
final class bookingPaymentAmount extends TestCase
{
    /**
     * @param array<string, list<array<string, mixed>>> $rows  Rows per query fragment; the first fragment found in a query answers it.
     * @param list<string> $failing  Query fragments whose booking_query_quiet() read fails (logged, false), as on a lock timeout.
     */
    private static function boot(array $rows, array $failing = []): void
    {
        $GLOBALS['__sql'] = [];
        $GLOBALS['__rows'] = $rows;
        $GLOBALS['__failing'] = $failing;
        eval('
            function booking_query_quiet($q) {
                foreach ($GLOBALS["__failing"] as $fragment) {
                    if (strpos($q, $fragment) !== false) {
                        $GLOBALS["__sql"][] = "failed:" . $q;
                        return false;
                    }
                }
                return db_select($q);
            }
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
        ini_set('error_log', sys_get_temp_dir() . '/bookingPaymentAmount-' . getmypid() . '.log');
    }

    /** One booking item line as CreateOrder() writes it, plus the zero-price text line without an account. */
    private static function lines(float $price, float $discount, string $discountType, float $vatRate): array
    {
        return [
            ['antal' => '1', 'pris' => (string) $price, 'rabat' => (string) $discount, 'rabatart' => $discountType, 'procent' => '100',
                'momssats' => (string) $vatRate, 'momsfri' => $vatRate ? '' : 'on', 'bogf_konto' => '1010', 'posnr' => '1', 'vare_id' => '3', 'projekt' => ''],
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
        $this->assertSame('rounding', booking_posting_check(7));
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
        $this->assertSame('ok', booking_posting_check(7));
    }

    /** One order line with its own quantity, project, account and position (posnr). */
    private static function line(float $price, float $quantity, string $project, string $account, ?int $posnr = 1, ?string $vatAccount = null): array
    {
        return ['antal' => (string) $quantity, 'pris' => (string) $price, 'rabat' => '0', 'rabatart' => '', 'procent' => '100',
            'momssats' => '25', 'momsfri' => '', 'bogf_konto' => $account, 'vat_account' => $vatAccount,
            'posnr' => $posnr === null ? null : (string) $posnr, 'vare_id' => '3', 'projekt' => $project];
    }

    public function testALaterLineOnTheSameAccountWithAnotherVatAccountIsNotPosted(): void
    {
        // Codex round 30: bogfor_nu() gives an account's group the VAT account of its first line and leaves out a later
        // line on that account with another VAT account, so 100 + 25 on account 1010 with VAT accounts 0 and 2020 posts 100
        self::boot([
            'FROM ordrer WHERE' => [['sum' => '125', 'moms' => '31.25']],
            'FROM ordrelinjer' => [self::line(100, 1, '', '1010', 1, '0'), self::line(25, 1, '', '1010', 1, '2020')],
        ]);
        $this->assertSame('unbalanced', booking_posting_check(7));
    }

    public function testLinesOnTheSameAccountAndVatAccountArePostedTogether(): void
    {
        self::boot([
            'FROM ordrer WHERE' => [['sum' => '125', 'moms' => '31.25']],
            'FROM ordrelinjer' => [self::line(100, 1, '', '1010', 1, '2020'), self::line(25, 1, '', '1010', 1, '2020')],
        ]);
        $this->assertSame('ok', booking_posting_check(7));
    }

    public function testAProjectWithAQuoteCannotBePosted(): void
    {
        // Codex round 31: bogfor_nu() puts the project into its SQL unescaped, so such an order cannot be posted
        self::boot([
            'FROM ordrer WHERE' => [['sum' => '125', 'moms' => '31.25']],
            'FROM ordrelinjer' => [self::line(125, 1, "Hal 'B'", '1010')],
        ]);
        $this->assertSame('failed', booking_posting_check(7));
        $this->assertStringContainsString('order 7 has a project with a quote', (string) file_get_contents(ini_get('error_log')));
    }

    public function testAProjectWithABackslashIsPostedAsItIs(): void
    {
        // Codex round 32: a backslash is plain text in PostgreSQL's standard strings, so posting handles it
        self::boot([
            'FROM ordrer WHERE' => [['sum' => '125', 'moms' => '31.25']],
            'FROM ordrelinjer' => [self::line(125, 1, 'Hal\\B', '1010')],
        ]);
        $this->assertSame('ok', booking_posting_check(7));
    }

    public function testABaseCurrencyThatCannotBeReadMakesThePostingCheckFail(): void
    {
        self::boot([
            'FROM ordrer WHERE' => [['sum' => '125', 'moms' => '31.25']],
            'FROM ordrelinjer' => self::lines(125, 0, '', 25),
        ], ['FROM settings']);
        $GLOBALS['baseCurrency'] = null;
        eval('function transaktion($q) { $GLOBALS["__sql"][] = "transaktion:" . $q; }
              function momsupdat($id) { return "OK"; }
              function forkontrolPosteringsbalance($id, $headerTotal, $valuta, $valutakurs) { $GLOBALS["__forkontrol"] = true; return null; }');
        $this->assertSame('failed', ifset(booking_invoice_preview(7), 'posting'));
        $this->assertArrayNotHasKey('__forkontrol', $GLOBALS, 'the dry run is not asked without the base currency');
        $this->assertNull($GLOBALS['baseCurrency']);
    }

    /** @return array<string, array{float|null, string}> */
    public static function postingEngineAnswers(): array
    {
        return ['the engine reports a difference' => [31.25, 'unbalanced'], 'the engine finds it balanced' => [null, 'ok']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('postingEngineAnswers')]
    public function testThePostingEnginesOwnDryRunDecides(?float $difference, string $expected): void
    {
        self::boot([
            'FROM ordrer WHERE' => [['sum' => '125', 'moms' => '31.25']],
            'FROM ordrelinjer' => self::lines(125, 0, '', 25),
        ]);
        $GLOBALS['__difference'] = $difference;
        $GLOBALS['baseCurrency'] = null;
        eval('function transaktion($q) { $GLOBALS["__sql"][] = "transaktion:" . $q; }
              function momsupdat($id) { return "OK"; }
              function forkontrolPosteringsbalance($id, $headerTotal, $valuta, $valutakurs) {
                  $GLOBALS["__forkontrol"] = [$id, $headerTotal, $valuta, $valutakurs, $GLOBALS["baseCurrency"]];
                  return $GLOBALS["__difference"];
              }');
        $preview = booking_invoice_preview(7);
        $this->assertSame($expected, ifset($preview, 'posting'));
        $this->assertSame([7, 156.25, 'DKK', 100, 'DKK'], $GLOBALS['__forkontrol'], 'the momsupdat() header total, in DKK');
        $this->assertNull($GLOBALS['baseCurrency'], 'the base currency is put back');
    }

    public function testALineWithoutAnAccountIsNotPosted(): void
    {
        // bogfor_nu() skips a line with posnr >= 0 and no account; 0.01 on it would otherwise unbalance the totals
        self::boot([
            'FROM ordrer WHERE' => [['sum' => '125', 'moms' => '31.25']],
            'FROM ordrelinjer' => [self::line(125, 1, '', '1010'), self::line(0.013, 1, '', '0')],
        ]);
        $this->assertSame('ok', booking_posting_check(7));
    }

    public function testAnOrderSplitOverTwoProjectsIsPostedPerProject(): void
    {
        // Codex round 20: 125 kr. split into two half lines with their own projects posts 62.50 + 15.63 twice = 156.26
        self::boot([
            'FROM ordrer WHERE' => [['sum' => '125', 'moms' => '31.25']],
            'FROM ordrelinjer' => [self::line(125, 0.5, 'A', '1010'), self::line(125, 0.5, 'B', '1010')],
        ]);
        $this->assertSame('rounding', booking_posting_check(7));
    }

    public function testTheSameSplitInOneProjectIsPostedTogether(): void
    {
        self::boot([
            'FROM ordrer WHERE' => [['sum' => '125', 'moms' => '31.25']],
            'FROM ordrelinjer' => [self::line(125, 0.5, 'A', '1010'), self::line(125, 0.5, 'A', '1010')],
        ]);
        $this->assertSame('ok', booking_posting_check(7));
    }

    public function testLinesWithANegativePositionArePostedInTheirOwnGroup(): void
    {
        // bogfor_nu() posts the posnr < 0 lines after the others, as a group of their own
        self::boot([
            'FROM ordrer WHERE' => [['sum' => '125', 'moms' => '31.25']],
            'FROM ordrelinjer' => [self::line(125, 0.5, '', '1010'), self::line(125, 0.5, '', '1010', -1)],
        ]);
        $this->assertSame('rounding', booking_posting_check(7));
    }

    public function testLinesWithoutAPositionAreNotPostedSoTheOrderIsUnbalanced(): void
    {
        // Codex round 21: bogfor_nu() selects posnr >= 0 and posnr < 0, so SQL leaves NULL positions out of both groups
        self::boot([
            'FROM ordrer WHERE' => [['sum' => '125', 'moms' => '31.25']],
            'FROM ordrelinjer' => [self::line(125, 0.5, '', '1010', null), self::line(125, 0.5, '', '1010', null)],
        ]);
        $this->assertSame('unbalanced', booking_posting_check(7));
    }

    public function testAMixOfPositionedAndUnpositionedLinesIsUnbalanced(): void
    {
        self::boot([
            'FROM ordrer WHERE' => [['sum' => '125', 'moms' => '31.25']],
            'FROM ordrelinjer' => [self::line(125, 0.5, '', '1010'), self::line(125, 0.5, '', '1010', null)],
        ]);
        $this->assertSame('unbalanced', booking_posting_check(7));
    }

    public function testThePreviewUsesMomsupdatsHeaderAndRollsBack(): void
    {
        // Codex round 22: momsupdat() counts only posnr >= 0, so a link for the stored 156.25 would be invoiced at 78.13
        self::boot([
            'FROM ordrer WHERE' => [['sum' => '125', 'moms' => '31.25']],
            'FROM ordrelinjer' => [self::line(125, 0.5, '', '1010'), self::line(125, 0.5, '', '1010', -2)],
        ]);
        // momsupdat() sets the header from the posnr >= 0 half only
        eval('function transaktion($q) { $GLOBALS["__sql"][] = "transaktion:" . $q; }
              function momsupdat($id) {
                  $GLOBALS["__sql"][] = "momsupdat:" . $id;
                  $GLOBALS["__rows"]["FROM ordrer WHERE"] = [["sum" => "62.5", "moms" => "15.63"]];
                  return "OK";
              }');
        $preview = booking_invoice_preview(7);
        $this->assertSame(7813, ifset($preview, 'amount'), 'the amount the invoice would come to');
        $this->assertSame(15625, ifset($preview, 'charge'), 'the locked header, what the link would charge');
        $steps = array_values(array_filter($GLOBALS['__sql'], static fn ($q) => strpos($q, 'transaktion:') === 0 || strpos($q, 'momsupdat:') === 0));
        $this->assertSame(['transaktion:begin', 'momsupdat:7', 'transaktion:rollback'], $steps);
        $this->assertSame('transaktion:rollback', end($GLOBALS['__sql']), 'nothing momsupdat() wrote is kept');
    }

    public function testAFailedMomsupdatGivesNoPreviewAndRollsBack(): void
    {
        self::boot([
            'FROM ordrer WHERE' => [['sum' => '125', 'moms' => '31.25']],
            'FROM ordrelinjer' => self::lines(125, 0, '', 25),
        ]);
        eval('function transaktion($q) { $GLOBALS["__sql"][] = "transaktion:" . $q; }
              function momsupdat($id) { return "Database write failed while updating moms for order $id"; }');
        $this->assertNull(booking_invoice_preview(7));
        $this->assertSame('transaktion:rollback', end($GLOBALS['__sql']));
        $this->assertStringContainsString('momsupdat() for order 7 answered: Database write failed', (string) file_get_contents(ini_get('error_log')), 'logged on the server');
    }

    public function testAnOrderInvoicingWouldRefuseGetsNoPreview(): void
    {
        // Codex round 24: an item line at 0 % VAT under a 125 + 31.25 header; fakturer_ordre() refuses it before momsupdat()
        self::boot([
            'FROM ordrer WHERE' => [['sum' => '125', 'moms' => '31.25']],
            'FROM ordrelinjer' => self::lines(125, 0, '', 0),
        ]);
        eval('function transaktion($q) { $GLOBALS["__sql"][] = "transaktion:" . $q; }
              function momsupdat($id) { $GLOBALS["__sql"][] = "momsupdat:" . $id; return "OK"; }');
        $this->assertNull(booking_invoice_preview(7));
        $this->assertSame(['transaktion:begin', 'transaktion:rollback'], array_values(array_filter($GLOBALS['__sql'], static fn ($q) => strpos($q, 'transaktion:') === 0 || strpos($q, 'momsupdat:') === 0)), 'momsupdat() never runs');
        $this->assertStringContainsString('order 7 would not be invoiced: Error in amount (125+31.25) vs. item amount (125+0)', (string) file_get_contents(ini_get('error_log')));
    }

    /** @return array<string, array{list<array<string, mixed>>, string, string, string}> */
    public static function headersAndLines(): array
    {
        return [
            'matching' => [self::lines(125, 0, '', 25), '125', '31.25', 'OK'],
            'percent discount' => [self::lines(125, 10, 'percent', 25), '112.5', '28.13', 'OK'],
            'kroner discount per unit' => [self::lines(125, 10, 'amount', 25), '115', '28.75', 'OK'],
            'line VAT 0 under a VAT header' => [self::lines(125, 0, '', 0), '125', '31.25', 'Error in amount (125+31.25) vs. item amount (125+0)'],
            'header net off by more than 0.01' => [self::lines(125, 0, '', 25), '125.02', '31.25', 'Error in amount (125.02+31.25) vs. item amount (125+31.25)'],
            'a VAT-free line invoiced at 50 percent' => [self::withPercent(self::lines(200, 0, '', 0), '50'), '100', '0', 'OK'],
            'a line invoiced at 50 percent with VAT' => [self::withPercent(self::lines(200, 0, '', 25), '50'), '100', '25', 'OK'],
            'a line invoiced at 0 percent' => [self::withPercent(self::lines(200, 0, '', 25), '0'), '0', '0', 'OK'],
            'an unset percentage counts in full' => [self::withPercent(self::lines(200, 0, '', 25), null), '200', '50', 'OK'],
            'an empty percentage counts in full' => [self::withPercent(self::lines(200, 0, '', 25), ''), '200', '50', 'OK'],
            'the full price against a 50 percent line' => [self::withPercent(self::lines(200, 0, '', 0), '50'), '200', '0', 'Error in amount (200+0) vs. item amount (100+0)'],
        ];
    }

    /**
     * The same lines with another invoice percentage (ordrelinjer.procent).
     *
     * @param list<array<string, mixed>> $lines
     * @param string|null $percent
     * @return list<array<string, mixed>>
     */
    private static function withPercent(array $lines, ?string $percent): array
    {
        return array_map(static function (array $line) use ($percent): array {
            $line['procent'] = $percent;
            return $line;
        }, $lines);
    }

    /** @param list<array<string, mixed>> $lines */
    #[\PHPUnit\Framework\Attributes\DataProvider('headersAndLines')]
    public function testTheHeaderMustMatchItsItemLines(array $lines, string $sum, string $moms, string $expected): void
    {
        self::boot(['FROM ordrer WHERE' => [['sum' => $sum, 'moms' => $moms]], 'FROM ordrelinjer' => $lines]);
        $this->assertSame($expected, booking_header_matches_lines(7));
    }

    public function testThePreviewLocksTheOrderBeforeItChecksIt(): void
    {
        // Codex round 27: a change committed while the preview waits for its lock must be seen by the check
        self::boot([
            'FROM ordrer WHERE' => [['sum' => '125', 'moms' => '31.25']],
            'FROM ordrelinjer' => self::lines(125, 0, '', 25),
        ]);
        eval('function transaktion($q) { $GLOBALS["__sql"][] = "transaktion:" . $q; }
              function momsupdat($id) { $GLOBALS["__sql"][] = "momsupdat:" . $id; return "OK"; }');
        booking_invoice_preview(7);
        $sql = $GLOBALS['__sql'];
        $firstLock = array_search('SELECT id FROM ordrer WHERE id = 7 FOR UPDATE', $sql, true);
        $linesLock = array_search('SELECT id FROM ordrelinjer WHERE ordre_id = 7 FOR UPDATE', $sql, true);
        $check = array_search('SELECT antal, pris, rabat, rabatart, procent, momssats FROM ordrelinjer WHERE ordre_id = 7 AND vare_id > 0', $sql, true);
        $this->assertSame("SET LOCAL lock_timeout = '5s'", $sql[1], 'the lock wait is bounded first, inside the transaction');
        $this->assertSame([2, 3], [$firstLock, $linesLock], 'the locks come right after begin and the lock timeout');
        $this->assertGreaterThan($linesLock, $check, 'the header-vs-lines check reads the locked order');
    }

    public function testAnOrderInAnotherCurrencyGetsItsCurrencyErrorFromTheLockedHeader(): void
    {
        self::boot([
            'FROM ordrer WHERE' => [['sum' => '125', 'moms' => '31.25', 'valuta' => 'EUR']],
            'FROM ordrelinjer' => self::lines(125, 0, '', 25),
        ]);
        eval('function transaktion($q) { $GLOBALS["__sql"][] = "transaktion:" . $q; }
              function momsupdat($id) { $GLOBALS["__sql"][] = "momsupdat:" . $id; return "OK"; }');
        $preview = booking_invoice_preview(7);
        $this->assertSame(['charge' => 15625, 'currency_error' => 'the order is in EUR, the payment in DKK', 'period_error' => '', 'amount' => null, 'posting' => null], $preview);
        $this->assertNotContains('momsupdat:7', $GLOBALS['__sql'], 'momsupdat() is not run for it');
    }

    public function testALockNotHadInTimeGivesNoPreview(): void
    {
        // Review (PR #971): the lock timeout ends the wait; booking_query_quiet() logs it and answers false
        self::boot([
            'FROM ordrer WHERE' => [['sum' => '125', 'moms' => '31.25']],
            'FROM ordrelinjer' => self::lines(125, 0, '', 25),
        ], ['FROM ordrer WHERE id = 7 FOR UPDATE']);
        eval('function transaktion($q) { $GLOBALS["__sql"][] = "transaktion:" . $q; }
              function momsupdat($id) { $GLOBALS["__sql"][] = "momsupdat:" . $id; return "OK"; }');
        $this->assertNull(booking_invoice_preview(7));
        $this->assertNotContains('momsupdat:7', $GLOBALS['__sql']);
        $this->assertSame('transaktion:rollback', end($GLOBALS['__sql']));
    }

    /** @return array<string, array{array<string, string>, string|null, string}> */
    public static function ordersTheLinkCannotCharge(): array
    {
        return [
            'a percentage surcharge' => [['procenttillag' => '10'], 'DKK', 'the order has a percentage surcharge, which the payment does not include'],
            'a base currency other than DKK (api.php)' => [[], 'EUR', "the account's base currency is EUR, the payment in DKK"],
            'a base currency other than DKK (settings)' => [[], null, "the account's base currency is SEK, the payment in DKK"],
        ];
    }

    /**
     * @param array<string, string> $header
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('ordersTheLinkCannotCharge')]
    public function testAnOrderTheLinkCannotChargeGetsNoLink(array $header, ?string $baseCurrency, string $expected): void
    {
        // Review (PR #971): bogfor() adds the surcharge after the payment check; another base currency needs a rate the preview does not check
        self::boot([
            'FROM ordrer WHERE' => [array_merge(['sum' => '125', 'moms' => '31.25', 'valuta' => 'DKK'], $header)],
            'FROM ordrelinjer' => self::lines(125, 0, '', 25),
            'FROM settings' => [['var_value' => 'SEK']],
        ]);
        $GLOBALS['baseCurrency'] = $baseCurrency;
        eval('function transaktion($q) { $GLOBALS["__sql"][] = "transaktion:" . $q; }
              function momsupdat($id) { $GLOBALS["__sql"][] = "momsupdat:" . $id; return "OK"; }');
        $preview = booking_invoice_preview(7);
        $this->assertSame(['charge' => 15625, 'currency_error' => $expected, 'period_error' => '', 'amount' => null, 'posting' => null], $preview);
        $this->assertNotContains('momsupdat:7', $GLOBALS['__sql'], 'momsupdat() is not run for it');
    }

    public function testNoSurchargeAndADanishBaseCurrencyAreNoError(): void
    {
        self::boot(['FROM settings' => []]);
        $this->assertSame('', booking_surcharge_error(null));
        $this->assertSame('', booking_surcharge_error('0'));
        $this->assertSame('', booking_surcharge_error(0.0));
        $this->assertSame('', booking_base_currency_error('dkk'));
        $this->assertSame('', booking_base_currency_error(null), 'no setting is DKK, as api.php reads it');
    }

    public function testABaseCurrencyThatCannotBeReadIsNoAnswer(): void
    {
        self::boot([], ['FROM settings']);
        $this->assertNull(booking_base_currency_error(''));
    }

    public function testAnOrderDatedInAClosedVatPeriodGetsItsPeriodErrorAndNoMomsupdat(): void
    {
        // Codex round 46: fakturer_ordre() invoices on the order date and bogfor() refuses a closed VAT period
        self::boot([
            'FROM ordrer WHERE' => [['sum' => '125', 'moms' => '31.25', 'valuta' => 'DKK', 'ordredate' => '2026-11-20']],
            'FROM ordrelinjer' => self::lines(125, 0, '', 25),
            "to_regclass('moms_periode_luk')" => [['present' => 't']],
            'FROM moms_periode_luk' => [['kalender_aar' => '2026', 'kalender_maaned' => '11']],
        ]);
        eval('function transaktion($q) { $GLOBALS["__sql"][] = "transaktion:" . $q; }
              function momsupdat($id) { $GLOBALS["__sql"][] = "momsupdat:" . $id; return "OK"; }');
        $preview = booking_invoice_preview(7);
        $this->assertSame(['charge' => 15625, 'currency_error' => '', 'period_error' => 'the VAT period 11-2026 is closed for posting', 'amount' => null, 'posting' => null], $preview);
        $this->assertNotContains('momsupdat:7', $GLOBALS['__sql'], 'momsupdat() is not run for it');
        $this->assertContains("SELECT kalender_aar, kalender_maaned FROM moms_periode_luk WHERE kalender_aar = EXTRACT(YEAR FROM CAST('2026-11-20' AS DATE)) AND kalender_maaned = EXTRACT(MONTH FROM CAST('2026-11-20' AS DATE)) AND status = 'closed'", $GLOBALS['__sql']);
    }

    public function testAnOpenPeriodOrNoPeriodTableOrNoOrderDateIsNoPeriodError(): void
    {
        self::boot(["to_regclass('moms_periode_luk')" => [['present' => 't']]]);
        $this->assertSame('', booking_closed_period_error('2026-11-20'), 'no closed row: open');
        // no period table: nothing is closed, as in check_periode_luk(), and the table is not read
        $GLOBALS['__rows'] = ["to_regclass('moms_periode_luk')" => [['present' => 'f']], 'FROM moms_periode_luk' => [['kalender_aar' => '2026', 'kalender_maaned' => '11']]];
        $GLOBALS['__sql'] = [];
        $this->assertSame('', booking_closed_period_error('2026-11-20'));
        $this->assertSame(["SELECT to_regclass('moms_periode_luk') IS NOT NULL AS present"], $GLOBALS['__sql']);
        $this->assertSame('', booking_closed_period_error(null), 'no order date: bogfor() checks nothing either');
    }

    public function testAPeriodThatCannotBeReadGivesNoPreview(): void
    {
        self::boot([
            'FROM ordrer WHERE' => [['sum' => '125', 'moms' => '31.25', 'valuta' => 'DKK', 'ordredate' => '2026-11-20']],
            'FROM ordrelinjer' => self::lines(125, 0, '', 25),
            "to_regclass('moms_periode_luk')" => [['present' => 't']],
        ], ['FROM moms_periode_luk']);
        eval('function transaktion($q) { $GLOBALS["__sql"][] = "transaktion:" . $q; }
              function momsupdat($id) { $GLOBALS["__sql"][] = "momsupdat:" . $id; return "OK"; }');
        $this->assertNull(booking_invoice_preview(7));
        $this->assertNull(booking_closed_period_error('20-11-2026'), 'a date in another form is not put into SQL');
    }

    public function testWithoutMomsupdatThereIsNoPreview(): void
    {
        self::boot([]);
        $this->assertNull(booking_invoice_preview(7), 'includes/ordrefunc.php is not loaded');
    }

    public function testAMissingOrderCannotBeChecked(): void
    {
        self::boot([]);
        $this->assertSame('failed', booking_posting_check(7));
    }

    /** @return array<string, array{string}> */
    public static function failingReads(): array
    {
        return ['the header' => ['FROM ordrer WHERE'], 'the lines' => ['FROM ordrelinjer']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('failingReads')]
    public function testAFailedReadIsAnsweredNotPrinted(string $fragment): void
    {
        // Codex round 25: a lock timeout on a read printed db_select()'s warning and error page into the link page's JSON
        self::boot([
            'FROM ordrer WHERE' => [['sum' => '125', 'moms' => '31.25']],
            'FROM ordrelinjer' => self::lines(125, 0, '', 25),
        ], [$fragment]);
        eval('function transaktion($q) { $GLOBALS["__sql"][] = "transaktion:" . $q; }
              function momsupdat($id) { $GLOBALS["__sql"][] = "momsupdat:" . $id; return "OK"; }');
        ob_start();
        $check = booking_header_matches_lines(7);
        $posting = booking_posting_check(7);
        $preview = booking_invoice_preview(7);
        $this->assertSame('', ob_get_clean(), 'nothing printed');
        $this->assertStringStartsWith('Error reading order 7:', $check);
        $this->assertSame('failed', $posting);
        $this->assertNull($preview);
        $this->assertSame([], array_values(array_filter($GLOBALS['__sql'], static fn ($q) => strpos($q, 'momsupdat:') === 0)), 'no momsupdat() after a failed read');
        $this->assertSame('transaktion:rollback', end($GLOBALS['__sql']), 'the preview transaction is rolled back');
    }

    public function testAFailedReadMeansNoRoundingAccount(): void
    {
        self::boot(["art = 'OreDif'" => [['box2' => '2030']], 'FROM kontoplan' => [['id' => '55']]], ["art = 'OreDif'"]);
        $this->assertFalse(booking_rounding_account_ready(3));
    }

    public function testAFailedReadMeansNoFiscalYear(): void
    {
        self::boot(["art = 'RA'" => [['box1' => '1', 'box2' => date('Y'), 'box3' => '12', 'box4' => date('Y'), 'kodenr' => '7']]], ["art = 'RA'"]);
        $this->assertSame(0, booking_fiscal_year());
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

    public function testAnOrderChangedAfterTheLinkIsNotInvoiced(): void
    {
        // Codex round 10: link bound for 156.25 kr., the open order then changed to 126 + 31.50
        self::boot([
            'FROM rentalperiod' => [['payment_amount' => '15625']],
            'FROM ordrer WHERE' => [['sum' => '126', 'moms' => '31.5']],
        ]);
        eval('function momsupdat($id) { $GLOBALS["__momsupdat"] = $id; return "OK"; }');
        $svar = booking_invoice_matches_payment(7);
        $this->assertSame(7, $GLOBALS['__momsupdat'], 'the header is set as the invoice posts it');
        $this->assertSame('Error in amount: the invoice (157.50) is not the paid amount (156.25)', $svar);
        $bound = array_values(array_filter($GLOBALS['__sql'], static fn ($q) => strpos($q, 'FROM rentalperiod') !== false));
        $this->assertStringContainsString("WHERE order_id = 7 AND COALESCE(payment_id, '') != ''", $bound[0], 'the amount of the order\'s payment binding');
    }

    public function testAnUnroundedOlderHeaderIsNotInvoicedForAnotherAmount(): void
    {
        // Codex round 9: the link charged 14072 for 112.572 + 28.143; momsupdat() posts 112.57 + 28.14
        self::boot([
            'FROM rentalperiod' => [['payment_amount' => '14072']],
            'FROM ordrer WHERE' => [['sum' => '112.57', 'moms' => '28.14']],
        ]);
        eval('function momsupdat($id) { return "OK"; }');
        $this->assertSame('Error in amount: the invoice (140.71) is not the paid amount (140.72)', booking_invoice_matches_payment(7));
    }

    public function testAnInvoiceForThePaidAmountIsPosted(): void
    {
        self::boot([
            'FROM rentalperiod' => [['payment_amount' => '14071']],
            'FROM ordrer WHERE' => [['sum' => '112.57', 'moms' => '28.14']],
        ]);
        eval('function momsupdat($id) { return "OK"; }');
        $this->assertSame('OK', booking_invoice_matches_payment(7));
    }

    public function testOnlyDanishKronerCanBePaidThroughTheLink(): void
    {
        self::boot([]);
        $this->assertSame('', booking_currency_error('DKK'));
        $this->assertSame('', booking_currency_error(' dkk '));
        $this->assertSame('', booking_currency_error(''), 'no currency is the base currency the booking was created in');
        $this->assertSame('', booking_currency_error(null));
        $this->assertSame('the order is in EUR, the payment in DKK', booking_currency_error('EUR'));
    }

    public function testAnOrderInAnotherCurrencyIsNotInvoiced(): void
    {
        // the link charged 15625 øre in DKK; the open order was then switched to EUR with the same figures
        self::boot([
            'FROM rentalperiod' => [['payment_amount' => '15625']],
            'FROM ordrer WHERE' => [['sum' => '125', 'moms' => '31.25', 'valuta' => 'EUR']],
        ]);
        eval('function momsupdat($id) { return "OK"; }');
        $this->assertSame('Error in amount: the order is in EUR, the payment in DKK', booking_invoice_matches_payment(7));
    }

    public function testAnOrderInDanishKronerIsInvoiced(): void
    {
        self::boot([
            'FROM rentalperiod' => [['payment_amount' => '15625']],
            'FROM ordrer WHERE' => [['sum' => '125', 'moms' => '31.25', 'valuta' => 'DKK']],
        ]);
        eval('function momsupdat($id) { return "OK"; }');
        $this->assertSame('OK', booking_invoice_matches_payment(7));
    }

    public function testAnOrderWithASurchargeIsNotInvoiced(): void
    {
        // Review (PR #971): bogfor() would add 10 % after this check and post 171.88 for a payment of 156.25
        self::boot([
            'FROM rentalperiod' => [['payment_amount' => '15625']],
            'FROM ordrer WHERE' => [['sum' => '125', 'moms' => '31.25', 'valuta' => 'DKK', 'procenttillag' => '10']],
        ]);
        eval('function momsupdat($id) { return "OK"; }');
        $this->assertSame('Error in amount: the order has a percentage surcharge, which the payment does not include', booking_invoice_matches_payment(7));
    }

    /** @return array<string, array{list<array<string, mixed>>}> */
    public static function bindingsWithoutAnAmount(): array
    {
        return [
            'bound before payment_amount existed' => [[['payment_amount' => null]]],
            'no payment binding' => [[]],
        ];
    }

    /** @param list<array<string, mixed>> $binding */
    #[\PHPUnit\Framework\Attributes\DataProvider('bindingsWithoutAnAmount')]
    public function testWithoutAStoredAmountNothingIsInvoiced(array $binding): void
    {
        self::boot([
            'FROM rentalperiod' => $binding,
            'FROM ordrer WHERE' => [['sum' => '125', 'moms' => '31.25']],
        ]);
        eval('function momsupdat($id) { $GLOBALS["__momsupdat"] = $id; return "OK"; }');
        $this->assertSame('Error in amount: the booking has no paid amount stored with its payment, so it is not invoiced automatically', booking_invoice_matches_payment(7));
        $this->assertArrayNotHasKey('__momsupdat', $GLOBALS, 'nothing is changed on the order');
    }

    public function testAFailedMomsupdatIsAFailedInvoice(): void
    {
        self::boot([
            'FROM rentalperiod' => [['payment_amount' => '14071']],
            'FROM ordrer WHERE' => [['sum' => '112.57', 'moms' => '28.14']],
        ]);
        eval('function momsupdat($id) { return "Database write failed while updating moms for order $id"; }');
        $this->assertSame('Database write failed while updating moms for order 7', booking_invoice_matches_payment(7));
    }
}
