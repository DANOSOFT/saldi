<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
final class StoreOrdersTest extends TestCase
{
	private const LINKS = ['10:0' => 'gid://shopify/ProductVariant/10', '20:0' => 'gid://shopify/ProductVariant/20', '21:0' => 'gid://shopify/ProductVariant/21'];

	protected function setUp(): void
	{
		require_once __DIR__ . '/../../includes/shopify/services/storeOrders.php';
		shopify_store_orders_require();
	}

	private static function line(array $over = []): array
	{
		return $over + ['id' => 1, 'posnr' => 1, 'vare_id' => 10, 'variant_id' => '', 'varenr' => 'V10', 'beskrivelse' => 'Stol', 'enhed' => 'stk',
			'antal' => 1, 'pris' => 100, 'rabat' => 0, 'rabatart' => '', 'procent' => null, 'momsfri' => '', 'omvbet' => '', 'momssats' => 25,
			'bogf_konto' => 0, 'saet' => 0, 'samlevare' => '', 'lager' => 1, 'lager_navn' => 'Butik'];
	}

	/** One Stol at 100 + 25 VAT, paid 125 by card, by debtor 5, taken along. */
	private static function snap(array $order = [], ?array $lines = null, ?array $payments = null, ?array $drawnLagre = null): array
	{
		return [
			'order' => $order + ['id' => 77, 'db' => 'tenant_1', 'art' => 'PO', 'status' => 3, 'ordrenr' => '4711', 'fakturanr' => '5001', 'fakturadate' => '2026-11-12', 'tidspkt' => '10:30',
				'sum' => 100, 'moms' => 25, 'momssats' => 25, 'valuta' => 'DKK', 'felt_1' => 'Dankort', 'konto_id' => 5,
				'email' => 'k@example.dk', 'phone' => '12345678', 'land' => 'Danmark', 'kontakt' => 'Hans Jensen', 'firmanavn' => 'Hans Jensen',
				'addr1' => 'Havevej 1', 'addr2' => '', 'postnr' => '2000', 'bynavn' => 'Frederiksberg',
				'lev_navn' => '', 'lev_kontakt' => '', 'lev_addr1' => '', 'lev_addr2' => '', 'lev_postnr' => '', 'lev_bynavn' => '', 'lev_land' => '',
				'lev_type' => null, 'lev_valg' => null, 'shopify_vaerdi' => null, 'leveringsmaade' => '', 'oensket_levdato' => null, 'levdato_ymd' => null],
			'lines' => $lines ?? [self::line()],
			'drawn_lagre' => $drawnLagre ?? [1],
			'payments' => $payments ?? [['betalingstype' => 'Dankort', 'amount' => 125, 'valutakurs' => 100]],
			'links' => self::LINKS,
			'shop_id' => 1,
		];
	}

	private static function shop(array $over = []): array
	{
		return $over + ['id' => '1', 'shop_key' => 'hml', 'go_live_at' => '2026-11-10 08:00:00', 'customers_enabled' => 't'];
	}

	/** Store and web orders share one metafield contract (saldi.ordre_nr, faktura_nr, faktura_link), so DTAILS reads one set of names. */
	public function testStoreOrdersUseTheWebOrdersMetafieldNames(): void
	{
		$snap = self::snap();
		$o = shopify_store_orders_build_payload($snap, ['gid' => null, 'contact' => true], shopify_store_orders_project_lines($snap, $snap['links']),
			shopify_store_orders_project_payments($snap), 'https://ssl3.saldi.dk/pos/api/dokument.php?t=abc')['order'];
		$this->assertSame([
			['namespace' => 'saldi', 'key' => 'ordre_nr', 'type' => 'single_line_text_field', 'value' => '4711'],
			['namespace' => 'saldi', 'key' => 'faktura_nr', 'type' => 'single_line_text_field', 'value' => '5001'],
			['namespace' => 'saldi', 'key' => 'faktura_link', 'type' => 'url', 'value' => 'https://ssl3.saldi.dk/pos/api/dokument.php?t=abc'],
		], $o['metafields'], 'orderCreate metafields have no ownerId');
		$o = self::payload(self::snap(['ordrenr' => '']))['order'];
		$this->assertSame(['faktura_nr'], array_column($o['metafields'], 'key'), 'no empty ordre_nr is written');
	}

	public static function metafieldValues(): array
	{
		return [
			'null' => [null, null, null, []],
			'empty' => ['', '', '', []],
			'whitespace' => [" \t ", "\n", '  ', []],
			'trimmed' => [' 4711 ', ' 5001 ', ' https://example.com/invoice ', ['4711', '5001', 'https://example.com/invoice']],
			'zero is a value' => [0, '0', null, ['0', '0']],
		];
	}

