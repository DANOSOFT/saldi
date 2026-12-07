<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/shopify/services/orderMove.php --- ver 5.1.1 --- 2026.12.04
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
// Moving an invoiced web order's fulfillment-order lines to the location Saldi drew them from
// (implementation plan 2.7, WP10-2, K17). The import stores what it wrote per Shopify line in
// shopify_order_links.flags under allocation_v1; order.move compares that with the fulfillment
// orders Shopify has now and moves the difference, a line or part of one at a time.
//
// fulfillmentOrderMove is never resent blind: before every move the fulfillment orders are read
// again and the plan is made afresh, so the ids a partial move recreates are picked up. A move whose
// answer was lost may still be applied for a while; until then (flags.move_v1.pending_until) the
// order is not read, moved, released or expired. The order's move barriers are released when nothing is
// left to move. A move that fails three times, or is still open after SHOPIFY_BARRIER_MINUTES,
// is abandoned: the barriers are expired so the stock push proceeds, an alarm is raised, and the
// move list (moveList.php) still shows the lines.
//
// 20261113 CL/MJ SD-760: created (WP10-2).
// 20261126 CL/MJ SD-760 (review): the sweep abandons the order.move of an order whose move job died, so saldi-behandlet is not held back for good.
//                Any exception or error in the move is a failed attempt, and a move the client stops at the deadline yields.
//                An expired barrier with nothing left to move is done without an alarm, and a line that can't be planned is never unresolved.
// 20261126 CL/MJ SD-760 (Sol): the sweep abandons a pending order.move only once no order.move job is left to run it.
//                A queued move still reads after the sweep and resolves the alarm when nothing needed moving.
// 20261127 CL/MJ SD-760 (review): a read the client stops at the pass deadline yields like a move does, so a throttled read no longer uses up an attempt.
// 20261130 CL/MJ SD-760 (review): after the barrier expired, such a read yields too instead of abandoning with an alarm; the next pass reads again.
//                It yields at most SHOPIFY_MOVE_EXPIRED_READ_YIELDS times per order, then the move is abandoned as before (Sol).
//                A pass that runs out of time while the barrier expires yields within the same limit (Sol).
// 20261204 CL/LH SD-760 (Sol): a line no fulfillment order lists yet waits (the job yields and reads again) instead of being recorded done.
//                A line that is listed with nothing remaining (fulfilled, closed) is still done; after the barrier expires a waiting line is abandoned with the alarm.
//                A waiting line beside an unresolved one waits too, so the unresolved one does not use up the attempts first (Sol).

require_once __DIR__ . '/../noteAppend.php';
require_once __DIR__ . '/../errors.php';
require_once __DIR__ . '/stock.php';

/** Fulfillment orders read at most, one per read as the intake reads them (each read under the query cost limit). */
const SHOPIFY_MOVE_MAX_FULFILLMENT_ORDERS = 30;

/** Moves one job attempt sends at most before it yields; the next attempt carries on from a fresh read. */
const SHOPIFY_MOVE_ROUNDS = 10;

/** Seconds a round needs (two reads and a move); with less left in the pass the job yields. */
const SHOPIFY_MOVE_MIN_SECONDS = 10;

/** Seconds a move may still be applied by Shopify after the client stopped waiting for it (a timed-out request). */
const SHOPIFY_MOVE_LATE_SECONDS = 60;

/** shopify_order_links.flags namespace holding pending_until: until when a move sent may still be applied. */
const SHOPIFY_MOVE_NAMESPACE = 'move_v1';

/** Passes an order whose barrier has expired may wait when the pass runs out of time; then it is abandoned as before. */
const SHOPIFY_MOVE_EXPIRED_READ_YIELDS = 3;

const SHOPIFY_MOVE_READ = 'query orderMoveRead($id: ID!, $after: String) { order(id: $id) {
	fulfillmentOrders(first: 1, after: $after) { pageInfo { hasNextPage endCursor } nodes { id status
		assignedLocation { location { id } } supportedActions { action }
		lineItems(first: 250) { pageInfo { hasNextPage } nodes { id remainingQuantity lineItem { id } } } } }
} }';

const SHOPIFY_MOVE_MUTATION = 'mutation orderMove($id: ID!, $to: ID!, $lines: [FulfillmentOrderLineItemInput!]) {'
	. ' fulfillmentOrderMove(id: $id, newLocationId: $to, fulfillmentOrderLineItems: $lines) { movedFulfillmentOrder { id } userErrors { field message } } }';

