<?php
// tests/characterization/rental/MySaleForgotCodeTest.test.php
//
// "Glemt kode" on the Mit salg password form (mysale/mysale.php) looks the
// customer up by the e-mail and customer number the visitor types, before
// anyone is signed in (MB-210). When they match, it writes a temporary code to
// temp/.ht_MyTmpPass and mails a sign-in link to that e-mail.
//
// The lookup put both typed values into the SQL as they came. A customer
// number with a quote in it could change what the lookup matched, so a code
// was issued for the e-mail's customer whatever number was typed, and an
// e-mail with a quote in it broke the query. Both are now escaped; a matching
// e-mail and customer number still get their code, as before.
//
// Driven through the page itself in a child process (run_mysale_page.php),
// POSTed to from the customer's Mit salg link the way the password form posts.
// The page sends with the legacy PHPMailer, which is not in the repository, so
// the run stops where the mail would be sent (the runner skips the test where
// it is installed). The code written to the recovery file, and whether the
// page got as far as the mail, is what is checked.
// The page only takes account database names that end in _<number>, so it
// runs against a copy of a fresh installation named that way
// (support/PublicBookingDatabase.php).
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261214 CL/MMR Created (MB-210).

require_once __DIR__ . '/../support/CharacterizationTestCase.php';
require_once __DIR__ . '/support/PublicBookingDatabase.php';

use PHPUnit\Framework\Attributes\DataProvider;

final class MySaleForgotCodeTest extends CharacterizationTestCase
{
    /** The recovery file mysale.php writes temporary codes to (../temp/.ht_MyTmpPass from mysale/). */
    private const TMP_PASS_FILE = 'temp/.ht_MyTmpPass';

    /** The regnskab the page is opened for. */
    private static string $regnskab = '';

    /**
     * @var array<string, array{id:int, kontonr:string, email:string, link:string}>
     *   'plain' has an ordinary e-mail, 'quoted' one with an apostrophe in it
     */
    private static array $people = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $tenant = PublicBookingDatabase::name('_fc_1');
        PublicBookingDatabase::create(static::class, $tenant);
        self::$regnskab = $tenant; // from here on tearDownAfterClass() drops it, whatever fails below
        $master = CharacterizationEnv::connect(CharacterizationEnv::masterDb());
        try {
            // Registered like the test tenant: the page only opens a regnskab the master knows.
            CharacterizationEnv::rows(
                $master,
                "INSERT INTO regnskab (regnskab, dbhost, dbuser, db, version, sidst, brugerantal, posteringer, lukket, administrator)
                 SELECT 'chartest_forgot_code', dbhost, dbuser, $1, version, sidst, brugerantal, 1000000, '', administrator
                 FROM regnskab WHERE db = $2",
                [$tenant, CharacterizationEnv::testDb()]
            );
            // "Glemt kode" signs the e-mail in with a language; the page adds the column on a customer's first visit.
            CharacterizationEnv::rows($master, 'ALTER TABLE online ADD COLUMN IF NOT EXISTS sprog varchar(10)');
        } finally {
            pg_close($master);
        }

