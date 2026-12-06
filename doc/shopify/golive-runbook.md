# Shopify go-live runbook (per shop)

How one HML shop moves from the old webshop integration to Saldi's Shopify integration (SD-769, K06,
K19, K60). One command does the Saldi side and keeps the checklist:

    php tools/shopify_worker.php golive --db=<tenant> --shop=<shop_key> [--dry-run] [--confirm=<step>[,<step>]] [--manifest=<ids>] [--evidence=<file>]

Run it, read the JSON line it prints, do what it asks, and run it again. Each run goes as far as it can
and stops at the first step that isn't done:

| `status` | Meaning | What to do |
|---|---|---|
| `wait` | A job is queued or running (activation, baseline, price push), or the drain window is still open | Let the worker run a pass or two, then run `golive` again |
| `confirm` | A person outside Saldi has to do something first | Do it, then run again with `--confirm=<step>` |
| `stop` | A precondition failed; the message says which | Fix it, then run again |
| `would` | Dry run only: the step that would change something | Run without `--dry-run` |
| `done` | The shop is live and the checklist is closed | Hypercare starts |

Exit codes: 0 for `done`, `wait` and `confirm`, 1 for `stop`, 2 for a usage or tenant problem. The
command holds the worker lock while it runs, so no worker pass runs at the same time.

`--dry-run` reads only: it writes nothing to Saldi and sends nothing to Shopify, and stops at the first
step that would. A step that is done is recorded with its time in the settings row
`shopify_state` / `golive:<shop_key>` and never run again; that record is the shop's K06 checklist. Pass
`--evidence=<file>` to write the result, with every step done so far and its time, to a file for the
go-live record.

## Before go-live day

- **The first shop** can only be created by a Danosoft admin session in Systemdata → Shopify. Agree who
  does it on the day.
- **The app** (`set-app`): the client secret is read from stdin and shows while it is typed, so pipe it
  in: `printf '%s\n' "$SECRET" | php tools/shopify_worker.php set-app --db=<tenant> --shop=<shop_key> --client-id=<id>`.
- **Protected customer data.** Without it Shopify refuses 10 of the 11 webhook topics (orders,
  customers, fulfilments, refunds) and only `APP_UNINSTALLED` registers. The app lives in Danosoft's
  Partner org; for a custom-distribution app Shopify grants level 1 and 2 without a review once the
  distribution method is set to custom and a new app version is released. Check each HML shop's plan: a
  third-party source says level-2 custom apps need Grow or higher.
- **The worker** must run as the web server user (`www-data`). The web server creates `temp/<db>` with
  mode 750, so a worker started as another user can't open its lock file and runs nothing. See
  `doc/shopify/drift-worker.md` for the timer.
- **Stock activation** (SD-822), after the products are seeded and linked and before the baseline; it can
  run days before: `php tools/shopify_worker.php activate --db=<tenant> --shop=<shop_key> --dry-run` (sends
  nothing, counts the pairs not stocked yet), then without `--dry-run`. The result is the shop's `stock` /
  `activate` row on the error list. Fix the items Shopify refused (their `item:<vare_id>` warnings) and run
  it again; a rerun only does what is left. A bulk run that ends FAILED, CANCELED or EXPIRED: run
  `activate` again. Activation and baseline refuse each other while one is queued or running.
  If the baseline refuses with "a zero call from stock.activate without an answer", run `activate` again;
  it sends that call first. If it keeps failing (credentials or scope), fix that. **Don't delete the
  `stock.activate_zero:<shop_key>` row by hand**: a late copy of the call could then set pairs to 0 after
  the baseline. The result file is read into memory in one go, which is fine at the measured sizes (54,000
  items plan in 7 s); revisit it if HML's catalogue grows far beyond that. More in
  `doc/shopify/drift-worker.md`.
- **Readiness**: `golive --dry-run` runs the readiness check first and lists every check.

## The steps, in order

The storefront stays closed (DTAILS) from `storefront_closed` until stock and prices are correct and the
flows are on.

1. **readiness** – every check of `shopify_golive_readiness()`. A `FAIL` stops the run. Checks Saldi and
   the Admin API can't answer are `MANUAL` with the question to ask; answer them, then
   `--confirm=readiness`. `MANUAL` never counts as passed. The checks:
   - `mapping`: the shop has an afd and a legacy slot (4/5/6) whose legacy URL is set (`grupper` API
     `box<slot>`). A shop without a legacy slot is `MANUAL`: is it on the old integration?
   - `credentials`: access token, client id and client secret are stored.
   - `worker`: the worker's heartbeat is younger than 2 minutes.
   - `support_email`, `overview_email`: the alarm and 07:00 overview recipients (settings group
     `shopify`). Unset is `MANUAL`: they fall back to `support@saldi.dk` and support's address.
   - `locations`, `brands`: every sellable lager has a location in this shop, and at least one brand
     (`ordrer.sprog`) points at it.
   - `shipping`, `payments`: none mapped (or a gateway without a Saldi payment type) fails; otherwise
     `MANUAL`, because Saldi can't see the shop's rates and gateways: does every one have a mapping? An
     unmapped one alarms on its first order.
   - `tracking`: the primary shop passes (the catalogue sends `tracked=true` with every product it
     writes); for the other shops it is `MANUAL`: Saldi links the products already there and doesn't
     change their inventory tracking.
   - `dtails_hold` (`MANUAL`): is DTAILS' hold rule active on the shop?
   - `protected_customer_data` (`MANUAL`): see above.
   - `lager_gate` (lager 10): the legacy draws of each shop still on the old integration (its legacy
     order lines of the last 30 days) must use a sellable lager this shop has a location for, or their
     sales never reach this shop's stock. If not, it fails with "all three shops must cut over on the
     same day"; when that is the plan, pass `--confirm=same_day`. A shop with no legacy lines to read, or
     an open legacy slot no Shopify shop has, makes it `MANUAL`.
