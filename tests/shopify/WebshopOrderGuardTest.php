<?php
// tests/shopify/WebshopOrderGuardTest.php
//
// SD-892: orderIsWebshopOrder() (debitor/orderIncludes/webshopOrder.php) decides whether the order
// page may fill empty delivery fields with the debtor's primary delivery address (SST-1050). An HML
// web order has no ordrer.shop_id; the Shopify intake links it in shopify_order_links (direction
// web), so that link must count as a webshop order too, and so must a credit note made from it
// (kred_ord_id). A store order the staff made in Saldi (direction store) and an ordinary order
// still get the address. On a tenant without the Shopify tables (before the update creates them)
// the function answers as before and does not fail. Runs the shipped function in a child
// (support/run_webshop_order.php) on fresh UUID-owned tenants. Skips without TestDatabase.
//
// History:
// 20261202 CL/SZ SD-892: created.
// 20261202 CL/SZ SD-892 review: the credit note of a Shopify web order.
// 20261205 CL/SZ SD-901: orderIsShopifyWebOrder(), the web-link check the order page and includes/formfunk.php share.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../characterization/support/database/TestDatabase.php';

final class WebshopOrderGuardTest extends TestCase
{
    private static ?string $skip = null;
    private static ?TestDatabase $fixture = null;

    public static function setUpBeforeClass(): void
    {
        self::$skip = TestDatabase::unavailableReason();
        if (self::$skip !== null) {
            return;
        }
        try {
            self::$fixture = TestDatabase::create(self::class);
            self::runner(self::$fixture, 'ensure_schema');
        } catch (Throwable $e) {
            self::tearDownAfterClass();
            throw $e;
        }
    }

    public static function tearDownAfterClass(): void
    {
        self::$fixture?->release();
        self::$fixture = null;
    }

    protected function setUp(): void
    {
        if (self::$skip !== null) {
            $this->markTestSkipped(self::$skip);
        }
    }

