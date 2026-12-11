# Shopify worker: operations

The Shopify module does every Shopify effect as a job in `shopify_jobs`. One worker pass per
minute per tenant claims and runs them (`tools/shopify_worker.php`, WP02, SD-737).

## What a pass does

1. Returns jobs whose lease expired (a crashed pass) to the queue.
2. Inserts the due scheduled slots: price window, counterpart scan and the stock check every 15
   minutes, webhook health hourly, overview at 07:00 and purge at 07:15 Copenhagen time. Only for
   shops whose flow is enabled, and only for job types that have a handler. While a stock check is
   still queued or running, no second one is added beside it; the next pass inside the current
   15-minute slot adds it once the first has ended.
3. Runs the producers: webhook event promotion (ORDERS_PAID first), then the stock-dirty drain.
4. Claims jobs by priority (lower first) until 50 seconds are spent.

A failed job is retried after 1, 5 and 15 minutes, then hourly, and is `dead` after 52
attempts (about 48 hours). A handler that runs out of time yields with a checkpoint and
continues on the next pass. Each pass writes `temp/<db>/.ht_shopify_worker.heartbeat`, which
the login watchdog reads.

## Running it

    php tools/shopify_worker.php run --db=<tenant> --max-seconds=50

Exit 0 also when another pass for the tenant is still running (the flock on
`temp/<db>/.ht_shopify_worker.lock` is taken). Exit 3: the lock file cannot be opened, nothing
ran. Exit 4: the Shopify schema is not installed on the tenant.

Development: `SALDI_SHOPIFY_DB=<test tenant> docker compose --profile shopify up shopify-worker`,
or `tools/shopify_worker_loop.sh <tenant>` on the host.

Production: the systemd templates in `doc/shopify/systemd/`, one timer per tenant:

    systemctl enable --now shopify-worker@<tenant>.timer

## Before go-live: stock every item at its locations

The whole switch of a shop, activation included, is `golive` (doc/shopify/golive-runbook.md).

Once a shop's products exist and are linked, and before its stock baseline, stock every item
at the shop's mapped locations in one bulk run (SD-822), so the baseline only sets quantities:

    php tools/shopify_worker.php activate --db=<tenant> --shop=<shop_key> --dry-run
    php tools/shopify_worker.php activate --db=<tenant> --shop=<shop_key>

Both queue a `stock.activate` job that the worker runs over a few passes. The result is the
shop's `stock` / `activate` row on the error list: the dry run's count, or how many pairs were
stocked and how many items Shopify refused. Fix the refused items (their `item:<vare_id>`
warnings) and run it again; it only does what is left. If Shopify's bulk run ends early (FAILED,
CANCELED or EXPIRED), the row says so: the items it reached are counted and reported as usual
from Shopify's partial result (SD-826), and the rest are counted as never reached. Run it again for
those. The rows to look at:

    SELECT severity, message, last_at FROM shopify_errors WHERE kind = 'stock' AND (ref = 'activate' OR ref LIKE 'item:%') AND resolved_at IS NULL ORDER BY last_at DESC;

## The stock check (every 15 minutes)

`stock.reconcile` runs for each shop that publishes stock, from its baseline on. It bulk-reads
Shopify's levels, compares them with what the push would send, and on a difference forgets the
pair's acknowledgement and marks the item, so the normal push corrects it. It never writes to
Shopify itself and never changes Saldi. Its report is one row, `kind` `stock`, `ref` `reconcile`:
the pairs it found differing, or that its read ended without a file. A clean check resolves it
once the last finding is more than an hour old, so a drift that keeps coming back stays one row
and alarms at most hourly. If Shopify refuses to start the bulk read because the app's other bulk reads fill its
limit, the check is skipped until the next slot. Any other refusal, such as an app without bulk
operations access, is that same row (its occurrences count up, the alarm at most hourly), and the
job ends done instead of being retried.

    SELECT severity, occurrences, message, last_at FROM shopify_errors WHERE kind = 'stock' AND ref = 'reconcile' AND resolved_at IS NULL;

## Orders without a Saldi invoice (NF-3) and the 07:00 overview

Every 15 minutes `monitor.counterpart` reads each shop's paid web orders updated since its last pass
(up to 5 minutes ago; a shop's first pass starts at `go_live_at`, at most 7 days back) and checks
that each has an invoiced order link with its Saldi order at status 4 (SD-768). Echoes of Saldi's
own store orders, cancelled orders and orders from before `go_live_at` are skipped; an order paid
less than 30 minutes ago is checked once its 30 minutes are up. A missing order is an `info` row
`order.counterpart` / `<order GID>`; while any is open, the shop's `order.counterpart` / `summary`
row alarms support at most hourly. Once the order is imported (e.g. replayed) or cancelled, a later
scan resolves its row. A scan that can't read Shopify keeps its pass; the third failure in a row
opens `monitor.counterpart` / `scan`.

At 07:00 Copenhagen `monitor.overview` mails the open errors and those seen since 07:00 the day
before (not `info` rows) to `overview_email` (settings group `shopify`; `support_email` until HML names its
recipients), only when there are any.

    php tools/shopify_worker.php status --db=<tenant>

prints each shop's scan cursor, its orders marked handled outside the import, and the last overview.

### An order handled outside the import

When an order will never get its link, e.g. intake refused it (edited or refunded before intake) and
staff entered it by hand in Saldi, mark it once the Saldi side is done. Marking resolves its
counterpart row and intake's or the import's refusal of it, takes it out of the summary and the
07:00 overview at once, and the scan opens no row for it again, even when a later Shopify update (a
fulfilment, a tag) reads it in another pass. Intake's warnings about the order (e.g. `order.shortage`)
and its credit-note rows stay open. Resolving the rows in SQL does not stick; use the command.

    php tools/shopify_worker.php counterpart-handled --db=<tenant> --shop=<shop_key> --order='#HML1042' --by=<who> --note='entered by hand as order 1234'

`--order` takes the order's name as the alarm shows it or its GID. Only an order the scan has reported,
or one intake refused, can be marked; any other is refused. An order refunded in full before intake is
never read by the scan, so mark it by the GID on its `order.edited` row. `--undo` (with the same
`--order` and `--by`) removes the mark and reopens the rows the mark resolved, unless the order has since
been invoiced or was cancelled in Shopify. `status` lists the marks.

## Open facts for ssl3 (December)

PHP CLI path, the web user that owns `temp/`, and permission to install the timer. The
templates assume `/usr/bin/php`, `/var/www/html/saldi` and `www-data`.

## Looking at the queue

    SELECT state, type, count(*) FROM shopify_jobs GROUP BY 1, 2 ORDER BY 1, 2;
    SELECT id, type, dedupe_key, attempts, next_run_at, last_error FROM shopify_jobs WHERE state = 'dead' ORDER BY id DESC LIMIT 20;
