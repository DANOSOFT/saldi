<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/shopify/services/monitor.php --- ver 5.1.1 --- 2026.12.07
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
// NF-3, web part (WP15-1): the counterpart scan finds paid Shopify web orders without a posted Saldi
// invoice, and the 07:00 overview mails the day's errors to HML.
//
// The scan (job monitor.counterpart, every 15 minutes per shop with orders on) reads the shop's paid
// orders updated since the last pass, up to 5 minutes ago (Shopify's search index lags). A pass
// keeps its window, Shopify's page cursor and the orders it has read in the durable state
// (settings group shopify_state), so a pass the deadline or a crash cut short goes on where it
// stopped and reads no order twice. An order is matched when its web link is invoiced and its
// Saldi order at status 4; echoes of Saldi's own store orders, cancelled orders and orders from
// before go-live never need one. An order paid less than 30 minutes ago waits on the young list
// and is checked once its 30 minutes are up. A missing order is an info row on the error list
// (kind order.counterpart, ref the order GID); while any is open, one summary row per shop alarms
// support, at most hourly by the error list's own throttle; the summary is evaluated on every run,
// whether the pass finished or not. A failed Shopify read keeps the pass and alarms once, as one row,
// from the third scan in a row that fails, which also drops the page cursor so the pass is read from
// its first page again. A scan writes its state only while it is still the one stored.
//
// An order support has handled outside the import (e.g. intake refused it and staff entered it by
// hand) is marked with shopify_monitor_mark_handled() (command counterpart-handled): the rows that
// kept it out of Saldi are resolved, the scan opens none for it again and the 07:00 overview leaves
// them out until the mark is undone; the undo reopens what the mark resolved, unless the order was
// cancelled or has since been invoiced.
//
// 20261204 CL/LH SD-768: created (WP15-1).
// 20261206 CL/LH SD-768 review: an order can be marked handled outside the import, so it stops alarming.
// 20261207 CL/LH SD-768 review: a mark resolves only the rows that kept the order out of Saldi (config.* refusals included) and its undo reopens only those, one per key, not for an order the scan saw cancelled; an order intake refused before the scan saw it can be marked by GID; the overview leaves the marked rows out.

require_once __DIR__ . '/../worker.php';
require_once __DIR__ . '/../links.php';
require_once __DIR__ . '/orderIntake.php';

/**
 * Seconds after its payment before a paid order counts as missing: the import normally ends within
 * a minute or two of the ORDERS_PAID webhook, and its first three retries (1, 5 and 15 minutes)
 * are over after 21 minutes.
 */
const SHOPIFY_MONITOR_GRACE = 1800;
/** A pass reads orders updated until this many seconds ago: Shopify's search index lags the orders. */
const SHOPIFY_MONITOR_INDEX_LAG = 300;
/** A shop's first pass starts at its go-live, but no more than this many days back. */
const SHOPIFY_MONITOR_FIRST_DAYS = 7;
const SHOPIFY_MONITOR_KIND = 'order.counterpart';
const SHOPIFY_MONITOR_SUMMARY_REF = 'summary';
/** The error row of a scan whose Shopify read keeps failing. */
const SHOPIFY_MONITOR_SCAN_KIND = 'monitor.counterpart';
const SHOPIFY_MONITOR_OVERVIEW_TIME = '07:00';
const SHOPIFY_MONITOR_OVERVIEW_STATE = 'monitor.overview';
const SHOPIFY_MONITOR_OVERVIEW_LINES = 200;
/** The state key prefix of an order marked handled outside the import. */
const SHOPIFY_MONITOR_HANDLED = 'monitor.handled';
/**
 * The rows that keep a web order out of Saldi: its counterpart row, the import's refusal and intake's
 * refusals (the errors of shopify_validate_paid_order(), config.* included: all keyed by the order GID). A mark resolves their rows that are not
 * warnings (order.freight and order.payment are intake warnings too); the order's other rows
 * (order.shortage, status.credit_note, ...) are not about bringing it into Saldi and stay.
 */