	#[DataProvider('metafieldValues')]
	public function testStoreOrderMetafieldsUseTheSharedEmptyValueRule($orderNumber, $invoiceNumber, ?string $url, array $expected): void
	{
		$snap = self::snap(['ordrenr' => $orderNumber, 'fakturanr' => $invoiceNumber]);
		$payload = shopify_store_orders_build_payload($snap, ['gid' => null, 'contact' => false], [], [], $url);
		$this->assertSame($expected, array_column($payload['order']['metafields'], 'value'));
	}

	private static function payload(array $snap, array $customer = ['gid' => 'gid://shopify/Customer/9', 'contact' => true]): array
	{
		return shopify_store_orders_build_payload($snap, $customer, shopify_store_orders_project_lines($snap, $snap['links']), shopify_store_orders_project_payments($snap), null);
	}

	/** @return array{0: int, 1: int} the lines' total and their VAT, in øre */
	private static function totals(array $lines): array
	{
		$total = $tax = 0;
		foreach ($lines as $l) {
			$total += $l['quantity'] * (int)round((float)$l['priceSet']['shopMoney']['amount'] * 100);
			foreach ($l['taxLines'] ?? [] as $t) {
				$tax += (int)round((float)$t['priceSet']['shopMoney']['amount'] * 100);
			}
		}
		return [$total, $tax];
	}

	public static function deliveryModes(): array
	{
		$choice = fn(string $type, string $navn, ?string $value = null): array => ['lev_type' => $type, 'lev_valg' => $navn, 'shopify_vaerdi' => $value];
		return [
			'taget med' => [[], ['fulfillmentStatus' => 'FULFILLED'], ['customAttributes', 'shippingAddress', 'note']],
			'afhentning' => [$choice('afhentning', 'Afhentning i butik'), ['customAttributes' => [['key' => 'Leveringsmaade', 'value' => 'Afhentning i butik'], ['key' => 'Leveringstype', 'value' => 'afhentning']]],
				['fulfillmentStatus', 'shippingAddress', 'note']],
			// Kravspec K36 (2): a pickup goes "med leveringsmåde og eventuel dato" (Lui 23/11). Without a date it gets
			// no date and no note; the "Leveringsdato aftales med kunden" note is for deliveries only.
			'afhentning with a date' => [$choice('afhentning', 'Afhentning i butik') + ['oensket_levdato' => '2026-12-02', 'levdato_ymd' => '2026-12-02'],
				['customAttributes' => [['key' => 'Leveringsmaade', 'value' => 'Afhentning i butik'], ['key' => 'Leveringstype', 'value' => 'afhentning'], ['key' => 'Delivery Date', 'value' => '2026-12-02']]],
				['fulfillmentStatus', 'shippingAddress', 'note']],
			'levering with a date' => [$choice('levering', 'Levering', 'EasyRoutes') + ['oensket_levdato' => '2026-11-20', 'levdato_ymd' => '2026-11-20'],
				['customAttributes' => [['key' => 'Leveringsmaade', 'value' => 'EasyRoutes'], ['key' => 'Leveringstype', 'value' => 'levering'], ['key' => 'Delivery Date', 'value' => '2026-11-20']]],
				['fulfillmentStatus', 'note']],
			'levering by Danske Fragtmænd' => [$choice('levering', 'Fragtmand', 'Danske Fragtmænd') + ['oensket_levdato' => '2026-11-21', 'levdato_ymd' => '2026-11-21'],
				['customAttributes' => [['key' => 'Leveringsmaade', 'value' => 'Danske Fragtmænd'], ['key' => 'Leveringstype', 'value' => 'levering'], ['key' => 'Delivery Date', 'value' => '2026-11-21']]],
				['fulfillmentStatus', 'note']],
			'levering without a date' => [$choice('levering', 'Levering', 'EasyRoutes'),
				['customAttributes' => [['key' => 'Leveringsmaade', 'value' => 'EasyRoutes'], ['key' => 'Leveringstype', 'value' => 'levering']], 'note' => 'Leveringsdato aftales med kunden'],
				['fulfillmentStatus']],
			'taget med by its own choice' => [$choice('taget_med', 'Kunden tager varen med', 'Levering'), ['fulfillmentStatus' => 'FULFILLED'], ['customAttributes', 'shippingAddress', 'note']],
			// Leveringstype follows the choice's type, never its name or Shopify value, so a renamed choice keeps DTAILS' rule working
			'afhentning under a name that says delivery' => [$choice('afhentning', 'Levering fra Helsinge', 'Hjemlevering'),
				['customAttributes' => [['key' => 'Leveringsmaade', 'value' => 'Hjemlevering'], ['key' => 'Leveringstype', 'value' => 'afhentning']]],
				['fulfillmentStatus', 'shippingAddress', 'note']],
			'levering under a name that says pickup' => [$choice('levering', 'Afhentning hos fragtmand', 'Afhentning i butik') + ['oensket_levdato' => '2026-11-22', 'levdato_ymd' => '2026-11-22'],
				['customAttributes' => [['key' => 'Leveringsmaade', 'value' => 'Afhentning i butik'], ['key' => 'Leveringstype', 'value' => 'levering'], ['key' => 'Delivery Date', 'value' => '2026-11-22']]],
				['fulfillmentStatus', 'note']],
		];
	}

