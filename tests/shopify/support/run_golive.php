<?php
// tests/shopify/support/run_golive.php
//
// Child-process runner for GoLiveSyncTest (SD-769). Bootstraps the tenant like run_monitor.php and runs
// one mode; the worker is played by hand (a queued job is marked done, with the row its handler writes):
//   resume     one shop from readiness to live, a run at a time: a failed precondition, the activation,
//              the gates, a baseline that does not stamp, the price push, the legacy close and drain, the
//              webhooks and flags; before every real run a dry run with the same options, which must
//              change nothing
//   readiness  a bare shop, then a configured one while another shop's legacy draws use an unmapped lager
//   virtual    the virtual lager unset, clean, with stock left, and mapped
//   drainearly a drain waits for a legacy request that holds the slot, then ends its window early; a shop
//              without a legacy slot waits for --confirm=no_legacy
// Prints JSON on stdout.
//
// History:
// 20261206 CL/LH SD-769: created.
// 20261206 CL/LH SD-769 review: mode drainearly; a refused activation and the baseline queued again by hand.
// 20261206 CL/LH SD-769 review (Sol): a stale stamp, closing again, a credit note, a held slot lock, no_legacy, K60 per row.
// 20261206 CL/LH SD-769 review (Sol 2): --confirm=drain inside the window, a DO below zero, the recorded slot.
// 20261208 CL/LH SD-769 review (r3): a baseline queued before the cleanup, and the slot moved during the webhooks.
//                Stock not pushed before the reopen, and an order gone by the read under the lock (mode unpost).
//                A manifest without its slot, the webhook checks and a descriptive legacy line in readiness.
//                Refused stock before the reopen (and the stock check after it), a held slot lock at flows, and a cleanup without its job id.

if ($argc < 3) {
    fwrite(STDERR, "usage: php run_golive.php <resume|readiness|virtual> <test_db>\n");
    exit(2);
}
$mode = $argv[1];
$testDb = $argv[2];

require_once __DIR__ . '/ShopifyEnv.php';
require_once __DIR__ . '/FakeShopifyStore.php';
ShopifyEnv::assertSafeTestDb($testDb);

function alert($msg)
{
    fwrite(STDERR, "alert: $msg\n");
    exit(3);
}

function out(array $data, int $exit = 0): void
{
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit($exit);
}

/** Everything a go-live run may write, as one hash. */
function fingerprint(): string
{
    $parts = [];
    foreach (['SELECT * FROM shopify_shops ORDER BY id', 'SELECT id, type, dedupe_key, state FROM shopify_jobs ORDER BY id',
        "SELECT var_grp, var_name, var_value FROM settings WHERE var_grp LIKE 'shopify%' ORDER BY var_grp, var_name, id",
        'SELECT * FROM shopify_price_state ORDER BY shop_id, vare_id', 'SELECT kind, ref, occurrences, resolved_at FROM shopify_errors ORDER BY id'] as $sql) {
        $parts[] = shopify_db_rows($sql);
    }
    return md5(json_encode($parts));
}

/** @return array<string, string> check id => status */
function statuses(array $readiness): array
{
    return array_column($readiness['checks'], 'status', 'id');
}

$db_type = 'postgresql';
$db_encode = 'UTF8';
$sqhost = ShopifyEnv::pgHost();
$squser = ShopifyEnv::pgUser();
$sqpass = ShopifyEnv::pgPass();
$sqdb = ShopifyEnv::masterDb();
$db = $sqdb;
$db_skriv_id = null;
$brugernavn = '';
$webservice = false;

require_once ShopifyEnv::repoRoot() . '/includes/db_query.php';
$connection = db_connect($sqhost, $squser, $sqpass, $sqdb);
require_once ShopifyEnv::repoRoot() . '/includes/shopify/bootstrap.php';
require_once ShopifyEnv::repoRoot() . '/includes/shopify/services/goLive.php';

