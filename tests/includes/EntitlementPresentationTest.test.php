<?php
// 20261211 CDX/ASR Verify simpler menus in observation, legacy visibility, paid add-ons and independent role permissions.

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class EntitlementPresentationTest extends TestCase
{
	private string $log;
	private string $previousLog;

	protected function setUp(): void
	{
		require_once __DIR__ . '/../../includes/entitlements.php';
		require_once __DIR__ . '/support/entitlementPresentation.php';
		require_once __DIR__ . '/../../systemdata/settingsRegistry.php';
		$this->previousLog = ini_get('error_log');
		$this->log = tempnam(sys_get_temp_dir(), 'saldi-ent-view-');
		ini_set('error_log', $this->log);
		$GLOBALS['db_id'] = $GLOBALS['ent_runtime_id'] = 17;
		$GLOBALS['db'] = 'test_tenant';
		$GLOBALS['sqdb'] = 'test_master';
		$GLOBALS['db_encode'] = 'UTF-8';
		$GLOBALS['ent_logged'] = $GLOBALS['ent_view_denied'] = $GLOBALS['ent_runtime_state'] = array();
		$GLOBALS['_license_cache_loaded'] = true;
		$GLOBALS['_license_cache'] = array(17 => array('booking' => true, 'lager' => true));
	}

	protected function tearDown(): void
	{
		ini_set('error_log', $this->previousLog);
		unlink($this->log);
	}

	/** @return void Install a resolved plan without mocking package decisions. */
	private function account(string $plan, string $mode = 'observe', array $addons = array()): void
	{
		$rows = array_map(static fn($key) => array('addon_key' => $key, 'quantity' => 1, 'source' => 'manual'), $addons);
		$GLOBALS['ent_runtime_state'] = ent_resolve_policy(array('plan_key' => $plan, 'enforcement' => $mode), ent_view_catalog(), $rows, array());
	}

	public function testObservationSimplifiesMenusWithoutLoggingRenderingOrChangingRequestChecks(): void
	{
		$this->account('finans');
		foreach (array('finans.budget', 'lager.varer', 'booking', 'pos.kasse') as $feature) self::assertFalse(ent_visible($feature));
		self::assertFalse(ent_menu_visible('lager.varemodtagelse', '/lager/modtageliste.php'));
		foreach (ent_policy()['protected'] as $feature) self::assertTrue(ent_visible($feature));
		self::assertSame('', file_get_contents($this->log), 'Rendering is not an attempted paid operation.');
		self::assertTrue(ent_check('finans.budget'));
		self::assertStringContainsString('entitlement.would_deny', file_get_contents($this->log));
	}

	public function testUnassignedAndExistingAssignedLedgersKeepTheirMenus(): void
	{
		foreach (array(null, 'finans') as $plan) {
			if ($plan !== null) $this->account($plan, 'legacy');
			foreach (array('finans.budget', 'lager.varer', 'booking', 'pos.kasse') as $feature) self::assertTrue(ent_visible($feature));
			self::assertTrue(ent_settings_visible('organisation.projects'));
			self::assertTrue(ent_settings_item_visible('integrations.connections', 'webshop'));
		}
		self::assertSame('', file_get_contents($this->log));
	}

	public function testProfessionalInventoryAndBusinessFeaturesStayDistinct(): void
	{
		$this->account('professionel');
		self::assertTrue(ent_settings_visible('purchase.orders'));
		self::assertTrue(ent_menu_visible('lager.varer', '/lager/varer.php'));
		self::assertFalse(ent_settings_visible('organisation.projects'));
		self::assertFalse(ent_settings_visible('items.warehouses'));
		self::assertFalse(ent_menu_visible('lager.varemodtagelse', '/lager/modtageliste.php'));
		$this->account('business');
		self::assertTrue(ent_settings_visible('organisation.projects'));
		self::assertTrue(ent_settings_visible('items.warehouses'));
		self::assertTrue(ent_menu_visible('lager.varemodtagelse', '/lager/modtageliste.php'));
	}

	public function testAddonsAffectVisibilityAsSoonAsTheyAreIncluded(): void
	{
		foreach (array('professionel', 'business', 'erp') as $plan) {
			$this->account($plan);
			self::assertFalse(ent_settings_visible('pos.tills'));
			self::assertFalse(ent_settings_item_visible('integrations.connections', 'webshop'));
			$this->account($plan, 'observe', array('pos_location', 'webshop_simple'));
			self::assertTrue(ent_settings_visible('pos.tills'));
			self::assertTrue(ent_settings_item_visible('integrations.connections', 'webshop'));
		}
		$this->account('finans', 'observe', array('pos_location', 'webshop_simple'));
		self::assertFalse(ent_settings_visible('pos.tills'));
		self::assertFalse(ent_settings_item_visible('integrations.connections', 'webshop'));
	}

	public function testSharedIntegrationPageKeepsCoreConnections(): void
	{
		$this->account('finans');
		self::assertTrue(ent_settings_visible('integrations.connections'));
		foreach (array('rest_api', 'bank', 'quickpay') as $item) self::assertTrue(ent_settings_item_visible('integrations.connections', $item));
		foreach (array('webshop', 'easyubl', 'app', 'mobilepay', 'flatpay', 'vibrant') as $item) {
			self::assertFalse(ent_settings_visible('', '/systemdata/settingsSection.php?s=integrations.connections&item=' . $item));
		}
	}

	/** @return array<string> Page ids in the actual settings hub, including pages sharing one row. */
	private function hubPages(): array
	{
		$pages = array();
		foreach (settings_hub_model(1, false)['groups'] as $group) {
			foreach ($group['subs'] as $sub) {
				self::assertSame('', $sub['locked'], 'Excluded modules must disappear rather than showing upgrade cards.');
				foreach ($sub['rows'] as $row) {
					foreach ($row['pages'] as $page) $pages[] = $page['id'];
				}
			}
		}
		return $pages;
	}

	public function testActualSettingsHubKeepsCoreAndHidesUnneededSections(): void
	{
		$this->account('finans');
		$pages = $this->hubPages();
		foreach (array('finance.vat', 'company.fiscal_years', 'brugere', 'roller', 'import_export.data', 'integrations.connections') as $page) self::assertContains($page, $pages);
		foreach (array('items.item_groups', 'items.warehouses', 'organisation.projects', 'organisation.departments', 'sales.reminders', 'pos.tills', 'rental_settings') as $page) self::assertNotContains($page, $pages);
		self::assertSame('', file_get_contents($this->log));
		$this->account('finans', 'legacy');
		$pages = $this->hubPages();
		foreach (array('items.item_groups', 'items.warehouses', 'organisation.projects', 'pos.tills', 'rental_settings') as $page) self::assertContains($page, $pages);
	}

	public function testEntitledSettingsStillRequireTheUsersPermission(): void
	{
		$this->account('business');
		self::assertContains('organisation.projects', $this->hubPages());
		$page = settings_hub_page_def('organisation.projects');
		$GLOBALS['ent_view_denied'][] = $page['permission'];
		self::assertNotContains('organisation.projects', $this->hubPages());
	}

	public function testTopbarShortcutRequiresBothAddonAndRoleWhileLegacyIsUnchanged(): void
	{
		require_once __DIR__ . '/../../index/mainIncludes/topbar.php';
		$context = static fn() => topbar_context(array(), 'fixture', 1, str_repeat('1', 20), false, 1, 1, 'Fixture');
		$this->account('professionel');
		self::assertSame('', $context()['posUrl']);
		$this->account('professionel', 'observe', array('pos_location'));
		self::assertSame('../debitor/pos_ordre.php', $context()['posUrl']);
		$GLOBALS['ent_view_denied'] = array('pos.kasse');
		self::assertSame('', $context()['posUrl']);
		$GLOBALS['ent_view_denied'] = array();
		$this->account('finans', 'legacy');
		self::assertSame('../debitor/pos_ordre.php', $context()['posUrl']);
		self::assertSame('', file_get_contents($this->log));
	}

	public function testSettingsSearchAndContextMenusUseTheSamePackageVisibility(): void
	{
		$this->account('finans');
		$groups = settings_accessible_groups();
		self::assertArrayNotHasKey('items', $groups);
		self::assertArrayNotHasKey('pos', $groups);
		self::assertArrayHasKey('import_export', $groups);
		$links = settings_context_links(1);
		self::assertStringNotContainsString('organisation.projects', json_encode($links));
		self::assertStringNotContainsString('sales.reminders', json_encode($links));
		$this->account('business', 'observe', array('pos_location'));
		$groups = settings_accessible_groups();
		self::assertArrayHasKey('items', $groups);
		self::assertArrayHasKey('pos', $groups);
	}

	/** @return array<string, array{string, string, bool}> Plan, rollout and expected optional navigation. */
	public static function classicPlans(): array
	{
		return array('new finance' => array('finans', 'observe', false), 'new professional' => array('professionel', 'observe', true),
			'existing finance' => array('finans', 'legacy', true), 'enforced finance' => array('finans', 'enforce', false));
	}

	#[DataProvider('classicPlans')]
	public function testClassicMenuKeepsInvoicingAndReports(string $plan, string $mode, bool $optional): void
	{
		$this->account($plan, $mode);
		$sprog_id = 1;
		$regnskab = 'Fixture';
		$popup = false;
		ob_start();
		include __DIR__ . '/../../includes/top_menu.php';
		$html = ob_get_clean();
		foreach (array('../finans/kladdeliste.php', '../finans/rapport.php', '../debitor/ordreliste.php?valg=faktura', '../kreditor/kreditor.php') as $url) self::assertStringContainsString($url, $html);
		foreach (array('../finans/budget.php', '../lager/varer.php', '../kreditor/ordreliste.php?valg=ordrer') as $url) self::assertSame($optional, strpos($html, $url) !== false, $url);
		self::assertSame($mode === 'legacy', strpos($html, 'valg=rental') !== false);
		self::assertSame('', file_get_contents($this->log));
	}
}