	#[DataProvider('deliveryModes')]
	public function testEachDeliveryTypeIsAPaidStoreOrder(array $order, array $expected, array $absent): void
	{
		$v = self::payload(self::snap($order));

		$this->assertSame(['inventoryBehaviour' => 'BYPASS', 'sendReceipt' => true], $v['options'], 'no Shopify stock is drawn; the confirmation goes to the email');
		$o = $v['order'];
		$this->assertSame(['saldi-pos', 'tenant_1:77', ['saldi-butik', 'saldi-po-tenant_1-77'], true, 'DKK'],
			[$o['sourceName'], $o['sourceIdentifier'], $o['tags'], $o['taxesIncluded'], $o['currency']]);
		$this->assertSame([['kind' => 'SALE', 'status' => 'SUCCESS', 'gateway' => 'Dankort', 'amountSet' => ['shopMoney' => ['amount' => '125.00', 'currencyCode' => 'DKK']]]], $o['transactions'], 'paid');
		$this->assertSame(['id' => 'gid://shopify/Customer/9'], $o['customer']['toAssociate']);
		$this->assertSame(['k@example.dk', '+4512345678'], [$o['email'], $o['phone']]);
		$this->assertSame([['ordre_nr', '4711'], ['faktura_nr', '5001']], array_map(fn(array $m): array => [$m['key'], $m['value']], $o['metafields']), 'K54: the web orders\' names');
		foreach ($expected as $key => $value) {
			$this->assertSame($value, $o[$key], $key);
		}
		foreach ($absent as $key) {
			$this->assertArrayNotHasKey($key, $o, "$key does not go with this delivery type");
		}
		if (isset($o['shippingAddress'])) {
			$this->assertSame(['firstName' => 'Hans', 'lastName' => 'Jensen', 'address1' => 'Havevej 1', 'zip' => '2000', 'city' => 'Frederiksberg', 'phone' => '+4512345678', 'countryCode' => 'DK'],
				$o['shippingAddress']);
		}
	}

	/**
	 * The wished date Saldi writes on a store order (Delivery Date) is not the route date: the order webhook
	 * that brings the store order back gives statusIn.php no EasyRoutes date until DTAILS writes Tildelt dato.
	 */
	public function testTheWishedDateAStoreOrderWritesIsNotReadBackAsTheRouteDate(): void
	{
		require_once __DIR__ . '/../../includes/shopify/services/statusIn.php';
		$asWebhook = fn(array $o): array => ['note_attributes' => array_map(fn(array $a): array => ['name' => $a['key'], 'value' => $a['value']], $o['customAttributes'] ?? [])];
		$levering = ['lev_type' => 'levering', 'lev_valg' => 'Levering', 'shopify_vaerdi' => 'EasyRoutes'];

		$dated = self::payload(self::snap($levering + ['oensket_levdato' => '2026-11-20', 'levdato_ymd' => '2026-11-20']))['order'];
		$undated = self::payload(self::snap($levering))['order'];

		$this->assertSame('Delivery Date', SHOPIFY_STORE_ORDER_ATTR_DATE, 'the key DTAILS confirmed 2026-11-18 for the wished date');
		$this->assertSame('Tildelt dato', SHOPIFY_EASYROUTES_DATE_ATTRIBUTE, 'the route date DTAILS writes (mail 2026-11-25)');
		$this->assertNull(shopify_status_easyroutes_date($asWebhook($dated)), 'the wished date is not routed yet');
		$routed = $asWebhook($dated);
		$routed['note_attributes'][] = ['name' => 'Tildelt dato', 'value' => '2026-11-19'];
		$this->assertSame('2026-11-19', shopify_status_easyroutes_date($routed));
		$this->assertNull(shopify_status_easyroutes_date($asWebhook($undated)));
		$this->assertSame('Leveringsdato aftales med kunden', $undated['note']);
	}

	public function testADeliveryGoesToItsDeliveryAddressWhenItHasOne(): void
	{
		$o = self::payload(self::snap(['lev_type' => 'levering', 'lev_navn' => 'Sommerhus', 'lev_kontakt' => 'Grete Hansen', 'lev_addr1' => 'Strandvej 9',
			'lev_postnr' => '3000', 'lev_bynavn' => 'Helsingør', 'lev_land' => 'DK', 'oensket_levdato' => '2026-11-20', 'levdato_ymd' => '2026-11-20']))['order'];

		$this->assertSame(['firstName' => 'Grete', 'lastName' => 'Hansen', 'company' => 'Sommerhus', 'address1' => 'Strandvej 9', 'zip' => '3000', 'city' => 'Helsingør',
			'phone' => '+4512345678', 'countryCode' => 'DK'], $o['shippingAddress']);
	}