const SHOPIFY_MONITOR_HANDLED_KINDS = array(SHOPIFY_MONITOR_KIND, 'order.create', 'order.customer', 'order.period', 'order.currency', 'order.taxes',
	'order.country', 'order.sku', 'order.quantity', 'order.edited', 'order.variant', 'order.serial', 'order.account', 'order.component',
	'order.freight', 'order.total', 'order.payment', 'order.allocation', 'config.kreditkort', 'config.pos');

const SHOPIFY_MONITOR_SCAN = 'query counterpartScan($query: String!, $after: String) {
	orders(first: 100, after: $after, sortKey: UPDATED_AT, query: $query) {
		nodes { id name createdAt processedAt updatedAt cancelledAt sourceName sourceIdentifier tags }
		pageInfo { hasNextPage endCursor }
	}
}';

/** The settings key of a shop's scan state. */
function shopify_monitor_state_key(string $shopKey): string {
	return "monitor.counterpart:$shopKey";
}

/**
 * One scan of the shop: the pass in progress (or a new one from where the last ended) a page at a
 * time, then the young orders whose 30 minutes are up, then the summary. Each page's errors and the
 * state after it are stored in one transaction. Returns more=true when the deadline came first.
 *
 * @param array{now?: DateTimeImmutable, deadline?: float, graphql?: array<string, mixed>} $ctx graphql: extra shopify_graphql() opts (test seams)
 * @param array<string, mixed> $cursor the scan state to start from; the stored one when empty
 * @return array{scanned: int, missing: int, open: int, more?: bool, error?: string, skipped?: string}
 */
