<?php

declare(strict_types=1);

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

/**
 * The order import (debitor/csv2ordre.php, Debitor » Ordrer » Importér ordrer) reading the VAT rate of an order from
 * the debitor's group, in a real tenant: the page runs as a child process (support/run_csv2ordre_import.php).
 *
 * overfoer_data() reads the debitor group's VAT group (art DG, box1, e.g. "S1") and then the VAT group's rate (art SM,
 * box2). A group without sales VAT (box1 empty) or a group number without a DG row gave an empty VAT group, and
 * PostgreSQL refused `kodenr = ''` on the integer column: the import's transaction was aborted and no order was
 * imported (SST-1118). Pins: such a debitor's order is imported at VAT rate 0 with its lines, and a group with VAT
 * gets the rate of the active fiscal year's rows.
 *
 * History:
 * 20261216 CL/MMR Created for SST-1118.
 */
final class CsvOrderImportVatGroupTest extends CharacterizationTestCase
{
	private const ITEM = 'SST1118A';

	/** @var list<string> */
	private static array $files = [];

	public static function tearDownAfterClass(): void
	{
		foreach (self::$files as $file) {
			@unlink($file);
		}
		parent::tearDownAfterClass();
	}

	private static function group(string $art, int $kodenr, string $box1, string $box2, int $fiscalYear): void
	{
		self::rows(
			"INSERT INTO grupper (id, beskrivelse, kodenr, art, box1, box2, fiscal_year) VALUES ($1, 'SST-1118 test', $2, $3, $4, $5, $6)",
			[CharacterizationEnv::nextId(self::$tenant, 'grupper'), $kodenr, $art, $box1, $box2, $fiscalYear]
		);
	}

	/** A debitor in the given group, and the stock item the file orders. @return array{id:int, kontonr:string} */
	private static function debtorInGroup(int $gruppe): array
	{
		$debtor = self::$fx->debtor();
		self::rows('UPDATE adresser SET gruppe = $1 WHERE id = $2', [$gruppe, $debtor['id']]);
		if (self::one('SELECT id FROM varer WHERE varenr = $1', [self::ITEM]) === null) {
			self::$fx->item(['varenr' => self::ITEM, 'beskrivelse' => 'SST-1118 vare', 'salgspris' => 15.0]);
		}
		return $debtor;
	}

	/**
	 * Import one order for the debitor: a line with the known item and a line with an unknown item number, which the
	 * page inserts as a comment line.
	 *
	 * @param array{id:int, kontonr:string} $debtor
	 * @return array{order: array<string, string|null>|null, lines: list<array<string, string|null>>, output: string}
	 */
	private static function import(array $debtor, string $separator = ';'): array
	{
		$lines = array(
			array($debtor['kontonr'], '1', '01-12-2026', '', '', '', '', '', '', '', '', self::ITEM, 'SST-1118 vare', '2', '15'),
			array($debtor['kontonr'], '1', '01-12-2026', '', '', '', '', '', '', '', '', 'NOPE1118', 'Ukendt vare', '1', '10'),
		);
		$file = tempnam(sys_get_temp_dir(), 'csv2ordre');
		file_put_contents($file, implode("\r\n", array_map(fn($l) => implode($separator, $l), $lines)) . "\r\n");
		chmod($file, 0644);
		self::$files[] = $file;

		CharacterizationEnv::resyncSequences(self::$tenant); // the fixtures insert explicit ids; the page's own inserts use the sequences
		$res = self::runChild('run_csv2ordre_import.php', [$file, CharacterizationEnv::sessionId(), '1']);
		$output = $res['stdout'] . "\nstderr: " . $res['stderr'];
		self::assertStringContainsString('CHARTEST_PAGE_DONE', $res['stdout'], "the page ran to the end\n$output");

		$order = self::one("SELECT id, momssats, sum FROM ordrer WHERE konto_id = $1 AND art = 'DO' ORDER BY id DESC LIMIT 1", [$debtor['id']]);
		$orderLines = $order === null ? array() : self::rows(
			'SELECT vare_id, varenr, beskrivelse, antal, pris FROM ordrelinjer WHERE ordre_id = $1 ORDER BY posnr',
			[$order['id']]
		);
		return array('order' => $order, 'lines' => $orderLines, 'output' => $output);
	}

	/** @param array{order: array<string, string|null>|null, lines: list<array<string, string|null>>, output: string} $result */
	private static function assertImported(array $result, float $momssats): void
	{
		self::assertStringNotContainsString('CHARTEST_DB_ERROR', $result['output'], 'every statement the import sent succeeded');
		self::assertNotNull($result['order'], "the order was imported\n{$result['output']}");
		self::assertSame($momssats, (float) $result['order']['momssats'], 'VAT rate of the order');
		self::assertSame(30.0, (float) $result['order']['sum'], 'order total: 2 x 15, the comment line has no amount');
		self::assertCount(2, $result['lines'], 'the item line and the comment line');
		self::assertSame(self::ITEM, $result['lines'][0]['varenr']);
		self::assertSame([2.0, 15.0], [(float) $result['lines'][0]['antal'], (float) $result['lines'][0]['pris']]);
		self::assertSame('Ukendt vare', $result['lines'][1]['beskrivelse']);
		self::assertEmpty($result['lines'][1]['vare_id'], 'the unknown item number becomes a comment line');
	}

	public function testADebitorGroupWithoutVatImportsTheOrderAtVatRateZero(): void
	{
		self::group('DG', 95, '', '', self::$regnaar); // a VAT-exempt group: no VAT group in box1
		$debtor = self::debtorInGroup(95);
		self::assertImported(self::import($debtor), 0.0);
		$debtor = self::debtorInGroup(95);
		self::assertImported(self::import($debtor, "\t"), 0.0);
	}

	public function testADebitorGroupWithoutAGroupRowImportsTheOrderAtVatRateZero(): void
	{
		self::assertNull(self::one("SELECT id FROM grupper WHERE art = 'DG' AND kodenr = 94"));
		self::assertImported(self::import(self::debtorInGroup(94)), 0.0);
	}

	public function testAGroupWithVatGetsTheRateOfTheActiveFiscalYear(): void
	{
		$otherYear = self::$regnaar + 100;
		self::group('DG', 96, 'S9', '', $otherYear);
		self::group('SM', 9, '', '77', $otherYear);
		self::group('DG', 96, 'S9', '', self::$regnaar);
		self::group('SM', 9, '', '12.5', self::$regnaar);
		self::assertImported(self::import(self::debtorInGroup(96)), 12.5);
	}
}
