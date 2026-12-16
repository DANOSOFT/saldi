<?php
// tests/characterization/includes/stdFunc/FindAccountVatFiscalYearTest.test.php
//
// Regression test for SST-1089: a sales invoice line with VAT but without a VAT
// account (ordrelinjer.vat_account 0 or NULL) gets its VAT account from the
// revenue account's VAT code (kontoplan.moms, e.g. S7 -> grupper art SM,
// kodenr 7) in includes/stdFunc/findAccountVat.php. The VAT code was read for
// the fiscal year being posted, but the VAT group without the year and without
// an order, so with a group row per fiscal year the VAT could be posted on
// another year's VAT account.
//
// Each test mints its own VAT code with one group row per fiscal year, the
// other year's row inserted first, and invoices an order with one line without
// a VAT account through ordrefunc's bogfor() (support/run_order_invoice.php),
// as the order page does. The VAT row must be on the posted year's account, in
// DKK and in EUR. A group without a year (fiscal_year 0 or NULL, from before
// groups had one) is used only when the year has none, and a single group
// posts as before, also on a negative account. A group only for another year,
// or one whose account is 0 or not an account number, stops the posting with
// the VAT setup message and leaves nothing behind. Any group number the
// integer grupper.kodenr holds (up to 2147483647, also zero-padded) is found.
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261216 CL/MMR SST-1089: created.

require_once __DIR__ . '/../../support/CharacterizationTestCase.php';

