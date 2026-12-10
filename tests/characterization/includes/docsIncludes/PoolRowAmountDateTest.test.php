<?php
// tests/characterization/includes/docsIncludes/PoolRowAmountDateTest.test.php
//
// poolRowAmountDate() in includes/docsIncludes/poolAmountNormalizer.php: the amount, norm_amount and file_date every
// pool_files writer stores. Bilagsmatch (fetchbilagsmatch.php) scores on norm_amount and on a file_date starting with
// yyyy-mm-dd, so a writer that stored the amount text alone (docPool.php's row save without a rename) left the document
// unmatchable by amount.
//
// History:
// 20261130 CL/LH Created.

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 4) . '/includes/docsIncludes/poolAmountNormalizer.php';

final class PoolRowAmountDateTest extends TestCase
{
	public function testDanishAmountGetsItsNumber(): void
	{
		$values = poolRowAmountDate(' 1.250,00 ', '2026-11-20');
		$this->assertSame('1.250,00', $values['amount']);
		$this->assertSame('1250.000', $values['norm_amount_sql']);
		$this->assertSame('2026-11-20', $values['file_date']);
	}

	public function testNoAmountIsNull(): void
	{
		$this->assertSame('NULL', poolRowAmountDate('', '')['norm_amount_sql']);
		$this->assertSame('NULL', poolRowAmountDate(null, null)['norm_amount_sql']);
	}

	public function testCreditNoteIsNegative(): void
	{
		$this->assertSame('-99.500', poolRowAmountDate('(99,50)', '')['norm_amount_sql']);
	}

	public function testDayFirstDateIsNormalised(): void
	{
		$this->assertSame('2026-11-12', poolRowAmountDate('', '12-11-2026')['file_date']);
		$this->assertSame('2026-11-12', poolRowAmountDate('', '12.11.2026')['file_date']);
	}

	public function testDateThatIsNotARealDateIsNotStored(): void
	{
		// fetchbilagsmatch.php casts a yyyy-mm-dd value to a date: 2026-02-31 would fail the whole match query
		$this->assertSame('', poolRowAmountDate('', '2026-02-31')['file_date']);
		$this->assertSame('', poolRowAmountDate('', 'ukendt')['file_date']);
		$time = mktime(8, 30, 0, 1, 5, 2026);
		$this->assertSame(date('Y-m-d H:i:s', $time), poolRowAmountDate('', '31-02-2026', $time)['file_date']);
	}

	public function testEmptyDateFallsBackToTheFileTime(): void
	{
		$time = mktime(8, 30, 0, 1, 5, 2026);
		$this->assertSame(date('Y-m-d H:i:s', $time), poolRowAmountDate('', '', $time)['file_date']);
		$this->assertSame('', poolRowAmountDate('', '')['file_date']);
	}

	public function testTheLargestAmountTheColumnHoldsIsWrittenExactly(): void
	{
		// NUMERIC(15,3): 999999999999.999 fits; PHP's own float text would have been 1000000000000 and failed the statement
		$this->assertSame('999999999999.999', poolRowAmountDate('999.999.999.999,999', '')['norm_amount_sql']);
	}

	public function testAnAmountTooLargeForTheColumnIsNotWritten(): void
	{
		$this->assertSame('NULL', poolRowAmountDate('1.000.000.000.000,00', '')['norm_amount_sql']);
		$this->assertNull(poolNormAmountSql(1e15));
	}

	public function testADateWithTextAfterItIsNotADate(): void
	{
		// fetchbilagsmatch.php casts what starts with yyyy-mm-dd to a date: the whole value must be one
		$this->assertSame('', poolRowAmountDate('', '2026-11-30-invalid')['file_date']);
		$this->assertSame('2026-11-30', poolRowAmountDate('', '2026-11-30 08:15:00')['file_date']);
	}

	public function testAnImpossibleDayWithATimeIsNotRolledOver(): void
	{
		// The normaliser would make 2026-03-03 of it
		$this->assertSame('', poolRowAmountDate('', '2026-02-31 08:00:00')['file_date']);
		$time = mktime(8, 30, 0, 1, 5, 2026);
		$this->assertSame(date('Y-m-d H:i:s', $time), poolRowAmountDate('', '2026-02-31 08:00:00', $time)['file_date']);
	}

	public function testAnImpossibleTimeIsNotKept(): void
	{
		$this->assertSame('', poolRowAmountDate('', '2026-11-30 99:99:99')['file_date']);
		$this->assertSame('', poolRowAmountDate('', '30-11-2026 24:00')['file_date']);
		$this->assertSame('2026-11-30', poolRowAmountDate('', '30-11-2026 23:59:59')['file_date']);
	}

