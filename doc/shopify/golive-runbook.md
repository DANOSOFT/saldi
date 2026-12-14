# Shopify go-live runbook (per shop)

How one HML shop moves from the old webshop integration to Saldi's Shopify integration (SD-769, K06,
K19, K60). One command does the Saldi side and keeps the checklist:

    php tools/shopify_worker.php golive --db=<tenant> --shop=<shop_key> [--dry-run] [--confirm=<step>[,<step>]] [--manifest=<ids>] [--evidence=<file>]

Run it, read the JSON line it prints, do what it asks, and run it again. Each run goes as far as it can
and stops at the first step that isn't done:

| `status` | Meaning | What to do |
|---|---|---|
| `wait` | A job is queued or running (activation, baseline, price push), the drain window is still open, or the last stock changes still have to reach Shopify | Let the worker run a pass or two, then run `golive` again |
| `confirm` | A person outside Saldi has to do something first | Do it, then run again with `--confirm=<step>` |
| `stop` | A precondition failed; the message says which | Fix it, then run again |
| `would` | Dry run only: the step that would change something | Run without `--dry-run` |
| `done` | The shop is live and the checklist is closed | Hypercare starts |

Exit codes: 0 for `done`, `wait` and `confirm`, 1 for `stop`, 2 for a usage or tenant problem. The
command holds the worker lock while it runs, so no worker pass runs at the same time.

`--dry-run` reads only: it writes nothing to the database, sends nothing to Shopify, takes no lock and
writes no evidence file (`--evidence` is ignored), and stops at the first step that would. Saldi's own
query log may still record the reads. A step that is done is recorded with its time in the settings row
`shopify_state` / `golive:<shop_key>` and never run again; that record is the shop's K06 checklist. Pass
`--evidence=<file>` to write the result, with every step done so far and its time, to a file for the
go-live record.

## Before go-live day

- **The first shop** can only be created by a Danosoft admin session in Systemdata → Shopify. Agree who
  does it on the day.
- **The app** (`set-app`): the client secret is read from stdin and shows while it is typed, so pipe it
  in: `printf '%s' "$SECRET" | php tools/shopify_worker.php set-app --db=<tenant> --shop=<shop_key> --client-id=<id>`.
  `set-app` refuses a secret with a backslash or a space in it (exit 2): a `\n` stored as two characters
  would fail every Shopify signature.
- **Protected customer data.** Without it Shopify refuses 10 of the 11 webhook topics (orders,
  customers, fulfilments, refunds) and only `APP_UNINSTALLED` registers. The app lives in Danosoft's
  Partner org; for a custom-distribution app Shopify grants level 1 and 2 without a review once the
  distribution method is set to custom and a new app version is released. Check each HML shop's plan: a
  third-party source says level-2 custom apps need Grow or higher.
- **The worker** must run as the web server user (`www-data`). The web server creates `temp/<db>` with
  mode 750, so a worker started as another user can't open its lock file and runs nothing. See
  `doc/shopify/drift-worker.md` for the timer.
- **Stock activation** (SD-822), after the products are seeded and linked and before the baseline. Before
  go-live day only the preview: `php tools/shopify_worker.php activate --db=<tenant> --shop=<shop_key>
  --dry-run` (sends nothing, counts the pairs not stocked yet). The real run zeroes and stocks pairs in
  Shopify, so it runs on go-live day once DTAILS has closed the storefront: `golive` queues it then, or run
  the same command without `--dry-run` yourself. The result is the shop's `stock` /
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
   - `locations`: every sellable lager has a location in this shop.
   - `brands`: none fails; otherwise `MANUAL`: is the listed brand (`ordrer.sprog`) every brand the shop
     sells?
   - `shipping`, `payments`: none mapped (or a gateway without a Saldi payment type) fails; otherwise
     `MANUAL`, because Saldi can't see the shop's rates and gateways: does every one have a mapping? An
     unmapped one alarms on its first order.
   - `webhooks`: the webhook base URL is stored (`register-webhooks --base-url=https://...` once) and this
     install's webhook endpoint serves this tenant (`SALDI_SHOPIFY_DB` or `includes/shopify/.ht_shopify_db`).
     Checked here, so a wrong endpoint stops the run before the old intake is closed; `flows` checks it again.
     A match is still `MANUAL`: the web server's environment (`SALDI_SHOPIFY_DB` in its PHP-FPM pool) can
     differ from the command's, so check the web server reads this tenant too.
   - `tracking` (`MANUAL`): is inventory tracking on for every linked variant? Saldi doesn't read it back:
     the catalogue turns it on for what it writes to the primary shop, the other shops link products that
     are already there, and anyone can turn it off in Shopify.
   - `dtails_hold` (`MANUAL`): is DTAILS' hold rule active on the shop?
   - `protected_customer_data` (`MANUAL`): see above.
   - `lager_gate` (lager 10): the legacy draws of each shop still on the old integration (its legacy
     order lines of the last 30 days) must use a sellable lager this shop has a location for, or their
     sales never reach this shop's stock. If not, it fails with "all three shops must cut over on the
     same day"; when that is the plan, pass `--confirm=same_day`. When the lines all show mapped sellable
     lagre it is still `MANUAL` (they show where the draws went, not where the live `rest_api.php` sends
     the next one), as it is for a shop with no legacy lines or an open legacy slot no Shopify shop has.
     Descriptive lines (`vare_id` 0 or `antal` 0, which `rest_api.php` writes for texts) draw no stock and
     don't count.
     The virtual lager never counts as sellable here.
2. **links** – every webshop item has a link in this shop with its product, variant and inventory item,
   or is unlisted (`listed=false`); tracking is the readiness check above. Waits while a seed
   runs; otherwise stops with the items that are missing. Run `seed` or unlist them.
