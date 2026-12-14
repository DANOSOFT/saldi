<?php
// tests/characterization/api/ShopCreditNoteTest.test.php
//
// credit_shop_order in api/rest_api.php (create_credit_note()), called the way a shop calls it (run_rest_api.php),
// against the test group's own tenant.
//
// History:
// 20261214 CL/MJ SST-1145 Created. The line copy named ordrelinjer.varegruppe, a column the table does not have.
//                Every credit note was left without lines, its invoicing was refused, and the empty DK order blocked the next try.
//                Now the lines are copied and the credit note is invoiced; a line that cannot be copied leaves no credit note.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class ShopCreditNoteTest extends CharacterizationTestCase
{
	/** The tenant's REST key for this run only, never a literal in the repository. */
	private static string $key;

	private static int $shopId = 1145000;

	public static function setUpBeforeClass(): void
	{
		parent::setUpBeforeClass();
		self::$key = bin2hex(random_bytes(16));
		self::rows("DELETE FROM grupper WHERE art = 'API'");
		self::rows(
			"INSERT INTO grupper (beskrivelse, art, kodenr, box1, box2) VALUES ($1, 'API', '1', $2, '*')",
			[Fixtures::TAG, self::$key]
		);
	}

	protected function tearDown(): void
	{
		self::rows('DROP TRIGGER IF EXISTS sst1145_refuse_line ON ordrelinjer');
		self::rows('DROP FUNCTION IF EXISTS sst1145_refuse_line()');
	}

	/** The reported case: the credit note gets the original lines with negative quantities and is invoiced. */
	public function testACreditNoteGetsTheLinesAndIsInvoiced(): void
	{
		[$shopId, $original] = $this->invoicedShopOrder();

		$answer = $this->credit($shopId);

		$dk = self::one("SELECT id, status, kred_ord_id FROM ordrer WHERE art = 'DK' AND kred_ord_id = $1", [$original['id']]);
		$this->assertNotNull($dk, 'a credit note is created');
		$this->assertSame((int)$dk['id'], (int)$answer, 'the answer is the credit note id');
		$this->assertGreaterThanOrEqual(3, (int)$dk['status'], 'the credit note is invoiced');
		$lines = self::rows('SELECT vare_id, antal, pris, kred_linje_id FROM ordrelinjer WHERE ordre_id = $1 AND vare_id > 0 ORDER BY posnr', [$dk['id']]);
		$originalLines = self::rows('SELECT id, vare_id, antal, pris FROM ordrelinjer WHERE ordre_id = $1 ORDER BY posnr', [$original['id']]);
		$this->assertCount(2, $lines);
		foreach ($originalLines as $i => $o) {
			$this->assertSame((int)$o['vare_id'], (int)$lines[$i]['vare_id']);
			$this->assertEqualsWithDelta(-(float)$o['antal'], (float)$lines[$i]['antal'], 0.001);
			$this->assertEqualsWithDelta((float)$o['pris'], (float)$lines[$i]['pris'], 0.001);
			$this->assertSame((int)$o['id'], (int)$lines[$i]['kred_linje_id']);
		}
	}

	/** A line that cannot be copied leaves no empty credit note, so the shop can try again. */
	public function testAFailedLineLeavesNoCreditNoteAndTheShopCanTryAgain(): void
	{
		[$shopId, $original] = $this->invoicedShopOrder();
		self::rows("CREATE FUNCTION sst1145_refuse_line() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN RAISE EXCEPTION 'refused by the test'; END \$\$");
		self::rows('CREATE TRIGGER sst1145_refuse_line BEFORE INSERT ON ordrelinjer FOR EACH ROW WHEN (NEW.kred_linje_id > 0) EXECUTE FUNCTION sst1145_refuse_line()');

		$answer = $this->credit($shopId);

		$this->assertIsString($answer);
		$this->assertStringContainsString('no credit note', $answer);
		$this->assertSame([], self::rows("SELECT id FROM ordrer WHERE art = 'DK' AND kred_ord_id = $1", [$original['id']]), 'no credit note is left');

		$this->tearDown();
		$retry = $this->credit($shopId);
		$dk = self::one("SELECT id FROM ordrer WHERE art = 'DK' AND kred_ord_id = $1", [$original['id']]);
		$this->assertNotNull($dk, 'the second try creates the credit note');
		$this->assertSame((int)$dk['id'], (int)$retry);
	}

	/** A second call for a credited order still makes no second credit note. */
	public function testASecondCallMakesNoSecondCreditNote(): void
	{
		[$shopId, $original] = $this->invoicedShopOrder();
		$this->credit($shopId);

		$answer = $this->credit($shopId);

		$this->assertSame("Credit note already exists for order {$original['id']}", $answer);
		$this->assertCount(1, self::rows("SELECT id FROM ordrer WHERE art = 'DK' AND kred_ord_id = $1", [$original['id']]));
	}

	/**
	 * An invoiced webshop order with two item lines, linked to its shop order id in shop_ordrer.
	 *
	 * @return array{0: int, 1: array{id:int, ordrenr:int, sum:float, moms:float}}
	 */
	private function invoicedShopOrder(): array
	{
		$lines = [
			['item' => self::$fx->item(['salgspris' => 100]), 'antal' => 1],
			['item' => self::$fx->item(['salgspris' => 40]), 'antal' => 2],
		];
		$original = self::$fx->order(self::$fx->debtor(), $lines, ['status' => 3]);
		// afd as insert_shop_order() writes it: (int) of what the shop sent
		self::rows('UPDATE ordrer SET fakturanr = $1, fakturadate = $2, afd = 0 WHERE id = $3', [(string)$original['ordrenr'], date('Y-m-d'), $original['id']]);
		$shopId = ++self::$shopId;
		self::rows('INSERT INTO shop_ordrer (saldi_id, shop_id) VALUES ($1, $2)', [$original['id'], $shopId]);
		return [$shopId, $original];
	}

	/** @return mixed The decoded JSON answer. */
	private function credit(int $shopId)
	{
		$res = self::runChild('run_rest_api.php', [json_encode([
			'db' => CharacterizationEnv::testDb(),
			'saldiuser' => 'chartest',
			'key' => self::$key,
			'action' => 'credit_shop_order',
			'shop_ordre_id' => (string)$shopId,
		])]);
		$lines = array_values(array_filter(explode("\n", trim($res['stdout'])), 'strlen'));
		$this->assertNotEmpty($lines, "rest_api.php gave no answer.\nstdout: {$res['stdout']}\nstderr: {$res['stderr']}");
		return json_decode(end($lines), true);
	}
}
