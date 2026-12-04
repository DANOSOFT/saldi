<?php
// tests/characterization/includes/ordrefunc/SalesPostingPrecisionTest.test.php
//
// MB-80: what bogfor_nu() posts for an invoice, row by row, in EUR and in DKK.
//
// An EUR invoice (net 999.99, VAT 250.00, rate 745) used to post VAT 1862.49 instead of 1862.50,
// plus 0.02 on the currency difference account and -0.01 on the øre difference account, because the
// VAT was converted from 249.998 (3 decimals) and the control totals were summed from 3-decimal amounts.
// Also pinned (Lui's comment on MB-80): a line on a revenue account already used with another VAT
// account is no longer dropped (a), a group with net 0 still posts its VAT (b), and the pre-flight
// check forkontrolPosteringsbalance() predicts exactly what bogfor_nu() posts (c). DKK invoices post as
// before (d): their expected rows below are what origin/master f2b557416 posted for the same orders.
//
// Ported from Lui's tests/test_sales_posting_precision.php in #657 (62bdc0d1), which ran the posting
// loop with stubbed database functions; this one runs the real invoicing on a fresh test tenant.
//
// History:
// 20261125 CL/MMR MB-80: created.
// 20261125 CL/MMR MB-80 (Codex round 4): direct posting without a caller transaction (the REST send) with a blank, 0 or configured currency difference account, and with no usable difference account.
// 20261125 CL/MMR MB-80 (Codex round 7): a mixed-discount order with a NULL project posts the pre-flight's sums on a sequential and an index plan.
// 20261125 CL/MMR MB-80 (Codex round 8): the same for a DKK order; both rows asserted by account on both plans.
// 20261125 CL/MMR MB-80 (Codex round 6): control difference within the limits with balanced posted rows posts without a difference account (DKK and EUR, box3 blank, 0, configured).
// 20261125 CL/MMR MB-80 (Codex round 5): a nonexistent øre account is refused before writing; the late-failure test of the removed transaction wrapper is dropped.
// 20261125 CL/MMR MB-80 (Codex round 3): orders that fail only the rounded-sides check (99.961/-0.005), and a table of edge prices decided as on origin/master.
// 20261125 CL/MMR MB-80 (Codex round 2): the cutoff of the pre-flight check, DKK and EUR, invoice and credit note, refused and accepted as on origin/master.
// 20261125 CL/MMR MB-80 (Codex round 1): ten half-øre revenue groups in DKK (invoice and credit note) and EUR; the pre-flight must accept each invoice and the order must reach status 4.
// 20261130 CL/MMR MB-80 (review): a mixed-rate EUR invoice whose lines have no VAT account; a ledger-only rounding on an øre account that is not kontotype D posts as before, a control difference on it is refused before writing.
// 20261130 CL/MMR MB-80 (CodeRabbit): lines billed at 0% and 50%; a VAT-only group on an account without a VAT code is refused before writing; the project code keeps its LATIN9 bytes.
// 20261130 CL/MMR MB-80 (Codex round 11): 50 lines billed at 0% do not let a real VAT difference into the allocation.
// 20261130 CL/MMR MB-80 (Codex round 12): nor do 50 fully billed lines at VAT rate 0 (read as '0.000'); the 0.25 difference goes to the currency account.
// 20261201 CL/MMR MB-80 (Saul/CodeRabbit): a POS sale and a day-end batch with a VAT-only group on an account without a VAT code are refused before any ledger row.
// 20261201 CL/MMR MB-80 (Codex round 14): the VAT account found before writing is the one posted, also when the setup changes at the first ledger row (direct invoice and POS).
// 20261203 CL/MMR MB-80 (review): a POS sale posts the groups checked before its first row; a project code with an apostrophe is posted.
//                 A foreign-currency invoice at rate 100, and one with header VAT rate 0, get the invoice VAT on the VAT account.
//                 A stored VAT account missing from this year's kontoplan is refused before writing.
//                 A ledger-only rounding in EUR goes on the øre account as before MB-80; the trigger fixtures must be created and must have run.
// 20261204 CL/MMR MB-80 (Codex round 20): the open item keeps the revenue and VAT rows' project when a line's project changes during the posting.
// 20261204 CL/MMR MB-80 (Codex round 21): the open item's project list keeps its old form (database order, old joining) on a hashed and a sorted plan.
// 20261204 CL/MMR MB-80 (Codex round 22): an EUR invoice's VAT øre goes to the same VAT account on a hashed and a sorted project read.
// 20261204 CL/MMR MB-80 (Codex round 23): the same with mixed-case project codes in a Danish ICU collation.
// 20261204 CL/MMR MB-80 (Codex round 24): a refused ordinary order with till fields leaves no payment row; the corrected retry's payment and ledger agree.
// 20261204 CL/MMR MB-80 (Codex round 25): the refusal keeps a payment another connection stored meanwhile, also with the same type and amount.
// 20261204 CL/MMR MB-80 (Codex round 27): an øre account that is not whole digits counts as missing.
// 20261204 CL/MMR MB-80 (Codex round 28): so do a currency difference account and a VAT group account that are not whole digits; refusals leave the account balances unchanged.
// 20261204 CL/MMR MB-80 (Codex round 29): a VAT group account longer than 15 digits is refused before writing; a refusal comes before the report_number column is added.
// 20261204 CL/MMR MB-80 (Codex round 30): a stored negative VAT account in the chart is posted; VAT account 1 is refused before writing.
// 20261204 CL/MMR MB-80 (Codex round 33): an invoice number with an apostrophe is posted.
// 20261204 CL/MMR MB-80 (Codex round 35): the final ledger recheck ignores rows of another posting with the same description, date, minute and till.
// 20261204 CL/MMR MB-80 (Codex round 36): a negative currency account in the chart is used.

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../support/CharacterizationEnv.php';

final class SalesPostingPrecisionTest extends TestCase
{
    private const DEBTOR = '6190';
    private const REVENUE = '1010';
    private const REVENUE_ABROAD = '1200';
    private const REVENUE_EXEMPT = '1050';
    private const VAT25 = 7680;
    private const VAT10 = 7700;
    private const CURRENCY_DIFF = '3610';
    private const ORE_DIFF = '2720';
    /** An existing account that is not kontotype D, set as the øre account by the review tests. */
    private const ORE_DIFF_STATUS = '2795';

    /** @var resource|\PgSql\Connection */
    private static $tenant;
    private static int $regnaar;
    private static int $debtorId;
    private static string $tempDir = '';
    /** @var array{exit: int, stdout: string, stderr: string}|null The last child runner's raw output. */
    private ?array $lastChild = null;

    public static function setUpBeforeClass(): void
    {
        $reason = CharacterizationEnv::unavailableReason();
        if ($reason !== null) {
            self::markTestSkipped($reason);
        }
        CharacterizationEnv::bootstrapTenant(static::class);
        $t = self::$tenant = CharacterizationEnv::connect(CharacterizationEnv::testDb());
        $ra = CharacterizationEnv::one($t, "SELECT max(kodenr) AS ra FROM grupper WHERE art = 'RA'");
        self::$regnaar = (int)$ra['ra'];

        // EUR at 745 with its currency difference account, the øre difference account, and a 10% VAT code
        CharacterizationEnv::rows($t, "INSERT INTO grupper (beskrivelse, kode, kodenr, art, box1, box2, box3) VALUES ('Euro', 'EUR', 1, 'VK', 'EUR', '', $1)", [self::CURRENCY_DIFF]);
        CharacterizationEnv::rows($t, "INSERT INTO valuta (gruppe, valdate, kurs) VALUES (1, '2000-01-01', 745)");
        CharacterizationEnv::rows($t, "INSERT INTO grupper (beskrivelse, kodenr, art, box1, box2) VALUES ('Øredifferencer', 1, 'OreDif', '0.05', $1)", [self::ORE_DIFF]);
        CharacterizationEnv::rows(
            $t,
            "INSERT INTO grupper (beskrivelse, kode, kodenr, art, box1, box2, fiscal_year) VALUES ('Salgsmoms 10', 'S', 2, 'SM', $1, '10', $2)",
            [(string)self::VAT10, self::$regnaar]
        );

        CharacterizationEnv::rows(
            $t,
            "INSERT INTO kontoplan (kontonr, beskrivelse, kontotype, regnskabsaar, moms, saldo) VALUES ($1, 'MB-80 øre (status)', 'S', $2, '', 0)",
            [self::ORE_DIFF_STATUS, self::$regnaar]
        );

        $debtor = CharacterizationEnv::one(
            $t,
            "INSERT INTO adresser (kontonr, firmanavn, addr1, postnr, bynavn, email, art, gruppe, betalingsbet, betalingsdage)
             VALUES (92001, 'MB-80 Kunde', 'Testvej 1', '8000', 'Aarhus', 'mb80@example.invalid', 'D', 1, 'Netto', 8)
             RETURNING id"
        );
        self::$debtorId = (int)$debtor['id'];

        // bogfor_nu() logs to ../temp/<db>/ and needs the folder
        self::$tempDir = CharacterizationEnv::repoRoot() . '/temp/' . CharacterizationEnv::testDb();
        if (!is_dir(self::$tempDir)) {
            mkdir(self::$tempDir, 0700, true);
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$tempDir !== '' && is_dir(self::$tempDir)) {
            foreach (array_merge(glob(self::$tempDir . '/*') ?: [], glob(self::$tempDir . '/.[!.]*') ?: []) as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            rmdir(self::$tempDir);
        }
        if (isset(self::$tenant) && self::$tenant) {
            pg_close(self::$tenant);
            self::$tenant = null;
            CharacterizationEnv::teardownTenant();
        }
    }

    /**
     * A free-text order line on its own revenue account, VAT account and VAT rate.
     *
     * @param array<string, mixed> $extra Other ordrelinjer columns (rabat, rabatart, momsfri, procent).
     * @return array<string, mixed>
     */
    private static function line(string $account, int $vatAccount, float $rate, float $price, float $qty = 1, array $extra = []): array
    {
        return array_merge([
            'bogf_konto' => $account, 'vat_account' => $vatAccount, 'momssats' => $rate,
            'pris' => $price, 'antal' => $qty, 'rabat' => 0, 'rabatart' => '', 'momsfri' => '', 'procent' => 100,
        ], $extra);
    }

    /**
     * Creates an order the way the order page leaves it before invoicing (sum and moms as shown on it).
     *
     * @param array<int, array<string, mixed>> $lines
     */
    private function createOrder(string $currency, string $art, array $lines, float $sum, float $vat): int
    {
        $order = CharacterizationEnv::one(
            self::$tenant,
            "INSERT INTO ordrer (firmanavn, addr1, postnr, bynavn, email, betalingsbet, betalingsdage, kontonr, art, valuta,
                                 ordredate, levdate, ordrenr, sum, moms, momssats, status, konto_id, udskriv_til)
             VALUES ('MB-80 Kunde', 'Testvej 1', '8000', 'Aarhus', 'mb80@example.invalid', 'Netto', 8, 92001, $1, $2,
                     CURRENT_DATE, CURRENT_DATE, (SELECT COALESCE(max(ordrenr), 0) + 1 FROM ordrer), $3, $4, 25, 1, $5, 'email')
             RETURNING id",
            [$art, $currency, $sum, $vat, self::$debtorId]
        );
        $orderId = (int)$order['id'];
        $posnr = 0;
        foreach ($lines as $line) {
            $posnr++;
            CharacterizationEnv::rows(
                self::$tenant,
                "INSERT INTO ordrelinjer (ordre_id, posnr, beskrivelse, antal, pris, rabat, rabatart, momssats, momsfri, procent, bogf_konto, vat_account, projekt)
                 VALUES ($1, $2, 'MB-80 linje', $3, $4, $5, $6, $7, $8, $9, $10, $11, $12)",
                [$orderId, $posnr, $line['antal'], $line['pris'], $line['rabat'], $line['rabatart'], $line['momssats'],
                    $line['momsfri'], $line['procent'], $line['bogf_konto'], $line['vat_account'],
                    array_key_exists('projekt', $line) ? $line['projekt'] : '']
            );
        }
        return $orderId;
    }

    /** @return array<string, mixed> The child runner's JSON. */
    private function runInvoiceChild(string $scenario, int $orderId): array
    {
        $res = CharacterizationEnv::runChild(
            __DIR__ . '/../../support/run_order_invoice.php',
            [$scenario, $orderId, CharacterizationEnv::testDb()]
        );
        $this->lastChild = $res;
        $lines = array_values(array_filter(explode("\n", trim($res['stdout']))));
        $json = $lines !== [] ? json_decode(end($lines), true) : null;
        $this->assertIsArray($json, "runner must emit JSON (stdout: {$res['stdout']} stderr: {$res['stderr']})");
        return $json;
    }

    /**
     * Invoices the order and returns the posted rows in posting order.
     *
     * @return array<int, array{0: string, 1: string, 2: string}> [kontonr, debet, kredit] with 2 decimals.
     */
    private function invoiceRows(int $orderId): array
    {
        $out = $this->runInvoiceChild('invoice', $orderId);
        $this->assertSame('OK', $out['bogfor'], 'bogfor reports OK');
        $this->assertSame('4', (string)$out['status'], 'the order is invoiced (status 4)');
        $rows = CharacterizationEnv::rows(
            self::$tenant,
            "SELECT kontonr, to_char(debet, 'FM999999990.00') AS debet, to_char(kredit, 'FM999999990.00') AS kredit
             FROM transaktioner WHERE ordre_id = $1 ORDER BY id",
            [$orderId]
        );
        $result = [];
        foreach ($rows as $row) {
            $result[] = [(string)$row['kontonr'], $row['debet'], $row['kredit']];
        }
        return $result;
    }

    /**
     * The pre-flight check, run on the invoiced order, must accept it and predict exactly the rounding that was
     * posted on the currency and øre difference accounts, and the stored rows must balance.
     *
     * @param array<int, array{0: string, 1: string, 2: string}> $rows
     */
    private function assertPreflightMatchesPosting(int $orderId, array $rows): void
    {
        $posted = 0.0;
        $balance = 0.0;
        foreach ($rows as [$account, $debet, $kredit]) {
            $balance += (float)$debet - (float)$kredit;
            if ($account === self::CURRENCY_DIFF || $account === self::ORE_DIFF) {
                $posted += (float)$kredit - (float)$debet;
            }
        }
        $this->assertEqualsWithDelta(0.0, $balance, 0.001, 'the posted rows balance');
        $out = $this->runInvoiceChild('preflight', $orderId);
        $this->assertEqualsWithDelta($posted, (float)$out['preflight']['rounding'], 0.001, 'pre-flight predicts the posted difference');
        $this->assertNull($out['balance'], 'pre-flight accepts the invoice');
    }

    /** @return array<int, array{0: string, 1: string, 2: string}> */
    private static function rows(array ...$rows): array
    {
        return $rows;
    }

    public function test_acceptance_eur_invoice_posts_exactly_three_rows(): void
    {
        $id = $this->createOrder('EUR', 'DO', [self::line(self::REVENUE, self::VAT25, 25, 333.33, 3)], 999.99, 250.00);
        $rows = $this->invoiceRows($id);
        $this->assertSame(self::rows(
            [self::DEBTOR, '9312.43', '0.00'],
            [self::REVENUE, '0.00', '7449.93'],
            [(string)self::VAT25, '0.00', '1862.50']
        ), $rows);
        $this->assertPreflightMatchesPosting($id, $rows);
    }

    public function test_eur_credit_note_posts_the_mirror_rows(): void
    {
        $id = $this->createOrder('EUR', 'DK', [self::line(self::REVENUE, self::VAT25, 25, 333.33, -3)], -999.99, -250.00);
        $rows = $this->invoiceRows($id);
        $this->assertSame(self::rows(
            [self::DEBTOR, '0.00', '9312.43'],
            [self::REVENUE, '7449.93', '0.00'],
            [(string)self::VAT25, '1862.50', '0.00']
        ), $rows);
        $this->assertPreflightMatchesPosting($id, $rows);
    }

