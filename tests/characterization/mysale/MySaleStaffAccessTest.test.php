<?php
// tests/characterization/mysale/MySaleStaffAccessTest.test.php
//
// Regression test for SST-810 and SST-743: once a customer had set a password
// on Mit salg, staff who clicked the customer in Debitor > Kommission got the
// customer's login form ("Skriv email og adgangskode.") instead of the
// customer's sales. The Kommission list opens the customer's own Mit salg
// page, mysale/mysale.php?id=<hex of id|kontonr@db@host>, and the page asks
// for the password whenever adresser.password is set. The staff bypass
// matched the referer on 'debitor/debitor.php', which a link from
// debitor/debitor_kommission.php, opened on another host, never sends.
//
// Since PR #524 the list adds st=sha256(the staff session id) to the link,
// and the page signs the customer in when that hash matches a logged-in staff
// session (an online row with rights) of the same regnskab. The customer's own
// link, without st, still asks for the password.
//
// The test takes the link from the Kommission list as staff see it, and opens
// it with a session of its own, as the customer's page on another host gets
// no staff cookie. The customer's password is a stored hash: the page only asks
// whether one is set before it compares the typed code against it.
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261210 CL/SS Created (SST-810).

use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/../support/CharacterizationTestCase.php';
require_once __DIR__ . '/../../../mysale/shopLookup.php';

final class MySaleStaffAccessTest extends CharacterizationTestCase
{
    /** The grid's id in debitor/debitor_kommission.php. */
    private const GRID = 'debitor_kommission';

    /** The text of the login form mysale.php shows when it asks for the password. */
    private const ASKS_PASSWORD = 'Skriv email og adgangskode.';

    /** @var array{id:int, kontonr:string} */
    private array $debtor = ['id' => 0, 'kontonr' => ''];

    /** @var list<string> sessions the test opened the page with, whose online rows it removes */
    private array $sessions = [];

    /** @var list<string> online rows the test seeded itself */
    private array $seededOnline = [];

    protected function setUp(): void
    {
        // No e-mail: with one, the password form first records the link in the master's mysale table, whose
        // db column (varchar(20)) is shorter than a test tenant's name. That bookkeeping has no part in who gets in.
        $this->debtor = self::$fx->debtor(['email' => '']);
        // A fresh installation has no adresser.password: Mit salg adds it the first time it is opened.
        self::rows('ALTER TABLE adresser ADD COLUMN IF NOT EXISTS password varchar(50)');
        self::rows(
            "UPDATE adresser SET mysale = '1', password = $1 WHERE id = $2",
            [md5(random_bytes(16)), $this->debtor['id']]
        );
    }

    protected function tearDown(): void
    {
        self::rows('DELETE FROM adresser WHERE id = $1', [$this->debtor['id']]);
        $master = CharacterizationEnv::connect(CharacterizationEnv::masterDb());
        try {
            $ids = '{' . implode(',', array_merge($this->sessions, $this->seededOnline)) . '}';
            CharacterizationEnv::rows($master, 'DELETE FROM online WHERE session_id = ANY($1)', [$ids]);
            CharacterizationEnv::rows($master, 'DELETE FROM mysale WHERE db = $1 AND deb_id = $2', [CharacterizationEnv::testDb(), $this->debtor['id']]);
        } finally {
            pg_close($master);
        }
    }

    public function test_the_kommission_link_opens_the_customers_mit_salg_for_staff(): void
    {
        $link = $this->staffLink();

        $page = $this->openMySale(parse_url($link, PHP_URL_QUERY));

        $this->assertStringNotContainsString(self::ASKS_PASSWORD, $page['html'], 'staff are not asked for the password');
        $this->assertTrue(
            mySaleSignedInAs($page['session'] ?? [], $page['sid'], $this->debtor['id'], CharacterizationEnv::testDb()),
            'the page signed the customer in for the staff session'
        );
    }

    public function test_the_customers_own_link_still_asks_for_the_password(): void
    {
        $page = $this->openMySale('id=' . $this->customerId());

        $this->assertStringContainsString(self::ASKS_PASSWORD, $page['html']);
        $this->assertFalse(mySaleSignedInAs($page['session'] ?? [], $page['sid'], $this->debtor['id'], CharacterizationEnv::testDb()));
    }

    /** @return array<string, array{string}> case => [whose session the st hash is made from] */
    public static function foreignTokens(): array
    {
        return [
            'staff signed in at another regnskab' => ['other regnskab'],
            'a Mit salg customer session' => ['customer'],
            'no session at all' => ['none'],
        ];
    }

    #[DataProvider('foreignTokens')]
    public function test_a_token_that_is_not_staff_of_this_regnskab_still_asks_for_the_password(string $whose): void
    {
        $sid = 'chartest810' . bin2hex(random_bytes(8));
        if ($whose !== 'none') {
            $master = CharacterizationEnv::connect(CharacterizationEnv::masterDb());
            try {
                CharacterizationEnv::rows(
                    $master,
                    'INSERT INTO online (session_id, brugernavn, db, dbuser, rettigheder, regnskabsaar, logtime, revisor)
                     VALUES ($1, $2, $3, $4, $5, $6, $7, false)',
                    $whose === 'customer'
                        ? [$sid, $this->debtor['kontonr'], CharacterizationEnv::testDb(), 'chartest', '0', 0, (string) time()]
                        : [$sid, 'chartest', 'chartest810_other', 'chartest', str_repeat('9', 20), 1, (string) time()]
                );
            } finally {
                pg_close($master);
            }
            $this->seededOnline[] = $sid;
        }

        $page = $this->openMySale('id=' . $this->customerId() . '&st=' . hash('sha256', $sid));

        $this->assertStringContainsString(self::ASKS_PASSWORD, $page['html']);
        $this->assertFalse(mySaleSignedInAs($page['session'] ?? [], $page['sid'], $this->debtor['id'], CharacterizationEnv::testDb()));
    }

    /** The Mit salg link of the customer's row in the Kommission list, as the staff session sees it. */
    private function staffLink(): string
    {
        $query = 'returside=debitor.php&' . http_build_query(['search' => [self::GRID => ['kontonr' => $this->debtor['kontonr']]]]);
        $res = self::runChild('run_debitor_list_page.php', [CharacterizationEnv::sessionId(), 'debitor/debitor_kommission.php', $query]);

        $this->assertSame(1, preg_match("~window\\.open\\('([^']*/mysale/mysale\\.php\\?id=" . $this->customerId() . "[^']*)'~", $res['stdout'], $m), "the customer's row links to Mit salg");
        $this->assertStringEndsWith('&st=' . hash('sha256', CharacterizationEnv::sessionId()), $m[1], 'the link carries the staff token');
        return $m[1];
    }

    /** The ?id= of the customer's Mit salg link: hex of id|kontonr@db@host. */
    private function customerId(): string
    {
        return bin2hex($this->debtor['id'] . '|' . $this->debtor['kontonr'] . '@' . CharacterizationEnv::testDb() . '@localhost');
    }

    /**
     * mysale.php opened with a fresh session, as a browser on the Mit salg host opens the link.
     *
     * @return array{html:string, session:?array, sid:string}
     */
    private function openMySale(string $query): array
    {
        $sid = 'chartest810' . bin2hex(random_bytes(8));
        $this->sessions[] = $sid;
        $res = $this->runChildJson('run_mysale_page.php', [$query, $sid]);
        return ['html' => (string) $res['html'], 'session' => $res['session'], 'sid' => $sid];
    }
}
