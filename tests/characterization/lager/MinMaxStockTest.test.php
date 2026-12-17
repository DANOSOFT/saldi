<?php
// tests/characterization/lager/MinMaxStockTest.test.php
// History:
// 20261206 GEM/LH Created zero-DB tests for lager/minmaxstockHelper.php.

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../includes/std_func.php';
require_once __DIR__ . '/../../../lager/minmaxstockHelper.php';

final class MinMaxStockTest extends TestCase
{
	public function testBizsys49PlusOneRuleOnlyAffectsBizsys49(): void
	{
		$vGr = ['1'];
		$warehouses = [['kodenr' => '1', 'beskrivelse' => 'Hovedlager']];
		$items = [['id' => 10, 'varenr' => 'V-10', 'beskrivelse' => 'Skrue', 'gruppe' => '1', 'min_lager' => '5', 'max_lager' => '10']];
		$stockRows = [
			['vare_id' => 10, 'lager' => '1', 'beholdning' => 6],
			['vare_id' => 10, 'lager' => '1', 'beholdning' => 7],
		];

		self::assertSame([], minmaxstock_calculate_rows($vGr, $items, $warehouses, $stockRows, 'saldi_1'));

		$bizRows = minmaxstock_calculate_rows($vGr, $items, $warehouses, $stockRows, 'bizsys_49');
		self::assertCount(1, $bizRows);
		self::assertSame(['6,00', '5,00', '10,00', '4,00'], [$bizRows[0]['stock_dk'], $bizRows[0]['min_dk'], $bizRows[0]['max_dk'], $bizRows[0]['buy_dk']]);
	}

	public function testMultipleStockRowsPerItemAndWarehouseStayInOrderAndEncodeCsv(): void
	{
		$vGr = ['2', '1'];
		$warehouses = [['kodenr' => 1, 'beskrivelse' => 'Lager Ø'], ['kodenr' => 2, 'beskrivelse' => 'Fjern']];
		$items = [
			['id' => 1, 'varenr' => 'MÆLK', 'beskrivelse' => 'Sødmælk', 'gruppe' => '1', 'min_lager' => 5, 'max_lager' => 12],
			['id' => 2, 'varenr' => 'ZERO', 'beskrivelse' => 'Skip max 0', 'gruppe' => '1', 'min_lager' => 5, 'max_lager' => 0],
			['id' => 3, 'varenr' => 'GRP2', 'beskrivelse' => 'Først', 'gruppe' => '2', 'min_lager' => 2, 'max_lager' => 8],
		];
		$stockRows = [
			['vare_id' => 1, 'lager' => 1, 'beholdning' => 2],
			['vare_id' => 1, 'lager' => 1, 'beholdning' => 5],
			['vare_id' => 1, 'lager' => 2, 'beholdning' => 1],
			['vare_id' => 2, 'lager' => 1, 'beholdning' => 0],
			['vare_id' => 3, 'lager' => 1, 'beholdning' => null],
		];

		$rows = minmaxstock_calculate_rows($vGr, $items, $warehouses, $stockRows, 'saldi_1');
		self::assertSame(['GRP2', 'MÆLK', 'MÆLK', 'MÆLK'], array_column($rows, 'varenr'));
		self::assertSame(['0,00', '2,00', '5,00', '1,00'], array_column($rows, 'stock_dk'));
		self::assertSame(['8,00', '10,00', '7,00', '11,00'], array_column($rows, 'buy_dk'));
		self::assertSame(['Lager Ø', 'Lager Ø', 'Lager Ø', 'Fjern'], array_column($rows, 'warehouse'));

		$expectedCsv = 'Lager Ø;' . mb_convert_encoding('MÆLK', 'ISO-8859-1', 'UTF-8') . ';' . mb_convert_encoding('Sødmælk', 'ISO-8859-1', 'UTF-8') . ";2,00;5,00;12,00;10,00\n";
		self::assertSame($expectedCsv, $rows[1]['csv_line']);
	}

	public function testTextWarehouseCodeOnePointFiveIsNotMergedWithWarehouseOne(): void
	{
		$warehouses = [['kodenr' => 1, 'beskrivelse' => 'Hovedlager'], ['kodenr' => '1.5', 'beskrivelse' => 'Mellemlager']];
		$items = [['id' => 20, 'varenr' => 'DEL-20', 'beskrivelse' => 'Bolte', 'gruppe' => '1', 'min_lager' => 5, 'max_lager' => 10]];
		$stockRows = [['vare_id' => 20, 'lager' => '1.5', 'beholdning' => 1]];

		$rows = minmaxstock_calculate_rows(['1'], $items, $warehouses, $stockRows, 'saldi_1');
		self::assertCount(1, $rows);
		self::assertSame('Mellemlager', $rows[0]['warehouse']);
		self::assertSame('9,00', $rows[0]['buy_dk']);
		self::assertSame([], minmaxstock_calculate_rows(['1'], $items, [$warehouses[0]], $stockRows, 'saldi_1'));
	}
}
