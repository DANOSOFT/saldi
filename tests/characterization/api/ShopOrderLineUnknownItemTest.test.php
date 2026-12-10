<?php
// tests/characterization/api/ShopOrderLineUnknownItemTest.test.php
//
// insert_shop_orderline in api/rest_api.php, called the way a shop calls it (run_rest_api.php), against the
// test group's own tenant; and the order page (run_debitor_order_page.php) showing the warning it leaves.
//
// History:
// 20261209 CL/LH MB-107 Created. A shop line whose item number Saldi did not know became two blank 0-kr lines and was answered with a line id, so the order stayed a 0.00 kr offer and the customer deleted it as junk (pos_52, 2026-12-09).
//                Now no line is created, the answer is an error and the order gets a note, which the order page shows even when internal order notes are off.
//                Known items and description-only lines are pinned as they were.

use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class ShopOrderLineUnknownItemTest extends CharacterizationTestCase
{
	/** The tenant's REST key for this run only, never a literal in the repository. */
	private static string $key;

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

	/** @return array<string, array{array<string,string>, string}> what the shop sends for an item Saldi does not have */
	public static function unknownIdentities(): array
	{
		return [
			'varenr'    => [['varenr' => 'MB107-UKENDT'], 'varenr MB107-UKENDT'],
			'stregkode' => [['stregkode' => '5700000000107'], 'stregkode 5700000000107'],
		];
	}

	/** The reported case: no line, an error answer, and the warning appended below the shop's own note. */
	#[DataProvider('unknownIdentities')]
	public function testAnUnknownItemCreatesNoLineAndNotesTheOrder(array $identity, string $sent): void
	{
		$order = $this->order('Leveres efter kl. 16');

		$answer = $this->line($order, $identity + ['beskrivelse' => 'Trådløs mus', 'antal' => '1', 'pris' => '312']);

		$this->assertSame("Unknown item identity ($sent); no line created", $answer);
		$this->assertSame([], self::rows('SELECT id FROM ordrelinjer WHERE ordre_id = $1', [$order]), 'no order line is written');
		$this->assertSame(
			"Leveres efter kl. 16\nWebshop: $sent findes ikke i Saldi - linjen blev ikke oprettet (Trådløs mus, antal 1, pris 312). Ordren er ikke komplet.",
			$this->notes($order)
		);
	}

	public function testAKnownItemStillGetsItsLine(): void
	{
		$item = self::$fx->item(['salgspris' => 312]);
		$order = $this->order('');

		$answer = $this->line($order, ['varenr' => $item['varenr'], 'beskrivelse' => 'Mus', 'antal' => '1', 'pris' => '312']);

		$line = self::one('SELECT id, vare_id FROM ordrelinjer WHERE ordre_id = $1', [$order]);
		$this->assertNotNull($line);
		$this->assertSame((int)$line['id'], (int)$answer, 'the answer is the line id');
		$this->assertSame($item['id'], (int)$line['vare_id']);
		$this->assertSame('', $this->notes($order));
	}

	public function testADescriptionOnlyLineIsStillATextLine(): void
	{
		$order = $this->order('');

		$answer = $this->line($order, ['beskrivelse' => 'Pakkes som gave', 'antal' => '0', 'pris' => '0']);

		$texts = self::rows('SELECT id, beskrivelse FROM ordrelinjer WHERE ordre_id = $1 AND vare_id = 0 ORDER BY id', [$order]);
		$this->assertCount(2, $texts, 'as before: a blank separator line and the text line');
		$this->assertSame('Pakkes som gave', $texts[1]['beskrivelse']);
		$this->assertSame((int)$texts[1]['id'], (int)$answer);
		$this->assertSame('', $this->notes($order));
	}

	/** With internal order notes off (no settings row at all), the box shows for a webshop warning and stays hidden for an ordinary note. */
	public function testTheOrderPageShowsAWebshopWarningWithoutTheSetting(): void
	{
		self::rows("DELETE FROM settings WHERE var_name = 'orderNoteEnabled'");
		$warned = $this->order('');
		$this->line($warned, ['varenr' => 'MB107-<b>X</b>', 'beskrivelse' => 'Mus', 'antal' => '1', 'pris' => '312']);
		$ordinary = $this->order('Ring inden levering');

		$warnedHtml = $this->page($warned);
		$ordinaryHtml = $this->page($ordinary);

		$this->assertStringContainsString("name='orderNoteText'", $warnedHtml, 'the note box is shown');
		$this->assertStringContainsString('Webshop: varenr MB107-bX/b findes ikke i Saldi', $warnedHtml);
		$this->assertStringNotContainsString("name='orderNoteText'", $ordinaryHtml, 'an ordinary note stays hidden while the setting is off');
	}

	/** A shop order header as insert_shop_order leaves it: the shop total is on the header, no lines yet. */
	private function order(string $notes): int
	{
		$order = self::$fx->order(self::$fx->debtor(), [], ['status' => 0]);
		self::rows('UPDATE ordrer SET notes = $1, sum = 312, moms = 78 WHERE id = $2', [$notes, $order['id']]);
		return $order['id'];
	}

	private function notes(int $order): string
	{
		return (string)self::one('SELECT notes FROM ordrer WHERE id = $1', [$order])['notes'];
	}

	private function page(int $order): string
	{
		$res = $this->runChildJson('run_debitor_order_page.php', ["id=$order", CharacterizationEnv::sessionId()]);
		return (string)$res['html'];
	}

	/**
	 * @param array<string,string> $fields
	 * @return mixed The decoded JSON answer.
	 */
	private function line(int $order, array $fields)
	{
		$res = self::runChild('run_rest_api.php', [json_encode([
			'db' => CharacterizationEnv::testDb(),
			'saldiuser' => 'chartest',
			'key' => self::$key,
			'action' => 'insert_shop_orderline',
			'saldi_ordre_id' => (string)$order,
			'lager' => '1',
			'rabat' => '0',
			'momsfri' => '',
		] + $fields)]);
		$lines = array_values(array_filter(explode("\n", trim($res['stdout'])), 'strlen')); // keeps an answer of "0"
		$this->assertCount(1, $lines, "rest_api.php must answer one JSON line and nothing else.\nstdout: {$res['stdout']}\nstderr: {$res['stderr']}");
		return json_decode(end($lines), true);
	}
}
