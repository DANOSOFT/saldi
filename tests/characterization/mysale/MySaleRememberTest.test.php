<?php
// tests/characterization/mysale/MySaleRememberTest.test.php
// SST-815: a Mit salg customer with a password was asked for it again whenever the PHP session had ended: the server
// removes idle sessions after about 24 minutes, and a phone drops the session cookie when it closes the browser.
// Klunserkongen's stand renters met the login screen every time they came back. Now a password sign-in is remembered
// on that browser for 30 days (mysale/mySaleRemember.php): a cookie with the regnskab and a random token, and the
// token's SHA-256 in the regnskab's mysale_remember table with the customer and the password hash. The link signs the
// customer in again from it, unless it has expired, the password has changed, it belongs to someone else, or «Log af»
// forgot it.
// Requires the docker-compose stack - skips cleanly otherwise.
// History:
// 20261218 CL/SS Created (SST-815).
// 20261218 CL/SS Claude review: the page's own password sign-in and «Log af» are run too, also «Log af» from a page whose session has ended.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';
require_once __DIR__ . '/../../../mysale/shopLookup.php';

final class MySaleRememberTest extends CharacterizationTestCase
{
    private const ASKS_PASSWORD = 'Skriv email og adgangskode.';

    /** @var array{id:int, kontonr:string} */
    private array $debtor = ['id' => 0, 'kontonr' => ''];

    private string $password = '';

    /** @var list<string> */
    private array $sessions = [];

    protected function setUp(): void
    {
        // No e-mail, as in MySaleStaffAccessTest: the master's mysale bookkeeping has no part in who gets in.
        $this->debtor = self::$fx->debtor(['email' => '']);
        $this->password = md5(random_bytes(16));
        self::rows('ALTER TABLE adresser ADD COLUMN IF NOT EXISTS password varchar(50)');
        self::rows("UPDATE adresser SET mysale = '1', password = $1 WHERE id = $2", [$this->password, $this->debtor['id']]);
        self::rows('DROP TABLE IF EXISTS mysale_remember');
    }

    protected function tearDown(): void
    {
        self::rows('DELETE FROM adresser WHERE id = $1', [$this->debtor['id']]);
        self::rows('DROP TABLE IF EXISTS mysale_remember');
        $master = CharacterizationEnv::connect(CharacterizationEnv::masterDb());
        try {
            CharacterizationEnv::rows($master, 'DELETE FROM online WHERE session_id = ANY($1)', ['{' . implode(',', $this->sessions) . '}']);
        } finally {
            pg_close($master);
        }
    }

    public function test_the_update_step_creates_the_table_once(): void
    {
        $this->assertTrue($this->remember('ensure'), 'created');
        $this->assertFalse($this->remember('ensure'), 'no change on a repeat');
    }

    public function test_before_the_update_has_run_nothing_is_remembered(): void
    {
        $this->assertNull($this->remember('issue', [$this->debtor['id'], $this->password]));
    }

    public function test_a_remembered_sign_in_is_stored_as_a_hash_for_the_customer_and_their_password(): void
    {
        $this->remember('ensure');
        $cookie = $this->remember('issue', [$this->debtor['id'], $this->password, '', 1900000000]);

        $this->assertMatchesRegularExpression('/\A' . preg_quote(CharacterizationEnv::testDb(), '/') . '\|[0-9a-f]{64}\z/', $cookie);
        $row = self::one('SELECT token_hash, deb_id, pw_hash, expires FROM mysale_remember');
        $this->assertSame(hash('sha256', explode('|', $cookie)[1]), $row['token_hash'], 'only the hash is stored');
        $this->assertSame($this->debtor['id'], (int)$row['deb_id']);
        $this->assertSame($this->password, $row['pw_hash']);
        $this->assertSame(1900000000 + 30 * 86400, (int)$row['expires']);
    }

    public function test_the_cookie_is_valid_only_for_its_customer_regnskab_password_and_time(): void
    {
        $this->remember('ensure');
        $cookie = $this->remember('issue', [$this->debtor['id'], $this->password, '', 1900000000]);
        $token = explode('|', $cookie)[1];

        $this->assertTrue($this->remember('valid', [$this->debtor['id'], $this->password, $cookie, 1900000000 + 29 * 86400]));
        $this->assertFalse($this->remember('valid', [$this->debtor['id'] + 1, $this->password, $cookie, 1900000000]), 'another customer');
        $this->assertFalse($this->remember('valid', [$this->debtor['id'], md5('changed'), $cookie, 1900000000]), 'the password changed');
        $this->assertFalse($this->remember('valid', [$this->debtor['id'], $this->password, $cookie, 1900000000 + 31 * 86400]), 'expired');
        $this->assertFalse($this->remember('valid', [$this->debtor['id'], $this->password, 'other_db|' . $token, 1900000000]), 'another regnskab');
        $this->assertFalse($this->remember('valid', [$this->debtor['id'], $this->password, CharacterizationEnv::testDb() . '|' . str_repeat('a', 64), 1900000000]), 'a token never issued');

        $this->remember('forget', [$this->debtor['id'], $this->password, $cookie]);
        $this->assertFalse($this->remember('valid', [$this->debtor['id'], $this->password, $cookie, 1900000000]), 'forgotten at «Log af»');
    }

