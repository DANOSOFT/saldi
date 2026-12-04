# Shopify integration: interface sheet

Signatures that cross from one work package to another. Don't change one after it merges without approval, and add new cross-lane signatures here.

## Move barriers (WP06 → WP09, WP10)

`includes/shopify/services/stock.php`. A stock push skips an item while its web order's fulfilment moves are pending.

```php
shopify_barrier_open(int $shopId, int $ordreId, array $vareIds): int
shopify_barrier_release(int $shopId, int $ordreId): int
shopify_barrier_expire(int $shopId, ?int $ordreId = null): array // list<array{shop_id: int, ordre_id: int, vare_ids: list<int>}>
shopify_barrier_deferred(int $shopId, array $vareIds): array     // list<int>
```

`$ordreId` is `ordrer.id`.

| Function | Called by | Contract |
|---|---|---|
| `shopify_barrier_open` | WP09, in the order's creation transaction | Runs in the caller's transaction: never begins or commits one and never calls Shopify, so the rows commit or roll back with the order. Idempotent per (shop, order, item): calling it again after a crash creates no second barrier and doesn't throw. `$vareIds` holds the line items, the set components and the set itself. Returns how many were opened. |
| `shopify_barrier_release` | WP10, after the moves | The order's open barriers become `released`. WP09 never releases. Returns how many. |
| `shopify_barrier_expire` with an order id | WP10, after the 3rd failed move | The order's open barriers become `abandoned`. WP10 counts failed moves on its job. |
| `shopify_barrier_expire` without an order id | The sweep, which L10b schedules, per shop | The shop's open barriers past `expires_at` (30 minutes) become `abandoned`. |
| `shopify_barrier_deferred` | The stock push (WP06) | Which of the given items to skip, by exact item: the push asks about a set together with its components. A barrier past `expires_at` no longer defers, also before the sweep has run. |

`shopify_barrier_expire` returns what it just abandoned, one entry per order, and each barrier only once. L10b raises one alarm per order from it, naming the shop, order and items, and keeps the allocation on the move list; it doesn't read the rows back, so a resolved alarm stays resolved. Release and expire mark the items and every set above them in `shopify_stock_dirty` when a shop has `stock_capture_enabled`, so the next push publishes them.

## Split-set lager (WP06, WP07 → WP09)

`includes/shopify/services/allocation.php`, and the checked version in `services/stock.php`. Availability and allocation resolve the lager split sets go on the same way.

```php
shopify_split_set_lager(?int $setting, array $locations): int
shopify_split_set_lager_checked(?int $setting, array $locations): int
```

Returns the setting when it's a sellable lager, else the first sellable lager by priority, and throws when there is none. WP09 (S09b) calls it with the rows from `shopify_availability_lagre()`, so the virtual lager is left out, and passes the result to `shopify_allocate_order()`, which keeps its strict int parameter and keeps refusing 0.

`shopify_split_set_lager_checked()` does the same and needs a database: while `split_set_lager` is set and another lager is used, a warning naming both stays open on the error list (`kind` `config`, `ref` `split_set_lager`), and it's resolved once they match or the setting is unset. The stock jobs call it once per run and pass the setting on to `shopify_availability()`, which stays pure. WP09 calls it per order.

## Stock push (WP06-2 → WP06-3, WP13)

`includes/shopify/services/stock.php`. The worker's `stock` producer drains `shopify_stock_dirty`; the `stock.push` job sends absolute available quantities to one shop.

```php
shopify_stock_drain_dirty(array $rt, int $limit = 500): array // array{drained: int, queued: int}
shopify_stock_push(array $rt, array $job, float $deadline): array // array{outcome: 'done'|'yield', sent?: int, gate?: string}
shopify_stock_display(array $rt, array $job, float $deadline): array
shopify_stock_reconcile(array $rt, array $job, float $deadline): array
shopify_stock_start_baseline(array $rt, int $shopId): int // the job's id
shopify_stock_baseline(array $rt, array $job, float $deadline): array
shopify_stock_remap(array $rt, int $shopId, int $lager, ?string $newLocationGid = null): int // pairs zeroed
shopify_stock_start_activate(array $rt, int $shopId, bool $dryRun): array // array{id: int, created: bool, state: string}
shopify_stock_activate_all(array $rt, array $job, float $deadline): array // the stock.activate job
```

| Queue state key | Holds | Rule for every writer |
|---|---|---|
| `stock.dirty:<shop_key>` | `vare_id => mark`, the transaction id of the last drain that saw the item | The drain sets marks for every shop with `stock_capture_enabled`. A push removes an item only while its mark is the one it read, so an item marked again during a call is sent again. A push whose remaining items all wait for a move barrier yields for 60 seconds. |
| `stock.display:<shop_key>` | The same marks, for `stock.display` | Set with `stock.dirty` by `shopify_stock_mark()`. The job removes an item only while its mark is the one it read. |
| `stock.pending:<shop_key>` | The shop's one unresolved `inventorySetQuantities` call: `vars` (the `key` and the `input` as sent), `rows`, `marks`, `watch` (the items and set components a barrier holds it for), `read_at` | Written only when empty, before the call. Resent byte for byte with the same key until Shopify answers. Cleared with the `shopify_stock_state` update after an answer, or without one after a refusal, whose key is then not used again. |
| `stock.activate_zero:<shop_key>` | `stock.activate`'s one unanswered zero call: `key` and `quantities` as sent | Written before the call, cleared once Shopify answers (a refusal counts). A failed pass or a dead job leaves it: the next attempt, or the next real `stock.activate`, sends it first under the same key, and the baseline refuses while it is set. If it keeps failing for good (credentials, scope), fix the cause and run `activate` again; dropping the row would let a late copy of the call land after the baseline. |