    public function test_eur_invoice_with_two_vat_rates_posts_each_rate_rounded_in_euro(): void
    {
        // 250.005 + 100.002 EUR VAT; the invoice shows 250.01 + 100.00 = 350.01
        $id = $this->createOrder('EUR', 'DO', [
            self::line(self::REVENUE, self::VAT25, 25, 1000.02),
            self::line(self::REVENUE_ABROAD, self::VAT10, 10, 1000.02),
        ], 2000.04, 350.01);
        $rows = $this->invoiceRows($id);
        $this->assertSame(self::rows(
            [self::DEBTOR, '17507.87', '0.00'],
            [self::REVENUE, '0.00', '7450.15'],
            [(string)self::VAT25, '0.00', '1862.57'],
            [self::REVENUE_ABROAD, '0.00', '7450.15'],
            [(string)self::VAT10, '0.00', '745.00']
        ), $rows);
        $this->assertPreflightMatchesPosting($id, $rows);
    }

    public function test_eur_invoice_splits_the_invoice_vat_over_two_revenue_accounts_without_extra_ore(): void
    {
        // 250.005 EUR VAT on each account; the invoice shows 500.01, posted 3725.07 in all.
        // The øre that does not divide evenly goes to the first group (input order breaks the tie).
        $id = $this->createOrder('EUR', 'DO', [
            self::line(self::REVENUE, self::VAT25, 25, 1000.02),
            self::line(self::REVENUE_ABROAD, self::VAT25, 25, 1000.02),
        ], 2000.04, 500.01);
        $rows = $this->invoiceRows($id);
        $this->assertSame(self::rows(
            [self::DEBTOR, '18625.37', '0.00'],
            [self::REVENUE, '0.00', '7450.15'],
            [(string)self::VAT25, '0.00', '1862.53'],
            [self::REVENUE_ABROAD, '0.00', '7450.15'],
            [(string)self::VAT25, '0.00', '1862.54']
        ), $rows);
        $this->assertPreflightMatchesPosting($id, $rows);
    }

    /** (a) The second line used to be dropped, and the pre-flight refused the invoice as unbalanced. */
    public function test_eur_line_on_the_same_revenue_account_with_another_vat_account_is_posted(): void
    {
        $id = $this->createOrder('EUR', 'DO', [
            self::line(self::REVENUE, self::VAT25, 25, 1000.02),
            self::line(self::REVENUE, self::VAT10, 10, 1000.02),
        ], 2000.04, 350.01);
        $rows = $this->invoiceRows($id);
        $this->assertSame(self::rows(
            [self::DEBTOR, '17507.87', '0.00'],
            [self::REVENUE, '0.00', '7450.15'],
            [(string)self::VAT25, '0.00', '1862.57'],
            [self::REVENUE, '0.00', '7450.15'],
            [(string)self::VAT10, '0.00', '745.00']
        ), $rows);
        $this->assertPreflightMatchesPosting($id, $rows);
    }

    /** (b) Net 100 with VAT and -100 without on the same accounts: no revenue row, but the VAT is posted. */
    public function test_eur_group_with_net_zero_still_posts_its_vat(): void
    {
        $id = $this->createOrder('EUR', 'DO', [
            self::line(self::REVENUE, self::VAT25, 25, 100),
            self::line(self::REVENUE, self::VAT25, 25, -100, 1, ['momsfri' => 'on']),
        ], 0, 25.00);
        $rows = $this->invoiceRows($id);
        $this->assertSame(self::rows(
            [self::DEBTOR, '186.25', '0.00'],
            [(string)self::VAT25, '0.00', '186.25']
        ), $rows);
        $this->assertPreflightMatchesPosting($id, $rows);
    }

    public function test_dkk_invoice_posts_as_before(): void
    {
        $id = $this->createOrder('DKK', 'DO', [self::line(self::REVENUE, self::VAT25, 25, 333.33, 3)], 999.99, 250.00);
        $rows = $this->invoiceRows($id);
        $this->assertSame(self::rows(
            [self::DEBTOR, '1249.99', '0.00'],
            [self::REVENUE, '0.00', '999.99'],
            [(string)self::VAT25, '0.00', '250.00']
        ), $rows);
        $this->assertPreflightMatchesPosting($id, $rows);
    }

    public function test_dkk_credit_note_posts_as_before(): void
    {
        $id = $this->createOrder('DKK', 'DK', [self::line(self::REVENUE, self::VAT25, 25, 333.33, -3)], -999.99, -250.00);
        $rows = $this->invoiceRows($id);
        $this->assertSame(self::rows(
            [self::DEBTOR, '0.00', '1249.99'],
            [self::REVENUE, '999.99', '0.00'],
            [(string)self::VAT25, '250.00', '0.00']
        ), $rows);
        $this->assertPreflightMatchesPosting($id, $rows);
    }

    /** Mixed rates, a VAT-free line, a percent and an amount discount, and a negative line. */
    public function test_dkk_invoice_with_mixed_vat_discounts_and_a_negative_line_posts_as_before(): void
    {
        $id = $this->createOrder('DKK', 'DO', [
            self::line(self::REVENUE, self::VAT25, 25, 199.95, 3, ['rabat' => 10]),
            self::line(self::REVENUE, self::VAT25, 25, 49.99, 2, ['rabat' => 5, 'rabatart' => 'amount']),
            self::line(self::REVENUE, self::VAT25, 25, -25.00, 1),
            self::line(self::REVENUE_ABROAD, self::VAT10, 10, 333.33, 1),
            self::line(self::REVENUE_EXEMPT, 0, 0, 80.00, 1, ['momsfri' => 'on']),
        ], 1018.18, 184.55);
        $rows = $this->invoiceRows($id);
        $this->assertSame(self::rows(
            [self::DEBTOR, '1202.73', '0.00'],
            [self::REVENUE, '0.00', '604.85'],
            [(string)self::VAT25, '0.00', '151.21'],
            [self::REVENUE_EXEMPT, '0.00', '80.00'],
            [self::REVENUE_ABROAD, '0.00', '333.33'],
            [(string)self::VAT10, '0.00', '33.33'],
            [self::ORE_DIFF, '0.00', '0.01']
        ), $rows);
        $this->assertPreflightMatchesPosting($id, $rows);
    }

    /** (a) in DKK: origin/master refused this invoice («ordren balancerer ikke (difference 110,00 DKK)»). */
    public function test_dkk_line_on_the_same_revenue_account_with_another_vat_account_is_posted(): void
    {
        $id = $this->createOrder('DKK', 'DO', [
            self::line(self::REVENUE, self::VAT25, 25, 100),
            self::line(self::REVENUE, self::VAT10, 10, 100),
        ], 200, 35);
        $rows = $this->invoiceRows($id);
        $this->assertSame(self::rows(
            [self::DEBTOR, '235.00', '0.00'],
            [self::REVENUE, '0.00', '100.00'],
            [(string)self::VAT25, '0.00', '25.00'],
            [self::REVENUE, '0.00', '100.00'],
            [(string)self::VAT10, '0.00', '10.00']
        ), $rows);
        $this->assertPreflightMatchesPosting($id, $rows);
    }

    /** @return array<int, string> Ten revenue accounts from the seeded chart of accounts. */
    private static function tenRevenueAccounts(): array
    {
        $rows = CharacterizationEnv::rows(
            self::$tenant,
            "SELECT kontonr FROM kontoplan WHERE kontotype = 'D' AND regnskabsaar = $1 AND kontonr NOT IN (2720, 3610) ORDER BY kontonr LIMIT 10",
            [self::$regnaar]
        );
        return array_map(static fn(array $row): string => (string)$row['kontonr'], $rows);
    }

    /**
     * Codex round 1: ten VAT-free revenue groups at 100.005 each post 100.01, 0.05 more than the debtor's 1000.05.
     * origin/master posts this with 0.05 on the øre difference account; it must not be refused as unbalanced.
     *
     * @return array{0: int, 1: array<int, string>} Order id and the revenue accounts used.
     */
    private function createTenGroupOrder(string $currency, string $art, float $qty): array
    {
        $accounts = self::tenRevenueAccounts();
        $this->assertCount(10, $accounts);
        $lines = [];
        foreach ($accounts as $account) {
            $lines[] = self::line($account, 0, 0, 100.005, $qty);
        }
        return [$this->createOrder($currency, $art, $lines, 1000.05 * $qty, 0), $accounts];
    }

    public function test_dkk_invoice_with_ten_half_ore_revenue_groups_posts_the_rounding_on_the_ore_account(): void
    {
        [$id, $accounts] = $this->createTenGroupOrder('DKK', 'DO', 1);
        $rows = $this->invoiceRows($id);
        $expected = [[self::DEBTOR, '1000.05', '0.00']];
        foreach ($accounts as $account) {
            $expected[] = [$account, '0.00', '100.01'];
        }
        $expected[] = [self::ORE_DIFF, '0.05', '0.00'];
        $this->assertSame($expected, $rows);
        $this->assertPreflightMatchesPosting($id, $rows);
    }

    public function test_dkk_credit_note_with_ten_half_ore_revenue_groups_posts_the_rounding_on_the_ore_account(): void
    {
        [$id, $accounts] = $this->createTenGroupOrder('DKK', 'DK', -1);
        $rows = $this->invoiceRows($id);
        $expected = [[self::DEBTOR, '0.00', '1000.05']];
        foreach ($accounts as $account) {
            $expected[] = [$account, '100.01', '0.00'];
        }
        $expected[] = [self::ORE_DIFF, '0.00', '0.05'];
        $this->assertSame($expected, $rows);
        $this->assertPreflightMatchesPosting($id, $rows);
    }

    /**
     * The same in EUR: 745.04 per group against a debtor of 7450.37 leaves 0.03 while the control sides balance, so it
     * is ledger rounding and is booked once on the øre account, as origin/master's stored-row check booked it
     * (review: not on the currency account).
     */
    public function test_eur_invoice_with_ten_half_cent_revenue_groups_posts_the_rounding_on_the_ore_account(): void
    {
        [$id, $accounts] = $this->createTenGroupOrder('EUR', 'DO', 1);
        $rows = $this->invoiceRows($id);
        $expected = [[self::DEBTOR, '7450.37', '0.00']];
        foreach ($accounts as $account) {
            $expected[] = [$account, '0.00', '745.04'];
        }
        $expected[] = [self::ORE_DIFF, '0.03', '0.00'];
        $this->assertSame($expected, $rows);
        $this->assertPreflightMatchesPosting($id, $rows);
    }

    /**
     * The order must be refused before anything is written: status, invoice number, ledger and open items untouched.
     */
    private function assertRefusedBeforePosting(int $orderId, string $difference): void
    {
        $out = $this->runInvoiceChild('invoice', $orderId);
        $this->assertStringContainsString('balancerer ikke (difference ' . $difference, (string)$out['bogfor']);
        $this->assertSame('1', (string)$out['status'], 'status unchanged');
        $this->assertNull($out['fakturanr'], 'no invoice number');
        $this->assertSame([], CharacterizationEnv::rows(self::$tenant, 'SELECT id FROM transaktioner WHERE ordre_id = $1', [$orderId]), 'no ledger rows');
        $this->assertSame([], CharacterizationEnv::rows(self::$tenant, "SELECT id FROM openpost WHERE refnr = $1", [$orderId]), 'no open items');
    }

    /**
     * Two VAT-free lines whose 3-decimal amounts differ from the 2-decimal header: the pre-flight decides on the
     * net 3-decimal difference rounded once, as origin/master does (Codex round 2).
     */
    private function createCutoffOrder(string $currency, string $art, float $mainPrice, float $qty, ?float $secondPrice = -0.004, float $header = 100): int
    {
        $lines = [self::line(self::REVENUE, 0, 0, $mainPrice, $qty, ['momsfri' => 'on'])];
        if ($secondPrice !== null) {
            $lines[] = self::line(self::REVENUE_EXEMPT, 0, 0, $secondPrice, $qty, ['momsfri' => 'on']);
        }
        return $this->createOrder($currency, $art, $lines, $header * $qty, 0);
    }

    /**
     * Codex round 3: 100.005 - 99.961 = 0.044 passes the pre-flight's own check, but the rounded control sides
     * (100.01 - 99.96 = 0.05) fail the check origin/master makes after posting. Refused before anything is written.
     */
    public function test_dkk_invoice_failing_only_the_rounded_sides_check_is_refused_as_before(): void
    {
        $this->assertRefusedBeforePosting($this->createCutoffOrder('DKK', 'DO', 99.961, 1, -0.005), '0,05 DKK');
    }

    public function test_dkk_credit_note_failing_only_the_rounded_sides_check_is_refused_as_before(): void
    {
        $this->assertRefusedBeforePosting($this->createCutoffOrder('DKK', 'DK', 99.961, -1, -0.005), '-0,05 DKK');
    }

    /**
     * Edge prices around both cutoffs, DKK (0.05) and EUR (one line: 4.00). The decision is origin/master's
     * (checked by running this table on origin/master): refused before anything is written, or posted balanced.
     *
     * @return array<string, array{string, string, float, ?float, float, bool}> currency, art, main price, second price, header, posted
     */
    public static function edgeOrders(): array
    {
        return [
            'DKK net 0.045' => ['DKK', 'DO', 99.959, -0.004, 100, false],
            'DKK net 0.044, sides 0.04' => ['DKK', 'DO', 99.960, -0.004, 100, true],
            'DKK net 0.044, sides 0.05' => ['DKK', 'DO', 99.961, -0.005, 100, false],
            'DKK net 0.043, sides 0.05' => ['DKK', 'DO', 99.962, -0.005, 100, false],
            'DKK net 0.040, sides 0.04' => ['DKK', 'DO', 99.965, -0.005, 100, true],
            'DKK net -0.044, sides -0.04' => ['DKK', 'DO', 100.043, 0.001, 100, true],
            'DKK net -0.045' => ['DKK', 'DO', 100.044, 0.001, 100, false],
            'DKK credit net 0.045' => ['DKK', 'DK', 99.959, -0.004, 100, false],
            'DKK credit net 0.044, sides 0.04' => ['DKK', 'DK', 99.960, -0.004, 100, true],
            'DKK credit net 0.044, sides 0.05' => ['DKK', 'DK', 99.961, -0.005, 100, false],
            'EUR net 4.001, sides 4.01' => ['EUR', 'DO', 99.473, null, 100.01, false],
            'EUR net 3.994, sides 4.00' => ['EUR', 'DO', 99.474, null, 100.01, true],
            'EUR net 4.001, sides 4.00' => ['EUR', 'DO', 99.463, null, 100, true],
            'EUR net 4.008' => ['EUR', 'DO', 99.462, null, 100, false],
        ];
    }

    #[DataProvider('edgeOrders')]
    public function test_edge_orders_are_posted_or_refused_as_before(string $currency, string $art, float $mainPrice, ?float $secondPrice, float $header, bool $posted): void
    {
        $qty = ($art === 'DK') ? -1 : 1;
        $id = $this->createCutoffOrder($currency, $art, $mainPrice, $qty, $secondPrice, $header);
        if (!$posted) {
            $this->assertRefusedBeforePosting($id, '');
            return;
        }
        $rows = $this->invoiceRows($id);
        $this->assertPreflightMatchesPosting($id, $rows);
    }

    /** 100.004 - 99.959 = 0.045 rounds to 0.05: refused, as on origin/master. */
    public function test_dkk_invoice_at_the_cutoff_is_refused_as_before(): void
    {
        $this->assertRefusedBeforePosting($this->createCutoffOrder('DKK', 'DO', 99.959, 1), '0,05 DKK');
    }