/**
 * The moves that put each Shopify line where Saldi drew it from (pure). A line is planned only
 * when every lager it was drawn from is one of $locations, its quantities are whole items, and
 * Shopify still has exactly that quantity open: anything else is left where it is, and the move
 * list carries it. A line drawn from a sellable lager without a location is unresolved. A split
 * set stays one line in Shopify, on the set's own lager. A line no fulfillment order lists yet (Shopify
 * has not made them, e.g. an order imported at authorization) waits; one listed with nothing remaining
 * (fulfilled, closed) has nothing to move.
 *
 * @param array{lines?: list<array<string, mixed>>} $alloc the link's allocation_v1
 * @param list<array<string, mixed>> $fulfillmentOrders as SHOPIFY_MOVE_READ returns the nodes
 * @param array<int, string> $locations lager => location gid, the sellable lagre only ('' when the shop has no location for one)
 * @return array{moves: list<array{fulfillment_order: string, to: string, lines: list<array{id: string, quantity: int}>}>,
 *   unresolved: list<string>, waiting: list<string>} unresolved: the lines that need a move no movable fulfillment order
 *   can make; waiting: the lines no fulfillment order lists yet (an unresolved one shows only once it is listed)
 */
function shopify_plan_moves(array $alloc, array $fulfillmentOrders, array $locations): array {
	$open = array();
	$listed = array();
	foreach ($fulfillmentOrders as $fo) {
		foreach ($fo['lineItems']['nodes'] ?? array() as $li) {
			$listed[(string)($li['lineItem']['id'] ?? '')] = true;
		}
		// an order on hold or scheduled still holds its lines there; without MOVE among its actions it is unresolved
		if (!in_array(strtoupper((string)($fo['status'] ?? '')), array('OPEN', 'IN_PROGRESS', 'ON_HOLD', 'SCHEDULED'), true)) {
			continue;
		}
		$at = (string)($fo['assignedLocation']['location']['id'] ?? '');
		$movable = in_array('MOVE', array_column((array)($fo['supportedActions'] ?? array()), 'action'), true);
		foreach ($fo['lineItems']['nodes'] ?? array() as $li) {
			$gid = (string)($li['lineItem']['id'] ?? '');
			if ((int)($li['remainingQuantity'] ?? 0) > 0 && $gid !== '') {
				$open[$gid][$at][] = array('fo' => (string)$fo['id'], 'id' => (string)$li['id'], 'qty' => (int)$li['remainingQuantity'], 'movable' => $movable);
			}
		}
	}
	$moves = array();
	$unresolved = array();
	$waiting = array();
	foreach ($alloc['lines'] ?? array() as $line) {
		$gid = (string)($line['line_gid'] ?? '');
		$want = shopify_move_wanted((array)$line, $locations);
		if ($want !== null && !isset($listed[$gid])) {
			$waiting[$gid] = $gid;
			continue;
		}
		if ($want === null || !isset($open[$gid])) {
			continue;
		}
		if ($want === array()) {
			$unresolved[$gid] = $gid;
			continue;
		}
		$have = array_map(static fn(array $parts): int => array_sum(array_column($parts, 'qty')), $open[$gid]);
		if (array_sum($have) !== array_sum($want)) {
			continue;
		}
		foreach ($want as $to => $need) {
			$deficit = $need - ($have[$to] ?? 0);
			foreach ($open[$gid] as $from => $parts) {
				foreach (array_keys($parts) as $i) {
					$part = $open[$gid][$from][$i];
					$take = min($deficit, ($have[$from] ?? 0) - ($want[$from] ?? 0), $part['qty']);
					if ((string)$from === (string)$to || $take <= 0 || !$part['movable']) {
						continue;
					}
					$key = $part['fo'] . ' ' . $to;
					$moves[$key]['fulfillment_order'] = $part['fo'];
					$moves[$key]['to'] = (string)$to;
					$moves[$key]['lines'][] = array('id' => $part['id'], 'quantity' => $take);
					$open[$gid][$from][$i]['qty'] -= $take;
					$have[$from] -= $take;
					$have[$to] = ($have[$to] ?? 0) + $take;
					$deficit -= $take;
				}
			}
			if ($deficit > 0) {
				$unresolved[$gid] = $gid;
			}
		}
	}
	return array('moves' => array_values($moves), 'unresolved' => array_values($unresolved), 'waiting' => array_values($waiting));
}