        $conn = CharacterizationEnv::connect($tenant);
        try {
            $fx = new Fixtures($conn, self::$regnaar);
            foreach (['plain' => 'glemt.chartest@example.invalid', 'quoted' => "o'glemt.chartest@example.invalid"] as $who => $email) {
                $debtor = $fx->debtor(['firmanavn' => 'Glemt ' . $who, 'email' => $email]);
                // the Mit salg link: hex of id|kontonr@db@host
                $link = bin2hex($debtor['id'] . '|' . $debtor['kontonr'] . '@' . $tenant . '@localhost');
                self::$people[$who] = ['id' => $debtor['id'], 'kontonr' => $debtor['kontonr'], 'email' => $email, 'link' => $link];
            }
        } finally {
            pg_close($conn);
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$regnskab !== '') {
            PublicBookingDatabase::drop(self::$regnskab); // with its regnskab row
            self::$regnskab = '';
        }
        parent::tearDownAfterClass();
    }

    /**
     * Posts "Glemt kode" from $who's Mit salg link with the e-mail and customer number typed.
     *
     * @return array{html:string, rows:list<list<string>>, mail:bool} what the page printed, the rows it added to the
     *   recovery file, and whether it went on to send the mail (stopped by the runner before it left)
     */
    private function forgotCode(string $who, string $email, string $customerNumber): array
    {
        $file = CharacterizationEnv::repoRoot() . '/' . self::TMP_PASS_FILE;
        $this->assertDirectoryIsWritable(dirname($file), 'the stack has no temp/ directory for the recovery file');
        $before = is_file($file) ? file_get_contents($file) : null;
        try {
            $body = http_build_query(['email' => $email, 'pw' => $customerNumber, 'resetPW' => 'Glemt kode']);
            $res = $this->runChildJson('run_mysale_page.php', [
                'id=' . self::$people[$who]['link'], 'chartest' . bin2hex(random_bytes(12)), 'mysale.php', $body,
            ]);
            if (isset($res['skip'])) {
                $this->markTestSkipped($res['skip']);
            }
            $after = is_file($file) ? (string) file_get_contents($file) : '';
        } finally {
            if ($before === null) {
                if (is_file($file)) {
                    unlink($file);
                }
            } else {
                file_put_contents($file, $before);
            }
        }
        $added = substr($after, strlen((string) $before));
        $rows = [];
        foreach (array_filter(explode("\n", $added)) as $line) {
            $rows[] = explode(chr(9), $line);
        }
        return ['html' => (string) $res['html'], 'rows' => $rows, 'mail' => $res['mail_stop'] === true];
    }

    /**
     * The customer's own e-mail and customer number; the e-mail typed in capitals for 'plain'.
     *
     * @return array<string, array{string, bool}>
     */
    public static function owners(): array
    {
        return [
            'an ordinary e-mail, typed in capitals' => ['plain', true],
            'an e-mail with an apostrophe in it'    => ['quoted', false],
        ];
    }

    #[DataProvider('owners')]
    public function test_the_customers_own_e_mail_and_number_get_a_temporary_code(string $who, bool $capitals): void
    {
        $person = self::$people[$who];

        $res = $this->forgotCode($who, $capitals ? strtoupper($person['email']) : $person['email'], $person['kontonr']);

        $this->assertCount(1, $res['rows'], 'one temporary code is issued: ' . $res['html']);
        [$email, $code, $db, $kontonr] = $res['rows'][0];
        $this->assertSame($person['email'], $email, 'the code is for the e-mail, in lower case');
        $this->assertSame(8, strlen($code), 'an eight-character code');
        $this->assertSame(self::$regnskab, $db, "the customer's regnskab");
        $this->assertSame($person['kontonr'], $kontonr, "the customer's number");
        $this->assertTrue($res['mail'], 'the page goes on to mail the sign-in link');
    }

    /**
     * Customer numbers that are not the customer's.
     *
     * @return array<string, array{string}>
     */
    public static function otherNumbers(): array
    {
        return [
            'another number'                                         => ['1'],
            'a quote that ends the text and adds a condition always true' => ["x' or '1'='1"],
            'the right number followed by a quote'                   => ["<kontonr>'"],
        ];
    }

    #[DataProvider('otherNumbers')]
    public function test_a_number_that_is_not_the_customers_gets_no_code(string $customerNumber): void
    {
        $person = self::$people['plain'];

        $res = $this->forgotCode('plain', $person['email'], str_replace('<kontonr>', $person['kontonr'], $customerNumber));

        $this->assertSame([], $res['rows'], 'no temporary code is issued: ' . $res['html']);
        $this->assertFalse($res['mail'], 'no mail is sent');
        $this->assertStringContainsString('matcher ikke konto', $res['html'], 'the page says the e-mail and number do not match');
    }
}