2. **links** – every webshop item has a link in this shop with its product, variant and inventory item,
   or is unlisted (`listed=false`); tracking is the readiness check above. Waits while a seed
   runs; otherwise stops with the items that are missing. Run `seed` or unlist them.
3. **activate** – the stock activation (SD-822) has run with nothing refused. Queues it when no real run
   has been. A run that left refused items or ended early stops here: fix the items, run `activate`, then
   `golive` again.
4. **storefront_closed** (confirm) – DTAILS has closed the storefront. `--confirm=storefront_closed`.
5. **capture** – turns on `stock_capture_enabled`, so no stock change is lost from here on.
6. **display_cleanup** (confirm) – HML has finished the display-stock cleanup, so the baseline runs on
   cleaned data. `--confirm=display_cleanup`.
7. **baseline** (K19) – queues the stock baseline, a full absolute push. Done when `stock_baseline_at` is
   stamped, which needs every pair acknowledged. A baseline that doesn't stamp leaves its `stock` /
   `baseline` error saying what's missing, publishing stays blocked and `golive` stops here: fix it, run
   `baseline`, then `golive` again.
8. **prices** – the full price push: forgets the price acknowledgements (the old integration may have
   changed prices in Shopify), turns `prices_enabled` on and queues one price run. Done when it finished
   without refused items (`prices.rejected`). `prices_enabled` goes on with the push because the price run
   only sends for shops that have it; the storefront is still closed.
9. **publish** – turns on `stock_publish_enabled`.
10. **manifest** (confirm) – the remote operator freezes the old checkout and supplies the final-order
    manifest: the old shop's order ids still to come into Saldi. `--confirm=manifest --manifest=1001,1002`
    (`--manifest=` for none).
11. **legacy_close** – closes the slot's legacy intake and outbound under the slot's exclusive lock
    (WP15a), and admits the manifest orders for 30 minutes (the drain exception). The time is recorded as
    `closed_at`.
12. **drain** – every manifest order is posted in Saldi (an order in the shop's afd at status 3 or
    more). While the 30 minutes run it waits; after that it stops with the orders still missing. Post or
    reconcile them by hand, then `--confirm=drain`; the run records them as reconciled. When the drain is
    done before its 30 minutes are up, the window is ended there, so the old intake admits nothing more.
13. **flows** – registers or reconciles the webhooks at the stored base URL (refused when this install's
    webhook endpoint serves another tenant), then sets `orders_enabled`, `customers_enabled`,
    `store_orders_enabled` and `go_live_at` in one transaction. A topic Shopify refuses stops it, usually
    for missing protected customer data access.
14. **storefront_reopened** (confirm) – only now DTAILS reopens the storefront.
    `--confirm=storefront_reopened` closes the checklist.

The old and the new intake never run at the same time for one shop: Shopify orders are turned on only
after the legacy slot is closed and drained.

## Hypercare: two weeks per shop

- The counterpart scan runs every 15 minutes (`monitor.counterpart`); look at `status` and the
  `order.counterpart` rows.
- The error list is reviewed twice a day.
- The nightly drift report (`stock.reconcile` at 02:00) is read every morning.
- The 07:00 overview goes to HML (`overview_email`).
- The move list is checked with the stores every day.

## Rollback

Turn the shop's flags off (`orders_enabled`, `customers_enabled`, `store_orders_enabled`, then
`stock_publish_enabled` and `prices_enabled`). Legacy intake is never reopened automatically once
Shopify orders have started: reopening the slot (`shopify_legacy:<slot>` / `intake_enabled`) is a
decision for Lui and HML, made after checking which Shopify orders are already in Saldi, so no order is
taken twice.

## After the last shop: the virtual lager (K60)

Once the last old shop has closed and drained:

    php tools/shopify_worker.php virtual-lager --db=<tenant>

It passes only when the virtual lager (settings `shopify` / `virtual_lager`) has the role `ingen`, no
location in any shop, and every stock row at zero. It lists each row that isn't zero; HML empties them
through the normal inventory workflows, and you run it again.

## Sandbox checks

`tests/shopify/support/sandbox/K06.php`, `K19.php` and `K60.php` check the same on the server that hosts
the sandbox tenant (see `tests/shopify/support/sandbox/run.php`).