3. **storefront_closed** (confirm) – DTAILS has closed the storefront, before `golive` writes anything to
   Shopify. `--confirm=storefront_closed`.
4. **activate** – the stock activation (SD-822) has run with nothing refused. Queues it when no real run
   has been. A run that left refused items or ended early stops here: fix the items, run `activate`, then
   `golive` again.
5. **capture** – turns on `stock_capture_enabled`, so no stock change is lost from here on.
6. **display_cleanup** (confirm) – HML has finished the display-stock cleanup, so the baseline runs on
   cleaned data. `--confirm=display_cleanup`. While a baseline queued before the confirmation is still
   queued or running it waits; a stamp (`stock_baseline_at`) already there stops it: clear it, with
   publishing off. The last job id at the confirmation is recorded; a confirmation recorded without it is
   asked for again, as long as the baseline step has not run.
7. **baseline** (K19) – queues the stock baseline, a full absolute push. Done when `stock_baseline_at` is
   stamped, which needs every pair acknowledged. A baseline that doesn't stamp leaves its `stock` /
   `baseline` error saying what's missing, publishing stays blocked and `golive` stops here: fix it, run
   `baseline`, then `golive` again. The stamp counts only when a baseline job queued after the
   display-cleanup confirmation (a higher job id) has finished, and the stamp is not older than the
   confirmation; otherwise it stops: clear `stock_baseline_at`, with publishing off, so a new baseline runs
   on the cleaned data.
8. **prices** – the full price push: forgets the price acknowledgements (the old integration may have
   changed prices in Shopify), turns `prices_enabled` on and queues one price run. Done when it finished
   without refused items (`prices.rejected`). `prices_enabled` goes on with the push because the price run
   only sends for shops that have it; the storefront is still closed. If the push fails or Shopify refuses
   prices, `prices_enabled` goes off again and the run stops; running it again pushes again.
9. **publish** – turns on `stock_publish_enabled`.
10. **manifest** (confirm) – the remote operator freezes the old checkout and supplies the final-order
    manifest: the old shop's order ids still to come into Saldi. `--confirm=manifest --manifest=1001,1002`
    (`--manifest=` for none; ids as the old shop sends them, without leading zeros). A shop without a legacy slot is never assumed to have no old integration:
    set its slot, or confirm that it never had one with `--confirm=no_legacy`. The step records the slot; a
    manifest recorded without it is asked for again before anything is closed. If `legacy_close` already ran
    after such a manifest (or the slot is closed with a drain window although the step isn't recorded), `flows` stops: check the closed slot and the drain by hand, then remove
    `manifest` and the steps after it from `shopify_state` / `golive:<shop_key>` and run again.
11. **legacy_close** – closes the slot's legacy intake and outbound under the slot's exclusive lock
    (WP15a), and admits the manifest orders for 30 minutes (the drain exception). The time is recorded as
    `closed_at`. A run that closed the slot and stopped before recording the step keeps that first window
    when it runs again.
12. **drain** – every manifest order is posted in Saldi (a sales order, not a credit note, in the shop's
    afd at status 3 or more). While the 30 minutes run it waits; after that it stops with the orders still
    missing. Post or reconcile them by hand, then `--confirm=drain` (taken only once the window has
    passed); the run records them as reconciled. The legacy slot must stay the one recorded at the manifest
    step until the shop is live. When the drain looks done, `golive` takes the slot's exclusive lock, so a
    legacy import still running finishes first, and reads the manifest orders again under that lock: an
    order that no longer counts as posted keeps it waiting (window open) or stopping (window passed, no
    `--confirm=drain`). When nothing is missing it ends the window if it is still open, so the old intake
    admits nothing more.
13. **flows** – checks the legacy slot is still closed (and still set), registers or reconciles the
    webhooks at the stored base URL (refused when this install's webhook endpoint serves another tenant),
    then sets `orders_enabled`, `customers_enabled`, `store_orders_enabled` and `go_live_at` in one
    transaction. That transaction runs under the legacy slot's exclusive lock (the one every legacy switch
    change and admitted request takes), reads the slot again, locked, and stops without starting Shopify
    orders if it moved or the old intake opened while the webhooks were registered. A topic Shopify refuses
    stops it, usually for missing protected customer data access.
14. **storefront_reopened** (confirm) – first waits until the last stock changes are in Shopify: the final
    legacy orders changed stock, and no worker pass ran while `golive` held the lock. It waits while
    anything is captured and not drained (`shopify_stock_dirty`), or the shop's dirty set or pending call is
    not empty; let the worker run a pass or two (an item with an open move barrier can take up to 30
    minutes). It stops while a stock push Shopify refused is open (`stock` / `item:<vare_id>` or
    `inventorySetQuantities` on the error list): Shopify may still show the old quantity. Fix and resolve it
    first, then run a stock check (`php tools/shopify_worker.php reconcile --db=<tenant> --shop=<shop_key>`;
    the scheduled one every 15 minutes also counts): resolving the error sends nothing again, so `golive`
    waits for a stock check queued after the refusal to finish, and for what it marks to be pushed. Only
    then ask DTAILS to reopen the storefront. `--confirm=storefront_reopened` closes the
    checklist.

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
location in any shop, and every stock row at zero. It lists each row that isn't zero, one by one (a +2 and
a -2 of the same item are two rows to clear); HML empties them
through the normal inventory workflows, and you run it again.

## Sandbox checks

`tests/shopify/support/sandbox/K06.php`, `K19.php` and `K60.php` check the same on the server that hosts
the sandbox tenant (see `tests/shopify/support/sandbox/run.php`).
