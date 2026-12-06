<?php
// tests/shopify/support/run_monitor.php
//
// Child-process runner for MonitorSyncTest (SD-768). Bootstraps the tenant like run_alarms.php, saves
// the shop 'hml' (orders on, live since 2026-12-01) and runs one mode against FakeShopify:
//   boundary  a pass the deadline cuts after its first page, its rest from the stored page cursor
//             with the first page's last order again, a young order checked once its 30 minutes are
//             up, then an order invoiced since and one cancelled in Shopify
//   apifail   two scans whose Shopify read fails, one with an incomplete answer, two more failing,
//             then one that succeeds
//   stall     a pass whose saved page cursor Shopify keeps refusing: the summary alarms meanwhile, the
//             third failure drops the cursor and the next scan reads the pass from its first page
//   pageinfo  an answer whose pageInfo lacks hasNextPage
//   stale     another scan writes the state while this one waits on Shopify
//   overview  the 07:00 overview with errors, again for the same date and an earlier one, with
//             overview_email, without errors
//   handled   two missing orders; one is marked handled outside the import and read again in a later
//             pass, an unknown order is refused, the mark is undone, the other order is marked too
// Prints JSON on stdout.
//
// History:
// 20261204 CL/LH SD-768: created.
// 20261204 CL/LH SD-768 review: modes stall, pageinfo and stale.
// 20261206 CL/LH SD-768: the quiet overview's errors are resolved on a fixed date, not now() (failed from 2026-12-06 07:00).
// 20261206 CL/LH SD-768 review: mode handled (an order handled outside the import).

if ($argc < 3) {
    fwrite(STDERR, "usage: php run_monitor.php <boundary|apifail|overview> <test_db>\n");
    exit(2);
}
$mode = $argv[1];
$testDb = $argv[2];

require_once __DIR__ . '/ShopifyEnv.php';
require_once __DIR__ . '/FakeShopify.php';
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

/** An order node of the scan's query. */
function node(int $n, string $updated, array $extra = []): array
{
    return $extra + ['id' => "gid://shopify/Order/$n", 'name' => "#$n", 'createdAt' => '2026-12-02T10:00:00Z', 'processedAt' => '2026-12-02T10:00:00Z', 'updatedAt' => $updated,
        'cancelledAt' => null, 'sourceName' => 'web', 'sourceIdentifier' => null, 'tags' => []];
}

function page(array $nodes, bool $more = false): array
{
    return FakeShopify::ok(['orders' => ['nodes' => $nodes, 'pageInfo' => ['hasNextPage' => $more, 'endCursor' => $more ? 'c' . count($nodes) : null]]]);
}

/** @return array<string, array{occurrences: int, severity: string, open: bool}> by ref */
function errors(string $kind): array
{
    $out = [];
    foreach (shopify_db_rows('SELECT ref, occurrences, severity, resolved_at FROM shopify_errors WHERE kind = $1 ORDER BY id', [$kind]) as $r) {
        $out[$r['ref']] = ['occurrences' => (int)$r['occurrences'], 'severity' => $r['severity'], 'open' => $r['resolved_at'] === null];
    }
    return $out;
}

