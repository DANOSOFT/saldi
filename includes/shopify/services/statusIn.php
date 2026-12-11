<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/shopify/services/statusIn.php --- ver 5.1.1 --- 2026.12.11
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
// Inbound order status (WP08-2, K40, K41, K46 projection): fulfillments with their tracking,
// the order's financial and fulfillment status, cancellations and refunds, projected onto the
// order's link. Projection only (K40): nothing here posts, mails, moves stock or writes an
// order, line, batch, open post or ledger row. An event whose order has no Saldi order yet is
// deferred, not failed, for up to 48 hours; a projection keeps the newest data whatever order
// the webhooks arrive in, ordered by the body's own updated_at (K41).
//
// 20261103 CL/SS SD-801: created (WP08-2).
// 20261103 CL/SS SD-801 review: an event is listed once; an applied event resolves status.unlinked.
// 20261103 CL/SS SD-801 review: a link cancelled before the import is not waited for.
// 20261103 CL/SS SD-801 review: a cancellation in a legacy shop or with the orders flow off is a warning.
// 20261103 CL/SS SD-801 review 2: a cancelled link resolves status.unlinked; the legacy warning needs an open intake.
// 20261103 CL/SS SD-801 review 2: the flow-off warning has its own ref and is resolved once the cancellation is handled.
// 20261104 CL/SS SD-801 review 3: an applied event leaves the other listed events of its row listed.
// 20261104 CL/SS SD-801 review 3: status.unlinked is info when the legacy intake may have imported the order.
// 20261104 CL/SS SD-801 review 3: a cancellation of an order not invoiced yet is recorded and listed at once.
// 20261104 CL/SS SD-801 review 3: a cancellation before the import resolves the waiting rows of its order.
// 20261104 CL/SS SD-801 review 3: a refund that comes while the orders flow is off is listed.
// 20261104 CL/SS SD-801 review 4: only a status at least as new resolves a listed one. Listing rechecks the link under its lock.
// 20261104 CL/SS SD-801 review 4: a cancellation locks its link before it asks for the credit note.
// 20261104 CL/SS SD-801 review 4: only a fulfillment of a legacy order is info; a refund or cancellation asks for the credit note.
// 20261104 CL/SS SD-801 review 5: an event comes off status.unlinked only once its write went through.
// 20261104 CL/SS SD-744: ORDERS_UPDATED stores the delivery date EasyRoutes writes on the order (easyroutes_levdato).
// 20261105 CL/SS SD-744 review: on a tie on updated_at, a status with the EasyRoutes date wins over one without it.
// 20261118 CL/SS SD-804: the delivery date's note attribute is Delivery Date, as DTAILS confirmed.
// 20261123 CL/LH SD-804 follow-up: a pickup store order's Delivery Date is the cashier's wish and is not stored as the EasyRoutes date.
// 20261204 CL/LH SD-744: the EasyRoutes date is the route's date in Tildelt dato (DTAILS 25/11); Delivery Date stays the wished date.
// 20261204 CL/LH SD-732: the EasyRoutes and DTAILS attribute names and values are in partners.php.
// 20261124 CL/LH HML: an imported order whose card authorization is voided or expired asks for the credit note once (order.authorization).
//                Only while that is the newest status, and not for a cancelled order, whose cancellation asks for it.
// 20261208 CL/LH HML review: an order the import refused (link in state refused) is recorded as cancelled, as one with no link is.
// 20261211 CL/LH HML review: a cancellation after a lost authorization (order.authorization, open or resolved) asks for no second credit note.

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../links.php';
require_once __DIR__ . '/../errors.php';
require_once __DIR__ . '/../events.php';
require_once __DIR__ . '/../coexistence.php';
require_once __DIR__ . '/../partners.php';

/** How long an event waits for its Saldi order, from when it was received, and how often it looks. */
const SHOPIFY_STATUS_DEFER_HOURS = 48;
const SHOPIFY_STATUS_DEFER_SECONDS = 300;

/**
 * ORDERS_UPDATED financial statuses (REST, lower case) of an order whose authorization will never
 * be captured. Saldi invoiced it as paid on the card when Shopify authorized it (HML captures at
 * fulfilment), so a person makes the credit note; nothing is posted here.
 */
const SHOPIFY_STATUS_LOST_AUTHORIZATION = array('voided', 'expired');

/** The event's order has no Saldi order yet: the job yields and tries again (not a failed attempt). */
final class ShopifyOrderLinkPending extends RuntimeException
{
}

/**
 * The link of the event's order with its Saldi order, when it has one; the handler takes the
 * event off an open status.unlinked of the order and job type once its write went through
 * (shopify_status_unlist()), so a write that fails leaves it listed. A link
 * cancelled before the import never gets an order: null at once, nothing listed, and an open
 * status.unlinked is resolved too, so the list does not depend on which came first. Else, within
 * 48 hours of the event's arrival, throws ShopifyOrderLinkPending so the job is deferred; after
 * that it lists the event once (status.unlinked, one row per job type and order) and returns null,
 * and the event is not applied. The row is info for an order.status event, since an unpaid order
 * is never imported, and for a fulfillment of an order the legacy intake may have imported
 * (shopify_status_legacy_may_have()); a warning otherwise, which for a refund or cancellation of
 * such an order asks for the credit note if Saldi has the order invoiced.
 *
 * @param array{shop_id: int, event_row_id: int, topic: string} $event
 * @param array<string, mixed> $body the event's body
 * @return array<string, string|null>|null the shopify_order_links row
 * @throws ShopifyOrderLinkPending
 */