/**
 * Whole items per location gid for one allocation_v1 line, null when it can't be planned: a
 * lager that is not sellable (display, ingen), or part of an item on a lager. An empty array when
 * it was drawn from a sellable lager the shop has no location for. Null wins over that, whatever
 * the rows' order: a line that can't be planned would not be planned once the location is added.
 *
 * @param array<string, mixed> $line
 * @param array<int, string> $locations
 * @return array<string, int>|null
 */
function shopify_move_wanted(array $line, array $locations): ?array {
	$milli = array();
	if (!empty($line['set'])) {
		$lager = $line['lager'] ?? null;
		foreach ($lager === null ? (array)($line['rows'] ?? array()) : array() as $row) {
			$lager = !empty($row['set_line']) ? $row['lager'] : $lager;
		}
		$milli[(int)$lager] = 1000 * (int)($line['quantity'] ?? 0);
	} else {
		foreach ((array)($line['rows'] ?? array()) as $row) {
			$lager = (int)($row['lager'] ?? 0);
			$milli[$lager] = ($milli[$lager] ?? 0) + (int)($row['quantity_milli'] ?? 0);
		}
	}
	$want = array();
	$unmapped = false;
	foreach ($milli as $lager => $quantity) {
		if (!isset($locations[$lager]) || $quantity <= 0 || $quantity % 1000 !== 0) {
			return null;
		}
		$unmapped = $unmapped || $locations[$lager] === '';
		$want[$locations[$lager]] = intdiv($quantity, 1000);
	}
	return $unmapped ? array() : ($want ?: null);
}

/**
 * Moves until the plan is empty. Every round reads the fulfillment orders first. A move whose answer
 * was lost (outcome uncertain) ends the run: Shopify may still apply it, so nothing is planned from a
 * read until its late window is over.
 *
 * @param array<string, string|null> $shop
 * @param array{lines?: list<array<string, mixed>>} $alloc
 * @param array<int, string> $locations
 * @param array{deadline?: float, graphql?: array<string, mixed>, held?: callable(): bool, pending?: callable(float): void} $rt
 *   held: false when the order's hold would end before a move sent now is answered; pending: records, before a move is
 *   sent, until when Shopify may still apply it (0 once it was answered)
 * @return array{status: string, moved: int, errors: list<string>} status done, failed, expired (held said no before a
 *   move), uncertain (a move's answer was lost), or yield when the pass's time or SHOPIFY_MOVE_ROUNDS ran out before the
 *   moves were done, or a line waits for Shopify to make its fulfillment orders (not a failed attempt)
 */
function shopify_run_moves(array $shop, string $orderGid, array $alloc, array $locations, array $rt = array()): array {
	$orderGid = shopify_gid($orderGid, 'Order');
	$pending = $rt['pending'] ?? static function (float $until): void {
	};
	$moved = 0;
	for ($round = 0; $round < SHOPIFY_MOVE_ROUNDS; $round++) {
		if ((float)($rt['deadline'] ?? INF) - microtime(true) < SHOPIFY_MOVE_MIN_SECONDS) {
			return array('status' => 'yield', 'moved' => $moved, 'errors' => array());
		}
		$read = shopify_move_read($shop, $orderGid, $rt);
		if (!empty($read['deadline'])) {
			return array('status' => 'yield', 'moved' => $moved, 'errors' => array());
		}
		if ($read['errors']) {
			return array('status' => 'failed', 'moved' => $moved, 'errors' => $read['errors']);
		}
		$plan = shopify_plan_moves($alloc, $read['fulfillment_orders'], $locations);
		if (!$plan['moves']) {
			$errors = $plan['unresolved'] ? array('no movable fulfillment order holds ' . implode(', ', $plan['unresolved'])) : array();
			// a line Shopify has no fulfillment order for yet is read again next pass, even beside an unresolved one (no
			// attempt used up); the barrier's expiry bounds the wait
			return array('status' => $plan['waiting'] ? 'yield' : ($errors ? 'failed' : 'done'), 'moved' => $moved, 'errors' => $plan['waiting'] ? array() : $errors);
		}
		if (isset($rt['held']) && !$rt['held']()) {
			return array('status' => 'expired', 'moved' => $moved, 'errors' => array('the hold expires before the move would be done'));
		}
		$move = $plan['moves'][0];
		$opts = shopify_writeback_opts($rt, array(
			'retry_mode' => 'reconcile',
			// a lost answer is not resent: the move waits out its late window and reads again
			'reconcile' => static fn(array $attempt): array => array('state' => 'unknown'),
			'correlation' => array('order_gid' => $orderGid),
		));
		// the client gives up by the pass's deadline at the latest; Shopify may apply the move a while after that
		$pending(shopify_writeback_opts(array_diff_key($rt, array('graphql' => true)), array())['deadline'] + SHOPIFY_MOVE_LATE_SECONDS);
		$res = shopify_graphql($shop, 'fulfillmentOrderMove', SHOPIFY_MOVE_MUTATION,
			array('id' => $move['fulfillment_order'], 'to' => $move['to'], 'lines' => $move['lines']), $opts);
		if (!$res['ok'] && $res['outcome'] === 'uncertain') {
			return array('status' => 'uncertain', 'moved' => $moved + 1, 'errors' => array('the answer to a move was lost'));
		}
		$pending(0.0);
		if (!$res['ok'] && $res['error'] === 'deadline') {
			// the client stopped before it sent the move (a lost answer is uncertain, above): out of time, not a failed attempt
			return array('status' => 'yield', 'moved' => $moved, 'errors' => array());
		}
		if (!$res['ok']) {
			return array('status' => 'failed', 'moved' => $moved, 'errors' => shopify_graphql_messages($res) ?: array("fulfillmentOrderMove failed ({$res['error']})"));
		}
		$moved++;
	}
	return array('status' => 'yield', 'moved' => $moved, 'errors' => array());
}