	public function testAParkedCustomerSendsNoEmailOrPhoneSoShopifyAssociatesNoOne(): void
	{
		$v = self::payload(self::snap(), ['gid' => null, 'contact' => false]);

		foreach (['customer', 'email', 'phone'] as $key) {
			$this->assertArrayNotHasKey($key, $v['order']);
		}
		$this->assertFalse($v['options']['sendReceipt']);
	}

	public function testTotalsAreExactToTheOreWithDiscountsAndSetCorrections(): void
	{
		$lines = [
			self::line(['antal' => 3, 'pris' => 33.33]),
			self::line(['id' => 2, 'vare_id' => 20, 'varenr' => 'A', 'beskrivelse' => 'Bord', 'pris' => 100, 'rabat' => 10, 'saet' => 1]),
			self::line(['id' => 3, 'vare_id' => 21, 'varenr' => 'B', 'beskrivelse' => 'Bænk', 'pris' => 50, 'rabat' => 10, 'saet' => 1]),
			self::line(['id' => 4, 'vare_id' => 22, 'varenr' => 'S', 'beskrivelse' => 'Havesæt', 'pris' => -15.01, 'saet' => 1, 'samlevare' => 'on']),
			self::line(['id' => 5, 'vare_id' => 10, 'pris' => 40, 'rabat' => 5, 'rabatart' => 'amount']),
			self::line(['id' => 6, 'vare_id' => 0, 'varenr' => '', 'beskrivelse' => 'Rabat', 'pris' => -20, 'bogf_konto' => 1000]),
		];
		// net: 99.99 + 90 + 45 - 15.01 + 35 - 20 = 234.98; VAT on all but the set correction: (99.99 + 135 + 35 - 20) * 0.25 = 62.4975
		$snap = self::snap(['sum' => 234.98, 'moms' => 62.50], $lines, [['betalingstype' => 'Dankort', 'amount' => 297.48, 'valutakurs' => 100]]);

		$out = shopify_store_orders_project_lines($snap, self::LINKS);

		$this->assertSame([29748, 6250], self::totals($out), 'the lines are the posted total and VAT to the øre');
		$this->assertSame(['gid://shopify/ProductVariant/10', 'gid://shopify/ProductVariant/10', 'gid://shopify/ProductVariant/20', 'gid://shopify/ProductVariant/21', 'gid://shopify/ProductVariant/10'],
			array_column($out, 'variantId'), 'the set correction and the negative line are folded into the others; 3 stole that do not divide make two lines');
		$this->assertSame([2, 1], [$out[0]['quantity'], $out[1]['quantity']]);
		$this->assertSame(1, (int)round((float)$out[1]['priceSet']['shopMoney']['amount'] * 100) - (int)round((float)$out[0]['priceSet']['shopMoney']['amount'] * 100));
		foreach ($out as $l) {
			$this->assertGreaterThan(0, (float)$l['priceSet']['shopMoney']['amount'], 'no line has a negative price');
			$this->assertSame([['name' => 'Lager', 'value' => 'Butik']], $l['properties']);
		}
	}

	public function testAReturnLineIsFoldedIntoLinesOfItsOwnVatRateSoTheVatStaysAsPosted(): void
	{
		$lines = [self::line(['id' => 1, 'posnr' => 1]), self::line(['id' => 2, 'posnr' => 2, 'vare_id' => 11, 'varenr' => 'V11', 'momsfri' => 'on']),
			self::line(['id' => 3, 'posnr' => 3, 'antal' => -1, 'pris' => 50])];
		$out = shopify_store_orders_project_lines(self::snap(['sum' => 150, 'moms' => 12.5], $lines), self::LINKS);
		$this->assertSame([16250, 1250], self::totals($out), 'the posted total and VAT');
		$exempt = array_values(array_filter($out, fn(array $l): bool => ($l['sku'] ?? '') === 'V11'));
		$this->assertSame([false], array_column($exempt, 'taxable'), 'the VAT-free item carries no VAT');
		$this->assertSame([10000], array_map(fn(array $l): int => $l['quantity'] * (int)round((float)$l['priceSet']['shopMoney']['amount'] * 100), $exempt),
			'and keeps its full price: the return is taken off the taxed item');
	}

	public function testAReturnLargerThanTheLinesOfItsRateTakesTheRestFromTheOthersAndNoLineGoesBelowZero(): void
	{
		$lines = [self::line(['id' => 1, 'posnr' => 1]), self::line(['id' => 2, 'posnr' => 2, 'vare_id' => 11, 'varenr' => 'V11', 'pris' => 400, 'momssats' => 10]),
			self::line(['id' => 3, 'posnr' => 3, 'antal' => -1, 'pris' => 200])];
		$out = shopify_store_orders_project_lines(self::snap(['sum' => 300, 'moms' => 15], $lines), self::LINKS);
		$this->assertSame([31500, 1500], self::totals($out), 'the posted total and VAT');
		$this->assertSame([], array_filter($out, fn(array $l): bool => (float)$l['priceSet']['shopMoney']['amount'] < 0), 'no line below zero');
	}

