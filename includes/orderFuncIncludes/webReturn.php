<?php
// --- includes/orderFuncIncludes/webReturn.php ---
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
// but WITHOUT ANY KIND OF CLAIM OR WARRANTY.
// See GNU General Public License for more details.
//
// Copyright (c) 2003-2026 Danosoft ApS
// ----------------------------------------------------------------------
// "Retur af webordre" in the POS (SD-882): the seller finds an invoiced web order, picks the lines and quantities the
// customer brings back and whether each goes back on stock. The return becomes a DK credit note on the web order, so
// credit_remaining() holds it together with the office's credit notes and credit.publish notes it on the Shopify order.
//
// History:
// 20261215 CL/SS SD-882 Created: lookup, line picker, the refund and its methods, and the box12 gate.
// 20261216 CL/SS SD-882 A follow item (varer.folgevare) goes back with its item, as on the office's credit note.
// 20261216 CL/SS SD-882 A line is held to the amount left on it, so a dekort the office gave is not paid out again.

include_once(__DIR__ . '/creditService.php');
include_once(__DIR__ . '/../database/compatibility.php'); # db_table_exists()

const WEB_RETURN_MAX_HITS = 20;

/**
 * The till counts a DK return only when debtor orders handed in at the register are on (POS box12, as findBoxSale.php
 * reads it), so "Retur af webordre" starts only then.
 */
function web_return_allowed(int $regnaar): bool
{
	$r = db_fetch_array(db_select("select box12 from grupper where art = 'POS' and kodenr = '2' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
	return $r && trim((string)$r['box12']) !== '';
}

/**
 * Invoiced web orders matching the seller's search: the Shopify order name (HML1240 or #HML1240, any case) or the
 * invoice number. Newest first, at most WEB_RETURN_MAX_HITS.
 *
 * @return list<array{id:int, ordrenr:int, fakturanr:string, order_name:string, firmanavn:string, fakturadate:string, sum:float, moms:float}>
 */
function web_return_find(string $search): array
{
	$search = ltrim(trim($search), '#');
	if ($search === '') {
		return array();
	}
	$name = db_escape_string(mb_strtolower($search));
	return web_return_orders("(lower(ltrim(coalesce(o.kundeordnr, ''), '#')) = '$name' or o.fakturanr = '" . db_escape_string($search) . "')");
}

/** The web order the seller picked, while it is still an invoiced web order; null otherwise. */
function web_return_order(int $orderId): ?array
{
	return web_return_orders("o.id = '$orderId'")[0] ?? null;
}

/** Invoiced web orders (art DO, with an invoice number and a web link from the Shopify import) that also meet $where. */
function web_return_orders(string $where): array
{
	if (!db_table_exists('shopify_order_links')) {
		return array();
	}
	$qtxt = "select o.id, o.ordrenr, o.fakturanr, o.kundeordnr, o.firmanavn, o.fakturadate, o.sum, o.moms from ordrer o";
	$qtxt .= " where o.art = 'DO' and o.status >= 3 and coalesce(o.fakturanr, '') != ''";
	$qtxt .= " and exists (select 1 from shopify_order_links l where l.ordre_id = o.id and l.direction = 'web')";
	$qtxt .= " and $where order by o.id desc limit " . WEB_RETURN_MAX_HITS;
	$orders = array();
	$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		$orders[] = array(
			'id' => (int)$r['id'],
			'ordrenr' => (int)$r['ordrenr'],
			'fakturanr' => (string)$r['fakturanr'],
			'order_name' => (string)$r['kundeordnr'],
			'firmanavn' => (string)$r['firmanavn'],
			'fakturadate' => (string)$r['fakturadate'],
			'sum' => (float)$r['sum'],
			'moms' => (float)$r['moms'],
		);
	}
	return $orders;
}

/**
 * The lines of a web order the customer can still bring back: those the Kredit copy takes, with a quantity left after
 * every credit note on the order, drafts included. lager is where the line was drawn from; a restocked return goes
 * back there (doc/shopify/procedure-delkreditering.md, Eksempel B).
 *
 * unit_amount is what one unit cost the customer: the invoice price after the line's discount, with the line's VAT
 * (the order's rate when the line has none).
 *
 * @return list<array{line_id:int, varenr:string, beskrivelse:string, unit_amount:float, lager:int, remaining_antal:float}>
 */
function web_return_lines(int $orderId): array
{
	$left = array_filter(credit_remaining($orderId, 0, false, true), static fn(array $line): bool => $line['qty_sign'] > 0 && credit_line_left($line));
	if (!$left) {
		return array();
	}
	$lines = array();
	$qtxt = "select ol.id, ol.varenr, ol.beskrivelse, ol.pris, ol.rabat, ol.rabatart, ol.procent, ol.lager,";
	$qtxt .= " coalesce(ol.momssats, o.momssats) as momssats from ordrelinjer ol, ordrer o";
	$qtxt .= " where o.id = ol.ordre_id and ol.id in (" . implode(',', array_keys($left)) . ") order by ol.posnr, ol.id";
	$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		$unitNet = credit_line_net(array_merge($r, array('antal' => 1)));
		$lines[] = array(
			'line_id' => (int)$r['id'],
			'varenr' => (string)$r['varenr'],
			'beskrivelse' => (string)$r['beskrivelse'],
			'unit_amount' => round($unitNet * (1 + (float)$r['momssats'] / 100), 3),
			'unit_net' => $unitNet,
			'momssats' => (float)$r['momssats'],
			'lager' => (int)$r['lager'],
			'remaining_antal' => $left[(int)$r['id']]['remaining_antal'],
			'remaining_amount' => $left[(int)$r['id']]['remaining_amount'],
			'followers' => array(),
		);
	}
	$followers = web_return_followers($orderId);
	foreach ($lines as $i => $line) {
		$lines[$i]['followers'] = $followers[$line['line_id']] ?? array();
	}
	return $lines;
}