    public function test_dkk_credit_note_at_the_cutoff_is_refused_as_before(): void
    {
        $this->assertRefusedBeforePosting($this->createCutoffOrder('DKK', 'DK', 99.959, -1), '-0,05 DKK');
    }

    /** 100.004 - 99.960 = 0.044 rounds to 0.04: posted, with the 0.04 on the øre account, as on origin/master. */
    public function test_dkk_invoice_just_below_the_cutoff_posts_as_before(): void
    {
        $id = $this->createCutoffOrder('DKK', 'DO', 99.960, 1);
        $rows = $this->invoiceRows($id);
        $this->assertSame(self::rows(
            [self::DEBTOR, '100.00', '0.00'],
            [self::REVENUE, '0.00', '99.96'],
            [self::REVENUE_EXEMPT, '0.00', '0.00'],
            [self::ORE_DIFF, '0.00', '0.04']
        ), $rows);
        $this->assertPreflightMatchesPosting($id, $rows);
    }

    public function test_dkk_credit_note_just_below_the_cutoff_posts_as_before(): void
    {
        $id = $this->createCutoffOrder('DKK', 'DK', 99.960, -1);
        $rows = $this->invoiceRows($id);
        $this->assertSame(self::rows(
            [self::DEBTOR, '0.00', '100.00'],
            [self::REVENUE, '99.96', '0.00'],
            [self::REVENUE_EXEMPT, '0.00', '0.00'],
            [self::ORE_DIFF, '0.04', '0.00']
        ), $rows);
        $this->assertPreflightMatchesPosting($id, $rows);
    }

    /** EUR, one line, so the limit is 2 + 2 = 4.00 DKK: (100 - 99.462) x 7.45 = 4.008 rounds to 4.01 and is refused. */
    public function test_eur_invoice_over_its_cutoff_is_refused_as_before(): void
    {
        $this->assertRefusedBeforePosting($this->createCutoffOrder('EUR', 'DO', 99.462, 1, null), '4,01 DKK');
    }

    /** (100 - 99.463) x 7.45 = 4.001 rounds to 4.00: posted, with 4.00 on the currency account. */
    public function test_eur_invoice_at_its_cutoff_posts_as_before(): void
    {
        $id = $this->createCutoffOrder('EUR', 'DO', 99.463, 1, null);
        $rows = $this->invoiceRows($id);
        $this->assertSame(self::rows(
            [self::DEBTOR, '745.00', '0.00'],
            [self::REVENUE, '0.00', '741.00'],
            [self::CURRENCY_DIFF, '0.00', '4.00']
        ), $rows);
        $this->assertPreflightMatchesPosting($id, $rows);
    }

    /**
     * An EUR order delivered and invoiced (status 2, invoice number set) the way the REST send method finds it:
     * header 200.02, two VAT-free lines of 100.01 on 1010 and 1050 (Codex round 4).
     */
    private function createDeliveredEurOrder(float $mainPrice = 100.01, ?float $secondPrice = 100.01, float $header = 200.02): int
    {
        $lines = [self::line(self::REVENUE, 0, 0, $mainPrice, 1, ['momsfri' => 'on'])];
        if ($secondPrice !== null) {
            $lines[] = self::line(self::REVENUE_EXEMPT, 0, 0, $secondPrice, 1, ['momsfri' => 'on']);
        }
        $id = $this->createOrder('EUR', 'DO', $lines, $header, 0);
        CharacterizationEnv::rows(
            self::$tenant,
            "UPDATE ordrer SET status = 2, valutakurs = 745, fakturadate = ordredate, fakturanr = (90000 + id)::text WHERE id = $1",
            [$id]
        );
        CharacterizationEnv::rows(self::$tenant, 'UPDATE ordrelinjer SET leveret = antal, leveres = 0 WHERE ordre_id = $1', [$id]);
        return $id;
    }

    /**
     * Runs bogfor_nu() directly, with no caller transaction, under the given currency and øre difference accounts,
     * and restores the class setup afterwards.
     *
     * @return array{out: array<string, mixed>, rows: array<int, array{0: string, 1: string, 2: string}>, status: string, openItems: int}
     */
    private function postDirectly(int $orderId, string $currencyAccount, string $oreAccount): array
    {
        $t = self::$tenant;
        CharacterizationEnv::rows($t, "UPDATE grupper SET box3 = $1 WHERE art = 'VK' AND box1 = 'EUR'", [$currencyAccount]);
        CharacterizationEnv::rows($t, "UPDATE grupper SET box2 = $1 WHERE art = 'OreDif'", [$oreAccount]);
        try {
            $out = $this->runInvoiceChild('direct', $orderId);
        } finally {
            CharacterizationEnv::rows($t, "UPDATE grupper SET box3 = $1 WHERE art = 'VK' AND box1 = 'EUR'", [self::CURRENCY_DIFF]);
            CharacterizationEnv::rows($t, "UPDATE grupper SET box2 = $1 WHERE art = 'OreDif'", [self::ORE_DIFF]);
        }
        $rows = [];
        foreach (CharacterizationEnv::rows(
            $t,
            "SELECT kontonr, to_char(debet, 'FM999999990.00') AS debet, to_char(kredit, 'FM999999990.00') AS kredit
             FROM transaktioner WHERE ordre_id = $1 ORDER BY id",
            [$orderId]
        ) as $row) {
            $rows[] = [(string)$row['kontonr'], $row['debet'], $row['kredit']];
        }
        $openItems = CharacterizationEnv::one($t, 'SELECT count(*) AS n FROM openpost WHERE refnr = $1', [$orderId]);
        return ['out' => $out, 'rows' => $rows, 'status' => (string)$out['status'], 'openItems' => (int)$openItems['n']];
    }

    /** @return array<string, array{string, string, string}> currency account (VK box3), øre account, account expected for the 0.01 */
    public static function directPostingAccounts(): array
    {
        return [
            'currency account blank: øre account, as before' => ['', self::ORE_DIFF, self::ORE_DIFF],
            'currency account 0: øre account, as before' => ['0', self::ORE_DIFF, self::ORE_DIFF],
            'currency account configured: øre account, as before' => [self::CURRENCY_DIFF, self::ORE_DIFF, self::ORE_DIFF],
            'currency account configured, no øre account: currency account' => [self::CURRENCY_DIFF, '', self::CURRENCY_DIFF],
        ];
    }

    /**
     * The ledger rows' rounding (745.07 + 745.07 against 1490.15) with balanced control sides: posted in full,
     * with the 0.01 on the øre account, as origin/master's stored-row check booked it, or on the currency account
     * when there is no usable øre account (review).
     */
    #[DataProvider('directPostingAccounts')]
    public function test_direct_posting_books_the_rounding_on_a_usable_account(string $currencyAccount, string $oreAccount, string $expectedAccount): void
    {
        $id = $this->createDeliveredEurOrder();
        $result = $this->postDirectly($id, $currencyAccount, $oreAccount);
        $this->assertSame('OK', $result['out']['bogfor']);
        $this->assertSame('4', $result['status']);
        $this->assertSame(1, $result['openItems']);
        $this->assertSame(self::rows(
            [self::DEBTOR, '1490.15', '0.00'],
            [self::REVENUE, '0.00', '745.07'],
            [self::REVENUE_EXEMPT, '0.00', '745.07'],
            [$expectedAccount, '0.00', '0.01']
        ), $result['rows']);
    }

    /**
     * The øre fallback is checked in kontoplan too (Codex round 5): an OreDif account that does not exist
     * (999991) with no usable currency account is refused before anything is written.
     */
    public function test_direct_posting_with_a_nonexistent_ore_account_changes_nothing(): void
    {
        $id = $this->createDeliveredEurOrder();
        $result = $this->postDirectly($id, '0', '999991');
        $this->assertStringContainsString('Manglende kontonummer til &oslash;redifferencer', (string)$result['out']['bogfor']);
        $this->assertSame('2', $result['status']);
        $this->assertSame(0, $result['openItems']);
        $this->assertSame([], $result['rows']);
    }

    /** Neither a currency nor an øre account: refused before anything is written, the order unchanged. */
    public function test_direct_posting_without_a_usable_difference_account_changes_nothing(): void
    {
        $id = $this->createDeliveredEurOrder();
        $result = $this->postDirectly($id, '0', '');
        $this->assertStringContainsString('Manglende kontonummer til &oslash;redifferencer', (string)$result['out']['bogfor']);
        $this->assertSame('2', $result['status']);
        $this->assertSame(0, $result['openItems']);
        $this->assertSame([], $result['rows']);
    }

    /**
     * The rounded control sides differ (745.08 - 741.08 = 4.00, within the limit), which the currency account must
     * take, as before: without one the order is refused before anything is written (origin/master refused it after
     * writing). With one, it is posted in full.
     */
    public function test_direct_posting_with_a_control_difference_needs_the_currency_account(): void
    {
        $id = $this->createDeliveredEurOrder(99.474, null, 100.01);
        $result = $this->postDirectly($id, '0', self::ORE_DIFF);
        $this->assertSame('Kontonr 0 (kursdiff) eksisterer ikke', (string)$result['out']['bogfor']);
        $this->assertSame('2', $result['status']);
        $this->assertSame(0, $result['openItems']);
        $this->assertSame([], $result['rows']);

        $result = $this->postDirectly($id, self::CURRENCY_DIFF, self::ORE_DIFF);
        $this->assertSame('OK', $result['out']['bogfor']);
        $this->assertSame('4', $result['status']);
        $this->assertSame(1, $result['openItems']);
        $this->assertSame(self::rows(
            [self::DEBTOR, '745.07', '0.00'],
            [self::REVENUE, '0.00', '741.08'],
            [self::CURRENCY_DIFF, '0.00', '3.99']
        ), $result['rows']);
    }

    /**
     * Control difference within the limits, posted rows that balance (Codex round 6): no difference row is written,
     * so no difference account is needed, whatever VK box3 says.
     *
     * The EUR invoice at rate 100 had a control difference while its VAT was not allocated at rate 100; since it is
     * allocated (CodeRabbit), its control totals balance and its rows are the same.
     *
     * @return array<string, array{string, float, array<int, array<string, mixed>>, float, float, string, string, array<int, array{0: string, 1: string, 2: string}>, bool}>
     *         currency, rate, lines, header net, header VAT, VK box3, OreDif box2, expected rows, control totals differ
     */
    public static function controlDifferenceWithoutRounding(): array
    {
        $eur = [self::line(self::REVENUE, self::VAT25, 25, 0.169)];
        $eurRows = [[self::DEBTOR, '1.56', '0.00'], [self::REVENUE, '0.00', '1.26'], [(string)self::VAT25, '0.00', '0.30']];
        $rate100 = [self::line(self::REVENUE, self::VAT25, 25, 100.003), self::line(self::REVENUE, self::VAT10, 10, 0.001)];
        $rate100Rows = [[self::DEBTOR, '125.00', '0.00'], [self::REVENUE, '0.00', '100.00'], [(string)self::VAT25, '0.00', '25.00'], [self::REVENUE, '0.00', '0.00']];
        $dkk = [self::line(self::REVENUE, 0, 0, 50.004, 1, ['momsfri' => 'on']), self::line(self::REVENUE_EXEMPT, 0, 0, 50.004, 1, ['momsfri' => 'on'])];
        $dkkRows = [[self::DEBTOR, '100.00', '0.00'], [self::REVENUE, '0.00', '50.00'], [self::REVENUE_EXEMPT, '0.00', '50.00']];
        $cases = [];
        foreach (['blank' => '', '0' => '0', 'configured' => self::CURRENCY_DIFF] as $name => $box3) {
            $cases["EUR 0.169 at 745, box3 $name"] = ['EUR', 745, $eur, 0.17, 0.04, $box3, self::ORE_DIFF, $eurRows, true];
            $cases["EUR at rate 100, mixed VAT, box3 $name"] = ['EUR', 100, $rate100, 100.00, 25.00, $box3, self::ORE_DIFF, $rate100Rows, false];
            $cases["DKK two groups at 50.004, box3 $name"] = ['DKK', 100, $dkk, 100.00, 0, $box3, self::ORE_DIFF, $dkkRows, true];
        }
        $cases['DKK two groups at 50.004, no øre account'] = ['DKK', 100, $dkk, 100.00, 0, '0', '', $dkkRows, true];
        return $cases;
    }

    /**
     * @param array<int, array<string, mixed>> $lines
     * @param array<int, array{0: string, 1: string, 2: string}> $expectedRows
     */
    #[DataProvider('controlDifferenceWithoutRounding')]
    public function test_control_difference_with_balanced_rows_posts_without_a_difference_account(string $currency, float $rate, array $lines, float $net, float $vat, string $currencyAccount, string $oreAccount, array $expectedRows, bool $controlDiffers): void
    {
        $id = $this->createOrder($currency, 'DO', $lines, $net, $vat);
        CharacterizationEnv::rows(
            self::$tenant,
            "UPDATE ordrer SET status = 2, valutakurs = $2, fakturadate = ordredate, fakturanr = (90000 + id)::text WHERE id = $1",
            [$id, $rate]
        );
        $result = $this->postDirectly($id, $currencyAccount, $oreAccount);
        $this->assertSame('OK', $result['out']['bogfor']);
        $this->assertSame('4', $result['status']);
        $this->assertSame(1, $result['openItems']);
        $this->assertSame($expectedRows, $result['rows']);
        $preflight = $this->runInvoiceChild('preflight', $id)['preflight'];
        $this->assertEqualsWithDelta(0.0, (float)$preflight['rounding'], 0.001, 'the posted rows balance by themselves');
        $controlDifference = abs((float)$preflight['difference']) + abs((float)$preflight['sideDifference']);
        if ($controlDiffers) {
            $this->assertGreaterThan(0.0, $controlDifference, 'the control totals differ');
        } else {
            $this->assertEqualsWithDelta(0.0, $controlDifference, 0.001, 'the control totals balance');
        }
    }

    /**
     * Two tied lines on 1010 (VAT account 0, qty 0.200): first one with an amount discount type and project NULL,
     * then one with a percentage discount type and project ''. The old code summed them in table order, which the
     * query plan decides (and bogfor_nu()'s NULL-project normalisation changes). MB-80 sums them in line order (id),
     * on any plan: EUR (Codex round 7) 100.010 → 745.07 as the debtor; DKK (Codex round 8) 100.004 → 100.00, where
     * origin/master gives 100.01 on a sequential plan and 100.00 on an index plan.
     *
     * @return array<string, array{string, float, float, float, array<int, array{0: string, 1: string, 2: string}>, string}>
     *         currency, second price, header net, rate, expected rows, PGOPTIONS
     */
    public static function tiedLinesOnBothPlans(): array
    {
        $plans = [
            'sequential scan' => '-c enable_indexscan=off -c enable_bitmapscan=off -c enable_indexonlyscan=off',
            'index scan' => '-c enable_seqscan=off',
        ];
        $cases = [];
        foreach ($plans as $plan => $options) {
            $cases["EUR, $plan"] = ['EUR', 500.053, 100.01, 745, [[self::DEBTOR, '745.07', '0.00'], [self::REVENUE, '0.00', '745.07']], $options];
            $cases["DKK, $plan"] = ['DKK', 500.023, 100.00, 100, [[self::DEBTOR, '100.00', '0.00'], [self::REVENUE, '0.00', '100.00']], $options];
        }
        return $cases;
    }

