<?php
// tests/characterization/lager/UdlobsrapportHelperTest.test.php
// History:
// 20261206 GEM/LH Created zero-DB tests for lager/udlobsrapportHelper.php.

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../includes/std_func.php';
require_once __DIR__ . '/../../../lager/udlobsrapportHelper.php';

final class UdlobsrapportHelperTest extends TestCase
{
	/** @return array<string, mixed> */
	private static function row(array $overrides = []): array
	{
		return $overrides + [
			'varenr' => 'MÆLK-1', 'beskrivelse' => 'Økologisk mælk', 'batch_no' => 'B-01',
			'due_date' => '2026-12-05', 'rest' => '10', 'kostpris' => '12.50', 'lager' => 1,
		];
	}

	public function testCutoffAndWarningDatesPreserveStrtotimeAcrossNuukDst(): void
	{
		$prevTz = date_default_timezone_get();
		date_default_timezone_set('America/Nuuk');
		try {
			$ts = strtotime('2026-03-21 23:30:00');
			self::assertSame(['today' => '2026-03-21', 'end_date' => '2026-03-29', 'warning_date' => '2026-03-29'], udlobsrapport_cutoff_dates(7, 7, $ts));
			self::assertNull(udlobsrapport_cutoff_dates(0, 7, $ts)['end_date']);

			$onDst = udlobsrapport_prepare_row(self::row(['due_date' => '2026-03-29']), [1 => 'Hovedlager'], 7, $ts);
			self::assertSame('warning', $onDst['status']);
			self::assertSame(8, $onDst['days']);
			self::assertSame("style='background-color:#ffffcc;'", $onDst['bg']);

			$afterDst = udlobsrapport_prepare_row(self::row(['due_date' => '2026-03-30']), [1 => 'Hovedlager'], 7, $ts);
			self::assertSame('ok', $afterDst['status']);
			self::assertSame("style='background-color:#ccffcc;'", $afterDst['bg']);
		} finally {
			date_default_timezone_set($prevTz);
		}
	}

	public function testPrepareRowCoversExpiredWarningOkNoneAndWarehouseFallbacks(): void
	{
		$prevTz = date_default_timezone_get();
		date_default_timezone_set('UTC');
		try {
			$ts = strtotime('2026-12-06 12:00:00');
			$lagernavn = [1 => 'Hovedlager', 2 => 'Kølelager'];

			$expired = udlobsrapport_prepare_row(self::row(['due_date' => '2026-12-05', 'lager' => 0]), $lagernavn, 30, $ts);
			self::assertSame(-1, $expired['days']);
			self::assertSame('expired', $expired['status']);
			self::assertSame("style='background-color:#ffcccc;'", $expired['bg']);
			self::assertSame(125.0, $expired['value']);
			self::assertSame('Hovedlager', $expired['lager_name']);
			self::assertSame(['05-12-2026', '10,00', '125,00'], [$expired['due_date_dk'], $expired['rest_dk'], $expired['value_dk']]);
			self::assertSame(['MÆLK-1', 'Økologisk mælk', 'B-01', '2026-12-05', -1, '10', '125,00', 'Hovedlager'], $expired['csv']);

			$warn = udlobsrapport_prepare_row(self::row(['due_date' => '2027-01-05', 'lager' => 9]), $lagernavn, 30, $ts);
			self::assertSame([30, 'warning', 9], [$warn['days'], $warn['status'], $warn['lager_name']]);

			$ok = udlobsrapport_prepare_row(self::row(['due_date' => '2027-01-06', 'lager' => 2]), $lagernavn, 30, $ts);
			self::assertSame([31, 'ok', 'Kølelager'], [$ok['days'], $ok['status'], $ok['lager_name']]);

			$none = udlobsrapport_prepare_row(self::row(['due_date' => null]), $lagernavn, 30, $ts);
			self::assertSame([null, 'none', ''], [$none['days'], $none['status'], $none['bg']]);
		} finally {
			date_default_timezone_set($prevTz);
		}
	}

	public function testPrepareRowDelegatesToLiveFefoHelpersWhenNowIsNull(): void
	{
		$past = udlobsrapport_prepare_row(self::row(['due_date' => '2000-01-01']), [1 => 'Hovedlager'], 30);
		self::assertSame('expired', $past['status']);
		self::assertLessThan(0, $past['days']);

		$future = udlobsrapport_prepare_row(self::row(['due_date' => '2099-12-31']), [1 => 'Hovedlager'], 30);
		self::assertSame('ok', $future['status']);
		self::assertGreaterThan(0, $future['days']);
	}
}
