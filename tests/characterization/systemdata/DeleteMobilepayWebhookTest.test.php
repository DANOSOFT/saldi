<?php

declare(strict_types=1);

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

/**
 * systemdata/sys_div_func_includes/delete_mobilepay_webhook.php deletes this account's MobilePay webhook at Vipps.
 * The agreement's webhook list can hold other accounts' and other servers' webhooks, so the page may only delete the
 * one whose url is the account's callback built from the configured installation or legacy base URL with
 * exactly this db, whatever host the page itself was opened on. Without that setting, with an empty list or no match
 * it deletes nothing and says why.
 *
 * The page runs as a child process (support/run_delete_mobilepay_webhook_page.php) with a test double for every
 * Vipps call: nothing leaves the machine, the double only records the calls the page would make.
 *
 * History:
 * 20261216 CL/MMR SST-1060 Created: the page took the first webhook in the list, whoever it belonged to.
 *                 Codex review 1: ownership from webhook_base_url, not the request's host; results shown after every call.
 *                 Codex review 2: a base url with a query, fragment or credentials sends nothing either.
 * 20261218 CDX/NTR SST-1060 Cover the configured installation URL for root and subdirectory installs.
 * 20261218 CDX/NTR SST-1060 Verify that a backslash in either URL setting stops all Vipps calls.
 */
final class DeleteMobilepayWebhookTest extends CharacterizationTestCase
{
	private const HOST = 'pos.example.test';     // the configured webhook_base_url's host
	private const ALIAS = 'alias.example.test';  // another name the page can be opened on
	private const API = 'https://api.vipps.no/webhooks/v1/webhooks';

	/** @var list<string> */
	private static array $files = [];

	public static function setUpBeforeClass(): void
	{
		parent::setUpBeforeClass();
		self::rows("DELETE FROM settings WHERE var_grp = 'mobilepay'");
		foreach (['client_id' => 'fake-client', 'client_secret' => 'fake-secret', 'subscriptionKey' => 'fake-key', 'MSN' => '123456'] as $name => $value) {
			self::rows("INSERT INTO settings (var_name, var_grp, var_value, var_description, user_id) VALUES ($1, 'mobilepay', $2, 'chartest', 0)", [$name, $value]);
		}
	}

	protected function setUp(): void
	{
		parent::setUp();
		self::configureUrl('https://' . self::HOST);
		self::configureUrl(null, 'webhook_installation_url');
	}

	public static function tearDownAfterClass(): void
	{
		foreach (self::$files as $file) {
			if (is_file($file)) {
				unlink($file);
			}
		}
		parent::tearDownAfterClass();
	}

	/** Sets or removes a configured URL for the fixture account. */
	private static function configureUrl(?string $url, string $setting = 'webhook_base_url'): void
	{
		self::rows("DELETE FROM settings WHERE var_grp = 'mobilepay' AND var_name = $1", [$setting]);
		if ($url !== null) {
			self::rows("INSERT INTO settings (var_name, var_grp, var_value, var_description, user_id) VALUES ($1, 'mobilepay', $2, 'chartest', 0)", [$setting, $url]);
		}
	}

	/** The seeded session: CharacterizationEnv::sessionId() on master, the older harness's SESSION_ID constant on live. */
	private static function sessionId(): string
	{
		return method_exists(CharacterizationEnv::class, 'sessionId')
			? CharacterizationEnv::sessionId()
			: (string)constant(CharacterizationEnv::class . '::SESSION_ID');
	}

	private static function tenantDb(): string
	{
		return (string)self::one('SELECT current_database() AS db')['db'];
	}

	private static function callbackUrl(string $host, string $db, string $file = 'webhook_recive.php', string $dir = '/pos/debitor/payments/mobilepay/'): string
	{
		return "https://$host$dir$file?db=" . rawurlencode($db);
	}

	/**
	 * Runs the page against the double and returns what it printed and the calls it made.
	 *
	 * @param list<array<string, mixed>>|null $webhooks the list Vipps answers with, null for a failed list call
	 * @return array{html: string, calls: list<array{method: string, url: string}>}
	 */
	private static function openPage(?array $webhooks, string $mode = 'post', int $deleteCode = 204, string $serverName = self::ALIAS): array
	{
		$scenario = [
			'POST' => ['httpCode' => 200, 'body' => json_encode(['access_token' => 'fake-token'])],
			'GET' => $webhooks === null ? ['httpCode' => 500, 'body' => ''] : ['httpCode' => 200, 'body' => json_encode(['webhooks' => $webhooks])],
			'DELETE' => ['httpCode' => $deleteCode, 'body' => ''],
		];
		$scenarioFile = tempnam(sys_get_temp_dir(), 'mpdel');
		$logFile = tempnam(sys_get_temp_dir(), 'mpdellog');
		self::$files[] = $scenarioFile;
		self::$files[] = $logFile;
		file_put_contents($scenarioFile, json_encode($scenario));
		$res = self::runChild('run_delete_mobilepay_webhook_page.php', [self::sessionId(), $scenarioFile, $logFile, $serverName, $mode]);
		self::assertStringContainsString('CHARTEST_PAGE_DONE', $res['stdout'], "the page ran to the end\nstderr: {$res['stderr']}");
		self::assertStringNotContainsString('delete_mobilepay_webhook.php on line', $res['stderr'], "no warning from the page\nstderr: {$res['stderr']}");
		self::assertStringNotContainsString('mobilepayWebhookSync.php on line', $res['stderr'], "no warning from the helper\nstderr: {$res['stderr']}");
		$calls = array_map(fn($line) => json_decode($line, true), array_values(array_filter(explode("\n", (string)file_get_contents($logFile)))));
		return ['html' => $res['stdout'], 'calls' => $calls];
	}

