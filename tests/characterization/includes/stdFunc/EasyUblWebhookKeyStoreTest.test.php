<?php
// tests/characterization/includes/stdFunc/EasyUblWebhookKeyStoreTest.test.php
//
// 20261209 CL/SZ SST-987 Created. easyubl_webhook_store_new_key() against the test group's own tenant.
//                Two first registrations can both read an empty webhookKey.
//                The one that saves second must not replace the key the first one saved and registered at EasyUBL; update_settings_value() updated the row in that case.

require_once __DIR__ . '/../../support/CharacterizationTestCase.php';

final class EasyUblWebhookKeyStoreTest extends CharacterizationTestCase
{
	private const KEY_A = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
	private const KEY_B = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

	protected function setUp(): void
	{
		self::rows("DELETE FROM settings WHERE var_name = 'webhookKey' AND var_grp = 'easyUBL'");
	}

	protected function tearDown(): void
	{
		self::rows("DELETE FROM settings WHERE var_name = 'webhookKey' AND var_grp = 'easyUBL'");
	}

	public function testANewKeyIsSavedWhenThereIsNone(): void
	{
		$out = $this->run_('store', self::KEY_A);
		$this->assertSame([self::KEY_A], $out['keys']);
	}

	/** Registration B read an empty key, A then saved and registered key A, and now B saves its own key. */
	public function testASavedKeyIsNeverReplaced(): void
	{
		$this->run_('store', self::KEY_A);
		$out = $this->run_('store', self::KEY_B);
		$this->assertSame([self::KEY_A], $out['keys'], 'the key A registered at EasyUBL is still the stored one, and only once');
	}

	public function testTheKeyFunctionReturnsTheStoredKey(): void
	{
		$this->run_('store', self::KEY_A);
		$out = $this->run_('key');
		$this->assertSame(self::KEY_A, $out['result']);
		$this->assertSame([self::KEY_A], $out['keys']);
	}

	public function testTheKeyFunctionCreatesOneKeyWhenThereIsNone(): void
	{
		$out = $this->run_('key');
		$this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string)$out['result']);
		$this->assertSame([$out['result']], $out['keys']);
	}

	/** An empty webhookKey row gets the key, and the key returned is the one saved. */
	public function testAnEmptyKeyRowGetsTheKey(): void
	{
		self::rows("INSERT INTO settings (var_name, var_grp, var_value, var_description) VALUES ('webhookKey', 'easyUBL', '', 'test')");
		$out = $this->run_('key');
		$this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string)$out['result']);
		$this->assertSame([$out['result']], $out['keys'], 'the empty row holds the key that is registered');
	}

	/** Two rows (both inserts passed on a table without the unique index): the oldest is the key for everyone. */
	public function testWithTwoRowsTheOldestIsTheKey(): void
	{
		self::rows("INSERT INTO settings (var_name, var_grp, var_value, var_description) VALUES ('webhookKey', 'easyUBL', $1, 'test')", [self::KEY_A]);
		self::rows("INSERT INTO settings (var_name, var_grp, var_value, var_description) VALUES ('webhookKey', 'easyUBL', $1, 'test')", [self::KEY_B]);
		$out = $this->run_('key');
		$this->assertSame(self::KEY_A, $out['result']);
	}

	/** @return array{result: mixed, keys: list<string>} */
	private function run_(string $action, string $key = ''): array
	{
		$args = [CharacterizationEnv::testDb(), $action];
		if ($action === 'store') {
			$args[] = $key;
		}
		return $this->runChildJson('run_easyubl_webhook_key.php', $args);
	}
}
