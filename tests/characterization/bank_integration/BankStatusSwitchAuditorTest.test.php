<?php
// tests/characterization/bank_integration/BankStatusSwitchAuditorTest.test.php
//
// Indstillinger » Diverse » Bankforbindelse: the last switch, Vis bankstatus i kassekladden (kun for dig), is the user's
// own (settings bank_integration/show_status) and decides whether the cash journal shows «Bank: ...». A ledger opened
// from the admin list of ledgers (admin/aaben_regnskab.php, a revisor/administrator login) has user id -1
// (includes/online.php). bankIntegrationSave() only stored the switch for an id above 0 and the journal only read it for
// one, so for that login Gem stored nothing, the box was empty again, and the journal showed no bank status (SST-1102).
// The switch is now stored and read under -1 for that login, as Personlige indstillinger stores it.
//
// Enable Banking is set up for the test through the environment (a key file outside the installation); nothing is sent
// to a bank: the page only reads its configuration.
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261217 CL/MMR SST-1102 Created.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class BankStatusSwitchAuditorTest extends CharacterizationTestCase
{
    private const RUNNER = 'run_diverse_page.php';
    private const QUERY = 'sektion=bank_integration';

    private static string $keyFile = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        // The configuration only needs a readable key file outside the installation (ebConfig()); the child runners inherit the environment.
        self::$keyFile = tempnam(sys_get_temp_dir(), 'sst1102-eb-key-');
        file_put_contents(self::$keyFile, "not a key: the settings page never signs anything\n");
        putenv('SALDI_ENABLEBANKING_APP_ID=fixture-application');
        putenv('SALDI_ENABLEBANKING_KEY_PATH=' . self::$keyFile);
        putenv('SALDI_ENABLEBANKING_REDIRECT_URL=https://example.invalid/callback');
        putenv('SALDI_ENABLEBANKING_ENV=SANDBOX');
        putenv('SALDI_EB_TEST_DB=' . CharacterizationEnv::testDb());
        $schema = CharacterizationEnv::runChild(__DIR__ . '/support/run_ensure_schema.php');
        if (!str_contains($schema['stdout'], '"ready":true')) {
            self::fail("the Enable Banking tables are created\nstdout: {$schema['stdout']}\nstderr: {$schema['stderr']}");
        }
        // The company switch is on: only then does the page offer the personal switch.
        self::rows("DELETE FROM settings WHERE var_grp = 'enable_banking' AND var_name = 'enabled'");
        self::rows("INSERT INTO settings (var_grp, var_name, var_value, var_description, user_id) VALUES ('enable_banking', 'enabled', 'on', 'chartest', 0)");
    }

    public static function tearDownAfterClass(): void
    {
        foreach (['SALDI_ENABLEBANKING_APP_ID', 'SALDI_ENABLEBANKING_KEY_PATH', 'SALDI_ENABLEBANKING_REDIRECT_URL', 'SALDI_ENABLEBANKING_ENV', 'SALDI_EB_TEST_DB'] as $name) {
            putenv($name);
        }
        if (self::$keyFile !== '') {
            @unlink(self::$keyFile);
        }
        parent::tearDownAfterClass();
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
        return $this->runChildJson(self::RUNNER, [self::QUERY, $body, CharacterizationEnv::sessionId()]);
    }

    private static function csrf(string $html): string
    {
        if (!preg_match("/name='eb_csrf' value='([0-9a-f]+)'/", $html, $m)) {
            self::fail("the Bankforbindelse form carries a CSRF token\n" . substr($html, 0, 3000));
        }
        return $m[1];
    }

    private static function switchTicked(string $html): bool
    {
        if (!preg_match("/<input type='checkbox' name='eb_show_status' value='1'( checked)?>/", $html, $m)) {
            self::fail("the section has the switch Vis bankstatus i kassekladden\n" . substr($html, (int) strpos($html, "<div class='switches'>"), 1500));
        }
        return isset($m[1]) && $m[1] !== '';
    }

    private function iconWanted(int $userId): bool
    {
        return (bool) $this->runChildJson('../bank_integration/support/run_status_icon_wanted.php', [$userId])['wanted'];
    }

    /** @return list<array{user_id:string, var_value:string}> */
    private static function stored(): array
    {
        return self::rows("SELECT user_id, var_value FROM settings WHERE var_grp = 'bank_integration' AND var_name = 'show_status' ORDER BY id");
    }

    /** The form as the browser posts it: the company switch is in it for a user with the Indstillinger right. */
    private static function body(string $html, bool $ticked): string
    {
        $post = ['eb_db' => CharacterizationEnv::testDb(), 'eb_csrf' => self::csrf($html), 'eb_enabled_form' => '1', 'eb_enabled' => '1', 'eb_show_status_form' => '1'];
        if ($ticked) {
            $post['eb_show_status'] = '1';
        }
        return http_build_query($post);
    }

    public function test_a_login_from_the_admin_list_keeps_vis_bankstatus_i_kassekladden(): void
    {
        self::setAuditor(true);
        $before = $this->page();
        $this->assertFalse(self::switchTicked($before['html']), 'the switch starts off');
        $this->assertFalse($this->iconWanted(-1), 'and the cash journal shows no bank status');

        $this->page(self::body($before['html'], true));

        $this->assertSame([['user_id' => '-1', 'var_value' => '1']], self::stored(), 'the switch is stored for the revisor login (user id -1)');
        $this->assertTrue(self::switchTicked($this->page()['html']), 'the switch is still on after Gem');
        $this->assertTrue($this->iconWanted(-1), 'the cash journal shows the bank status for that login');
        $this->assertFalse($this->iconWanted(0), 'a session without a user (id 0) still never shows it');

        $this->page(self::body($this->page()['html'], false));
        $this->assertSame([['user_id' => '-1', 'var_value' => '0']], self::stored(), 'switching it off is stored as well');
        $this->assertFalse($this->iconWanted(-1), 'and the cash journal no longer shows it');
    }

    public function test_the_ledgers_own_user_keeps_it_under_its_own_id(): void
    {
        self::setAuditor(null);
        $user = self::one("SELECT id FROM brugere WHERE brugernavn = 'chartest'");
        $this->assertNotNull($user, 'the seeded login is a user of the ledger');
        $before = $this->page();
        $this->assertFalse(self::switchTicked($before['html']), 'the switch starts off');

        $this->page(self::body($before['html'], true));

        $this->assertSame([['user_id' => (string) $user['id'], 'var_value' => '1']], self::stored(), 'a user of the ledger stores the switch under its own id');
        $this->assertTrue(self::switchTicked($this->page()['html']), 'the switch is still on after Gem');
        $this->assertTrue($this->iconWanted((int) $user['id']), 'the cash journal shows the bank status for that user');
        $this->assertFalse($this->iconWanted(-1), 'and not for a revisor login, which has its own switch');
    }
}
