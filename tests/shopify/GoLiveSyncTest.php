<?php
// tests/shopify/GoLiveSyncTest.php
//
// The go-live tooling (SD-769, K06/K19/K60): the resumable go-live run, the readiness check and the
// virtual lager's status, on a throwaway tenant registered in master, with Shopify played by
// FakeShopifyStore in the child (support/run_golive.php). Skips when ShopifyEnv is not configured.
//
// History:
// 20261206 CL/LH SD-769: created.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/ShopifyEnv.php';

final class GoLiveSyncTest extends TestCase
{
    private static ?string $skip = null;
    private static string $db = '';

    public static function setUpBeforeClass(): void
    {
        self::$skip = ShopifyEnv::unavailableReason();
        if (self::$skip !== null) {
            return;
        }
        try {
            self::$db = ShopifyEnv::testDb('_gl');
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
        $conn = ShopifyEnv::connect(self::$db);
        foreach (['shopify_jobs', 'shopify_errors', 'shopify_price_state', 'shopify_product_links', 'shopify_location_map', 'shopify_shipping_map',
            'shopify_payment_map', 'shopify_brands', 'shopify_lager', 'shopify_shops'] as $table) {
            ShopifyEnv::rows($conn, "DELETE FROM $table");
        }
        ShopifyEnv::rows($conn, "DELETE FROM settings WHERE var_grp IN ('shopify_state', 'shopify_legacy:5', 'shopify_legacy:6') OR var_grp LIKE 'shopify:%'
            OR (var_grp = 'shopify' AND var_name IN ('support_email', 'overview_email', 'webhook_base_url', 'virtual_lager'))");
        pg_close($conn);
    }

    private function runMode(string $mode): array
    {
        $run = ShopifyEnv::waitChild(ShopifyEnv::startChild('run_golive.php', [$mode, self::$db]));
        $this->assertSame(0, $run['exit'], $run['stderr'] . $run['stdout']);
        $this->assertNotNull($run['result'], $run['stdout']);
        return $run['result'];
    }

    public function testAResumedRunGoesOnWhereItStoppedAndADryRunChangesNothing(): void
    {
        $r = $this->runMode('resume');
        $runs = $r['runs'];
        $at = fn(string $label): array => [$runs[$label]['status'], $runs[$label]['step']];
        foreach ($runs as $label => $run) {
            $this->assertTrue($run['dry']['unchanged'], "the dry run before '$label' wrote nothing");
        }

        $this->assertSame(['confirm', 'readiness'], $at('manual'), 'the MANUAL checks wait for --confirm=readiness');
        $this->assertStringContainsString('dtails_hold', $runs['manual']['message']);

        $this->assertSame(['stop', 'links'], $at('no_link'), 'a webshop item without a link stops the run');
        $this->assertSame(['readiness', 'links'], $runs['no_link']['steps'], 'no later step ran');
        $this->assertSame(['capture' => 'f', 'jobs' => 0], $r['snap']['no_link']);
        $this->assertMatchesRegularExpression('/1 webshop items have no complete link in hml .*: \d+\./', $runs['no_link']['message']);

        $this->assertSame(['wait', 'activate'], $at('activate_queued'));
        $this->assertSame(['would', 'activate'], [$runs['activate_queued']['dry']['status'], $runs['activate_queued']['dry']['step']], 'the dry run says what it would queue');
        $this->assertSame('queued', $r['snap']['activate_job']['state']);
        $this->assertSame(['wait', 'activate'], $at('activate_waits'), 'a resumed run waits for the queued activation');
        $this->assertSame(1, $r['snap']['activate_jobs'], 'and queues no second one');

        $this->assertSame(['confirm', 'storefront_closed'], $at('storefront'), 'the activation done, it waits for DTAILS');
        $this->assertSame(['confirm', 'display_cleanup'], $at('display'));
        $this->assertSame(['would', 'capture'], [$runs['display']['dry']['status'], $runs['display']['dry']['step']]);
        $this->assertSame(['capture' => 't'], $r['snap']['display'], 'capture is armed before the display cleanup and the baseline');

        $this->assertSame(['wait', 'baseline'], $at('baseline_queued'));
        $this->assertSame('queued', $r['snap']['baseline_job']['state']);
        $this->assertSame(['wait', 'baseline'], $at('baseline_unstamped'), 'a baseline that did not stamp keeps the run at the baseline');
        $this->assertStringContainsString('did not stamp: The stock baseline is not complete', $runs['baseline_unstamped']['message']);
        $this->assertSame(['publish' => 'f', 'prices' => 'f', 'baseline_jobs' => 2], $r['snap']['baseline_unstamped'], 'publishing stays blocked; the baseline is queued again');

        $this->assertSame(['wait', 'prices'], $at('prices_queued'));
        $this->assertSame('t', $r['snap']['prices_queued']['prices']);
        $this->assertSame('f', $r['snap']['prices_queued']['publish'], 'stock is published only after the full price push');
        $this->assertSame(0, $r['snap']['prices_queued']['price_state'], 'the price acknowledgements are forgotten, so every price is sent');
        $this->assertSame('queued', $r['snap']['prices_queued']['job']['state']);

        $this->assertSame(['confirm', 'manifest'], $at('manifest'));
        $this->assertSame('t', $r['snap']['manifest']['publish']);
        $this->assertSame([], $r['snap']['manifest']['legacy'], 'the legacy slot stays open until the manifest is in');

        $this->assertSame(['wait', 'drain'], $at('drain_open'));
        $legacy = $r['snap']['drain_open']['legacy'];
        $this->assertSame(['off', 'off', '501,502'], [$legacy['intake_enabled'], $legacy['outbound_enabled'], $legacy['drain_manifest']]);
        $this->assertSame(strtotime('2026-12-06T10:00:00Z') + 1800, (int)$legacy['drain_until']);
        $this->assertFalse($r['snap']['drain_open']['intake']);
        $this->assertFalse($r['snap']['drain_open']['outbound']);
        $this->assertSame(['drain', 'closed'], [$r['snap']['drain_open']['admit_501'], $r['snap']['drain_open']['admit_503']], 'only manifest orders are still admitted');

        $this->assertSame(['wait', 'drain'], $at('drain_one_left'));
        $this->assertStringContainsString('1 of 2 manifest orders are not posted yet (502)', $runs['drain_one_left']['message'], "an unposted order and another afd's order don't count");
        $this->assertSame(['stop', 'drain'], $at('drain_passed'));
        $this->assertStringContainsString('--confirm=drain', $runs['drain_passed']['message']);

        $this->assertSame(['confirm', 'storefront_reopened'], $at('flows'));
        $flows = $r['snap']['flows'];
        $this->assertSame(['t', 't', 't'], [$flows['orders_enabled'], $flows['customers_enabled'], $flows['store_orders_enabled']]);
        $this->assertNotNull($flows['go_live_at']);
        $this->assertSame(11, $flows['subscriptions'], 'every webhook topic is registered');

        $this->assertSame(['done', null], $at('live'));
        $this->assertSame(['done', true], [$r['again']['status'], $r['again']['unchanged']], 'a run after go-live changes nothing');
        $steps = $r['evidence']['steps'];
        $this->assertSame('done', $r['evidence']['status']);
        $this->assertSame('2026-12-06 11:00:00', $steps['baseline']['stock_baseline_at'], 'K06: the checklist has the baseline');
        $this->assertSame(strtotime('2026-12-06T10:00:00Z'), strtotime($steps['legacy_close']['closed_at']), 'and the time the old integration closed');
        $this->assertSame(['502'], $steps['drain']['reconciled']);
        $this->assertSame(array_keys($steps), array_keys($r['state']['steps']));
    }

    public function testReadinessReportsManualForWhatSaldiCantCheckAndTheLagerGate(): void
    {
        $r = $this->runMode('readiness');
        $first = array_column($r['first']['checks'], 'status', 'id');
        $this->assertSame('FAIL', $r['first']['status']);
        $this->assertSame(['mapping' => 'MANUAL', 'credentials' => 'FAIL', 'worker' => 'FAIL', 'support_email' => 'MANUAL', 'overview_email' => 'MANUAL',
            'locations' => 'FAIL', 'shipping' => 'FAIL', 'payments' => 'FAIL', 'brands' => 'FAIL', 'dtails_hold' => 'MANUAL', 'protected_customer_data' => 'MANUAL',
            'lager_gate' => 'PASS'], $first);
        $this->assertSame('FAIL', $r['stale'], 'a heartbeat of 5 minutes is too old');

        $manual = array_column($r['manual_only']['checks'], 'status', 'id');
        $this->assertSame('MANUAL', $r['manual_only']['status'], 'MANUAL never counts as passed');
        $this->assertNotContains('FAIL', $manual);
        $this->assertSame(['support_email', 'overview_email', 'dtails_hold', 'protected_customer_data', 'lager_gate'], array_keys(array_filter($manual, fn($s) => $s === 'MANUAL')),
            'the lager gate is MANUAL while the shop still on the old integration has no legacy draws to read');
        $hold = array_values(array_filter($r['manual_only']['checks'], fn($c) => $c['id'] === 'dtails_hold'))[0]['detail'];
        $this->assertStringContainsString('Ask DTAILS', $hold);

        $gate = array_values(array_filter($r['gate']['checks'], fn($c) => $c['id'] === 'lager_gate'))[0];
        $this->assertSame('FAIL', $gate['status']);
        $this->assertStringContainsString('use lager 10', $gate['detail']);
        $this->assertStringContainsString('all three shops must cut over on the same day', $gate['detail']);
        $this->assertSame(['confirm', 'readiness'], [$r['golive']['status'], $r['golive']['step']]);
        $this->assertStringContainsString('--confirm=same_day', $r['golive']['message']);
        $this->assertSame(['done', ['support_email', 'overview_email', 'dtails_hold', 'protected_customer_data']], [$r['same_day']['readiness'], $r['same_day']['answered']]);
    }

    public function testTheVirtualLagerPassesOnlyWhenEveryRowIsZero(): void
    {
        $r = $this->runMode('virtual');
        $s = $r['steps'];
        $this->assertSame([false, null, ['settings shopify/virtual_lager is not set']], [$s['unset']['passed'], $s['unset']['lager'], $s['unset']['problems']]);
        $this->assertSame([true, 9, [], []], [$s['zero']['passed'], $s['zero']['lager'], $s['zero']['problems'], $s['zero']['rows']], 'rows that sum to zero pass');
        $this->assertFalse($s['stock']['passed']);
        $this->assertSame([['vare_id' => $r['vare'], 'variant_id' => 0, 'varenr' => 'SD769-V', 'beholdning' => '3.000']], $s['stock']['rows']);
        $this->assertSame(['1 stock rows at lager 9 are not zero'], $s['stock']['problems']);
        $this->assertFalse($s['mapped']['passed']);
        $this->assertSame(['lager 9 has the role saelgbar, not ingen', 'lager 9 has a location in shop hml'], $s['mapped']['problems']);
    }
}
