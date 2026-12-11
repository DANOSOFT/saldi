<?php
// tests/shopify/GoLiveSyncTest.php
//
// The go-live tooling (SD-769, K06/K19/K60): the resumable go-live run, the readiness check and the
// virtual lager's status, on a throwaway tenant registered in master, with Shopify played by
// FakeShopifyStore in the child (support/run_golive.php). Skips when ShopifyEnv is not configured.
//
// History:
// 20261206 CL/LH SD-769: created.
// 20261206 CL/LH SD-769 review: the command itself, a refused activation, the baseline queued again by hand, the early drain end.
// 20261206 CL/LH SD-769 review (Sol): storefront before activation, a stale stamp, closing again, a held slot lock, no_legacy, K60 per row.
// 20261206 CL/LH SD-769 review (Sol 2): a hand reconciliation inside the window, the legacy credit form, closed_at kept.
// 20261208 CL/LH SD-769 review (r3): the cleanup gate and a baseline queued before it, and the slot pin in the flows transaction.
//                The stock push before the reopen, the drain's read under the lock, and a manifest without its slot.
//                The webhook checks and descriptive lines in readiness, and set-app refusing a literal \n in the secret.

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

        $this->assertSame(['confirm', 'storefront_closed'], $at('storefront'), 'the storefront closes before anything is written to Shopify');
        $this->assertSame(['wait', 'activate'], $at('activate_queued'));
        $this->assertSame(['would', 'activate'], [$runs['activate_queued']['dry']['status'], $runs['activate_queued']['dry']['step']], 'the dry run says what it would queue');
        $this->assertSame('queued', $r['snap']['activate_job']['state']);
        $this->assertSame(['wait', 'activate'], $at('activate_waits'), 'a resumed run waits for the queued activation');
        $this->assertSame(1, $r['snap']['activate_jobs'], 'and queues no second one');
        $this->assertSame(['stop', 'activate'], $at('activate_refused'), 'an activation with refused items stops the run');
        $this->assertStringContainsString('1 refused items are open', $runs['activate_refused']['message']);
        $this->assertSame(1, $r['snap']['activate_refused'], 'and is not queued again behind the operator\'s back');
        $this->assertSame(['stop', 'activate'], $at('activate_dry_last'), "a dry run's info row is not a clean activation");
        $this->assertStringContainsString('a dry run ran after the last activation', $runs['activate_dry_last']['message']);

        $this->assertSame(['confirm', 'display_cleanup'], $at('display'));
        $this->assertSame(['would', 'capture'], [$runs['display']['dry']['status'], $runs['display']['dry']['step']]);
        $this->assertSame(['capture' => 't'], $r['snap']['display'], 'capture is armed before the display cleanup and the baseline');
        $this->assertSame(['wait', 'display_cleanup'], $at('cleanup_baseline_queued'), 'a baseline queued before the cleanup holds the cleanup gate');
        $this->assertSame(['stop', 'display_cleanup'], $at('cleanup_baseline_stamped'), 'and its stamp, from before the cleanup, stops it');
        $this->assertStringContainsString('Clear stock_baseline_at', $runs['cleanup_baseline_stamped']['message']);

        $this->assertSame(['wait', 'baseline'], $at('baseline_queued'));
        $this->assertSame('queued', $r['snap']['baseline_job']['state']);
        $this->assertSame(['stop', 'baseline'], $at('baseline_unstamped'), 'a baseline that did not stamp stops the run at the baseline');
        $this->assertStringContainsString('did not stamp: The stock baseline is not complete', $runs['baseline_unstamped']['message']);
        $this->assertSame(['publish' => 'f', 'prices' => 'f', 'baseline_jobs' => 2], $r['snap']['baseline_unstamped'], 'publishing stays blocked; nothing is queued again by itself');
        $this->assertSame(['wait', 'baseline'], $at('baseline_requeued'), 'the baseline the operator queued again is waited for');
        $this->assertSame(['stop', 'baseline'], $at('baseline_stale'), 'a stamp from before the display cleanup is refused');
        $this->assertStringContainsString('was not queued after the display cleanup', $runs['baseline_stale']['message']);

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
        $this->assertSame(['wait', 'drain'], $at('reclose'));
        $this->assertSame($legacy['drain_until'], $r['snap']['reclose']['drain_until'], 'closing again after a crash keeps the first window');
        $this->assertSame(strtotime('2026-12-06T10:00:00Z'), strtotime($r['snap']['reclose']['closed_at']), 'and the time it first closed, stored with the switches');

        $this->assertSame(['wait', 'drain'], $at('drain_one_left'));
        $this->assertStringContainsString('1 of 2 manifest orders are not posted yet (502)', $runs['drain_one_left']['message'], "an unposted order and another afd's order don't count");
        $this->assertSame(['wait', 'drain'], $at('drain_confirm_early'), 'a hand reconciliation is not taken while orders may still come in');
        $this->assertSame(['stop', 'drain'], $at('drain_passed'));
        $this->assertStringContainsString('--confirm=drain', $runs['drain_passed']['message']);

        $this->assertSame(['stop', 'flows'], $at('flows_slot_moved'), 'a slot moved while the webhooks were registered stops the flows transaction');
        $this->assertStringContainsString('legacy slot changed from 5 to 6', $runs['flows_slot_moved']['message']);
        $this->assertSame(['orders_enabled' => 'f', 'go_live_at' => null], $r['snap']['flows_slot_moved']);
        $this->assertSame(['stop', 'flows'], $at('flows_locked'), 'Shopify orders start only under the slot\'s exclusive lock');
        $this->assertStringContainsString('lock of legacy slot 5', $runs['flows_locked']['message']);
        $this->assertSame('f', $r['snap']['flows_locked']);
        $this->assertSame(['wait', 'storefront_reopened'], $at('flows'), 'the storefront reopens only once the last stock changes are in Shopify');
        $this->assertStringContainsString('not in Shopify yet', $runs['flows']['message']);
        $this->assertSame(['wait', 'storefront_reopened'], $at('reopen_unpushed'), 'a change drained into the shop\'s set and not sent still waits');
        $this->assertSame(['stop', 'storefront_reopened'], $at('reopen_refused'), 'a stock push Shopify refused stops the reopen');
        $this->assertSame(['stop', 'storefront_reopened'], $at('reopen_resolved'), 'resolving the error is not enough: a stock check must run after it');
        $this->assertStringContainsString('reconcile --db=<tenant> --shop=hml', $runs['reopen_resolved']['message']);
        $this->assertSame(['wait', 'storefront_reopened'], $at('reopen_checking'));
        $flows = $r['snap']['flows'];
        $this->assertSame(['t', 't', 't'], [$flows['orders_enabled'], $flows['customers_enabled'], $flows['store_orders_enabled']]);
        $this->assertNotNull($flows['go_live_at']);
        $this->assertSame(11, $flows['subscriptions'], 'every webhook topic is registered');

        $this->assertSame(['done', null], $at('live'));
        $this->assertSame(['done', true], [$r['again']['status'], $r['again']['unchanged']], 'a run after go-live changes nothing');
        $steps = $r['evidence']['steps'];
        $this->assertSame('done', $r['evidence']['status']);
        $this->assertSame('2026-12-06 12:00:00', $steps['baseline']['stock_baseline_at'], 'K06: the checklist has the baseline');
        $this->assertSame(strtotime('2026-12-06T10:00:00Z') + 1800, strtotime($steps['legacy_close']['drain_until']), 'and the window of the old integration closing');
        $this->assertSame(['502'], $steps['drain']['reconciled']);
        $this->assertSame(array_keys($steps), array_keys($r['state']['steps']));
    }

    public function testReadinessReportsManualForWhatSaldiCantCheckAndTheLagerGate(): void
    {
        $r = $this->runMode('readiness');
        $first = array_column($r['first']['checks'], 'status', 'id');
        $this->assertSame('FAIL', $r['first']['status']);
        $this->assertSame(['mapping' => 'MANUAL', 'credentials' => 'FAIL', 'worker' => 'FAIL', 'support_email' => 'MANUAL', 'overview_email' => 'MANUAL',
            'locations' => 'FAIL', 'shipping' => 'FAIL', 'payments' => 'FAIL', 'brands' => 'FAIL', 'webhooks' => 'FAIL', 'tracking' => 'MANUAL', 'dtails_hold' => 'MANUAL', 'protected_customer_data' => 'MANUAL',
            'lager_gate' => 'MANUAL'], $first);
        $this->assertStringContainsString('no webhook base URL', array_values(array_filter($r['first']['checks'], fn($c) => $c['id'] === 'webhooks'))[0]['detail'], 'before legacy intake is closed, not at flows');
        $this->assertSame('FAIL', $r['other']['status']);
        $this->assertStringContainsString('serves saldi_other', $r['other']['detail']);
        $gate0 = array_values(array_filter($r['first']['checks'], fn($c) => $c['id'] === 'lager_gate'))[0]['detail'];
        $this->assertStringContainsString('legacy slot 5 is open but no Shopify shop with an afd has it', $gate0, 'an open slot no shop owns is never assumed closed');
        $this->assertSame('FAIL', $r['stale'], 'a heartbeat of 5 minutes is too old');

        $manual = array_column($r['manual_only']['checks'], 'status', 'id');
        $this->assertSame('MANUAL', $r['manual_only']['status'], 'MANUAL never counts as passed');
        $this->assertNotContains('FAIL', $manual);
        $this->assertSame(['support_email', 'overview_email', 'shipping', 'payments', 'brands', 'webhooks', 'tracking', 'dtails_hold', 'protected_customer_data', 'lager_gate'],
            array_keys(array_filter($manual, fn($s) => $s === 'MANUAL')),
            'map completeness and tracking in a non-primary shop are questions; the lager gate is MANUAL while the shop still on the old integration has no legacy draws to read');
        $hold = array_values(array_filter($r['manual_only']['checks'], fn($c) => $c['id'] === 'dtails_hold'))[0]['detail'];
        $this->assertStringContainsString('Ask DTAILS', $hold);
        $hooks = array_values(array_filter($r['manual_only']['checks'], fn($c) => $c['id'] === 'webhooks'))[0]['detail'];
        $this->assertStringContainsString('Does the web server read the same', $hooks, 'the web server\'s environment is a question, never a pass');

        $this->assertSame('MANUAL', $r['descriptive']['status'], 'a descriptive legacy line (vare_id 0, antal 0) is no stock draw');
        $this->assertStringContainsString('no legacy order lines for afd 5', $r['descriptive']['detail']);
        $gate = array_values(array_filter($r['gate']['checks'], fn($c) => $c['id'] === 'lager_gate'))[0];
        $this->assertSame('FAIL', $gate['status']);
        $this->assertStringContainsString('use lager 10', $gate['detail']);
        $this->assertStringNotContainsString('use lager 0', $gate['detail']);
        $this->assertStringContainsString('all three shops must cut over on the same day', $gate['detail']);
        $this->assertSame(['confirm', 'readiness'], [$r['golive']['status'], $r['golive']['step']]);
        $this->assertStringContainsString('--confirm=same_day', $r['golive']['message']);
        $this->assertSame(['done', ['support_email', 'overview_email', 'shipping', 'payments', 'brands', 'webhooks', 'tracking', 'dtails_hold', 'protected_customer_data']],
            [$r['same_day']['readiness'], $r['same_day']['answered']]);
    }

    public function testTheGoliveCommandBootsWithTheFiscalYearAndReadsOnlyInADryRun(): void
    {
        $conn = ShopifyEnv::connect(self::$db);
        $id = (int)ShopifyEnv::one($conn, "INSERT INTO shopify_shops (shop_key, domain, afd) VALUES ('hml', 'hml-cli.myshopify.com', 4) RETURNING id")['id'];
        // enough for readiness to have only MANUAL questions, so the run reaches the steps that read the fiscal year
        foreach (['access_token', 'client_id', 'webhook_secret'] as $name) {
            ShopifyEnv::rows($conn, "INSERT INTO settings (var_name, var_grp, var_value) VALUES ($1, 'shopify:hml', 'x')", [$name]);
        }
        ShopifyEnv::rows($conn, "INSERT INTO shopify_lager (lager, rolle, prioritet) VALUES (1, 'saelgbar', 1)");
        ShopifyEnv::rows($conn, "INSERT INTO shopify_location_map (shop_id, lager, location_gid) VALUES ($1, 1, 'gid://shopify/Location/1')", [$id]);
        ShopifyEnv::rows($conn, "INSERT INTO shopify_shipping_map (shop_id, rate_name) VALUES ($1, 'Fragt')", [$id]);
        ShopifyEnv::rows($conn, "INSERT INTO shopify_payment_map (shop_id, gateway, betalingstype) VALUES ($1, 'shopify_payments', 'Dankort')", [$id]);
        ShopifyEnv::rows($conn, "INSERT INTO shopify_brands (sprog, shop_id) VALUES ('dansk', $1)", [$id]);
        ShopifyEnv::rows($conn, "INSERT INTO settings (var_name, var_grp, var_value) VALUES ('webhook_base_url', 'shopify', 'https://saldi.example/hml')");
        $temp = ShopifyEnv::repoRoot() . '/temp/' . self::$db;
        @mkdir($temp, 0777, true);
        file_put_contents("$temp/.ht_shopify_worker.heartbeat", json_encode(['unix' => time()]));
        $before = ShopifyEnv::rows($conn, 'SELECT * FROM shopify_shops');
        $cmd = [PHP_BINARY, ShopifyEnv::repoRoot() . '/tools/shopify_worker.php', 'golive', '--db=' . self::$db, '--shop=hml', '--dry-run', '--confirm=readiness'];
        ['exit' => $exit, 'stdout' => $stdout, 'stderr' => $stderr] = $this->tool($cmd, '', ['SALDI_SHOPIFY_DB' => self::$db]);
        $r = json_decode(trim($stdout), true);
        $this->assertIsArray($r, $stdout . $stderr);
        $this->assertSame(['hml', true], [$r['shop'], $r['dry_run']]);
        $this->assertSame('done', $r['steps']['readiness']['status'] ?? null, $stdout);
        $this->assertArrayHasKey('links', $r['steps'], 'the links step, which reads the webshop groups of the fiscal year, ran');
        $this->assertContains($r['status'], ['stop', 'would'], $r['message']);
        $this->assertSame($r['status'] === 'stop' ? 1 : 0, $exit);
        $this->assertSame($before, ShopifyEnv::rows($conn, 'SELECT * FROM shopify_shops'));
        pg_close($conn);
    }

    public function testSetAppRefusesASecretWithALiteralBackslashN(): void
    {
        $conn = ShopifyEnv::connect(self::$db);
        ShopifyEnv::rows($conn, "INSERT INTO shopify_shops (shop_key, domain, afd) VALUES ('hml', 'hml-app.myshopify.com', 4)");
        $cmd = [PHP_BINARY, ShopifyEnv::repoRoot() . '/tools/shopify_worker.php', 'set-app', '--db=' . self::$db, '--shop=hml', '--client-id=cid'];
        $secret = fn(): array => ShopifyEnv::rows($conn, "SELECT var_value FROM settings WHERE var_grp = 'shopify:hml' AND var_name = 'webhook_secret'");
        // printf '%s\\n' in a shell, or a secret copied with its escape: every Shopify signature would fail
        $literal = $this->tool($cmd, "shpss_abc\\n\n");
        $this->assertSame(2, $literal['exit'], $literal['stdout']);
        $this->assertStringContainsString("printf '%s'", $literal['stderr']);
        $this->assertSame([], $secret(), 'nothing is stored');
        $piped = $this->tool($cmd, "shpss_abc\n");
        $this->assertSame(0, $piped['exit'], $piped['stderr']);
        $this->assertSame([['var_value' => 'shpss_abc']], $secret(), 'a real newline is trimmed');
        pg_close($conn);
    }

    public function testADrainDoneInsideItsWindowEndsTheWindow(): void
    {
        $r = $this->runMode('drainearly');
        $this->assertSame(['ready', [0, '']], [$r['vanished']['ready'], $r['vanished']['child']]);
        $this->assertSame(['wait', 'drain'], [$r['vanished']['status'], $r['vanished']['step']], 'an order gone by the read under the slot lock is never taken as reconciled');
        $this->assertStringContainsString('(601)', $r['vanished']['message']);
        $this->assertSame((string)($r['now'] + 1200), $r['vanished']['drain_until'], 'and the window stays open');
        $this->assertNotContains('drain', $r['vanished']['recorded']);
        $this->assertSame(['confirm', 'display_cleanup'], [$r['cleanup']['status'], $r['cleanup']['step']], 'a cleanup recorded without its last job id is asked again');
        $this->assertSame(['confirm', 'manifest', true], [$r['unpinned']['status'], $r['unpinned']['step'], $r['unpinned']['intake']],
            'a manifest recorded without its slot is done again, and no slot is closed before it');
        $this->assertSame(['stop', 'flows'], [$r['closed_unpinned']['status'], $r['closed_unpinned']['step']], 'but not once the slot has closed: its window holds the old manifest');
        $this->assertStringContainsString('Check by hand', $r['closed_unpinned']['message']);
        $this->assertSame(['stop', 'drain'], [$r['busy']['status'], $r['busy']['step']], 'a legacy request still holding the slot keeps Shopify orders off');
        $this->assertStringContainsString('admitted requests still running', $r['busy']['message']);
        $this->assertSame('done', $r['drain']['status']);
        $this->assertSame((string)$r['now'], $r['drain_until'], 'the window ends when the drain is done');
        $this->assertSame(['closed', 'closed'], [$r['admit'], $r['admit_other']], 'the old intake admits no manifest order after that');
        $this->assertSame(['confirm', 'manifest'], [$r['ask']['status'], $r['ask']['step']], 'a shop without a legacy slot is never assumed to have none');
        $this->assertStringContainsString('--confirm=no_legacy', $r['ask']['message']);
        $this->assertSame('done', $r['told']['manifest']);
    }

    /** @return array{exit: int, stdout: string, stderr: string} */
    private function tool(array $cmd, string $stdin, array $env = []): array
    {
        $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, ShopifyEnv::repoRoot(), $env === [] ? null : $env + getenv());
        fwrite($pipes[0], $stdin);
        fclose($pipes[0]);
        $stdout = (string)stream_get_contents($pipes[1]);
        $stderr = (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        return ['exit' => proc_close($proc), 'stdout' => $stdout, 'stderr' => $stderr];
    }

    public function testTheVirtualLagerPassesOnlyWhenEveryRowIsZero(): void
    {
        $r = $this->runMode('virtual');
        $s = $r['steps'];
        $this->assertSame([false, null, ['settings shopify/virtual_lager is not set']], [$s['unset']['passed'], $s['unset']['lager'], $s['unset']['problems']]);
        $this->assertSame([true, 9, [], []], [$s['zero']['passed'], $s['zero']['lager'], $s['zero']['problems'], $s['zero']['rows']], 'a row at zero passes');
        $this->assertFalse($s['stock']['passed'], 'a +2 and a -2 are two rows to clear, not a zero');
        $this->assertSame([[$r['vare'], 'SD769-V', '2.000'], [$r['vare'], 'SD769-V', '-2.000']], array_map(fn($x) => [$x['vare_id'], $x['varenr'], $x['beholdning']], $s['stock']['rows']));
        $this->assertSame(['2 stock rows at lager 9 are not zero'], $s['stock']['problems']);
        $this->assertFalse($s['mapped']['passed']);
        $this->assertSame(['lager 9 has the role saelgbar, not ingen', 'lager 9 has a location in shop hml'], $s['mapped']['problems']);
    }
}
