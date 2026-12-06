<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- lager/minmaxstockHelper.php --- ver 5.1.1 --- 2026-12-06 ---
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
// but WITHOUT ANY KIND OF CLAIM OR WARRANTY. See
// GNU General Public License for more details.
//
// Copyright (c) 2003-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20261206 GEM/LH Extracted min/max reorder calculation helper from lager/minmaxstock.php.

if (!function_exists('minmaxstock_calculate_rows')) {
	/**
	 * Calculate min/max reorder rows in group -> item -> warehouse -> stock-row order.
	 *
	 * @param array<int, int|string> $vGr Enabled product-group codes (art='VG', box8='on').
	 * @param array<int, array<string, mixed>> $items Item rows from varer.
	 * @param array<int, array{kodenr: int|string, beskrivelse: string}> $warehouses Stock locations (art='LG').
	 * @param array<int, array<string, mixed>> $stockRows Stock rows from lagerstatus.
	 * @param string $db Tenant database name (applies bizsys_49 +1 min rule).
	 * @return array<int, array{
	 *   warehouse: string,   Warehouse label.
	 *   varenr: string,      Item number.
	 *   beskrivelse: string, Item description.
	 *   stock_dk: string,    Formatted current stock.
	 *   min_dk: string,      Formatted item min stock.
	 *   max_dk: string,      Formatted item max stock.
	 *   buy_dk: string,      Formatted reorder quantity (max - stock).
	 *   csv_line: string,    ISO-8859-1 semicolon CSV line with trailing LF.
	 * }>
	 */
	function minmaxstock_calculate_rows(array $vGr, array $items, array $warehouses, array $stockRows, string $db): array {
		$stockByItem = array();
		foreach ($stockRows as $sr) {
			$stockByItem[(string)$sr['vare_id']][] = $sr;
		}
		$rows = array();
		foreach ($vGr as $groupCode) {
			foreach ($items as $item) {
				$itemMin = $item['min_lager'] * 1;
				$itemMax = $item['max_lager'] * 1;
				$itemStocks = $stockByItem[(string)$item['id']] ?? array();
				if ($item['gruppe'] != $groupCode || $itemMin <= 0 || $itemMax <= 0 || !$itemStocks) {
					continue;
				}
				$effectiveMin = ($db == 'bizsys_49') ? $itemMin + 1 : $itemMin;
				foreach ($warehouses as $wh) {
					foreach ($itemStocks as $sr) {
						if ($sr['lager'] != $wh['kodenr']) {
							continue;
						}
						$qty = isset($sr['beholdning']) ? $sr['beholdning'] : 0;
						if ($effectiveMin >= $qty) {
							$stockDk = dkdecimal($qty);
							$minDk = dkdecimal($itemMin);
							$maxDk = dkdecimal($itemMax);
							$buyDk = dkdecimal($itemMax - $qty);
							$csvLine = $wh['beskrivelse'] . ';'
								. mb_convert_encoding($item['varenr'], 'ISO-8859-1', 'UTF-8') . ';'
								. mb_convert_encoding($item['beskrivelse'], 'ISO-8859-1', 'UTF-8') . ';'
								. "$stockDk;$minDk;$maxDk;$buyDk\n";
							$rows[] = array(
								'warehouse' => $wh['beskrivelse'], 'varenr' => $item['varenr'], 'beskrivelse' => $item['beskrivelse'],
								'stock_dk' => $stockDk, 'min_dk' => $minDk, 'max_dk' => $maxDk, 'buy_dk' => $buyDk, 'csv_line' => $csvLine,
							);
						}
					}
				}
			}
		}
		return $rows;
	}
}