	public function testALineUsedUpByAReturnIsZeroNotARoundingErrorBelowIt(): void
	{
		$lines = [self::line(['id' => 1, 'posnr' => 1, 'pris' => 1.00]), self::line(['id' => 2, 'posnr' => 2, 'pris' => 1.63]),
			self::line(['id' => 3, 'posnr' => 3, 'antal' => -1, 'pris' => 12.63]), self::line(['id' => 4, 'posnr' => 4, 'vare_id' => 11, 'varenr' => 'V11', 'pris' => 100, 'momssats' => 10])];
		$out = shopify_store_orders_project_lines(self::snap(['sum' => 90, 'moms' => 7.5], $lines), self::LINKS);
		$this->assertSame([9750, 750], self::totals($out));
	}

	public function testAReturnThatLeavesFractionsOfAnOreOnManyLinesKeepsThem(): void
	{
		$lines = [];
		for ($i = 1; $i <= 8; $i++) {
			$lines[] = self::line(['id' => $i, 'posnr' => $i, 'vare_id' => 10 + $i, 'varenr' => "V$i"]);
		}
		$lines[] = self::line(['id' => 9, 'posnr' => 9, 'antal' => -1, 'pris' => 799.97]);
		$lines[] = self::line(['id' => 10, 'posnr' => 10, 'vare_id' => 30, 'varenr' => 'V30', 'momsfri' => 'on']);
		$out = shopify_store_orders_project_lines(self::snap(['sum' => 100.03, 'moms' => 0.01], $lines), self::LINKS);
		$this->assertSame([10004, 1], self::totals($out));
	}

	public function testAVatFreeReturnLeavingMoreVatThanTheLinesCostIsRefused(): void
	{
		$lines = [self::line(['id' => 1, 'posnr' => 1, 'antal' => 2, 'pris' => 364.27]),
			self::line(['id' => 2, 'posnr' => 2, 'vare_id' => 11, 'varenr' => 'V11', 'antal' => -3, 'pris' => 280.90, 'momsfri' => 'on']),
			self::line(['id' => 3, 'posnr' => 3, 'vare_id' => 12, 'varenr' => 'V12', 'pris' => 79.79, 'momsfri' => 'on'])];
		$this->expectExceptionMessage('its VAT is more than the lines it sits on cost');
		shopify_store_orders_project_lines(self::snap(['sum' => -34.37, 'moms' => 182.14], $lines), self::LINKS);
	}

	public function testASaleWhoseVatIsNegativeIsRefusedRatherThanSentWrong(): void
	{
		$lines = [self::line(['id' => 1, 'posnr' => 1]), self::line(['id' => 2, 'posnr' => 2, 'vare_id' => 11, 'varenr' => 'V11', 'pris' => 200, 'momsfri' => 'on']),
			self::line(['id' => 3, 'posnr' => 3, 'antal' => -1, 'pris' => 150])];
		$this->expectException(DomainException::class);
		shopify_store_orders_project_lines(self::snap(['sum' => 150, 'moms' => -12.5], $lines), self::LINKS);
	}

	public function testAFractionalQuantityAndAnUnlinkedItemAreCustomItems(): void
	{
		$lines = [
			self::line(['vare_id' => 10, 'beskrivelse' => 'Stof', 'enhed' => 'm', 'antal' => 2.5, 'pris' => 10]),
			self::line(['id' => 2, 'vare_id' => 99, 'varenr' => 'X99', 'beskrivelse' => 'Hynde', 'antal' => 2, 'pris' => 50, 'lager' => 0]),
		];
		$out = shopify_store_orders_project_lines(self::snap(['sum' => 125, 'moms' => 31.25], $lines), self::LINKS);

		$this->assertSame(['title' => 'Stof (2,5 m)', 'sku' => 'V10', 'quantity' => 1, 'amount' => '31.25'],
			['title' => $out[0]['title'], 'sku' => $out[0]['sku'], 'quantity' => $out[0]['quantity'], 'amount' => $out[0]['priceSet']['shopMoney']['amount']]);
		$this->assertArrayNotHasKey('variantId', $out[0]);
		$this->assertSame(['title' => 'Hynde', 'sku' => 'X99', 'quantity' => 2, 'amount' => '62.50'],
			['title' => $out[1]['title'], 'sku' => $out[1]['sku'], 'quantity' => $out[1]['quantity'], 'amount' => $out[1]['priceSet']['shopMoney']['amount']]);
		$this->assertArrayNotHasKey('properties', $out[1], 'no lager, no property');
	}

