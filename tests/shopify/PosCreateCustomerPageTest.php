<?php
// SD-844 K31: the till's create form posted to debitor/posCreateCustomer.php itself (support/
// run_pos_create_customer_page.php): what the cashier sees for each refusal, and the way back to
// the same sale with the new customer.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/ShopifyEnv.php';

final class PosCreateCustomerPageTest extends TestCase
{
    private const START = 29200000;
    private static ?string $skip = null;
    private static string $db = '';
    /** @var resource|\PgSql\Connection|null */
    private $conn = null;
    private int $sale = 0;

    public static function setUpBeforeClass(): void
    {
        self::$skip = ShopifyEnv::unavailableReason();
        if (self::$skip !== null) {
            return;
        }
        try {
            self::$db = ShopifyEnv::testDb('_kpg');
            ShopifyEnv::cloneTenant(self::$db);
            ShopifyEnv::registerTenant(self::$db);
            $run = ShopifyEnv::runSchema(self::$db, 'ensure');
            if ($run['exit'] !== 0) {
                throw new RuntimeException('schema ensure failed: ' . $run['stderr']);
            }
        } catch (Throwable $e) {
            self::tearDownAfterClass();
            throw $e;
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$db !== '') {
            ShopifyEnv::removeTempDir(self::$db);
        }
        ShopifyEnv::unregisterTenants();
        ShopifyEnv::dropOwnedTenants();
    }

    protected function setUp(): void
    {
        if (self::$skip !== null) {
            $this->markTestSkipped(self::$skip);
        }
        $this->conn = ShopifyEnv::connect(self::$db);
        $this->sql('ALTER TABLE adresser ADD COLUMN IF NOT EXISTS mobile varchar(15)');
        foreach (['shopify_customer_links', 'shopify_customer_exports', 'shopify_jobs', 'shopify_errors', 'shopify_shops'] as $table) {
            $this->sql("DELETE FROM $table");
        }
        $this->sql("DELETE FROM ordrer WHERE art = 'PO' AND firmanavn = 'SD844 salg'");
        $this->sql("DELETE FROM adresser WHERE btrim(kontonr) ~ '^292[0-9]{5}$' OR firmanavn LIKE 'SD844%'");
        $this->sql("DELETE FROM settings WHERE var_grp = 'pos_customer_create'");
        $this->sql("INSERT INTO grupper (beskrivelse, kodenr, art, fiscal_year) SELECT 'SD844 POS', 94, 'DG', 1 WHERE NOT EXISTS (SELECT 1 FROM grupper WHERE art = 'DG' AND kodenr = 94)");
        $this->sql("UPDATE grupper SET fiscal_year = 1 WHERE art = 'DG' AND kodenr = 94");
        $this->sql("DELETE FROM settings WHERE var_grp = 'shopify' AND var_name = 'customer_number_start'");
        $this->sql("INSERT INTO settings (var_grp, var_name, var_value) VALUES ('shopify', 'customer_number_start', $1)", [(string)self::START]);
        $this->sql("INSERT INTO shopify_shops (shop_key, domain, is_primary, customers_enabled) VALUES ('hml', 'hml-test.myshopify.com', true, true)");
        $this->sale = (int)$this->sql("INSERT INTO ordrer (art, status, firmanavn, ordredate) VALUES ('PO', 0, 'SD844 salg', current_date) RETURNING id")[0]['id'];
    }

    protected function tearDown(): void
    {
        if ($this->conn) {
            pg_close($this->conn);
        }
    }

    public function testACreatedCustomerGoesBackToTheSameSale(): void
    {
        $page = $this->post($this->form(['firmanavn' => 'SD844 Side', 'phone' => '12 34 56 78']));

        $debtor = $this->sql("SELECT id, kontonr FROM adresser WHERE firmanavn = 'SD844 Side'");
        self::assertCount(1, $debtor);
        self::assertSame((string)self::START, trim($debtor[0]['kontonr']));
        self::assertStringContainsString("URL=pos_ordre.php?id={$this->sale}&konto_id={$debtor[0]['id']}\"", $page);
        self::assertStringNotContainsString('alert(', $page);
    }

    public function testAGetGoesBackToTheSaleWithoutAWord(): void
    {
        $page = $this->post([], 'GET');

        self::assertStringContainsString('URL=pos_ordre.php"', $page);
        self::assertStringNotContainsString('alert(', $page);
        self::assertSame([], $this->sql("SELECT id FROM adresser WHERE firmanavn LIKE 'SD844%'"));
    }

    public function testAFormThisSessionWasNotGivenCreatesNothing(): void
    {
        $page = $this->post($this->form(), 'POST', false);

        $this->assertRefused('Kunden blev ikke oprettet. ', $page);
    }

    public function testASettledSaleGetsNoCustomer(): void
    {
        $this->sql('UPDATE ordrer SET status = 3 WHERE id = $1', [$this->sale]);

        $this->assertRefused('Kunden blev ikke oprettet. ', $this->post($this->form()));
    }

    public function testAShopThatNoLongerTakesCustomersCreatesNothing(): void
    {
        $this->sql('UPDATE shopify_shops SET customers_enabled = false');

        $this->assertRefused('Kunden blev ikke oprettet. ', $this->post($this->form()));
    }

    public function testEachRefusalTellsTheCashierWhy(): void
    {
        $this->assertRefused('navn og gruppe skal udfyldes', $this->post($this->form(['firmanavn' => ''])));
        $this->assertRefused('telefonnummeret kan ikke bruges i Shopify', $this->post($this->form(['phone' => '12 34 56'])));
        $this->assertRefused('e-mailadressen kan ikke bruges i Shopify', $this->post($this->form(['email' => 'anna@'])));
    }

    private function assertRefused(string $why, string $page): void
    {
        self::assertStringContainsString('alert(', $page);
        self::assertStringContainsString($why, $page);
        self::assertStringContainsString('window.location.href = "pos_ordre.php?id=' . $this->sale . '"', $page);
        self::assertSame([], $this->sql("SELECT id FROM adresser WHERE firmanavn LIKE 'SD844%'"), 'nothing is created');
    }

    /** @return array<string, string> */
    private function form(array $over = []): array
    {
        return $over + ['id' => (string)$this->sale, 'firmanavn' => 'SD844 Kunde', 'addr1' => '', 'addr2' => '', 'postnr' => '', 'bynavn' => '',
            'email' => '', 'phone' => '', 'kontakt' => '', 'cvrnr' => '', 'ean' => '', 'grp' => '94', 'betalingsbet' => 'Kontant',
            'betalingsdage' => '0', 'pos_create_token' => bin2hex(random_bytes(16))];
    }

    /** The page's output for the form, posted by a session that was given its token unless $issued is false. */
    private function post(array $form, string $method = 'POST', bool $issued = true): string
    {
        $request = ['method' => $method, 'post' => $form, 'tokens' => $issued && isset($form['pos_create_token']) ? [$form['pos_create_token']] : []];
        $out = (string)tempnam(sys_get_temp_dir(), 'k31p');
        try {
            $run = ShopifyEnv::waitChild(ShopifyEnv::startChild('run_pos_create_customer_page.php', [self::$db, json_encode($request), $out]));
            self::assertSame(0, $run['exit'], $run['stderr'] . $run['stdout']);
            self::assertStringContainsString('K31_PAGE_DONE', $run['stdout'], $run['stderr']);
            return (string)file_get_contents($out);
        } finally {
            unlink($out);
        }
    }

    private function sql(string $sql, array $params = []): array
    {
        return ShopifyEnv::rows($this->conn, $sql, $params);
    }
}