/**
 * The order's fulfillment orders as they are now, one read each.
 *
 * @param array<string, string|null> $shop
 * @param array{deadline?: float, graphql?: array<string, mixed>} $rt
 * @return array{fulfillment_orders: list<array<string, mixed>>, errors: list<string>, deadline?: true} deadline: the
 *   client stopped a read at the pass deadline (a throttle wait that would overrun it, too); nothing failed
 */
function shopify_move_read(array $shop, string $orderGid, array $rt): array {
	$nodes = array();
	$after = null;
	for ($page = 0; $page < SHOPIFY_MOVE_MAX_FULFILLMENT_ORDERS; $page++) {
		$res = shopify_graphql($shop, 'orderMoveRead', SHOPIFY_MOVE_READ, array('id' => $orderGid, 'after' => $after),
			shopify_writeback_opts($rt, array('retry_mode' => 'read', 'correlation' => array('order_gid' => $orderGid))));
		if (!$res['ok'] && ($res['error'] ?? null) === 'deadline') {
			return array('fulfillment_orders' => array(), 'errors' => array("out of time reading the fulfillment orders of $orderGid"), 'deadline' => true);
		}
		$fos = $res['data']['order']['fulfillmentOrders'] ?? null;
		if (!$res['ok'] || !is_array($fos)) {
			return array('fulfillment_orders' => array(), 'errors' => shopify_graphql_messages($res) ?: array("the fulfillment orders of $orderGid could not be read"));
		}
		foreach ($fos['nodes'] ?? array() as $fo) {
			if (!empty($fo['lineItems']['pageInfo']['hasNextPage'])) {
				return array('fulfillment_orders' => array(), 'errors' => array("a fulfillment order of $orderGid has more than 250 lines"));
			}
			$nodes[] = $fo;
		}
		if (empty($fos['pageInfo']['hasNextPage'])) {
			return array('fulfillment_orders' => $nodes, 'errors' => array());
		}
		$after = $fos['pageInfo']['endCursor'] ?? null;
	}
	return array('fulfillment_orders' => array(), 'errors' => array("$orderGid has more than " . SHOPIFY_MOVE_MAX_FULFILLMENT_ORDERS . ' fulfillment orders'));
}

/**
 * The sellable lagre and the shop's location for each, the only places a move goes to.
 *
 * @return array<int, string> lager => location gid, '' when the shop has none for it
 */
function shopify_move_locations(int $shopId): array {
	$rows = shopify_db_rows(
		"SELECT l.lager, coalesce(m.location_gid, '') AS location_gid FROM shopify_lager l
		LEFT JOIN shopify_location_map m ON m.lager = l.lager AND m.shop_id = $1 WHERE l.rolle = 'saelgbar'",
		array($shopId)
	);
	$locations = array();
	foreach ($rows as $row) {
		$locations[(int)$row['lager']] = (string)$row['location_gid'];
	}
	return $locations;
}