	public function testPaymentsAddUpToTheTotalAfterChangeAndForAnAccountSale(): void
	{
		$money = fn(array $t): array => [$t['gateway'], $t['amountSet']['shopMoney']['amount']];
		$cash = self::snap([], null, [['betalingstype' => 'Gavekort', 'amount' => 25, 'valutakurs' => 100], ['betalingstype' => 'Kontant', 'amount' => 200, 'valutakurs' => 100]]);
		$this->assertSame([['Gavekort', '25.00'], ['Kontant', '100.00']], array_map($money, shopify_store_orders_project_payments($cash)), 'the change comes off the last payment');

		$euro = self::snap([], null, [['betalingstype' => 'Kontant', 'amount' => 20, 'valutakurs' => 745]]);
		$this->assertSame([['Kontant', '125.00']], array_map($money, shopify_store_orders_project_payments($euro)), 'a foreign payment by its rate, capped at the total');

		$account = self::snap(['felt_1' => 'Konto'], null, []);
		$this->assertSame([['Konto', '125.00']], array_map($money, shopify_store_orders_project_payments($account)), 'what no payment covers goes as the sale\'s payment type');
	}

	public static function eligibility(): array
	{
		return [
			'a sale by a debtor' => [[], [], true],
			'an anonymous sale taken along (K37)' => [['konto_id' => 0], [], false],
			'an anonymous delivery' => [['konto_id' => 0, 'lev_type' => 'levering'], [], true],
			'a sale from before go-live (K38)' => [['fakturadate' => '2026-11-10', 'tidspkt' => '07:59'], [], false],
			'a sale at go-live' => [['fakturadate' => '2026-11-10', 'tidspkt' => '08:00'], [], true],
			'a sale of another brand' => [[], ['id' => '2'], false],
			'a shop not live' => [[], ['go_live_at' => null], false],
			'not posted' => [['status' => 2], [], false],
			'a return' => [['sum' => -100, 'moms' => -25], [], false],
		];
	}

	public function testAnAccountPaymentHasNoLinesAndDoesNotGo(): void
	{
		$r = shopify_store_orders_eligibility(self::snap(['moms' => 0], []), self::shop(), new DateTimeImmutable('2026-11-12 12:00'));
		$this->assertSame([false, 'nothing was sold (an account payment)'], [$r['ok'], $r['reason'] ?? null]);
	}

	#[DataProvider('eligibility')]
	public function testOnlyPostedSalesFromGoLiveWithADebtorOrADeliveryGo(array $order, array $shop, bool $ok): void
	{
		$this->assertSame($ok, shopify_store_orders_eligibility(self::snap($order), self::shop($shop), new DateTimeImmutable('2026-11-12 12:00'))['ok']);
	}

	public function testPhoneOnlyUserErrorsAreRecognisedAndOtherErrorsAreNot(): void
	{
		$vars = self::payload(self::snap(['lev_type' => 'levering', 'lev_valg' => 'Levering', 'shopify_vaerdi' => 'EasyRoutes']));
		$parts = fn(array $errors): array => shopify_store_orders_refused_parts($errors, $vars);
		$this->assertSame(['phone'], $parts([['field' => ['order', 'phone'], 'message' => 'Phone is invalid']]));
		$this->assertSame(['phone'], $parts([['field' => ['phone'], 'message' => 'Phone is invalid']]));
		$this->assertSame(['phone'], $parts([['field' => ['order', 'shippingAddress', 'phone'], 'message' => 'Phone is invalid']]));
		$this->assertSame(['phone'], $parts([['field' => ['shippingAddress', 'phone'], 'message' => 'Phone is invalid']]));
		$this->assertSame(['phone'], $parts([
			['field' => ['order', 'phone'], 'message' => 'Phone is invalid'],
			['field' => ['order', 'shippingAddress', 'phone'], 'message' => 'Phone is invalid'],
		]));
		$this->assertSame([], $parts([
			['field' => ['order', 'phone'], 'message' => 'Phone is invalid'],
			['field' => ['order', 'lineItems', '0', 'variantId'], 'message' => 'Variant does not exist'],
		]));
		$this->assertSame([], $parts([['field' => ['order', 'lineItems', '0', 'variantId'], 'message' => 'Variant does not exist']]));
		$this->assertSame([], $parts([['field' => null, 'message' => 'Something went wrong']]));
		$this->assertSame([], $parts([]));
		$this->assertSame([], $parts([['field' => ['order', 'fulfillment', 'locationId'], 'message' => 'Location does not exist']]), 'a delivery carries no fulfillment location to drop');
	}

	public function testDroppingPhoneRemovesItFromBothOrderAndShippingAddress(): void
	{
		$this->assertTrue(function_exists('shopify_store_orders_drop_phone'), 'shopify_store_orders_drop_phone() must exist');
		$taken = self::payload(self::snap());
		$this->assertSame('+4512345678', $taken['order']['phone']);
		$droppedTaken = shopify_store_orders_drop_phone($taken);
		$this->assertArrayNotHasKey('phone', $droppedTaken['order']);
		$this->assertArrayNotHasKey('shippingAddress', $droppedTaken['order']);
		$this->assertSame($taken['options'], $droppedTaken['options']);

		$delivery = self::payload(self::snap(['lev_type' => 'levering', 'lev_valg' => 'Levering', 'shopify_vaerdi' => 'EasyRoutes']));
		$this->assertSame('+4512345678', $delivery['order']['phone']);
		$this->assertSame('+4512345678', $delivery['order']['shippingAddress']['phone']);
		$droppedDelivery = shopify_store_orders_drop_phone($delivery);
		$this->assertArrayNotHasKey('phone', $droppedDelivery['order']);
		$this->assertArrayNotHasKey('phone', $droppedDelivery['order']['shippingAddress']);
		$this->assertSame('Havevej 1', $droppedDelivery['order']['shippingAddress']['address1']);
	}

