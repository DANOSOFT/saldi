<?php
// tests/shopify/support/run_stock.php
//
// Child-process runner for the stock push (SD-756): boots the tenant session-less, as the worker
// does, and runs steps against a FakeShopifyStore whose state lives in a JSON file, so a test can
// change stock between runs and the shops keep their levels.
//   php run_stock.php <test_db> <state file> '<steps json>'
// Steps: ["shop", shop_key, {lager: location name}] (a fake shop with those locations, mapped),
//        ["seed", shop_key, vare_id] (a product for the item, stocked with 0 at every location, linked),
//        ["unstock", shop_key, vare_id, lager], ["triggers"], ["drain", limit], ["next", shop_key] (stores the next call, sends nothing), ["push", shop_key, seconds],
//        ["worker", seconds] (one worker pass with the stock producer and handler), ["clean"] (empties shopify_stock_dirty), ["save", shop fields] (shopify_save_shop()), ["fail", root_field, mode],
//        ["open", shop_key, ordre_id, [vare_ids]], ["release", shop_key, ordre_id],
//        ["display", shop_key, seconds], ["udstillet", shop_key, vare_id] (the metafield's value), ["level", shop_key, vare_id, lager, quantity] (changed in the shop's admin),
//        ["start_baseline", shop_key], ["baseline", shop_key, checkpoint, seconds], ["reconcile", shop_key, checkpoint, lines_per_run, seconds], ["kill_file", shop_key, bulk operation id], ["file", shop_key, bulk operation id],
//        ["location", shop_key, name] (a new location, its GID as the result), ["remap", shop_key, lager, new location GID or null],
//        ["hold", shop_key, vare_id, lager, quantity] (an order Saldi has not drawn holds it), ["ship", shop_key, vare_id, lager, quantity] (that order ships),
//        ["limit_bulk", shop_key, "query"] (the next bulk query, not mutation, answers LIMIT_REACHED), ["schedule", ISO time] (the stock.reconcile slots due then).
// Prints JSON: one result per step (or its exception), the calls sent and every shop's available
// quantity per SKU and location name (levels), and its on_hand and committed (held).
//
// History:
// 20261104 CL/SZ SD-756: created.
// 20261104 CL/SZ SD-756 review: steps save and clean.
// 20261105 CL/SZ SD-756: shopify_stock_next() takes the runtime.
// 20261105 CL/SZ SD-757: steps for the display metafield, baseline, reconcile and remap.
// 20261106 CL/SZ SD-757 review: step hold, stock an unpaid order keeps committed.
// 20261112 CL/SZ SD-822: steps start_activate, activate, hide, refuse_toggle, refuse_set, limit_bulk and fail_bulk.
// 20261112 CL/SZ SD-822 CodeRabbit: activate can run out of time just before the upload.
// 20261113 CL/SZ SD-822 Review: or right after it, before the bulk mutation starts.
// 20261123 CL/SZ SD-826: fail_bulk can leave out the partial result.
// 20261124 CL/LH SD-868: step ship (the warehouse ships what hold held); the output's on_hand and committed per SKU and location.
// 20261204 CL/LH SD-732: step schedule; limit_bulk can refuse the bulk query.

if ($argc < 4) {
    fwrite(STDERR, "usage: php run_stock.php <test_db> <state file> '<steps json>'\n");
    exit(2);
}
$testDb = $argv[1];
$stateFile = $argv[2];
$steps = json_decode($argv[3], true, 512, JSON_THROW_ON_ERROR);

require_once __DIR__ . '/ShopifyEnv.php';
require_once __DIR__ . '/FakeShopifyStore.php';
ShopifyEnv::assertSafeTestDb($testDb);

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
require_once ShopifyEnv::repoRoot() . '/includes/std_func.php';
require_once ShopifyEnv::repoRoot() . '/includes/shopify/bootstrap.php';
require_once ShopifyEnv::repoRoot() . '/includes/shopify/worker.php';
require_once ShopifyEnv::repoRoot() . '/includes/shopify/links.php';
require_once ShopifyEnv::repoRoot() . '/includes/shopify/services/stock.php';

$store = is_file($stateFile) ? FakeShopifyStore::fromState(json_decode((string)file_get_contents($stateFile), true)) : new FakeShopifyStore();
$sent = count($store->calls);
$domain = fn(string $key): string => "$key-fake.myshopify.com";
$shopId = fn(string $key): int => (int)shopify_shop($key)['id'];
/** The fake location GID a lager is mapped to in a shop. */
$location = fn(string $key, int $lager): string => (string)shopify_location($shopId($key), $lager);