    /** @return mixed the runner's decoded JSON answer */
    private static function runner(TestDatabase $fixture, string $arg, string $mode = '')
    {
        $output = tmpfile();
        $errors = tmpfile();
        $process = proc_open(
            array_merge([PHP_BINARY, __DIR__ . '/support/run_webshop_order.php', $fixture->name(), $fixture->uuid(), $arg], $mode === '' ? [] : [$mode]),
            [0 => ['file', '/dev/null', 'r'], 1 => $output, 2 => $errors],
            $pipes
        );
        self::assertIsResource($process);
        $exit = proc_close($process);
        rewind($output);
        rewind($errors);
        $stdout = stream_get_contents($output);
        $stderr = stream_get_contents($errors);
        fclose($output);
        fclose($errors);
        self::assertSame(0, $exit, "runner failed: $stderr\n$stdout");
        return json_decode($stdout, true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return list<bool> */
    private static function answers(TestDatabase $fixture, array $orderIds): array
    {
        return self::runner($fixture, json_encode(array_values($orderIds)));
    }

    /** @return list<bool> orderIsShopifyWebOrder() for each id */
    private static function webAnswers(TestDatabase $fixture, array $orderIds): array
    {
        return self::runner($fixture, json_encode(array_values($orderIds)), 'web');
    }

    /** An open order (DO) with empty delivery fields, as the Shopify intake or a user leaves it. */
    private static function order(PgSql\Connection $conn, ?int $shopId = null, string $ref = 'sd892'): int
    {
        $r = pg_fetch_assoc(TestDatabase::query($conn,
            "INSERT INTO ordrer (art, status, ref, hvem, konto_id, ordredate, shop_id, lev_navn, lev_addr1, lev_postnr)"
            . " VALUES ('DO', 0, $1, '', 0, CURRENT_DATE, $2, '', '', '') RETURNING id", [$ref, $shopId]));
        return (int)$r['id'];
    }

    private static function link(PgSql\Connection $conn, int $orderId, string $direction): void
    {
        TestDatabase::query($conn,
            "INSERT INTO shopify_order_links (shop_id, order_gid, order_name, ordre_id, direction, state) VALUES (1, $1, $2, $3, $4, 'imported')",
            ['gid://shopify/Order/' . (892000 + $orderId), '#SD' . $orderId, $orderId, $direction]);
    }

    public function testAShopifyWebOrderWithoutShopIdIsAWebshopOrder(): void
    {
        $conn = TestDatabase::connect(self::$fixture->name());
        $web = self::order($conn, null, 'shopify');
        self::link($conn, $web, 'web');
        pg_close($conn);

        self::assertSame([true], self::answers(self::$fixture, [$web]), 'a web order linked in shopify_order_links keeps its empty delivery fields');
    }

    public function testACreditNoteOfAShopifyWebOrderIsAWebshopOrder(): void
    {
        $conn = TestDatabase::connect(self::$fixture->name());
        $web = self::order($conn, null, 'shopify');
        self::link($conn, $web, 'web');
        $store = self::order($conn);
        self::link($conn, $store, 'store');
        $plain = self::order($conn);
        $credits = [];
        foreach ([$web, $store, $plain] as $original) {
            $credit = self::order($conn);
            TestDatabase::query($conn, "UPDATE ordrer SET art = 'DK', kred_ord_id = $1 WHERE id = $2", [$original, $credit]);
            $credits[] = $credit;
        }
        pg_close($conn);

        // Kred links the credit note back only through kred_ord_id, as includes/formfunk.php counts it
        self::assertSame([true, false, false], self::answers(self::$fixture, $credits));
    }

    public function testStoreOrdersAndOrdinaryOrdersStillGetTheAddress(): void
    {
        $conn = TestDatabase::connect(self::$fixture->name());
        $store = self::order($conn);
        self::link($conn, $store, 'store');
        $plain = self::order($conn);
        $zero = self::order($conn, 0);
        pg_close($conn);

        self::assertSame([false, false, false, false], self::answers(self::$fixture, [$store, $plain, $zero, 0]));
    }

    public function testAnOrderWithAShopIdIsAWebshopOrderAsBefore(): void
    {
        $conn = TestDatabase::connect(self::$fixture->name());
        $shop = self::order($conn, 892001);
        pg_close($conn);

        self::assertSame([true], self::answers(self::$fixture, [$shop]));
    }

    public function testATenantWithoutTheShopifyTablesAnswersAsBefore(): void
    {
        $plainTenant = TestDatabase::create(self::class . '_noshopify');
        try {
            $conn = TestDatabase::connect($plainTenant->name());
            // A fresh install already has the Shopify tables; a tenant whose update has not created them yet does not.
            TestDatabase::query($conn, 'DROP TABLE IF EXISTS shopify_order_links');
            $missing = pg_fetch_assoc(TestDatabase::query($conn, "SELECT to_regclass('shopify_order_links') IS NULL AS missing"));
            self::assertSame('t', $missing['missing'], 'the tenant must not have the Shopify tables');
            $plain = self::order($conn);
            $shop = self::order($conn, 892002);
            pg_close($conn);

            self::assertSame([false, true], self::answers($plainTenant, [$plain, $shop]));
        } finally {
            $plainTenant->release();
        }
    }

    public function testTheSharedWebLinkCheckCountsOnlyShopifyWebOrdersAndTheirCreditNotes(): void
    {
        $conn = TestDatabase::connect(self::$fixture->name());
        $web = self::order($conn, null, 'shopify');
        self::link($conn, $web, 'web');
        $store = self::order($conn);
        self::link($conn, $store, 'store');
        $plain = self::order($conn);
        $shop = self::order($conn, 892003);
        $credit = self::order($conn);
        TestDatabase::query($conn, "UPDATE ordrer SET art = 'DK', kred_ord_id = $1 WHERE id = $2", [$web, $credit]);
        pg_close($conn);

        // Printing keeps split rows by this answer, so an order with only a shop_id is not a Shopify web order here
        self::assertSame([true, true, false, false, false, false], self::webAnswers(self::$fixture, [$web, $credit, $store, $plain, $shop, 0]));
    }

    public function testTheSharedWebLinkCheckAnswersNoWithoutTheShopifyTables(): void
    {
        $plainTenant = TestDatabase::create(self::class . '_noshopify_web');
        try {
            $conn = TestDatabase::connect($plainTenant->name());
            TestDatabase::query($conn, 'DROP TABLE IF EXISTS shopify_order_links');
            $missing = pg_fetch_assoc(TestDatabase::query($conn, "SELECT to_regclass('shopify_order_links') IS NULL AS missing"));
            self::assertSame('t', $missing['missing'], 'the tenant must not have the Shopify tables');
            $plain = self::order($conn);
            pg_close($conn);

            self::assertSame([false], self::webAnswers($plainTenant, [$plain]));
        } finally {
            $plainTenant->release();
        }
    }
}