	/**
	 * Every shape the allow-list accepts, written for one date. poolParseDate() must give that date back for each.
	 *
	 * @return array<string,string> shape name => the date written in it
	 */
	private static function shapes(DateTimeImmutable $date): array
	{
		$months = ['', 'januar', 'februar', 'marts', 'april', 'maj', 'juni', 'juli', 'august', 'september', 'oktober', 'november', 'december'];
		$short = ['', 'jan', 'feb', 'mar', 'apr', 'maj', 'jun', 'jul', 'aug', 'sep', 'okt', 'nov', 'dec'];
		$english = ['', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
		$m = (int)$date->format('n');
		return [
			'yyyy-mm-dd' => $date->format('Y-m-d'),
			'yyyy.mm.dd' => $date->format('Y.m.d'),
			'yyyy/m/d' => $date->format('Y/n/j'),
			'dd-mm-yyyy' => $date->format('d-m-Y'),
			'd.m.yyyy' => $date->format('j.n.Y'),
			'dd/mm/yyyy' => $date->format('d/m/Y'),
			'dd mm yyyy' => $date->format('d m Y'),
			'dd-mm-yy' => $date->format('d-m-y'),
			'dd mm yy' => $date->format('d m y'),
			'd. month yyyy' => $date->format('j') . '. ' . $months[$m] . ' ' . $date->format('Y'),
			'd.month.yyyy' => $date->format('j') . '.' . $months[$m] . '.' . $date->format('Y'),
			'dd-mon-yy' => $date->format('d') . '-' . $short[$m] . '-' . $date->format('y'),
			'Month d, yyyy' => $english[$m] . ' ' . $date->format('j') . ', ' . $date->format('Y'),
			'with a time' => $date->format('Y-m-d') . ' 08:15',
			'with seconds after spaces' => $date->format('d-m-Y') . '   23:59:59',
			'with a T' => $date->format('Y-m-d') . 'T00:00:00',
		];
	}

	public function testEveryAcceptedShapeGivesBackItsDateForEveryDayOfTwoYears(): void
	{
		foreach (['2024-01-01', '2026-01-01'] as $start) {
			$date = new DateTimeImmutable($start);
			for ($i = 0; $i < 366 && $date->format('Y') === substr($start, 0, 4); $i++, $date = $date->modify('+1 day')) {
				foreach (self::shapes($date) as $shape => $text) {
					$expected = $date->format('Y-m-d');
					$this->assertSame($expected, poolParseDate($text), "$shape: $text");
					// The value stored is the value the check accepted: the two can never disagree
					$this->assertSame($expected, poolRowAmountDate('', $text, 0)['file_date'], "stored, $shape: $text");
				}
			}
		}
	}

	public function testAnImpossibleDateIsNoDateInAnyShape(): void
	{
		foreach (['2026-02-29', '2026-02-31', '2026-04-31', '2026-13-01'] as $impossible) {
			[$y, $m, $d] = array_map('intval', explode('-', $impossible));
			foreach ([sprintf('%04d-%02d-%02d', $y, $m, $d), sprintf('%02d-%02d-%04d', $d, $m, $y), sprintf('%02d.%02d.%02d', $d, $m, $y % 100), sprintf('%02d %02d %04d 08:00', $d, $m, $y)] as $text) {
				$this->assertNull(poolParseDate($text), $text);
			}
		}
	}

	public function testATimeOutOfRangeMakesItNoDate(): void
	{
		foreach (['2026-11-30 24:00', '2026-11-30 23:60', '2026-11-30 23:59:60', '30-11-2026 99:99:99'] as $text) {
			$this->assertNull(poolParseDate($text), $text);
		}
	}

	public function testTheCasesCodexFound(): void
	{
		// Two spaces before the time
		$this->assertNull(poolParseDate('2026-02-31  08:00:00'));
		$this->assertNull(poolParseDate('2026-11-30  24:00:00'));
		// A two-digit year is read day first, as usdate() does, in the check and the stored value alike
		$this->assertSame('2029-02-26', poolParseDate('26-02-29 08:00:00'));
		$this->assertSame('2029-02-26', poolRowAmountDate('', '26-02-29 08:00:00')['file_date']);
		// #1196: "21 11 26" is 21 November 2026
		$this->assertSame('2026-11-21', poolParseDate('21 11 26'));
	}

	public function testOtherShapesAreNoDate(): void
	{
		foreach (['ukendt', '2026-11-30-invalid', '30/11', 'next monday', '2026-11-30 08', '1/2/3/4', '20261130'] as $text) {
			$this->assertNull(poolParseDate($text), $text);
		}
	}
}