function shopify_require_order_link(array $event, string $orderGid, array $body): ?array {
	$shopId = (int)$event['shop_id'];
	$type = (string)shopify_event_job_type((string)$event['topic']);
	$link = shopify_order_link($shopId, $orderGid);
	if ($link !== null && $link['ordre_id'] !== null) {
		return $link;
	}
	if ($link !== null && $link['state'] === 'cancelled' && $link['ordre_id'] === null) {
		shopify_error_resolve_key($shopId, 'status.unlinked', "$type:$orderGid");
		error_log("shopify_status skipped: $type event {$event['event_row_id']} of $orderGid, cancelled before it was imported");
		return null;
	}
	if (!shopify_status_expired($event)) {
		throw new ShopifyOrderLinkPending("order $orderGid has no Saldi order yet");
	}
	$slot = $type === 'order.status' ? null : shopify_status_legacy_may_have($shopId, shopify_status_order_created($event, $body, $orderGid));
	$waited = $link === null ? 'no Saldi order' : "its link in state {$link['state']}" . ($link['ordre_id'] === null ? ' without an order' : '');
	$message = "$type event {$event['topic']} of order $orderGid waited " . SHOPIFY_STATUS_DEFER_HOURS . " hours and found $waited; it was not applied";
	if ($slot !== null) {
		$message .= ". The shop's legacy integration (slot $slot) may have imported the order: "
			. ($type === 'fulfillment.upsert' ? 'nothing to do if Saldi has it' : 'if Saldi has it invoiced, make a credit note (lav kreditnota)');
	}
	$severity = $type === 'order.status' || ($slot !== null && $type === 'fulfillment.upsert') ? 'info' : 'warning';
	$listed = shopify_db_transaction(function () use ($event, $shopId, $orderGid, $type, $link, $message, $severity): bool {
		// the lock a cancellation reserves the link under: a link it made meanwhile is seen here, else it waits and resolves this row
		shopify_db_rows('SELECT pg_advisory_xact_lock(hashtext($1))', array("shopify_order_link:order:$shopId:$orderGid"));
		$now = shopify_order_link($shopId, $orderGid);
		if (array($now['id'] ?? null, $now['ordre_id'] ?? null, $now['state'] ?? null) !== array($link['id'] ?? null, $link['ordre_id'] ?? null, $link['state'] ?? null)) {
			return false;
		}
		shopify_status_list_once($event, 'status.unlinked', "$type:$orderGid", $message, $severity, array('order_gid' => $orderGid));
		return true;
	});
	if (!$listed) {
		throw new ShopifyOrderLinkPending("the link of order $orderGid changed while its event was listed");
	}
	return null;
}

/** Whether the event arrived more than 48 hours ago, so it is no longer waited for. */
function shopify_status_expired(array $event): bool {
	$rows = shopify_db_rows('SELECT received_at <= now() - make_interval(hours => $2) AS expired FROM shopify_events WHERE id = $1',
		array((int)$event['event_row_id'], SHOPIFY_STATUS_DEFER_HOURS));
	return ($rows[0]['expired'] ?? 't') === 't';
}

/**
 * Takes an applied event off the open status.unlinked of $ref, with the listed events that
 * $superseded says the applied data replaces, and resolves the row once none of its listed events
 * is left. The others are applied only by their own replay, so their row stays open until then.
 *
 * @param (callable(int): bool)|null $superseded given a listed event's row id
 */
function shopify_status_unlist(array $event, string $ref, ?callable $superseded = null): void {
	$shopId = (int)$event['shop_id'];
	$id = (int)$event['event_row_id'];
	shopify_db_transaction(function () use ($shopId, $id, $ref, $superseded) {
		$key = shopify_error_key($shopId, 'status.unlinked', $ref);
		shopify_db_rows('SELECT pg_advisory_xact_lock(hashtext($1))', array("shopify_error:$key"));
		$row = shopify_db_rows("SELECT id, correlation->'event_row_ids' AS ids FROM shopify_errors WHERE error_key = $1 AND resolved_at IS NULL", array($key))[0] ?? null;
		if ($row === null) {
			return;
		}
		$ids = json_decode((string)$row['ids'], true);
		$ids = is_array($ids) ? $ids : array();
		$left = array_values(array_filter($ids, fn($listed): bool => (int)$listed !== $id && ($superseded === null || !$superseded((int)$listed))));
		if ($left === array()) {
			shopify_error_resolve_key($shopId, 'status.unlinked', $ref);
		} elseif (count($left) !== count($ids)) {
			shopify_db_rows("UPDATE shopify_errors SET correlation = jsonb_set(correlation, '{event_row_ids}', $2::jsonb) WHERE id = $1",
				array((int)$row['id'], json_encode($left)));
		}
	});
}