/**
 * The order.move stage, run by shopify_writeback_job() once order.tags is done. An order
 * imported before allocation_v1 existed has nothing to compare with and moves nothing. While a
 * move sent earlier may still be applied (flags.move_v1.pending_until), nothing is read, moved,
 * released or expired: the job waits until then.
 *
 * @param array<string, mixed> $job
 * @param array<string, string|null> $link
 * @param array<string, string|null> $shop
 * @param array{deadline?: float, graphql?: array<string, mixed>} $rt
 * @return array{outcome: string, run_after?: int}
 * @throws ShopifyWritebackError when the move failed and is not abandoned yet (the queue retries it)
 */
function shopify_move_job(array $job, array $link, array $shop, array $rt): array {
	$shopId = (int)$link['shop_id'];
	$ordreId = (int)$link['ordre_id'];
	$alloc = json_decode((string)$link['flags'], true)['allocation_v1'] ?? null;
	$pendingUntil = (float)(shopify_writeback_flags($link, SHOPIFY_MOVE_NAMESPACE)['pending_until'] ?? 0);
	if ($pendingUntil > microtime(true)) {
		return array('outcome' => 'yield', 'run_after' => (int)ceil($pendingUntil - microtime(true)));
	}
	// out of time is not a failed read: the next pass reads again, and is done or abandons then. Counted, so a read
	// that never finishes in time (a long Retry-After) does not hold saldi-behandlet back for good.
	$expiredYields = (int)(shopify_writeback_flags($link, SHOPIFY_MOVE_NAMESPACE)['expired_read_yields'] ?? 0);
	$expiredYield = static function () use ($link, $expiredYields): ?array {
		if ($expiredYields >= SHOPIFY_MOVE_EXPIRED_READ_YIELDS) {
			return null;
		}
		shopify_writeback_flag_set((int)$link['id'], SHOPIFY_MOVE_NAMESPACE, 'expired_read_yields', (string)($expiredYields + 1));
		return array('outcome' => 'yield', 'run_after' => 1);
	};
	try {
		// once the barrier has expired its stock is published again, so nothing is moved after that; it is
		// abandoned only when the read shows a move is still needed
		if (shopify_move_expired($shopId, $ordreId)) {
			$needed = is_array($alloc);
			if ($needed) {
				$read = shopify_move_read($shop, shopify_gid((string)$link['order_gid'], 'Order'), $rt);
				if (!empty($read['deadline']) && ($yield = $expiredYield()) !== null) {
					return $yield;
				}
				$plan = $read['errors'] ? null : shopify_plan_moves($alloc, $read['fulfillment_orders'], shopify_move_locations($shopId));
				$needed = $plan === null || $plan['moves'] || $plan['unresolved'] || $plan['waiting'];
			}
			$result = $needed ? array('status' => 'expired', 'moved' => 0, 'errors' => array('the hold expired before the move was done'))
				: array('status' => 'done', 'moved' => 0, 'errors' => array());
		} elseif (is_array($alloc)) {
			// a move is sent only while the hold outlasts the pass, whose deadline ends every request, by
			// SHOPIFY_MOVE_LATE_SECONDS more: Shopify may still apply a move the client stopped waiting for
			$rt['held'] = static fn(): bool => !shopify_move_expired($shopId, $ordreId,
				max(0.0, (float)($rt['deadline'] ?? 0) - microtime(true)) + SHOPIFY_MOVE_LATE_SECONDS);
			$rt['pending'] = static function (float $until) use ($link, &$pendingUntil): void {
				shopify_writeback_flag_set((int)$link['id'], SHOPIFY_MOVE_NAMESPACE, 'pending_until', sprintf('%.3f', $until));
				$pendingUntil = $until;
			};
			$result = shopify_run_moves($shop, (string)$link['order_gid'], $alloc, shopify_move_locations($shopId), $rt);
		} else {
			$result = array('status' => 'done', 'moved' => 0, 'errors' => array());
		}
	} catch (Throwable $e) {
		// a missing token, a database error or a bug is a failed attempt too, so the move is still abandoned in the end
		$result = array('status' => 'failed', 'moved' => 0, 'errors' => array(get_class($e) . ': ' . $e->getMessage()));
	}
	if ($result['status'] === 'uncertain') {
		return array('outcome' => 'yield', 'run_after' => max(1, (int)ceil($pendingUntil - microtime(true))));
	}
	if ($result['status'] === 'yield') {
		if (!shopify_move_expired($shopId, $ordreId)) {
			return array('outcome' => 'yield', 'run_after' => 1);
		}
		// the barrier expired during this pass: nothing is moved any more, and the next pass reads the order as an
		// expired barrier's, within the same limit
		if (($yield = $expiredYield()) !== null) {
			return $yield;
		}
	}
	if ($result['status'] === 'done') {
		shopify_db_transaction(function () use ($link, $shopId, $ordreId): void {
			shopify_barrier_release($shopId, $ordreId);
			shopify_error_resolve_key($shopId, 'order.move', (string)$ordreId);
			shopify_writeback_mark((int)$link['id'], 'order.move', 'done');
		});
		return array('outcome' => 'done');
	}
	$why = $result['errors'] ? implode('; ', $result['errors']) : 'it did not finish in time';
	if ($result['status'] !== 'expired' && (int)($job['attempts'] ?? 1) < SHOPIFY_BARRIER_MOVE_ATTEMPTS && !shopify_move_expired($shopId, $ordreId)) {
		throw new ShopifyWritebackError("order.move on order {$link['order_gid']} failed: $why");
	}
	$pending = $pendingUntil > microtime(true);
	shopify_db_transaction(function () use ($link, $shopId, $ordreId, $why, $pending): void {
		// Shopify may still apply a move whose answer was lost: its hold then runs out, and barrier.sweep expires it
		if (!$pending) {
			shopify_barrier_expire($shopId, $ordreId);
		}
		shopify_move_alarm($shopId, $ordreId, "the move of web order {$link['order_name']} was abandoned ($why); the move list shows its lines");
		shopify_writeback_mark((int)$link['id'], 'order.move', 'abandoned');
	});
	return array('outcome' => 'done');
}