	/** @param list<array{method: string, url: string}> $calls @return list<string> */
	private static function deletes(array $calls): array
	{
		return array_values(array_map(fn($c) => $c['url'], array_filter($calls, fn($c) => $c['method'] === 'DELETE')));
	}

	public function testOnlyThisAccountsOwnWebhookIsDeletedWhenAnotherAccountsIsFirst(): void
	{
		$db = self::tenantDb();
		$own = self::callbackUrl(self::HOST, $db);
		$page = self::openPage([
			['id' => 'other-db', 'url' => self::callbackUrl(self::HOST, $db . '2')],             // another account whose name starts with ours
			['id' => 'other-host', 'url' => self::callbackUrl('old.example.test', $db)],         // the same account name on another server
			['id' => 'other-file', 'url' => self::callbackUrl(self::HOST, $db, 'other.php')],    // not a POS callback
			['id' => 'other-dir', 'url' => self::callbackUrl(self::HOST, $db, 'webhook_recive.php', '/x/')], // another path on the host
			['id' => 'other-port', 'url' => str_replace(self::HOST, self::HOST . ':8443', $own)],
			['id' => 'plain-http', 'url' => str_replace('https://', 'http://', $own)],
			['id' => 'no-url'],                                                                  // malformed entries are skipped
			['id' => ['x'], 'url' => $own],                                                      // an id that cannot be used
			['id' => 'own-1', 'url' => str_replace(self::HOST, strtoupper(self::HOST), $own)],
		]);

		self::assertSame(['POST', 'GET', 'DELETE'], array_column($page['calls'], 'method'), 'token, list, one delete');
		self::assertSame([self::API . '/own-1'], self::deletes($page['calls']), 'only the callback built from webhook_base_url, with exactly this db');
		self::assertStringContainsString('er slettet', $page['html']);
	}

	/** @return list<array{bool}> */
	public static function listOrders(): array
	{
		return [[false], [true]];
	}

	/**
	 * The page is opened on another host name than the configured one: the request's host decides nothing.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('listOrders')]
	public function testThePagesOwnHostNameDoesNotDecideOwnership(bool $aliasFirst): void
	{
		$db = self::tenantDb();
		$list = [
			['id' => 'canonical', 'url' => self::callbackUrl(self::HOST, $db)],
			['id' => 'alias', 'url' => self::callbackUrl(self::ALIAS, $db)],
		];
		$page = self::openPage($aliasFirst ? array_reverse($list) : $list, 'post', 204, self::ALIAS);
		self::assertSame([self::API . '/canonical'], self::deletes($page['calls']), 'the configured host, not the one the page was opened on');
	}

	/** @return list<array{string|null}> */
	public static function unusableBaseUrls(): array
	{
		return [[null], [''], ['http://' . self::HOST], ['https://'], ['pos.example.test'],
			['https://' . self::HOST . '/other.php?view=1'], ['https://' . self::HOST . '/other.php#info'], ['https://user@' . self::HOST],
			['https://' . self::HOST . ' bad'], ['https://' . self::HOST . '/bad path'], ["https://" . self::HOST . "/sh\top"],
			['https://' . self::HOST . '\\shop'],
			["https://" . self::HOST . "\x01/shop"], ["https://" . self::HOST . "/sh\x7Fop"]];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('unusableBaseUrls')]
	public function testWithoutAValidBaseUrlNothingIsSentToVipps(?string $baseUrl): void
	{
		self::configureUrl($baseUrl);
		$db = self::tenantDb();
		$page = self::openPage([
			['id' => 'own-1', 'url' => self::callbackUrl(self::ALIAS, $db)],
			['id' => 'unrelated', 'url' => 'https://' . self::HOST . '/other.php?db=' . rawurlencode($db)], // another page on the host
		], 'post', 204, self::ALIAS);
		self::assertSame([], $page['calls'], 'no token, list or delete call');
		self::assertStringContainsString('webhook_base_url', $page['html']);
		self::assertStringContainsString('Der er ikke slettet noget', $page['html']);
	}

