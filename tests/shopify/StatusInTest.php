<?php
// tests/shopify/StatusInTest.php
//
// The pure parts of inbound order status (SD-801): a refund's amount from its successful refund
// transactions, the projections' ordering rule (later wins, a tie goes to the greater body, a
// replay never wins) and Shopify's time as UTC. No database. Each test runs in its own process,
// since statusIn.php brings the Shopify config and links functions, which other tests expect to be absent.
//
// History:
// 20261103 CL/SS SD-801: created.
// 20261104 CL/SS SD-801 review 3: the worker registers the four status handlers.
// 20261123 CL/LH SD-804 follow-up: a pickup store order's Delivery Date is the cashier's wish, not an EasyRoutes date.
// 20261204 CL/LH SD-744: the route date is Tildelt dato; Delivery Date stays the customer's wished date (DTAILS 25/11).

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
final class StatusInTest extends TestCase
{
	protected function setUp(): void
	{
		require_once __DIR__ . '/../../includes/shopify/services/statusIn.php';
	}

	public function testTheRouteDateIsTildeltDatoNotTheWishedDeliveryDate(): void
	{
		// DTAILS 25/11: their integration writes the route's date as the note attribute Tildelt dato (YYYY-MM-DD).
		// Delivery Date stays the date the customer wished, on web orders and on Saldi's store orders alike.
		$attr = fn(string $name, string $value): array => compact('name', 'value');
		$routed = ['note_attributes' => [$attr('Delivery Date', '2026-12-20'), $attr('Tildelt dato', '2026-12-18')]];
		$wishedOnly = ['note_attributes' => [$attr('Delivery Date', '2026-12-20')]];
		$this->assertSame('2026-12-18', shopify_status_easyroutes_date($routed));
		$this->assertNull(shopify_status_easyroutes_date($wishedOnly), 'a wished date is not a route date');
		$this->assertSame('2026-12-18', shopify_status_easyroutes_date(['note_attributes' => [$attr('tildelt dato', '2026-12-18')]]), 'the name in any case');
		$this->assertSame('2026-12-18', shopify_status_of($routed + ['updated_at' => '2026-12-04T10:00:00Z'])['easyroutes_levdato']);
	}

	public function testAPickupHasNoRouteDate(): void
	{
		// EasyRoutes never routes a pickup (Leveringstype afhentning), so it has no route date whatever it carries.
		$attr = fn(string $name, string $value): array => compact('name', 'value');
		$pickup = ['note_attributes' => [$attr('Leveringsmaade', 'Afhentning i butik'), $attr('Leveringstype', 'afhentning'), $attr('Delivery Date', '2026-12-02'), $attr('Tildelt dato', '2026-12-03')]];
		$delivery = ['note_attributes' => [$attr('Leveringsmaade', 'EasyRoutes'), $attr('Leveringstype', 'levering'), $attr('Delivery Date', '2026-12-02'), $attr('Tildelt dato', '2026-12-03')]];
		$this->assertNull(shopify_status_easyroutes_date($pickup));
		$this->assertSame('2026-12-03', shopify_status_easyroutes_date($delivery));
		$this->assertNull(shopify_status_of($pickup + ['updated_at' => '2026-11-23T10:00:00Z'])['easyroutes_levdato']);
	}

	public function testARefundIsItsSuccessfulRefundTransactions(): void
	{
		$t = fn(string $amount, string $kind = 'refund', string $status = 'success', string $currency = 'DKK'): array => compact('amount', 'kind', 'status', 'currency');
		$this->assertSame(['amount' => '1249.000', 'currency' => 'DKK'], shopify_refund_amount([$t('1000.00'), $t('249.00'), $t('5.00', 'refund', 'failure'), $t('7.00', 'sale')]));
		$this->assertSame(['amount' => '0.300', 'currency' => 'EUR'], shopify_refund_amount([$t('0.10', 'refund', 'success', 'eur'), $t('0.20', 'refund', 'success', 'EUR')]),
			'0.1 + 0.2 summed exactly');
		$this->assertSame(['amount' => '0.000', 'currency' => 'DKK'], shopify_refund_amount([$t('5.00', 'refund', 'pending')]), 'none succeeded yet');
		$this->assertSame(['amount' => '0.000', 'currency' => null], shopify_refund_amount([]));
	}

	public function testALaterTimeWinsATieGoesToTheGreaterBodyAndAReplayNever(): void
	{
		$this->assertTrue(shopify_status_newer('2026-11-02 13:00:00', 'a', '2026-11-02 12:00:00', 'z'));
		$this->assertFalse(shopify_status_newer('2026-11-02 11:00:00', 'z', '2026-11-02 12:00:00', 'a'));
		$this->assertTrue(shopify_status_newer('2026-11-02 12:00:00', 'b', '2026-11-02 12:00:00', 'a'));
		$this->assertFalse(shopify_status_newer('2026-11-02 12:00:00', 'a', '2026-11-02 12:00:00', 'b'), 'either arrival order ends with b');
		$this->assertFalse(shopify_status_newer('2026-11-02 12:00:00', 'a', '2026-11-02 12:00:00', 'a'), 'a replay');
		$this->assertTrue(shopify_status_newer('2026-11-02 12:00:00', 'a', null, 'z'), 'a time beats none');
		$this->assertFalse(shopify_status_newer(null, 'z', '2026-11-02 12:00:00', 'a'));
	}

	public function testTheWorkerRegistersTheStatusHandlers(): void
	{
		require_once __DIR__ . '/../characterization/debitor/support/pos_lift.php';
		require_once __DIR__ . '/../../includes/shopify/worker.php';
		$tools = realpath(__DIR__ . '/../../tools');
		// the function as it ships; its __DIR__ is the tools folder
		eval(str_replace('__DIR__', var_export($tools, true), pos_lift("$tools/shopify_worker.php", ['shopify_worker_wiring'])));

		$this->assertSame(['fulfillment.upsert' => 'shopify_fulfillment_upsert_job', 'order.status' => 'shopify_order_status_job',
			'order.cancelled' => 'shopify_order_cancelled_job', 'refund.upsert' => 'shopify_refund_upsert_job'],
			array_intersect_key(shopify_worker_wiring()['registry'], array_flip(['fulfillment.upsert', 'order.status', 'order.cancelled', 'refund.upsert'])));
	}

	public function testShopifyTimesCompareInUtc(): void
	{
		$this->assertSame('2026-11-02 13:05:11', shopify_status_utc('2026-11-02T14:05:11+01:00'));
		$this->assertSame('2026-10-25 00:30:00', shopify_status_utc('2026-10-25T02:30:00+02:00'), 'the hour that repeats when summer time ends');
		$this->assertTrue(shopify_status_utc('2026-10-25T02:10:00+01:00') > shopify_status_utc('2026-10-25T02:50:00+02:00'));
		$this->assertNull(shopify_status_utc('yesterday'));
		$this->assertNull(shopify_status_utc(null));
	}
}
