<?php
// tests/characterization/mysale/MySaleLoggedOutTest.test.php
// SST-816: a customer's logout from Mit salg returns to their own link with loggedout=1
// (mySaleLogoutTarget(), mysale/shopLookup.php). A customer without a password is signed in by opening the
// link alone, so without the marker the logout would be undone straight away. With it, mysale.php says
// "Du er logget ud." and links to the link again, which then signs the customer in as before. A customer
// with a password gets the password form, as on any visit.
// Requires the docker-compose stack - skips cleanly otherwise.
// History:
// 20261217 CL/SS Created (SST-816, CodeRabbit on PR #1411).

require_once __DIR__ . '/../support/CharacterizationTestCase.php';
require_once __DIR__ . '/../../../mysale/shopLookup.php';

final class MySaleLoggedOutTest extends CharacterizationTestCase
{
    private const ASKS_PASSWORD = 'Skriv email og adgangskode.';
    private const LOGGED_OUT = 'Du er logget ud.';

    /** @var array{id:int, kontonr:string} */
    private array $debtor = ['id' => 0, 'kontonr' => ''];

    /** @var list<string> */
    private array $sessions = [];

    protected function setUp(): void
    {
        // No e-mail, as in MySaleStaffAccessTest: the master's mysale bookkeeping has no part in who gets in.
        $this->debtor = self::$fx->debtor(['email' => '']);
        self::rows('ALTER TABLE adresser ADD COLUMN IF NOT EXISTS password varchar(50)');
        self::rows("UPDATE adresser SET mysale = '1', password = '' WHERE id = $1", [$this->debtor['id']]);
    }

    protected function tearDown(): void
    {
        self::rows('DELETE FROM adresser WHERE id = $1', [$this->debtor['id']]);
        $master = CharacterizationEnv::connect(CharacterizationEnv::masterDb());
        try {
            CharacterizationEnv::rows($master, 'DELETE FROM online WHERE session_id = ANY($1)', ['{' . implode(',', $this->sessions) . '}']);
            CharacterizationEnv::rows($master, 'DELETE FROM mysale WHERE db = $1 AND deb_id = $2', [CharacterizationEnv::testDb(), $this->debtor['id']]);
        } finally {
            pg_close($master);
        }
    }

    public function test_the_logout_target_carries_the_logged_out_marker(): void
    {
        $this->assertSame('mysale.php?id=' . $this->customerId() . '&loggedout=1', mySaleLogoutTarget(false, $this->customerId()));
    }

    public function test_a_customer_without_a_password_stays_logged_out_after_the_logout(): void
    {
        $page = $this->openMySale('id=' . $this->customerId() . '&loggedout=1');

        $this->assertFalse(mySaleSignedInAs($page['session'] ?? [], $page['sid'], $this->debtor['id'], CharacterizationEnv::testDb()), 'not signed in again');
        $this->assertStringContainsString(self::LOGGED_OUT, $page['html']);
        $this->assertStringContainsString("href='mysale.php?id=" . $this->customerId() . "'", $page['html'], 'a link to open Mit salg again');
    }

    public function test_the_link_without_the_marker_still_signs_a_customer_without_a_password_in(): void
    {
        $page = $this->openMySale('id=' . $this->customerId());

        $this->assertTrue(mySaleSignedInAs($page['session'] ?? [], $page['sid'], $this->debtor['id'], CharacterizationEnv::testDb()));
        $this->assertStringNotContainsString(self::LOGGED_OUT, $page['html']);
    }

    public function test_a_customer_with_a_password_gets_the_password_form_after_the_logout(): void
    {
        self::rows('UPDATE adresser SET password = $1 WHERE id = $2', [md5(random_bytes(16)), $this->debtor['id']]);

        $page = $this->openMySale('id=' . $this->customerId() . '&loggedout=1');

        $this->assertStringContainsString(self::ASKS_PASSWORD, $page['html']);
        $this->assertStringNotContainsString(self::LOGGED_OUT, $page['html']);
        $this->assertFalse(mySaleSignedInAs($page['session'] ?? [], $page['sid'], $this->debtor['id'], CharacterizationEnv::testDb()));
    }

    private function customerId(): string
    {
        return bin2hex($this->debtor['id'] . '|' . $this->debtor['kontonr'] . '@' . CharacterizationEnv::testDb() . '@localhost');
    }

    /** @return array{html:string, session:?array, sid:string} */
    private function openMySale(string $query): array
    {
        $sid = 'chartest816' . bin2hex(random_bytes(8));
        $this->sessions[] = $sid;
        $res = $this->runChildJson('run_mysale_page.php', [$query, $sid]);
        return ['html' => (string) $res['html'], 'session' => $res['session'], 'sid' => $sid];
    }
}
