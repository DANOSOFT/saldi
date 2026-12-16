<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/shopify/services/goLive.php --- ver 5.1.1 --- 2026.12.08
// LICENSE
//
// This program is free software. You can redistribute it and / or
// modify it under the terms of the GNU General Public License (GPL)
// which is published by The Free Software Foundation; either in version 2
// of this license or later version of your choice.
// However, respect the following:
//
// It is forbidden to use this program in competition with Saldi.DK ApS
// or other proprietor of the program without prior written agreement.
//
// The program is published with the hope that it will be beneficial,
// but WITHOUT ANY KIND OF CLAIM OR WARRANTY. See
// GNU General Public License for more details.
//
// Copyright (c) 2026 Danosoft ApS
// ----------------------------------------------------------------------
// Go-live tooling (WP15-2, K06, K19, K60): the readiness check of a shop, the resumable go-live run
// that switches it from the old webshop integration to Shopify, and the virtual lager's status after
// the last old shop has closed. The operator's runbook is doc/shopify/golive-runbook.md.
//
// shopify_golive() walks SHOPIFY_GOLIVE_STEPS in order and stops at the first step that isn't done:
// it waits for a queued job (activation, baseline, price push), waits for a person outside Saldi
// (a confirm gate, passed with confirm=<step>), or stops on a failed precondition with its message.
// Each step it finishes is recorded with its time in the durable state golive:<shop_key> (settings
// group shopify_state), so the next run goes on where this one stopped; that record is also the
// shop's K06 checklist. It reuses what exists: shopify_stock_start_activate(), shopify_stock_start_baseline(),
// the price.window job, shopify_legacy_cutover() and shopify_register_webhooks(). A dry run reads
// only and stops at the first step that would change something.
//
// 20261206 CL/LH SD-769: created (the POS part of the counterpart scan follows separately).
// 20261206 CL/LH SD-769 review: the lager gate per afd and for open slots no shop has; tracking and map completeness are MANUAL.
//                An activation or baseline that isn't clean stops instead of being queued again, and a drain done early ends its window.
// 20261206 CL/LH SD-769 review (Sol): no shop goes live without a closed slot or --confirm=no_legacy, and the drain ends under the slot lock.
//                Closing again keeps the first window, the storefront closes before the activation, and an old baseline stamp stops it.
//                Prices go off again when the full push fails, a dry run writes no file, and K60 lists every nonzero row.
// 20261206 CL/LH SD-769 review (Sol 2): the slot is pinned at the manifest step and --confirm=drain counts only after the window.
//                The baseline job must come after the cleanup, closed_at is stored with the switches, and credits and padded ids never count.
// 20261208 CL/LH SD-769 review (r3): the storefront reopens only once the last stock changes are in Shopify.
//                The drain decides under the slot lock, and the flows transaction checks the slot pin.
//                The cleanup gate holds while a baseline is queued or stamped, and a stamp counts only from a job after it.
//                A manifest without its slot is done again, readiness checks the webhook endpoint, and descriptive legacy lines draw no stock.

require_once __DIR__ . '/../coexistence.php';
require_once __DIR__ . '/../events.php';
require_once __DIR__ . '/../worker.php';
require_once __DIR__ . '/stock.php';
require_once __DIR__ . '/catalogue.php';

/** The go-live steps in the runbook's order (SD-769); the ones in SHOPIFY_GOLIVE_GATES wait for a person. */
const SHOPIFY_GOLIVE_STEPS = array(
	'readiness', 'links', 'storefront_closed', 'activate', 'capture', 'display_cleanup', 'baseline',
	'prices', 'publish', 'manifest', 'legacy_close', 'drain', 'flows', 'storefront_reopened',
);

/** Confirm gates: what the person outside Saldi has to have done before confirm=<step> passes it. */
const SHOPIFY_GOLIVE_GATES = array(
	'storefront_closed' => 'DTAILS has closed the storefront; it stays closed until Saldi has set stock and prices',
	'display_cleanup' => "HML has finished the display-stock cleanup, so the baseline is set on cleaned data",
	'manifest' => 'the remote operator has frozen the old checkout and supplied the final-order manifest (manifest=<shop order ids>)',
	'no_legacy' => 'it is confirmed that this shop has no old webshop integration to close (it has no legacy slot)',
	'storefront_reopened' => 'DTAILS has reopened the storefront',
);

/** The drain exception after the legacy slot closes: orders in the manifest are still admitted this long. */
const SHOPIFY_GOLIVE_DRAIN_SECONDS = 1800;

/** Readiness: the worker heartbeat must be younger than this. */
const SHOPIFY_GOLIVE_HEARTBEAT_MAX_AGE = 120;

/** Readiness: how far back the legacy draws are read for the lager gate. */
const SHOPIFY_GOLIVE_LEGACY_DAYS = 30;

/**
 * Every readiness check of a shop (SD-769). A check is PASS, FAIL or MANUAL; MANUAL is a check Saldi
 * and the Shopify Admin API can't answer, with the question to ask, and never counts as passed. The
 * overall status is FAIL when any check fails, else MANUAL when any is manual, else PASS.
 *
 * @param array{db?: string, now?: int, heartbeat_file?: string} $ctx
 * @return array{shop_id: int, shop: string|null, status: 'PASS'|'FAIL'|'MANUAL', checks: list<array{id: string, status: 'PASS'|'FAIL'|'MANUAL', detail: string}>}
 */