function shopify_monitor_counterparts(array $ctx, int $shopId, array $cursor = array()): array {
	$result = array('scanned' => 0, 'missing' => 0, 'open' => 0);
	$shop = shopify_db_rows('SELECT * FROM shopify_shops WHERE id = $1 AND orders_enabled', array($shopId))[0] ?? null;
	if ($shop === null) {
		return array('skipped' => 'orders flow off') + $result;
	}
	$key = shopify_monitor_state_key((string)$shop['shop_key']);
	// what is stored now; every write first checks it is still that, so a stale run never overwrites a newer one
	$expected = shopify_queue_state_get($key);
	$state = $cursor !== array() ? $cursor : $expected;
	$now = ($ctx['now'] ?? new DateTimeImmutable('now'))->getTimestamp();
	$until = shopify_monitor_utc($now - SHOPIFY_MONITOR_INDEX_LAG);
	if (!shopify_intake_admitted($shop)) {
		// the legacy intake imports these orders; they have no link by design
		shopify_queue_state_set($key, array('after' => $until, 'at' => shopify_monitor_utc($now)));
		return array('skipped' => 'legacy intake open') + $result;
	}
	$goLive = $shop['go_live_at'] !== null ? (new DateTimeImmutable($shop['go_live_at']))->getTimestamp() : null;
	if (!isset($state['pass']) && !isset($state['after'])) {
		$state['after'] = shopify_monitor_utc(max($goLive ?? 0, $now - SHOPIFY_MONITOR_FIRST_DAYS * 86400));
	}
	if (!isset($state['pass']) && $state['after'] < $until) {
		$state['pass'] = array('from' => $state['after'], 'until' => $until, 'page' => null, 'seen' => array());
	}
	$state['young'] = $state['young'] ?? array();
	$state['failures'] = (int)($state['failures'] ?? 0);
	$stop = array();
	while (isset($state['pass'])) {
		$pass = $state['pass'];
		$query = "updated_at:>='{$pass['from']}' updated_at:<'{$pass['until']}' (financial_status:paid OR financial_status:partially_refunded)";
		try {
			$res = shopify_graphql($shop, 'counterpartScan', SHOPIFY_MONITOR_SCAN, array('query' => $query, 'after' => $pass['page']),
				($ctx['graphql'] ?? array()) + array('deadline' => (float)($ctx['deadline'] ?? microtime(true) + 50), 'retry_mode' => 'read', 'correlation' => array('ref' => $key)));
		} catch (RuntimeException $e) {
			// e.g. no access token: one scan error, not a job.failed row per slot
			$res = array('ok' => false, 'error' => get_class($e) . ': ' . $e->getMessage());
		}
		if (!$res['ok'] && $res['error'] === 'deadline' && (int)($res['attempts'] ?? 0) === 0) {
			// no time left to send it: the next pass goes on
			$stop = array('more' => true);
			break;
		}
		$orders = $res['ok'] ? ($res['data']['orders'] ?? null) : null;
		$more = ($orders['pageInfo']['hasNextPage'] ?? null) === true;
		if (!is_array($orders) || !is_array($orders['nodes'] ?? null) || !is_bool($orders['pageInfo']['hasNextPage'] ?? null)
			|| ($more && empty($orders['pageInfo']['endCursor']))) {
			$state = shopify_monitor_scan_failed($shop, $key, $state, $expected, $res['ok'] ? 'incomplete' : (string)$res['error']);
			if ($state === null) {
				return array('skipped' => 'another scan moved on') + $result;
			}
			$expected = $state;
			$stop = array('error' => $res['ok'] ? 'incomplete' : (string)$res['error']);
			break;
		}
		$state = shopify_db_transaction(function () use ($shop, $key, $state, $expected, $orders, $more, $goLive, $now, &$result): ?array {
			if (!shopify_monitor_state_unchanged($key, $expected)) {
				return null;
			}
			foreach ($orders['nodes'] as $node) {
				$gid = (string)$node['id'];
				if (in_array($gid, $state['pass']['seen'], true)) {
					continue;
				}
				$state['pass']['seen'][] = $gid;
				$result['scanned']++;
				$result['missing'] += shopify_monitor_check_order($shop, $node, $goLive, $now, $state['young']) ? 1 : 0;
			}
			$state['pass']['page'] = $orders['pageInfo']['endCursor'] ?? null;
			if (!$more) {
				// only a finished pass ends a run of failures: a page that keeps failing behind a good one still alarms
				$state['failures'] = 0;
				$state['after'] = $state['pass']['until'];
				unset($state['pass']);
				shopify_error_resolve_key((int)$shop['id'], SHOPIFY_MONITOR_SCAN_KIND, 'scan');
			}
			shopify_queue_state_set($key, $state);
			return $state;
		});
		if ($state === null) {
			return array('skipped' => 'another scan moved on') + $result;
		}
		$expected = $state;
		if (isset($state['pass']) && microtime(true) > (float)($ctx['deadline'] ?? INF) - SHOPIFY_WORKER_MIN_SLICE) {
			$stop = array('more' => true);
			break;
		}
	}
	// the young orders and the summary don't wait for the pass: a pass that keeps failing still alarms what it found
	return shopify_db_transaction(function () use ($shop, $key, $state, $expected, $now, $result, $stop): array {
		if (!shopify_monitor_state_unchanged($key, $expected)) {
			return array('skipped' => 'another scan moved on') + $result;
		}
		foreach ($state['young'] as $gid => $young) {
			if ($young['due'] > $now) {
				continue;
			}
			unset($state['young'][$gid]);
			$result['missing'] += shopify_monitor_open((int)$shop['id'], (string)$gid, (string)$young['name']) ? 1 : 0;
		}
		$result['open'] = shopify_monitor_summary($shop);
		$state['at'] = shopify_monitor_utc($now);
		$state['last'] = $result;
		shopify_queue_state_set($key, $state);
		return $stop + $result;
	});
}

/**
 * Takes the lock shopify_queue_state_set() takes and checks the stored state is still $expected.
 * Call it in the transaction that then writes the state.
 *
 * @param array<string, mixed> $expected
 */
function shopify_monitor_state_unchanged(string $key, array $expected): bool {
	shopify_db_rows('SELECT pg_advisory_xact_lock(hashtext($1))', array("shopify_state:$key"));
	return shopify_queue_state_get($key) == $expected;
}