	public function testABaseUrlInASubdirectoryWithSurroundingSpacesIsUsedTrimmed(): void
	{
		self::configureUrl(' https://' . self::HOST . "/shop/\t");
		$db = self::tenantDb();
		$page = self::openPage([
			['id' => 'root', 'url' => self::callbackUrl(self::HOST, $db)],                                              // the host's root, not the shop
			['id' => 'shop', 'url' => self::callbackUrl(self::HOST, $db, 'webhook_recive.php', '/shop/pos/debitor/payments/mobilepay/')],
		]);
		self::assertSame([self::API . '/shop'], self::deletes($page['calls']));
	}

	/** @return list<array{string}> */
	public static function installationPaths(): array
	{
		return [[''], ['/saldi'], ['/pos']];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('installationPaths')]
	public function testInstallationUrlUsesItsOwnPath(string $installationPath): void
	{
		$host = 'merchant.example.test:8443';
		$db = self::tenantDb();
		if ($installationPath === '') {
			self::configureUrl(null);
		}
		self::configureUrl(" https://$host$installationPath/ ", 'webhook_installation_url');
		$page = self::openPage([
			['id' => 'legacy-host', 'url' => self::callbackUrl(self::HOST, $db)],
			['id' => 'extra-pos', 'url' => self::callbackUrl($host, $db, 'webhook_recive.php', "$installationPath/pos/debitor/payments/mobilepay/")],
			['id' => 'configured', 'url' => self::callbackUrl($host, $db, 'webhook_recive.php', "$installationPath/debitor/payments/mobilepay/")],
		]);
		self::assertSame([self::API . '/configured'], self::deletes($page['calls']));
	}

	/** @return list<array{string}> */
	public static function unusableInstallationUrls(): array
	{
		return [
			['http://merchant.example.test/saldi'],
			['https://merchant.example.test/saldi\\pos'],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('unusableInstallationUrls')]
	public function testInvalidInstallationUrlDoesNotFallBackToLegacyUrl(string $installationUrl): void
	{
		self::configureUrl($installationUrl, 'webhook_installation_url');
		$page = self::openPage([['id' => 'legacy', 'url' => self::callbackUrl(self::HOST, self::tenantDb())]]);
		self::assertSame([], $page['calls']);
		self::assertStringContainsString('webhook_installation_url', $page['html']);
	}

	public function testAnEmptyListDeletesNothingAndSaysSo(): void
	{
		$page = self::openPage([]);
		self::assertSame([], self::deletes($page['calls']), 'no DELETE, in particular none without an id');
		self::assertSame(['POST', 'GET'], array_column($page['calls'], 'method'));
		self::assertStringContainsString('Der er ingen MobilePay-webhook for dette regnskab på ' . self::HOST, $page['html']);
	}

	public function testNoMatchDeletesNothingAndSaysSo(): void
	{
		$db = self::tenantDb();
		$page = self::openPage([
			['id' => 'other-db', 'url' => self::callbackUrl(self::HOST, $db . '2')],
			['id' => 'other-host', 'url' => self::callbackUrl('old.example.test', $db)],
		]);
		self::assertSame([], self::deletes($page['calls']));
		self::assertStringContainsString('Der er ikke slettet noget', $page['html']);
	}

	public function testAFailedListCallDeletesNothing(): void
	{
		$page = self::openPage(null);
		self::assertSame([], self::deletes($page['calls']));
		self::assertStringContainsString('(svar 500)', $page['html']);
	}

	public function testARefusedDeleteIsReported(): void
	{
		$page = self::openPage([['id' => 'own-1', 'url' => self::callbackUrl(self::HOST, self::tenantDb())]], 'post', 404);
		self::assertSame([self::API . '/own-1'], self::deletes($page['calls']));
		self::assertStringContainsString('kunne ikke slettes (svar 404)', $page['html']);
	}

	public function testTwoOwnWebhooksAreBothDeletedAndReportedAfterwards(): void
	{
		$own = self::callbackUrl(self::HOST, self::tenantDb());
		$page = self::openPage([['id' => 'own-1', 'url' => $own], ['id' => 'own-2', 'url' => $own . '&x=1']]);
		self::assertSame([self::API . '/own-1', self::API . '/own-2'], self::deletes($page['calls']));
		self::assertSame(2, substr_count($page['html'], 'er slettet.</p>'), 'one line per deleted webhook');
	}

	public function testAGetIsRefusedBeforeAnyCall(): void
	{
		$page = self::openPage([['id' => 'own-1', 'url' => self::callbackUrl(self::HOST, self::tenantDb())]], 'get');
		self::assertSame([], $page['calls'], 'no Vipps call on a GET');
		self::assertStringContainsString('<p>403</p>', $page['html']);
	}
}