/** True when the order's barriers are past SHOPIFY_BARRIER_MINUTES (or will be within $seconds) or the sweep has abandoned them. */
function shopify_move_expired(int $shopId, int $ordreId, float $seconds = 0.0): bool {
	$row = shopify_db_rows(
		"SELECT count(*) AS n, count(*) FILTER (WHERE state = 'open' AND expires_at > now() + make_interval(secs => $3)) AS live
		FROM shopify_move_barriers WHERE shop_id = $1 AND ordre_id = $2",
		array($shopId, $ordreId, $seconds)
	)[0];
	return (int)$row['n'] > 0 && (int)$row['live'] === 0;
}

/** One alarm per order, resolved when its move is done after all. */
function shopify_move_alarm(int $shopId, int $ordreId, string $message): void {
	shopify_error_open($shopId, 'order.move', (string)$ordreId, $message, 'error', array('ordre_id' => $ordreId));
}

/**
 * The barrier.sweep job: abandons the shop's barriers past SHOPIFY_BARRIER_MINUTES, which marks
 * their items dirty so the stock push sends them, and raises an alarm per invoiced web order. A
 * barrier is normally released or expired by its order's move; this catches the orders whose move
 * never ran. An order cancelled or not invoiced has no move to wait for, so it gets no alarm. An
 * order.move still pending with no order.move job queued or running (its job died) is recorded
 * abandoned, so saldi-behandlet is written; a job still queued reads the order and decides itself.
 *
 * @param array<string, mixed> $job
 * @return array{outcome: string}
 */
function shopify_barrier_sweep_job(array $job, float $deadline, callable $heartbeat): array {
	$shopId = (int)$job['shop_id'];
	shopify_db_transaction(function () use ($shopId): void {
		$stuck = shopify_db_rows("SELECT l.id FROM shopify_order_links l WHERE l.shop_id = $1 AND l.direction = 'web'
			AND l.flags -> $2::text ->> 'order.move' = 'pending' AND NOT EXISTS (SELECT 1 FROM shopify_jobs j
				WHERE j.type = 'order.move' AND j.state IN ('queued', 'running') AND j.payload ->> 'link_id' = l.id::text)",
			array($shopId, SHOPIFY_WRITEBACK_NAMESPACE));
		foreach ($stuck as $link) {
			shopify_writeback_mark((int)$link['id'], 'order.move', 'abandoned');
		}
		foreach (shopify_barrier_expire($shopId) as $order) {
			$waiting = shopify_db_rows("SELECT 1 FROM shopify_order_links WHERE shop_id = $1 AND ordre_id = $2 AND direction = 'web'
				AND state = 'invoiced' AND cancelled_at IS NULL", array($shopId, $order['ordre_id']));
			if (!$waiting) {
				continue;
			}
			shopify_move_alarm($shopId, $order['ordre_id'], "order {$order['ordre_id']} held its items' stock for " . SHOPIFY_BARRIER_MINUTES
				. ' minutes without its move finishing; the stock push goes ahead and the move list shows its lines');
		}
	});
	return array('outcome' => 'done');
}