function shopify_golive_readiness(array $ctx, int $shopId): array {
	$shop = shopify_db_rows('SELECT * FROM shopify_shops WHERE id = $1', array($shopId))[0] ?? null;
	$checks = array();
	$add = function (string $id, string $status, string $detail) use (&$checks): void {
		$checks[] = array('id' => $id, 'status' => $status, 'detail' => $detail);
	};
	if ($shop === null) {
		$add('shop', 'FAIL', "shop $shopId is unknown");
		return array('shop_id' => $shopId, 'shop' => null, 'status' => 'FAIL', 'checks' => $checks);
	}
	$key = (string)$shop['shop_key'];

	// shop, afd and legacy slot
	$slot = $shop['legacy_slot'] === null ? null : (int)$shop['legacy_slot'];
	if ($shop['afd'] === null) {
		$add('mapping', 'FAIL', "shop $key has no afd");
	} elseif ($slot === null) {
		$add('mapping', 'MANUAL', "shop $key (afd {$shop['afd']}) has no legacy slot. Is it on the old webshop integration? If so, set its legacy slot (4, 5 or 6) first, or the old intake is never closed.");
	} else {
		$api = shopify_db_rows("SELECT box4, box5, box6 FROM grupper WHERE art = 'API' ORDER BY id LIMIT 1")[0] ?? array();
		$url = trim((string)($api["box$slot"] ?? ''));
		$add('mapping', $url === '' ? 'FAIL' : 'PASS', $url === ''
			? "shop $key has legacy slot $slot, but that slot has no legacy URL (grupper API box$slot)"
			: "shop $key: afd {$shop['afd']}, legacy slot $slot ($url)");
	}

	// credentials
	$missing = array();
	foreach (array('access_token', 'client_id', 'webhook_secret') as $name) {
		if ((string)shopify_secret($key, $name) === '') {
			$missing[] = $name;
		}
	}
	$add('credentials', $missing === array() ? 'PASS' : 'FAIL', $missing === array()
		? 'access token, client id and client secret are set'
		: 'missing: ' . implode(', ', $missing) . ' (set-app for the client id and secret, the app install for the access token)');

	// worker heartbeat
	$file = $ctx['heartbeat_file'] ?? shopify_worker_heartbeat_path((string)($ctx['db'] ?? ''));
	$beat = is_file($file) ? (int)(json_decode((string)file_get_contents($file), true)['unix'] ?? filemtime($file)) : null;
	$age = $beat === null ? null : (int)($ctx['now'] ?? time()) - $beat;
	$add('worker', $age !== null && $age < SHOPIFY_GOLIVE_HEARTBEAT_MAX_AGE ? 'PASS' : 'FAIL', $age === null
		? 'no worker heartbeat; the worker must run as the web server user (www-data), or it can\'t open temp/<db> and runs nothing'
		: "the worker's last run was {$age}s ago" . ($age < SHOPIFY_GOLIVE_HEARTBEAT_MAX_AGE ? '' : ' (needs < ' . SHOPIFY_GOLIVE_HEARTBEAT_MAX_AGE . 's; check the timer and that it runs as www-data)'));

	// recipients
	$setting = fn(string $name): string => trim((string)(shopify_db_rows("SELECT var_value FROM settings WHERE var_grp = 'shopify' AND var_name = $1 LIMIT 1", array($name))[0]['var_value'] ?? ''));
	$support = $setting('support_email');
	$add('support_email', $support === '' ? 'MANUAL' : 'PASS', $support === ''
		? 'support_email is not set, so alarms go to ' . SHOPIFY_SUPPORT_EMAIL_DEFAULT . '. Is that the agreed support recipient?'
		: "alarms go to $support");
	$overview = $setting('overview_email');
	$add('overview_email', $overview === '' ? 'MANUAL' : 'PASS', $overview === ''
		? 'overview_email is not set, so the 07:00 overview goes to support\'s address. Who at HML gets it?'
		: "the 07:00 overview goes to $overview");

	// maps
	$sellable = array_map('intval', array_column(shopify_db_rows("SELECT lager FROM shopify_lager WHERE rolle = 'saelgbar' ORDER BY prioritet"), 'lager'));
	$mapped = array_map('intval', array_column(shopify_db_rows('SELECT lager FROM shopify_location_map WHERE shop_id = $1', array($shopId)), 'lager'));
	$unmapped = array_values(array_diff($sellable, $mapped));
	$add('locations', $sellable !== array() && $unmapped === array() ? 'PASS' : 'FAIL', $sellable === array()
		? 'no lager has the role saelgbar'
		: ($unmapped === array() ? 'every sellable lager has a location: ' . implode(', ', $sellable) : 'sellable lager without a location: ' . implode(', ', $unmapped)));
	$count = fn(string $table): int => (int)shopify_db_rows("SELECT count(*) AS n FROM $table WHERE shop_id = $1", array($shopId))[0]['n'];
	// Saldi can't see the shop's rates and gateways, so a non-empty map is a question, not a pass
	$n = $count('shopify_shipping_map');
	$add('shipping', $n > 0 ? 'MANUAL' : 'FAIL', $n > 0 ? "$n shipping rates mapped. Does every shipping rate in {$shop['domain']} have one? An unmapped rate alarms on its first order." : 'no shipping rate is mapped');
	$n = $count('shopify_payment_map');
	$empty = (int)shopify_db_rows("SELECT count(*) AS n FROM shopify_payment_map WHERE shop_id = $1 AND coalesce(betalingstype, '') = ''", array($shopId))[0]['n'];
	$add('payments', $n === 0 || $empty > 0 ? 'FAIL' : 'MANUAL', $n === 0 ? 'no payment gateway is mapped'
		: ($empty > 0 ? "$empty payment gateways are mapped to no Saldi payment type" : "$n payment gateways mapped. Does every gateway in {$shop['domain']} have one? An unmapped gateway alarms on its first order."));
	$brands = array_column(shopify_db_rows('SELECT sprog FROM shopify_brands WHERE shop_id = $1 ORDER BY sprog', array($shopId)), 'sprog');
	$add('brands', $brands !== array() ? 'MANUAL' : 'FAIL', $brands !== array() ? 'brands (ordrer.sprog) of this shop: ' . implode(', ', $brands) . '. Is that every brand it sells?' : 'no brand (ordrer.sprog) points at this shop');

	// the webhook endpoint, checked here so a wrong one stops the run before legacy intake is closed, not at flows
	$problem = shopify_golive_webhook_problem((string)($ctx['db'] ?? ''));
	// this process reads the tenant as the endpoint would, but the web server's environment (SALDI_SHOPIFY_DB in its
	// PHP-FPM pool) can differ, so a match is a question, not a pass
	$add('webhooks', $problem === null ? 'MANUAL' : 'FAIL', $problem ?? 'webhooks go to ' . shopify_webhook_base_url()
		. ", and this command reads tenant {$ctx['db']}. Does the web server read the same: is SALDI_SHOPIFY_DB unset in its PHP-FPM pool, or set to {$ctx['db']}, and includes/shopify/.ht_shopify_db {$ctx['db']}?");

	// tracking: Saldi doesn't read it back. The catalogue sends tracked=true for what it writes to the primary shop,
	// the other shops link products that are already there, and anyone can turn it off in Shopify afterwards.
	$add('tracking', 'MANUAL', "Is inventory tracking on for every linked variant in {$shop['domain']}? "
		. ($shop['is_primary'] === 't' ? 'The catalogue turns it on when it writes a product, but Saldi does not read it back.' : 'Saldi links the products that are already there and does not change their tracking.'));

	// outside Saldi
	$add('dtails_hold', 'MANUAL', "Ask DTAILS: is the hold rule active on {$shop['domain']}, so its orders wait until Saldi has taken them?");
	$add('protected_customer_data', 'MANUAL', "Is protected customer data access (level 1 and 2) granted to the app on {$shop['domain']}, with the distribution set to custom and a new app version released, and is the shop on a plan that allows it (Grow or higher)? Without it Shopify refuses every webhook topic but APP_UNINSTALLED.");

	$checks[] = shopify_golive_lager_gate($shopId, $mapped, $sellable);

	$statuses = array_column($checks, 'status');
	$status = in_array('FAIL', $statuses, true) ? 'FAIL' : (in_array('MANUAL', $statuses, true) ? 'MANUAL' : 'PASS');
	return array('shop_id' => $shopId, 'shop' => $key, 'status' => $status, 'checks' => $checks);
}

/**
 * The lager gate (lager 10): the legacy draws of the shops still on the old integration must come from a
 * physical sellable lager this shop publishes, or their sales don't reach the new shop's stock and all three
 * shops must cut over on the same day. Read from the legacy order lines of the last 30 days, which is what
 * the live rest_api.php and legacy imports actually did; a descriptive line (vare_id 0, antal 0) draws nothing.
 *
 * @param list<int> $mapped this shop's mapped lagre
 * @param list<int> $sellable the lagre with role saelgbar
 * @return array{id: string, status: string, detail: string}
 */
