<?php
// tests/characterization/debitor/InvoiceListPaymentTermsFilterTest.test.php
//
// SST-1189: Debitor > Ordrer, tab Faktura. Filtering the column Betalingsbet. (a dropdown) stopped the list with
// «column reference "betalingsbet" is ambiguous»: the grid puts exact matches first with
// CASE WHEN LOWER(<field>) ..., and the column had no table in front, while the list reads ordrer o LEFT JOIN adresser a
// and both tables have betalingsbet. The list then said no orders matched, and the saved filter failed again on every
// visit until it was cleared.
//
// Pins: with the filter on Netto the invoice list shows the customer's Netto invoice and not the one with Kontant,
// without a database error, and sorting by the column header still works. The page runs in a child process
// (support/run_debitor_list_page.php) against the class's own tenant and skips cleanly when the database stack is not
// reachable.
//
// History:
// 20261218 CL/MMR SST-1189 Created.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class InvoiceListPaymentTermsFilterTest extends CharacterizationTestCase
{
	/** The grid's id for the invoice tab in debitor/ordreliste.php. */
	private const GRID = 'ordrelst_faktura';

	/** @var array{id:int, kontonr:string} */
	private array $debtor = ['id' => 0, 'kontonr' => ''];
	/** @var array<string, int> invoice id by payment terms */
	private array $invoices = array();

	protected function setUp(): void
	{
		$this->debtor = self::$fx->debtor(array('betalingsbet' => 'Netto'));
		$item = self::$fx->item();
		foreach (array('Netto', 'Kontant') as $terms) {
			$order = self::$fx->order($this->debtor, array(array('item' => $item, 'antal' => 1, 'pris' => 100)), array('status' => 3));
			self::rows(
				"UPDATE ordrer SET betalingsbet = $1, fakturanr = $2, fakturadate = CURRENT_DATE WHERE id = $3",
				array($terms, (string)(880000 + $order['ordrenr']), $order['id'])
			);
			$this->invoices[$terms] = $order['id'];
		}
	}

	protected function tearDown(): void
	{
		foreach ($this->invoices as $id) {
			self::rows('DELETE FROM ordrelinjer WHERE ordre_id = $1', array($id));
			self::rows('DELETE FROM ordrer WHERE id = $1', array($id));
		}
		self::rows('DELETE FROM adresser WHERE id = $1', array($this->debtor['id']));
		self::rows("DELETE FROM datatables WHERE tabel_id = $1", array(self::GRID));
	}

	/** @return array{html: string, all: string} */
	private function openInvoiceList(array $extra): array
	{
		$query = 'valg=faktura&' . http_build_query($extra);
		$res = self::runChild('run_debitor_list_page.php', array(CharacterizationEnv::sessionId(), 'debitor/ordreliste.php', $query));
		$all = $res['stdout'] . "\n" . $res['stderr'];
		$this->assertDoesNotMatchRegularExpression('/is ambiguous|db_select failed|Query failed|syntax error/', $all, 'no database error');
		$this->assertStringContainsString('id="datatable-' . self::GRID . '"', $res['stdout'], 'the invoice grid is drawn');
		return array('html' => $res['stdout'], 'all' => $all);
	}

	/**
	 * The column Betalingsbet. is not in the default layout; the user adds it (as the user in the error mails had). The
	 * first visit stores the default layout, and the column is added to it the way a saved layout lists it.
	 */
	private function showPaymentTermsColumn(): void
	{
		$this->openInvoiceList(array());
		foreach (self::rows("SELECT id, column_setup FROM datatables WHERE tabel_id = $1", array(self::GRID)) as $row) {
			$setup = json_decode((string)$row['column_setup'], true);
			$this->assertIsArray($setup, 'the first visit stored the layout');
			$setup[] = array('field' => 'betalingsbet', 'visible' => true, 'width' => '1', 'align' => 'left');
			self::rows("UPDATE datatables SET column_setup = $1 WHERE id = $2", array(json_encode($setup), $row['id']));
		}
	}

	/** Whether the grid lists the order: its rows link to the order by id. */
	private static function lists(string $html, int $orderId): bool
	{
		return preg_match('/ordre\.php\?[^"\']*\bid=' . $orderId . '\b/', $html) === 1;
	}

	public function testFilteringOnPaymentTermsShowsTheMatchingInvoices(): void
	{
		$this->showPaymentTermsColumn();
		$page = $this->openInvoiceList(array('search' => array(self::GRID => array(
			'kontonr' => $this->debtor['kontonr'],
			'betalingsbet' => 'Netto',
		))));

		$this->assertTrue(self::lists($page['html'], $this->invoices['Netto']), 'the Netto invoice is listed');
		$this->assertFalse(self::lists($page['html'], $this->invoices['Kontant']), 'the Kontant invoice is not');
	}

	public function testSortingByThePaymentTermsColumnStillWorks(): void
	{
		$this->showPaymentTermsColumn();
		$page = $this->openInvoiceList(array(
			'search' => array(self::GRID => array('kontonr' => $this->debtor['kontonr'])),
			'sort' => array(self::GRID => 'betalingsbet desc'),
		));

		$this->assertTrue(self::lists($page['html'], $this->invoices['Netto']));
		$this->assertTrue(self::lists($page['html'], $this->invoices['Kontant']));
		$this->assertLessThan(
			strpos($page['html'], 'id=' . $this->invoices['Kontant']),
			strpos($page['html'], 'id=' . $this->invoices['Netto']),
			'Netto sorts before Kontant when descending'
		);
	}
}