	public function testTheRefusedPartsAreThePhoneAndTheLocationTheInputStillCarriesAndNothingElse(): void
	{
		$this->assertTrue(function_exists('shopify_store_orders_refused_parts'), 'shopify_store_orders_refused_parts() must exist');
		$phone = ['field' => ['order', 'phone'], 'message' => 'Phone is invalid'];
		$location = ['field' => ['order', 'fulfillment', 'locationId'], 'message' => 'Location does not exist'];
		$variant = ['field' => ['order', 'lineItems', '0', 'variantId'], 'message' => 'Variant does not exist'];
		$both = self::payload(self::snap());
		$both['order']['fulfillment'] = ['locationId' => 'gid://shopify/Location/4'];
		$this->assertSame(['phone'], shopify_store_orders_refused_parts([$phone], $both));
		$this->assertSame(['location'], shopify_store_orders_refused_parts([$location], $both));
		$this->assertSame(['location'], shopify_store_orders_refused_parts([['field' => ['fulfillment', 'locationId'], 'message' => 'x']], $both));
		$this->assertSame(['phone', 'location'], shopify_store_orders_refused_parts([$location, $phone], $both), 'one resend drops both');
		$this->assertSame([], shopify_store_orders_refused_parts([$location, $variant], $both), 'anything else refuses the sale');
		$this->assertSame([], shopify_store_orders_refused_parts([$phone, $variant], $both));
		$this->assertSame([], shopify_store_orders_refused_parts([['field' => null, 'message' => 'Something went wrong']], $both));
		$this->assertSame([], shopify_store_orders_refused_parts([], $both));
		$this->assertSame([], shopify_store_orders_refused_parts([$location], shopify_store_orders_drop_location($both)), 'a location already dropped is not dropped again');
		$this->assertSame([], shopify_store_orders_refused_parts([$phone, $location], shopify_store_orders_drop_location($both)));
		$this->assertSame([], shopify_store_orders_refused_parts([$phone], shopify_store_orders_drop_phone($both)), 'a phone already dropped is not dropped again');
	}

	public function testDroppingTheLocationKeepsTheOrderFulfilledAtShopifysDefault(): void
	{
		$vars = self::payload(self::snap());
		$vars['order']['fulfillment'] = ['locationId' => 'gid://shopify/Location/4'];
		$dropped = shopify_store_orders_drop_location($vars);
		$this->assertArrayNotHasKey('fulfillment', $dropped['order']);
		$this->assertSame('FULFILLED', $dropped['order']['fulfillmentStatus']);
		$this->assertSame($vars['order']['phone'], $dropped['order']['phone']);
		$this->assertSame($vars['options'], $dropped['options']);
	}

	public function testFulfillmentLocationUsesSingleMappedLagerAndWarnsOtherwise(): void
	{
		$this->assertTrue(function_exists('shopify_store_orders_fulfillment_location'), 'shopify_store_orders_fulfillment_location() must exist');
		$map = [1 => 'gid://shopify/Location/10', 4 => 'gid://shopify/Location/40', 6 => 'gid://shopify/Location/60'];

		$single = self::snap([], [self::line(['lager' => 4, 'lager_navn' => 'M'])], null, [4]);
		$res = shopify_store_orders_fulfillment_location($single, $map, 'hml');
		$this->assertSame(['location_gid' => 'gid://shopify/Location/40', 'warning' => null], $res);

		$built = shopify_store_orders_build_payload(
			$single,
			['gid' => 'gid://shopify/Customer/9', 'contact' => true],
			shopify_store_orders_project_lines($single, self::LINKS),
			shopify_store_orders_project_payments($single),
			null,
			$res['location_gid']
		);
		$this->assertSame('FULFILLED', $built['order']['fulfillmentStatus']);
		$this->assertSame(['locationId' => 'gid://shopify/Location/40'], $built['order']['fulfillment']);

		$multi = self::snap([], null, null, [4, 6]);
		$multiRes = shopify_store_orders_fulfillment_location($multi, $map, 'hml');
		$this->assertNull($multiRes['location_gid']);
		$this->assertStringContainsString('several lagre (4, 6)', (string)$multiRes['warning']);

		$unmapped = self::snap([], null, null, [9]);
		$unmappedRes = shopify_store_orders_fulfillment_location($unmapped, $map, 'hml');
		$this->assertNull($unmappedRes['location_gid']);
		$this->assertStringContainsString('lager 9', (string)$unmappedRes['warning']);
		$this->assertStringContainsString('not mapped', (string)$unmappedRes['warning']);

		$fallbackPayload = self::payload($unmapped);
		$this->assertSame('FULFILLED', $fallbackPayload['order']['fulfillmentStatus']);
		$this->assertArrayNotHasKey('fulfillment', $fallbackPayload['order']);

		$pickup = self::snap(['lev_type' => 'afhentning', 'lev_valg' => 'Afhentning'], null, null, [9]);
		$this->assertSame(['location_gid' => null, 'warning' => null], shopify_store_orders_fulfillment_location($pickup, $map, 'hml'));
		$delivery = self::snap(['lev_type' => 'levering', 'lev_valg' => 'Levering'], null, null, [4, 6]);
		$this->assertSame(['location_gid' => null, 'warning' => null], shopify_store_orders_fulfillment_location($delivery, $map, 'hml'));
	}