function shopify_golive_lager_gate(int $shopId, array $mapped, array $sellable): array {
	$check = array('id' => 'lager_gate', 'status' => 'MANUAL', 'detail' => '');
	$shops = shopify_db_rows('SELECT id, afd, legacy_slot, go_live_at FROM shopify_shops');
	$others = array_map('intval', array_column(array_filter($shops, fn(array $s): bool => $s['go_live_at'] === null && (int)$s['id'] !== $shopId && $s['afd'] !== null), 'afd'));
	// an open legacy slot no shop owns is a shop still on the old integration that Saldi can't place
	$owned = array_map('intval', array_column(array_filter($shops, fn(array $s): bool => $s['legacy_slot'] !== null && $s['afd'] !== null), 'legacy_slot'));
	$unowned = array_values(array_filter(array_keys(shopify_legacy_open_slots(array(), 'intake')), fn(int $slot): bool => !in_array($slot, $owned, true)));
	$questions = array_map(fn(int $slot): string => "legacy slot $slot is open but no Shopify shop with an afd has it: which afd and lager do its draws use?", $unowned);
	$bad = $used = array();
	$virtual = shopify_lager_config()['virtual_lager'];
	$hasTable = shopify_db_rows("SELECT to_regclass('shop_ordrer') IS NOT NULL AS ok")[0]['ok'] === 't';
	foreach ($others as $afd) {
		$lagre = !$hasTable ? array() : array_map('intval', array_column(shopify_db_rows(
			'SELECT DISTINCT coalesce(l.lager, 0) AS lager FROM shop_ordrer so JOIN ordrer o ON o.id = so.saldi_id JOIN ordrelinjer l ON l.ordre_id = o.id
			 WHERE o.afd = $1 AND l.vare_id > 0 AND l.antal <> 0 AND o.ordredate >= CURRENT_DATE - $2::int ORDER BY 1',
			array($afd, SHOPIFY_GOLIVE_LEGACY_DAYS)
		), 'lager'));
		if ($lagre === array()) {
			$questions[] = "no legacy order lines for afd $afd in the last " . SHOPIFY_GOLIVE_LEGACY_DAYS . " days: which lager do the old integration's draws use there (rest_api.php and the imports)?";
		}
		foreach ($lagre as $lager) {
			$used[$lager] = true;
			if ($lager === $virtual || !in_array($lager, $sellable, true) || !in_array($lager, $mapped, true)) {
				$bad[$lager][] = $afd;
			}
		}
	}
	if ($bad !== array()) {
		$check['status'] = 'FAIL';
		$check['detail'] = implode('; ', array_map(fn(int $lager, array $afds): string => 'the legacy draws of afd ' . implode(', ', $afds) . " use lager $lager", array_keys($bad), $bad))
			. ', which is not a mapped sellable lager of this shop: all three shops must cut over on the same day' . ($questions === array() ? '' : '. Also: ' . implode(' ', $questions));
	} elseif ($questions !== array()) {
		$check['detail'] = implode(' ', $questions);
	} elseif ($others === array()) {
		$check['status'] = 'PASS';
		$check['detail'] = 'no other shop is still on the old integration';
	} else {
		// the order lines show where the draws went, not where the live code sends the next one
		$check['detail'] = 'the legacy draws of afd ' . implode(', ', $others) . ' of the last ' . SHOPIFY_GOLIVE_LEGACY_DAYS . ' days used mapped sellable lagre (' . implode(', ', array_keys($used))
			. '). Does the live rest_api.php and the legacy import still send them there?';
	}
	return $check;
}

/**
 * K60: the virtual lager from the merger, after the last old shop has closed and drained. It must have the
 * role ingen, no location in any shop, and no stock: every nonzero row is listed, and HML empties them through
 * the normal inventory workflows. Passes only when all of that holds.
 *
 * @param array<string, mixed> $ctx unused; the caller's runtime
 * @return array{passed: bool, lager: int|null, problems: list<string>, rows: list<array{id: int, vare_id: int, variant_id: int, varenr: string|null, beholdning: string}>}
 */
function shopify_virtual_lager_status(array $ctx): array {
	$lager = shopify_lager_config()['virtual_lager'];
	if ($lager === null) {
		return array('passed' => false, 'lager' => null, 'problems' => array('settings shopify/virtual_lager is not set'), 'rows' => array());
	}
	$problems = array();
	$role = shopify_db_rows('SELECT rolle FROM shopify_lager WHERE lager = $1', array($lager))[0]['rolle'] ?? null;
	if ($role !== 'ingen') {
		$problems[] = "lager $lager has the role " . ($role ?? 'unset') . ', not ingen';
	}
	foreach (shopify_db_rows('SELECT s.shop_key FROM shopify_location_map m JOIN shopify_shops s ON s.id = m.shop_id WHERE m.lager = $1 ORDER BY s.shop_key', array($lager)) as $row) {
		$problems[] = "lager $lager has a location in shop {$row['shop_key']}";
	}
	// every row on its own: a +2 and a -2 of the same item are two rows HML has to clear, not a zero
	$rows = array_map(fn(array $r): array => array('id' => (int)$r['id'], 'vare_id' => (int)$r['vare_id'], 'variant_id' => (int)$r['variant_id'], 'varenr' => $r['varenr'], 'beholdning' => (string)$r['beholdning']), shopify_db_rows(
		'SELECT l.id, l.vare_id, coalesce(l.variant_id, 0) AS variant_id, v.varenr, l.beholdning FROM lagerstatus l LEFT JOIN varer v ON v.id = l.vare_id
		 WHERE l.lager = $1 AND coalesce(l.beholdning, 0) <> 0 ORDER BY l.vare_id, 3, l.id',
		array($lager)
	));
	if ($rows !== array()) {
		$problems[] = count($rows) . " stock rows at lager $lager are not zero";
	}
	return array('passed' => $problems === array(), 'lager' => $lager, 'problems' => $problems, 'rows' => $rows);
}

/** The durable state key of a shop's go-live run. */
function shopify_golive_state_key(string $shopKey): string {
	return "golive:$shopKey";
}

/**
 * The go-live run of one shop (SD-769, K06/K19): walks SHOPIFY_GOLIVE_STEPS and stops at the first that
 * isn't done. Run it again to go on; a step already recorded is not run again.
 *
 * @param array{db?: string, now?: int, heartbeat_file?: string, lock_wait?: float, graphql?: array<string, mixed>} $ctx
 * @param array{dry_run?: bool, confirm?: list<string>|string, manifest?: string, evidence?: string} $opts
 *   confirm: the gates the person running it confirms; manifest: the final-order manifest (comma list of the
 *   old shop's order ids, empty for none) with confirm=manifest; evidence: a file the result is written to
 * @return array{shop: string, dry_run: bool, status: 'done'|'wait'|'confirm'|'stop'|'would', step: string|null, message: string, steps: array<string, array<string, mixed>>}
 */