/**
 * The follow items on the web order (varer.folgevare: a fee or a deposit the invoice added for an item, on a line
 * marked folgevare = -the item's line), by the item's line id. Each comes back with what it adds per unit of its item,
 * so a returned item takes its follow items along as the office's credit note does.
 *
 * @return array<int, list<array{line_id:int, varenr:string, beskrivelse:string, per_unit:float, unit_amount:float, unit_net:float, momssats:float, remaining_amount:float}>>
 */
function web_return_followers(int $orderId): array
{
	$followers = array();
	$left = credit_remaining($orderId, 0, false);
	$qtxt = "select f.id, f.varenr, f.beskrivelse, f.antal, f.pris, f.rabat, f.rabatart, f.procent, -f.folgevare as main_id, m.antal as main_antal,";
	$qtxt .= " coalesce(f.momssats, o.momssats) as momssats from ordrelinjer f, ordrelinjer m, ordrer o";
	$qtxt .= " where f.ordre_id = '$orderId' and f.folgevare < 0 and m.id = -f.folgevare and m.ordre_id = f.ordre_id";
	$qtxt .= " and o.id = f.ordre_id and m.antal > 0 and f.antal != 0 order by f.posnr, f.id";
	$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		$perUnit = (float)$r['antal'] / (float)$r['main_antal'];
		$unitNet = credit_line_net(array_merge($r, array('antal' => 1)));
		$followers[(int)$r['main_id']][] = array(
			'line_id' => (int)$r['id'],
			'varenr' => (string)$r['varenr'],
			'beskrivelse' => (string)$r['beskrivelse'],
			'per_unit' => $perUnit,
			'unit_amount' => round($unitNet * (1 + (float)$r['momssats'] / 100), 3),
			'unit_net' => $unitNet,
			'momssats' => (float)$r['momssats'],
			'remaining_amount' => (float)($left[(int)$r['id']]['remaining_amount'] ?? 0),
		);
	}
	return $followers;
}

/**
 * Checks the seller's picks against what is left on the web order. $picks maps an order line's id to
 * ['antal' => quantity brought back, 'restock' => back on stock]; a quantity of 0 drops the line.
 * Returns the picks to credit, or the first problem: 'nothing_picked', or 'unknown_line', 'bad_quantity' or 'too_many'
 * with the line's id.
 *
 * @param array<int, array{antal:mixed, restock?:mixed}> $picks
 * @return array{ok:true, picks:array<int, array{antal:float, restock:bool}>}|array{ok:false, error:string, line_id?:int}
 */