/**
 * When the event's order was created: from the body of an order event, else from a stored order
 * event of the same order (Shopify sends ORDERS_UPDATED with every fulfillment and refund). Null
 * when neither has it.
 */
function shopify_status_order_created(array $event, array $body, string $orderGid): ?DateTimeImmutable {
	if (strncmp((string)$event['topic'], 'ORDERS_', 7) !== 0) {
		$rows = shopify_db_rows("SELECT e.payload_b64 FROM shopify_events e JOIN shopify_jobs j ON j.id = e.job_id
			WHERE e.shop_id = $1 AND e.topic LIKE 'ORDERS\\_%' AND j.payload->>'order_gid' = $2 ORDER BY e.id LIMIT 1", array((int)$event['shop_id'], $orderGid));
		$body = isset($rows[0]) ? json_decode((string)base64_decode((string)$rows[0]['payload_b64'], true), true) : null;
	}
	return is_array($body) ? shopify_event_time(shopify_status_text($body['created_at'] ?? null)) : null;
}

/**
 * Opens an error for one event unless that event was listed under the same kind and ref before
 * (its id is kept in the row's correlation event_row_ids, open or resolved), so a replay of the
 * event adds no occurrence and no alarm.
 */
function shopify_status_list_once(array $event, string $kind, string $ref, string $message, string $severity, array $correlation = array()): void {
	$shopId = (int)$event['shop_id'];
	$id = (int)$event['event_row_id'];
	shopify_db_transaction(function () use ($shopId, $id, $kind, $ref, $message, $severity, $correlation) {
		$key = shopify_error_key($shopId, $kind, $ref);
		shopify_db_rows('SELECT pg_advisory_xact_lock(hashtext($1))', array("shopify_error:$key"));
		$listed = array();
		foreach (shopify_db_rows("SELECT correlation->'event_row_ids' AS ids, resolved_at IS NULL AS open FROM shopify_errors WHERE error_key = $1", array($key)) as $row) {
			$ids = json_decode((string)$row['ids'], true);
			$ids = is_array($ids) ? $ids : array();
			if (in_array($id, $ids, true)) {
				return;
			}
			if ($row['open'] === 't') {
				$listed = $ids;
			}
		}
		shopify_error_open($shopId, $kind, $ref, $message, $severity, $correlation + array('event_row_id' => $id, 'event_row_ids' => array_merge($listed, array($id))));
	});
}

/**
 * The stored body of a status event, the order it concerns, and whether the shop's orders flow is
 * on (it may have been switched off after the event was queued; the event is then not applied).
 *
 * @param array{shop_id: int, event_row_id: int, topic: string} $event
 * @return array{body: array<string, mixed>, order_gid: string, on: bool}
 */
function shopify_status_load(array $event): array {
	$on = shopify_db_rows('SELECT 1 FROM shopify_shops WHERE id = $1 AND orders_enabled', array($event['shop_id'])) !== array();
	$rows = shopify_db_rows('SELECT payload_b64 FROM shopify_events WHERE id = $1 AND shop_id = $2', array($event['event_row_id'], $event['shop_id']));
	$body = isset($rows[0]) ? json_decode((string)base64_decode((string)$rows[0]['payload_b64'], true), true) : null;
	$gid = is_array($body) ? shopify_event_order_gid((string)$event['topic'], $body) : null;
	if ($gid === null) {
		throw new LogicException("event {$event['event_row_id']}: no order in the {$event['topic']} body");
	}
	return array('body' => $body, 'order_gid' => $gid, 'on' => $on);
}

/** A Shopify time as UTC 'Y-m-d H:i:s', the form the projections compare; null when absent or not ISO 8601. */
function shopify_status_utc($value): ?string {
	$time = shopify_event_time(is_string($value) ? trim($value) : null);
	return $time === null ? null : $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}

/**
 * Whether data of time $at replaces the stored data: a later time wins, and at the same time the
 * greater body, so webhooks in any order end with the same row and a replay changes nothing.
 */
function shopify_status_newer(?string $at, string $body, ?string $storedAt, string $storedBody): bool {
	if ($at !== $storedAt) {
		return $at !== null && ($storedAt === null || $at > $storedAt);
	}
	return strcmp($body, $storedBody) > 0;
}

/** A body as the projections store and compare it. */
function shopify_status_json(array $value): string {
	return (string)json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

/** A non-empty trimmed text, else null. */
function shopify_status_text($value): ?string {
	return is_scalar($value) && trim((string)$value) !== '' ? trim((string)$value) : null;
}

/** A fulfillment's tracking value: the single field, else the first of its list. */
function shopify_status_first(array $f, string $one, string $list): ?string {
	$values = is_array($f[$list] ?? null) ? array_values($f[$list]) : array();
	return shopify_status_text($f[$one] ?? null) ?? shopify_status_text($values[0] ?? null);
}

/**
 * Projects one fulfillment (REST shape) onto shopify_fulfillments, unless the stored one is newer
 * (its updated_at, else created_at). shipped_at is the fulfillment's created_at; the tracking
 * number and URL are the first when Shopify lists several.
 *
 * @param array<string, mixed> $f
 * @return bool whether the row was written
 */
function shopify_status_upsert_fulfillment(int $shopId, string $orderGid, int $ordreId, array $f): bool {
	$gid = shopify_gid((string)($f['admin_graphql_api_id'] ?? $f['id'] ?? ''), 'Fulfillment');
	$json = shopify_status_json($f);
	$at = shopify_status_utc($f['updated_at'] ?? $f['created_at'] ?? null);
	return shopify_db_transaction(function () use ($shopId, $orderGid, $ordreId, $f, $gid, $json, $at): bool {
		// the row may not exist yet, so FOR UPDATE can't serialize two first writers
		shopify_db_rows('SELECT pg_advisory_xact_lock(hashtext($1))', array("shopify_fulfillment:$shopId:$gid"));
		$stored = shopify_db_rows('SELECT payload_b64 FROM shopify_fulfillments WHERE shop_id = $1 AND fulfillment_gid = $2', array($shopId, $gid));
		if ($stored) {
			$old = (string)base64_decode((string)$stored[0]['payload_b64'], true);
			$o = json_decode($old, true);
			$o = is_array($o) ? $o : array();
			if (!shopify_status_newer($at, $json, shopify_status_utc($o['updated_at'] ?? $o['created_at'] ?? null), $old)) {
				return false;
			}
		}
		shopify_db_rows(
			'INSERT INTO shopify_fulfillments (shop_id, order_gid, fulfillment_gid, ordre_id, status, tracking_company, tracking_number, tracking_url, shipped_at, payload_b64)
			 VALUES ($1, $2, $3, $4, $5, $6, $7, $8, $9, $10)
			 ON CONFLICT (shop_id, fulfillment_gid) DO UPDATE SET order_gid = EXCLUDED.order_gid, ordre_id = EXCLUDED.ordre_id, status = EXCLUDED.status,
				tracking_company = EXCLUDED.tracking_company, tracking_number = EXCLUDED.tracking_number, tracking_url = EXCLUDED.tracking_url,
				shipped_at = EXCLUDED.shipped_at, payload_b64 = EXCLUDED.payload_b64, updated_at = now()',
			array($shopId, $orderGid, $gid, $ordreId, shopify_status_text($f['status'] ?? null), shopify_status_text($f['tracking_company'] ?? null),
				shopify_status_first($f, 'tracking_number', 'tracking_numbers'), shopify_status_first($f, 'tracking_url', 'tracking_urls'),
				shopify_event_time(shopify_status_text($f['created_at'] ?? null)), base64_encode($json))
		);
		return true;
	});
}

/**
 * The amount of a refund: the sum of its successful refund transactions, in the currency of the
 * first of them (else of its first transaction; null without any).
 *
 * @param list<array<string, mixed>> $transactions
 * @return array{amount: string, currency: string|null}
 */
function shopify_refund_amount(array $transactions): array {
	$thousandths = 0;
	$currency = null;
	foreach ($transactions as $t) {
		if (!is_array($t)) {
			continue;
		}
		if (strtolower((string)($t['kind'] ?? '')) === 'refund' && strtolower((string)($t['status'] ?? '')) === 'success') {
			$thousandths += (int)round((float)($t['amount'] ?? 0) * 1000);
			$currency = $currency ?? shopify_status_text($t['currency'] ?? null);
		}
	}
	$currency = $currency ?? shopify_status_text($transactions[0]['currency'] ?? null);
	return array('amount' => sprintf('%.3f', $thousandths / 1000), 'currency' => $currency === null ? null : strtoupper(substr($currency, 0, 3)));
}

/**
 * Projects one refund (REST shape) onto shopify_refunds for WP14 to match: amount, currency, its
 * transactions, state received. A refund WP14 has moved on from received is never rewritten.
 *
 * @param array<string, mixed> $r
 * @return bool whether the row was written
 */
function shopify_status_upsert_refund(int $shopId, string $orderGid, int $ordreId, array $r): bool {
	$gid = shopify_gid((string)($r['admin_graphql_api_id'] ?? $r['id'] ?? ''), 'Refund');
	$json = shopify_status_json($r);
	$at = shopify_status_utc($r['processed_at'] ?? $r['created_at'] ?? null);
	$transactions = array_values(array_filter((array)($r['transactions'] ?? array()), 'is_array'));
	$amount = shopify_refund_amount($transactions);
	return shopify_db_transaction(function () use ($shopId, $orderGid, $ordreId, $r, $gid, $json, $at, $transactions, $amount): bool {
		shopify_db_rows('SELECT pg_advisory_xact_lock(hashtext($1))', array("shopify_refund:$shopId:$gid"));
		$stored = shopify_db_rows('SELECT payload_b64, state FROM shopify_refunds WHERE shop_id = $1 AND refund_gid = $2', array($shopId, $gid));
		if ($stored) {
			$old = (string)base64_decode((string)$stored[0]['payload_b64'], true);
			$o = json_decode($old, true);
			$o = is_array($o) ? $o : array();
			if ($stored[0]['state'] !== 'received' || !shopify_status_newer($at, $json, shopify_status_utc($o['processed_at'] ?? $o['created_at'] ?? null), $old)) {
				return false;
			}
		}
		shopify_db_rows(
			'INSERT INTO shopify_refunds (shop_id, order_gid, refund_gid, ordre_id, amount, currency, transactions_b64, refunded_at, payload_b64)
			 VALUES ($1, $2, $3, $4, $5, $6, $7, $8, $9)
			 ON CONFLICT (shop_id, refund_gid) DO UPDATE SET order_gid = EXCLUDED.order_gid, ordre_id = EXCLUDED.ordre_id, amount = EXCLUDED.amount,
				currency = EXCLUDED.currency, transactions_b64 = EXCLUDED.transactions_b64, refunded_at = EXCLUDED.refunded_at,
				payload_b64 = EXCLUDED.payload_b64, updated_at = now()',
			array($shopId, $orderGid, $gid, $ordreId, $amount['amount'], $amount['currency'], base64_encode(shopify_status_json($transactions)),
				shopify_event_time(shopify_status_text($r['processed_at'] ?? $r['created_at'] ?? null)), base64_encode($json))
		);
		return true;
	});
}

/**
 * Applies a fulfillment event: FULFILLMENTS_CREATE/UPDATE carry one fulfillment, ORDERS_FULFILLED
 * the order with all of them. Status and tracking only (K40).
 *
 * @param array{shop_id: int, event_row_id: int, topic: string} $event
 * @throws ShopifyOrderLinkPending while the order has no Saldi order
 */
function shopify_handle_fulfillment(array $event): void {
	$loaded = shopify_status_load($event);
	$link = $loaded['on'] ? shopify_require_order_link($event, $loaded['order_gid'], $loaded['body']) : null;
	if ($link === null) {
		return;
	}
	$body = $loaded['body'];
	$list = strncmp((string)$event['topic'], 'ORDERS_', 7) === 0 ? (array)($body['fulfillments'] ?? array()) : array($body);
	shopify_db_transaction(function () use ($event, $link, $list) {
		foreach ($list as $f) {
			if (is_array($f)) {
				shopify_status_upsert_fulfillment((int)$event['shop_id'], (string)$link['order_gid'], (int)$link['ordre_id'], $f);
			}
		}
	});
	shopify_status_unlist($event, 'fulfillment.upsert:' . $loaded['order_gid']);
}

/**
 * Applies an ORDERS_UPDATED event: the order's financial and fulfillment status and the delivery
 * date EasyRoutes wrote on it, with its updated_at, in the link's flags (namespace status) and the
 * date also in easyroutes_levdato, unless the stored status is newer. The fulfillments themselves
 * come with their own events. When the newest stored financial status is one of
 * SHOPIFY_STATUS_LOST_AUTHORIZATION, it opens 'lav kreditnota' (order.authorization) once per
 * order: a later update, a replay or a row the person has resolved does not open it again. An
 * update of a cancelled order (cancelled_at in its body) leaves that to the cancellation.
 *
 * @param array{shop_id: int, event_row_id: int, topic: string} $event
 * @throws ShopifyOrderLinkPending while the order has no Saldi order
 */
function shopify_handle_order_updated(array $event): void {
	$loaded = shopify_status_load($event);
	$link = $loaded['on'] ? shopify_require_order_link($event, $loaded['order_gid'], $loaded['body']) : null;
	if ($link === null) {
		return;
	}
	$status = shopify_status_of($loaded['body']);
	$stored = shopify_db_transaction(function () use ($link, $status): array {
		$row = shopify_db_rows("SELECT flags->'status' AS status FROM shopify_order_links WHERE id = $1 FOR UPDATE", array((int)$link['id']));
		$stored = json_decode((string)($row[0]['status'] ?? ''), true);
		if (is_array($stored)) {
			// the date is part of the status, so a tie on updated_at is decided over it too; a status stored before the date
			// was read has no such key and counts as one without a date, so both are always compared in the same shape
			$stored += array('easyroutes_levdato' => null);
			ksort($stored); // jsonb reorders the keys; $status is built in key order
			if (!shopify_status_order_newer($status, $stored)) {
				return $stored;
			}
		}
		// the date follows the newest body, as the status does: one that no longer carries it clears it
		shopify_db_rows('UPDATE shopify_order_links SET flags = flags || $2::jsonb, easyroutes_levdato = $3, updated_at = now() WHERE id = $1',
			array((int)$link['id'], shopify_link_json(array('status' => $status)), $status['easyroutes_levdato']));
		return $status;
	});
	$financial = strtolower((string)($stored['financial_status'] ?? ''));
	// the newest status, so a void that arrives after the order was paid again lists nothing; a cancellation asks for its credit note itself
	if (in_array($financial, SHOPIFY_STATUS_LOST_AUTHORIZATION, true) && shopify_status_text($loaded['body']['cancelled_at'] ?? null) === null) {
		shopify_status_lost_authorization($event, $link, $financial, $loaded['body']);
	}
	// a listed status no newer than the stored one is replaced by it
	shopify_status_unlist($event, 'order.status:' . $loaded['order_gid'], function (int $listed) use ($stored): bool {
		$rows = shopify_db_rows('SELECT payload_b64 FROM shopify_events WHERE id = $1', array($listed));
		$body = isset($rows[0]) ? json_decode((string)base64_decode((string)$rows[0]['payload_b64'], true), true) : null;
		if (!is_array($body)) {
			return false;
		}
		return !shopify_status_order_newer(shopify_status_of($body), $stored);
	});
}

/**
 * Lists an imported order whose card authorization was voided or expired, once per order (open or
 * resolved): Saldi invoiced it as paid on the card, and that money will not come.
 */
function shopify_status_lost_authorization(array $event, array $link, string $financial, array $body): void {
	$shopId = (int)$event['shop_id'];
	$gid = (string)$link['order_gid'];
	shopify_db_transaction(function () use ($event, $link, $financial, $body, $shopId, $gid) {
		$key = shopify_error_key($shopId, 'order.authorization', $gid);
		shopify_db_rows('SELECT pg_advisory_xact_lock(hashtext($1))', array("shopify_error:$key"));
		if (shopify_db_rows('SELECT 1 FROM shopify_errors WHERE error_key = $1', array($key)) !== array()) {
			return;
		}
		// cancelled meanwhile (the cancellation asks for the credit note itself), whatever this older body says
		$now = shopify_db_rows('SELECT cancelled_at FROM shopify_order_links WHERE id = $1 FOR UPDATE', array((int)$link['id']))[0] ?? null;
		if ($now === null || $now['cancelled_at'] !== null
			|| shopify_db_rows('SELECT 1 FROM shopify_errors WHERE error_key = $1', array(shopify_error_key($shopId, 'status.credit_note', $gid))) !== array()) {
			return;
		}
		$name = shopify_status_text($body['name'] ?? null) ?? (string)($link['order_name'] ?? $gid);
		$ordrenr = shopify_db_rows('SELECT ordrenr FROM ordrer WHERE id = $1', array((int)$link['ordre_id']))[0]['ordrenr'] ?? $link['ordre_id'];
		$invoiced = shopify_status_invoiced($link) ? 'was invoiced' : 'is being invoiced (its import resumes)';
		shopify_error_open($shopId, 'order.authorization', $gid, "Shopify order $name: the card payment is $financial and will not be captured."
			. " Saldi order $ordrenr $invoiced as paid on the card when it was authorized: lav kreditnota (make a credit note for it in Saldi)"
			. ' and collect the payment another way, or cancel the order', 'error',
			array('event_row_id' => (int)$event['event_row_id'], 'order_gid' => $gid, 'ordre_id' => (int)$link['ordre_id']));
	});
}

/**
 * The route's delivery date written on the order: its note attribute SHOPIFY_EASYROUTES_DATE_ATTRIBUTE (the name in any
 * case) as Y-m-d, or null when the order has none or it holds no valid date. A store order for pickup (Leveringstype
 * afhentning) is never routed by EasyRoutes, so it has none.
 */
function shopify_status_easyroutes_date(array $body): ?string {
	foreach ((array)($body['note_attributes'] ?? array()) as $attribute) {
		if (is_array($attribute) && strcasecmp(trim((string)($attribute['name'] ?? '')), SHOPIFY_STATUS_DELIVERY_TYPE_ATTRIBUTE) === 0
			&& strcasecmp(trim((string)($attribute['value'] ?? '')), SHOPIFY_STORE_ORDER_TYPE_VALUES['afhentning']) === 0) {
			return null;
		}
	}
	foreach ((array)($body['note_attributes'] ?? array()) as $attribute) {
		if (is_array($attribute) && strcasecmp(trim((string)($attribute['name'] ?? '')), SHOPIFY_EASYROUTES_DATE_ATTRIBUTE) === 0) {
			$value = trim((string)($attribute['value'] ?? ''));
			$date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
			return $date !== false && $date->format('Y-m-d') === $value ? $value : null;
		}
	}
	return null;
}

/**
 * Whether order status $status replaces the stored one: the later updated_at, as shopify_status_newer() decides. On a tie,
 * a status that has the EasyRoutes date wins over one that has none, else an update in the same second as EasyRoutes' write
 * would clear the date; otherwise the greater body. Both carry the date key (null for none).
 */
function shopify_status_order_newer(array $status, array $stored): bool {
	if (($status['updated_at'] ?? null) === ($stored['updated_at'] ?? null)
		&& (($status['easyroutes_levdato'] ?? null) === null) !== (($stored['easyroutes_levdato'] ?? null) === null)) {
		return ($status['easyroutes_levdato'] ?? null) !== null;
	}
	return shopify_status_newer($status['updated_at'] ?? null, shopify_status_json($status), $stored['updated_at'] ?? null, shopify_status_json($stored));
}

/** What the link keeps of an order body under flags.status, in key order: its status and the EasyRoutes date. */
function shopify_status_of(array $body): array {
	return array('easyroutes_levdato' => shopify_status_easyroutes_date($body), 'financial_status' => shopify_status_text($body['financial_status'] ?? null),
		'fulfillment_status' => shopify_status_text($body['fulfillment_status'] ?? null), 'updated_at' => shopify_status_utc($body['updated_at'] ?? null));
}

/**
 * The legacy slot of the shop when its legacy intake may have imported an order created at
 * $createdAt: the slot's intake is still open (coexistence.php, as the import's admission reads
 * it), or the order is older than the shop's go_live_at. Null otherwise: a shop cut over keeps
 * its legacy_slot, and its orders since go-live came only through the Shopify import.
 */
function shopify_status_legacy_may_have(int $shopId, ?DateTimeImmutable $createdAt): ?int {
	$shop = shopify_db_rows('SELECT legacy_slot, $2::timestamp < go_live_at AS before_go_live FROM shopify_shops WHERE id = $1', array($shopId, $createdAt))[0] ?? null;
	if ($shop === null || $shop['legacy_slot'] === null) {
		return null;
	}
	$slot = (int)$shop['legacy_slot'];
	return shopify_legacy_enabled(array('now' => time()), $slot, 'intake') || $shop['before_go_live'] === 't' ? $slot : null;
}

/** Whether the link's Saldi order is invoiced (status 3 or more), whatever state the import's link has reached. */
function shopify_status_invoiced(array $link): bool {
	$rows = shopify_db_rows('SELECT status FROM ordrer WHERE id = $1', array((int)$link['ordre_id']));
	return isset($rows[0]) && (int)$rows[0]['status'] >= 3;
}

/**
 * Applies an ORDERS_CANCELLED event, once per order (the link's cancelled_at). An order never
 * imported gets a web link in state cancelled, so a later import finds it and does not create
 * the order; listed as info, or as a warning to look for the order when the legacy intake may
 * have imported it (shopify_status_legacy_may_have()). An imported order is waited for until it
 * has its Saldi order (as shopify_require_order_link() waits). Then cancelled_at is set, and an
 * invoiced order opens 'lav kreditnota' (status.credit_note) on the error list, unless a lost
 * authorization already asked for it (order.authorization, open or resolved). An order not
 * invoiced yet opens a warning at once not to ship or invoice it (status.cancelled), and the
 * cancellation waits up to 48 hours for an invoice, which turns the warning into 'lav kreditnota'.
 * With the orders flow off it is not applied and is listed as a warning (ref <order gid>:flow_off),
 * resolved once a later run handles the cancellation (anything but a wait for the Saldi order).
 * The credit note itself is WP14's; nothing is posted here.
 *
 * @param array{shop_id: int, event_row_id: int, topic: string} $event
 * @throws ShopifyOrderLinkPending while the imported order has no Saldi order or is not invoiced yet
 */
function shopify_handle_order_cancelled(array $event): void {
	$loaded = shopify_status_load($event);
	$shopId = (int)$event['shop_id'];
	$gid = $loaded['order_gid'];
	$name = shopify_status_text($loaded['body']['name'] ?? null) ?? $gid;
	if (!$loaded['on']) {
		shopify_status_list_once($event, 'status.cancelled', "$gid:flow_off", "Shopify order $name was cancelled while the orders flow of the shop is off and was not applied:"
			. ' check its Saldi order and make a credit note if it is invoiced (lav kreditnota)', 'warning', array('order_gid' => $gid));
		return;
	}
	$at = shopify_event_time(shopify_status_text($loaded['body']['cancelled_at'] ?? null)) ?? new DateTimeImmutable('now');
	$correlation = array('event_row_id' => (int)$event['event_row_id'], 'order_gid' => $gid);
	if (in_array(shopify_order_link($shopId, $gid)['state'] ?? null, array(null, 'refused'), true)) {
		$slot = shopify_status_legacy_may_have($shopId, shopify_event_time(shopify_status_text($loaded['body']['created_at'] ?? null)));
		shopify_db_transaction(function () use ($shopId, $gid, $name, $at, $correlation, $slot) {
			$reserved = shopify_reserve_order_link($shopId, $gid, 'web', array('order_name' => $name, 'state' => 'cancelled'));
			if ($reserved['created'] || $reserved['state'] === 'refused') { // else the import reserved it first, and it is waited for below
				shopify_advance_order_link($reserved['id'], 'cancelled', array('cancelled_at' => $at));
				$message = "Shopify order $name was cancelled before the Shopify import created it; it is recorded as cancelled and is not imported";
				if ($slot !== null) {
					$message .= ". The shop has a legacy integration (slot $slot), whose intake may have imported it: look for the order in Saldi and make a credit note if it is invoiced (lav kreditnota)";
				}
				shopify_error_open($shopId, 'status.cancelled', $gid, $message, $slot === null ? 'info' : 'warning', $correlation);
				foreach (array('fulfillment.upsert', 'order.status', 'refund.upsert') as $type) {
					shopify_error_resolve_key($shopId, 'status.unlinked', "$type:$gid");
				}
			}
		});
	}
	// a replay: a link cancelled before the import is not waited for
	$link = shopify_require_order_link($event, $gid, $loaded['body']);
	shopify_error_resolve_key($shopId, 'status.cancelled', "$gid:flow_off");
	if ($link === null) {
		return;
	}
	$invoiced = shopify_db_transaction(function () use ($shopId, $gid, $name, $at, $link, $correlation): bool {
		$first = shopify_db_rows('SELECT cancelled_at FROM shopify_order_links WHERE id = $1 FOR UPDATE', array((int)$link['id']))[0]['cancelled_at'] === null;
		if ($first) {
			shopify_db_rows('UPDATE shopify_order_links SET cancelled_at = $2, updated_at = now() WHERE id = $1', array((int)$link['id'], $at));
		}
		$ordrenr = shopify_db_rows('SELECT ordrenr FROM ordrer WHERE id = $1', array((int)$link['ordre_id']))[0]['ordrenr'] ?? $link['ordre_id'];
		$when = $at->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i');
		$correlation += array('ordre_id' => (int)$link['ordre_id']);
		if (!shopify_status_invoiced($link)) {
			if ($first) {
				shopify_error_open($shopId, 'status.cancelled', $gid, "Shopify order $name was cancelled on $when; Saldi order $ordrenr is not invoiced:"
					. ' do not ship or invoice it, and make a credit note (lav kreditnota) if it is invoiced after all', 'warning', $correlation);
			}
			return false;
		}
		// a lost authorization (order.authorization, open or resolved) already asked for this invoice's credit note; it checks
		// cancelled_at under the same link lock, so one of the two asks
		if (shopify_db_rows('SELECT 1 FROM shopify_errors WHERE error_key IN ($1, $2)', array(shopify_error_key($shopId, 'status.credit_note', $gid),
				shopify_error_key($shopId, 'order.authorization', $gid))) === array()) {
			shopify_error_open($shopId, 'status.credit_note', $gid, "Shopify order $name was cancelled on $when"
				. "; Saldi order $ordrenr is invoiced: lav kreditnota (make a credit note for it in Saldi)", 'error', $correlation);
		}
		shopify_error_resolve_key($shopId, 'status.cancelled', $gid);
		return true;
	});
	shopify_status_unlist($event, "order.cancelled:$gid");
	if (!$invoiced && !shopify_status_expired($event)) {
		throw new ShopifyOrderLinkPending("Saldi order {$link['ordre_id']} of $gid is not invoiced yet");
	}
}

/**
 * Applies a REFUNDS_CREATE event: the refund projection for WP14. Matching it to a credit note is
 * WP14's. With the orders flow off it is not stored and is listed as a warning (ref <refund
 * gid>:flow_off), resolved once a later run handles the refund.
 *
 * @param array{shop_id: int, event_row_id: int, topic: string} $event
 * @throws ShopifyOrderLinkPending while the order has no Saldi order
 */
function shopify_handle_refund(array $event): void {
	$loaded = shopify_status_load($event);
	$shopId = (int)$event['shop_id'];
	$refundGid = shopify_gid((string)($loaded['body']['admin_graphql_api_id'] ?? $loaded['body']['id'] ?? ''), 'Refund');
	if (!$loaded['on']) {
		shopify_status_list_once($event, 'status.refund', "$refundGid:flow_off", "Shopify refund $refundGid of order {$loaded['order_gid']} came while the orders flow of the shop"
			. ' is off and was not stored: replay its event once the flow is on', 'warning', array('order_gid' => $loaded['order_gid']));
		return;
	}
	$link = shopify_require_order_link($event, $loaded['order_gid'], $loaded['body']);
	shopify_error_resolve_key($shopId, 'status.refund', "$refundGid:flow_off");
	if ($link !== null) {
		shopify_status_upsert_refund($shopId, (string)$link['order_gid'], (int)$link['ordre_id'], $loaded['body']);
		shopify_status_unlist($event, 'refund.upsert:' . $loaded['order_gid']);
	}
}

/** Runs a status handler for a claimed job: done, or a yield of five minutes while its order has no Saldi order. */
function shopify_status_job(callable $handler, array $job): array {
	try {
		$handler(array('shop_id' => (int)$job['shop_id'], 'event_row_id' => (int)($job['payload']['event_row_id'] ?? 0), 'topic' => (string)($job['payload']['topic'] ?? '')));
	} catch (ShopifyOrderLinkPending $e) {
		return array('outcome' => 'yield', 'run_after' => SHOPIFY_STATUS_DEFER_SECONDS);
	}
	return array('outcome' => 'done');
}

/** Job fulfillment.upsert (prio 25). */
function shopify_fulfillment_upsert_job(array $job, float $deadline, callable $heartbeat): array {
	return shopify_status_job('shopify_handle_fulfillment', $job);
}

/** Job order.status (prio 25). */
function shopify_order_status_job(array $job, float $deadline, callable $heartbeat): array {
	return shopify_status_job('shopify_handle_order_updated', $job);
}

/** Job order.cancelled (prio 25). */
function shopify_order_cancelled_job(array $job, float $deadline, callable $heartbeat): array {
	return shopify_status_job('shopify_handle_order_cancelled', $job);
}

/** Job refund.upsert (prio 25). */
function shopify_refund_upsert_job(array $job, float $deadline, callable $heartbeat): array {
	return shopify_status_job('shopify_handle_refund', $job);
}