A stored call with an item behind an open barrier isn't sent: it may be its first send, with a quantity read before the barrier opened. It waits with its key and input, and as a shop has one pending call, the shop's other items wait with it until no barrier is open on its items. Each barrier lasts at most 30 minutes, but orders that overlap can stretch the wait. It takes a call with no answer and a barrier on one of its items.

The drain also queues a push for a shop whose state holds a call or marks and has no active job, so a job that went dead doesn't strand them. `shopify_upsert_product_link()` marks an item when a listed link gets its inventory item. `shopify_save_shop()` refuses `stock_publish_enabled` without `stock_capture_enabled`.

`stock.baseline` and `shopify_stock_remap()` send through the same `stock.pending:<shop_key>` slot, so a shop never has two unresolved stock calls. `stock.reconcile` sends no stock call: it deletes the drifted pair's `shopify_stock_state` row and marks the item, and the push corrects it. `shopify_stock_state.acknowledged_at` is the time the quantities were read, and a row counts only while it is not older than the item's product link.

## Sets, display stock, baseline and remap (WP06-3 → WP15)

| What | Rule |
|---|---|
| A set | `samlevare` on, a bill of materials and no set inside it. Dirtied by its components through the triggers. Waits for a barrier on itself or on any component. A set that breaks the rule is sent as 0 at every mapped lager with a warning on `set:<vare_id>`, resolved once it publishes again. It doesn't keep a baseline from stamping once its 0 is acknowledged (Å32). A refused item warns on `item:<vare_id>`, resolved once Shopify acknowledges it. |
| `saldi.udstillet` | Variant metafield, type `json`: the sorted names of the Shopify locations the item stands at, `[]` once it left, none if it never stood anywhere. The display lager itself is sent as 0. A display lager with no location in a shop isn't sent, gives no warning and doesn't block a baseline. |
| `stock.reconcile` | Slot `stock.reconcile` every 15 minutes (no second one while one is queued or running), or `php tools/shopify_worker.php reconcile`, for a shop that publishes. Leaves an item alone while it's marked or behind a barrier, and a pair acknowledged after the read started. A pair that differs while Shopify has stock `committed` there (an unpaid order Saldi doesn't count yet) is deferred and named, not corrected. Callers hold the worker lock: the checks run before the correcting transaction. Its report is one warning, `kind` `stock`, `ref` `reconcile`, resolved by the first clean run an hour after its last finding. A bulk start Shopify refuses ends the job: quietly while the app's other bulk reads fill the limit, else on that warning. |
| Baseline | `php tools/shopify_worker.php baseline`. Needs capture on, publishing off and no stamp, else `ShopifyConfigError`. Bypasses the publish gate; `stock.push` and `stock.display` stay gated on the stamp. Stamps `stock_baseline_at` only when every pair has an acknowledgement of Saldi's quantity, or its item is marked or dirty again. Otherwise one error, `kind` `stock`, `ref` `baseline`, says what's missing and it can be run again. WP15's runbook still sets `stock_publish_enabled` itself afterwards. Run `activate` first: a pair Shopify doesn't stock yet costs about 1 s here, as the push activates it before sending. |
| Activation (SD-822) | `php tools/shopify_worker.php activate --db=<tenant> --shop=<shop_key> [--dry-run]`, before the baseline and after the products exist and are linked; refused once the shop has a baseline, and while a baseline is queued or running (a baseline isn't started while a real activation is, as the zeroing would undo what it acknowledges). One `stock.activate` job (a dry run is its own job): a bulk read of the shop's levels, then every pair the push will send (`shopify_stock_plan()`: mapped sellable and display lagre) that Shopify doesn't stock is set to 0 (`inventorySetQuantities`, 250 pairs a call) and stocked with one bulk mutation (`inventoryBulkToggleActivation`, a line per item). The 0 comes first because stocking a pair shows a quantity set while it wasn't stocked (dev store, 2026-11-12); a pair stocked by hand between the read and the 0, or before a stored zero call is sent again, would be set to 0 too. It forgets the acknowledgements of the pairs it stocks from before its read. Rerun safe: a stocked pair is left alone. A bulk mutation that ends FAILED, CANCELED or EXPIRED is read from its `partialDataUrl` when Shopify gives one (SD-826): the lines it ran are reported as for a finished run, the rest count as never reached, and the report is a warning that says to run activate again; without the file, or when it is gone (4xx), it is one warning; a last line cut off counts as not reached. `--dry-run` only counts: it sends nothing to Shopify and writes only error-list rows (its own, and the warnings `shopify_stock_plan()` keeps). The outcome is one row, `kind` `stock`, `ref` `activate` (info, or warning when items were refused or the run failed); a refused item warns on `item:<vare_id>` and keeps the baseline from stamping until it is fixed. An item linked later is stocked by its first push. |
| Remap | `php tools/shopify_worker.php remap`, which holds the worker lock. Zeroes the lager's location for every listed item, then in one transaction forgets the lager's acknowledgements, moves or removes the mapping and marks the items. `$newLocationGid` keeps the mapping change in that transaction: a separate `shopify_save_map()` would leave a gap in which the push finds no location and drops the marks. Don't change a live mapping with `shopify_save_map()`. |