final class FindAccountVatFiscalYearTest extends CharacterizationTestCase
{
    /** The stock outgoing-VAT account, used as the posted year's VAT account. */
    private static int $yearVatAccount = 0;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        CharacterizationEnv::resyncSequences(self::$tenant);
        [, self::$yearVatAccount] = self::$fx->vatSalesAccount();
    }

    public function test_vat_of_a_line_without_vat_account_is_posted_on_the_posted_years_account(): void
    {
        $otherYearVat = self::freeAccount();
        [$revenue] = self::vatCode([
            [self::$regnaar + 1, $otherYearVat],
            [self::$regnaar, self::$yearVatAccount],
        ]);

        $orderId = self::invoice($revenue, 100.00, 'DKK');

        $this->assertVatPostedOn($orderId, self::$yearVatAccount, 25.00, [$otherYearVat]);
    }

    public function test_vat_of_a_foreign_currency_line_without_vat_account_is_posted_on_the_posted_years_account(): void
    {
        $otherYearVat = self::freeAccount();
        [$revenue] = self::vatCode([
            [self::$regnaar + 1, $otherYearVat],
            [self::$regnaar, self::$yearVatAccount],
        ]);
        self::euroRate(750.00);

        $orderId = self::invoice($revenue, 100.00, 'EUR');

        // 25 EUR at 750 = 187,50 DKK.
        $this->assertVatPostedOn($orderId, self::$yearVatAccount, 187.50, [$otherYearVat]);
    }

    public function test_a_group_without_a_year_is_used_only_when_the_year_has_none(): void
    {
        $otherYearVat = self::freeAccount();
        $yearlessVat = self::freeAccount();
        foreach ([0, null] as $yearless) {
            [$revenue] = self::vatCode([
                [self::$regnaar + 1, $otherYearVat],
                [$yearless, $yearlessVat],
            ]);
            $orderId = self::invoice($revenue, 100.00, 'DKK');
            $this->assertVatPostedOn($orderId, $yearlessVat, 25.00, [$otherYearVat]);
        }

        // The year's own group wins over a group without a year.
        [$revenue] = self::vatCode([
            [0, $yearlessVat],
            [self::$regnaar + 1, $otherYearVat],
            [self::$regnaar, self::$yearVatAccount],
        ]);
        $orderId = self::invoice($revenue, 100.00, 'DKK');
        $this->assertVatPostedOn($orderId, self::$yearVatAccount, 25.00, [$otherYearVat, $yearlessVat]);
    }

    public function test_a_single_group_posts_as_before(): void
    {
        [$revenue] = self::vatCode([[self::$regnaar, self::$yearVatAccount]]);

        $orderId = self::invoice($revenue, 100.00, 'DKK');

        $this->assertVatPostedOn($orderId, self::$yearVatAccount, 25.00, []);
    }

    public function test_both_forms_of_no_line_vat_account_and_a_negative_or_zero_padded_account(): void
    {
        $negative = -7698;
        self::rows(
            "INSERT INTO kontoplan (kontonr, beskrivelse, kontotype, moms, lukket, primo, saldo, regnskabsaar)
             VALUES ($1, $2, 'D', '', '', 0, 0, $3)",
            [$negative, Fixtures::TAG . ' negativ momskonto', self::$regnaar]
        );
        $otherYearVat = self::freeAccount();
        foreach ([null, 0] as $lineVatAccount) {
            [$revenue] = self::vatCode([[self::$regnaar + 1, $otherYearVat], [self::$regnaar, $negative]]);
            $orderId = self::invoice($revenue, 100.00, 'DKK', $lineVatAccount);
            $this->assertVatPostedOn($orderId, $negative, 25.00, [$otherYearVat]);
        }

        // A zero-padded account in the group is the account itself.
        [$revenue] = self::vatCode([[self::$regnaar, '000' . self::$yearVatAccount]]);
        $orderId = self::invoice($revenue, 100.00, 'DKK', 0);
        $this->assertVatPostedOn($orderId, self::$yearVatAccount, 25.00, []);
    }

    public function test_any_group_number_the_integer_kodenr_holds_is_found(): void
    {
        $otherYearVat = self::freeAccount();
        foreach ([1000000000, 2147483647] as $kodenr) {
            [$revenue] = self::vatCode([[self::$regnaar + 1, $otherYearVat], [self::$regnaar, self::$yearVatAccount]], $kodenr);
            $orderId = self::invoice($revenue, 100.00, 'DKK', 0);
            $this->assertVatPostedOn($orderId, self::$yearVatAccount, 25.00, [$otherYearVat]);
        }

        // A zero-padded code is the group number itself.
        [$revenue, $kodenr] = self::vatCode([[self::$regnaar + 1, $otherYearVat], [self::$regnaar, self::$yearVatAccount]]);
        self::rows('UPDATE kontoplan SET moms = $2 WHERE kontonr = $1 AND regnskabsaar = $3', [$revenue, 'S' . str_pad((string)$kodenr, 12, '0', STR_PAD_LEFT), self::$regnaar]);
        $orderId = self::invoice($revenue, 100.00, 'DKK', 0);
        $this->assertVatPostedOn($orderId, self::$yearVatAccount, 25.00, [$otherYearVat]);
    }

    public function test_no_usable_vat_account_stops_the_posting_with_the_setup_message(): void
    {
        $cases = [
            'only another year' => [[self::$regnaar + 1, self::$yearVatAccount]],
            'account 000' => [[self::$regnaar, '000']],
            'account -0' => [[self::$regnaar, '-0']],
            'more than 15 digits' => [[self::$regnaar, '1234567890123456']],
            'not a number' => [[self::$regnaar, '7680x']],
            'empty' => [[self::$regnaar, '']],
        ];
        foreach ($cases as $case => $groups) {
            [$revenue] = self::vatCode($groups);
            $this->assertInvoiceStops($revenue, $case);
        }
        // A group number beyond the integer kodenr: no group can have it.
        [$revenue] = self::vatCode([], null, 'S2147483648');
        $this->assertInvoiceStops($revenue, 'group number 2147483648');
    }

    /** Invoicing a line on $revenue stops with the VAT setup message and leaves nothing behind. */
    private function assertInvoiceStops(int $revenue, string $case): void
    {
        [$orderId, $out] = self::tryInvoice($revenue, 100.00, 'DKK', 0);
        $this->assertStringContainsString('Kontroller moms & momsops', (string)$out['bogfor'], "$case: the VAT setup message");
        $this->assertStringNotContainsString('Database', (string)$out['bogfor'], "$case: no database error");
        $this->assertLessThan(3, (int)$out['status'], "$case: the order is not invoiced");
        $this->assertSame([], self::rows('SELECT id FROM transaktioner WHERE ordre_id = $1', [$orderId]), "$case: nothing is posted");
        $this->assertSame([], self::rows('SELECT id FROM openpost WHERE refnr = $1', [$orderId]), "$case: no open item");
        $order = self::one('SELECT status, fakturanr FROM ordrer WHERE id = $1', [$orderId]);
        $this->assertLessThan(3, (int)$order['status'], "$case: the stored order is not invoiced");
        $this->assertSame('', trim((string)$order['fakturanr']), "$case: no invoice number is stored");
    }

    /**
     * The invoice's VAT row is on $vatAccount with $vat (DKK) and nothing is posted on the other accounts.
     *
     * @param list<int> $notOn
     */
    private function assertVatPostedOn(int $orderId, int $vatAccount, float $vat, array $notOn): void
    {
        $rows = self::rows('SELECT kontonr, debet, kredit FROM transaktioner WHERE ordre_id = $1 ORDER BY id', [$orderId]);
        $this->assertNotEmpty($rows, "order $orderId posted transactions");
        $this->assertEqualsWithDelta(0.0, self::sumOf($rows, 'debet') - self::sumOf($rows, 'kredit'), 0.005, 'the invoice balances');
        $onVat = array_values(array_filter($rows, static fn(array $r): bool => (int)$r['kontonr'] === $vatAccount));
        $this->assertCount(1, $onVat, "one VAT row on $vatAccount: " . json_encode($rows));
        $this->assertEqualsWithDelta($vat, (float)$onVat[0]['kredit'], 0.005, "the VAT is credited to $vatAccount");
        foreach ($notOn as $account) {
            $on = array_filter($rows, static fn(array $r): bool => (int)$r['kontonr'] === $account);
            $this->assertSame([], array_values($on), "nothing is posted on $account");
        }
    }

    /**
     * An outgoing-VAT code at 25 % with one grupper row per [fiscal_year, VAT account], inserted in the given order,
     * and a revenue account in the posted year carrying it.
     *
     * @param list<array{0:int|null, 1:int|string}> $groups
     * @param int|null $kodenr the group number; by default the next free one below the boundary numbers
     * @param string|null $moms the revenue account's VAT code; by default 'S' and the group number
     * @return array{0:int, 1:int} [revenue account, VAT code number]
     */
    private static function vatCode(array $groups, ?int $kodenr = null, ?string $moms = null): array
    {
        if ($kodenr === null) {
            $next = self::one("SELECT COALESCE(max(kodenr), 0) + 1 AS kodenr FROM grupper WHERE art = 'SM' AND kodenr < 1000000");
            $kodenr = (int)$next['kodenr'];
        }
        foreach ($groups as [$fiscalYear, $vatAccount]) {
            self::rows(
                "INSERT INTO grupper (beskrivelse, kode, kodenr, art, box1, box2, fiscal_year) VALUES ($1, 'S', $2, 'SM', $3, '25', $4)",
                [Fixtures::TAG . ' salgsmoms', $kodenr, (string)$vatAccount, $fiscalYear]
            );
        }
        $revenue = self::freeAccount();
        self::rows(
            "INSERT INTO kontoplan (kontonr, beskrivelse, kontotype, moms, lukket, primo, saldo, regnskabsaar)
             VALUES ($1, $2, 'D', $3, '', 0, 0, $4)",
            [$revenue, Fixtures::TAG . ' salg', $moms ?? ('S' . $kodenr), self::$regnaar]
        );
        return [$revenue, $kodenr];
    }

    /** An account number not in the posted year's chart of accounts. */
    private static function freeAccount(): int
    {
        static $taken = [];
        $free = self::one(
            "SELECT g AS kontonr FROM generate_series(9100, 9899) g
             WHERE NOT EXISTS (SELECT 1 FROM kontoplan k WHERE k.kontonr = g AND k.regnskabsaar = $1)
               AND NOT (g = ANY($2::int[]))
             ORDER BY g LIMIT 1",
            [self::$regnaar, '{' . implode(',', $taken) . '}']
        );
        $taken[] = (int)$free['kontonr'];
        return (int)$free['kontonr'];
    }

    /** EUR at $rate today (grupper art 'VK' and its rate), with an exchange difference account. */
    private static function euroRate(float $rate): void
    {
        if (self::one("SELECT id FROM grupper WHERE art = 'VK' AND box1 = 'EUR'") !== null) {
            return;
        }
        $difkto = self::one(
            "SELECT kontonr FROM kontoplan WHERE regnskabsaar = $1 AND kontotype = 'D' AND (moms IS NULL OR moms = '') ORDER BY kontonr LIMIT 1",
            [self::$regnaar]
        );
        $vk = self::one("SELECT COALESCE(max(kodenr), 0) + 1 AS kodenr FROM grupper WHERE art = 'VK'");
        self::rows(
            "INSERT INTO grupper (beskrivelse, kode, kodenr, art, box1, box2, box3, fiscal_year) VALUES ('Euro', '', $1, 'VK', 'EUR', $2, $3, $4)",
            [(int)$vk['kodenr'], number_format($rate, 2, ',', ''), (string)$difkto['kontonr'], self::$regnaar]
        );
        self::rows('INSERT INTO valuta (gruppe, valdate, kurs) VALUES ($1, CURRENT_DATE, $2)', [(int)$vk['kodenr'], $rate]);
    }

    /**
     * Invoice an order with one line without an item and without a VAT account ($pris + 25 % VAT on $revenue)
     * through ordrefunc's bogfor(), as remoteBooking does, and fail unless it was posted.
     *
     * @param int|null $lineVatAccount the line's vat_account: NULL or 0, the two forms of "none"
     * @return int the order id
     */
    private static function invoice(int $revenue, float $pris, string $valuta, ?int $lineVatAccount = null): int
    {
        [$orderId, $out] = self::tryInvoice($revenue, $pris, $valuta, $lineVatAccount);
        if (($out['bogfor'] ?? null) !== 'OK') {
            throw new RuntimeException("invoicing order $orderId failed: " . json_encode($out));
        }
        return $orderId;
    }

    /**
     * As invoice(), returning the runner's result whatever it is.
     *
     * @return array{0:int, 1:array<string, mixed>} [order id, runner result]
     */
    private static function tryInvoice(int $revenue, float $pris, string $valuta, ?int $lineVatAccount = null): array
    {
        $order = self::$fx->order(self::$fx->debtor(), [], ['valuta' => $valuta]);
        self::rows('UPDATE ordrer SET sum = $2, moms = $3, momssats = 25 WHERE id = $1', [$order['id'], $pris, round($pris * 0.25, 2)]);
        self::rows(
            "INSERT INTO ordrelinjer (ordre_id, varenr, beskrivelse, posnr, antal, pris, rabat, momssats, procent, bogf_konto, vat_account, leveres, leveret, projekt)
             VALUES ($1, '', $2, 1, 1, $3, 0, 25, 100, $4, $5, 0, 0, '')",
            [$order['id'], Fixtures::TAG . ' linje uden momskonto', $pris, $revenue, $lineVatAccount]
        );
        $res = self::runChild('run_order_invoice.php', ['invoice', $order['id'], CharacterizationEnv::testDb()]);
        $out = array_values(array_filter(explode("\n", trim($res['stdout']))));
        $out = $out ? json_decode(end($out), true) : null;
        if (!is_array($out)) {
            throw new RuntimeException("the runner gave no result for order {$order['id']}.\nstdout: {$res['stdout']}\nstderr: {$res['stderr']}");
        }
        return [$order['id'], $out];
    }
}