$results = [];
try {
    shopify_bootstrap($testDb);
    foreach ($steps as $step) {
        try {
            switch ($step[0]) {
                case 'shop':
                    $store->addShop($step[1], ['locations' => []]);
                    $gids = [];
                    foreach ($step[2] as $lager => $name) {
                        $gids[$lager] = $store->addLocation($domain($step[1]), $name);
                        shopify_db_transaction(fn() => shopify_save_map($shopId($step[1]), (int)$lager, $gids[$lager]));
                    }
                    $results[] = $gids;
                    break;
                case 'seed':
                    $varenr = shopify_db_rows('SELECT varenr FROM varer WHERE id = $1', [(int)$step[2]])[0]['varenr'];
                    $p = $store->seedProduct($domain($step[1]), "saldi-{$step[2]}", $varenr);
                    $results[] = shopify_upsert_product_link($shopId($step[1]), (int)$step[2], 0, ['product_gid' => $p['product'], 'variant_gid' => $p['variant'],
                        'inventory_item_gid' => $p['item'], 'listed' => true])['id'] ?? null;
                    break;
                case 'unstock':
                    $item = shopify_product_link($shopId($step[1]), (int)$step[2])['inventory_item_gid'];
                    $store->unstock($domain($step[1]), $item, $location($step[1], (int)$step[3]));
                    $results[] = 'unstocked';
                    break;
                case 'clean':
                    shopify_db_rows('DELETE FROM shopify_stock_dirty');
                    $results[] = 'clean';
                    break;
                case 'save':
                    $results[] = shopify_db_transaction(fn(): int => shopify_save_shop($step[1]));
                    break;
                case 'triggers':
                    $results[] = shopify_db_transaction(fn(): bool => ensure_shopify_stock_triggers());
                    break;
                case 'drain':
                    $results[] = shopify_stock_drain_dirty([], (int)($step[1] ?? 500));
                    break;
                case 'next':
                    $results[] = shopify_stock_next(['graphql' => $store->opts()], shopify_shop($step[1]), microtime(true) + 30);
                    break;
                case 'push':
                    $job = ['id' => 0, 'shop_id' => $shopId($step[1])];
                    $results[] = shopify_stock_push(['graphql' => $store->opts()], $job, microtime(true) + (float)($step[2] ?? 30));
                    break;
                case 'worker':
                    $registry = ['stock.push' => fn(array $job, float $deadline, callable $hb): array
                        => shopify_stock_push(['heartbeat' => $hb, 'graphql' => $store->opts()], $job, $deadline)];
                    $producers = ['stock' => fn(array $ctx, float $deadline): array => shopify_stock_drain_dirty($ctx)];
                    $results[] = shopify_worker_run(['db' => $testDb, 'heartbeat_file' => null], $registry, $producers, (int)($step[1] ?? 30));
                    break;
                case 'fail':
                    $store->fail[$step[1]] = $step[2];
                    $results[] = 'armed';
                    break;
                case 'open':
                    $results[] = shopify_db_transaction(fn(): int => shopify_barrier_open($shopId($step[1]), (int)$step[2], $step[3]));
                    break;
                case 'release':
                    $results[] = shopify_barrier_release($shopId($step[1]), (int)$step[2]);
                    break;
                case 'display':
                    $results[] = shopify_stock_display(['graphql' => $store->opts()], ['id' => 0, 'shop_id' => $shopId($step[1])], microtime(true) + (float)($step[2] ?? 30));
                    break;
                case 'udstillet':
                    $variant = shopify_product_link($shopId($step[1]), (int)$step[2])['variant_gid'];
                    $results[] = $store->shop($domain($step[1]))['metafields'][$variant]['saldi.udstillet']['value'] ?? null;
                    break;
                case 'level':
                    $store->setAvailable($domain($step[1]), shopify_product_link($shopId($step[1]), (int)$step[2])['inventory_item_gid'], $location($step[1], (int)$step[3]), (int)$step[4]);
                    $results[] = 'changed';
                    break;
                case 'hold':
                    $store->holdForOrder($domain($step[1]), shopify_product_link($shopId($step[1]), (int)$step[2])['inventory_item_gid'], $location($step[1], (int)$step[3]), (int)$step[4]);
                    $results[] = 'held';
                    break;
                case 'ship':
                    $store->shipHeld($domain($step[1]), shopify_product_link($shopId($step[1]), (int)$step[2])['inventory_item_gid'], $location($step[1], (int)$step[3]), (int)$step[4]);
                    $results[] = 'shipped';
                    break;
                case 'start_baseline':
                    $results[] = shopify_stock_start_baseline([], $shopId($step[1]));
                    break;
                case 'baseline':
                    $results[] = shopify_stock_baseline(['graphql' => $store->opts()], ['id' => 0, 'shop_id' => $shopId($step[1]), 'checkpoint' => $step[2] ?? null], microtime(true) + (float)($step[3] ?? 30));
                    break;
                case 'reconcile':
                    $rt = ['graphql' => $store->opts(), 'download' => ['download' => $store->bulkDownloader(), 'log' => fn(): null => null]];
                    if (isset($step[3])) {
                        $rt['lines_per_run'] = (int)$step[3];
                    }
                    $results[] = shopify_stock_reconcile($rt, ['id' => 0, 'shop_id' => $shopId($step[1]), 'checkpoint' => $step[2] ?? null], microtime(true) + (float)($step[4] ?? 30));
                    break;
                case 'start_activate':
                    $results[] = shopify_stock_start_activate([], $shopId($step[1]), (bool)($step[2] ?? false));
                    break;
                case 'activate':
                    $rt = ['graphql' => $store->opts(), 'download' => ['download' => $store->bulkDownloader(), 'log' => fn(): null => null],
                        'upload' => ['upload' => $store->bulkUploader(), 'log' => fn(): null => null]];
                    if (($step[5] ?? null) === 'start') {
                        // the pass's time runs out right after the upload, before the bulk mutation starts
                        $upload = $store->bulkUploader();
                        $rt['upload']['upload'] = function (string $url, array $fields, string $file, float $connect, float $timeout) use ($upload, $store): array {
                            $sent = $upload($url, $fields, $file, $connect, $timeout);
                            $store->clock->now += 3600;
                            return $sent;
                        };
                    } elseif (!empty($step[5])) {
                        // the pass's time runs out just before the upload
                        $rt['upload']['clock'] = fn(): float => PHP_FLOAT_MAX;
                    }
                    $results[] = shopify_stock_activate_all($rt, ['id' => 0, 'shop_id' => $shopId($step[1]), 'payload' => ['dry_run' => (bool)($step[3] ?? false)],
                        'checkpoint' => $step[2] ?? null], microtime(true) + (float)($step[4] ?? 30));
                    break;
                case 'hide':
                    $store->hideQuantity($domain($step[1]), shopify_product_link($shopId($step[1]), (int)$step[2])['inventory_item_gid'], $location($step[1], (int)$step[3]), (int)$step[4]);
                    $results[] = 'hidden';
                    break;
                case 'refuse_toggle':
                    $store->refuseActivation($domain($step[1]), shopify_product_link($shopId($step[1]), (int)$step[2])['inventory_item_gid']);
                    $results[] = 'armed';
                    break;
                case 'refuse_set':
                    $store->refuseQuantity($domain($step[1]), shopify_product_link($shopId($step[1]), (int)$step[2])['inventory_item_gid']);
                    $results[] = 'armed';
                    break;
                case 'limit_bulk':
                    $store->limitBulkOnce($domain($step[1]), ($step[2] ?? null) === 'query');
                    $results[] = 'armed';
                    break;
                case 'fail_bulk':
                    $store->failBulkAfter($domain($step[1]), (int)$step[2], (string)($step[3] ?? 'whole'));
                    $results[] = 'armed';
                    break;
                case 'schedule':
                    $results[] = shopify_schedule_insert(new DateTimeImmutable($step[1]), shopify_shops(), ['stock.reconcile']);
                    break;
                case 'kill_file':
                    @unlink(shopify_stock_reconcile_file(shopify_shop($step[1]), $step[2]));
                    $results[] = 'gone';
                    break;
                case 'file':
                    $path = shopify_stock_reconcile_file(shopify_shop($step[1]), $step[2]);
                    $results[] = ['path' => $path, 'exists' => is_file($path)];
                    break;
                case 'location':
                    $results[] = $store->addLocation($domain($step[1]), $step[2]);
                    break;
                case 'remap':
                    $results[] = shopify_stock_remap(['graphql' => $store->opts()], $shopId($step[1]), (int)$step[2], $step[3] ?? null);
                    break;
                default:
                    throw new LogicException("unknown step {$step[0]}");
            }
        } catch (Throwable $e) {
            $results[] = ['exception' => get_class($e), 'message' => $e->getMessage()];
        }
    }
} catch (Throwable $e) {
    echo json_encode(['error' => $e->getMessage(), 'class' => get_class($e)]);
    exit(1);
}
$state = $store->exportState();
file_put_contents($stateFile, json_encode($state));
$levels = $held = [];
foreach ($state['shops'] as $s) {
    foreach ($s['variants'] as $v) {
        foreach ($s['levels'][$v['item']] ?? [] as $gid => $level) {
            $levels[$s['key']][$v['sku']][$s['locations'][$gid]['name']] = $level['available'];
            $held[$s['key']][$v['sku']][$s['locations'][$gid]['name']] = ['on_hand' => $level['on_hand'], 'committed' => $level['committed']];
        }
    }
}
$calls = array_map(fn(array $c): array => ['shop' => substr($c['shop'], 0, strpos($c['shop'], '-')), 'operation' => $c['operation'], 'variables' => $c['variables'], 'status' => $c['status']],
    array_slice($store->calls, $sent));
echo json_encode(['results' => $results, 'calls' => $calls, 'levels' => $levels, 'held' => $held], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
