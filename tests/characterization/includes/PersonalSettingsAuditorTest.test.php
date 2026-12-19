<?php
// tests/characterization/includes/PersonalSettingsAuditorTest.test.php
//
// A ledger opened from the admin list of ledgers (admin/aaben_regnskab.php,
// a revisor/administrator login) has user id -1 (includes/online.php). The
// personal settings page offers that login its profile tab, Vis bankstatus i
// kassekladden included, but SettingsService refused every user-scoped save
// for an id of 0 or below: Gem said nothing, the box was empty again and the
// cash journal showed no bank status (SST-1102). The choice is now stored and
// read under -1, as the USET row and the text size of that login already are.
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261217 CL/MMR SST-1102 Created.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class PersonalSettingsAuditorTest extends CharacterizationTestCase
{
    private const RUNNER = 'run_personal_settings_page.php';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        // The bank module is a licence (SettingsService::hasModule('bank')): without it the page has no bank status box.
        self::rows("DELETE FROM settings WHERE var_grp = 'system' AND var_name = 'bank_licence'");
        self::rows("INSERT INTO settings (var_grp, var_name, var_value, var_description, user_id) VALUES ('system', 'bank_licence', 'on', 'chartest', 0)");
    }

    protected function setUp(): void
    {
        self::rows("DELETE FROM settings WHERE var_grp = 'bank_integration' AND var_name = 'show_status'");
    }

    protected function tearDown(): void
    {
        self::setAuditor(false); // as TestDatabase seeds it
        self::rows("DELETE FROM settings WHERE var_grp = 'bank_integration' AND var_name = 'show_status'");
    }

    /**
     * Sets online.revisor of the seeded login: true as admin/aaben_regnskab.php writes it, null as a login with a user name
     * of the ledger leaves it. includes/online.php takes the raw value, and PostgreSQL returns a boolean false as 'f', which
     * PHP reads as true, so only null is the ledger's own user.
     */
    private static function setAuditor(?bool $on): void
    {
        $master = CharacterizationEnv::connect(CharacterizationEnv::masterDb());
        try {
            CharacterizationEnv::rows($master, 'UPDATE online SET revisor = $1 WHERE session_id = $2', [$on === null ? null : ($on ? 't' : 'f'), CharacterizationEnv::sessionId()]);
        } finally {
            pg_close($master);
        }
    }

    /** @return array{status:int, html:string, warnings:list<string>} */
    private function page(string $body = ''): array
    {
        return $this->runChildJson(self::RUNNER, ['tab=profile', $body, CharacterizationEnv::sessionId()]);
    }

    private static function csrf(string $html): string
    {
        if (!preg_match('/name="csrf_token" value="([0-9a-f]+)"/', $html, $m)) {
            self::fail("the profile form carries a CSRF token\n" . substr($html, 0, 2000));
        }
        return $m[1];
    }

    private static function bankStatusChecked(string $html): bool
    {
        if (!preg_match('/<input type="checkbox" name="bank_status" value="on"( checked)?>/', $html, $m)) {
            self::fail("the profile tab has the box Vis bankstatus i kassekladden\n" . substr($html, 0, 2000));
        }
        return isset($m[1]) && $m[1] !== '';
    }

    public function test_a_login_from_the_admin_list_keeps_vis_bankstatus_i_kassekladden(): void
    {
        self::setAuditor(true);
        $before = $this->page();
        $this->assertFalse(self::bankStatusChecked($before['html']), 'the box starts empty');

        $body = http_build_query(['csrf_token' => self::csrf($before['html']), 'tab' => 'profile', 'text_size' => 'normal', 'theme' => 'light', 'bank_status' => 'on']);
        $this->page($body);

        $this->assertSame(
            [['user_id' => '-1', 'var_value' => '1']],
            self::rows("SELECT user_id, var_value FROM settings WHERE var_grp = 'bank_integration' AND var_name = 'show_status'"),
            'the choice is stored for the revisor login (user id -1), the row the cash journal reads'
        );
        $this->assertTrue(self::bankStatusChecked($this->page()['html']), 'the box is still ticked after Gem');

        $after = $this->page();
        $body = http_build_query(['csrf_token' => self::csrf($after['html']), 'tab' => 'profile', 'text_size' => 'normal', 'theme' => 'light']);
        $this->page($body);
        $this->assertSame(
            [['user_id' => '-1', 'var_value' => '0']],
            self::rows("SELECT user_id, var_value FROM settings WHERE var_grp = 'bank_integration' AND var_name = 'show_status'"),
            'taking the tick away is stored as well'
        );
        $this->assertFalse(self::bankStatusChecked($this->page()['html']), 'the box is empty again');
    }

    public function test_the_ledgers_own_user_keeps_it_under_its_own_id(): void
    {
        self::setAuditor(null);
        $user = self::one("SELECT id FROM brugere WHERE brugernavn = 'chartest'");
        $this->assertNotNull($user, 'the seeded login is a user of the ledger');
        $before = $this->page();
        $this->assertFalse(self::bankStatusChecked($before['html']), 'the box starts empty');

        $body = http_build_query(['csrf_token' => self::csrf($before['html']), 'tab' => 'profile', 'text_size' => 'normal', 'theme' => 'light', 'bank_status' => 'on']);
        $this->page($body);

        $this->assertSame(
            [['user_id' => (string) $user['id'], 'var_value' => '1']],
            self::rows("SELECT user_id, var_value FROM settings WHERE var_grp = 'bank_integration' AND var_name = 'show_status'"),
            'a user of the ledger stores the choice under its own id, not under the revisor id'
        );
        $this->assertTrue(self::bankStatusChecked($this->page()['html']), 'the box is still ticked after Gem');
    }
}
