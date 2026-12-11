<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/ShopifyEnv.php';

final class StoreOrdersSyncTest extends TestCase
{
    private static ?string $skip = null;
    private static string $db = '';
    /** @var resource|\PgSql\Connection|null */
    private $conn = null;
    private string $state = '';

    public static function setUpBeforeClass(): void
    {
        self::$skip = ShopifyEnv::unavailableReason();
        if (self::$skip !== null) {
            return;
        }
        try {
            self::$db = ShopifyEnv::testDb('_so');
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
        ShopifyEnv::unregisterTenants();
        ShopifyEnv::dropOwnedTenants();
    }

    protected function setUp(): void
    {
        if (self::$skip !== null) {
            $this->markTestSkipped(self::$skip);
        }
        $this->conn = ShopifyEnv::connect(self::$db);
        $this->state = tempnam(sys_get_temp_dir(), 'sd804_');
        $this->sql('ALTER TABLE adresser ADD COLUMN IF NOT EXISTS mobile varchar(15)');
        foreach (['shopify_order_links', 'shopify_customer_links', 'shopify_customer_exports', 'shopify_product_links', 'shopify_location_map', 'shopify_jobs', 'shopify_errors', 'shopify_brands', 'shopify_shops', 'pos_leveringsvalg'] as $table) {
            $this->sql("DELETE FROM $table");
        }
        $this->sql("DELETE FROM batch_salg WHERE ordre_id IN (SELECT id FROM ordrer WHERE ref = 'SD804')");
        $this->sql("DELETE FROM pos_betalinger WHERE ordre_id IN (SELECT id FROM ordrer WHERE ref = 'SD804')");
        $this->sql("DELETE FROM ordrelinjer WHERE ordre_id IN (SELECT id FROM ordrer WHERE ref = 'SD804')");
        $this->sql("DELETE FROM ordrer WHERE ref = 'SD804'");
        $this->sql("DELETE FROM adresser WHERE kontonr LIKE 'SD804%'");
        $this->sql("DELETE FROM varer WHERE id IN (9804, 9805, 9806, 9807) OR varenr LIKE 'SD804%'");
        $this->sql("DELETE FROM grupper WHERE art = 'VG' AND kodenr IN ('980', '981')");
        $this->sql("INSERT INTO grupper (beskrivelse, kodenr, art, fiscal_year, box3, box4, box8)
            SELECT 'SD804 Lagervare', '980', 'VG', kodenr::int, '1000', '1000', 'on' FROM grupper WHERE art = 'RA'");
        $this->sql("INSERT INTO grupper (beskrivelse, kodenr, art, fiscal_year, box3, box4, box8)
            SELECT 'SD804 Service', '981', 'VG', kodenr::int, '1000', '1000', '' FROM grupper WHERE art = 'RA'");
        $this->sql("INSERT INTO varer (id, varenr, beskrivelse, gruppe) VALUES
            (9804, 'SD804-1', 'Havestol', 980),
            (9805, 'SD804-2', 'Hynde', 980),
            (9806, 'SD804-SVC', 'Samling', 980),
            (9807, 'SD804-OTHER-FY', 'Sæsonvare', 999)");
        $this->sql("INSERT INTO shopify_shops (shop_key, domain, is_primary, customers_enabled, store_orders_enabled, go_live_at)
            VALUES ('hml', 'hml-fake.myshopify.com', true, true, true, '2026-11-10 08:00')");
        $this->sql("INSERT INTO shopify_brands (sprog, shop_id) SELECT 'dansk', id FROM shopify_shops WHERE shop_key = 'hml'");
    }

    protected function tearDown(): void
    {
        if ($this->conn) {
            pg_close($this->conn);
        }
        if ($this->state !== '' && is_file($this->state)) {
            unlink($this->state);
        }
    }

    private function sql(string $sql, array $params = []): array
    {
        return ShopifyEnv::rows($this->conn, $sql, $params);
    }

    private function steps(array ...$steps): array
    {
        $run = ShopifyEnv::waitChild(ShopifyEnv::startChild('run_store_orders.php', [self::$db, $this->state, json_encode($steps)]));
        $this->assertSame(0, $run['exit'], $run['stderr'] . $run['stdout']);
        return $run['result'];
    }

    private function debtor(string $kontonr, string $email): int
    {
        return (int)$this->sql("INSERT INTO adresser (kontonr, firmanavn, kontakt, email, tlf, land, art) VALUES ($1, 'SD804 Kunde', 'Hans Jensen', $2, '', 'Danmark', 'D') RETURNING id",
            [$kontonr, $email])[0]['id'];
    }

    /** A posted POS sale of one item 10 (100 + 25 VAT), paid 125 by card. */
    private function sale(int $kontoId, string $fakturadate = '2026-11-12', string $tidspkt = '10:30', ?int $leveringsvalg = null, string $phone = '', int $lager = 0, ?array $drawnLagre = null): int
    {
        $email = $kontoId > 0 ? (string)$this->sql('SELECT email FROM adresser WHERE id = $1', [$kontoId])[0]['email'] : '';
        $id = (int)$this->sql("INSERT INTO ordrer (art, status, fakturanr, fakturadate, tidspkt, sum, moms, momssats, valuta, felt_1, konto_id, sprog, email, phone, firmanavn, kontakt, addr1, postnr, bynavn, land, ref, leveringsvalg_id)
            VALUES ('PO', 3, $1, $2, $3, 100, 25, 25, 'DKK', 'Dankort', $4, 'Dansk', $5, $6, 'SD804 Kunde', 'Hans Jensen', 'Havevej 1', '2000', 'Frederiksberg', 'Danmark', 'SD804', $7) RETURNING id",
            [(string)random_int(10000, 99999), $fakturadate, $tidspkt, $kontoId, $email, $phone, $leveringsvalg])[0]['id'];
        $lineId = (int)$this->sql("INSERT INTO ordrelinjer (ordre_id, posnr, vare_id, varenr, beskrivelse, antal, pris, rabat, momssats, lager) VALUES ($1, 1, 9804, 'SD804-1', 'Havestol', 1, 100, 0, 25, $2) RETURNING id", [$id, $lager])[0]['id'];
        $this->sql("INSERT INTO pos_betalinger (ordre_id, betalingstype, amount, valuta, valutakurs) VALUES ($1, 'Dankort', 125, 'DKK', 100)", [$id]);
        $draws = $drawnLagre ?? ($lager !== 0 ? [$lager] : []);
        foreach ($draws as $drawn) {
            $this->drawBatchSalg($id, $lineId, 9804, 1.0, $drawn);
        }
        return $id;
    }

    private function drawBatchSalg(int $ordreId, int $lineId, int $vareId, float $antal, ?int $lager): void
    {
        $this->sql("INSERT INTO batch_salg (batch_kob_id, vare_id, linje_id, salgsdate, ordre_id, antal, pris, lev_nr, lager, variant_id)
            VALUES (0, $1, $2, '2026-11-12', $3, $4, 100, 1, $5, 0)", [$vareId, $lineId, $ordreId, $antal, $lager]);
    }

    private function mapLocation(int $lager, string $locationGid): void
    {
        $this->sql("INSERT INTO shopify_location_map (shop_id, lager, location_gid) SELECT id, $1, $2 FROM shopify_shops WHERE shop_key = 'hml'", [$lager, $locationGid]);
    }

    private function link(int $id): ?array
    {
        return $this->sql("SELECT state, order_gid, order_name FROM shopify_order_links WHERE ordre_id = $1 AND direction = 'store'", [$id])[0] ?? null;
    }

    private static function creates(array $run): int
    {
        return count(array_filter($run['calls'], fn(array $c): bool => $c['operation'] === 'orderCreate'));
    }

    /** The debtor's export is parked: its sales go without a customer, email or phone. */
    private function park(int $adresserId): void
    {
        $this->sql("INSERT INTO shopify_customer_exports (shop_id, adresser_id, state) SELECT id, $1, 'parked' FROM shopify_shops WHERE shop_key = 'hml'", [$adresserId]);
    }

    public function testAPostedSaleBecomesOnePaidOrderAndAReplayChangesNothing(): void
    {
        $debtor = $this->debtor('SD804A', 'a@example.dk');
        $id = $this->sale($debtor);

        $r = $this->steps(['product', 'hml', 9804, 'SD804-1'], ['remote_customer', 'hml', ['firstName' => 'Hans', 'email' => 'a@example.dk', 'tags' => ['x']]]);
        [$variant, $customer] = $r['results'];
        $this->sql("INSERT INTO shopify_customer_links (shop_id, customer_gid, adresser_id) SELECT id, $1, $2 FROM shopify_shops WHERE shop_key = 'hml'", [$customer, $debtor]);
        $r = $this->steps(['enqueue', $id, '2026-11-12 10:31'], ['job', 'hml', $id], ['job', 'hml', $id], ['echo', 'hml', $id]);

        $this->assertTrue($r['results'][0]['queued']);
        $this->assertSame(['outcome' => 'done'], $r['results'][1]);
        $this->assertCount(1, $r['orders']['hml']);
        $o = $r['orders']['hml'][0];
        $this->assertSame(['saldi-butik', 'saldi-po-' . self::$db . "-$id"], $o['tags']);
        $this->assertSame(['BYPASS', 'PAID', 125.0, true, $customer, 'a@example.dk'], [$o['behaviour'], $o['financial'], (float)$o['paid'], $o['fulfilled'], $o['customer'], $o['email']],
            'K18: no Shopify stock is drawn; paid, taken along so fulfilled, with the customer');
        $this->assertSame([[$variant, 'sd804-1', 1, 125.0]], array_map(fn(array $l): array => [$l[0], $l[1], $l[2], (float)$l[3]], $o['lines']));
        $this->assertSame(['state' => 'created', 'order_gid' => $o['gid'], 'order_name' => $o['name']], $this->link($id), 'K54: the name is on the link');
        $this->assertCount(1, $r['receipts']['hml'], 'K42: the confirmation goes to the email');
        $this->assertSame(1, self::creates($r), 'the replay and the echo send nothing');
        $this->assertSame([], $this->sql("SELECT 1 FROM ordrer WHERE id = $1 AND kundeordnr IS NOT NULL AND kundeordnr <> ''", [$id]), 'K54: kundeordnr is left as the cashier typed it');
    }

    public function testALostAnswerIsAdoptedWithNoSecondOrder(): void
    {
        $debtor = $this->debtor('SD804B', 'b@example.dk');
        $this->park($debtor);
        $id = $this->sale($debtor);
        $this->steps(['product', 'hml', 9804, 'SD804-1']);

        $r = $this->steps(['job_lose', 'hml', $id, 20]);
        $this->assertSame('yield', $r['results'][0]['outcome'], 'the answer is lost and the search fails: it may have been created');
        $this->assertSame('create_started', $this->link($id)['state']);

        $r = $this->steps(['job', 'hml', $id], ['echo', 'hml', $id], ['job', 'hml', $id]);
        $this->assertSame(['outcome' => 'done'], $r['results'][0], 'the next run finds it by its tag before the settle time');
        $this->assertCount(1, $r['orders']['hml']);
        $this->assertSame(0, self::creates($r), 'no second order');
        $this->assertSame('created', $this->link($id)['state']);
    }

    public function testASendThatNeverArrivedIsSentAgainOnlyAfterTheSettleTime(): void
    {
        $debtor = $this->debtor('SD804C', 'c@example.dk');
        $this->park($debtor);
        $id = $this->sale($debtor);

        $r = $this->steps(['job_drop', 'hml', $id], ['job', 'hml', $id]);
        $this->assertSame('yield', $r['results'][0]['outcome']);
        $this->assertSame('yield', $r['results'][1]['outcome'], 'not found, but the search may lag: it waits');
        $this->assertSame([], $r['orders']['hml'] ?? []);

        $this->sql("UPDATE shopify_order_links SET flags = jsonb_set(flags, '{store,sent_at}', to_jsonb(extract(epoch FROM now())::int - 601))");
        $r = $this->steps(['job', 'hml', $id]);
        $this->assertSame(['outcome' => 'done'], $r['results'][0]);
        $this->assertSame(1, self::creates($r));
        $this->assertCount(1, $r['orders']['hml']);
    }

    public function testADebtorWithoutACustomerIsExportedFirstAndAParkedEmailGoesWithoutIt(): void
    {
        $new = $this->debtor('SD804D', 'd@example.dk');
        $taken = $this->debtor('SD804E', 'taget@example.dk');
        $one = $this->sale($new);
        $two = $this->sale($taken);

        $r = $this->steps(['remote_customer', 'hml', ['firstName' => 'Anden', 'email' => 'taget@example.dk']],
            ['job', 'hml', $one], ['customer', 'hml', $new], ['job', 'hml', $one],
            ['job', 'hml', $two], ['customer', 'hml', $taken], ['job', 'hml', $two]);

        $this->assertSame(['outcome' => 'yield', 'checkpoint' => [], 'run_after' => 60], $r['results'][1], 'K31: the customer is exported first');
        $this->assertSame(['outcome' => 'done'], $r['results'][3]);
        $orders = $r['orders']['hml'];
        $this->assertCount(2, $orders);
        $customer = $this->sql('SELECT customer_gid FROM shopify_customer_links WHERE adresser_id = $1', [$new])[0]['customer_gid'];
        $this->assertSame([$customer, 'd@example.dk'], [$orders[0]['customer'], $orders[0]['email']]);
        $this->assertSame('parked', $this->sql('SELECT state FROM shopify_customer_exports WHERE adresser_id = $1', [$taken])[0]['state']);
        $this->assertSame([null, null], [$orders[1]['customer'], $orders[1]['email']], 'a parked email: the order is not associated with the customer who has it');
        $this->assertCount(1, $r['receipts']['hml'], 'and gets no confirmation');
    }

    public function testTheShopOrderCarriesLeveringstypeFromTheChoiceTypeAndATakenAlongSaleIsDeliveredWithoutDeliveryFields(): void
    {
        $debtor = $this->debtor('SD804L', 'l@example.dk');
        $this->park($debtor);
        $choice = fn(string $navn, string $type, string $value): int => (int)$this->sql('INSERT INTO pos_leveringsvalg (navn, type, shopify_vaerdi) VALUES ($1, $2, $3) RETURNING id',
            [$navn, $type, $value])[0]['id'];
        // the names say the opposite of the types: only the type decides Leveringstype
        $pickup = $this->sale($debtor, '2026-11-12', '10:30', $choice('Levering fra Helsinge', 'afhentning', 'Hjemlevering'));
        $delivery = $this->sale($debtor, '2026-11-12', '10:40', $choice('Afhentning hos fragtmand', 'levering', 'EasyRoutes'));
        $this->sql("UPDATE ordrer SET oensket_levdato = '2026-11-20' WHERE id = $1", [$delivery]);
        $taken = $this->sale($debtor, '2026-11-12', '10:50', $choice('Kunden tager varen med', 'taget_med', 'Levering'));

        $r = $this->steps(['product', 'hml', 9804, 'SD804-1'], ['job', 'hml', $pickup], ['job', 'hml', $delivery], ['job', 'hml', $taken]);

        $this->assertSame(array_fill(0, 3, ['outcome' => 'done']), array_slice($r['results'], 1));
        $orders = [];
        foreach ($r['orders']['hml'] as $o) {
            $orders[(int)substr(end($o['tags']), strlen('saldi-po-' . self::$db . '-'))] = $o;
        }
        $this->assertSame([[['key' => 'Leveringsmaade', 'value' => 'Hjemlevering'], ['key' => 'Leveringstype', 'value' => 'afhentning']], false, false, null],
            [$orders[$pickup]['attributes'], $orders[$pickup]['fulfilled'], $orders[$pickup]['shipping'], $orders[$pickup]['note']], 'afhentning: no address, not yet handed over');
        $this->assertSame([[['key' => 'Leveringsmaade', 'value' => 'EasyRoutes'], ['key' => 'Leveringstype', 'value' => 'levering'], ['key' => 'Delivery Date', 'value' => '2026-11-20']], false, true, null],
            [$orders[$delivery]['attributes'], $orders[$delivery]['fulfilled'], $orders[$delivery]['shipping'], $orders[$delivery]['note']], 'levering: the address and the date');
        $this->assertSame([[], true, false, null], [$orders[$taken]['attributes'], $orders[$taken]['fulfilled'], $orders[$taken]['shipping'], $orders[$taken]['note']],
            'taken along: created delivered, with no delivery fields');
    }

    public function testARefusalIsListedAndTheNextRunBuildsTheOrderAgain(): void
    {
        $locs = $this->steps(['locations', 'hml'])['results'][0];
        $this->mapLocation(1, $locs[0]);
        $debtor = $this->debtor('SD804F', 'f@example.dk');
        $this->park($debtor);
        $id = $this->sale($debtor, '2026-11-12', '10:30', null, '', 1);
        $this->sql("INSERT INTO shopify_product_links (shop_id, vare_id, variant_id, variant_gid) SELECT id, 9804, 0, 'gid://shopify/ProductVariant/999999' FROM shopify_shops");

        $r = $this->steps(['job', 'hml', $id]);
        $this->assertSame(['outcome' => 'done'], $r['results'][0]);
        $this->assertSame('refused', $this->link($id)['state']);
        $this->assertSame([['kind' => 'store.export', 'ref' => "ordre:$id"]], $this->sql('SELECT kind, ref FROM shopify_errors WHERE resolved_at IS NULL'));

        $this->sql('DELETE FROM shopify_product_links');
        $r = $this->steps(['job', 'hml', $id]);
        $this->assertSame('created', $this->link($id)['state'], 'built again: the item goes as a custom item now');
        $this->assertSame([[null, 'Havestol', 1, 125.0]], array_map(fn(array $l): array => [$l[0], $l[1], $l[2], (float)$l[3]], $r['orders']['hml'][0]['lines']));
        $this->assertSame([], $this->sql('SELECT kind FROM shopify_errors WHERE resolved_at IS NULL'));
    }

    public function testOnlySalesFromGoLiveWithADebtorOrADeliveryGoAndTheScanFindsThoseNeverQueued(): void
    {
        $debtor = $this->debtor('SD804G', 'g@example.dk');
        $choice = (int)$this->sql("INSERT INTO pos_leveringsvalg (navn, type, shopify_vaerdi) VALUES ('Levering', 'levering', 'EasyRoutes') RETURNING id")[0]['id'];
        // the scan looks back SHOPIFY_STORE_ORDER_RECOVER_DAYS (7) from now(), so its sales are dated from the run's own day
        $day = date('Y-m-d', strtotime('-1 day'));
        $before = $this->sale($debtor, '2026-11-10', '07:59');
        $anonymous = $this->sale(0, $day);
        $delivery = $this->sale(0, $day, '11:00', $choice);
        $old = $this->sale($debtor, date('Y-m-d', strtotime('-8 days')));
        $sale = $this->sale($debtor, $day, '12:00');
        // an account payment: a POS order with no lines
        $payment = $this->sale($debtor, $day, '12:05');
        $this->sql('DELETE FROM ordrelinjer WHERE ordre_id = $1', [$payment]);
        $this->sql('UPDATE ordrer SET moms = 0 WHERE id = $1', [$payment]);

        $r = $this->steps(['enqueue', $before, '2026-11-10 07:59'], ['recover', 'hml']);
        $this->assertFalse($r['results'][0]['queued'], 'K38: the shop was not live yet');
        $queued = array_map('intval', array_column($this->sql("SELECT (payload->>'ordre_id')::int AS id FROM shopify_jobs WHERE type = 'store.export' ORDER BY 1"), 'id'));
        $this->assertSame([$delivery, $sale], $queued, 'the scan queues the sales from go-live that were never queued and would go, so those that never go hold no place under its limit');
        $this->assertNotContains($old, $queued);

        $r = $this->steps(['job', 'hml', $before], ['job', 'hml', $anonymous], ['job', 'hml', $payment], ['job', 'hml', $delivery]);
        $this->assertCount(1, $r['orders']['hml'], 'K37, K38: the sale before go-live, the anonymous cash sale and the account payment stay in Saldi');
        $this->assertNull($r['orders']['hml'][0]['customer']);
        $this->assertFalse($r['orders']['hml'][0]['fulfilled'], 'a delivery is not fulfilled at once');
        $this->assertSame([], $this->sql("SELECT ordre_id FROM shopify_order_links WHERE ordre_id IN ($1, $2, $3)", [$before, $anonymous, $payment]));
    }

    /**
     * A delivery's date reaches the shop as Delivery Date in YYYY-MM-DD under any DateStyle, and an undated delivery
     * gets the note instead. 3 April under 'SQL, DMY' prints 03/04/2026, which a loose parse reads as 4 March.
     */
    public function testADeliveryDateGoesAsDeliveryDateInIsoFormatWhateverTheDateStyle(): void
    {
        $this->sql('ALTER DATABASE ' . pg_escape_identifier($this->conn, self::$db) . " SET datestyle = 'SQL, DMY'");
        try {
            $choice = (int)$this->sql("INSERT INTO pos_leveringsvalg (navn, type, shopify_vaerdi) VALUES ('Levering', 'levering', 'EasyRoutes') RETURNING id")[0]['id'];
            $dated = $this->sale(0, '2026-11-12', '13:00', $choice);
            $this->sql("UPDATE ordrer SET oensket_levdato = '2026-04-03' WHERE id = $1", [$dated]);
            $undated = $this->sale(0, '2026-11-12', '13:05', $choice);

            $r = $this->steps(['job', 'hml', $dated], ['job', 'hml', $undated]);
        } finally {
            $this->sql('ALTER DATABASE ' . pg_escape_identifier($this->conn, self::$db) . ' RESET datestyle');
        }
        $orders = $r['orders']['hml'];
        $this->assertCount(2, $orders);
        $byTag = [];
        foreach ($orders as $o) {
            $byTag[in_array("saldi-po-" . self::$db . "-$dated", $o['tags'], true) ? 'dated' : 'undated'] = $o;
        }
        $this->assertSame([['key' => 'Leveringsmaade', 'value' => 'EasyRoutes'], ['key' => 'Leveringstype', 'value' => 'levering'], ['key' => 'Delivery Date', 'value' => '2026-04-03']],
            $byTag['dated']['attributes']);
        $this->assertNull($byTag['dated']['note']);
        $this->assertSame([['key' => 'Leveringsmaade', 'value' => 'EasyRoutes'], ['key' => 'Leveringstype', 'value' => 'levering']], $byTag['undated']['attributes']);
        $this->assertSame('Leveringsdato aftales med kunden', $byTag['undated']['note']);
    }

    public function testARefusedOrderPhoneRetriesOnceWithoutPhoneAndRecordsAnInfoRow(): void
    {
        $setup = $this->steps(['locations', 'hml'], ['remote_customer', 'hml', ['firstName' => 'Morten', 'email' => 'm@example.dk', 'tags' => ['x']]]);
        $this->mapLocation(1, $setup['results'][0][0]);
        $debtor = $this->debtor('SD804P1', 'm@example.dk');
        $this->sql("INSERT INTO shopify_customer_links (shop_id, customer_gid, adresser_id) SELECT id, $1, $2 FROM shopify_shops WHERE shop_key = 'hml'", [$setup['results'][1], $debtor]);
        $id = $this->sale($debtor, '2026-11-12', '10:30', null, '11223344', 1);

        $r = $this->steps(['job_with_errors', 'hml', $id, [
            0 => ['user_errors' => [['field' => ['order', 'phone'], 'message' => 'Phone is invalid']]],
        ]]);

        $this->assertSame(['outcome' => 'done'], $r['results'][0]);
        $this->assertSame('created', $this->link($id)['state']);
        $this->assertCount(2, $r['order_creates'], 'sent once with the phone, then once without');
        $this->assertSame('+4511223344', $r['order_creates'][0]['order']['phone']);
        $this->assertArrayNotHasKey('phone', $r['order_creates'][1]['order']);
        $this->assertCount(1, $r['orders']['hml']);
        $this->assertNull($r['orders']['hml'][0]['phone']);
        $flags = json_decode((string)$this->sql("SELECT flags FROM shopify_order_links WHERE ordre_id = $1 AND direction = 'store'", [$id])[0]['flags'], true);
        $this->assertArrayNotHasKey('phone', $flags['store']['vars']['order'], 'frozen input on link is updated without phone');
        $this->assertSame([['kind' => 'store.phone', 'ref' => "ordre:$id", 'severity' => 'info']],
            $this->sql('SELECT kind, ref, severity FROM shopify_errors WHERE resolved_at IS NULL'));
    }

    public function testARefusedShippingAddressPhoneDropsPhoneFromBothAndPersistsTheFrozenInput(): void
    {
        $choice = (int)$this->sql("INSERT INTO pos_leveringsvalg (navn, type, shopify_vaerdi) VALUES ('Levering', 'levering', 'EasyRoutes') RETURNING id")[0]['id'];
        $setup = $this->steps(['remote_customer', 'hml', ['firstName' => 'Morten', 'email' => 'm2@example.dk', 'tags' => ['x']]]);
        $debtor = $this->debtor('SD804P2', 'm2@example.dk');
        $this->sql("INSERT INTO shopify_customer_links (shop_id, customer_gid, adresser_id) SELECT id, $1, $2 FROM shopify_shops WHERE shop_key = 'hml'", [$setup['results'][0], $debtor]);
        $id = $this->sale($debtor, '2026-11-12', '10:30', $choice, '11223344', 1);

        // first send refused on shippingAddress.phone; second send (phone-less) times out before reaching Shopify
        $r = $this->steps(['job_with_errors', 'hml', $id, [
            0 => ['user_errors' => [['field' => ['order', 'shippingAddress', 'phone'], 'message' => 'Phone is invalid']]],
            1 => ['timeout' => true],
        ]]);

        $this->assertSame('yield', $r['results'][0]['outcome']);
        $this->assertSame('create_started', $this->link($id)['state']);
        $this->assertCount(2, $r['order_creates']);
        $this->assertSame('+4511223344', $r['order_creates'][0]['order']['shippingAddress']['phone']);
        $this->assertArrayNotHasKey('phone', $r['order_creates'][1]['order']);
        $this->assertArrayNotHasKey('phone', $r['order_creates'][1]['order']['shippingAddress']);
        // info row recorded BEFORE the resend, and frozen vars already phone-less
        $this->assertSame([['kind' => 'store.phone', 'ref' => "ordre:$id", 'severity' => 'info']],
            $this->sql('SELECT kind, ref, severity FROM shopify_errors WHERE resolved_at IS NULL'));
        $flags = json_decode((string)$this->sql("SELECT flags FROM shopify_order_links WHERE ordre_id = $1 AND direction = 'store'", [$id])[0]['flags'], true);
        $this->assertArrayNotHasKey('phone', $flags['store']['vars']['order']);
        $this->assertArrayNotHasKey('phone', $flags['store']['vars']['order']['shippingAddress']);

        // after settle time, the retry resends the frozen phone-less input directly (1 create call)
        $this->sql("UPDATE shopify_order_links SET flags = jsonb_set(flags, '{store,sent_at}', to_jsonb(extract(epoch FROM now())::int - 601)) WHERE ordre_id = $1", [$id]);
        $r = $this->steps(['job', 'hml', $id]);
        $this->assertSame(['outcome' => 'done'], $r['results'][0]);
        $this->assertSame('created', $this->link($id)['state']);
        $this->assertCount(1, $r['order_creates']);
        $this->assertArrayNotHasKey('phone', $r['order_creates'][0]['order']);
        $this->assertArrayNotHasKey('phone', $r['order_creates'][0]['order']['shippingAddress']);
        $this->assertNull($r['orders']['hml'][0]['phone']);
        $this->assertNull($r['orders']['hml'][0]['shipping_phone']);
        $this->assertSame([['kind' => 'store.phone', 'ref' => "ordre:$id", 'severity' => 'info']],
            $this->sql('SELECT kind, ref, severity FROM shopify_errors WHERE resolved_at IS NULL'));
    }

    public function testASecondRefusalAfterDroppingPhoneRefusesTheSaleAndResolvesPhoneInfo(): void
    {
        $setup = $this->steps(['locations', 'hml'], ['remote_customer', 'hml', ['firstName' => 'Morten', 'email' => 'm3@example.dk', 'tags' => ['x']]]);
        $this->mapLocation(1, $setup['results'][0][0]);
        $debtor = $this->debtor('SD804P3', 'm3@example.dk');
        $this->sql("INSERT INTO shopify_customer_links (shop_id, customer_gid, adresser_id) SELECT id, $1, $2 FROM shopify_shops WHERE shop_key = 'hml'", [$setup['results'][1], $debtor]);
        $id = $this->sale($debtor, '2026-11-12', '10:30', null, '11223344', 1);

        $r = $this->steps(['job_with_errors', 'hml', $id, [
            0 => ['user_errors' => [['field' => ['order', 'phone'], 'message' => 'Phone is invalid']]],
            1 => ['user_errors' => [['field' => ['order', 'lineItems', '0', 'variantId'], 'message' => 'Variant does not exist']]],
        ]]);

        $this->assertSame(['outcome' => 'done'], $r['results'][0]);
        $this->assertSame('refused', $this->link($id)['state']);
        $this->assertCount(2, $r['order_creates'], 'sent once with phone, once without, then refused');
        $this->assertSame([['kind' => 'store.export', 'ref' => "ordre:$id", 'severity' => 'error']],
            $this->sql('SELECT kind, ref, severity FROM shopify_errors WHERE resolved_at IS NULL'));
    }

    public function testAPhoneErrorAlongsideAnotherUserErrorRefusesWithoutRetrying(): void
    {
        $setup = $this->steps(['locations', 'hml'], ['remote_customer', 'hml', ['firstName' => 'Morten', 'email' => 'm4@example.dk', 'tags' => ['x']]]);
        $this->mapLocation(1, $setup['results'][0][0]);
        $debtor = $this->debtor('SD804P4', 'm4@example.dk');
        $this->sql("INSERT INTO shopify_customer_links (shop_id, customer_gid, adresser_id) SELECT id, $1, $2 FROM shopify_shops WHERE shop_key = 'hml'", [$setup['results'][1], $debtor]);
        $id = $this->sale($debtor, '2026-11-12', '10:30', null, '11223344', 1);

        $r = $this->steps(['job_with_errors', 'hml', $id, [
            0 => ['user_errors' => [
                ['field' => ['order', 'phone'], 'message' => 'Phone is invalid'],
                ['field' => ['order', 'lineItems', '0', 'variantId'], 'message' => 'Variant does not exist'],
            ]],
        ]]);

        $this->assertSame(['outcome' => 'done'], $r['results'][0]);
        $this->assertSame('refused', $this->link($id)['state']);
        $this->assertCount(1, $r['order_creates'], 'mixed user errors refuse immediately without resending');
        $this->assertSame([['kind' => 'store.export', 'ref' => "ordre:$id", 'severity' => 'error']],
            $this->sql('SELECT kind, ref, severity FROM shopify_errors WHERE resolved_at IS NULL'));
    }

    public function testATakenAlongSaleFromAMappedLagerIsFulfilledAtThatLocation(): void
    {
        // default shop has Lager 1 first; add Mårum as a later location so routing without fulfillment.locationId would pick Lager 1 instead
        $setup = $this->steps(['locations', 'hml'], ['location', 'hml', 'Mårum']);
        $defaultLoc = $setup['results'][0][0];
        $maarumLoc = $setup['results'][1];
        $this->assertNotSame($defaultLoc, $maarumLoc);
        $this->mapLocation(3, $defaultLoc);
        $this->mapLocation(4, $maarumLoc);
        $debtor = $this->debtor('SD804M1', 'loc1@example.dk');
        $this->park($debtor);
        $id = $this->sale($debtor, '2026-11-12', '10:30', null, '', 4);

        $r = $this->steps(['job', 'hml', $id]);

        $this->assertSame(['outcome' => 'done'], $r['results'][0]);
        $this->assertSame('created', $this->link($id)['state']);
        $this->assertSame(['locationId' => $maarumLoc], $r['order_creates'][0]['order']['fulfillment'] ?? null);
        $this->assertSame([$maarumLoc], $r['orders']['hml'][0]['fulfillment_locations'], 'fulfilled at Mårum, not Shopify\'s first location');
        $this->assertSame([], $this->sql('SELECT kind FROM shopify_errors WHERE resolved_at IS NULL'));
    }

    public function testATakenAlongSaleWithSeveralOrUnmappedLagreFallsBackWithAWarning(): void
    {
        $setup = $this->steps(['locations', 'hml'], ['location', 'hml', 'Mårum']);
        $defaultLoc = $setup['results'][0][0];
        $maarumLoc = $setup['results'][1];
        $this->mapLocation(3, $defaultLoc);
        $this->mapLocation(4, $maarumLoc);
        $debtor = $this->debtor('SD804M2', 'loc2@example.dk');
        $this->park($debtor);

        // sale 1: draws from two different lagre (4 and 3)
        $multi = $this->sale($debtor, '2026-11-12', '10:30', null, '', 4);
        $line2 = (int)$this->sql("INSERT INTO ordrelinjer (ordre_id, posnr, vare_id, varenr, beskrivelse, antal, pris, rabat, momssats, lager) VALUES ($1, 2, 9805, 'SD804-2', 'Hynde', 1, 100, 0, 25, 3) RETURNING id", [$multi])[0]['id'];
        $this->drawBatchSalg($multi, $line2, 9805, 1.0, 3);
        $this->sql('UPDATE ordrer SET sum = 200, moms = 50 WHERE id = $1', [$multi]);
        $this->sql('UPDATE pos_betalinger SET amount = 250 WHERE ordre_id = $1', [$multi]);

        // sale 2: draws from lager 9 which is not mapped for this shop
        $unmapped = $this->sale($debtor, '2026-11-12', '10:35', null, '', 9);

        // sale 3: pickup (afhentning) from unmapped lager 9 — not fulfilled on create, so no warning
        $pickupChoice = (int)$this->sql("INSERT INTO pos_leveringsvalg (navn, type, shopify_vaerdi) VALUES ('Afhentning', 'afhentning', 'Afhentning') RETURNING id")[0]['id'];
        $pickup = $this->sale($debtor, '2026-11-12', '10:40', $pickupChoice, '', 9);

        $r = $this->steps(['job', 'hml', $multi], ['job', 'hml', $unmapped], ['job', 'hml', $pickup]);

        $this->assertSame([['outcome' => 'done'], ['outcome' => 'done'], ['outcome' => 'done']], $r['results']);
        $this->assertArrayNotHasKey('fulfillment', $r['order_creates'][0]['order']);
        $this->assertSame('FULFILLED', $r['order_creates'][0]['order']['fulfillmentStatus']);
        $this->assertArrayNotHasKey('fulfillment', $r['order_creates'][1]['order']);
        $this->assertSame('FULFILLED', $r['order_creates'][1]['order']['fulfillmentStatus']);
        $this->assertArrayNotHasKey('fulfillment', $r['order_creates'][2]['order']);
        $this->assertArrayNotHasKey('fulfillmentStatus', $r['order_creates'][2]['order']);

        $errors = $this->sql("SELECT kind, ref, severity, message FROM shopify_errors WHERE resolved_at IS NULL ORDER BY id");
        $this->assertCount(2, $errors);
        $this->assertSame(['store.location', "ordre:$multi", 'warning'], [$errors[0]['kind'], $errors[0]['ref'], $errors[0]['severity']]);
        $this->assertStringContainsString('several lagre', $errors[0]['message']);
        $this->assertSame(['store.location', "ordre:$unmapped", 'warning'], [$errors[1]['kind'], $errors[1]['ref'], $errors[1]['severity']]);
        $this->assertStringContainsString('not mapped', $errors[1]['message']);
    }

    public function testBatchSalgLagerOneFulfilsAtLagerOneWhenLineHasLagerZero(): void
    {
        // default shop has Lager 1 first; map lager 1 to a second location so routing without fulfillment.locationId would miss it.
        // Item 9807 has no VG in the worker's fiscal year, proving we read posting's batch_salg rather than re-deriving from VG/fiscal_year.
        $setup = $this->steps(['locations', 'hml'], ['location', 'hml', 'Lager 1 Mapped']);
        $mappedLoc = $setup['results'][1];
        $this->assertNotSame($setup['results'][0][0], $mappedLoc);
        $this->mapLocation(1, $mappedLoc);
        $debtor = $this->debtor('SD804M3', 'loc3@example.dk');
        $this->park($debtor);
        $id = $this->sale($debtor, '2026-11-12', '10:30', null, '', 0, [1]);
        $this->sql("UPDATE ordrelinjer SET vare_id = 9807, varenr = 'SD804-OTHER-FY' WHERE ordre_id = $1", [$id]);
        $this->sql("UPDATE batch_salg SET vare_id = 9807 WHERE ordre_id = $1", [$id]);

        $r = $this->steps(['job', 'hml', $id]);

        $this->assertSame(['outcome' => 'done'], $r['results'][0]);
        $this->assertSame('created', $this->link($id)['state']);
        $this->assertSame(['locationId' => $mappedLoc], $r['order_creates'][0]['order']['fulfillment'] ?? null);
        $this->assertSame([$mappedLoc], $r['orders']['hml'][0]['fulfillment_locations']);
        $this->assertSame([], $this->sql('SELECT kind FROM shopify_errors WHERE resolved_at IS NULL'));
    }

    public function testBatchSalgSeveralLagreWarnsEvenWhenOrderLinesShareOneLager(): void
    {
        $setup = $this->steps(['locations', 'hml'], ['location', 'hml', 'Mårum'], ['location', 'hml', 'Lejre']);
        $maarumLoc = $setup['results'][1];
        $lejreLoc = $setup['results'][2];
        $this->mapLocation(4, $maarumLoc);
        $this->mapLocation(6, $lejreLoc);
        $debtor = $this->debtor('SD804M4', 'loc4@example.dk');
        $this->park($debtor);

        // both order lines are marked lager 4, but posting drew from lager 4 and lager 6 in batch_salg (e.g. batch-controlled reservation)
        $id = $this->sale($debtor, '2026-11-12', '10:30', null, '', 4, [4]);
        $line2 = (int)$this->sql("INSERT INTO ordrelinjer (ordre_id, posnr, vare_id, varenr, beskrivelse, antal, pris, rabat, momssats, lager) VALUES ($1, 2, 9805, 'SD804-2', 'Hynde', 1, 100, 0, 25, 4) RETURNING id", [$id])[0]['id'];
        $this->drawBatchSalg($id, $line2, 9805, 1.0, 6);
        $this->sql('UPDATE ordrer SET sum = 200, moms = 50 WHERE id = $1', [$id]);
        $this->sql('UPDATE pos_betalinger SET amount = 250 WHERE ordre_id = $1', [$id]);

        $r = $this->steps(['job', 'hml', $id]);

        $this->assertSame(['outcome' => 'done'], $r['results'][0]);
        $this->assertSame('created', $this->link($id)['state']);
        $this->assertArrayNotHasKey('fulfillment', $r['order_creates'][0]['order']);
        $this->assertSame('FULFILLED', $r['order_creates'][0]['order']['fulfillmentStatus']);
        $errors = $this->sql("SELECT kind, ref, severity, message FROM shopify_errors WHERE resolved_at IS NULL");
        $this->assertCount(1, $errors);
        $this->assertSame(['store.location', "ordre:$id", 'warning'], [$errors[0]['kind'], $errors[0]['ref'], $errors[0]['severity']]);
        $this->assertStringContainsString('several lagre (4, 6)', $errors[0]['message']);
    }

    public function testBatchSalgNullLagerFallsBackWithAWarning(): void
    {
        $setup = $this->steps(['locations', 'hml'], ['location', 'hml', 'Mårum']);
        $this->mapLocation(4, $setup['results'][1]);
        $debtor = $this->debtor('SD804M5', 'loc5@example.dk');
        $this->park($debtor);

        // order line says mapped lager 4, but posting inserted batch_salg without lager (NULL)
        $nullLager = $this->sale($debtor, '2026-11-12', '10:30', null, '', 4, [null]);
        // order line says mapped lager 4, but there are no batch_salg rows at all
        $noBatch = $this->sale($debtor, '2026-11-12', '10:35', null, '', 4, []);

        $r = $this->steps(['job', 'hml', $nullLager], ['job', 'hml', $noBatch]);

        $this->assertSame([['outcome' => 'done'], ['outcome' => 'done']], $r['results']);
        $this->assertArrayNotHasKey('fulfillment', $r['order_creates'][0]['order']);
        $this->assertArrayNotHasKey('fulfillment', $r['order_creates'][1]['order']);
        $errors = $this->sql("SELECT kind, ref, severity, message FROM shopify_errors WHERE resolved_at IS NULL ORDER BY id");
        $this->assertCount(2, $errors);
        $this->assertSame(['store.location', "ordre:$nullLager", 'warning'], [$errors[0]['kind'], $errors[0]['ref'], $errors[0]['severity']]);
        $this->assertStringContainsString('without a lager', $errors[0]['message']);
        $this->assertSame(['store.location', "ordre:$noBatch", 'warning'], [$errors[1]['kind'], $errors[1]['ref'], $errors[1]['severity']]);
        $this->assertStringContainsString('no batch_salg drawing rows', $errors[1]['message']);
    }

    public function testNegativeLagerInBatchSalgIsNotMappedToLagerOne(): void
    {
        $setup = $this->steps(['locations', 'hml'], ['location', 'hml', 'Lager 1 Mapped']);
        $this->mapLocation(1, $setup['results'][1]);
        $debtor = $this->debtor('SD804M6', 'loc6@example.dk');
        $this->park($debtor);

        // lager -1 in both ordrelinjer and batch_salg: must NOT fall back to mapped lager 1
        $id = $this->sale($debtor, '2026-11-12', '10:30', null, '', -1, [-1]);

        $r = $this->steps(['job', 'hml', $id]);

        $this->assertSame(['outcome' => 'done'], $r['results'][0]);
        $this->assertSame('created', $this->link($id)['state']);
        $this->assertArrayNotHasKey('fulfillment', $r['order_creates'][0]['order']);
        $this->assertSame('FULFILLED', $r['order_creates'][0]['order']['fulfillmentStatus']);
        $errors = $this->sql("SELECT kind, ref, severity, message FROM shopify_errors WHERE resolved_at IS NULL");
        $this->assertCount(1, $errors);
        $this->assertSame(['store.location', "ordre:$id", 'warning'], [$errors[0]['kind'], $errors[0]['ref'], $errors[0]['severity']]);
        $this->assertStringContainsString('lager -1', $errors[0]['message']);
        $this->assertStringContainsString('not mapped', $errors[0]['message']);
    }

    public function testServiceLineWithoutBatchSalgRowOnAnotherLagerIsIgnored(): void
    {
        $setup = $this->steps(['locations', 'hml'], ['location', 'hml', 'Mårum']);
        $defaultLoc = $setup['results'][0][0];
        $maarumLoc = $setup['results'][1];
        $this->mapLocation(4, $maarumLoc);
        $this->mapLocation(6, $defaultLoc);
        $debtor = $this->debtor('SD804M7', 'loc7@example.dk');
        $this->park($debtor);

        // line 1: drew from lager 4 in batch_salg; line 2: service line on ordrelinjer.lager 6 with no batch_salg row
        $id = $this->sale($debtor, '2026-11-12', '10:30', null, '', 4, [4]);
        $this->sql("INSERT INTO ordrelinjer (ordre_id, posnr, vare_id, varenr, beskrivelse, antal, pris, rabat, momssats, lager) VALUES ($1, 2, 9806, 'SD804-SVC', 'Samling', 1, 100, 0, 25, 6)", [$id]);
        $this->sql('UPDATE ordrer SET sum = 200, moms = 50 WHERE id = $1', [$id]);
        $this->sql('UPDATE pos_betalinger SET amount = 250 WHERE ordre_id = $1', [$id]);

        $r = $this->steps(['job', 'hml', $id]);

        $this->assertSame(['outcome' => 'done'], $r['results'][0]);
        $this->assertSame('created', $this->link($id)['state']);
        $this->assertSame(['locationId' => $maarumLoc], $r['order_creates'][0]['order']['fulfillment'] ?? null);
        $this->assertSame([$maarumLoc], $r['orders']['hml'][0]['fulfillment_locations']);
        $this->assertSame([], $this->sql('SELECT kind FROM shopify_errors WHERE resolved_at IS NULL'));
    }

    public function testARefusalAfterRestartOnPhoneLessReplayResolvesStorePhoneInfo(): void
    {
        $setup = $this->steps(['locations', 'hml'], ['remote_customer', 'hml', ['firstName' => 'Morten', 'email' => 'm5@example.dk', 'tags' => ['x']]]);
        $this->mapLocation(1, $setup['results'][0][0]);
        $debtor = $this->debtor('SD804P5', 'm5@example.dk');
        $this->sql("INSERT INTO shopify_customer_links (shop_id, customer_gid, adresser_id) SELECT id, $1, $2 FROM shopify_shops WHERE shop_key = 'hml'", [$setup['results'][1], $debtor]);
        $id = $this->sale($debtor, '2026-11-12', '10:30', null, '11223344', 1);

        // run 1: phone refused, then phone-less send times out before reaching Shopify
        $r1 = $this->steps(['job_with_errors', 'hml', $id, [
            0 => ['user_errors' => [['field' => ['order', 'phone'], 'message' => 'Phone is invalid']]],
            1 => ['timeout' => true],
        ]]);
        $this->assertSame('yield', $r1['results'][0]['outcome']);
        $this->assertSame('create_started', $this->link($id)['state']);
        $this->assertSame([['kind' => 'store.phone', 'ref' => "ordre:$id", 'severity' => 'info']],
            $this->sql('SELECT kind, ref, severity FROM shopify_errors WHERE resolved_at IS NULL'));

        // after settle window and a fresh worker run: negative reconcile, then phone-less replay is refused on variantId
        $this->sql("UPDATE shopify_order_links SET flags = jsonb_set(flags, '{store,sent_at}', to_jsonb(extract(epoch FROM now())::int - 601)) WHERE ordre_id = $1", [$id]);
        $r2 = $this->steps(['job_with_errors', 'hml', $id, [
            0 => ['user_errors' => [['field' => ['order', 'lineItems', '0', 'variantId'], 'message' => 'Variant does not exist']]],
        ]]);

        $this->assertSame(['outcome' => 'done'], $r2['results'][0]);
        $this->assertSame('refused', $this->link($id)['state']);
        $this->assertCount(1, $r2['order_creates']);
        $this->assertArrayNotHasKey('phone', $r2['order_creates'][0]['order']);
        $this->assertSame([['kind' => 'store.export', 'ref' => "ordre:$id", 'severity' => 'error']],
            $this->sql('SELECT kind, ref, severity FROM shopify_errors WHERE resolved_at IS NULL'), 'store.phone is resolved even when the refusal happens in a later run');
    }

    public function testARefusedShippingAddressPhoneWhosePhoneLessCreateIsLostAdoptsWithoutAThirdCreate(): void
    {
        $choice = (int)$this->sql("INSERT INTO pos_leveringsvalg (navn, type, shopify_vaerdi) VALUES ('Levering', 'levering', 'EasyRoutes') RETURNING id")[0]['id'];
        $setup = $this->steps(['remote_customer', 'hml', ['firstName' => 'Morten', 'email' => 'm6@example.dk', 'tags' => ['x']]]);
        $debtor = $this->debtor('SD804P6', 'm6@example.dk');
        $this->sql("INSERT INTO shopify_customer_links (shop_id, customer_gid, adresser_id) SELECT id, $1, $2 FROM shopify_shops WHERE shop_key = 'hml'", [$setup['results'][0], $debtor]);
        $id = $this->sale($debtor, '2026-11-12', '10:30', $choice, '11223344', 1);

        // run 1: shippingAddress.phone refused; phone-less create is APPLIED in Shopify, response is lost, and reconcile searches fail
        $r1 = $this->steps(['job_with_errors', 'hml', $id, [
            0 => ['user_errors' => [['field' => ['order', 'shippingAddress', 'phone'], 'message' => 'Phone is invalid']]],
            1 => ['lose_after_apply' => true, 'search_fails' => 20],
        ]]);

        $this->assertSame('yield', $r1['results'][0]['outcome']);
        $this->assertSame('create_started', $this->link($id)['state']);
        $this->assertCount(2, $r1['order_creates']);
        $this->assertSame('+4511223344', $r1['order_creates'][0]['order']['shippingAddress']['phone']);
        $this->assertArrayNotHasKey('phone', $r1['order_creates'][1]['order']);
        $this->assertArrayNotHasKey('phone', $r1['order_creates'][1]['order']['shippingAddress']);
        $this->assertCount(1, $r1['orders']['hml'], 'the phone-less create was applied in Shopify');
        $createdGid = $r1['orders']['hml'][0]['gid'];
        $this->assertSame([['kind' => 'store.phone', 'ref' => "ordre:$id", 'severity' => 'info']],
            $this->sql('SELECT kind, ref, severity FROM shopify_errors WHERE resolved_at IS NULL'));

        // run 2: finds the existing order by tag/sourceIdentifier and adopts it without a third orderCreate
        $r2 = $this->steps(['job', 'hml', $id]);

        $this->assertSame(['outcome' => 'done'], $r2['results'][0]);
        $this->assertSame('created', $this->link($id)['state']);
        $this->assertSame($createdGid, $this->link($id)['order_gid']);
        $this->assertCount(0, $r2['order_creates'], 'no third orderCreate');
        $this->assertCount(1, $r2['orders']['hml']);
        $this->assertNull($r2['orders']['hml'][0]['phone']);
        $this->assertNull($r2['orders']['hml'][0]['shipping_phone']);
        $flags = json_decode((string)$this->sql("SELECT flags FROM shopify_order_links WHERE ordre_id = $1 AND direction = 'store'", [$id])[0]['flags'], true);
        $this->assertArrayNotHasKey('phone', $flags['store']['vars']['order']);
        $this->assertArrayNotHasKey('phone', $flags['store']['vars']['order']['shippingAddress']);
        $this->assertSame([['kind' => 'store.phone', 'ref' => "ordre:$id", 'severity' => 'info']],
            $this->sql('SELECT kind, ref, severity FROM shopify_errors WHERE resolved_at IS NULL'));
    }

    private const GONE_LOCATION = 'gid://shopify/Location/999999';
    private const PHONE_ERROR = ['field' => ['order', 'phone'], 'message' => 'Phone is invalid'];
    private const LOCATION_ERROR = ['field' => ['order', 'fulfillment', 'locationId'], 'message' => 'Location does not exist'];

    /** A taken-along sale with a phone that drew only from lager 4, which is mapped to a location Shopify no longer has. */
    private function saleAtAGoneLocation(string $kontonr): array
    {
        $setup = $this->steps(['locations', 'hml'], ['remote_customer', 'hml', ['firstName' => 'Morten', 'email' => "$kontonr@example.dk", 'tags' => ['x']]]);
        $this->mapLocation(4, self::GONE_LOCATION);
        $debtor = $this->debtor($kontonr, "$kontonr@example.dk");
        $this->sql("INSERT INTO shopify_customer_links (shop_id, customer_gid, adresser_id) SELECT id, $1, $2 FROM shopify_shops WHERE shop_key = 'hml'", [$setup['results'][1], $debtor]);
        return [$this->sale($debtor, '2026-11-12', '10:30', null, '11223344', 4), $setup['results'][0][0]];
    }

    private function storeFlags(int $id): array
    {
        return json_decode((string)$this->sql("SELECT flags FROM shopify_order_links WHERE ordre_id = $1 AND direction = 'store'", [$id])[0]['flags'], true)['store'];
    }

    private function openErrors(): array
    {
        return $this->sql('SELECT kind, ref, severity FROM shopify_errors WHERE resolved_at IS NULL ORDER BY kind');
    }

    public function testAMappedLocationShopifyNoLongerHasIsDroppedAndTheSaleIsFulfilledAtTheDefaultLocation(): void
    {
        [$id, $defaultLoc] = $this->saleAtAGoneLocation('SD804L1');

        $r = $this->steps(['job_with_errors', 'hml', $id, []]);

        $this->assertSame(['outcome' => 'done'], $r['results'][0]);
        $this->assertSame('created', $this->link($id)['state']);
        $this->assertCount(2, $r['order_creates'], 'sent once at the mapped location, then once without it');
        $this->assertSame(['locationId' => self::GONE_LOCATION], $r['order_creates'][0]['order']['fulfillment'] ?? null);
        $this->assertArrayNotHasKey('fulfillment', $r['order_creates'][1]['order']);
        $this->assertSame('FULFILLED', $r['order_creates'][1]['order']['fulfillmentStatus']);
        $this->assertSame('+4511223344', $r['order_creates'][1]['order']['phone'], 'only the location is dropped');
        $this->assertCount(1, $r['orders']['hml']);
        $this->assertSame([$defaultLoc], $r['orders']['hml'][0]['fulfillment_locations'], "fulfilled at Shopify's default location");
        $before = $r['frozen_at_send'][1];
        $this->assertArrayNotHasKey('fulfillment', $before['vars']['order'], 'the location-less input is kept before the resend leaves');
        $this->assertNotNull($before['sent_at']);
        $this->assertStringContainsString(self::GONE_LOCATION, $before['location_warning']);
        $this->assertStringContainsString('Location does not exist', $before['location_warning']);
        $this->assertArrayNotHasKey('fulfillment', $this->storeFlags($id)['vars']['order']);
        $this->assertSame([['kind' => 'store.location', 'ref' => "ordre:$id", 'severity' => 'warning']], $this->openErrors());
        $warning = $this->sql("SELECT message, occurrences FROM shopify_errors WHERE kind = 'store.location' AND resolved_at IS NULL")[0];
        $this->assertSame(1, (int)$warning['occurrences']);
        $this->assertStringContainsString('Location does not exist', $warning['message'], 'opened with the refusal');
    }

    public function testALocationLessResendWhoseAnswerIsLostIsAdoptedWithoutASecondOrder(): void
    {
        [$id] = $this->saleAtAGoneLocation('SD804L2');

        // run 1: the fake store refuses the gone location; the location-less create is APPLIED, its answer lost, and the searches fail
        $r1 = $this->steps(['job_with_errors', 'hml', $id, [0 => null, 1 => ['lose_after_apply' => true, 'search_fails' => 20]]]);

        $this->assertSame('yield', $r1['results'][0]['outcome']);
        $this->assertSame('create_started', $this->link($id)['state']);
        $this->assertCount(2, $r1['order_creates']);
        $this->assertArrayNotHasKey('fulfillment', $r1['order_creates'][1]['order']);
        $this->assertCount(1, $r1['orders']['hml'], 'the location-less create was applied in Shopify');
        $this->assertArrayNotHasKey('fulfillment', $r1['frozen_at_send'][1]['vars']['order'], 'the location-less input is kept before the resend leaves');
        $this->assertNotNull($r1['frozen_at_send'][1]['sent_at']);
        $this->assertStringContainsString('Location does not exist', $r1['frozen_at_send'][1]['location_warning']);
        $this->assertSame([], $this->openErrors(), 'the warning alarms, so it waits until an order exists');

        // run 2: finds the order by tag/sourceIdentifier and adopts it without a third orderCreate
        $r2 = $this->steps(['job', 'hml', $id]);

        $this->assertSame(['outcome' => 'done'], $r2['results'][0]);
        $this->assertSame('created', $this->link($id)['state']);
        $this->assertSame($r1['orders']['hml'][0]['gid'], $this->link($id)['order_gid']);
        $this->assertCount(0, $r2['order_creates'], 'no third orderCreate');
        $this->assertCount(1, $r2['orders']['hml']);
        $this->assertSame([['kind' => 'store.location', 'ref' => "ordre:$id", 'severity' => 'warning']], $this->openErrors());
        $this->assertSame(1, (int)$this->sql("SELECT occurrences FROM shopify_errors WHERE kind = 'store.location' AND resolved_at IS NULL")[0]['occurrences']);
    }

    public function testAPhoneAndALocationRefusedTogetherAreDroppedInOneResend(): void
    {
        [$id, $defaultLoc] = $this->saleAtAGoneLocation('SD804L3');

        $r = $this->steps(['job_with_errors', 'hml', $id, [0 => ['user_errors' => [self::PHONE_ERROR, self::LOCATION_ERROR]]]]);

        $this->assertSame(['outcome' => 'done'], $r['results'][0]);
        $this->assertSame('created', $this->link($id)['state']);
        $this->assertCount(2, $r['order_creates']);
        $this->assertArrayNotHasKey('phone', $r['order_creates'][1]['order']);
        $this->assertArrayNotHasKey('fulfillment', $r['order_creates'][1]['order']);
        $this->assertEquals($r['order_creates'][1], $r['frozen_at_send'][1]['vars'], 'the resend leaves only after its input is committed');
        $this->assertNull($r['orders']['hml'][0]['phone']);
        $this->assertSame([$defaultLoc], $r['orders']['hml'][0]['fulfillment_locations']);
        $this->assertSame([
            ['kind' => 'store.location', 'ref' => "ordre:$id", 'severity' => 'warning'],
            ['kind' => 'store.phone', 'ref' => "ordre:$id", 'severity' => 'info'],
        ], $this->openErrors());
    }

    public function testAPhoneRefusalFollowedByALocationRefusalDropsEachOnceAndTheSaleGoes(): void
    {
        [$id, $defaultLoc] = $this->saleAtAGoneLocation('SD804L4');

        // send 1: the phone is refused; send 2 (phone-less) reaches the fake store, which refuses the gone location
        $r = $this->steps(['job_with_errors', 'hml', $id, [0 => ['user_errors' => [self::PHONE_ERROR]]]]);

        $this->assertSame(['outcome' => 'done'], $r['results'][0]);
        $this->assertSame('created', $this->link($id)['state']);
        $this->assertCount(3, $r['order_creates']);
        $this->assertSame('+4511223344', $r['order_creates'][0]['order']['phone']);
        $this->assertArrayNotHasKey('phone', $r['order_creates'][1]['order']);
        $this->assertSame(['locationId' => self::GONE_LOCATION], $r['order_creates'][1]['order']['fulfillment'] ?? null);
        $this->assertArrayNotHasKey('phone', $r['order_creates'][2]['order']);
        $this->assertArrayNotHasKey('fulfillment', $r['order_creates'][2]['order']);
        $this->assertCount(1, $r['orders']['hml']);
        $this->assertSame([$defaultLoc], $r['orders']['hml'][0]['fulfillment_locations']);
        $this->assertEquals($r['order_creates'][1], $r['frozen_at_send'][1]['vars'], 'each resend leaves only after its input is kept');
        $this->assertEquals($r['order_creates'][2], $r['frozen_at_send'][2]['vars']);
        $this->assertArrayNotHasKey('location_warning', $r['frozen_at_send'][1]);
        $this->assertArrayHasKey('location_warning', $r['frozen_at_send'][2]);
        $this->assertSame([
            ['kind' => 'store.location', 'ref' => "ordre:$id", 'severity' => 'warning'],
            ['kind' => 'store.phone', 'ref' => "ordre:$id", 'severity' => 'info'],
        ], $this->openErrors());
    }

    public function testALocationRefusalFollowedByAPhoneRefusalDropsEachOnceAndTheSaleGoes(): void
    {
        [$id, $defaultLoc] = $this->saleAtAGoneLocation('SD804L7');

        // send 1: the fake store refuses the gone location; send 2 (location-less) has its phone refused; send 3 goes through
        $r = $this->steps(['job_with_errors', 'hml', $id, [1 => ['user_errors' => [self::PHONE_ERROR]]]]);

        $this->assertSame(['outcome' => 'done'], $r['results'][0]);
        $this->assertSame('created', $this->link($id)['state']);
        $this->assertCount(3, $r['order_creates']);
        $this->assertSame(['locationId' => self::GONE_LOCATION], $r['order_creates'][0]['order']['fulfillment'] ?? null);
        $this->assertSame('+4511223344', $r['order_creates'][0]['order']['phone']);
        $this->assertArrayNotHasKey('fulfillment', $r['order_creates'][1]['order']);
        $this->assertSame('+4511223344', $r['order_creates'][1]['order']['phone']);
        $this->assertArrayNotHasKey('fulfillment', $r['order_creates'][2]['order']);
        $this->assertArrayNotHasKey('phone', $r['order_creates'][2]['order']);
        $this->assertEquals($r['order_creates'][1], $r['frozen_at_send'][1]['vars']);
        $this->assertEquals($r['order_creates'][2], $r['frozen_at_send'][2]['vars']);
        $this->assertCount(1, $r['orders']['hml']);
        $this->assertNull($r['orders']['hml'][0]['phone']);
        $this->assertSame([$defaultLoc], $r['orders']['hml'][0]['fulfillment_locations']);
        $this->assertStringContainsString('Location does not exist', $this->storeFlags($id)['location_warning'], 'the location refusal survives the phone resend');
        $this->assertSame([
            ['kind' => 'store.location', 'ref' => "ordre:$id", 'severity' => 'warning'],
            ['kind' => 'store.phone', 'ref' => "ordre:$id", 'severity' => 'info'],
        ], $this->openErrors());
    }

    public function testALocationThenPhoneThenOtherRefusalRefusesTheSaleAndResolvesBothNotes(): void
    {
        [$id] = $this->saleAtAGoneLocation('SD804L5');

        $r = $this->steps(['job_with_errors', 'hml', $id, [
            0 => ['user_errors' => [self::LOCATION_ERROR]],
            1 => ['user_errors' => [self::PHONE_ERROR]],
            2 => ['user_errors' => [['field' => ['order', 'lineItems', '0', 'variantId'], 'message' => 'Variant does not exist']]],
        ]]);

        $this->assertSame(['outcome' => 'done'], $r['results'][0]);
        $this->assertSame('refused', $this->link($id)['state']);
        $this->assertCount(3, $r['order_creates']);
        $this->assertArrayNotHasKey('fulfillment', $r['order_creates'][2]['order']);
        $this->assertArrayNotHasKey('phone', $r['order_creates'][2]['order']);
        $this->assertCount(0, $r['orders']['hml'] ?? []);
        $this->assertSame([['kind' => 'store.export', 'ref' => "ordre:$id", 'severity' => 'error']], $this->openErrors(),
            'no order went without its phone or at the default location');
        $this->assertSame([], $this->sql("SELECT kind FROM shopify_errors WHERE kind = 'store.location'"), 'no location warning, so no alarm, for a sale that never went');
    }

    public function testTheSameLocationRefusedAgainAfterItWasDroppedRefusesWithoutALoop(): void
    {
        [$id] = $this->saleAtAGoneLocation('SD804L6');

        $r = $this->steps(['job_with_errors', 'hml', $id, [
            0 => ['user_errors' => [self::LOCATION_ERROR]],
            1 => ['user_errors' => [self::LOCATION_ERROR]],
        ]]);

        $this->assertSame(['outcome' => 'done'], $r['results'][0]);
        $this->assertSame('refused', $this->link($id)['state']);
        $this->assertCount(2, $r['order_creates'], 'a part already dropped is not dropped again');
        $this->assertSame([['kind' => 'store.export', 'ref' => "ordre:$id", 'severity' => 'error']], $this->openErrors());
    }
}