function web_return_check_picks(int $orderId, array $picks): array
{
	$left = array();
	foreach (web_return_lines($orderId) as $line) {
		$left[$line['line_id']] = $line['remaining_antal'];
	}
	$checked = array();
	foreach ($picks as $lineId => $pick) {
		$antal = round((float)str_replace(',', '.', (string)($pick['antal'] ?? 0)), 3);
		if ($antal == 0.0) {
			continue;
		}
		if (!isset($left[(int)$lineId])) {
			$own = db_fetch_array(db_select("select id from ordrelinjer where id = '" . (int)$lineId . "' and ordre_id = '$orderId'", __FILE__ . " linje " . __LINE__));
			return array('ok' => false, 'error' => $own ? 'too_many' : 'unknown_line', 'line_id' => (int)$lineId);
		}
		if ($antal < 0) {
			return array('ok' => false, 'error' => 'bad_quantity', 'line_id' => (int)$lineId);
		}
		if ($antal > $left[(int)$lineId] + 0.0005) {
			return array('ok' => false, 'error' => 'too_many', 'line_id' => (int)$lineId);
		}
		$checked[(int)$lineId] = array('antal' => $antal, 'restock' => !empty($pick['restock']));
	}
	if (!$checked) {
		return array('ok' => false, 'error' => 'nothing_picked');
	}
	return array('ok' => true, 'picks' => $checked);
}

/**
 * What the customer gets back for checked picks (web_return_check_picks()), with VAT, rounded to øre.
 * Each line is held to the amount left on it, as credit_hold_to_remaining() holds the credit note, so a dekort the
 * office has already given is not paid out again.
 *
 * @param array<int, array{antal:float}> $picks
 */
function web_return_refund_amount(int $orderId, array $picks): float
{
	$amount = 0.0;
	foreach (web_return_lines($orderId) as $line) {
		if (isset($picks[$line['line_id']])) {
			$qty = (float)$picks[$line['line_id']]['antal'];
			$amount += web_return_held_amount($qty, $line);
			foreach ($line['followers'] as $follower) {
				$amount += web_return_held_amount($qty * $follower['per_unit'], $follower);
			}
		}
	}
	return round($amount, 2);
}

/**
 * One credit line's amount with VAT for $qty units, held to the net amount left on the invoice line. Over it, the
 * price is cut toward zero to 3 decimals, as credit_hold_to_remaining() writes it.
 */
function web_return_held_amount(float $qty, array $line): float
{
	$net = $qty * $line['unit_net'];
	$left = max(0.0, (float)$line['remaining_amount']);
	if ($net > $left + 0.0005 && $qty > 0) {
		$net = $qty * floor($left / $qty * 1000 + 1e-9) / 1000;
	}
	return $net * (1 + $line['momssats'] / 100);
}

/**
 * How the till can pay the customer back: cash, and the cards set up for the registers (POS box5, as findBoxSale.php
 * reads it).
 *
 * @return list<string>
 */
