<?php
// 20261211 CDX/ASR Test legacy access, clear operator status and malformed rollout form submissions.

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class EntitlementAdministrationTest extends TestCase
{
	protected function setUp(): void
	{
		require_once __DIR__ . '/../../includes/entitlements.php';
		require_once __DIR__ . '/support/entitlementAdministration.php';
		require_once __DIR__ . '/../../admin/inc_abonnement.php';
		$GLOBALS['sqdb'] = 'test_master';
		$GLOBALS['ent_ready'] = array('test_master' => true);
	}

	/** @return string Subscription rollout section for one ledger. */
	private function render(?string $mode): string
	{
		ob_start();
		ent_rollout_render(array('row' => $mode === null ? null : array('plan_key' => 'finans', 'enforcement' => $mode)));
		return ob_get_clean();
	}

	public function testExistingLedgersCannotBeEnrolledFromTheirSubscriptionCard(): void
	{
		foreach (array(null, EntitlementMode::LEGACY) as $mode) {
			$html = $this->render($mode);
			self::assertStringContainsString('Hidtidig adgang', $html);
			self::assertStringContainsString('også for samme kunde', $html);
			self::assertStringNotContainsString('<form', $html);
		}
	}

	public function testWebsiteLedgersShowTheirCurrentModeAndRequireReviewForActivation(): void
	{
		foreach (array(EntitlementMode::OBSERVE, EntitlementMode::ENFORCE) as $mode) {
			$html = $this->render($mode);
			self::assertStringContainsString(ent_rollout_label($mode), $html);
			self::assertStringContainsString('value="' . $mode . '" selected', $html);
			self::assertStringContainsString('name="expected_mode" value="' . $mode . '"', $html);
			self::assertStringContainsString('name="reviewed"', $html);
			self::assertStringContainsString('afventer færdiggørelse', $html);
		}
	}

	public function testMalformedModePostIsRejectedWithoutDatabaseAccess(): void
	{
		$_POST = array('ent_action' => 'set_enforcement', 'enforcement' => array('enforce'));
		$notes = array();
		ent_tab_actions(17, array(), $notes);
		self::assertSame(array(ent_rollout_feedback('invalid_mode')), $notes);
	}

	public function testExistingAssignedLedgerKeepsItsOldFeatureLicence(): void
	{
		require_once __DIR__ . '/../../includes/license_func.php';
		$GLOBALS['db_id'] = 17;
		$GLOBALS['_license_cache_loaded'] = true;
		$GLOBALS['_license_cache'] = array(17 => array('booking' => false, 'lager' => true));
		$GLOBALS['ent_runtime_state'] = array('plan_key' => 'finans', 'row' => array('plan_key' => 'finans', 'enforcement' => EntitlementMode::LEGACY));
		self::assertFalse(is_feature_licensed('booking'));
		self::assertTrue(is_feature_licensed('lager'));
	}
}