function shopify_golive(array $ctx, string $shopKey, array $opts = array()): array {
	$dryRun = !empty($opts['dry_run']);
	$confirm = is_array($opts['confirm'] ?? null) ? $opts['confirm'] : array_filter(array_map('trim', explode(',', (string)($opts['confirm'] ?? ''))));
	$unknown = array_diff($confirm, array_keys(SHOPIFY_GOLIVE_GATES), array('readiness', 'same_day', 'drain'));
	$evidenceOpts = $dryRun ? array() : $opts; // a dry run writes no file either
	$result = array('shop' => $shopKey, 'dry_run' => $dryRun, 'status' => 'stop', 'step' => null, 'message' => '', 'steps' => array());
	$shop = shopify_shop($shopKey);
	if ($shop === null || $unknown !== array()) {
		$result['message'] = $shop === null ? "shop $shopKey is unknown" : 'unknown confirm: ' . implode(', ', $unknown);
		return shopify_golive_evidence($result, $evidenceOpts);
	}
	$key = shopify_golive_state_key($shopKey);
	$state = shopify_queue_state_get($key) + array('steps' => array());
	foreach (SHOPIFY_GOLIVE_STEPS as $step) {
		if (isset($state['steps'][$step]) && !shopify_golive_redo($state, $step, $shop)) {
			$result['steps'][$step] = array('status' => 'done') + $state['steps'][$step];
			continue;
		}
		$before = $state;
		$r = ('shopify_golive_step_' . $step)($ctx, $shop, $state, $dryRun, $confirm, $opts);
		if ($r['status'] === 'done' && !$dryRun) {
			$state['steps'][$step] = array('at' => date('c', (int)($ctx['now'] ?? time()))) + array_diff_key($r, array('status' => 1, 'message' => 1));
		}
		if (!$dryRun && $state !== $before) {
			shopify_queue_state_set($key, $state);
		}
		$result['steps'][$step] = $r;
		if ($r['status'] !== 'done') {
			return shopify_golive_evidence(array('status' => $r['status'], 'step' => $step, 'message' => $r['message']) + $result, $evidenceOpts);
		}
		$shop = shopify_shop($shopKey);
	}
	return shopify_golive_evidence(array('status' => 'done', 'message' => "shop $shopKey is live; hypercare starts (doc/shopify/golive-runbook.md)") + $result, $evidenceOpts);
}

/**
 * A recorded step done again because it was recorded without what a later step relies on, as long as that later
 * step has not run: a manifest without the slot it pins (before legacy_close), a display cleanup without its last
 * job id (before baseline). Once the later step has run, or the slot has closed, it stops instead and says what to check by hand.
 */
function shopify_golive_redo(array $state, string $step, array $shop): bool {
	return match ($step) {
		// nor once the slot has closed (golive's close sets drain_until), recorded or not: its drain window holds the old manifest
		'manifest' => !array_key_exists('legacy_slot', $state) && !isset($state['steps']['legacy_close'])
			&& ($shop['legacy_slot'] === null || !isset(shopify_legacy_settings((int)$shop['legacy_slot'])['drain_until'])),
		'display_cleanup' => !isset($state['steps']['display_cleanup']['last_job']) && !isset($state['steps']['baseline']),
		default => false,
	};
}

