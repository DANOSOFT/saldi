<?php
// tests/characterization/debitor/OrderWebshopCheckWithoutShopIdTest.test.php
//
// SST-1159: when the sales order page (debitor/ordre.php) shows the delivery address and the order has none, it asks
// orderIsWebshopOrder() whether the order came from a webshop (SST-1050), with "select shop_id from ordrer". Some
// older databases have no shop_id column in ordrer (includes/opdat_4.0.php never added it there), and on them every
// such order opened with the error box «column "shop_id" does not exist».
//
// Pins: without the column the order opens without a database error and gets the debtor's primary delivery address,
// as any order that did not come from a webshop; with the column, an order with a shop_id keeps its empty delivery
// address (SST-1050) and an order without one gets the primary delivery address.
//
// The test without the column renames ordrer.shop_id for the one page run and renames it back. Runs against the
// test group's own tenant through support/run_debitor_order_page.php and skips cleanly when the database stack is
// not reachable.
//
// History:
// 20261217 CL/MMR SST-1159 Created.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class OrderWebshopCheckWithoutShopIdTest extends CharacterizationTestCase
{
	private const HIDDEN = 'shop_id_chartest_hidden';
	private const DELIVERY_NAME = 'Leveringsmodtager SST1159';

	/** @var array{id:int, kontonr:string} */
	private static array $debtor;

	/** @var array<string, list<int>> rows this class created, per table. */
	private static array $created = array('ordrer' => array(), 'delivery_addresses' => array(), 'settings' => array());

	public static function setUpBeforeClass(): void
	{
		parent::setUpBeforeClass();
		self::$debtor = self::$fx->debtor();
		$address = self::one("INSERT INTO delivery_addresses (account_id, is_primary, sort_order, company_name, address_line1, postal_code, city, country)
			VALUES ($1, TRUE, 0, $2, 'Lagervej 2', '8200', 'Aarhus N', 'Danmark') RETURNING id",
			array(self::$debtor['id'], self::DELIVERY_NAME));
		self::$created['delivery_addresses'][] = (int)$address['id'];
		// The order page shows the delivery address block (Vis leveringsadresse) by the setting for the session's bruger_id.
		// That is the test user's id, or -1 when includes/online.php takes the session as a revisor session, so the
		// setting is stored for both.
		$user = self::one("SELECT id FROM brugere WHERE brugernavn = 'chartest'");
		foreach (array((int)$user['id'], -1) as $userId) {
			if (self::one("SELECT 1 AS found FROM settings WHERE var_name = 'vis_lev_addr' AND var_grp = 'ordrer' AND user_id = $1", array($userId))) {
				self::markTestSkipped("the tenant already has a vis_lev_addr setting for bruger_id $userId");
			}
			$setting = self::one("INSERT INTO settings (var_name, var_grp, var_value, user_id) VALUES ('vis_lev_addr', 'ordrer', 'on', $1) RETURNING id",
				array($userId));
			self::$created['settings'][] = (int)$setting['id'];
		}
	}

	public static function tearDownAfterClass(): void
	{
		if (isset(self::$tenant) && self::$tenant) {
			self::restoreColumn();
			foreach (self::$created as $table => $ids) {
				foreach ($ids as $id) {
					self::rows("DELETE FROM $table WHERE id = $1", array($id));
				}
			}
		}
		self::$created = array('ordrer' => array(), 'delivery_addresses' => array(), 'settings' => array());
		parent::tearDownAfterClass();
	}

	/** Put the shop_id column back if a run stopped while it was renamed. */
	private static function restoreColumn(): void
	{
		$hidden = self::one("SELECT 1 AS found FROM information_schema.columns
			WHERE table_schema = current_schema() AND table_name = 'ordrer' AND column_name = '" . self::HIDDEN . "'");
		if ($hidden) {
			self::rows('ALTER TABLE ordrer RENAME COLUMN ' . self::HIDDEN . ' TO shop_id');
		}
	}

	/** A new order for the debtor with empty delivery fields. */
	private function order(): int
	{
		$order = self::$fx->order(self::$debtor, array());
		$id = (int)$order['id'];
		self::$created['ordrer'][] = $id;
		self::rows("UPDATE ordrer SET lev_navn = '', lev_addr1 = '', lev_postnr = '' WHERE id = $1", array($id));
		return $id;
	}

	/** @return array{status: int, html: string, warnings: list<string>} */
	private function open(int $order): array
	{
		return $this->runChildJson('run_debitor_order_page.php', array("id=$order", CharacterizationEnv::sessionId()));
	}

	private function deliveryName(int $order): string
	{
		$row = self::one('SELECT lev_navn FROM ordrer WHERE id = $1', array($order));
		return (string)$row['lev_navn'];
	}

	private function assertNoShopIdError(array $result): void
	{
		$text = implode("\n", $result['warnings']) . "\n" . $result['html'];
		$this->assertStringNotContainsString('does not exist', $text, 'no database error on the way: ' . implode("\n", $result['warnings']));
	}

	public function testWithoutTheShopIdColumnTheOrderOpensWithoutAnErrorAndGetsTheDeliveryAddress(): void
	{
		$order = $this->order();
		self::rows('ALTER TABLE ordrer RENAME COLUMN shop_id TO ' . self::HIDDEN);
		try {
			$result = $this->open($order);
		} finally {
			self::restoreColumn();
		}

		$this->assertNoShopIdError($result);
		$this->assertSame(self::DELIVERY_NAME, $this->deliveryName($order), 'the order got the primary delivery address, as an order from no webshop');
	}

	public function testAWebshopOrderKeepsItsEmptyDeliveryAddress(): void
	{
		$order = $this->order();
		self::rows('UPDATE ordrer SET shop_id = 4711 WHERE id = $1', array($order));

		$result = $this->open($order);

		$this->assertNoShopIdError($result);
		$this->assertSame('', $this->deliveryName($order), 'an empty delivery address on a webshop order means the invoice address (SST-1050)');
	}

	public function testAnOrderWithoutAShopIdGetsTheDeliveryAddress(): void
	{
		$order = $this->order();

		$result = $this->open($order);

		$this->assertNoShopIdError($result);
		$this->assertSame(self::DELIVERY_NAME, $this->deliveryName($order));
	}
}