    /** @param array<int, array{0: string, 1: string, 2: string}> $expectedRows */
    #[DataProvider('tiedLinesOnBothPlans')]
    public function test_tied_lines_are_summed_in_line_order_on_any_query_plan(string $currency, float $secondPrice, float $header, float $rate, array $expectedRows, string $planOptions): void
    {
        $id = $this->createOrder($currency, 'DO', [
            self::line(self::REVENUE, 0, 0, -0.001, 0.2, ['rabatart' => 'amount', 'projekt' => null]),
            self::line(self::REVENUE, 0, 0, $secondPrice, 0.2),
        ], $header, 0);
        CharacterizationEnv::rows(
            self::$tenant,
            "UPDATE ordrer SET status = 2, valutakurs = $2, fakturadate = ordredate, fakturanr = (90000 + id)::text WHERE id = $1",
            [$id, $rate]
        );
        $saved = getenv('PGOPTIONS');
        putenv('PGOPTIONS=' . trim((string)$saved . ' ' . $planOptions));
        try {
            $result = $this->postDirectly($id, '0', '');
        } finally {
            putenv($saved === false ? 'PGOPTIONS' : 'PGOPTIONS=' . $saved);
        }
        $this->assertSame('OK', $result['out']['bogfor']);
        $this->assertSame('4', $result['status']);
        $this->assertSame(1, $result['openItems']);
        $this->assertSame($expectedRows, $result['rows']);
    }

    /** A real header/line discrepancy (VAT 26.00 on the order, 25.00 on its lines) is still refused before anything is written. */
    public function test_dkk_invoice_with_a_real_vat_difference_is_refused_before_posting(): void
    {
        $id = $this->createOrder('DKK', 'DO', [
            self::line(self::REVENUE, self::VAT25, 25, 100),
            self::line(self::REVENUE_EXEMPT, 0, 0, 50, 1, ['momsfri' => 'on']),
        ], 150, 26.00);
        $out = $this->runInvoiceChild('invoice', $id);
        $this->assertStringContainsString('balancerer ikke (difference 1,00 DKK)', (string)$out['bogfor']);
        $this->assertNotSame('4', (string)$out['status'], 'the order is not invoiced');
        $this->assertSame([], CharacterizationEnv::rows(self::$tenant, 'SELECT id FROM transaktioner WHERE ordre_id = $1', [$id]), 'nothing is posted');
    }

    /** Two accounts each rounding 2.5025 VAT down: the invoice's 5.01 leaves 0.01 on the øre difference account, as before. */
    public function test_dkk_invoice_with_an_ore_difference_posts_as_before(): void
    {
        $id = $this->createOrder('DKK', 'DO', [
            self::line(self::REVENUE, self::VAT25, 25, 10.01),
            self::line(self::REVENUE_ABROAD, self::VAT25, 25, 10.01),
        ], 20.02, 5.01);
        $rows = $this->invoiceRows($id);
        $this->assertSame(self::rows(
            [self::DEBTOR, '25.03', '0.00'],
            [self::REVENUE, '0.00', '10.01'],
            [(string)self::VAT25, '0.00', '2.50'],
            [self::REVENUE_ABROAD, '0.00', '10.01'],
            [(string)self::VAT25, '0.00', '2.50'],
            [self::ORE_DIFF, '0.00', '0.01']
        ), $rows);
        $this->assertPreflightMatchesPosting($id, $rows);
    }

    /**
     * Runs $fn with OreDif box2 set to $account and restores the class setup afterwards.
     *
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    private function withOreAccount(string $account, callable $fn)
    {
        CharacterizationEnv::rows(self::$tenant, "UPDATE grupper SET box2 = $1 WHERE art = 'OreDif'", [$account]);
        try {
            return $fn();
        } finally {
            CharacterizationEnv::rows(self::$tenant, "UPDATE grupper SET box2 = $1 WHERE art = 'OreDif'", [self::ORE_DIFF]);
        }
    }

    /**
     * Review (Hugin, risk 1): the same invoice as test_eur_invoice_with_two_vat_rates_posts_each_rate_rounded_in_euro,
     * but the lines have no VAT account, so bogfor_nu() posts each line's VAT on its revenue account's VAT account
     * (kontoplan.moms S1 -> 7680, S2 -> 7700). Each VAT account is rounded in euro first, exactly as with explicit
     * VAT accounts. Before the review fix both shared one bucket and posted 1862.55 and 745.02.
     */
    public function test_eur_invoice_with_two_vat_rates_and_no_vat_account_on_the_lines_posts_each_rate_rounded_in_euro(): void
    {
        $t = self::$tenant;
        $before = CharacterizationEnv::rows(
            $t,
            'SELECT kontonr, moms FROM kontoplan WHERE kontonr IN ($1, $2) AND regnskabsaar = $3',
            [self::REVENUE, self::REVENUE_ABROAD, self::$regnaar]
        );
        $this->assertCount(2, $before);
        CharacterizationEnv::rows($t, "UPDATE kontoplan SET moms = 'S1' WHERE kontonr = $1 AND regnskabsaar = $2", [self::REVENUE, self::$regnaar]);
        CharacterizationEnv::rows($t, "UPDATE kontoplan SET moms = 'S2' WHERE kontonr = $1 AND regnskabsaar = $2", [self::REVENUE_ABROAD, self::$regnaar]);
        try {
            $id = $this->createOrder('EUR', 'DO', [
                self::line(self::REVENUE, 0, 25, 1000.02),
                self::line(self::REVENUE_ABROAD, 0, 10, 1000.02),
            ], 2000.04, 350.01);
            $rows = $this->invoiceRows($id);
            $this->assertSame(self::rows(
                [self::DEBTOR, '17507.87', '0.00'],
                [self::REVENUE, '0.00', '7450.15'],
                [(string)self::VAT25, '0.00', '1862.57'],
                [self::REVENUE_ABROAD, '0.00', '7450.15'],
                [(string)self::VAT10, '0.00', '745.00']
            ), $rows);
            $this->assertPreflightMatchesPosting($id, $rows);
        } finally {
            foreach ($before as $row) {
                CharacterizationEnv::rows(
                    $t,
                    'UPDATE kontoplan SET moms = $1 WHERE kontonr = $2 AND regnskabsaar = $3',
                    [$row['moms'], $row['kontonr'], self::$regnaar]
                );
            }
        }
    }

    /**
     * Review (Hugin, risk 2): a ledger-only rounding (the control sides balance, the posted 2-decimal rows do not:
     * ten groups at 100.005) on an øre account that exists but is not kontotype D. origin/master's stored-row check
     * posted it there whatever the type; it still does.
     */
    public function test_dkk_ledger_only_rounding_posts_on_an_existing_ore_account_of_any_type(): void
    {
        [$id, $accounts] = $this->createTenGroupOrder('DKK', 'DO', 1);
        $rows = $this->withOreAccount(self::ORE_DIFF_STATUS, fn() => $this->invoiceRows($id));
        $expected = [[self::DEBTOR, '1000.05', '0.00']];
        foreach ($accounts as $account) {
            $expected[] = [$account, '0.00', '100.01'];
        }
        $expected[] = [self::ORE_DIFF_STATUS, '0.05', '0.00'];
        $this->assertSame($expected, $rows);
    }

    /** The same for a foreign invoice without a usable currency account, sent directly (the REST send). */
    public function test_eur_direct_ledger_only_rounding_posts_on_an_existing_ore_account_of_any_type(): void
    {
        $id = $this->createDeliveredEurOrder();
        $result = $this->postDirectly($id, '0', self::ORE_DIFF_STATUS);
        $this->assertSame('OK', $result['out']['bogfor']);
        $this->assertSame('4', $result['status']);
        $this->assertSame(1, $result['openItems']);
        $this->assertSame(self::rows(
            [self::DEBTOR, '1490.15', '0.00'],
            [self::REVENUE, '0.00', '745.07'],
            [self::REVENUE_EXEMPT, '0.00', '745.07'],
            [self::ORE_DIFF_STATUS, '0.00', '0.01']
        ), $result['rows']);
    }

    /**
     * A control difference (the rounded sides differ by 0.04) still needs a kontotype D øre account, as origin/master's
     * øre difference posting required (it refused after writing). Refused before anything is written.
     */
    public function test_dkk_control_difference_on_an_ore_account_that_is_not_kontotype_d_is_refused_before_writing(): void
    {
        $id = $this->createCutoffOrder('DKK', 'DO', 99.960, 1);
        $out = $this->withOreAccount(self::ORE_DIFF_STATUS, fn() => $this->runInvoiceChild('invoice', $id));
        $this->assertStringContainsString('Manglende kontonummer til &oslash;redifferencer', (string)$out['bogfor']);
        $this->assertNotSame('4', (string)$out['status'], 'the order is not invoiced');
        $this->assertSame([], CharacterizationEnv::rows(self::$tenant, 'SELECT id FROM transaktioner WHERE ordre_id = $1', [$id]), 'no ledger rows');
        $this->assertSame([], CharacterizationEnv::rows(self::$tenant, 'SELECT id FROM openpost WHERE refnr = $1', [$id]), 'no open items');
    }

    /** @return array<string, array{array<int, array<string, mixed>>, float, float}> lines, header net, header VAT */
    public static function billedPercentOrders(): array
    {
        return [
            'one line at 100%, one at 0% on another account' => [[
                ['1010', 100, ['procent' => 100]],
                ['1200', 100, ['procent' => 0]],
            ], 100, 25],
            'one line billed at 50%' => [[['1010', 200, ['procent' => 50]]], 100, 25],
        ];
    }

    /**
     * CodeRabbit: the VAT of a line is on its billed part (procent), as on the invoice (momsupdat()). A line billed
     * at 0% posts nothing; before the fix its full VAT made a VAT-only group and the invoice was refused (25,00 DKK);
     * origin/master refused the 50% line the same way (VAT on the whole line).
     *
     * @param array<int, array{0: string, 1: float, 2: array<string, mixed>}> $lines
     */
    #[DataProvider('billedPercentOrders')]
    public function test_dkk_invoice_posts_the_vat_of_the_billed_part_of_each_line(array $lines, float $net, float $vat): void
    {
        $orderLines = [];
        foreach ($lines as [$account, $price, $extra]) {
            $orderLines[] = self::line($account, self::VAT25, 25, $price, 1, $extra);
        }
        $id = $this->createOrder('DKK', 'DO', $orderLines, $net, $vat);
        $rows = $this->invoiceRows($id);
        $this->assertSame(self::rows(
            [self::DEBTOR, '125.00', '0.00'],
            [self::REVENUE, '0.00', '100.00'],
            [(string)self::VAT25, '0.00', '25.00']
        ), $rows);
        $this->assertPreflightMatchesPosting($id, $rows);
    }

    /**
     * CodeRabbit: a VAT-only group (net 0, VAT 25) on an account without a VAT code and a line without a VAT
     * account is refused before anything is written, also when bogfor_nu() runs without a caller transaction
     * (the REST send). Before, the debtor row and the open item were written first.
     */
    public function test_vat_only_group_on_an_account_without_a_vat_code_is_refused_before_writing(): void
    {
        $id = $this->createOrder('DKK', 'DO', [
            self::line(self::REVENUE_EXEMPT, 0, 25, 100),
            self::line(self::REVENUE_EXEMPT, 0, 25, -100, 1, ['momsfri' => 'on']),
        ], 0, 25.00);
        CharacterizationEnv::rows(
            self::$tenant,
            "UPDATE ordrer SET status = 2, valutakurs = 100, fakturadate = ordredate, fakturanr = (90000 + id)::text WHERE id = $1",
            [$id]
        );
        CharacterizationEnv::rows(self::$tenant, 'UPDATE ordrelinjer SET leveret = antal, leveres = 0 WHERE ordre_id = $1', [$id]);
        $result = $this->postDirectly($id, self::CURRENCY_DIFF, self::ORE_DIFF);
        $this->assertSame(
            'Kontroller moms & momsopsætning: kontonr ' . self::REVENUE_EXEMPT . " har ingen momskode, men ordre $id har en linje med moms",
            (string)$result['out']['bogfor']
        );
        $this->assertSame('2', $result['status']);
        $this->assertSame(0, $result['openItems']);
        $this->assertSame([], $result['rows']);
    }

    /**
     * CodeRabbit: the project code reaches SQL with its bytes unchanged. db_escape_string() converts a value that is
     * not valid UTF-8 from Windows-1252, so on a LATIN9 connection 'Å1' (C5 31) became C3 85 31 and matched nothing.
     */
    public function test_project_code_is_quoted_with_its_latin9_bytes_unchanged(): void
    {
        require_once CharacterizationEnv::repoRoot() . '/includes/salesPostingVat.php';
        $latin9 = CharacterizationEnv::connect(CharacterizationEnv::testDb());
        $this->assertSame(0, pg_set_client_encoding($latin9, 'LATIN9'));
        $saved = [$GLOBALS['connection'] ?? null, $GLOBALS['db_type'] ?? null];
        $GLOBALS['connection'] = $latin9;
        $GLOBALS['db_type'] = 'postgres';
        try {
            $this->assertSame("\xC5" . '1', salesPostingSqlText("\xC5" . '1'));
            $this->assertSame("O''Brien", salesPostingSqlText("O'Brien"));
            $this->assertSame('', salesPostingSqlText(null));
            $row = pg_fetch_assoc(pg_query($latin9, "SELECT '" . salesPostingSqlText("\xC5" . '1') . "' = chr(197) || '1' AS same"));
            $this->assertSame('t', $row['same'], 'the server reads Å1');
        } finally {
            [$GLOBALS['connection'], $GLOBALS['db_type']] = $saved;
            pg_close($latin9);
        }
    }

    /**
     * Codex round 11: an EUR invoice with net 100.00 and stated VAT 25.25 against 25.00 on its one billed line is a
     * real difference. The pre-flight declines the VAT allocation, so the existing difference rules decide, with or
     * without 50 lines billed at 0% on the same accounts (before, they widened the tolerance to 0.26 and the 0.25
     * went onto the VAT account).
     */
    public function test_unbilled_lines_do_not_let_a_real_vat_difference_into_the_allocation(): void
    {
        foreach ([0, 50] as $unbilled) {
            $lines = [self::line(self::REVENUE, self::VAT25, 25, 100)];
            for ($n = 0; $n < $unbilled; $n++) {
                $lines[] = self::line(self::REVENUE, self::VAT25, 25, 100, 1, ['procent' => 0]);
            }
            $id = $this->createOrder('EUR', 'DO', $lines, 100, 25.25);
            CharacterizationEnv::rows(self::$tenant, 'UPDATE ordrer SET valutakurs = 745 WHERE id = $1', [$id]);
            $out = $this->runInvoiceChild('preflight', $id);
            $this->assertNull($out['preflight']['vatAllocations'], "allocation declined with $unbilled unbilled lines");
        }
    }

    /**
     * Codex round 12: the same real 0.25 EUR difference (net 100.00, stated VAT 25.25, one line at 25%) with 50
     * fully billed lines at VAT rate 0 (+1.00 / -1.00 in pairs, momsfri blank, the rate read back as '0.000') on the
     * same accounts. They carry no VAT, so they do not widen the tolerance: the allocation is declined and the
     * invoice posts as without them, with 1.86 on the currency difference account (on 3054529bc all 188.11 went onto 7680).
     * Posted directly (the REST send), as momsupdat() in the order page path would rewrite the single-rate header VAT.
     */
    public function test_zero_rate_lines_do_not_let_a_real_vat_difference_into_the_allocation(): void
    {
        foreach ([0, 50] as $zeroRate) {
            $lines = [self::line(self::REVENUE, self::VAT25, 25, 100)];
            for ($n = 0; $n < $zeroRate; $n++) {
                $lines[] = self::line(self::REVENUE, self::VAT25, 0, ($n % 2) ? -1 : 1);
            }
            $id = $this->createOrder('EUR', 'DO', $lines, 100, 25.25);
            CharacterizationEnv::rows(
                self::$tenant,
                "UPDATE ordrer SET status = 2, valutakurs = 745, fakturadate = ordredate, fakturanr = (90000 + id)::text WHERE id = $1",
                [$id]
            );
            CharacterizationEnv::rows(self::$tenant, 'UPDATE ordrelinjer SET leveret = antal, leveres = 0 WHERE ordre_id = $1', [$id]);
            $out = $this->runInvoiceChild('preflight', $id);
            $this->assertNull($out['preflight']['vatAllocations'], "allocation declined with $zeroRate zero-rate lines");
            $this->assertSame(1, $out['preflight']['postingLines']['groups'][1][1][1]['vatLines']);
            $this->assertEqualsWithDelta(1.86, (float)$out['preflight']['rounding'], 0.001);
            $result = $this->postDirectly($id, self::CURRENCY_DIFF, self::ORE_DIFF);
            $this->assertSame('OK', $result['out']['bogfor']);
            $this->assertSame('4', $result['status']);
            $this->assertSame(1, $result['openItems']);
            $rows = $result['rows'];
            $this->assertSame(self::rows(
                [self::DEBTOR, '933.11', '0.00'],
                [self::REVENUE, '0.00', '745.00'],
                [(string)self::VAT25, '0.00', '186.25'],
                [self::CURRENCY_DIFF, '0.00', '1.86']
            ), $rows, "$zeroRate zero-rate lines");
        }
    }