/** Writes the result to $opts['evidence'] when given, and returns it. */
function shopify_golive_evidence(array $result, array $opts): array {
	if (($opts['evidence'] ?? '') !== '') {
		if (@file_put_contents((string)$opts['evidence'], json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n") === false) {
			$result['evidence_error'] = "the evidence file {$opts['evidence']} could not be written";
		}
	}
	return $result;
}

/** A step's outcome. */
function shopify_golive_r(string $status, string $message, array $detail = array()): array {
	return array('status' => $status, 'message' => $message) + $detail;
}

/** A confirm gate: done once the person running it confirms it. */
function shopify_golive_gate(string $step, array $confirm): array {
	return in_array($step, $confirm, true)
		? shopify_golive_r('done', 'confirmed')
		: shopify_golive_r('confirm', 'Waiting until ' . SHOPIFY_GOLIVE_GATES[$step] . "; then run again with --confirm=$step");
}

/** The readiness check: a FAIL stops; MANUAL questions are answered with confirm=readiness; a failed lager gate alone with confirm=same_day. */
function shopify_golive_step_readiness(array $ctx, array $shop, array &$state, bool $dryRun, array $confirm, array $opts): array {
	$ready = shopify_golive_readiness($ctx, (int)$shop['id']);
	$failed = array_values(array_filter($ready['checks'], fn(array $c): bool => $c['status'] === 'FAIL'));
	$manual = array_values(array_filter($ready['checks'], fn(array $c): bool => $c['status'] === 'MANUAL'));
	$sameDay = array_values(array_filter($failed, fn(array $c): bool => $c['id'] === 'lager_gate'));
	$blocking = array_values(array_filter($failed, fn(array $c): bool => $c['id'] !== 'lager_gate'));
	$line = fn(array $c): string => "{$c['id']}: {$c['detail']}";
	if ($blocking !== array()) {
		return shopify_golive_r('stop', 'Readiness failed: ' . implode(' | ', array_map($line, $blocking)), array('checks' => $ready['checks']));
	}
	if ($sameDay !== array() && !in_array('same_day', $confirm, true)) {
		return shopify_golive_r('confirm', $line($sameDay[0]) . '. Run again with --confirm=same_day once all three shops go live today.', array('checks' => $ready['checks']));
	}
	if ($manual !== array() && !in_array('readiness', $confirm, true)) {
		return shopify_golive_r('confirm', 'Answer these, then run again with --confirm=readiness: ' . implode(' | ', array_map($line, $manual)), array('checks' => $ready['checks']));
	}
	return shopify_golive_r('done', 'ready', array('answered' => array_column($manual, 'id'), 'same_day' => $sameDay !== array()));
}

/** Seed and links: every webshop item is linked with its inventory item or deliberately unlisted (tracking is a readiness check). */
function shopify_golive_step_links(array $ctx, array $shop, array &$state, bool $dryRun, array $confirm, array $opts): array {
	$shopId = (int)$shop['id'];
	if (shopify_stock_job_active($shopId, 'catalogue.seed', null)) {
		return shopify_golive_r('wait', "the catalogue seed of {$shop['shop_key']} is still running");
	}
	$missing = array_map('intval', array_column(shopify_db_rows(
		'SELECT v.id FROM varer v JOIN grupper g ON g.art = \'VG\' AND g.kodenr = v.gruppe AND g.fiscal_year = $2
		 WHERE ' . SHOPIFY_CATALOGUE_MANAGED . ' AND NOT EXISTS (SELECT 1 FROM shopify_product_links l WHERE l.shop_id = $1 AND l.vare_id = v.id AND l.variant_id = 0
		   AND (NOT l.listed OR (l.product_gid IS NOT NULL AND l.variant_gid IS NOT NULL AND l.inventory_item_gid IS NOT NULL)))
		 ORDER BY v.id',
		array($shopId, shopify_catalogue_fiscal_year())
	), 'id'));
	if ($missing !== array()) {
		return shopify_golive_r('stop', count($missing) . " webshop items have no complete link in {$shop['shop_key']} (linked with its inventory item, or listed=false): " . implode(', ', array_slice($missing, 0, 20)) . '. Run seed, or unlist them.');
	}
	$counts = shopify_db_rows('SELECT count(*) FILTER (WHERE listed) AS listed, count(*) FILTER (WHERE NOT listed) AS unlisted FROM shopify_product_links WHERE shop_id = $1 AND variant_id = 0', array($shopId))[0];
	return shopify_golive_r('done', 'every webshop item is linked or unlisted', array('listed' => (int)$counts['listed'], 'unlisted' => (int)$counts['unlisted']));
}

/**
 * Stock activation (SD-822): every pair stocked before the baseline. Queued when no real run has been; a run
 * that left refused items or ended early stops the go-live until they are fixed and `activate` has run again.
 */
function shopify_golive_step_activate(array $ctx, array $shop, array &$state, bool $dryRun, array $confirm, array $opts): array {
	$shopId = (int)$shop['id'];
	$real = "{$shop['shop_key']}:activate";
	if ($shop['stock_baseline_at'] !== null) {
		return shopify_golive_r('done', 'the shop already has a baseline; the push stocks new pairs itself');
	}
	if (shopify_stock_job_active($shopId, 'stock.activate', null)) {
		return shopify_golive_r('wait', 'a stock activation is queued or running; run again once the worker has finished it');
	}
	// the last activation of either kind wrote the stock/activate row; a dry run's count says nothing about stocking
	$last = shopify_db_rows("SELECT state, dedupe_key FROM shopify_jobs WHERE shop_id = $1 AND type = 'stock.activate' ORDER BY id DESC LIMIT 1", array($shopId))[0] ?? null;
	$ranReal = shopify_db_rows("SELECT 1 FROM shopify_jobs WHERE shop_id = $1 AND type = 'stock.activate' AND dedupe_key = $2 LIMIT 1", array($shopId, $real)) !== array();
	if (!$ranReal) {
		if ($dryRun) {
			return shopify_golive_r('would', 'would queue the stock activation');
		}
		try {
			$job = shopify_stock_start_activate(array(), $shopId, false);
		} catch (ShopifyConfigError $e) {
			return shopify_golive_r('stop', $e->getMessage());
		}
		return shopify_golive_r('wait', "the stock activation is queued as job {$job['id']}; run again once the worker has finished it");
	}
	$row = shopify_db_rows("SELECT severity, message FROM shopify_errors WHERE shop_id = $1 AND kind = 'stock' AND ref = 'activate' AND resolved_at IS NULL ORDER BY id DESC LIMIT 1", array($shopId))[0] ?? null;
	$refused = (int)shopify_db_rows("SELECT count(*) AS n FROM shopify_errors WHERE shop_id = $1 AND kind = 'stock' AND ref LIKE 'item:%' AND resolved_at IS NULL", array($shopId))[0]['n'];
	if ($last['dedupe_key'] === $real && $last['state'] === 'done' && $row !== null && $row['severity'] === 'info' && $refused === 0) {
		return shopify_golive_r('done', $row['message']);
	}
	$why = $last['dedupe_key'] !== $real ? 'a dry run ran after the last activation' : ($row['message'] ?? "the last activation ended {$last['state']}");
	return shopify_golive_r('stop', "the stock activation is not clean: $why" . ($refused > 0 ? " $refused refused items are open (item:<vare_id> warnings)." : '')
		. " Fix them, run `php tools/shopify_worker.php activate --db=<tenant> --shop={$shop['shop_key']}`, then run golive again.");
}

function shopify_golive_step_storefront_closed(array $ctx, array $shop, array &$state, bool $dryRun, array $confirm, array $opts): array {
	return shopify_golive_gate('storefront_closed', $confirm);
}

/** Arms stock capture, so no change is lost from here on (stock_capture_enabled). */
function shopify_golive_step_capture(array $ctx, array $shop, array &$state, bool $dryRun, array $confirm, array $opts): array {
	return shopify_golive_flags($shop, array('stock_capture_enabled' => true), $dryRun, 'stock capture is armed');
}

/**
 * HML's display cleanup. The baseline must be set on the cleaned data, so the gate holds while a baseline from before it
 * is queued or has stamped, and records the last job id: only a baseline job after it may stamp (see the baseline step).
 */
function shopify_golive_step_display_cleanup(array $ctx, array $shop, array &$state, bool $dryRun, array $confirm, array $opts): array {
	$gate = shopify_golive_gate('display_cleanup', $confirm);
	if ($gate['status'] !== 'done') {
		return $gate;
	}
	if (shopify_stock_job_active((int)$shop['id'], 'stock.baseline', null)) {
		return shopify_golive_r('wait', 'a stock baseline queued before the display cleanup is still queued or running; let the worker finish it, then run again');
	}
	if ($shop['stock_baseline_at'] !== null) {
		return shopify_golive_r('stop', "the shop has a stock baseline from {$shop['stock_baseline_at']}, set before the display cleanup. Clear stock_baseline_at (with stock_publish_enabled off) so a new baseline runs on the cleaned data, then run golive again.");
	}
	return shopify_golive_r('done', 'confirmed', array('last_job' => (int)shopify_db_rows('SELECT coalesce(max(id), 0) AS id FROM shopify_jobs')[0]['id']));
}

/** K19: the full absolute push; done once stock_baseline_at is stamped, which needs every pair acknowledged. */
function shopify_golive_step_baseline(array $ctx, array $shop, array &$state, bool $dryRun, array $confirm, array $opts): array {
	$shopId = (int)$shop['id'];
	if ($shop['stock_baseline_at'] !== null) {
		$cleaned = $state['steps']['display_cleanup']['at'] ?? null;
		// the gate let no baseline from before the cleanup through, so the stamp needs a finished baseline job queued after it
		// (job ids, not seconds); the stamp's own time catches one written by hand
		$after = shopify_db_rows("SELECT 1 FROM shopify_jobs WHERE shop_id = $1 AND type = 'stock.baseline' AND state = 'done' AND id > $2 LIMIT 1",
			array($shopId, (int)($state['steps']['display_cleanup']['last_job'] ?? PHP_INT_MAX))) !== array();
		if ($cleaned !== null && (strtotime((string)$shop['stock_baseline_at']) < strtotime($cleaned) || !$after)) {
			// a rehearsal's stamp would let the shop go live on stock from before the cleanup
			return shopify_golive_r('stop', "the stock baseline from {$shop['stock_baseline_at']} was not queued after the display cleanup confirmed at $cleaned. Clear stock_baseline_at (with stock_publish_enabled off) so a new baseline runs on the cleaned data, then run golive again.");
		}
		return shopify_golive_r('done', "baseline from {$shop['stock_baseline_at']}", array('stock_baseline_at' => $shop['stock_baseline_at']));
	}
	if (shopify_stock_job_active($shopId, 'stock.baseline', null)) {
		return shopify_golive_r('wait', 'the stock baseline is queued or running; run again once the worker has finished it');
	}
	$open = shopify_db_rows("SELECT message FROM shopify_errors WHERE shop_id = $1 AND kind = 'stock' AND ref = 'baseline' AND resolved_at IS NULL ORDER BY id DESC LIMIT 1", array($shopId))[0]['message'] ?? null;
	if ($open !== null) {
		// publishing stays blocked; the operator fixes what is missing and queues the baseline again
		return shopify_golive_r('stop', "the last stock baseline did not stamp: $open Fix it, run `php tools/shopify_worker.php baseline --db=<tenant> --shop={$shop['shop_key']}`, then run golive again.");
	}
	if ($dryRun) {
		return shopify_golive_r('would', 'would queue the stock baseline');
	}
	try {
		$job = shopify_stock_start_baseline(array(), $shopId);
	} catch (ShopifyConfigError $e) {
		return shopify_golive_r('stop', $e->getMessage());
	}
	return shopify_golive_r('wait', "the stock baseline is queued as job $job; run again once the worker has finished it");
}

/**
 * Full price push: forgets what Shopify acknowledged (the old integration may have changed prices), turns
 * prices_enabled on (the price window only sends for such shops; the storefront is still closed) and queues
 * one price.window run. Done when that run has finished with no refused item.
 */
function shopify_golive_step_prices(array $ctx, array $shop, array &$state, bool $dryRun, array $confirm, array $opts): array {
	$shopId = (int)$shop['id'];
	if ($shop['stock_baseline_at'] === null) {
		return shopify_golive_r('stop', 'no stock baseline yet');
	}
	if (isset($state['prices_job'])) {
		$job = shopify_db_rows('SELECT state, last_error FROM shopify_jobs WHERE id = $1', array((int)$state['prices_job']))[0] ?? array('state' => 'dead', 'last_error' => 'the job is gone');
		if (in_array($job['state'], array('queued', 'running'), true)) {
			return shopify_golive_r('wait', "the full price push (job {$state['prices_job']}) is queued or running; run again once the worker has finished it");
		}
		$rejected = (int)shopify_db_rows("SELECT count(*) AS n FROM shopify_errors WHERE shop_id = $1 AND kind = 'prices.rejected' AND resolved_at IS NULL", array($shopId))[0]['n'];
		if ($job['state'] === 'done' && $rejected === 0) {
			return shopify_golive_r('done', 'every linked item has its price', array('job' => (int)$state['prices_job']));
		}
		if (!$dryRun) {
			// the recurring price window waits until a full push has gone through
			unset($state['prices_job']);
			shopify_db_transaction(fn() => shopify_save_shop(array('shop_key' => $shop['shop_key'], 'prices_enabled' => false)));
		}
		return shopify_golive_r('stop', $job['state'] === 'done'
			? "Shopify refused the prices of $rejected items (prices.rejected rows); fix them and run again, which pushes again"
			: "the full price push ended {$job['state']}: {$job['last_error']}; run again to push again");
	}
	if ($dryRun) {
		return shopify_golive_r('would', 'would forget the price acknowledgements, turn prices_enabled on and queue a full price push');
	}
	$job = shopify_db_transaction(function () use ($shop, $shopId): array {
		shopify_db_rows('DELETE FROM shopify_price_state WHERE shop_id = $1', array($shopId));
		shopify_save_shop(array('shop_key' => $shop['shop_key'], 'prices_enabled' => true));
		return shopify_queue_enqueue('price.window', $shopId, "{$shop['shop_key']}:golive", array(), SHOPIFY_QUEUE_PRIORITY['price.window']);
	});
	$state['prices_job'] = (int)$job['id'];
	return shopify_golive_r('wait', "the full price push is queued as job {$job['id']}; run again once the worker has finished it");
}

/** Stock publishing on (the baseline is stamped, so the push may send). */
function shopify_golive_step_publish(array $ctx, array $shop, array &$state, bool $dryRun, array $confirm, array $opts): array {
	if ($shop['stock_baseline_at'] === null || $shop['prices_enabled'] !== 't') {
		return shopify_golive_r('stop', 'stock is published only after the baseline and the full price push');
	}
	return shopify_golive_flags($shop, array('stock_publish_enabled' => true), $dryRun, 'stock is published');
}

/** The final-order manifest from the remote operator, with the old checkout frozen. */
function shopify_golive_step_manifest(array $ctx, array $shop, array &$state, bool $dryRun, array $confirm, array $opts): array {
	if ($shop['legacy_slot'] === null) {
		// never assumed: a legacy shop whose slot was not set would keep its old intake open
		if (in_array('no_legacy', $confirm, true) && !$dryRun) {
			$state['legacy_slot'] = 0;
		}
		return in_array('no_legacy', $confirm, true)
			? shopify_golive_r('done', 'confirmed: no old integration to close', array('ids' => array()))
			: shopify_golive_r('confirm', 'This shop has no legacy slot. If it is on the old webshop integration, set its legacy slot first; if it never was, run again with --confirm=no_legacy');
	}
	if (!in_array('manifest', $confirm, true) || !array_key_exists('manifest', $opts)) {
		return shopify_golive_r('confirm', 'Waiting until ' . SHOPIFY_GOLIVE_GATES['manifest'] . '; then run again with --confirm=manifest --manifest=<ids> (empty for none)');
	}
	$ids = array_values(array_filter(array_map('trim', explode(',', (string)$opts['manifest'])), fn(string $id): bool => $id !== ''));
	// shop_ordrer.shop_id is an integer
	// and the old shop sends it without leading zeros, which admission compares as text
	$bad = array_filter($ids, fn(string $id): bool => !ctype_digit($id) || ($id !== '0' && $id[0] === '0') || strlen($id) > 10 || (int)$id > 2147483647);
	if ($bad !== array()) {
		return shopify_golive_r('stop', 'the manifest holds the old shop\'s numeric order ids; not: ' . implode(', ', $bad));
	}
	if (!$dryRun) {
		$state['manifest'] = $ids;
		$state['legacy_slot'] = (int)$shop['legacy_slot'];
	}
	return shopify_golive_r('done', count($ids) . ' orders in the manifest', array('ids' => $ids));
}

/** Null while the shop's legacy slot is the one the manifest step recorded (0: confirmed none), else why the run stops. */
function shopify_golive_slot_changed(array $shop, array $state): ?string {
	$now = $shop['legacy_slot'] === null ? 0 : (int)$shop['legacy_slot'];
	if (!array_key_exists('legacy_slot', $state) || $now === (int)$state['legacy_slot']) {
		return null;
	}
	return "the shop's legacy slot changed from " . ((int)$state['legacy_slot'] ?: 'none') . ' to ' . ($now ?: 'none') . ' after the manifest step; set it back first';
}

/**
 * Closes the slot's legacy intake and outbound under its exclusive lock (WP15a), with the manifest admitted
 * for the 30-minute drain. The time it closed is part of the K06 checklist.
 */
function shopify_golive_step_legacy_close(array $ctx, array $shop, array &$state, bool $dryRun, array $confirm, array $opts): array {
	if (($changed = shopify_golive_slot_changed($shop, $state)) !== null) {
		return shopify_golive_r('stop', $changed);
	}
	if ($shop['legacy_slot'] === null) {
		return shopify_golive_r('done', 'no legacy slot; nothing to close');
	}
	$slot = (int)$shop['legacy_slot'];
	if ($dryRun) {
		return shopify_golive_r('would', "would close legacy intake and outbound for slot $slot, with " . count($state['manifest'] ?? array()) . ' manifest orders admitted for ' . (SHOPIFY_GOLIVE_DRAIN_SECONDS / 60) . ' minutes');
	}
	$settings = shopify_legacy_settings($slot);
	if (!shopify_legacy_enabled(array(), $slot, 'intake') && !shopify_legacy_enabled(array(), $slot, 'outbound') && isset($settings['drain_until'])) {
		// closed by a run that stopped before it recorded the step: keep its window, never open a new one
		$closed = isset($settings['closed_at']) ? date('c', (int)$settings['closed_at']) : null;
		return shopify_golive_r('done', "legacy slot $slot was already closed", array('slot' => $slot, 'closed_at' => $closed, 'drain_until' => date('c', (int)$settings['drain_until'])));
	}
	$manifest = implode(',', $state['manifest'] ?? array());
	try {
		// the time is taken once the lock is held, so waiting for an import doesn't shorten the window, and it is
		// stored with the switches, so a run that dies before recording the step still knows when the slot closed
		$now = shopify_legacy_cutover(array('db' => (string)($ctx['db'] ?? '')) + $ctx, $slot, function () use ($slot, $manifest, $ctx): int {
			$now = (int)($ctx['now'] ?? time());
			$values = array('intake_enabled' => 'off', 'outbound_enabled' => 'off', 'closed_at' => (string)$now,
				'drain_until' => (string)($now + SHOPIFY_GOLIVE_DRAIN_SECONDS), 'drain_manifest' => $manifest);
			shopify_db_transaction(function () use ($slot, $values): void {
				foreach ($values as $name => $value) {
					shopify_golive_save_setting("shopify_legacy:$slot", $name, $value);
				}
			});
			return $now;
		});
	} catch (RuntimeException $e) {
		return shopify_golive_r('stop', "legacy slot $slot was not closed: " . $e->getMessage());
	}
	return shopify_golive_r('done', "legacy slot $slot closed", array('slot' => $slot, 'closed_at' => date('c', $now), 'drain_until' => date('c', $now + SHOPIFY_GOLIVE_DRAIN_SECONDS)));
}

/** Writes one settings row, serialized like shopify_queue_state_set() (settings has no unique key). */
function shopify_golive_save_setting(string $group, string $name, string $value): void {
	shopify_db_rows('SELECT pg_advisory_xact_lock(hashtext($1))', array("shopify_setting:$group:$name"));
	if (shopify_db_rows('UPDATE settings SET var_value = $3 WHERE var_grp = $1 AND var_name = $2 RETURNING id', array($group, $name, $value)) === array()) {
		shopify_db_rows('INSERT INTO settings (var_name, var_grp, var_value, var_description) VALUES ($2, $1, $3, $4)', array($group, $name, $value, 'Shopify go-live (SD-769)'));
	}
}

/** Every manifest order posted (an invoiced Saldi order in the shop's afd) or, once the window has passed, confirmed reconciled by hand. */
function shopify_golive_step_drain(array $ctx, array $shop, array &$state, bool $dryRun, array $confirm, array $opts): array {
	if (($changed = shopify_golive_slot_changed($shop, $state)) !== null) {
		return shopify_golive_r('stop', $changed);
	}
	$ids = $state['manifest'] ?? array();
	if ($shop['legacy_slot'] === null || $ids === array()) {
		return shopify_golive_r('done', 'nothing to drain', array('posted' => array(), 'reconciled' => array()));
	}
	if (shopify_db_rows("SELECT to_regclass('shop_ordrer') IS NOT NULL AS ok")[0]['ok'] !== 't') {
		return shopify_golive_r('stop', 'this tenant has no shop_ordrer table, so the manifest orders can\'t be found');
	}
	// a posted sales invoice: a DK, or a DO with a negative sum (the legacy credit form), is no sale
	$postedNow = fn(): array => array_map('strval', array_column(shopify_db_rows(
		'SELECT DISTINCT so.shop_id FROM shop_ordrer so JOIN ordrer o ON o.id = so.saldi_id
		 WHERE so.shop_id = ANY($1::int[]) AND o.afd = $2 AND o.art = \'DO\' AND coalesce(o.sum, 0) >= 0 AND o.status >= 3',
		array('{' . implode(',', $ids) . '}', (int)$shop['afd'])
	), 'shop_id'));
	$missing = array_values(array_diff($ids, $postedNow()));
	$until = (int)(shopify_legacy_settings((int)$shop['legacy_slot'])['drain_until'] ?? 0);
	$open = (int)($ctx['now'] ?? time()) < $until;
	// a hand reconciliation counts only once the window has passed; before that an order may still come in
	if ($missing === array() || (!$open && in_array('drain', $confirm, true))) {
		if ($dryRun) {
			return shopify_golive_r('would', 'would wait for the legacy requests still running and end the drain window');
		}
		// decided again under the lock: an import admitted before it has finished, and an order may have stopped counting
		$r = shopify_golive_end_drain($ctx, (int)$shop['legacy_slot'], fn(): array => array_values(array_diff($ids, $postedNow())));
		if (is_string($r)) {
			return shopify_golive_r('stop', $r);
		}
		[$missing, $until, $open] = $r;
		if ($missing === array()) {
			return shopify_golive_r('done', 'every manifest order is posted', array('posted' => $ids, 'reconciled' => array()));
		}
		if (!$open && in_array('drain', $confirm, true)) {
			return shopify_golive_r('done', count($missing) . ' manifest orders confirmed reconciled by hand', array('posted' => array_values(array_diff($ids, $missing)), 'reconciled' => $missing));
		}
	}
	if ($open) {
		return shopify_golive_r('wait', count($missing) . ' of ' . count($ids) . ' manifest orders are not posted yet (' . implode(', ', $missing) . '); the drain window is open until ' . date('c', $until));
	}
	return shopify_golive_r('stop', 'the drain window has passed and ' . count($missing) . ' manifest orders are not posted: ' . implode(', ', $missing) . '. Post or reconcile them by hand, then run again with --confirm=drain');
}

/**
 * Under the slot's exclusive lock, once every admitted legacy request has finished: reads which manifest orders are missing
 * and the window, and ends a window still open when nothing is missing, so no manifest order is admitted by the old intake
 * once Shopify orders start (a hand reconciliation counts only after the window has passed). Returns [missing, drain_until, window open], or why the
 * lock could not be taken.
 *
 * @param callable(): list<string> $missing
 * @return array{0: list<string>, 1: int, 2: bool}|string
 */
function shopify_golive_end_drain(array $ctx, int $slot, callable $missing): array|string {
	$now = (int)($ctx['now'] ?? time());
	try {
		// under the exclusive lock also when the window has passed: a manifest import admitted just before
		// the deadline may still be running, and Shopify orders start only after it has finished
		return shopify_legacy_cutover(array('db' => (string)($ctx['db'] ?? '')) + $ctx, $slot, function () use ($slot, $now, $missing): array {
			$left = $missing();
			$until = (int)(shopify_legacy_settings($slot)['drain_until'] ?? 0);
			if ($until > $now && $left === array()) {
				shopify_db_transaction(fn() => shopify_golive_save_setting("shopify_legacy:$slot", 'drain_until', (string)$now));
			}
			return array($left, $until, $until > $now);
		});
	} catch (RuntimeException $e) {
		return "the drain window of legacy slot $slot could not be ended: " . $e->getMessage();
	}
}

/** Webhooks registered or reconciled, then orders, customers, store orders and go_live_at in one transaction. */
function shopify_golive_step_flows(array $ctx, array $shop, array &$state, bool $dryRun, array $confirm, array $opts): array {
	if ($shop['orders_enabled'] === 't' && $shop['customers_enabled'] === 't' && $shop['store_orders_enabled'] === 't' && $shop['go_live_at'] !== null) {
		return shopify_golive_r('done', "live since {$shop['go_live_at']}", array('go_live_at' => $shop['go_live_at']));
	}
	if ($shop['legacy_slot'] !== null && (shopify_legacy_enabled(array(), (int)$shop['legacy_slot'], 'intake') || shopify_legacy_enabled(array(), (int)$shop['legacy_slot'], 'outbound'))) {
		return shopify_golive_r('stop', "legacy slot {$shop['legacy_slot']} is open again; Shopify orders never start while the old intake runs");
	}
	if (($changed = shopify_golive_slot_changed($shop, $state)) !== null || !array_key_exists('legacy_slot', $state)) {
		// without its slot the shop's afd counts as no shop, and the old intake admits everything again
		return shopify_golive_r('stop', $changed ?? 'no legacy slot was recorded at the manifest step, and legacy_close ran after it. Check by hand which slot was closed and that every manifest order is in, then remove manifest and the steps after it from shopify_state golive:' . $shop['shop_key'] . ' and run golive again');
	}
	// readiness checked the endpoint too; it is read again, as it may have changed since
	if (($problem = shopify_golive_webhook_problem((string)($ctx['db'] ?? ''))) !== null) {
		return shopify_golive_r('stop', $problem);
	}
	$base = (string)shopify_webhook_base_url();
	if ($dryRun) {
		return shopify_golive_r('would', "would register the webhooks at $base, then turn on orders, customers and store orders and set go_live_at");
	}
	try {
		$hooks = shopify_register_webhooks($shop, $base, isset($ctx['graphql']) ? $ctx['graphql'] : array());
	} catch (RuntimeException | InvalidArgumentException $e) {
		return shopify_golive_r('stop', 'the webhooks could not be registered: ' . $e->getMessage());
	}
	if ($hooks['failed'] > 0) {
		return shopify_golive_r('stop', "Shopify refused {$hooks['failed']} webhook topics: " . implode('; ', $hooks['errors'])
			. '. Without protected customer data access only APP_UNINSTALLED registers.');
	}
	// the slot is read again, locked, in the transaction that starts Shopify orders: an admin may have moved it, or the old
	// intake may have opened, while the webhooks were registered. Under the slot's exclusive lock, which every legacy
	// switch write (shopify_legacy_cutover()) and admission takes, so neither can change between the check and the commit.
	$enable = fn(): ?string => shopify_db_transaction(function () use ($shop, $state): ?string {
		$now = shopify_db_rows('SELECT legacy_slot FROM shopify_shops WHERE id = $1 FOR UPDATE', array((int)$shop['id']))[0];
		if (shopify_golive_slot_changed($now, $state) !== null || ($now['legacy_slot'] !== null
			&& (shopify_legacy_enabled(array(), (int)$now['legacy_slot'], 'intake') || shopify_legacy_enabled(array(), (int)$now['legacy_slot'], 'outbound')))) {
			return null;
		}
		$at = shopify_db_rows('SELECT now()::timestamp AS at')[0]['at'];
		shopify_save_shop(array('shop_key' => $shop['shop_key'], 'orders_enabled' => true, 'customers_enabled' => true, 'store_orders_enabled' => true, 'go_live_at' => $at));
		return $at;
	});
	$slot = (int)($state['legacy_slot'] ?? 0);
	try {
		$at = $slot === 0 ? $enable() : shopify_legacy_cutover(array('db' => (string)($ctx['db'] ?? '')) + $ctx, $slot, $enable);
	} catch (RuntimeException $e) {
		return shopify_golive_r('stop', "Shopify orders were not started: the lock of legacy slot $slot could not be taken (" . $e->getMessage() . '); the webhooks are registered, run again');
	}
	if ($at === null) {
		$now = shopify_db_rows('SELECT legacy_slot FROM shopify_shops WHERE id = $1', array((int)$shop['id']))[0];
		return shopify_golive_r('stop', (shopify_golive_slot_changed($now, $state) ?? "legacy slot {$now['legacy_slot']} is open again")
			. '; the webhooks are registered, but Shopify orders were not started');
	}
	return shopify_golive_r('done', "live since $at", array('go_live_at' => $at, 'webhooks' => $hooks['topics']));
}

/**
 * DTAILS reopens the storefront, but only once the stock changes up to now are in Shopify: the last legacy orders
 * posted during the drain changed stock, and golive held the worker lock until now, so nothing has pushed them yet.
 * Waits until nothing is captured and not drained, and the shop's dirty set and pending call are empty.
 */
function shopify_golive_step_storefront_reopened(array $ctx, array $shop, array &$state, bool $dryRun, array $confirm, array $opts): array {
	$captured = (int)shopify_db_rows('SELECT count(*) AS n FROM shopify_stock_dirty')[0]['n'];
	$marked = count(shopify_queue_state_get("stock.dirty:{$shop['shop_key']}"));
	$pending = shopify_queue_state_get("stock.pending:{$shop['shop_key']}") !== array();
	if ($captured > 0 || $marked > 0 || $pending) {
		return shopify_golive_r('wait', "the last stock changes are not in Shopify yet ($captured captured, $marked items marked for this shop"
			. ($pending ? ', a call waiting for its answer' : '') . '); let the worker run a pass or two (an item with an open move barrier waits up to '
			. SHOPIFY_BARRIER_MINUTES . ' minutes), then run again. Do not ask DTAILS to reopen before.');
	}
	// a push Shopify refused clears its mark, so the quantity Shopify shows can still be the old one
	$refused = array_column(shopify_db_rows("SELECT ref FROM shopify_errors WHERE shop_id = $1 AND kind = 'stock' AND (ref LIKE 'item:%' OR ref = 'inventorySetQuantities') AND resolved_at IS NULL ORDER BY id",
		array((int)$shop['id'])), 'ref');
	$check = "php tools/shopify_worker.php reconcile --db=<tenant> --shop={$shop['shop_key']}";
	if ($refused !== array()) {
		if (!$dryRun) {
			// resolving the error sends nothing again: only a stock check queued after this marks what still differs
			$state['reopen_check_after'] = (int)shopify_db_rows('SELECT coalesce(max(id), 0) AS id FROM shopify_jobs')[0]['id'];
		}
		return shopify_golive_r('stop', 'Shopify refused stock for this shop (' . implode(', ', array_slice($refused, 0, 20)) . "), so it may still show old quantities. Fix and resolve those errors, run `$check`, then run golive again. Do not ask DTAILS to reopen before.");
	}
	if (isset($state['reopen_check_after'])) {
		if (shopify_stock_job_active((int)$shop['id'], 'stock.reconcile', null)) {
			return shopify_golive_r('wait', 'the stock check after the refused stock is queued or running; run again once the worker has finished it');
		}
		$checked = shopify_db_rows("SELECT 1 FROM shopify_jobs WHERE shop_id = $1 AND type = 'stock.reconcile' AND state = 'done' AND id > $2 LIMIT 1",
			array((int)$shop['id'], (int)$state['reopen_check_after'])) !== array();
		if (!$checked) {
			return shopify_golive_r('stop', "Shopify refused stock earlier; run `$check` so what still differs is sent again, then run golive again");
		}
	}
	return shopify_golive_gate('storefront_reopened', $confirm);
}

/** Why webhooks can't reach this tenant from Shopify (no base URL, or the endpoint serves another tenant), null when they can. */
function shopify_golive_webhook_problem(string $db): ?string {
	if (shopify_webhook_base_url() === null) {
		return 'no webhook base URL; run register-webhooks --base-url=https://... once';
	}
	try {
		$served = shopify_bootstrap_configured_db();
	} catch (ShopifyBootstrapError $e) {
		$served = '';
	}
	return $served === $db ? null : "this install's webhook endpoint serves " . ($served === '' ? 'no tenant' : $served) . ", not $db; set SALDI_SHOPIFY_DB or includes/shopify/.ht_shopify_db first";
}

/** Turns the given flags on unless they are; a dry run only says so. */
function shopify_golive_flags(array $shop, array $flags, bool $dryRun, string $done): array {
	$off = array_keys(array_filter($flags, fn(bool $on, string $flag): bool => $shop[$flag] !== 't', ARRAY_FILTER_USE_BOTH));
	if ($off === array()) {
		return shopify_golive_r('done', $done);
	}
	if ($dryRun) {
		return shopify_golive_r('would', 'would turn on ' . implode(', ', $off));
	}
	shopify_db_transaction(fn() => shopify_save_shop(array('shop_key' => $shop['shop_key']) + $flags));
	return shopify_golive_r('done', $done);
}
