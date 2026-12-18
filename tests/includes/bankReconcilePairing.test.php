<?php
// 20261218 CL/SZ Created (SST-880): Afstem bank shows each bank row next to the ledger row with the same date and amount, whatever order the ledger rows were booked in.
//                The ledger rows that match nothing are still shown, and the page writes nothing.
//                On a LATIN9 tenant, æøå in either text column still shows (htmlspecialchars() needs the tenant's charset).
// 20261218 CL/SZ CodeRabbit: the running balance adds the booked amounts at 3 decimals, and a date the bank file has twice, apart, keeps its partner.

declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class bankReconcilePairing extends TestCase
{
	private string $directory = '';

	protected function setUp(): void
	{
		function usdecimal($value) { return (float)str_replace(',', '.', str_replace('.', '', (string)$value)); }
		function if_isset($array, $default = null, $key = null) { return $array[$key] ?? $default; }
		function dkdecimal($value) { return number_format((float)$value, 2, ',', '.'); }
		function afrund($value, $precision) { return round((float)$value, $precision); }
		function db_select($query, $source)
		{
			if (strpos($query, "art = 'RA'") !== false) {
				$rows = [['box1' => 1, 'box2' => 2026, 'box3' => 12, 'box4' => 2026, 'kodenr' => 1]];
			} elseif (strpos($query, 'select * FROM transaktioner') !== false) {
				$rows = $GLOBALS['ledger'];
			} elseif (strpos($query, 'SELECT primo') !== false) {
				$rows = [['primo' => $GLOBALS['primo']]];
			} else {
				$rows = [];
			}
			return (object)['rows' => $rows];
		}
		function db_fetch_array($result) { return array_shift($result->rows); }
		function db_modify($query, $source) { $GLOBALS['writes'][] = $query; }

		require_once __DIR__ . '/../../includes/stdFunc/bankImportEncoding.php';
		$finans = realpath(__DIR__ . '/../../finans');
		// The page runs its login controller on include, so load only its functions (our own source, as tests/test_bank_reconcile.php does).
		$source = file_get_contents($finans . '/bankReconcile.php');
		$functions = substr($source, strpos($source, 'function reconcile('));
		$functions = substr($functions, 0, strrpos($functions, '?>'));
		eval(str_replace('__DIR__', var_export($finans, true), $functions));

		$GLOBALS['db'] = 'bank_pairing_' . bin2hex(random_bytes(5));
		$GLOBALS['charset'] = 'UTF-8';
		$GLOBALS['bgcolor'] = 'white';
		$GLOBALS['bgcolor5'] = 'grey';
		$GLOBALS['writes'] = [];
		$this->directory = $finans . '/../temp/' . $GLOBALS['db'];
		mkdir($this->directory, 0700, true);
	}

	protected function tearDown(): void
	{
		foreach (glob($this->directory . '/*') ?: [] as $file) unlink($file);
		if (is_dir($this->directory)) rmdir($this->directory);
	}

	/** @return array<int, string> Text of each table row that has a bank date. */
	private function reconcileRows(array $bankLines): array
	{
		file_put_contents($this->directory . '/bank.csv', implode("\r\n", $bankLines) . "\r\n");
		$_GET = [];
		ob_start();
		reconcile('bank.csv', ';', ['dato', 'beskrivelse', 'belob', 'saldo'], 3, '5820', false);
		$html = ob_get_clean();
		$rows = [];
		foreach (array_slice(explode('<tr', $html), 1) as $row) {
			$rows[] = $row;
		}
		return $rows;
	}

	/** Two postings of 1,005 add up to 2,01 in Saldi's balance, as booked, not to 2,02 from amounts rounded to øre first. */
	public function testTheBalanceAddsTheBookedAmounts(): void
	{
		$GLOBALS['primo'] = 0;
		$GLOBALS['ledger'] = [
			$this->ledgerRow(1, 1, '2026-09-23', 'Half A', 1.005),
			$this->ledgerRow(2, 2, '2026-09-23', 'Half B', 1.005),
		];
		$rows = $this->reconcileRows([
			'23-09-2026;Half A;1,01;1,01',
			'23-09-2026;Half B;1,01;2,01',
		]);
		$last = current(array_filter($rows, fn ($row) => strpos($row, '>Half B<') !== false));
		$this->assertSame(2, substr_count($last, '>Half B<'), 'Half B is paired');
		$this->assertStringContainsString("<td align = 'right' style='color:black'>2,01</td>", $last, "Saldi's balance is the booked sum");
		$this->assertStringNotContainsString('(', $last, 'no balance difference against the bank 2,01');
	}

	/** A date the bank file has twice, apart (23, 24, 23), keeps its ledger rows until its last bank row. */
	public function testADateTheBankFileHasTwiceKeepsItsPartner(): void
	{
		$GLOBALS['primo'] = 0;
		$GLOBALS['ledger'] = [
			$this->ledgerRow(1, 1, '2026-09-23', 'Ten', 10),
			$this->ledgerRow(2, 2, '2026-09-23', 'Thirty', 30),
			$this->ledgerRow(3, 1, '2026-09-24', 'Twenty', 20),
		];
		$rows = $this->reconcileRows([
			'23-09-2026;Ten;10,00;10,00',
			'24-09-2026;Twenty;20,00;30,00',
			'23-09-2026;Thirty;30,00;60,00',
		]);
		$thirty = array_values(array_filter($rows, fn ($row) => strpos($row, '>Thirty<') !== false));
		$this->assertCount(1, $thirty, 'Thirty is one row, bank and ledger side by side');
		$this->assertSame(2, substr_count($thirty[0], '>Thirty<'));
		$this->assertStringNotContainsString('color:red', $thirty[0]);
	}

	private function ledgerRow(int $id, int $pos, string $date, string $text, float $amount): array
	{
		return ['id' => $id, 'pos' => $pos, 'transdate' => $date, 'beskrivelse' => $text,
			'debet' => max($amount, 0), 'kredit' => max(-$amount, 0)];
	}

	/** The ledger lists the day's rows in the reverse order of the bank file (SST-880 screenshot, 2026-09-23). */
	public function testEachBankRowSitsNextToItsMatchingLedgerRow(): void
	{
		$GLOBALS['primo'] = 862374.72;
		$GLOBALS['ledger'] = [
			$this->ledgerRow(14, 1, '2026-09-23', 'Nordea pay', -151.92),
			$this->ledgerRow(13, 2, '2026-09-23', 'Gebyr udland', -60),
			$this->ledgerRow(12, 3, '2026-09-23', 'F1289048', 1935),
			$this->ledgerRow(11, 4, '2026-09-23', 'BusinessWith', -7500),
		];
		$rows = $this->reconcileRows([
			'23-09-2026;BusinessWith;-7500,00;854874,72',
			'23-09-2026;F1289048;1935,00;856809,72',
			'23-09-2026;Gebyr udland;-60,00;856749,72',
			'23-09-2026;Nordea pay;-151,92;856597,80',
		]);
		$dataRows = array_values(array_filter($rows, fn ($row) => strpos($row, '2026-09-23') !== false));
		$this->assertCount(4, $dataRows);
		foreach (['BusinessWith' => '-7.500,00', 'F1289048' => '1.935,00', 'Gebyr udland' => '-60,00', 'Nordea pay' => '-151,92'] as $text => $amount) {
			$row = current(array_filter($dataRows, fn ($row) => strpos($row, $text) !== false));
			$this->assertSame(2, substr_count($row, ">$text<"), "$text is not next to its ledger row");
			$this->assertSame(2, substr_count($row, ">$amount<"), "$text amount is not next to its ledger amount");
			$this->assertStringNotContainsString('color:red', $row, "$text is shown as unmatched");
		}
		$this->assertSame([], $GLOBALS['writes'], 'Afstem bank writes nothing to the books');
	}

	/** A ledger row that matches no bank row is still shown, on its date, and keeps the running balance right. */
	public function testUnmatchedLedgerRowsAreStillShown(): void
	{
		$GLOBALS['primo'] = 1000;
		$GLOBALS['ledger'] = [
			$this->ledgerRow(3, 1, '2026-09-23', 'Extra ledger row', 10),
			$this->ledgerRow(2, 2, '2026-09-23', 'Second', -20),
			$this->ledgerRow(1, 3, '2026-09-23', 'First', 50),
			$this->ledgerRow(4, 1, '2026-09-24', 'Only in ledger', 5),
			$this->ledgerRow(5, 1, '2026-09-25', 'Next day', 7),
		];
		$rows = $this->reconcileRows([
			'23-09-2026;First;50,00;1050,00',
			'23-09-2026;Second;-20,00;1030,00',
			'25-09-2026;Next day;7,00;1037,00',
		]);
		$html = implode('', $rows);
		$this->assertLessThan(strpos($html, '>Only in ledger<'), strpos($html, '>Extra ledger row<'));
		$this->assertLessThan(strpos($html, '>Next day<'), strpos($html, '>Only in ledger<'));
		$extra = current(array_filter($rows, fn ($row) => strpos($row, '>Extra ledger row<') !== false));
		$this->assertStringContainsString('color:red', $extra);
		$this->assertStringContainsString('>1.040,00<', $extra);
		$nextDay = current(array_filter($rows, fn ($row) => strpos($row, '>Next day<') !== false));
		$this->assertSame(2, substr_count($nextDay, '>Next day<'));
		$this->assertStringContainsString('>1.052,00<', $nextDay);
	}

	/** A LATIN9 tenant gets its texts as ISO-8859-1 bytes; without the charset htmlspecialchars() returns an empty string. */
	public function testLatin9TextsKeepTheirLetters(): void
	{
		$GLOBALS['charset'] = 'ISO-8859-1';
		$GLOBALS['primo'] = 0;
		$GLOBALS['ledger'] = [$this->ledgerRow(1, 1, '2026-09-23', "Gebyr \xe6\xf8\xe5", -60)];
		$rows = $this->reconcileRows(["23-09-2026;K\xf8b \xe6\xf8\xe5;-60,00;-60,00"]);
		$row = current(array_filter($rows, fn ($row) => strpos($row, '2026-09-23') !== false));
		$this->assertStringContainsString(">Gebyr \xe6\xf8\xe5<", $row, 'Ledger text is empty');
		$this->assertStringContainsString(">K\xf8b \xe6\xf8\xe5<", $row, 'Bank text is empty');
	}

	/** Two rows with the same amount on one date each get their own partner. */
	public function testEqualAmountsAreEachPairedOnce(): void
	{
		$GLOBALS['primo'] = 0;
		$GLOBALS['ledger'] = [
			$this->ledgerRow(2, 1, '2026-09-29', 'Pay B', -100),
			$this->ledgerRow(1, 2, '2026-09-29', 'Pay A', -100),
		];
		$rows = $this->reconcileRows([
			'29-09-2026;Pay A;-100,00;-100,00',
			'29-09-2026;Pay B;-100,00;-200,00',
		]);
		$dataRows = array_values(array_filter($rows, fn ($row) => strpos($row, '2026-09-29') !== false));
		$this->assertCount(2, $dataRows, 'Both ledger rows are used, neither is left over');
		foreach ($dataRows as $row) {
			$this->assertSame(2, substr_count($row, '2026-09-29'), 'The bank row has a ledger partner');
			$this->assertStringNotContainsString('color:red', $row);
		}
	}
}