    /**
     * A settled POS sale paid in cash, as the till leaves it before posting, on a till set up like
     * PosCardPostingCharacterizationTest's (cash account 58200, till 1, VAT code 1).
     *
     * @param array<int, array<string, mixed>> $lines
     */
    private function createPosSale(array $lines, float $sum, float $vat): int
    {
        $t = self::$tenant;
        $year = self::$regnaar;
        if (!CharacterizationEnv::one($t, "SELECT id FROM grupper WHERE art = 'POS' AND kodenr = '1' AND fiscal_year = $1", [$year])) {
            if (!CharacterizationEnv::one($t, 'SELECT id FROM kontoplan WHERE kontonr = 58200 AND regnskabsaar = $1', [$year])) {
                CharacterizationEnv::rows($t, "INSERT INTO kontoplan (kontonr, beskrivelse, kontotype, regnskabsaar, moms, saldo) VALUES (58200, 'Kasse', 'S', $1, '', 0)", [$year]);
            }
            CharacterizationEnv::rows(
                $t,
                "INSERT INTO grupper (beskrivelse, art, kodenr, fiscal_year, box1, box2, box4, box5, box6, box7, box9)
                 VALUES ('POS', 'POS', '1', $1, '1', '58200', '1', '', '', '1', '')",
                [$year]
            );
            CharacterizationEnv::rows($t, "INSERT INTO grupper (beskrivelse, art, kodenr, fiscal_year, box6, box9) VALUES ('POS', 'POS', '2', $1, '', '58200')", [$year]);
        }
        $order = CharacterizationEnv::one(
            $t,
            "INSERT INTO ordrer (art, status, ordrenr, ordredate, levdate, fakturadate, sum, moms, betalt, felt_1, felt_2, felt_3, felt_4,
                                 felt_5, ref, tidspkt, valuta, valutakurs, momssats, konto_id, kontonr, firmanavn, betalingsbet)
             VALUES ('PO', 3, (SELECT coalesce(max(ordrenr), 0) + 1 FROM ordrer WHERE art = 'PO'), CURRENT_DATE, CURRENT_DATE, CURRENT_DATE,
                     $1, $2, $3, 'Kontant', $4, '', '0', '1', '', '12:00', 'DKK', 100, 25, 0, '', '', 'Kontant')
             RETURNING id",
            [$sum, $vat, $sum + $vat, (string)($sum + $vat)]
        );
        $id = (int)$order['id'];
        $posnr = 0;
        foreach ($lines as $line) {
            $posnr++;
            CharacterizationEnv::rows(
                $t,
                "INSERT INTO ordrelinjer (ordre_id, posnr, beskrivelse, antal, pris, rabat, rabatart, momssats, momsfri, procent, bogf_konto, vat_account, projekt, leveres, leveret)
                 VALUES ($1, $2, 'MB-80 POS linje', $3, $4, 0, '', $5, $6, 100, $7, $8, '', $3, $3)",
                [$id, $posnr, $line['antal'], $line['pris'], $line['momssats'], $line['momsfri'], $line['bogf_konto'], $line['vat_account']]
            );
        }
        CharacterizationEnv::rows($t, "INSERT INTO pos_betalinger (ordre_id, betalingstype, amount, valuta, valutakurs) VALUES ($1, 'Kontant', $2, 'DKK', 100)", [$id, $sum + $vat]);
        return $id;
    }

    /** @return array{out: array<string, mixed>, rows: int, openItems: int, status: array<int, string>} */
    private function postPosDirectly(string $ids): array
    {
        $t = self::$tenant;
        $before = (int)CharacterizationEnv::one($t, 'SELECT coalesce(max(id), 0) AS id FROM transaktioner')['id'];
        $res = CharacterizationEnv::runChild(__DIR__ . '/../../support/run_order_invoice.php', ['pos-direct', $ids, CharacterizationEnv::testDb()]);
        $lines = array_values(array_filter(explode("\n", trim($res['stdout']))));
        $out = $lines !== [] ? json_decode(end($lines), true) : null;
        $this->assertIsArray($out, "runner must emit JSON (stdout: {$res['stdout']} stderr: {$res['stderr']})");
        $status = [];
        foreach (explode(',', $ids) as $id) {
            $status[] = (string)CharacterizationEnv::one($t, 'SELECT status FROM ordrer WHERE id = $1', [(int)$id])['status'];
        }
        return [
            'out' => $out,
            'rows' => (int)CharacterizationEnv::one($t, 'SELECT count(*) AS n FROM transaktioner WHERE id > $1', [$before])['n'],
            'openItems' => (int)CharacterizationEnv::one($t, 'SELECT count(*) AS n FROM openpost WHERE refnr = ANY($1::int[])', ['{' . $ids . '}'])['n'],
            'status' => $status,
        ];
    }

    /**
     * Saul / CodeRabbit (r4737396290): a POS sale has no pre-flight plan, so the VAT account of a VAT-only group
     * (100 with VAT and -100 VAT-free on 1050, which has no VAT code, and no VAT account on the lines) was only looked
     * up in the posting loop, after the till's rows were written. Posted without a caller transaction (the day-end
     * count, a single sale and two sales together): refused before any ledger row, the sales unchanged.
     */
    public function test_pos_vat_only_group_on_an_account_without_a_vat_code_is_refused_before_writing(): void
    {
        $vatOnly = [
            self::line(self::REVENUE_EXEMPT, 0, 25, 100),
            self::line(self::REVENUE_EXEMPT, 0, 25, -100, 1, ['momsfri' => 'on']),
        ];
        $single = $this->createPosSale($vatOnly, 0, 25);
        $result = $this->postPosDirectly((string)$single);
        $this->assertSame(
            'Kontroller moms & momsopsætning: kontonr ' . self::REVENUE_EXEMPT . " har ingen momskode, men ordre $single har en linje med moms",
            (string)$result['out']['bogfor']
        );
        $this->assertSame(0, $result['rows'], 'no ledger rows');
        $this->assertSame(['3'], $result['status'], 'the sale is not posted');

        $ordinary = $this->createPosSale([self::line(self::REVENUE, self::VAT25, 25, 100)], 100, 25);
        $vatOnlyToo = $this->createPosSale($vatOnly, 0, 25);
        $ids = "$ordinary,$vatOnlyToo";
        $result = $this->postPosDirectly($ids);
        $this->assertSame(
            'Kontroller moms & momsopsætning: kontonr ' . self::REVENUE_EXEMPT . " har ingen momskode, men ordre $ids har en linje med moms",
            (string)$result['out']['bogfor']
        );
        $this->assertSame(0, $result['rows'], 'no ledger rows for the batch');
        $this->assertSame(['3', '3'], $result['status'], 'neither sale is posted');
    }

    /** The same till posts an ordinary sale and a correctly set up VAT-only group as before (cash 125 / revenue 100 / VAT 25). */
    public function test_pos_sale_with_vat_accounts_set_up_posts_as_before(): void
    {
        $id = $this->createPosSale([self::line(self::REVENUE, self::VAT25, 25, 100)], 100, 25);
        $result = $this->postPosDirectly((string)$id);
        $this->assertSame('OK', (string)$result['out']['bogfor']);
        $rows = CharacterizationEnv::rows(
            self::$tenant,
            "SELECT kontonr, to_char(debet, 'FM999999990.00') AS debet, to_char(kredit, 'FM999999990.00') AS kredit
             FROM transaktioner WHERE ordre_id = $1 ORDER BY id",
            [$id]
        );
        $this->assertSame(
            [['58200', '125.00', '0.00'], [self::REVENUE, '0.00', '100.00'], [(string)self::VAT25, '0.00', '25.00']],
            array_map(static fn(array $r): array => [(string)$r['kontonr'], $r['debet'], $r['kredit']], $rows)
        );
    }

    /**
     * Runs $fn while a trigger runs $statement at every ledger row (BEFORE INSERT on transaktioner), so the setup
     * changes between the check before writing and the posting loop. The trigger must be created, and it is dropped
     * afterwards, also when its creation fails half way (CodeRabbit).
     *
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    private function withStatementAtTheFirstRow(string $statement, callable $fn)
    {
        $t = self::$tenant;
        try {
            $created = @pg_query($t, "CREATE OR REPLACE FUNCTION mb80_first_row() RETURNS trigger AS $$
                BEGIN $statement; RETURN NEW; END $$ LANGUAGE plpgsql");
            $this->assertNotFalse($created, 'trigger function created: ' . pg_last_error($t));
            $created = @pg_query($t, 'CREATE TRIGGER mb80_first_row BEFORE INSERT ON transaktioner FOR EACH ROW EXECUTE FUNCTION mb80_first_row()');
            $this->assertNotFalse($created, 'trigger created: ' . pg_last_error($t));
            return $fn();
        } finally {
            pg_query($t, 'DROP TRIGGER IF EXISTS mb80_first_row ON transaktioner');
            pg_query($t, 'DROP FUNCTION IF EXISTS mb80_first_row()');
        }
    }

    /**
     * Runs $fn while a trigger clears the VAT code of $account at the first ledger row. The account's VAT code is set
     * to $vatCode first; after $fn the code must be blank (the trigger ran), and it is restored in any case.
     *
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    private function withVatCodeClearedAtTheFirstRow(string $account, string $vatCode, callable $fn)
    {
        $t = self::$tenant;
        $before = CharacterizationEnv::one($t, 'SELECT moms FROM kontoplan WHERE kontonr = $1 AND regnskabsaar = $2', [$account, self::$regnaar]);
        $this->assertIsArray($before);
        try {
            CharacterizationEnv::rows($t, 'UPDATE kontoplan SET moms = $1 WHERE kontonr = $2 AND regnskabsaar = $3', [$vatCode, $account, self::$regnaar]);
            $result = $this->withStatementAtTheFirstRow("UPDATE kontoplan SET moms = '' WHERE kontonr = " . (int)$account, $fn);
            $after = CharacterizationEnv::one($t, 'SELECT moms FROM kontoplan WHERE kontonr = $1 AND regnskabsaar = $2', [$account, self::$regnaar]);
            $this->assertSame('', trim((string)$after['moms']), 'the trigger cleared the VAT code during the posting');
            return $result;
        } finally {
            CharacterizationEnv::rows($t, 'UPDATE kontoplan SET moms = $1 WHERE kontonr = $2 AND regnskabsaar = $3', [$before['moms'], $account, self::$regnaar]);
        }
    }

    /**
     * Codex round 14: a line without a VAT account on 1010 (VAT code S1 -> 7680), posted directly (the REST send).
     * The VAT code is cleared at the first ledger row; the posting uses the account found before writing (7680)
     * and is complete. When it looked the account up again in the loop, the debtor and revenue rows and the open
     * item were left and the posting was refused.
     */
    public function test_direct_posting_uses_the_vat_account_found_before_writing(): void
    {
        $id = $this->createOrder('DKK', 'DO', [self::line(self::REVENUE, 0, 25, 100)], 100, 25);
        CharacterizationEnv::rows(
            self::$tenant,
            "UPDATE ordrer SET status = 2, valutakurs = 100, fakturadate = ordredate, fakturanr = (90000 + id)::text WHERE id = $1",
            [$id]
        );
        CharacterizationEnv::rows(self::$tenant, 'UPDATE ordrelinjer SET leveret = antal, leveres = 0 WHERE ordre_id = $1', [$id]);
        $result = $this->withVatCodeClearedAtTheFirstRow(self::REVENUE, 'S1', fn() => $this->postDirectly($id, self::CURRENCY_DIFF, self::ORE_DIFF));
        $this->assertSame('OK', $result['out']['bogfor']);
        $this->assertSame('4', $result['status']);
        $this->assertSame(1, $result['openItems']);
        $this->assertSame(self::rows(
            [self::DEBTOR, '125.00', '0.00'],
            [self::REVENUE, '0.00', '100.00'],
            [(string)self::VAT25, '0.00', '25.00']
        ), $result['rows']);
    }

    /** The same for a POS sale posted at the day-end count: cash 125 / revenue 100 / VAT 25 on 7680. */
    public function test_pos_posting_uses_the_vat_account_found_before_writing(): void
    {
        $id = $this->createPosSale([self::line(self::REVENUE, 0, 25, 100)], 100, 25);
        $result = $this->withVatCodeClearedAtTheFirstRow(self::REVENUE, 'S1', fn() => $this->postPosDirectly((string)$id));
        $this->assertSame('OK', (string)$result['out']['bogfor']);
        $rows = CharacterizationEnv::rows(
            self::$tenant,
            "SELECT kontonr, to_char(debet, 'FM999999990.00') AS debet, to_char(kredit, 'FM999999990.00') AS kredit
             FROM transaktioner WHERE ordre_id = $1 ORDER BY id",
            [$id]
        );
        $this->assertSame(
            [['58200', '125.00', '0.00'], [self::REVENUE, '0.00', '100.00'], [(string)self::VAT25, '0.00', '25.00']],
            array_map(static fn(array $r): array => [(string)$r['kontonr'], $r['debet'], $r['kredit']], $rows)
        );
    }

    /**
     * Review (CodeRabbit r4750908792, Hugin): a POS sale or day-end batch posts the groups checked before its first
     * row; its lines are not read again. A trigger moves the sale's line (no VAT account) to 1050, which has no VAT
     * code, at the first ledger row: the posting still books the checked 1010 / 7680. When the POS loop read the lines
     * again, it found 1050 and refused after the till's cash row.
     */
    public function test_pos_posting_posts_the_groups_checked_before_its_first_row(): void
    {
        $id = $this->createPosSale([self::line(self::REVENUE, 0, 25, 100)], 100, 25);
        $result = $this->withStatementAtTheFirstRow(
            'UPDATE ordrelinjer SET bogf_konto = ' . (int)self::REVENUE_EXEMPT . " WHERE ordre_id = $id",
            fn() => $this->postPosDirectly((string)$id)
        );
        $line = CharacterizationEnv::one(self::$tenant, 'SELECT bogf_konto FROM ordrelinjer WHERE ordre_id = $1', [$id]);
        $this->assertSame(self::REVENUE_EXEMPT, (string)$line['bogf_konto'], 'the trigger moved the line during the posting');
        $this->assertSame('OK', (string)$result['out']['bogfor']);
        $this->assertSame(['4'], $result['status']);
        $this->assertSame(
            [['58200', '125.00', '0.00'], [self::REVENUE, '0.00', '100.00'], [(string)self::VAT25, '0.00', '25.00']],
            $this->ledgerRows($id)
        );
    }

    /** @return array<int, array{0: string, 1: string, 2: string}> The order's ledger rows [kontonr, debet, kredit] in posting order. */
    private function ledgerRows(int $orderId): array
    {
        return array_map(
            static fn(array $r): array => [(string)$r['kontonr'], $r['debet'], $r['kredit']],
            CharacterizationEnv::rows(
                self::$tenant,
                "SELECT kontonr, to_char(debet, 'FM999999990.00') AS debet, to_char(kredit, 'FM999999990.00') AS kredit
                 FROM transaktioner WHERE ordre_id = $1 ORDER BY id",
                [$orderId]
            )
        );
    }

    /** Makes an order ready to post directly: delivered, status 2, with an invoice number and the given rate. */
    private function deliver(int $orderId, float $rate): void
    {
        CharacterizationEnv::rows(
            self::$tenant,
            "UPDATE ordrer SET status = 2, valutakurs = $2, fakturadate = ordredate, fakturanr = (90000 + id)::text WHERE id = $1",
            [$orderId, $rate]
        );
        CharacterizationEnv::rows(self::$tenant, 'UPDATE ordrelinjer SET leveret = antal, leveres = 0 WHERE ordre_id = $1', [$orderId]);
    }

    /**
     * Review (CodeRabbit r4750908805): a project code with an apostrophe is posted. The line lookup already escaped it;
     * the debtor, revenue and VAT rows and the open item now do too (before, the first insert was cut off at the
     * apostrophe).
     */
    public function test_project_code_with_an_apostrophe_is_posted(): void
    {
        $project = "O'Brien";
        $id = $this->createOrder('DKK', 'DO', [self::line(self::REVENUE, self::VAT25, 25, 100, 1, ['projekt' => $project])], 100, 25);
        $this->deliver($id, 100);
        // the project list comes from item lines (vare_id > 0)
        CharacterizationEnv::rows(self::$tenant, 'UPDATE ordrelinjer SET vare_id = 1 WHERE ordre_id = $1', [$id]);
        CharacterizationEnv::rows(self::$tenant, 'UPDATE ordrer SET projekt = $2 WHERE id = $1', [$id, $project]);
        $result = $this->postDirectly($id, self::CURRENCY_DIFF, self::ORE_DIFF);
        $this->assertSame('OK', $result['out']['bogfor']);
        $this->assertSame('4', $result['status']);
        $this->assertSame(1, $result['openItems']);
        $this->assertSame(self::rows(
            [self::DEBTOR, '125.00', '0.00'],
            [self::REVENUE, '0.00', '100.00'],
            [(string)self::VAT25, '0.00', '25.00']
        ), $result['rows']);
        $projects = CharacterizationEnv::rows(self::$tenant, 'SELECT projekt FROM transaktioner WHERE ordre_id = $1 ORDER BY id', [$id]);
        $this->assertSame([$project, $project, $project], array_column($projects, 'projekt'));
        $openItem = CharacterizationEnv::one(self::$tenant, 'SELECT projekt FROM openpost WHERE refnr = $1', [$id]);
        $this->assertSame($project, $openItem['projekt']);
    }

    /**
     * Review (CodeRabbit r4756395220): a foreign-currency invoice stored at rate 100 gets its VAT allocated too.
     * Two EUR lines of 0.012 at 25% on 1010 and 1200, both on 7680: 0.003 VAT each posts 0.00, the invoice VAT is
     * 0.01. Allocated, the 0.01 goes on 7680 and the rows balance; before, it went on a difference account.
     */
    public function test_eur_invoice_at_rate_100_posts_the_invoice_vat_on_the_vat_account(): void
    {
        $id = $this->createOrder('EUR', 'DO', [
            self::line(self::REVENUE, self::VAT25, 25, 0.012),
            self::line(self::REVENUE_ABROAD, self::VAT25, 25, 0.012),
        ], 0.02, 0.01);
        $this->deliver($id, 100);
        $result = $this->postDirectly($id, self::CURRENCY_DIFF, self::ORE_DIFF);
        $this->assertSame('OK', $result['out']['bogfor']);
        $this->assertSame('4', $result['status']);
        $this->assertSame(self::rows(
            [self::DEBTOR, '0.03', '0.00'],
            [self::REVENUE, '0.00', '0.01'],
            [(string)self::VAT25, '0.00', '0.01'],
            [self::REVENUE_ABROAD, '0.00', '0.01']
        ), $result['rows']);
    }

    /**
     * Review (Hugin): the header VAT rate is 0 but a free-text line carries VAT (0.02 EUR at 25% on 1010/7680, invoice
     * VAT 0.01, rate 745). The allocation takes ordrer.moms whatever the header rate, so the 0.07 goes on 7680; before,
     * it was allocated against 0 and the 0.07 went on the currency difference account.
     */
    public function test_eur_invoice_with_header_vat_rate_0_posts_its_line_vat_on_the_vat_account(): void
    {
        $id = $this->createOrder('EUR', 'DO', [self::line(self::REVENUE, self::VAT25, 25, 0.02)], 0.02, 0.01);
        $this->deliver($id, 745);
        CharacterizationEnv::rows(self::$tenant, 'UPDATE ordrer SET momssats = 0 WHERE id = $1', [$id]);
        $result = $this->postDirectly($id, self::CURRENCY_DIFF, self::ORE_DIFF);
        $this->assertSame('OK', $result['out']['bogfor']);
        $this->assertSame('4', $result['status']);
        $this->assertSame(self::rows(
            [self::DEBTOR, '0.22', '0.00'],
            [self::REVENUE, '0.00', '0.15'],
            [(string)self::VAT25, '0.00', '0.07']
        ), $result['rows']);
    }

    /**
     * Review (CodeRabbit r4756395229): a line whose stored VAT account is not in this year's kontoplan (99990) is refused
     * before anything is written; before, the VAT row was posted on that account.
     */
    public function test_stored_vat_account_missing_from_this_years_kontoplan_is_refused_before_writing(): void
    {
        $missing = 99990;
        $this->assertFalse(CharacterizationEnv::one(self::$tenant, 'SELECT id FROM kontoplan WHERE kontonr = $1 AND regnskabsaar = $2', [$missing, self::$regnaar]) ?: false);
        $id = $this->createOrder('DKK', 'DO', [self::line(self::REVENUE, $missing, 25, 100)], 100, 25);
        $this->deliver($id, 100);
        $result = $this->postDirectly($id, self::CURRENCY_DIFF, self::ORE_DIFF);
        $this->assertSame(
            "Kontroller moms & momsopsætning: momskonto $missing findes ikke i kontoplanen for regnskabsaar " . self::$regnaar . " (ordre $id)",
            (string)$result['out']['bogfor']
        );
        $this->assertSame('2', $result['status']);
        $this->assertSame(0, $result['openItems']);
        $this->assertSame([], $result['rows']);
    }

    /**
     * Codex round 20: the open item gets the same line projects as the revenue and VAT rows. A trigger moves the item
     * line from PROJ-A to PROJ-B at the first ledger row (a concurrent edit after the plan was read); the posting
     * keeps PROJ-A on the revenue and VAT rows and on the open item. Before, the open item took PROJ-B from a second
     * read of the lines. Without the edit both have PROJ-A.
     *
     * @return array<string, array{bool}> whether the project changes during the posting
     */
    public static function projectEditDuringPosting(): array
    {
        return ['project edited at the first row' => [true], 'project unchanged' => [false]];
    }

    #[DataProvider('projectEditDuringPosting')]
    public function test_open_item_and_ledger_rows_keep_the_same_project(bool $edit): void
    {
        $t = self::$tenant;
        $id = $this->createOrder('DKK', 'DO', [self::line(self::REVENUE, self::VAT25, 25, 100, 1, ['projekt' => 'PROJ-A'])], 100, 25);
        $this->deliver($id, 100);
        CharacterizationEnv::rows($t, 'UPDATE ordrelinjer SET vare_id = 1 WHERE ordre_id = $1', [$id]);
        CharacterizationEnv::rows($t, "UPDATE ordrer SET projekt = 'PROJ-A' WHERE id = $1", [$id]);
        $post = fn() => $this->postDirectly($id, self::CURRENCY_DIFF, self::ORE_DIFF);
        $result = $edit
            ? $this->withStatementAtTheFirstRow("UPDATE ordrelinjer SET projekt = 'PROJ-B' WHERE ordre_id = $id", $post)
            : $post();
        $line = CharacterizationEnv::one($t, 'SELECT projekt FROM ordrelinjer WHERE ordre_id = $1', [$id]);
        $this->assertSame($edit ? 'PROJ-B' : 'PROJ-A', $line['projekt'], 'the trigger ran only when asked');
        $this->assertSame('OK', $result['out']['bogfor']);
        $this->assertSame('4', $result['status']);
        $this->assertSame(1, $result['openItems']);
        $rows = CharacterizationEnv::rows($t, 'SELECT kontonr, projekt FROM transaktioner WHERE ordre_id = $1 ORDER BY id', [$id]);
        $this->assertSame(
            [[self::DEBTOR, 'PROJ-A'], [self::REVENUE, 'PROJ-A'], [(string)self::VAT25, 'PROJ-A']],
            array_map(static fn(array $r): array => [(string)$r['kontonr'], $r['projekt']], $rows)
        );
        $openItem = CharacterizationEnv::one($t, 'SELECT projekt FROM openpost WHERE refnr = $1', [$id]);
        $this->assertSame('PROJ-A', $openItem['projekt']);
    }

    /**
     * @return array<string, array{string, string}> PGOPTIONS for the posting, the same setting for the expected list
     */
    public static function projectListPlans(): array
    {
        return [
            'hashed distinct' => ['-c enable_sort=off', 'SET enable_sort = off'],
            'sorted distinct' => ['-c enable_hashagg=off', 'SET enable_hashagg = off'],
        ];
    }

    /**
     * Codex round 21: the open item's project list keeps the form it had before MB-80, which payments are matched
     * against as a whole string (finans/bogfor.php). An invoice with 90 item lines on PROJ-A, PROJ-B and no project
     * gets the list the old code built: the projects in the order the database lists them (distinct, no order by),
     * joined with <br> by the same rule, so a blank project inside the list leaves an empty entry. Round 21's list
     * was sorted, which put the blank first and dropped it (PROJ-A<br>PROJ-B for PROJ-A<br><br>PROJ-B).
     */
    #[DataProvider('projectListPlans')]
    public function test_open_item_project_list_keeps_its_old_form(string $planOptions, string $sessionSetting): void
    {
        $t = self::$tenant;
        $lines = [];
        foreach (['PROJ-A', 'PROJ-B', ''] as $project) {
            for ($n = 0; $n < 30; $n++) {
                $lines[] = self::line(self::REVENUE, self::VAT25, 25, 10, 1, ['projekt' => $project]);
            }
        }
        $id = $this->createOrder('DKK', 'DO', $lines, 900, 225);
        $this->deliver($id, 100);
        CharacterizationEnv::rows($t, 'UPDATE ordrelinjer SET vare_id = 1 WHERE ordre_id = $1', [$id]);
        pg_query($t, 'ANALYZE ordrelinjer');
        $saved = getenv('PGOPTIONS');
        putenv('PGOPTIONS=' . trim((string)$saved . ' ' . $planOptions));
        try {
            $result = $this->postDirectly($id, self::CURRENCY_DIFF, self::ORE_DIFF);
        } finally {
            putenv($saved === false ? 'PGOPTIONS' : 'PGOPTIONS=' . $saved);
        }
        $this->assertSame('OK', $result['out']['bogfor']);
        $this->assertSame(1, $result['openItems']);

        // the list the old code built after posting: distinct line projects as listed, joined by its rule
        $this->assertNotFalse(pg_query($t, $sessionSetting));
        try {
            $expected = '';
            foreach (CharacterizationEnv::rows($t, "SELECT distinct(projekt) AS projekt FROM ordrelinjer WHERE ordre_id = $1 AND vare_id > '0'", [$id]) as $row) {
                $project = trim((string)$row['projekt']);
                $expected = ($expected) ? $expected . '<br>' . $project : $project;
            }
        } finally {
            pg_query($t, 'RESET ALL');
        }
        $openItem = CharacterizationEnv::one($t, 'SELECT projekt FROM openpost WHERE refnr = $1', [$id]);
        $this->assertSame($expected, $openItem['projekt']);
        $this->assertStringContainsString('PROJ-A', $openItem['projekt']);
        $this->assertStringContainsString('PROJ-B', $openItem['projekt']);
    }

    /**
     * Codex round 22: the VAT allocation's øre tie-break does not depend on the query plan. EUR at 745, net 0.080 and
     * invoice VAT 0.010: 0.024 at 25% on 1010/7680 with no project and 0.056 at 10% on 1200/7700 on PROJ-A, each
     * 0.006 VAT at three decimals, plus 88 VAT-free item lines priced 0 on no project, PROJ-A and PROJ-B. Posted on a
     * hashed and on a sorted distinct plan, the rows (account, amounts, project) are the same, with the 0.07 on 7700
     * (PROJ-A): the allocation breaks øre ties by revenue account, VAT account and project code, not by the order the
     * projects were read (which stays as before MB-80). Breaking ties by read order put the øre on 7680 on the hashed plan.
     */
    #[DataProvider('projectListPlans')]
    public function test_vat_allocation_does_not_depend_on_the_project_query_plan(string $planOptions, string $sessionSetting): void
    {
        $t = self::$tenant;
        $lines = [
            self::line(self::REVENUE, self::VAT25, 25, 0.024, 1, ['projekt' => '']),
            self::line(self::REVENUE_ABROAD, self::VAT10, 10, 0.056, 1, ['projekt' => 'PROJ-A']),
        ];
        $projects = ['', 'PROJ-A', 'PROJ-B'];
        for ($n = 0; $n < 88; $n++) {
            $lines[] = self::line(self::REVENUE_EXEMPT, 0, 0, 0, 1, ['momsfri' => 'on', 'projekt' => $projects[$n % 3]]);
        }
        $id = $this->createOrder('EUR', 'DO', $lines, 0.08, 0.01);
        $this->deliver($id, 745);
        CharacterizationEnv::rows($t, 'UPDATE ordrelinjer SET vare_id = 1 WHERE ordre_id = $1', [$id]);
        pg_query($t, 'ANALYZE ordrelinjer');
        $saved = getenv('PGOPTIONS');
        putenv('PGOPTIONS=' . trim((string)$saved . ' ' . $planOptions));
        try {
            $result = $this->postDirectly($id, self::CURRENCY_DIFF, self::ORE_DIFF);
        } finally {
            putenv($saved === false ? 'PGOPTIONS' : 'PGOPTIONS=' . $saved);
        }
        $this->assertSame('OK', $result['out']['bogfor']);
        $this->assertSame('4', $result['status']);
        $rows = CharacterizationEnv::rows(
            $t,
            "SELECT kontonr, to_char(debet, 'FM999999990.00') AS debet, to_char(kredit, 'FM999999990.00') AS kredit, projekt
             FROM transaktioner WHERE ordre_id = $1 ORDER BY kontonr",
            [$id]
        );
        // by account: the rows of each project come in the order the projects were read, as before MB-80
        $this->assertSame([
            [self::REVENUE, '0.00', '0.18', ''],
            [self::REVENUE_ABROAD, '0.00', '0.42', 'PROJ-A'],
            [self::DEBTOR, '0.67', '0.00', ''],
            [(string)self::VAT10, '0.00', '0.07', 'PROJ-A'],
        ], array_map(static fn(array $r): array => [(string)$r['kontonr'], $r['debet'], $r['kredit'], (string)$r['projekt']], $rows));
    }

    /**
     * Codex round 23: the same with mixed-case project codes in a collation that differs from byte order. With
     * ordrelinjer.projekt in Danish ICU collation ('a' before 'B'; bytes put 'B' first) the EUR fixture of round 22
     * with projects 'a' (1010/7680) and 'B' (1200/7700) gives the VAT øre to 7700 on 'B' on a hashed and a sorted plan;
     * neither the read order nor the collation decides it.
     */
    #[DataProvider('projectListPlans')]
    public function test_vat_allocation_does_not_depend_on_the_project_collation(string $planOptions, string $sessionSetting): void
    {
        $t = self::$tenant;
        $collation = CharacterizationEnv::one($t, "SELECT collname FROM pg_collation WHERE collname = 'da-DK-x-icu'");
        if (!$collation) {
            self::markTestSkipped('needs the da-DK-x-icu collation (PostgreSQL with ICU)');
        }
        $lines = [
            self::line(self::REVENUE, self::VAT25, 25, 0.024, 1, ['projekt' => 'a']),
            self::line(self::REVENUE_ABROAD, self::VAT10, 10, 0.056, 1, ['projekt' => 'B']),
        ];
        $projects = ['', 'a', 'B'];
        for ($n = 0; $n < 88; $n++) {
            $lines[] = self::line(self::REVENUE_EXEMPT, 0, 0, 0, 1, ['momsfri' => 'on', 'projekt' => $projects[$n % 3]]);
        }
        $id = $this->createOrder('EUR', 'DO', $lines, 0.08, 0.01);
        $this->deliver($id, 745);
        CharacterizationEnv::rows($t, 'UPDATE ordrelinjer SET vare_id = 1 WHERE ordre_id = $1', [$id]);
        $this->assertNotFalse(@pg_query($t, 'ALTER TABLE ordrelinjer ALTER COLUMN projekt TYPE text COLLATE "da-DK-x-icu"'), pg_last_error($t));
        $saved = getenv('PGOPTIONS');
        try {
            pg_query($t, 'ANALYZE ordrelinjer');
            putenv('PGOPTIONS=' . trim((string)$saved . ' ' . $planOptions));
            $result = $this->postDirectly($id, self::CURRENCY_DIFF, self::ORE_DIFF);
        } finally {
            putenv($saved === false ? 'PGOPTIONS' : 'PGOPTIONS=' . $saved);
            $this->assertNotFalse(@pg_query($t, 'ALTER TABLE ordrelinjer ALTER COLUMN projekt TYPE text COLLATE "default"'), pg_last_error($t));
        }
        $this->assertSame('OK', $result['out']['bogfor']);
        $this->assertSame('4', $result['status']);
        $rows = CharacterizationEnv::rows(
            $t,
            "SELECT kontonr, to_char(debet, 'FM999999990.00') AS debet, to_char(kredit, 'FM999999990.00') AS kredit, projekt, moms
             FROM transaktioner WHERE ordre_id = $1 ORDER BY kontonr",
            [$id]
        );
        // by account: the rows of each project come in the order the projects were read, as before MB-80
        $this->assertSame([
            [self::REVENUE, '0.00', '0.18', 'a'],
            [self::REVENUE_ABROAD, '0.00', '0.42', 'B'],
            [self::DEBTOR, '0.67', '0.00', ''],
            [(string)self::VAT10, '0.00', '0.07', 'B'],
        ], array_map(static fn(array $r): array => [(string)$r['kontonr'], $r['debet'], $r['kredit'], (string)$r['projekt']], $rows));
        $this->assertEqualsWithDelta(0.0, (float)$rows[0]['moms'], 0.001, 'no VAT on the 1010 row');
        $this->assertEqualsWithDelta(-0.07, (float)$rows[1]['moms'], 0.001, 'the VAT is on the 1200 row');
    }

    /**
     * Codex round 24: an ordinary order with till fields (felt_1 Kontant, felt_2 amount, till 1) and no payment row gets
     * its payment row inserted by bogfor_nu()'s order loop. The stored VAT account check (review point 5) runs before
     * that loop, so its refusal writes nothing: no payment, ledger row or open item, status unchanged. After correcting
     * the VAT account and raising the sale to 250, the retry posts cash 250 and stores one payment of 250 (before, the
     * refused attempt left a payment of 125 next to the 250 posted).
     */
    public function test_refused_till_order_leaves_no_payment_and_the_retry_agrees(): void
    {
        $t = self::$tenant;
        $this->createPosSale([self::line(self::REVENUE, self::VAT25, 25, 1)], 1, 0.25); // sets up till 1
        $id = $this->createOrder('DKK', 'DO', [self::line(self::REVENUE, 99990, 25, 100)], 100, 25);
        $this->deliver($id, 100);
        CharacterizationEnv::rows($t, "UPDATE ordrer SET felt_1 = 'Kontant', felt_2 = '125', felt_3 = '', felt_4 = '0', felt_5 = '1' WHERE id = $1", [$id]);
        $tenders = fn(): array => array_map(
            static fn(array $r): array => [$r['betalingstype'], number_format((float)$r['amount'], 2, '.', '')],
            CharacterizationEnv::rows($t, 'SELECT betalingstype, amount FROM pos_betalinger WHERE ordre_id = $1 ORDER BY id', [$id])
        );
        $ledger = fn(): array => array_map(
            static fn(array $r): array => [(string)$r['kontonr'], $r['debet'], $r['kredit']],
            CharacterizationEnv::rows(
                $t,
                "SELECT kontonr, to_char(debet, 'FM999999990.00') AS debet, to_char(kredit, 'FM999999990.00') AS kredit
                 FROM transaktioner WHERE ordre_id = $1 ORDER BY kontonr",
                [$id]
            )
        );

        $result = $this->postDirectly($id, self::CURRENCY_DIFF, self::ORE_DIFF);
        $this->assertSame(
            'Kontroller moms & momsopsætning: momskonto 99990 findes ikke i kontoplanen for regnskabsaar ' . self::$regnaar . " (ordre $id)",
            (string)$result['out']['bogfor']
        );
        $this->assertSame('2', $result['status']);
        $this->assertSame(0, $result['openItems']);
        $this->assertSame([], $ledger());
        $this->assertSame([], $tenders(), 'the refused posting leaves no payment');

        CharacterizationEnv::rows($t, 'UPDATE ordrelinjer SET vat_account = $2, pris = 200 WHERE ordre_id = $1', [$id, self::VAT25]);
        CharacterizationEnv::rows($t, "UPDATE ordrer SET sum = 200, moms = 50, felt_2 = '250' WHERE id = $1", [$id]);
        $result = $this->postDirectly($id, self::CURRENCY_DIFF, self::ORE_DIFF);
        $this->assertSame('OK', $result['out']['bogfor']);
        $this->assertSame('4', $result['status']);
        $this->assertSame([['Kontant', '250.00']], $tenders());
        $this->assertSame([[self::REVENUE, '0.00', '200.00'], [(string)self::VAT25, '0.00', '50.00'], ['58200', '250.00', '0.00']], $ledger());
    }

    /**
     * Codex round 25: another connection stores a payment of the same type and amount (Kontant 125) for the same order
     * while the posting runs. The refused posting writes no payment of its own (MB-80's checks run before the order
     * loop), so afterwards exactly the other connection's row is left. A posting that does insert its payment is held
     * right after that insert (a trigger waits on an advisory lock the test holds) while the other row is stored;
     * deleting the refused posting's row afterwards by type and amount removed the other connection's row instead.
     */
    public function test_refused_till_order_keeps_a_payment_another_connection_stored(): void
    {
        $t = self::$tenant;
        $lock = 80080;
        $this->createPosSale([self::line(self::REVENUE, self::VAT25, 25, 1)], 1, 0.25); // sets up till 1
        $id = $this->createOrder('DKK', 'DO', [self::line(self::REVENUE, 99990, 25, 100)], 100, 25);
        $this->deliver($id, 100);
        CharacterizationEnv::rows($t, "UPDATE ordrer SET felt_1 = 'Kontant', felt_2 = '125', felt_3 = '', felt_4 = '0', felt_5 = '1' WHERE id = $1", [$id]);
        $proc = null;
        $pipes = [];
        $errFile = tmpfile();
        $otherId = 0;
        $locked = false;
        try {
            $this->assertNotFalse(@pg_query($t, "CREATE OR REPLACE FUNCTION mb80_hold_tender() RETURNS trigger AS $$
                BEGIN
                    IF NEW.betalingstype = 'Kontant' THEN
                        PERFORM pg_advisory_lock($lock);
                        PERFORM pg_advisory_unlock($lock);
                    END IF;
                    RETURN NEW;
                END $$ LANGUAGE plpgsql"), pg_last_error($t));
            $this->assertNotFalse(@pg_query($t, 'CREATE TRIGGER mb80_hold_tender AFTER INSERT ON pos_betalinger FOR EACH ROW EXECUTE FUNCTION mb80_hold_tender()'), pg_last_error($t));
            $this->assertNotFalse(pg_query($t, "SELECT pg_advisory_lock($lock)"));
            $locked = true;
            $proc = proc_open(
                [PHP_BINARY, __DIR__ . '/../../support/run_order_invoice.php', 'direct', (string)$id, CharacterizationEnv::testDb()],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => $errFile],
                $pipes
            );
            $this->assertIsResource($proc);
            fclose($pipes[0]);
            // a posting that inserts its payment waits here; one that refuses before writing finishes
            $waiting = false;
            $running = true;
            for ($i = 0; $i < 300 && !$waiting && $running; $i++) {
                usleep(100000);
                $row = CharacterizationEnv::one($t, "SELECT count(*) AS n FROM pg_locks WHERE locktype = 'advisory' AND objid = $1 AND NOT granted", [$lock]);
                $waiting = ((int)$row['n'] > 0);
                $running = proc_get_status($proc)['running'];
            }
            $this->assertTrue($waiting || !$running, 'the posting either waits after its own payment insert or has finished');
            $other = CharacterizationEnv::one($t, "INSERT INTO pos_betalinger (ordre_id, betalingstype, amount, valuta, valutakurs) VALUES ($1, 'Kontant', 125, 'DKK', 100) RETURNING id", [$id]);
            $otherId = (int)$other['id'];
            pg_query($t, "SELECT pg_advisory_unlock($lock)");
            $locked = false;
            $stdout = stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            proc_close($proc);
            $proc = null;
        } finally {
            if ($locked) {
                pg_query($t, "SELECT pg_advisory_unlock($lock)");
            }
            if (is_resource($proc)) {
                proc_close($proc);
            }
            pg_query($t, 'DROP TRIGGER IF EXISTS mb80_hold_tender ON pos_betalinger');
            pg_query($t, 'DROP FUNCTION IF EXISTS mb80_hold_tender()');
        }
        rewind($errFile);
        $stderr = (string)stream_get_contents($errFile);
        fclose($errFile);
        $lines = array_values(array_filter(explode("\n", trim((string)$stdout))));
        $out = $lines !== [] ? json_decode(end($lines), true) : null;
        $this->assertIsArray($out, "runner must emit JSON (stdout: $stdout stderr: $stderr)");
        $this->assertStringContainsString('momskonto 99990 findes ikke', (string)$out['bogfor']);
        $this->assertSame('2', (string)$out['status']);
        $rows = CharacterizationEnv::rows($t, 'SELECT id, betalingstype, amount FROM pos_betalinger WHERE ordre_id = $1 ORDER BY id', [$id]);
        $this->assertSame([[$otherId, 'Kontant', '125.00']], array_map(
            static fn(array $r): array => [(int)$r['id'], $r['betalingstype'], number_format((float)$r['amount'], 2, '.', '')],
            $rows
        ), 'only the other connection\'s payment is left');
    }

    /**
     * Codex round 27: the øre account goes into the posting's SQL only as whole digits. An OreDif account that is not
     * (2720x) counts as missing: with no usable currency account the posting is refused before anything is written.
     * The same order with 2720 posts the 0.01 there.
     */
    public function test_ore_account_that_is_not_digits_counts_as_missing(): void
    {
        $id = $this->createDeliveredEurOrder();
        $balances = $this->accountBalances();
        $result = $this->postDirectly($id, '0', '2720x');
        $this->assertSame($balances, $this->accountBalances(), 'no account balance changed');
        $this->assertStringContainsString('Manglende kontonummer til &oslash;redifferencer', (string)$result['out']['bogfor']);
        $this->assertSame('2', $result['status']);
        $this->assertSame(0, $result['openItems']);
        $this->assertSame([], $result['rows']);
        $result = $this->postDirectly($id, '0', self::ORE_DIFF);
        $this->assertSame('OK', $result['out']['bogfor']);
        $this->assertSame([self::ORE_DIFF, '0.00', '0.01'], end($result['rows']));
    }

    /**
     * Codex round 28: a currency difference account that is not a plain account number (VK box3 '3610x') counts as
     * missing, as the old currency difference posting refused it. A control difference needs it: refused before
     * anything is written, naming the configured value. A ledger-only rounding goes to the øre account.
     */
    public function test_currency_account_that_is_not_digits_counts_as_missing(): void
    {
        $id = $this->createDeliveredEurOrder(99.474, null, 100.01);
        $balances = $this->accountBalances();
        $result = $this->postDirectly($id, '3610x', self::ORE_DIFF);
        $this->assertSame($balances, $this->accountBalances(), 'no account balance changed');
        $this->assertSame('Kontonr 3610x (kursdiff) eksisterer ikke', (string)$result['out']['bogfor']);
        $this->assertSame('2', $result['status']);
        $this->assertSame(0, $result['openItems']);
        $this->assertSame([], $result['rows']);

        $id = $this->createDeliveredEurOrder();
        $result = $this->postDirectly($id, '3610x', self::ORE_DIFF);
        $this->assertSame('OK', $result['out']['bogfor']);
        $this->assertSame([self::ORE_DIFF, '0.00', '0.01'], end($result['rows']));
    }

    /**
     * Codex round 28: a VAT group whose account is not a plain account number (S1 → '7680x') gives no VAT account, so a
     * line on 1010 without a VAT account of its own is refused before anything is written with the posting's message.
     */
    public function test_vat_group_account_that_is_not_digits_counts_as_missing(): void
    {
        $t = self::$tenant;
        $group = CharacterizationEnv::one($t, "SELECT id, box1 FROM grupper WHERE art = 'SM' AND kodenr = '1' AND fiscal_year = $1 ORDER BY id LIMIT 1", [self::$regnaar]);
        $this->assertIsArray($group);
        $id = $this->createOrder('DKK', 'DO', [self::line(self::REVENUE, 0, 25, 100)], 100, 25);
        $this->deliver($id, 100);
        CharacterizationEnv::rows($t, 'UPDATE grupper SET box1 = $2 WHERE id = $1', [$group['id'], '7680x']);
        $balances = $this->accountBalances();
        try {
            $result = $this->postDirectly($id, self::CURRENCY_DIFF, self::ORE_DIFF);
            $this->assertSame($balances, $this->accountBalances(), 'no account balance changed');
        } finally {
            CharacterizationEnv::rows($t, 'UPDATE grupper SET box1 = $2 WHERE id = $1', [$group['id'], $group['box1']]);
        }
        $this->assertSame(
            'Kontroller moms & momsopsætning: kontonr ' . self::REVENUE . " har ingen momskode, men ordre $id har en linje med moms",
            (string)$result['out']['bogfor']
        );
        $this->assertSame('2', $result['status']);
        $this->assertSame(0, $result['openItems']);
        $this->assertSame([], $result['rows']);
    }

    /** @return array<string, string> kontoplan.saldo per account in the posting year. */
    private function accountBalances(): array
    {
        $balances = [];
        foreach (CharacterizationEnv::rows(self::$tenant, 'SELECT kontonr, saldo FROM kontoplan WHERE regnskabsaar = $1 ORDER BY kontonr', [self::$regnaar]) as $row) {
            $balances[(string)$row['kontonr']] = (string)$row['saldo'];
        }
        return $balances;
    }

    /**
     * @return array<string, array{string, string, string}> VK box3, OreDif box2, refusal message
     */
    public static function accountSettingsThatAreNoAccount(): array
    {
        return [
            'eleven-digit currency account not in kontoplan' => ['99999999999', self::ORE_DIFF, 'Kontonr 99999999999 (kursdiff) eksisterer ikke'],
            'negative currency account not in kontoplan' => ['-3610', self::ORE_DIFF, 'Kontonr -3610 (kursdiff) eksisterer ikke'],
            'currency account with a plus sign' => ['+3610', self::ORE_DIFF, 'Kontonr +3610 (kursdiff) eksisterer ikke'],
            'currency account with a space inside' => ['36 10', self::ORE_DIFF, 'Kontonr 36 10 (kursdiff) eksisterer ikke'],
        ];
    }

    /**
     * Codex round 28, the whole class: a configured account that is not a plain account number (a plus sign, a space)
     * counts as missing, and a long one is looked up as it is written (no integer cast). A control difference that needs
     * the currency account is refused before anything is written: no ledger row, open item or balance change, status
     * unchanged, and no database error.
     */
    #[DataProvider('accountSettingsThatAreNoAccount')]
    public function test_configured_account_that_is_no_account_is_refused_before_writing(string $currencyAccount, string $oreAccount, string $message): void
    {
        $id = $this->createDeliveredEurOrder(99.474, null, 100.01);
        $balances = $this->accountBalances();
        $result = $this->postDirectly($id, $currencyAccount, $oreAccount);
        $this->assertSame($message, (string)$result['out']['bogfor']);
        $this->assertSame('2', $result['status']);
        $this->assertSame(0, $result['openItems']);
        $this->assertSame([], $result['rows']);
        $this->assertSame($balances, $this->accountBalances(), 'no account balance changed');
        $output = $this->lastChild['stdout'] . $this->lastChild['stderr'];
        $this->assertStringNotContainsString('out of range', $output, 'no database error');
    }

    /**
     * Codex round 29: a VAT group account longer than 15 digits cannot be posted (kontonr is numeric(15,0)), so it is
     * no account: the EUR acceptance invoice with its line on 1010 without a VAT account of its own (S1's group set
     * to 1000000000000000) is refused before anything is written, posted directly without a caller transaction:
     * status unchanged, no ledger row, open item or balance change, no database error. Before, the debtor and
     * revenue rows were written and the VAT row failed.
     */
    public function test_vat_group_account_longer_than_fifteen_digits_is_refused_before_writing(): void
    {
        $t = self::$tenant;
        $group = CharacterizationEnv::one($t, "SELECT id, box1 FROM grupper WHERE art = 'SM' AND kodenr = '1' AND fiscal_year = $1 ORDER BY id LIMIT 1", [self::$regnaar]);
        $this->assertIsArray($group);
        $id = $this->createOrder('EUR', 'DO', [self::line(self::REVENUE, 0, 25, 333.33, 3)], 999.99, 250.00);
        $this->deliver($id, 745);
        CharacterizationEnv::rows($t, 'UPDATE grupper SET box1 = $2 WHERE id = $1', [$group['id'], '1000000000000000']);
        $balances = $this->accountBalances();
        try {
            $result = $this->postDirectly($id, self::CURRENCY_DIFF, self::ORE_DIFF);
            $this->assertSame($balances, $this->accountBalances(), 'no account balance changed');
        } finally {
            CharacterizationEnv::rows($t, 'UPDATE grupper SET box1 = $2 WHERE id = $1', [$group['id'], $group['box1']]);
        }
        $this->assertSame(
            'Kontroller moms & momsopsætning: kontonr ' . self::REVENUE . " har ingen momskode, men ordre $id har en linje med moms",
            (string)$result['out']['bogfor']
        );
        $this->assertSame('2', $result['status']);
        $this->assertSame(0, $result['openItems']);
        $this->assertSame([], $result['rows']);
        $output = $this->lastChild['stdout'] . $this->lastChild['stderr'];
        $this->assertStringNotContainsString('overflow', $output, 'no database error');
    }

    /**
     * Codex round 29: MB-80's refusals come before bogfor_nu()'s own schema step (it adds transaktioner.report_number
     * when the column is missing). With the column missing and VK box3 '3610x', the refused posting leaves the table
     * as it was; a valid posting then adds the column and posts as before.
     */
    public function test_refusal_comes_before_the_report_number_column_is_added(): void
    {
        $t = self::$tenant;
        $hasColumn = fn(): bool => (bool)CharacterizationEnv::one($t, "SELECT 1 AS x FROM information_schema.columns WHERE table_name = 'transaktioner' AND column_name = 'report_number' AND table_schema = current_schema()");
        $this->assertTrue($hasColumn());
        $this->assertNotFalse(@pg_query($t, 'ALTER TABLE transaktioner DROP COLUMN report_number'), pg_last_error($t));
        try {
            $refused = $this->createDeliveredEurOrder(99.474, null, 100.01);
            $result = $this->postDirectly($refused, '3610x', self::ORE_DIFF);
            $this->assertSame('Kontonr 3610x (kursdiff) eksisterer ikke', (string)$result['out']['bogfor']);
            $this->assertSame([], $result['rows']);
            $this->assertFalse($hasColumn(), 'the refused posting did not change the table');

            $valid = $this->createDeliveredEurOrder();
            $result = $this->postDirectly($valid, self::CURRENCY_DIFF, self::ORE_DIFF);
            $this->assertSame('OK', $result['out']['bogfor']);
            $this->assertSame('4', $result['status']);
            $this->assertTrue($hasColumn(), 'a valid posting adds the column as before');
        } finally {
            if (!$hasColumn()) {
                pg_query($t, 'ALTER TABLE transaktioner ADD COLUMN report_number int default 0');
            }
        }
    }

    /**
     * Codex round 30: a VAT account stored on the line that is in this year's kontoplan is posted as it is, a negative
     * account number too. The EUR acceptance invoice with its line's VAT account -7681 (a status account in the chart)
     * posts directly, without a caller transaction: OK, status 4, 6190 D 9312.43 / 1010 C 7449.93 / -7681 C 1862.50,
     * balanced, and the account's balance moves by -1862.50. Before, the VAT row failed after the first rows.
     */
    public function test_stored_negative_vat_account_in_the_chart_is_posted(): void
    {
        $t = self::$tenant;
        if (!CharacterizationEnv::one($t, 'SELECT id FROM kontoplan WHERE kontonr = -7681 AND regnskabsaar = $1', [self::$regnaar])) {
            CharacterizationEnv::rows($t, "INSERT INTO kontoplan (kontonr, beskrivelse, kontotype, regnskabsaar, moms, saldo) VALUES (-7681, 'MB-80 moms (negativ)', 'S', $1, '', 0)", [self::$regnaar]);
        }
        $id = $this->createOrder('EUR', 'DO', [self::line(self::REVENUE, -7681, 25, 333.33, 3)], 999.99, 250.00);
        $this->deliver($id, 745);
        $before = $this->accountBalances();
        $result = $this->postDirectly($id, self::CURRENCY_DIFF, self::ORE_DIFF);
        $this->assertSame('OK', $result['out']['bogfor']);
        $this->assertSame('4', $result['status']);
        $this->assertSame(1, $result['openItems']);
        $this->assertSame(self::rows(
            [self::DEBTOR, '9312.43', '0.00'],
            [self::REVENUE, '0.00', '7449.93'],
            ['-7681', '0.00', '1862.50']
        ), $result['rows']);
        $after = $this->accountBalances();
        $this->assertEqualsWithDelta(-1862.50, (float)$after['-7681'] - (float)$before['-7681'], 0.001);
    }

    /**
     * Codex round 30: VAT account 1 stopped the posting after its first rows (master's guard). It is refused before
     * anything is written, as a VAT account stored on the line and as one found from the VAT code (S1's group on 1):
     * status unchanged, no ledger row, open item or balance change.
     *
     * @return array<string, array{bool}> whether the line stores the account itself
     */
    public static function vatAccountOne(): array
    {
        return ['stored on the line' => [true], 'found from the VAT code' => [false]];
    }

    #[DataProvider('vatAccountOne')]
    public function test_vat_account_one_is_refused_before_writing(bool $stored): void
    {
        $t = self::$tenant;
        $group = CharacterizationEnv::one($t, "SELECT id, box1 FROM grupper WHERE art = 'SM' AND kodenr = '1' AND fiscal_year = $1 ORDER BY id LIMIT 1", [self::$regnaar]);
        $this->assertIsArray($group);
        $id = $this->createOrder('EUR', 'DO', [self::line(self::REVENUE, $stored ? 1 : 0, 25, 333.33, 3)], 999.99, 250.00);
        $this->deliver($id, 745);
        if (!$stored) {
            CharacterizationEnv::rows($t, "UPDATE grupper SET box1 = '1' WHERE id = $1", [$group['id']]);
        }
        $balances = $this->accountBalances();
        try {
            $result = $this->postDirectly($id, self::CURRENCY_DIFF, self::ORE_DIFF);
            $this->assertSame($balances, $this->accountBalances(), 'no account balance changed');
        } finally {
            CharacterizationEnv::rows($t, 'UPDATE grupper SET box1 = $2 WHERE id = $1', [$group['id'], $group['box1']]);
        }
        $this->assertSame("Kontroller moms & momsopsætning: momskonto 1 kan ikke bruges (ordre $id)", (string)$result['out']['bogfor']);
        $this->assertSame('2', $result['status']);
        $this->assertSame(0, $result['openItems']);
        $this->assertSame([], $result['rows']);
    }

    /**
     * Codex round 33: an invoice number with an apostrophe (INV'33) is posted. Every text value bogfor_nu() puts into
     * SQL (description, invoice number, account numbers, dates, currency, payment types) is escaped. The EUR
     * acceptance invoice posted directly: status 4, one open item with the invoice number as written, the three rows
     * with it as faktura, balanced, no difference rows. Before, the open item lookup failed at the apostrophe.
     */
    public function test_invoice_number_with_an_apostrophe_is_posted(): void
    {
        $t = self::$tenant;
        $id = $this->createOrder('EUR', 'DO', [self::line(self::REVENUE, self::VAT25, 25, 333.33, 3)], 999.99, 250.00);
        $this->deliver($id, 745);
        CharacterizationEnv::rows($t, "UPDATE ordrer SET fakturanr = $2 WHERE id = $1", [$id, "INV'33"]);
        $result = $this->postDirectly($id, self::CURRENCY_DIFF, self::ORE_DIFF);
        $this->assertSame('OK', $result['out']['bogfor']);
        $this->assertSame('4', $result['status']);
        $this->assertSame(1, $result['openItems']);
        $this->assertSame(self::rows(
            [self::DEBTOR, '9312.43', '0.00'],
            [self::REVENUE, '0.00', '7449.93'],
            [(string)self::VAT25, '0.00', '1862.50']
        ), $result['rows']);
        $faktura = CharacterizationEnv::rows($t, 'SELECT DISTINCT faktura FROM transaktioner WHERE ordre_id = $1', [$id]);
        $this->assertSame(["INV'33"], array_column($faktura, 'faktura'));
        $openItem = CharacterizationEnv::one($t, 'SELECT faktnr, beskrivelse FROM openpost WHERE refnr = $1', [$id]);
        $this->assertSame("INV'33", $openItem['faktnr']);
        $this->assertSame("Faktura - INV'33", $openItem['beskrivelse']);
    }

    /**
     * @return array<string, array{string}> OreDif box2 during the posting
     */
    public static function oreAccountsForTheRecheck(): array
    {
        return ['øre account 2720' => [self::ORE_DIFF], 'øre account not a plain number' => ['2720x']];
    }

    /**
     * Codex round 35: the final ledger recheck matched rows by description, date, minute and till, so a 0.01 row of
     * another posting with the same values made it book a correction for this invoice (on the configured øre account,
     * or a database error after the invoice was posted when that account was not a plain number). Outside POS the
     * posting books its own residual, so the recheck now looks at the order's own rows only: the EUR acceptance invoice
     * posts its three rows, no correction, whatever the øre account says.
     */
    #[DataProvider('oreAccountsForTheRecheck')]
    public function test_final_recheck_ignores_rows_of_another_posting(string $oreAccount): void
    {
        $t = self::$tenant;
        $id = $this->createOrder('EUR', 'DO', [self::line(self::REVENUE, self::VAT25, 25, 333.33, 3)], 999.99, 250.00);
        $this->deliver($id, 745);
        $invoice = CharacterizationEnv::one($t, 'SELECT fakturanr FROM ordrer WHERE id = $1', [$id]);
        // a row of another posting with this invoice's description, date and minute (this minute and the next, in UTC
        // and in Danish time, whichever the posting uses), till 0
        $other = [];
        $stamps = [];
        foreach (['UTC', 'Europe/Copenhagen'] as $zone) {
            foreach ([0, 60] as $offset) {
                $when = (new DateTimeImmutable('@' . (time() + $offset)))->setTimezone(new DateTimeZone($zone));
                $stamps[$when->format('Y-m-d H:i')] = [$when->format('Y-m-d'), $when->format('H:i')];
            }
        }
        foreach ($stamps as [$date, $minute]) {
            $row = CharacterizationEnv::one(
                $t,
                "INSERT INTO transaktioner (bilag, transdate, beskrivelse, kontonr, faktura, debet, kredit, kladde_id, afd, logdate, logtime, projekt, ansat, ordre_id, kasse_nr)
                 VALUES (0, $2, $1, 1050, '', 0.01, 0, 0, 0, $2, $3, '', 0, 0, 0) RETURNING id",
                ['Faktura - ' . $invoice['fakturanr'], $date, $minute]
            );
            $other[] = (int)$row['id'];
        }
        try {
            $result = $this->postDirectly($id, self::CURRENCY_DIFF, $oreAccount);
        } finally {
            CharacterizationEnv::rows($t, 'DELETE FROM transaktioner WHERE id = ANY($1::int[])', ['{' . implode(',', $other) . '}']);
        }
        $this->assertSame('OK', $result['out']['bogfor']);
        $this->assertSame('4', $result['status']);
        $this->assertSame(1, $result['openItems']);
        $this->assertSame(self::rows(
            [self::DEBTOR, '9312.43', '0.00'],
            [self::REVENUE, '0.00', '7449.93'],
            [(string)self::VAT25, '0.00', '1862.50']
        ), $result['rows']);
        $output = $this->lastChild['stdout'] . $this->lastChild['stderr'];
        $this->assertStringNotContainsString('invalid input', $output, 'no database error');
    }

    /**
     * Codex round 36: a negative account number that is in this year's kontoplan is a usable account, as on master.
     * VK box3 -3611 (a status account in the chart) takes the control difference of the EUR order at its limit:
     * 6190 D 745.07 / 1010 C 741.08 / -3611 C 3.99, status 4.
     */
    public function test_negative_currency_account_in_the_chart_is_used(): void
    {
        $t = self::$tenant;
        if (!CharacterizationEnv::one($t, 'SELECT id FROM kontoplan WHERE kontonr = -3611 AND regnskabsaar = $1', [self::$regnaar])) {
            CharacterizationEnv::rows($t, "INSERT INTO kontoplan (kontonr, beskrivelse, kontotype, regnskabsaar, moms, saldo) VALUES (-3611, 'MB-80 kursdiff (negativ)', 'S', $1, '', 0)", [self::$regnaar]);
        }
        $id = $this->createDeliveredEurOrder(99.474, null, 100.01);
        $result = $this->postDirectly($id, '-3611', self::ORE_DIFF);
        $this->assertSame('OK', $result['out']['bogfor']);
        $this->assertSame('4', $result['status']);
        $this->assertSame(self::rows(
            [self::DEBTOR, '745.07', '0.00'],
            [self::REVENUE, '0.00', '741.08'],
            ['-3611', '0.00', '3.99']
        ), $result['rows']);
    }
}