try {
    shopify_bootstrap($testDb);
    $temp = ShopifyEnv::repoRoot() . "/temp/$testDb";
    if (!is_dir($temp)) {
        mkdir($temp, 0777, true);
    }
    $heartbeat = "$temp/.ht_shopify_worker.heartbeat";
    $now = strtotime('2026-12-06T10:00:00Z');
    file_put_contents($heartbeat, json_encode(['unix' => $now - 30]));
    if ($mode === 'unpost') {
        // a legacy request holds the slot's shared lock; meanwhile the order stops being a posted one
        $held = fopen("$temp/.ht_shopify_legacy_5.lock", 'c');
        flock($held, LOCK_SH);
        echo "ready\n";
        fflush(STDOUT);
        usleep(1500000);
        shopify_db_rows('UPDATE ordrer SET status = 1 WHERE id = $1', [(int)$argv[3]]);
        flock($held, LOCK_UN);
        exit(0);
    }
    shopify_db_rows("CREATE TABLE IF NOT EXISTS shop_ordrer (id serial NOT NULL, saldi_id integer, shop_id integer, PRIMARY KEY (id))");

    // a shop with everything readiness reads from Saldi
    $configure = function (string $key, string $domain, int $afd, ?int $slot): int {
        $id = shopify_db_transaction(fn() => shopify_save_shop(['shop_key' => $key, 'domain' => $domain, 'afd' => $afd, 'legacy_slot' => $slot, 'products_enabled' => true]));
        shopify_db_transaction(function () use ($key, $id): void {
            foreach (['access_token' => 'tok', 'client_id' => 'cid', 'webhook_secret' => 'sec'] as $name => $value) {
                shopify_save_secret($key, $name, $value);
            }
            shopify_save_map($id, 1, 'gid://shopify/Location/' . (100 + $id));
        });
        shopify_db_rows("INSERT INTO shopify_shipping_map (shop_id, rate_name, vare_id) VALUES ($1, 'Fragt', NULL)", [$id]);
        shopify_db_rows("INSERT INTO shopify_payment_map (shop_id, gateway, card_brand, betalingstype) VALUES ($1, 'shopify_payments', '', 'Dankort')", [$id]);
        return $id;
    };
    $settings = function (array $values): void {
        foreach ($values as $name => $value) {
            shopify_db_transaction(fn() => shopify_golive_save_setting('shopify', $name, $value));
        }
    };
    $order = function (int $afd, int $status, ?int $shopOrderId = null, ?int $lager = null): int {
        $id = (int)shopify_db_rows("INSERT INTO ordrer (konto_id, art, momssats, status, ordredate, valuta, valutakurs, afd) VALUES (0, 'DO', 25, $1, CURRENT_DATE, 'DKK', 100, $2) RETURNING id", [$status, $afd])[0]['id'];
        if ($shopOrderId !== null) {
            shopify_db_rows('INSERT INTO shop_ordrer (saldi_id, shop_id) VALUES ($1, $2)', [$id, $shopOrderId]);
        }
        if ($lager !== null) {
            $vare = (int)shopify_db_rows("INSERT INTO varer (varenr, beskrivelse, salgspris, gruppe, lukket) VALUES ('SD769-L' || $1, 'Legacy', 1, 1, '') RETURNING id", [$id])[0]['id'];
            shopify_db_rows("INSERT INTO ordrelinjer (ordre_id, vare_id, antal, pris, lager, posnr) VALUES ($1, $2, 1, 100, $3, 1)", [$id, $vare, $lager]);
        }
        return $id;
    };
    shopify_db_transaction(fn() => shopify_save_lager(1, 'saelgbar', 1));
    if (shopify_db_rows("SELECT 1 FROM grupper WHERE art = 'API'") === []) {
        shopify_db_rows("INSERT INTO grupper (beskrivelse, kodenr, art, box5) VALUES ('API', 1, 'API', 'https://old-shop.example/api')");
    } else {
        shopify_db_rows("UPDATE grupper SET box5 = 'https://old-shop.example/api' WHERE art = 'API'");
    }

    switch ($mode) {
        case 'resume':
            $store = new FakeShopifyStore();
            $domain = $store->addShop('hml', ['domain' => 'hml-golive.myshopify.com', 'locations' => ['Lager 1']])['domain'];
            $shopId = $configure('hml', $domain, 4, 5);
            shopify_db_rows("INSERT INTO shopify_brands (sprog, shop_id) VALUES ('dansk', $1)", [$shopId]);
            $settings(['support_email' => 'support@saldi.dk', 'overview_email' => 'hml@example.test', 'webhook_base_url' => 'https://saldi.example/hml']);
            putenv("SALDI_SHOPIFY_DB=$testDb");
            // one webshop item, in a group of its own
            shopify_db_rows("UPDATE grupper SET box8 = '' WHERE art = 'VG'");
            shopify_db_rows("INSERT INTO grupper (beskrivelse, kodenr, art, box8, fiscal_year) VALUES ('Golive', 9769, 'VG', 'on', $1)", [shopify_catalogue_fiscal_year()]);
            $vareId = (int)shopify_db_rows("INSERT INTO varer (varenr, beskrivelse, salgspris, gruppe, lukket) VALUES ('SD769-1', 'Havebord', 100, 9769, '') RETURNING id")[0]['id'];

            $runs = [];
            $go = function (string $label, string $confirm = '', array $extra = []) use (&$runs, &$now, $testDb, $heartbeat, $store): array {
                $ctx = ['db' => $testDb, 'now' => $now, 'heartbeat_file' => $heartbeat, 'graphql' => $store->opts(), 'lock_wait' => 1.0];
                $before = fingerprint();
                $dry = shopify_golive($ctx, 'hml', ['dry_run' => true, 'confirm' => $confirm] + $extra);
                $unchanged = fingerprint() === $before;
                $r = shopify_golive($ctx, 'hml', ['confirm' => $confirm] + $extra);
                $runs[$label] = ['status' => $r['status'], 'step' => $r['step'], 'message' => $r['message'], 'steps' => array_keys($r['steps']),
                    'dry' => ['status' => $dry['status'], 'step' => $dry['step'], 'unchanged' => $unchanged]];
                return $r;
            };
            $shop = fn(): array => shopify_shop('hml');
            $job = fn(string $type): ?array => shopify_db_rows('SELECT id, state FROM shopify_jobs WHERE shop_id = $1 AND type = $2 ORDER BY id DESC LIMIT 1', [$shopId, $type])[0] ?? null;
            $finish = fn(string $type) => shopify_db_rows("UPDATE shopify_jobs SET state = 'done' WHERE shop_id = $1 AND type = $2 AND state IN ('queued', 'running')", [$shopId, $type]);
            $snap = [];

            $go('manual');
            $go('no_link', 'readiness');
            $snap['no_link'] = ['capture' => $shop()['stock_capture_enabled'], 'jobs' => count(shopify_db_rows('SELECT id FROM shopify_jobs'))];
            shopify_db_rows("INSERT INTO shopify_product_links (shop_id, vare_id, product_gid, variant_gid, inventory_item_gid) VALUES ($1, $2, 'gid://shopify/Product/1', 'gid://shopify/ProductVariant/1', 'gid://shopify/InventoryItem/1')", [$shopId, $vareId]);
            $go('storefront');
            $go('activate_queued', 'storefront_closed');
            $snap['activate_job'] = $job('stock.activate');
            $go('activate_waits');
            $snap['activate_jobs'] = count(shopify_db_rows("SELECT id FROM shopify_jobs WHERE type = 'stock.activate'"));
            // the worker's activation: Shopify refused the item
            $finish('stock.activate');
            shopify_error_open($shopId, 'stock', 'activate', 'Stocked 0 of 1 pair at 1 item. Shopify refused 1 item (see their warnings).', 'warning');
            shopify_error_open($shopId, 'stock', "item:$vareId", 'refused', 'warning');
            $go('activate_refused');
            $snap['activate_refused'] = count(shopify_db_rows("SELECT id FROM shopify_jobs WHERE type = 'stock.activate'"));
            // fixed, activate run again; then a dry run after it
            shopify_error_resolve_key($shopId, 'stock', "item:$vareId");
            shopify_stock_start_activate([], $shopId, false);
            $finish('stock.activate');
            shopify_error_open($shopId, 'stock', 'activate', 'Stocked 1 of 1 pair at 1 item.', 'info');
            shopify_stock_start_activate([], $shopId, true);
            $finish('stock.activate');
            $go('activate_dry_last');
            shopify_stock_start_activate([], $shopId, false);
            $finish('stock.activate');
            $go('display');
            $snap['display'] = ['capture' => $shop()['stock_capture_enabled']];
            // a baseline queued before the display cleanup would send the quantities from before it
            shopify_stock_start_baseline([], $shopId);
            $go('cleanup_baseline_queued', 'display_cleanup');
            $finish('stock.baseline');
            shopify_db_transaction(fn() => shopify_save_shop(['shop_key' => 'hml', 'stock_baseline_at' => '2026-12-06 10:00:00']));
            $go('cleanup_baseline_stamped', 'display_cleanup');
            shopify_db_transaction(fn() => shopify_save_shop(['shop_key' => 'hml', 'stock_baseline_at' => null]));
            $go('baseline_queued', 'display_cleanup');
            $snap['baseline_job'] = $job('stock.baseline');
            // the worker's baseline does not stamp: a pair is missing
            $finish('stock.baseline');
            shopify_error_open($shopId, 'stock', 'baseline', 'The stock baseline is not complete, so stock_baseline_at stays unset; 1 missing: item 1 at lager 1 has no acknowledgement');
            $go('baseline_unstamped');
            $snap['baseline_unstamped'] = ['publish' => $shop()['stock_publish_enabled'], 'prices' => $shop()['prices_enabled'], 'baseline_jobs' => count(shopify_db_rows("SELECT id FROM shopify_jobs WHERE type = 'stock.baseline'"))];
            // fixed; the operator queues the baseline again
            shopify_stock_start_baseline([], $shopId);
            $go('baseline_requeued');
            $finish('stock.baseline');
            // a stamp from a rehearsal before the display cleanup is refused
            shopify_db_transaction(function () use ($shopId): void {
                shopify_save_shop(['shop_key' => 'hml', 'stock_baseline_at' => '2026-12-01 09:00:00']);
                shopify_error_resolve_key($shopId, 'stock', 'baseline');
            });
            $go('baseline_stale');
            shopify_db_transaction(fn() => shopify_save_shop(['shop_key' => 'hml', 'stock_baseline_at' => '2026-12-06 12:00:00']));
            shopify_db_rows("INSERT INTO shopify_price_state (shop_id, vare_id, variant_id, price, acknowledged_at) VALUES ($1, $2, 0, 1, now())", [$shopId, $vareId]);
            $go('prices_queued');
            $snap['prices_queued'] = ['prices' => $shop()['prices_enabled'], 'publish' => $shop()['stock_publish_enabled'], 'price_state' => count(shopify_db_rows('SELECT 1 FROM shopify_price_state')),
                'job' => $job('price.window')];
            $finish('price.window');
            $go('manifest');
            $snap['manifest'] = ['publish' => $shop()['stock_publish_enabled'], 'legacy' => shopify_legacy_settings(5)];
            $go('drain_open', 'manifest', ['manifest' => '501, 502']);
            // admission takes the slot's shared lock for the rest of a request, so it is checked in drainearly
            $snap['drain_open'] = ['legacy' => shopify_legacy_settings(5), 'intake' => shopify_legacy_enabled([], 5, 'intake'), 'outbound' => shopify_legacy_enabled([], 5, 'outbound')];
            // a closing re-run (as after a crash before the step was recorded) keeps the window
            $st = shopify_queue_state_get('golive:hml');
            $close = $st['steps']['legacy_close'];
            unset($st['steps']['legacy_close'], $st['steps']['drain']);
            shopify_queue_state_set('golive:hml', $st);
            $now += 120;
            $go('reclose');
            $snap['reclose'] = ['drain_until' => shopify_legacy_settings(5)['drain_until'], 'closed_at' => shopify_queue_state_get('golive:hml')['steps']['legacy_close']['closed_at']];
            $order(4, 3, 501);
            $order(4, 1, 502); // imported, not posted yet
            $order(1, 3, 502); // another afd's order with the same number does not count
            shopify_db_rows("UPDATE ordrer SET art = 'DK' WHERE id = $1", [$order(4, 3, 502)]); // nor a posted credit note
            shopify_db_rows('UPDATE ordrer SET sum = -100 WHERE id = $1', [$order(4, 3, 502)]); // nor the legacy credit form, a DO below zero
            $go('drain_one_left');
            $go('drain_confirm_early', 'drain');
            $now += 1801;
            $go('drain_passed');
            // an admin moves the shop's legacy slot while the webhooks are registered
            $moved = false;
            $store->handle('mutation', 'webhookSubscriptionCreate', function (FakeShopifyStore $s, string $domain, array $a) use (&$moved): array {
                if (!$moved) {
                    $moved = true;
                    shopify_db_rows("UPDATE shopify_shops SET legacy_slot = 6 WHERE shop_key = 'hml'");
                }
                $uri = (string)$a['webhookSubscription']['uri'];
                return ['webhookSubscription' => ['__typename' => 'WebhookSubscription', 'id' => $s->subscribe($domain, $a['topic'], $uri), 'topic' => $a['topic'], 'uri' => $uri], 'userErrors' => []];
            });
            $go('flows_slot_moved', 'drain');
            $snap['flows_slot_moved'] = array_intersect_key($shop(), array_flip(['orders_enabled', 'go_live_at']));
            shopify_db_rows("UPDATE shopify_shops SET legacy_slot = 5 WHERE shop_key = 'hml'");
            // a legacy request holds the slot: Shopify orders wait for its lock
            $held = fopen("$temp/.ht_shopify_legacy_5.lock", 'c');
            flock($held, LOCK_SH);
            $go('flows_locked', 'drain');
            flock($held, LOCK_UN);
            fclose($held);
            $snap['flows_locked'] = $shop()['orders_enabled'];
            // the last legacy order's stock change, captured and not yet pushed to Shopify
            shopify_db_rows('INSERT INTO shopify_stock_dirty (vare_id) VALUES ($1)', [$vareId]);
            $go('flows', 'drain');
            $snap['flows'] = array_intersect_key($shop(), array_flip(['orders_enabled', 'customers_enabled', 'store_orders_enabled', 'go_live_at']))
                + ['subscriptions' => count($store->shop($domain)['subscriptions'])];
            shopify_stock_drain_dirty([]); // a worker pass moves it into the shop's set; the push has not sent it
            $go('reopen_unpushed', 'storefront_reopened');
            shopify_queue_state_set('stock.dirty:hml', []); // the push sent it
            $finish('stock.push');
            // or Shopify refused it, which clears the mark too
            shopify_error_open($shopId, 'stock', "item:$vareId", 'Shopify refused the stock of item', 'warning');
            $go('reopen_refused', 'storefront_reopened');
            shopify_error_resolve_key($shopId, 'stock', "item:$vareId");
            $go('reopen_resolved', 'storefront_reopened');
            shopify_queue_enqueue('stock.reconcile', $shopId, 'hml:reconcile-golive', [], SHOPIFY_QUEUE_PRIORITY['stock.reconcile']);
            $go('reopen_checking', 'storefront_reopened');
            $finish('stock.reconcile');
            $evidence = "$temp/golive-evidence.json";
            $final = $go('live', 'storefront_reopened', ['evidence' => $evidence]);
            $before = fingerprint();
            $again = shopify_golive(['db' => $testDb, 'now' => $now], 'hml', []);
            out(['runs' => $runs, 'snap' => $snap, 'final' => $final, 'again' => ['status' => $again['status'], 'unchanged' => fingerprint() === $before],
                'evidence' => json_decode((string)file_get_contents($evidence), true), 'state' => shopify_queue_state_get('golive:hml')]);
        case 'readiness':
            $bare = (int)shopify_db_transaction(fn() => shopify_save_shop(['shop_key' => 'bare', 'domain' => 'bare.myshopify.com', 'afd' => 7]));
            unlink($heartbeat);
            $first = shopify_golive_readiness(['db' => $testDb, 'now' => $now, 'heartbeat_file' => $heartbeat], $bare);
            file_put_contents($heartbeat, json_encode(['unix' => $now - 300]));
            $stale = statuses(shopify_golive_readiness(['db' => $testDb, 'now' => $now, 'heartbeat_file' => $heartbeat], $bare))['worker'];
            file_put_contents($heartbeat, json_encode(['unix' => $now - 30]));
            // the webhook endpoint serves another tenant
            $settings(['webhook_base_url' => 'https://saldi.example/hml']);
            putenv('SALDI_SHOPIFY_DB=saldi_other');
            $other = array_values(array_filter(shopify_golive_readiness(['db' => $testDb, 'now' => $now, 'heartbeat_file' => $heartbeat], $bare)['checks'], fn($c) => $c['id'] === 'webhooks'))[0];
            putenv("SALDI_SHOPIFY_DB=$testDb");
            $hml = $configure('hml', 'hml-ready.myshopify.com', 4, 5);
            shopify_db_rows("INSERT INTO shopify_brands (sprog, shop_id) VALUES ('dansk', $1)", [$hml]);
            $ctx = ['db' => $testDb, 'now' => $now, 'heartbeat_file' => $heartbeat];
            $manualOnly = shopify_golive_readiness($ctx, $hml);
            // another shop still on the old integration draws from lager 10, which hml doesn't publish
            $configure('hms', 'hms-ready.myshopify.com', 5, 6);
            shopify_db_rows("UPDATE shopify_shops SET go_live_at = now() WHERE shop_key = 'bare'");
            // a descriptive line (vare_id 0, antal 0, lager 0, as rest_api.php writes them) draws no stock
            shopify_db_rows("INSERT INTO ordrelinjer (ordre_id, vare_id, antal, pris, lager, posnr, beskrivelse) VALUES ($1, 0, 0, 0, 0, 1, 'Levering')", [$order(5, 3, 9000)]);
            $descriptive = array_values(array_filter(shopify_golive_readiness($ctx, $hml)['checks'], fn($c) => $c['id'] === 'lager_gate'))[0];
            $order(5, 3, 9001, 10);
            $gate = shopify_golive_readiness($ctx, $hml);
            $golive = shopify_golive($ctx, 'hml', ['confirm' => 'readiness']);
            $sameDay = shopify_golive($ctx, 'hml', ['confirm' => 'readiness,same_day']);
            out(['first' => $first, 'stale' => $stale, 'other' => $other, 'manual_only' => $manualOnly, 'descriptive' => $descriptive, 'gate' => $gate,
                'golive' => ['status' => $golive['status'], 'step' => $golive['step'], 'message' => $golive['message']],
                'same_day' => ['status' => $sameDay['status'], 'step' => $sameDay['step'], 'readiness' => $sameDay['steps']['readiness']['status'], 'answered' => $sameDay['steps']['readiness']['answered'] ?? null]]);
        case 'virtual':
            $steps = [];
            $steps['unset'] = shopify_virtual_lager_status([]);
            shopify_db_transaction(function (): void {
                shopify_save_lager(9, 'ingen');
                shopify_golive_save_setting('shopify', 'virtual_lager', '9');
            });
            $vare = (int)shopify_db_rows("INSERT INTO varer (varenr, beskrivelse, salgspris, gruppe, lukket) VALUES ('SD769-V', 'Virtual', 1, 1, '') RETURNING id")[0]['id'];
            shopify_db_rows('DELETE FROM lagerstatus WHERE lager = 9');
            shopify_db_rows('INSERT INTO lagerstatus (vare_id, lager, beholdning, variant_id) VALUES ($1, 9, 0, 0)', [$vare]);
            $steps['zero'] = shopify_virtual_lager_status([]);
            shopify_db_rows('INSERT INTO lagerstatus (vare_id, lager, beholdning, variant_id) VALUES ($1, 9, 2, 0), ($1, 9, -2, 0)', [$vare]);
            $steps['stock'] = shopify_virtual_lager_status([]);
            shopify_db_rows('DELETE FROM lagerstatus WHERE lager = 9');
            $shopId = (int)shopify_db_transaction(fn() => shopify_save_shop(['shop_key' => 'hml', 'domain' => 'hml-virtual.myshopify.com', 'afd' => 4]));
            shopify_db_transaction(fn() => shopify_save_map($shopId, 9, 'gid://shopify/Location/9'));
            shopify_db_transaction(fn() => shopify_save_lager(9, 'saelgbar', 9));
            $steps['mapped'] = shopify_virtual_lager_status([]);
            out(['steps' => $steps, 'vare' => $vare]);
        case 'drainearly':
            $shopId = $configure('hml', 'hml-drain.myshopify.com', 4, 5);
            $recorded = [];
            foreach (array_slice(SHOPIFY_GOLIVE_STEPS, 0, array_search('drain', SHOPIFY_GOLIVE_STEPS, true)) as $step) {
                $recorded[$step] = ['at' => date('c', $now)];
            }
            shopify_queue_state_set('golive:hml', ['steps' => $recorded, 'manifest' => ['601'], 'legacy_slot' => 5]);
            shopify_db_transaction(function () use ($now): void {
                foreach (['intake_enabled' => 'off', 'outbound_enabled' => 'off', 'drain_until' => (string)($now + 1800), 'drain_manifest' => '601'] as $name => $value) {
                    shopify_golive_save_setting('shopify_legacy:5', $name, $value);
                }
            });
            $posted = $order(4, 3, 601);
            $ctx = ['db' => $testDb, 'now' => $now + 600, 'heartbeat_file' => $heartbeat, 'lock_wait' => 1.0];
            // posted at the first read, not any more at the read under the slot lock
            $child = proc_open([PHP_BINARY, __FILE__, 'unpost', $testDb, (string)$posted], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            fclose($pipes[0]);
            $ready = trim((string)fgets($pipes[1]));
            $vanished = shopify_golive(['lock_wait' => 10.0] + $ctx, 'hml', []);
            $childOut = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $childExit = proc_close($child);
            $vanishedUntil = shopify_legacy_settings(5)['drain_until'];
            $vanishedState = array_keys(shopify_queue_state_get('golive:hml')['steps']);
            shopify_db_rows('UPDATE ordrer SET status = 3 WHERE id = $1', [$posted]);
            // a legacy request still holds the slot's shared lock: the drain waits for it
            $held = fopen("$temp/.ht_shopify_legacy_5.lock", 'c');
            flock($held, LOCK_SH);
            $busy = shopify_golive($ctx, 'hml', []);
            flock($held, LOCK_UN);
            fclose($held);
            $r = shopify_golive($ctx, 'hml', []);
            $untilAfter = shopify_legacy_settings(5)['drain_until'];
            // a shop without a legacy slot is never assumed to have none
            $new = $configure('new', 'new-drain.myshopify.com', 9, null);
            shopify_queue_state_set('golive:new', ['steps' => array_slice($recorded, 0, array_search('manifest', SHOPIFY_GOLIVE_STEPS, true))]);
            $ask = shopify_golive($ctx, 'new', []);
            $told = shopify_golive($ctx, 'new', ['confirm' => 'no_legacy']);
            // a manifest recorded without its slot is done again before anything closes
            $configure('pin', 'pin-drain.myshopify.com', 8, 6);
            shopify_queue_state_set('golive:pin', ['steps' => array_slice($recorded, 0, array_search('legacy_close', SHOPIFY_GOLIVE_STEPS, true)), 'manifest' => []]);
            $unpinned = shopify_golive($ctx, 'pin', []);
            $unpinnedIntake = shopify_legacy_enabled([], 6, 'intake');
            // the same, but the old run closed the slot and died before it recorded legacy_close: no new manifest then
            shopify_db_transaction(function () use ($now): void {
                foreach (['intake_enabled' => 'off', 'outbound_enabled' => 'off', 'drain_until' => (string)($now + 1800), 'drain_manifest' => '701'] as $name => $value) {
                    shopify_golive_save_setting('shopify_legacy:6', $name, $value);
                }
            });
            $closedUnpinned = shopify_golive($ctx, 'pin', ['confirm' => 'manifest', 'manifest' => '']);
            // a display cleanup recorded without its last job id is asked again before the baseline
            $configure('dc', 'dc-drain.myshopify.com', 10, null);
            shopify_queue_state_set('golive:dc', ['steps' => array_slice($recorded, 0, array_search('baseline', SHOPIFY_GOLIVE_STEPS, true))]);
            $cleanup = shopify_golive($ctx, 'dc', []);
            out(['vanished' => ['ready' => $ready, 'child' => [$childExit, $childOut], 'status' => $vanished['status'], 'step' => $vanished['step'], 'message' => $vanished['message'],
                    'drain_until' => $vanishedUntil, 'recorded' => $vanishedState],
                'cleanup' => ['status' => $cleanup['status'], 'step' => $cleanup['step']],
                'unpinned' => ['status' => $unpinned['status'], 'step' => $unpinned['step'], 'intake' => $unpinnedIntake],
                'closed_unpinned' => ['status' => $closedUnpinned['status'], 'step' => $closedUnpinned['step'], 'message' => $closedUnpinned['message']],
                'busy' => ['status' => $busy['status'], 'step' => $busy['step'], 'message' => $busy['message']], 'drain' => $r['steps']['drain'],
                'drain_until' => $untilAfter, 'now' => $now + 600,
                'admit' => shopify_legacy_admission(['db' => $testDb, 'now' => $now + 700], 5, 4, 'test', '601')['reason'],
                'admit_other' => shopify_legacy_admission(['db' => $testDb, 'now' => $now + 700], 5, 4, 'test', '602')['reason'],
                'ask' => ['status' => $ask['status'], 'step' => $ask['step'], 'message' => $ask['message']],
                'told' => ['status' => $told['status'], 'step' => $told['step'], 'manifest' => $told['steps']['manifest']['status']]]);
        default:
            fwrite(STDERR, "unknown mode $mode\n");
            exit(2);
    }
} catch (Throwable $e) {
    fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n");
    exit(1);
}