function mails(): array
{
    return array_map(fn(array $r): array => json_decode($r['payload'], true), shopify_db_rows("SELECT payload FROM shopify_jobs WHERE type = 'mail.alert' ORDER BY id"));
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
require_once ShopifyEnv::repoRoot() . '/includes/shopify/services/monitor.php';

try {
    shopify_bootstrap($testDb);
    $shopId = shopify_db_transaction(fn() => shopify_save_shop(['shop_key' => 'hml', 'domain' => 'hml-test.myshopify.com', 'afd' => 1,
        'orders_enabled' => true, 'go_live_at' => '2026-12-01 00:00:00']));
    $now = new DateTimeImmutable('2026-12-04T12:00:00Z');
    $scan = function (FakeShopify $fake, array $extra = []) use ($shopId, &$now): array {
        return shopify_monitor_counterparts($extra + ['now' => $now, 'graphql' => $fake->opts()], $shopId);
    };
    $state = fn(): array => shopify_queue_state_get('monitor.counterpart:hml');
    // go_live_at is local time, as PHP's default zone reads it
    $goLive = shopify_monitor_utc((new DateTimeImmutable('2026-12-01 00:00:00'))->getTimestamp());
    $queries = fn(FakeShopify $fake): array => array_map(fn(array $c): array => $c['body']['variables'], $fake->calls);
    switch ($mode) {
        case 'boundary':
            // order 1 is invoiced at status 4, 2 has no link, 3 an echo, 4 cancelled, 5 a link stuck at created,
            // 6 from before go-live; 7, 8 and 9 have no link; 10 was paid 15 minutes ago
            $ordre = (int)shopify_db_rows("INSERT INTO ordrer (konto_id, art, momssats, status, ordredate, valuta, valutakurs) VALUES (0, 'DO', 25, 4, CURRENT_DATE, 'DKK', 100) RETURNING id")[0]['id'];
            shopify_reserve_order_link($shopId, 'gid://shopify/Order/1', 'web', ['state' => 'invoiced', 'ordre_id' => $ordre, 'order_name' => '#1']);
            shopify_reserve_order_link($shopId, 'gid://shopify/Order/5', 'web', ['state' => 'created', 'order_name' => '#5']);
            $first = new FakeShopify([page([
                node(1, '2026-12-02T10:00:00Z'), node(3, '2026-12-02T10:30:00Z', ['sourceName' => 'saldi-pos']),
                node(4, '2026-12-02T10:40:00Z', ['cancelledAt' => '2026-12-02T10:40:00Z']), node(5, '2026-12-02T10:50:00Z'),
                node(6, '2026-12-02T10:55:00Z', ['createdAt' => '2026-11-30T10:00:00Z']), node(2, '2026-12-02T11:00:00Z'),
            ], true)]);
            $r1 = $scan($first, ['deadline' => 0.0]);
            $state1 = $state();
            $afterFirst = ['errors' => errors(SHOPIFY_MONITOR_KIND), 'mails' => count(mails())];
            // the next page repeats order 2 (it was edited meanwhile)
            $second = new FakeShopify([page([node(2, '2026-12-02T11:00:00Z'), node(7, '2026-12-02T11:00:00Z'),
                node(10, '2026-12-04T11:46:00Z', ['createdAt' => '2026-12-04T11:45:00Z', 'processedAt' => '2026-12-04T11:45:00Z'])], true),
                page([node(8, '2026-12-02T11:00:00Z'), node(9, '2026-12-03T12:00:00Z')])]);
            $r2 = $scan($second);
            $state2 = $state();
            $afterSecond = ['errors' => errors(SHOPIFY_MONITOR_KIND), 'mails' => count(mails())];
            $now = new DateTimeImmutable('2026-12-04T12:20:00Z');
            // order 10 was edited after its 30 minutes were up: read in the pass, it is not checked again from the young list
            $third = new FakeShopify([page([node(10, '2026-12-04T12:10:00Z', ['createdAt' => '2026-12-04T11:45:00Z', 'processedAt' => '2026-12-04T11:45:00Z'])])]);
            $r3 = $scan($third);
            // order 2 is imported after all, and order 5 cancelled in Shopify without its webhook
            $ordre2 = (int)shopify_db_rows("INSERT INTO ordrer (konto_id, art, momssats, status, ordredate, valuta, valutakurs) VALUES (0, 'DO', 25, 4, CURRENT_DATE, 'DKK', 100) RETURNING id")[0]['id'];
            shopify_reserve_order_link($shopId, 'gid://shopify/Order/2', 'web', ['state' => 'invoiced', 'ordre_id' => $ordre2, 'order_name' => '#2']);
            $now = new DateTimeImmutable('2026-12-04T12:40:00Z');
            $fourth = new FakeShopify([page([node(5, '2026-12-04T12:30:00Z', ['cancelledAt' => '2026-12-04T12:30:00Z'])])]);
            $r4 = $scan($fourth);
            out(['go_live' => $goLive, 'r1' => $r1, 'state1' => $state1, 'after_first' => $afterFirst, 'q1' => $queries($first),
                'r2' => $r2, 'state2' => $state2, 'after_second' => $afterSecond, 'q2' => $queries($second),
                'r3' => $r3, 'q3' => $queries($third), 'r4' => $r4, 'state4' => $state(), 'errors' => errors(SHOPIFY_MONITOR_KIND), 'mails' => mails()]);
        case 'apifail':
            $fail = fn(): array => FakeShopify::json(['errors' => 'Internal error'], 500);
            $answers = [$fail, $fail, fn(): array => FakeShopify::ok([]), $fail, $fail];
            $steps = [];
            foreach ($answers as $answer) {
                $down = new FakeShopify([]);
                $r = $scan($down, ['graphql' => $down->opts(['transport' => $answer])]);
                $steps[] = ['error' => $r['error'] ?? null, 'errors' => count(shopify_db_rows('SELECT id FROM shopify_errors')), 'mails' => count(mails()),
                    'from' => $state()['pass']['from'] ?? null, 'after' => $state()['after'] ?? null];
            }
            $scanError = errors(SHOPIFY_MONITOR_SCAN_KIND);
            $up = $scan(new FakeShopify([page([])]));
            out(['go_live' => $goLive, 'steps' => $steps, 'scan_error' => $scanError, 'up' => $up, 'resolved' => errors(SHOPIFY_MONITOR_SCAN_KIND), 'mails' => mails(), 'state' => $state()]);
        case 'stall':
            $first = new FakeShopify([page([node(2, '2026-12-02T11:00:00Z')], true)]);
            $r1 = $scan($first, ['deadline' => 0.0]);
            $afterFirst = ['errors' => errors(SHOPIFY_MONITOR_KIND), 'mails' => count(mails())];
            $sent = [];
            $shopify = function (string $url, array $headers, string $body) use (&$sent): array {
                $after = json_decode($body, true)['variables']['after'] ?? null;
                $sent[] = $after;
                return $after === 'c1' ? FakeShopify::json(['errors' => [['message' => 'Invalid cursor']]], 400)
                    : page([node(2, '2026-12-02T11:00:00Z'), node(7, '2026-12-02T11:30:00Z')]);
            };
            $steps = [];
            for ($i = 0; $i < 4; $i++) {
                $sent = [];
                $f = new FakeShopify([]);
                $r = $scan($f, ['graphql' => $f->opts(['transport' => $shopify])]);
                $steps[] = ['result' => $r, 'sent' => array_values(array_unique($sent, SORT_REGULAR)), 'page' => array_key_exists('pass', $state()) ? $state()['pass']['page'] : 'no pass',
                    'scan_error' => errors(SHOPIFY_MONITOR_SCAN_KIND)['scan']['open'] ?? null];
            }
            out(['r1' => $r1, 'after_first' => $afterFirst, 'steps' => $steps, 'state' => $state(), 'errors' => errors(SHOPIFY_MONITOR_KIND), 'go_live' => $goLive]);
        case 'pageinfo':
            $f = new FakeShopify([FakeShopify::ok(['orders' => ['nodes' => [node(2, '2026-12-02T11:00:00Z')], 'pageInfo' => ['endCursor' => null]]])]);
            $r = $scan($f);
            out(['r' => $r, 'state' => $state(), 'go_live' => $goLive]);
        case 'stale':
            $newer = ['after' => '2026-12-04T11:50:00Z', 'young' => [], 'failures' => 0, 'by' => 'newer scan'];
            $f = new FakeShopify([]);
            $r = $scan($f, ['graphql' => $f->opts(['transport' => function () use ($newer): array {
                shopify_queue_state_set('monitor.counterpart:hml', $newer);
                return page([node(2, '2026-12-02T11:00:00Z')]);
            }])]);
            out(['r' => $r, 'state' => $state(), 'newer' => $newer, 'errors' => errors(SHOPIFY_MONITOR_KIND)]);
        case 'overview':
            // an error of the day before, an info row, and an error opened after 07:00
            shopify_error_open($shopId, 'order.sku', 'gid://shopify/Order/1', "unknown SKU X\nsecond line");
            shopify_error_open($shopId, 'stock', 'activate', 'activated', 'info');
            shopify_error_open($shopId, 'order.freight', 'gid://shopify/Order/2', 'unmapped rate');
            shopify_db_rows("UPDATE shopify_errors SET first_at = '2026-12-03 12:00:00', last_at = '2026-12-03 12:00:00' WHERE kind <> 'order.freight'");
            shopify_db_rows("UPDATE shopify_errors SET first_at = '2026-12-04 08:00:00', last_at = '2026-12-04 08:00:00', resolved_at = '2026-12-04 08:00:00' WHERE kind = 'order.freight'");
            $first = shopify_monitor_overview([], '2026-12-04');
            $again = shopify_monitor_overview([], '2026-12-04');
            shopify_db_rows("INSERT INTO settings (var_name, var_grp, var_value, var_description) VALUES ('overview_email', 'shopify', 'hml@example.test', 'test')");
            $toHml = shopify_monitor_overview([], '2026-12-05');
            $earlier = shopify_monitor_overview([], '2026-12-04');
            shopify_db_rows("UPDATE shopify_errors SET resolved_at = '2026-11-01 00:00:00', last_at = '2026-11-01 00:00:00'");
            $quiet = shopify_monitor_overview([], '2026-12-06');
            out(['first' => $first, 'again' => $again, 'to_hml' => $toHml, 'earlier' => $earlier, 'quiet' => $quiet, 'mails' => mails(),
                'state' => shopify_queue_state_get(SHOPIFY_MONITOR_OVERVIEW_STATE)]);
        case 'handled':
            $summary = fn(): ?string => shopify_db_rows("SELECT message FROM shopify_errors WHERE kind = $1 AND ref = 'summary' AND resolved_at IS NULL", [SHOPIFY_MONITOR_KIND])[0]['message'] ?? null;
            $shop = shopify_db_rows('SELECT * FROM shopify_shops WHERE id = $1', [$shopId])[0];
            $r1 = $scan(new FakeShopify([page([node(2, '2026-12-02T11:00:00Z'), node(7, '2026-12-02T11:30:00Z')])]));
            // intake refused order 2 (edited before intake), and order 7's row is from before order_name was kept
            shopify_error_open($shopId, 'order.edited', 'gid://shopify/Order/2', 'order #2 was edited before intake');
            shopify_error_open($shopId, 'status.credit_note', 'gid://shopify/Order/2', 'order #2: credit note to post');
            shopify_db_rows("UPDATE shopify_errors SET correlation = correlation - 'order_name' WHERE ref = 'gid://shopify/Order/7'");
            $mark = shopify_monitor_mark_handled($shop, '#2', 'support', 'entered by hand as order 1042', false, $now);
            $afterMark = ['errors' => errors(SHOPIFY_MONITOR_KIND), 'summary' => $summary(), 'intake' => errors('order.edited'), 'credit' => errors('status.credit_note')];
            // a fulfilment puts order 2 in the next pass
            $now = new DateTimeImmutable('2026-12-04T12:20:00Z');
            $r2 = $scan(new FakeShopify([page([node(2, '2026-12-04T12:10:00Z')])]));
            $afterPass = ['errors' => errors(SHOPIFY_MONITOR_KIND), 'summary' => $summary()];
            $unknown = null;
            try {
                shopify_monitor_mark_handled($shop, '#99', 'support');
            } catch (InvalidArgumentException $e) {
                $unknown = $e->getMessage();
            }
            $undo = shopify_monitor_mark_handled($shop, 'gid://shopify/Order/2', 'support', '', true);
            $undoAgain = shopify_monitor_mark_handled($shop, 'gid://shopify/Order/2', 'support', '', true);
            $rowsAfterUndo = count(shopify_db_rows("SELECT id FROM shopify_errors WHERE ref = 'gid://shopify/Order/2' AND kind = $1", [SHOPIFY_MONITOR_KIND]));
            $now = new DateTimeImmutable('2026-12-04T12:40:00Z');
            $r3 = $scan(new FakeShopify([page([])]));
            $afterUndo = ['errors' => errors(SHOPIFY_MONITOR_KIND), 'summary' => $summary()];
            $mark7 = shopify_monitor_mark_handled($shop, '#7', 'support', "line one\nline two");
            $now = new DateTimeImmutable('2026-12-04T13:00:00Z');
            $r4 = $scan(new FakeShopify([page([node(7, '2026-12-04T12:50:00Z')])]));
            out(['r1' => $r1, 'mark' => $mark, 'after_mark' => $afterMark, 'r2' => $r2, 'after_pass' => $afterPass, 'unknown' => $unknown,
                'undo' => $undo, 'undo_again' => $undoAgain, 'rows_after_undo' => $rowsAfterUndo, 'r3' => $r3, 'after_undo' => $afterUndo, 'mark7' => $mark7, 'r4' => $r4, 'summary' => $summary(), 'handled' => shopify_monitor_handled($shopId)]);
        default:
            fwrite(STDERR, "unknown mode $mode\n");
            exit(2);
    }
} catch (Throwable $e) {
    fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n");
    exit(1);
}
