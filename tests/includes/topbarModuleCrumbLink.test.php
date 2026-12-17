<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * SST-1152: in the topbar breadcrumb the module level «Debitor» was plain text, so it could not be clicked. It links to
 * Debitor > Konti (debitor/debitor.php) on every debitor page but Konti itself, also on Debitorkort where «Konti» is
 * already a link. The came-from chip must not change: the Debitor link is not counted as a parent, so CRM opened from a
 * customer card still offers «‹ Debitorkort» (the card's parent is Konti, the same page as the Debitor link).
 * The real pageChrome.php, pageRoutes.php and navStack.php run; findtekst() is a double that returns the default text,
 * which is why every test runs in its own process.
 *
 * History:
 * 20261217 CL/MMR Created (SST-1152).
 */
#[RunTestsInSeparateProcesses]
final class topbarModuleCrumbLink extends TestCase
{
	private string $navFile = '';

	protected function setUp(): void
	{
		if (!function_exists('findtekst')) {
			/** Double for includes/stdFunc/findTxt.php: the text after '|' (no database). */
			function findtekst($textId, $languageID)
			{
				$parts = explode('|', (string) $textId, 2);
				return isset($parts[1]) ? $parts[1] : (string) $textId;
			}
		}
		require_once dirname(__DIR__, 2) . '/includes/stdFunc/navStack.php';
		require_once dirname(__DIR__, 2) . '/includes/stdFunc/pageChrome.php';
		session_id('sst1152t' . bin2hex(random_bytes(6)));
		session_start();
		$_SESSION = array();
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$this->navFile = _nav_file();
		if (!is_dir(dirname($this->navFile))) {
			mkdir(dirname($this->navFile), 0777, true);
		}
	}

	protected function tearDown(): void
	{
		if ($this->navFile !== '' && is_file($this->navFile)) {
			unlink($this->navFile);
		}
		session_destroy();
	}

	/**
	 * Run page_auto_breadcrumb() as if $page was requested with $query, and return the message sent to the shell.
	 *
	 * @return array{type: string, items: list<array<string, mixed>>, back?: array{label: string, href: string}}
	 */
	private function crumbFor(string $page, string $query = ''): array
	{
		$_GET = array();
		parse_str($query, $_GET);
		$_SERVER['SCRIPT_FILENAME'] = dirname(__DIR__, 2) . '/' . $page;
		$_SERVER['REQUEST_URI'] = '/saldi/' . $page . ($query !== '' ? '?' . $query : '');
		$html = page_auto_breadcrumb('', 1, 'UTF-8');
		$this->assertSame(1, preg_match('/window\.saldiPageChrome = (.*?);<\/script>/', $html, $m), $html);
		return json_decode($m[1], true);
	}

	/** @return array<string, array{string, string, list<array<string, string>>}> page, query, expected levels */
	public static function pages(): array
	{
		return array(
			'CRM: Debitor links to Konti' => array('debitor/crm.php', 'tab=cust&drawer=7',
				array(array('label' => 'Debitor', 'href' => '/debitor/debitor.php'), array('label' => 'CRM'))),
			'Debitorkort: Debitor links too, above Konti' => array('debitor/debitorkort.php', 'id=7',
				array(array('label' => 'Debitor', 'href' => '/debitor/debitor.php'), array('label' => 'Konti', 'href' => '/debitor/debitor.php'),
					array('label' => 'Debitorkort'))),
			'Ordreliste: Debitor links to Konti' => array('debitor/ordreliste.php', '',
				array(array('label' => 'Debitor', 'href' => '/debitor/debitor.php'), array('label' => 'Ordre'))),
			'Konti itself: Debitor is not a link to the same page' => array('debitor/debitor.php', '',
				array(array('label' => 'Debitor'), array('label' => 'Konti'))),
			'Konti with a filter in the address: still the same page' => array('debitor/debitor.php', 'sort=firmanavn',
				array(array('label' => 'Debitor'), array('label' => 'Konti'))),
			'Kassesystem is unchanged: no link above its own landing page' => array('debitor/cashCountHistory.php', '',
				array(array('label' => 'Kassesystem'), array('label' => 'Kassesystem', 'href' => '/debitor/pos_ordre.php'),
					array('label' => 'Tidligere kasseoptællinger'))),
			'Finans is unchanged: no landing page' => array('finans/kladdeliste.php', '',
				array(array('label' => 'Finans'), array('label' => 'Kladdeliste'))),
		);
	}

	/** @param list<array<string, string>> $expected */
	#[DataProvider('pages')]
	public function testTheModuleLevelLinksWhereItShould(string $page, string $query, array $expected): void
	{
		$msg = $this->crumbFor($page, $query);
		$this->assertSame($expected, $msg['items'], 'the levels the topbar shows, with no internal keys');
	}

	public function testCrmFromACustomerCardStillOffersTheCard(): void
	{
		// The user opened the customer card (remembered with Konti as its parent) and then CRM.
		_nav_write(array('/saldi/debitor/debitor.php', '/saldi/debitor/debitorkort.php?id=7'));
		$this->crumbFor('debitor/debitor.php');
		$this->crumbFor('debitor/debitorkort.php', 'id=7');
		$this->assertSame('debitor/debitor.php', $_SESSION['page_chrome']['debitor/debitorkort.php']['parent']);
		_nav_write(array('/saldi/debitor/debitor.php', '/saldi/debitor/debitorkort.php?id=7', '/saldi/debitor/crm.php?tab=cust&drawer=7'));

		$msg = $this->crumbFor('debitor/crm.php', 'tab=cust&drawer=7');

		$this->assertSame(array('label' => 'Debitorkort', 'href' => '/debitor/debitorkort.php?id=7'), $msg['back'] ?? null,
			'the came-from chip leads back to the same card; the Debitor link does not make the card a sibling of CRM');
		$this->assertSame('', $_SESSION['page_chrome']['debitor/crm.php']['parent'], 'CRM is remembered without a parent, as before');
	}

	public function testTheCardFromCrmStillOffersCrm(): void
	{
		_nav_write(array('/saldi/debitor/crm.php?tab=cust'));
		$this->crumbFor('debitor/crm.php', 'tab=cust');
		_nav_write(array('/saldi/debitor/crm.php?tab=cust', '/saldi/debitor/debitorkort.php?id=7'));

		$msg = $this->crumbFor('debitor/debitorkort.php', 'id=7');

		$this->assertSame(array('label' => 'CRM', 'href' => '/debitor/crm.php?tab=cust'), $msg['back'] ?? null);
	}
}