	public function testFulfillmentLocationUsesBatchSalgDrawnLagreNotOrderLineLagre(): void
	{
		$map = [1 => 'gid://shopify/Location/10', 4 => 'gid://shopify/Location/40', 6 => 'gid://shopify/Location/60'];

		// batch_salg says lager 1 while the order line says 0 -> fulfils at lager 1's location
		$lineZeroBatchOne = self::snap([], [self::line(['lager' => 0, 'lager_navn' => null])], null, [1]);
		$this->assertSame(['location_gid' => 'gid://shopify/Location/10', 'warning' => null],
			shopify_store_orders_fulfillment_location($lineZeroBatchOne, $map, 'hml'));

		// two lines both marked lager 4, but batch_salg drew from 4 and 6 -> no locationId + several-lagre warning
		$linesFourBatchMixed = self::snap([], [
			self::line(['id' => 1, 'lager' => 4, 'lager_navn' => 'M']),
			self::line(['id' => 2, 'vare_id' => 20, 'lager' => 4, 'lager_navn' => 'M']),
		], null, [4, 6]);
		$mixedRes = shopify_store_orders_fulfillment_location($linesFourBatchMixed, $map, 'hml');
		$this->assertNull($mixedRes['location_gid']);
		$this->assertStringContainsString('several lagre (4, 6)', (string)$mixedRes['warning']);

		// stocked line on lager 4 + service line on lager 6 with no batch_salg row -> only lager 4 is in drawn_lagre
		$serviceIgnored = self::snap([], [
			self::line(['id' => 1, 'lager' => 4, 'lager_navn' => 'M']),
			self::line(['id' => 2, 'vare_id' => 99, 'varenr' => 'SVC', 'lager' => 6, 'lager_navn' => 'L']),
		], null, [4]);
		$this->assertSame(['location_gid' => 'gid://shopify/Location/40', 'warning' => null],
			shopify_store_orders_fulfillment_location($serviceIgnored, $map, 'hml'));
	}

	public function testFulfillmentLocationWarnsOnNullEmptyOrNegativeUnmappedBatchSalgLager(): void
	{
		$map = [1 => 'gid://shopify/Location/10', 4 => 'gid://shopify/Location/40'];

		// NULL lager in batch_salg (alone or alongside a mapped lager) -> no locationId + warning
		$nullOnly = self::snap([], [self::line(['lager' => 4])], null, [null]);
		$nullOnlyRes = shopify_store_orders_fulfillment_location($nullOnly, $map, 'hml');
		$this->assertNull($nullOnlyRes['location_gid']);
		$this->assertStringContainsString('without a lager', (string)$nullOnlyRes['warning']);

		$mixedNull = self::snap([], [self::line(['lager' => 4])], null, [4, null]);
		$mixedNullRes = shopify_store_orders_fulfillment_location($mixedNull, $map, 'hml');
		$this->assertNull($mixedNullRes['location_gid']);
		$this->assertStringContainsString('without a lager', (string)$mixedNullRes['warning']);

		// no batch_salg rows at all -> no locationId + warning
		$noRows = self::snap([], [self::line(['lager' => 4])], null, []);
		$noRowsRes = shopify_store_orders_fulfillment_location($noRows, $map, 'hml');
		$this->assertNull($noRowsRes['location_gid']);
		$this->assertStringContainsString('no batch_salg drawing rows', (string)$noRowsRes['warning']);

		// lager -1 in batch_salg is NOT remapped to lager 1: stays unmapped lager -1 + warning
		$negLager = self::snap([], [self::line(['lager' => -1])], null, [-1]);
		$negRes = shopify_store_orders_fulfillment_location($negLager, $map, 'hml');
		$this->assertNull($negRes['location_gid']);
		$this->assertStringContainsString('lager -1', (string)$negRes['warning']);
		$this->assertStringContainsString('not mapped', (string)$negRes['warning']);
	}
}