    public function test_the_link_signs_a_remembered_customer_in_without_the_password(): void
    {
        $this->remember('ensure');
        $cookie = $this->remember('issue', [$this->debtor['id'], $this->password]);

        $page = $this->openMySale($cookie);

        $this->assertStringNotContainsString(self::ASKS_PASSWORD, $page['html']);
        $this->assertTrue(mySaleSignedInAs($page['session'] ?? [], $page['sid'], $this->debtor['id'], CharacterizationEnv::testDb()));
    }

    public function test_without_the_cookie_the_link_still_asks_for_the_password(): void
    {
        $this->remember('ensure');
        $this->remember('issue', [$this->debtor['id'], $this->password]);

        $page = $this->openMySale(null);

        $this->assertStringContainsString(self::ASKS_PASSWORD, $page['html']);
        $this->assertFalse(mySaleSignedInAs($page['session'] ?? [], $page['sid'], $this->debtor['id'], CharacterizationEnv::testDb()));
    }

    public function test_after_a_password_change_the_cookie_no_longer_signs_in(): void
    {
        $this->remember('ensure');
        $cookie = $this->remember('issue', [$this->debtor['id'], $this->password]);
        self::rows('UPDATE adresser SET password = $1 WHERE id = $2', [md5('a new one'), $this->debtor['id']]);

        $page = $this->openMySale($cookie);

        $this->assertStringContainsString(self::ASKS_PASSWORD, $page['html']);
        $this->assertFalse(mySaleSignedInAs($page['session'] ?? [], $page['sid'], $this->debtor['id'], CharacterizationEnv::testDb()));
    }

    public function test_a_password_sign_in_on_the_page_is_remembered(): void
    {
        $this->remember('ensure');
        $this->setPassword('Test1234');

        $page = $this->openMySale(null, 'pw=Test1234');

        $this->assertTrue(mySaleSignedInAs($page['session'] ?? [], $page['sid'], $this->debtor['id'], CharacterizationEnv::testDb()));
        $this->assertSame(1, (int)self::one('SELECT count(*) AS n FROM mysale_remember WHERE deb_id = $1', [$this->debtor['id']])['n']);
    }

    public function test_a_new_password_sign_in_replaces_the_browsers_earlier_one(): void
    {
        $this->remember('ensure');
        $this->setPassword('Test1234');
        $old = $this->remember('issue', [$this->debtor['id'], $this->password]);

        $this->openMySale($old, 'pw=Test1234');

        $this->assertSame(1, (int)self::one('SELECT count(*) AS n FROM mysale_remember')['n'], 'one remembered sign-in, the new one');
        $this->assertFalse($this->remember('valid', [$this->debtor['id'], $this->password, $old]), 'the earlier cookie no longer signs in');
    }

    public function test_log_af_forgets_the_remembered_sign_in(): void
    {
        $this->remember('ensure');
        $cookie = $this->remember('issue', [$this->debtor['id'], $this->password]);

        // A page whose session has ended has no logout token any more; «Log af» answers 403 but still forgets.
        $this->openMySale($cookie, 'action=logout_customer&logoutToken=' . str_repeat('0', 64), '');

        $this->assertSame(0, (int)self::one('SELECT count(*) AS n FROM mysale_remember')['n']);
        $this->assertFalse($this->remember('valid', [$this->debtor['id'], $this->password, $cookie]));
    }

    private function setPassword(string $plain): void
    {
        $this->password = (string)$this->remember('krypt', [$this->debtor['id'], $plain]);
        self::rows('UPDATE adresser SET password = $1 WHERE id = $2', [$this->password, $this->debtor['id']]);
    }

    /** @param list<int|string> $args customer id, password hash, cookie, now */
    private function remember(string $action, array $args = []): mixed
    {
        $res = $this->runChildJson('run_mysale_remember.php', array_merge([CharacterizationEnv::testDb(), $action], array_map('strval', $args)));
        return $res['result'];
    }

    /** @return array{html:string, session:?array, sid:string} */
    private function openMySale(?string $cookie, string $post = '', ?string $query = null): array
    {
        $sid = 'chartest815' . bin2hex(random_bytes(8));
        $this->sessions[] = $sid;
        $id = bin2hex($this->debtor['id'] . '|' . $this->debtor['kontonr'] . '@' . CharacterizationEnv::testDb() . '@localhost');
        $res = $this->runChildJson('run_mysale_page.php', [$query ?? 'id=' . $id, $sid, 'mysale.php', $cookie === null ? '' : http_build_query(['mySaleRemember' => $cookie]), $post]);
        return ['html' => (string) $res['html'], 'session' => $res['session'], 'sid' => $sid];
    }
}