/**
 * Checks one order of a pass: an echo or a cancelled order resolves its counterpart error, should it
 * have one; an order paid less than 30 minutes ago goes on the young list; any other order without
 * a counterpart opens its error. True when it opened one.
 *
 * @param array<string, mixed> $node an order of SHOPIFY_MONITOR_SCAN
 * @param array<string, array{name: string, due: int}> $young by order GID
 */
function shopify_monitor_check_order(array $shop, array $node, ?int $goLive, int $now, array &$young): bool {
	$gid = (string)$node['id'];
	// read again in a pass: it is checked now, not once more from the young list
	unset($young[$gid]);
	$echo = array('source_name' => $node['sourceName'] ?? '', 'source_identifier' => $node['sourceIdentifier'] ?? '', 'tags' => $node['tags'] ?? array());
	if (($node['cancelledAt'] ?? null) !== null || shopify_is_echo($echo, (string)($GLOBALS['db'] ?? ''))) {
		shopify_error_resolve_key((int)$shop['id'], SHOPIFY_MONITOR_KIND, $gid);
		$markKey = shopify_monitor_handled_key((int)$shop['id'], $gid);
		$mark = ($node['cancelledAt'] ?? null) !== null ? shopify_queue_state_get($markKey) : array();
		if ($mark !== array()) {
			// a cancelled order needs no alarm when the mark is undone, though its cancellation made no link
			shopify_queue_state_set($markKey, array('cancelled_at' => (string)$node['cancelledAt']) + $mark);
		}
		return false;
	}
	if ($goLive !== null && (new DateTimeImmutable((string)$node['createdAt']))->getTimestamp() < $goLive) {
		return false;
	}
	$due = (new DateTimeImmutable((string)($node['processedAt'] ?? $node['createdAt'])))->getTimestamp() + SHOPIFY_MONITOR_GRACE;
	if ($due > $now) {
		$young[$gid] = array('name' => (string)$node['name'], 'due' => $due);
		return false;
	}
	return shopify_monitor_open((int)$shop['id'], $gid, (string)$node['name']);
}

/** Opens the order's counterpart error when it has none. True when it opened (or counted) one. */
function shopify_monitor_open(int $shopId, string $gid, string $name): bool {
	$why = shopify_monitor_missing($shopId, $gid);
	if ($why === null) {
		return false;
	}
	shopify_error_open($shopId, SHOPIFY_MONITOR_KIND, $gid,
		"paid web order $name has no posted Saldi invoice " . (SHOPIFY_MONITOR_GRACE / 60) . " minutes after it was paid: $why", 'info', array('order_gid' => $gid, 'order_name' => $name));
	return true;
}

/**
 * Why the web order has no counterpart, or null when its link is invoiced at status 4, it was
 * cancelled, or it is marked handled outside the import.
 */
