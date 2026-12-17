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
//                A purchase order with the same order number is not taken for the credit note, and a variant line keeps its variant (review).
// 20261215 CL/MJ SST-1145 A failed cleanup after a failed line copy is named in the answer (CodeRabbit).
//                A failed line delete keeps the header, so no copied line points at a deleted order (CodeRabbit).
// 20261216 CL/MJ SST-1145 The cleanup leaves an invoiced credit note alone and names it in the answer (review).
// 20261217 CL/MJ SST-1145 A call made while another call holds the original waits for that call's credit note and makes none of its own (CodeRabbit).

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
		self::rows('DROP TRIGGER IF EXISTS sst1145_refuse_line_delete ON ordrelinjer');
		self::rows('DROP FUNCTION IF EXISTS sst1145_refuse_line()');
		self::rows('DROP TRIGGER IF EXISTS sst1145_invoiced_header ON ordrer');
		self::rows('DROP FUNCTION IF EXISTS sst1145_invoiced_header()');
		self::rows('DROP TRIGGER IF EXISTS sst1145_refuse_delete ON ordrer');
		self::rows('DROP FUNCTION IF EXISTS sst1145_refuse_delete()');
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

	/** The second line cannot be copied: the first one and the header are removed again, so the shop can try again. */
	public function testAFailedLineLeavesNoCreditNoteAndTheShopCanTryAgain(): void
	{
		[$shopId, $original] = $this->invoicedShopOrder();
		self::rows("CREATE FUNCTION sst1145_refuse_line() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN RAISE EXCEPTION 'refused by the test'; END \$\$");
		self::rows('CREATE TRIGGER sst1145_refuse_line BEFORE INSERT ON ordrelinjer FOR EACH ROW WHEN (NEW.kred_linje_id > 0 AND NEW.posnr = 2) EXECUTE FUNCTION sst1145_refuse_line()');

		$answer = $this->credit($shopId);

		$this->assertIsString($answer);
		$this->assertStringContainsString('no credit note', $answer);
		$this->assertSame([], self::rows("SELECT id FROM ordrer WHERE art = 'DK' AND kred_ord_id = $1", [$original['id']]), 'no credit note is left');
		$this->assertSame([], self::rows('SELECT o.id FROM ordrelinjer o LEFT JOIN ordrer h ON h.id = o.ordre_id WHERE h.id IS NULL AND o.kred_linje_id > 0'), 'the line copied before the refused one is removed too');

		$this->tearDown();
		$retry = $this->credit($shopId);
		$dk = self::one("SELECT id FROM ordrer WHERE art = 'DK' AND kred_ord_id = $1", [$original['id']]);
		$this->assertNotNull($dk, 'the second try creates the credit note');
		$this->assertSame((int)$dk['id'], (int)$retry);
	}

	/** The credit note cannot be removed again either: the answer says it is still there instead of "no credit note created". */
	public function testACreditNoteThatCannotBeRemovedIsNamedInTheAnswer(): void
	{
		[$shopId, $original] = $this->invoicedShopOrder();
		self::rows("CREATE FUNCTION sst1145_refuse_line() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN RAISE EXCEPTION 'refused by the test'; END \$\$");
		self::rows('CREATE TRIGGER sst1145_refuse_line BEFORE INSERT ON ordrelinjer FOR EACH ROW WHEN (NEW.kred_linje_id > 0 AND NEW.posnr = 2) EXECUTE FUNCTION sst1145_refuse_line()');
		self::rows("CREATE FUNCTION sst1145_refuse_delete() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN RAISE EXCEPTION 'refused by the test'; END \$\$");
		self::rows("CREATE TRIGGER sst1145_refuse_delete BEFORE DELETE ON ordrer FOR EACH ROW WHEN (OLD.art = 'DK') EXECUTE FUNCTION sst1145_refuse_delete()");

		$answer = $this->credit($shopId);

		$dk = self::one("SELECT id FROM ordrer WHERE art = 'DK' AND kred_ord_id = $1", [$original['id']]);
		$this->assertNotNull($dk, 'the credit note is still there');
		$this->assertIsString($answer);
		$this->assertStringNotContainsString('no credit note', $answer);
		$this->assertStringContainsString("cleanup of credit note {$dk['id']} failed", $answer);

		$this->tearDown();
		self::rows('DELETE FROM ordrelinjer WHERE ordre_id = $1', [$dk['id']]);
		self::rows('DELETE FROM ordrer WHERE id = $1', [$dk['id']]);
	}

	/** The copied line cannot be deleted: the header is kept too, so no line is left pointing at a deleted order. */
	public function testAFailedLineDeleteKeepsTheHeader(): void
	{
		[$shopId, $original] = $this->invoicedShopOrder();
		self::rows("CREATE FUNCTION sst1145_refuse_line() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN RAISE EXCEPTION 'refused by the test'; END \$\$");
		self::rows('CREATE TRIGGER sst1145_refuse_line BEFORE INSERT ON ordrelinjer FOR EACH ROW WHEN (NEW.kred_linje_id > 0 AND NEW.posnr = 2) EXECUTE FUNCTION sst1145_refuse_line()');
		self::rows('CREATE TRIGGER sst1145_refuse_line_delete BEFORE DELETE ON ordrelinjer FOR EACH ROW WHEN (OLD.kred_linje_id > 0) EXECUTE FUNCTION sst1145_refuse_line()');

		$answer = $this->credit($shopId);

		$dk = self::one("SELECT id FROM ordrer WHERE art = 'DK' AND kred_ord_id = $1", [$original['id']]);
		$this->assertNotNull($dk, 'the header is kept');
		$this->assertCount(1, self::rows('SELECT id FROM ordrelinjer WHERE ordre_id = $1', [$dk['id']]), 'the copied line still has its header');
		$this->assertStringContainsString("cleanup of credit note {$dk['id']} failed", (string)$answer);

		$this->tearDown();
		self::rows('DELETE FROM ordrelinjer WHERE ordre_id = $1', [$dk['id']]);
		self::rows('DELETE FROM ordrer WHERE id = $1', [$dk['id']]);
	}

	/** The credit note the lookup returns is already invoiced (another call's, made at the same moment): the cleanup leaves it and its lines alone. */
	public function testTheCleanupLeavesAnInvoicedCreditNoteAlone(): void
	{
		[$shopId, $original] = $this->invoicedShopOrder();
		self::rows("CREATE FUNCTION sst1145_refuse_line() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN RAISE EXCEPTION 'refused by the test'; END \$\$");
		self::rows('CREATE TRIGGER sst1145_refuse_line BEFORE INSERT ON ordrelinjer FOR EACH ROW WHEN (NEW.kred_linje_id > 0 AND NEW.posnr = 2) EXECUTE FUNCTION sst1145_refuse_line()');
		self::rows("CREATE FUNCTION sst1145_invoiced_header() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN NEW.status := 3; RETURN NEW; END \$\$");
		self::rows("CREATE TRIGGER sst1145_invoiced_header BEFORE INSERT ON ordrer FOR EACH ROW WHEN (NEW.art = 'DK') EXECUTE FUNCTION sst1145_invoiced_header()");

		$answer = $this->credit($shopId);

		$dk = self::one("SELECT id FROM ordrer WHERE art = 'DK' AND kred_ord_id = $1", [$original['id']]);
		$this->assertNotNull($dk, 'the invoiced credit note is kept');
		$this->assertStringContainsString("credit note {$dk['id']} is already invoiced", (string)$answer);
		$this->assertCount(1, self::rows('SELECT id FROM ordrelinjer WHERE ordre_id = $1', [$dk['id']]), 'and so is its line');

		$this->tearDown();
		self::rows('DELETE FROM ordrelinjer WHERE ordre_id = $1', [$dk['id']]);
		self::rows('DELETE FROM ordrer WHERE id = $1', [$dk['id']]);
	}

	/** A purchase order that already has the credit note's order number gets no lines, and the credit note is found by itself. */
	public function testAnOrderNumberSharedWithAPurchaseOrderIsNotMixedUp(): void
	{
		[$shopId, $original] = $this->invoicedShopOrder();
		$next = (int)self::one("SELECT COALESCE(max(ordrenr), 0) + 1 AS n FROM ordrer WHERE art IN ('DO', 'DK')")['n'];
		$purchase = self::$fx->creditorOrder(self::$fx->creditor(), [['item' => self::$fx->item(['salgspris' => 10])]]);
		self::rows('UPDATE ordrer SET ordrenr = $1 WHERE id = $2', [$next, $purchase['id']]);

		$answer = $this->credit($shopId);

		$dk = self::one("SELECT id, ordrenr FROM ordrer WHERE art = 'DK' AND kred_ord_id = $1", [$original['id']]);
		$this->assertNotNull($dk);
		$this->assertSame($next, (int)$dk['ordrenr'], 'the credit note shares the purchase order\'s number');
		$this->assertSame((int)$dk['id'], (int)$answer);
		$this->assertCount(2, self::rows('SELECT id FROM ordrelinjer WHERE ordre_id = $1 AND vare_id > 0', [$dk['id']]));
		$this->assertCount(1, self::rows('SELECT id FROM ordrelinjer WHERE ordre_id = $1', [$purchase['id']]), 'the purchase order keeps its own line only');
	}

	/** A variant item's line keeps its variant, which levering() needs: without it the invoicing stopped with an alert. */
	public function testAVariantLineKeepsItsVariant(): void
	{
		[$shopId, $original] = $this->invoicedShopOrder();
		$line = self::one('SELECT id, vare_id FROM ordrelinjer WHERE ordre_id = $1 ORDER BY posnr LIMIT 1', [$original['id']]);
		$variant = self::one(
			"INSERT INTO variant_varer (vare_id, variant_type, variant_beholdning, variant_stregkode, lager) VALUES ($1, 1, 0, $2, 1) RETURNING id",
			[$line['vare_id'], 'SST1145-' . $shopId]
		);
		self::rows('UPDATE ordrelinjer SET variant_id = $1 WHERE id = $2', [(string)$variant['id'], $line['id']]);

		$answer = $this->credit($shopId);

		$dk = self::one("SELECT id, status FROM ordrer WHERE art = 'DK' AND kred_ord_id = $1", [$original['id']]);
		$this->assertNotNull($dk);
		$this->assertSame((int)$dk['id'], (int)$answer, 'the answer is the credit note id');
		$this->assertGreaterThanOrEqual(3, (int)$dk['status']);
		$copied = self::one('SELECT variant_id FROM ordrelinjer WHERE ordre_id = $1 AND kred_linje_id = $2', [$dk['id'], $line['id']]);
		$this->assertSame((string)$variant['id'], (string)$copied['variant_id']);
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

	/** A call made while another call holds the original waits for that call's credit note and makes none of its own. */
	public function testTwoCallsAtOnceMakeOneCreditNote(): void
	{
		[$shopId, $original] = $this->invoicedShopOrder();
		// a second connection plays the first call: it holds the original and inserts its credit note
		$first = CharacterizationEnv::connect(CharacterizationEnv::testDb());
		CharacterizationEnv::rows($first, 'BEGIN');
		CharacterizationEnv::rows($first, 'SELECT id FROM ordrer WHERE id = $1 FOR UPDATE', [$original['id']]);
		$errFile = tmpfile();
		$proc = proc_open(
			[PHP_BINARY, __DIR__ . '/../support/run_rest_api.php', $this->creditRequest($shopId)],
			[0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => $errFile],
			$pipes
		);
		$this->assertIsResource($proc, 'could not start child php');
		fclose($pipes[0]);
		usleep(1500000);
		// then takes the number as get_next_order_number() does: with the original locked first, this deadlocked against the waiting call
		CharacterizationEnv::rows($first, 'LOCK TABLE ordrer IN EXCLUSIVE MODE');
		$firstDk = CharacterizationEnv::one(
			$first,
			"INSERT INTO ordrer (ordrenr, art, kred_ord_id, status, konto_id) SELECT 991145, 'DK', id, 0, konto_id FROM ordrer WHERE id = $1 RETURNING id",
			[$original['id']]
		);
		CharacterizationEnv::rows($first, 'COMMIT');
		pg_close($first);
		$stdout = (string)stream_get_contents($pipes[1]);
		fclose($pipes[1]);
		proc_close($proc);
		rewind($errFile);
		$stderr = (string)stream_get_contents($errFile);
		fclose($errFile);

		$lines = array_values(array_filter(explode("\n", trim($stdout)), 'strlen'));
		$answer = $lines !== [] ? json_decode(end($lines), true) : null;
		$dks = self::rows("SELECT id FROM ordrer WHERE art = 'DK' AND kred_ord_id = $1", [$original['id']]);
		foreach ($dks as $dk) {
			self::rows('DELETE FROM ordrelinjer WHERE ordre_id = $1', [$dk['id']]);
			self::rows('DELETE FROM ordrer WHERE id = $1', [$dk['id']]);
		}
		$this->assertSame("Credit note already exists for order {$original['id']}", $answer, "stdout: $stdout\nstderr: $stderr");
		$this->assertSame([(string)$firstDk['id']], array_map(static fn(array $r): string => (string)$r['id'], $dks), 'only the first call made a credit note');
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
		$res = self::runChild('run_rest_api.php', [$this->creditRequest($shopId)]);
		$lines = array_values(array_filter(explode("\n", trim($res['stdout'])), 'strlen'));
		$this->assertNotEmpty($lines, "rest_api.php gave no answer.\nstdout: {$res['stdout']}\nstderr: {$res['stderr']}");
		return json_decode(end($lines), true);
	}

	/** The credit_shop_order request as the shop sends it, for run_rest_api.php. */
	private function creditRequest(int $shopId): string
	{
		return (string)json_encode([
			'db' => CharacterizationEnv::testDb(),
			'saldiuser' => 'chartest',
			'key' => self::$key,
			'action' => 'credit_shop_order',
			'shop_ordre_id' => (string)$shopId,
		]);
	}
}
