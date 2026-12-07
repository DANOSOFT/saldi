<?php
// 20261207 CDX/ASR Read-only billing status for an explicitly mapped customer, using settled open items and existing Stripe links.

require_once __DIR__ . '/stripeInvoice.php';

/**
 * Return the oldest overdue invoice, never a draft, paid/credited invoice or an in-flight card payment.
 * Account numbers are matched exactly; internal address ids and fuzzy names are never alternatives.
 *
 * @return array{status: string, customer?: array{number: string, name: string}, invoice?: array, count?: int}
 */
function stripe_billing_notice(string $customer, ?string $today = null): array
{
	if (preg_match('/^[0-9]{1,20}$/D', $customer) !== 1) {
		return array('status' => 'not_found');
	}
	$q = stripe_payment_select("select id, kontonr, firmanavn from adresser where art = 'D' and kontonr = '" . db_escape_string($customer) . "'");
	$debtor = db_fetch_array($q);
	if (!$debtor || db_fetch_array($q)) {
		return array('status' => 'not_found');
	}
	$today = $today ?? stripe_today();
	$result = array('status' => 'clear', 'customer' => array('number' => (string)$debtor['kontonr'], 'name' => (string)$debtor['firmanavn']), 'count' => 0);
	$invoiceNumber = stripe_payment_mysql() ? 'cast(o.fakturanr as char)' : 'cast(o.fakturanr as varchar)';
	// An unallocated payment/credit may settle the arrears; do not warn until the books identify its invoice.
	$unallocated = db_fetch_array(stripe_payment_select("select p.id from openpost p where p.konto_id = " . (int)$debtor['id']
		. " and coalesce(p.udlignet, '0') <> '1' and p.amount < 0 and not exists"
		. " (select 1 from ordrer o where o.konto_id = p.konto_id and o.status >= 3 and p.faktnr = $invoiceNumber"
		. " and (o.art = 'DO' or (o.art = 'DK' and coalesce(o.kred_ord_id, 0) > 0))) limit 1"));
	if ($unallocated) {
		return array('status' => 'unavailable');
	}
	$overdueThrough = (new DateTimeImmutable($today))->modify('-1 day')->format('Y-m-d');
	// Includes split residuals with no invoice number. No latest-N limit may hide an older unpaid invoice.
	$q = stripe_payment_select("select o.id from ordrer o where o.art = 'DO' and o.status >= 3 and o.konto_id = " . (int)$debtor['id']
		. " and exists (select 1 from openpost p where p.konto_id = o.konto_id and coalesce(p.udlignet, '0') <> '1'"
		. " and (p.faktnr = $invoiceNumber or (trim(coalesce(p.faktnr, '')) = '' and p.refnr = o.id and coalesce(p.kladde_id, 0) = 0))) order by o.fakturadate, o.id");
	while ($row = db_fetch_array($q)) {
		$invoice = stripe_invoice_load((int)$row['id'], $today);
		if (!$invoice || $invoice['paid'] || $invoice['paid_bank'] || $invoice['credited'] || $invoice['pending']) {
			continue;
		}
		foreach ($invoice['payments'] as $payment) {
			if (in_array($payment['status'], array('duplicate_paid', 'refunded', 'disputed', 'unmapped'), true)) {
				return array('status' => 'unavailable');
			}
		}
		$owed = stripe_invoice_owed($invoice, $overdueThrough);
		if ($owed['unknown']) {
			return array('status' => 'unavailable');
		}
		if ($owed['now_ore'] <= 0 || $owed['now_due'] === '' || $owed['now_due'] >= $today) {
			continue;
		}
		$url = stripe_invoice_url($invoice['id']);
		if ($url === '') {
			return array('status' => 'unavailable');
		}
		$result['status'] = 'overdue';
		$result['count']++;
		if (!isset($result['invoice']) || $owed['now_due'] < $result['invoice']['due']) {
			$result['invoice'] = array('number' => $invoice['nr'], 'due' => $owed['now_due'], 'amount_ore' => $owed['now_ore'],
				'currency' => $invoice['currency'], 'url' => $url,
				'enrol' => !$invoice['enrolled'] && stripe_invoice_payable($invoice) && stripe_invoice_save_allowed($invoice));
		}
	}
	return $result;
}