function web_return_refund_methods(int $regnaar): array
{
	$methods = array('Kontant');
	$r = db_fetch_array(db_select("select box4, box5 from grupper where art = 'POS' and kodenr = '1' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
	if ($r) {
		$cards = array_slice(explode(chr(9), (string)$r['box5']), 0, (int)$r['box4']);
		foreach ($cards as $card) {
			if (trim($card) !== '') {
				$methods[] = trim($card);
			}
		}
	}
	return $methods;
}

/**
 * Makes the return: a DK credit note on the web order with the checked picks, paid back at register $kasse by $method,
 * delivered and invoiced in one transaction, as the office's "paid at the till" orders are (felt_1 the payment,
 * felt_2 the amount, felt_5 the register). bogfor() writes the till's payment row, so the till's count holds the refund.
 * The picks are checked again under the invoice's lock, so two tills can't return the same unit.
 * Needs includes/ordrefunc.php. Returns the credit note's id and invoice number, or the first problem: a pick error
 * from web_return_check_picks(), 'not_a_web_order', 'not_allowed', 'no_register', 'unknown_method', or the posting's
 * own message.
 *
 * @param array<int, array{antal:mixed, restock?:mixed}> $picks
 * @return array{ok:true, credit_id:int, fakturanr:string, amount:float}|array{ok:false, error:string, line_id?:int}
 */
function web_return_create(int $orderId, array $picks, string $method, int $kasse, int $regnaar, string $user): array
{
	if (!web_return_allowed($regnaar)) {
		return array('ok' => false, 'error' => 'not_allowed');
	}
	if ($kasse < 1) {
		return array('ok' => false, 'error' => 'no_register');
	}
	if (!in_array($method, web_return_refund_methods($regnaar), true)) {
		return array('ok' => false, 'error' => 'unknown_method');
	}
	transaktion('begin');
	db_select("select id from ordrer where id = '$orderId' for update", __FILE__ . " linje " . __LINE__);
	if (!web_return_order($orderId)) {
		transaktion('rollback');
		return array('ok' => false, 'error' => 'not_a_web_order');
	}
	$checked = web_return_check_picks($orderId, $picks);
	if (!$checked['ok']) {
		transaktion('rollback');
		return $checked;
	}
	$creditId = web_return_create_note($orderId, $kasse, $user);
	$followers = web_return_followers($orderId);
	foreach ($checked['picks'] as $lineId => $pick) {
		$creditLineId = web_return_copy_line($orderId, $creditId, $lineId, -$pick['antal'], null, $user, $pick['restock']);
		foreach ($followers[$lineId] ?? array() as $follower) {
			web_return_copy_line($orderId, $creditId, $follower['line_id'], -$pick['antal'] * $follower['per_unit'], -$creditLineId, $user, $pick['restock']);
		}
	}
	credit_hold_to_remaining($creditId);
	momsupdat($creditId);
	$r = db_fetch_array(db_select("select sum, moms from ordrer where id = '$creditId'", __FILE__ . " linje " . __LINE__));
	$amount = round((float)$r['sum'] + (float)$r['moms'], 2);
	db_modify("update ordrer set felt_1 = '" . db_escape_string($method) . "', felt_2 = '$amount' where id = '$creditId'", __FILE__ . " linje " . __LINE__);
	$svar = levering($creditId, 'on', NULL, 'on');
	if ($svar === 'OK') {
		$svar = bogfor($creditId, 'on', false, true);
	}
	if ($svar !== 'OK') {
		transaktion('rollback');
		return array('ok' => false, 'error' => (string)$svar);
	}
	web_return_mark_store_return($orderId, $creditId, $kasse, $regnaar);
	transaktion('commit');
	$r = db_fetch_array(db_select("select fakturanr from ordrer where id = '$creditId'", __FILE__ . " linje " . __LINE__));
	return array('ok' => true, 'credit_id' => $creditId, 'fakturanr' => (string)$r['fakturanr'], 'amount' => $amount);
}

/**
 * Copies invoice line $lineId onto the credit note with quantity $antal (negative), linked back by kred_linje_id, and
 * marks it back on stock or not. A follow item's copy gets $folgevare, -the copied item's line, as on the invoice;
 * with null the line keeps its own.
 * Returns the new line's id.
 */
function web_return_copy_line(int $orderId, int $creditId, int $lineId, float $antal, ?int $folgevare, string $user, bool $restock): int
{
	$qtxt = "insert into ordrelinjer (ordre_id, kred_linje_id, antal, leveres, leveret, oprettet_af, folgevare, varenr, beskrivelse, enhed, posnr,";
	$qtxt .= " pris, vat_price, rabat, lev_varenr, vare_id, momsfri, momssats, vat_account, kostpris, samlevare, projekt, m_rabat,";
	$qtxt .= " rabatgruppe, kdo, rabatart, variant_id, procent, omvbet, saet, fast_db, afd, lager, barcode)";
	$qtxt .= " select '$creditId', id, '$antal', '$antal', 0, '" . db_escape_string($user) . "', " . ($folgevare === null ? 'folgevare' : "'$folgevare'") . ",";
	$qtxt .= " varenr, beskrivelse, enhed, posnr, pris, vat_price, rabat, lev_varenr, vare_id, momsfri, momssats, vat_account, kostpris,";
	$qtxt .= " samlevare, projekt, m_rabat, rabatgruppe, kdo, rabatart, variant_id, procent, omvbet, saet, fast_db, afd, lager, barcode";
	$qtxt .= " from ordrelinjer where id = '$lineId' and ordre_id = '$orderId'";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	$r = db_fetch_array(db_select("select max(id) as id from ordrelinjer where ordre_id = '$creditId' and kred_linje_id = '$lineId'", __FILE__ . " linje " . __LINE__));
	credit_apply_line_choice((int)$r['id'], 0, $restock);
	return (int)$r['id'];
}

/**
 * The credit note's head: the web order's customer, addresses, currency, VAT and department (Q5: a credit note posts on
 * the department of the order it credits), dated today and paid at register $kasse. No invoice mail.
 */
function web_return_create_note(int $orderId, int $kasse, string $user): int
{
	$ordrenr = get_next_order_number('DO', false);
	$today = date('Y-m-d');
	$copy = "konto_id, kontonr, kundeordnr, firmanavn, addr1, addr2, postnr, bynavn, land, kontakt, lev_navn, lev_addr1, lev_addr2,";
	$copy .= " lev_postnr, lev_bynavn, lev_kontakt, lev_land, lev_email, betalingsdage, betalingsbet, cvrnr, ean, institution, email,";
	$copy .= " phone, momssats, lev_adr, valuta, valutakurs, projekt, sprog, pbs, afd, procenttillag, omvbet";
	$qtxt = "insert into ordrer (ordrenr, art, kred_ord_id, status, ordredate, levdate, fakturadate, ref, mail_fakt, restordre,";
	$qtxt .= " felt_1, felt_2, felt_3, felt_4, felt_5, $copy)";
	$qtxt .= " select '$ordrenr', 'DK', id, 0, '$today', '$today', '$today', '" . db_escape_string($user) . "', '', 0,";
	$qtxt .= " '', '0', '', '0', '$kasse', $copy from ordrer where id = '$orderId'";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	$r = db_fetch_array(db_select("select max(id) as id from ordrer where kred_ord_id = '$orderId' and art = 'DK' and ordrenr = '$ordrenr'", __FILE__ . " linje " . __LINE__));
	return (int)$r['id'];
}

/** The store a register stands in: its department's name (POS box3, then AFD), else "kasse <n>". */
function web_return_store_name(int $kasse, int $regnaar): string
{
	$r = db_fetch_array(db_select("select box3 from grupper where art = 'POS' and kodenr = '1' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
	$afd = (int)(explode(chr(9), (string)($r['box3'] ?? ''))[$kasse - 1] ?? 0);
	if ($afd && $r = db_fetch_array(db_select("select beskrivelse from grupper where art = 'AFD' and kodenr = '$afd'", __FILE__ . " linje " . __LINE__))) {
		if (trim((string)$r['beskrivelse']) !== '') {
			return trim((string)$r['beskrivelse']);
		}
	}
	return "kasse $kasse";
}

/**
 * Marks credit note $creditId as a till return on the web order's Shopify link, so credit.publish words its note line
 * "Returneret i butik <butik>: ..., refunderet i butik" and tags the order (includes/shopify/services/credits.php).
 */
function web_return_mark_store_return(int $orderId, int $creditId, int $kasse, int $regnaar): void
{
	$entry = json_encode(array('kasse' => $kasse, 'butik' => web_return_store_name($kasse, $regnaar)), JSON_UNESCAPED_UNICODE);
	$qtxt = "update shopify_order_links set flags = jsonb_set(coalesce(flags, '{}'::jsonb), '{store_returns_v1}',";
	$qtxt .= " coalesce(flags->'store_returns_v1', '{}'::jsonb) || jsonb_build_object('$creditId', '" . db_escape_string($entry) . "'::jsonb)),";
	$qtxt .= " updated_at = now() where ordre_id = '$orderId' and direction = 'web'";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
}