function shopify_monitor_missing(int $shopId, string $gid): ?string {
	if (shopify_queue_state_get(shopify_monitor_handled_key($shopId, $gid)) !== array()) {
		return null;
	}
	$link = shopify_db_rows("SELECT l.state, l.cancelled_at, o.status FROM shopify_order_links l LEFT JOIN ordrer o ON o.id = l.ordre_id
		WHERE l.shop_id = $1 AND l.order_gid = $2 AND l.direction = 'web'", array($shopId, $gid))[0] ?? null;
	if ($link === null) {
		return 'no Saldi order';
	}
	if ($link['cancelled_at'] !== null || ($link['state'] === 'invoiced' && (int)$link['status'] === 4)) {
		return null;
	}
	return "the order link is at {$link['state']}" . ($link['status'] === null ? ' without a Saldi order' : ", the Saldi order at status {$link['status']}");
}

/**
 * Resolves the shop's counterpart errors whose order has since been invoiced, and keeps the summary
 * row in step: opened again (and so alarmed, at most hourly) while any order is missing, resolved
 * when none is. Returns how many are open.
 */
function shopify_monitor_summary(array $shop): int {
	$shopId = (int)$shop['id'];
	$open = array();
	foreach (shopify_db_rows('SELECT ref, message FROM shopify_errors WHERE shop_id = $1 AND kind = $2 AND ref <> $3 AND resolved_at IS NULL ORDER BY first_at, id',
		array($shopId, SHOPIFY_MONITOR_KIND, SHOPIFY_MONITOR_SUMMARY_REF)) as $row) {
		if (shopify_monitor_missing($shopId, (string)$row['ref']) === null) {
			shopify_error_resolve_key($shopId, SHOPIFY_MONITOR_KIND, (string)$row['ref']);
		} else {
			$open[] = $row['message'];
		}
	}
	if ($open === array()) {
		shopify_error_resolve_key($shopId, SHOPIFY_MONITOR_KIND, SHOPIFY_MONITOR_SUMMARY_REF);
		return 0;
	}
	shopify_error_open($shopId, SHOPIFY_MONITOR_KIND, SHOPIFY_MONITOR_SUMMARY_REF,
		count($open) . " paid web orders of shop {$shop['shop_key']} have no posted Saldi invoice:\n" . implode("\n", array_slice($open, 0, 50)));
	return count($open);
}

/** The state key of an order's handled mark. */
function shopify_monitor_handled_key(int $shopId, string $gid): string {
	return SHOPIFY_MONITOR_HANDLED . ":$shopId:$gid";
}

/** The handled kinds as a PostgreSQL text[] literal. */
function shopify_monitor_handled_kinds(): string {
	return '{' . implode(',', SHOPIFY_MONITOR_HANDLED_KINDS) . '}';
}

/**
 * Marks a web order as handled outside the import, or with $undo removes the mark. The mark is
 * kept per order in the scan's own state (settings group shopify_state): a handled order has no
 * order link to flag, and its error rows are opened afresh each time. Marking resolves the order's
 * open rows of SHOPIFY_MONITOR_HANDLED_KINDS (they are keyed by the order GID) and keeps their ids;
 * undoing the mark reopens those rows while the order is still missing and the scan never saw it
 * cancelled (on its mark, or by resolving its counterpart row); either way the summary follows at once. $order is the order's GID or its name
 * (#HML1042); only an order the scan has reported, or one intake or the import refused (by GID),
 * can be marked.
 *
 * @return array{shop: string, order: string, name: string, handled: bool, by?: string, note?: string, at?: string}
 * @throws InvalidArgumentException an order neither the scan nor intake reported
 */
function shopify_monitor_mark_handled(array $shop, string $order, string $by, string $note = '', bool $undo = false, ?DateTimeImmutable $now = null): array {
	$shopId = (int)$shop['id'];
	// a fully refunded order is refused by intake and never read by the scan (paid orders only): its refusal is found by GID
	$found = shopify_db_rows("SELECT ref, correlation->>'order_name' AS name, message FROM shopify_errors
		WHERE shop_id = $1 AND ref <> $3 AND (kind = $2 AND (ref = $4 OR correlation->>'order_name' = $4 OR left(message, length($5::text)) = $5::text)
			OR kind = ANY($6::text[]) AND severity = 'error' AND ref = $4)
		ORDER BY id",
		array($shopId, SHOPIFY_MONITOR_KIND, SHOPIFY_MONITOR_SUMMARY_REF, $order, "paid web order $order has no ", shopify_monitor_handled_kinds()));
	if (count(array_unique(array_column($found, 'ref'))) !== 1) {
		throw new InvalidArgumentException("order $order is unknown to the counterpart scan of shop {$shop['shop_key']}: only an order it reported (kind "
			. SHOPIFY_MONITOR_KIND . ') or one intake refused (by its GID) can be marked');
	}
	$gid = (string)$found[0]['ref'];
	$name = $gid;
	foreach ($found as $row) {
		// a row from before order_name was kept, and intake's, have the name only in the message ("paid web order #HML1042 has ...", "order #HML1042: ...")
		if ((string)$row['name'] !== '' || preg_match('/^(?:paid web )?order (\S+?):? /', (string)$row['message'], $m)) {
			$name = (string)$row['name'] !== '' ? (string)$row['name'] : $m[1];
			break;
		}
	}
	$out = array('shop' => (string)$shop['shop_key'], 'order' => $gid, 'name' => $name, 'handled' => !$undo);
	$key = shopify_monitor_handled_key($shopId, $gid);
	return shopify_db_transaction(function () use ($shop, $shopId, $gid, $key, $by, $note, $undo, $now, $out): array {
		// the scan's lock: a scan's summary never runs between the mark and this one
		shopify_db_rows('SELECT pg_advisory_xact_lock(hashtext($1))', array('shopify_state:' . shopify_monitor_state_key((string)$shop['shop_key'])));
		if ($undo) {
			// only a mark that was there brings back what it resolved
			$mark = shopify_db_rows("DELETE FROM settings WHERE var_grp = 'shopify_state' AND var_name = $1 RETURNING var_value", array($key));
			$mark = $mark !== array() ? (array)json_decode((string)$mark[0]['var_value'], true) : array();
			$out['name'] = (string)($mark['name'] ?? $out['name']);
			$ids = array_map('intval', (array)($mark['resolved'] ?? array()));
			// the order's last counterpart row resolved by something else than the mark: the scan saw it cancelled (or an echo)
			$last = shopify_db_rows('SELECT id, resolved_at FROM shopify_errors WHERE shop_id = $1 AND kind = $2 AND ref = $3 ORDER BY id DESC LIMIT 1',
				array($shopId, SHOPIFY_MONITOR_KIND, $gid))[0] ?? null;
			$cleared = $last !== null && $last['resolved_at'] !== null && !in_array((int)$last['id'], $ids, true);
			if ($ids !== array() && empty($mark['cancelled_at']) && !$cleared && shopify_monitor_missing($shopId, $gid) !== null) {
				// one row per key, the latest (re-marked after intake ran again); a row of the key opened since stays the open one
				shopify_db_rows('UPDATE shopify_errors e SET resolved_at = NULL
					WHERE e.id IN (SELECT DISTINCT ON (error_key) id FROM shopify_errors WHERE id = ANY($1::bigint[]) ORDER BY error_key, id DESC)
						AND e.resolved_at IS NOT NULL AND NOT EXISTS (SELECT 1 FROM shopify_errors o WHERE o.error_key = e.error_key AND o.resolved_at IS NULL)',
					array('{' . implode(',', $ids) . '}'));
			}
		} else {
			$out += array('by' => $by, 'note' => $note, 'at' => shopify_monitor_utc(($now ?? new DateTimeImmutable('now'))->getTimestamp()));
			$resolved = shopify_db_rows("UPDATE shopify_errors SET resolved_at = now() WHERE shop_id = $1 AND ref = $2 AND kind = ANY($3::text[]) AND severity <> 'warning'
				AND resolved_at IS NULL RETURNING id", array($shopId, $gid, shopify_monitor_handled_kinds()));
			// marked again: what the first mark resolved and the cancellation the scan saw are kept
			$before = shopify_queue_state_get($key);
			shopify_queue_state_set($key, array_diff_key($out, array('shop' => 1, 'handled' => 1))
				+ array('resolved' => array_merge($before['resolved'] ?? array(), array_map('intval', array_column($resolved, 'id'))))
				+ array_intersect_key($before, array('cancelled_at' => 1)));
		}
		if (shopify_monitor_summary($shop) === 0 && !$undo) {
			// the summary this mark resolved alarmed only orders now handled: the overview leaves it out too
			shopify_db_rows("UPDATE shopify_errors SET correlation = correlation || '{\"handled\": true}' WHERE error_key = $1 AND resolved_at = now()",
				array(shopify_error_key($shopId, SHOPIFY_MONITOR_KIND, SHOPIFY_MONITOR_SUMMARY_REF)));
		}
		return $out;
	});
}

/**
 * The shop's orders marked handled outside the import.
 *
 * @return array<string, array{order: string, name: string, by: string, note: string, at: string, resolved: list<int>, cancelled_at?: string}> by order GID
 */
function shopify_monitor_handled(int $shopId): array {
	$prefix = shopify_monitor_handled_key($shopId, '');
	$out = array();
	foreach (shopify_db_rows("SELECT var_name, var_value FROM settings WHERE var_grp = 'shopify_state' AND left(var_name, length($1::text)) = $1::text ORDER BY id",
		array($prefix)) as $row) {
		$out[substr((string)$row['var_name'], strlen($prefix))] = json_decode((string)$row['var_value'], true);
	}
	return $out;
}

/**
 * A failed Shopify read: the pass is kept where it is, and the third failed scan in a row opens the
 * shop's one scan error (alarmed at most hourly), never an error per order, and drops the page cursor,
 * should it be what Shopify refuses: the next scan reads the pass from its first page again (the
 * orders it read are skipped). All in one transaction. Returns the new state, or null when another
 * scan changed the stored one meanwhile.
 *
 * @param array<string, mixed> $state
 * @param array<string, mixed> $expected the stored state this run last read or wrote
 * @return array<string, mixed>|null
 */
function shopify_monitor_scan_failed(array $shop, string $key, array $state, array $expected, string $error): ?array {
	$state['failures']++;
	if ($state['failures'] >= SHOPIFY_ALARM_AFTER_ATTEMPTS) {
		$state['pass']['page'] = null;
	}
	return shopify_db_transaction(function () use ($shop, $key, $state, $expected, $error): ?array {
		if (!shopify_monitor_state_unchanged($key, $expected)) {
			return null;
		}
		shopify_queue_state_set($key, $state);
		if ($state['failures'] >= SHOPIFY_ALARM_AFTER_ATTEMPTS) {
			shopify_error_open((int)$shop['id'], SHOPIFY_MONITOR_SCAN_KIND, 'scan',
				"the counterpart scan of shop {$shop['shop_key']} could not read Shopify {$state['failures']} times in a row ($error); it goes on from {$state['pass']['from']}");
		}
		return $state;
	});
}

/** Job monitor.counterpart (prio 40): one scan of the job's shop; a scan the deadline cut short goes on in the next pass. */
function shopify_monitor_counterpart_job(array $job, float $deadline, callable $heartbeat, array $ctx = array()): array {
	$result = shopify_monitor_counterparts(array('deadline' => $deadline) + $ctx, (int)$job['shop_id']);
	if (!empty($result['more'])) {
		return array('outcome' => 'yield', 'checkpoint' => array(), 'run_after' => 0);
	}
	return array('outcome' => 'done', 'result' => $result);
}

/**
 * The overview's period: from 07:00 the day before $date to 07:00 on $date, Copenhagen time (23 or
 * 25 hours across a DST change).
 *
 * @return array{0: DateTimeImmutable, 1: DateTimeImmutable}
 */
function shopify_monitor_overview_window(string $date): array {
	$end = DateTimeImmutable::createFromFormat('!Y-m-d H:i', "$date " . SHOPIFY_MONITOR_OVERVIEW_TIME, new DateTimeZone(SHOPIFY_SCHEDULE_ZONE));
	if ($end === false || $end->format('Y-m-d') !== $date) {
		throw new InvalidArgumentException("overview date '$date' is not Y-m-d");
	}
	return array($end->modify('-1 day'), $end);
}

/** The overview's recipients: settings group shopify, overview_email; support's address until HML names its own. */
function shopify_monitor_overview_email(): string {
	$rows = shopify_db_rows("SELECT var_value FROM settings WHERE var_grp = 'shopify' AND var_name = 'overview_email' LIMIT 1");
	$to = trim((string)($rows[0]['var_value'] ?? ''));
	return $to !== '' ? $to : shopify_support_email();
}

/**
 * The 07:00 overview of $date: the errors (not info rows) opened before 07:00 that were open at 07:00
 * or seen since 07:00 the day before, leaving out what a mark of the order handled outside the import
 * resolved (shopify_monitor_mark_handled()), the summary row it resolved included, mailed through the queued mail path to overview_email when
 * there are any. Once per date, by the mail job's key; what it did is kept as the last overview
 * (state monitor.overview).
 *
 * @return array{date: string, errors?: int, mailed?: bool, to?: string, at?: string, already?: bool} already: this date's overview was queued before
 */
function shopify_monitor_overview(array $ctx, string $date): array {
	global $db;
	[$start, $end] = shopify_monitor_overview_window($date);
	$now = $ctx['now'] ?? new DateTimeImmutable('now');
	return shopify_db_transaction(function () use ($date, $start, $end, $now, $db): array {
		shopify_db_rows('SELECT pg_advisory_xact_lock(hashtext($1))', array('shopify_state:' . SHOPIFY_MONITOR_OVERVIEW_STATE));
		$key = "tenant:overview:$date";
		if (shopify_db_rows("SELECT id FROM shopify_jobs WHERE type = 'mail.alert' AND dedupe_key = $1 LIMIT 1", array($key)) !== array()) {
			return array('date' => $date, 'already' => true);
		}
		$rows = shopify_db_rows("SELECT s.shop_key, e.kind, e.ref, e.message, e.occurrences, e.resolved_at FROM shopify_errors e LEFT JOIN shopify_shops s ON s.id = e.shop_id
			WHERE e.severity <> 'info' AND e.first_at < $2::timestamptz AND (e.resolved_at IS NULL OR e.resolved_at >= $2::timestamptz OR e.last_at >= $1::timestamptz)
				AND NOT (e.kind = ANY($3::text[]) AND e.severity <> 'warning' AND EXISTS (SELECT 1 FROM settings m
					WHERE m.var_grp = 'shopify_state' AND m.var_name = $4::text || e.shop_id || ':' || e.ref))
				AND (e.resolved_at IS NULL OR e.correlation->>'handled' IS DISTINCT FROM 'true')
			ORDER BY e.resolved_at IS NOT NULL, e.last_at DESC, e.id DESC",
			array($start->format(DATE_ATOM), $end->format(DATE_ATOM), shopify_monitor_handled_kinds(), SHOPIFY_MONITOR_HANDLED . ':'));
		$state = array('date' => $date, 'errors' => count($rows), 'mailed' => false, 'at' => shopify_monitor_utc($now->getTimestamp()));
		if ($rows !== array()) {
			$lines = array();
			foreach (array_slice($rows, 0, SHOPIFY_MONITOR_OVERVIEW_LINES) as $r) {
				$lines[] = '- [' . ($r['resolved_at'] === null ? 'åben' : 'løst') . '] ' . trim("{$r['shop_key']} {$r['kind']} {$r['ref']}")
					. " ({$r['occurrences']} gange): " . strtok((string)$r['message'], "\n");
			}
			if (count($rows) > SHOPIFY_MONITOR_OVERVIEW_LINES) {
				$lines[] = '... og ' . (count($rows) - SHOPIFY_MONITOR_OVERVIEW_LINES) . ' flere';
			}
			$body = 'Fejl i Shopify-integrationen fra ' . $start->format('d-m-Y H:i') . ' til ' . $end->format('d-m-Y H:i') . ":\n\n" . implode("\n", $lines) . "\n";
			$state['mailed'] = true;
			$state['to'] = shopify_monitor_overview_email();
			shopify_queue_enqueue('mail.alert', null, $key,
				array('to' => $state['to'], 'subject' => "Saldi Shopify: fejloversigt for $date ($db)", 'body' => $body), SHOPIFY_QUEUE_PRIORITY['mail.alert']);
		}
		shopify_queue_state_set(SHOPIFY_MONITOR_OVERVIEW_STATE, $state);
		return $state;
	});
}

/** Job monitor.overview (prio 80): the overview of the slot's Copenhagen date. */
function shopify_monitor_overview_job(array $job, float $deadline, callable $heartbeat): array {
	return array('outcome' => 'done', 'result' => shopify_monitor_overview(array(), (string)($job['payload']['slot'] ?? '')));
}

/** A unix time as the UTC text Shopify's search takes and the cursor keeps (Y-m-d\TH:i:s\Z). */
function shopify_monitor_utc(int $unix): string {
	return gmdate('Y-m-d\TH:i:s\Z', $unix);
}
