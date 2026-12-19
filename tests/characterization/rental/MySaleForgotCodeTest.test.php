<?php
// tests/characterization/rental/MySaleForgotCodeTest.test.php
//
// "Glemt kode" on the Mit salg password form (mysale/mysale.php) looks the
// customer up by the e-mail and customer number the visitor types, before
// anyone is signed in (MB-210). When they match, it writes a temporary code to
// temp/.ht_MyTmpPass and mails a sign-in link to that e-mail.
//
// The lookup put both typed values into the SQL as they came, so an e-mail or
// a customer number with an apostrophe in it broke the query, and a quote in
// the typed number became part of the SQL instead of being compared as text.
// Both are now escaped: a matching e-mail and customer number get their code,
// also with an apostrophe in the e-mail, and anything else gets none. A
// customer number the sign-in refuses (not numeric, e.g. with an apostrophe or
// letters in it) gets no code either, as its link could not sign in. The ordinary
// sign-in on the same form (right and wrong password) is checked too, as it
// passes the regnskab check the change escapes.
//
// Driven through the page itself in a child process (run_mysale_page.php),
// POSTed to from the customer's Mit salg link the way the password form posts.
// The page runs in a private copy of the checkout with its own temp/, so the
// recovery file it writes is this run's alone (CHARTEST_MYSALE_CWD).
// The runner loads a stand-in for the legacy PHPMailer that records the mail
// and sends nothing, and the page carries on as after a real mail. Checked are
// the code written to the recovery file, the mail with its sign-in link, that
// the visitor's row in the master's online table is removed again, and that
// the run raises no PHP diagnostic in mysale.php or the SQL helpers.
// The page only takes account database names that end in _<number>, so it
// runs against a copy of a fresh installation named that way
// (support/PublicBookingDatabase.php).
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261214 CL/MMR Created (MB-210).
// 20261215 CL/MMR MB-210 review: a customer number that is not numeric gets no code, and teardown removes the regnskab's Mit salg links in the master.
// 20261216 CL/MMR MB-210 review 2: the page's popups are valid JavaScript strings with the text expected, also for an e-mail with an apostrophe.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';
require_once __DIR__ . '/support/PublicBookingDatabase.php';
require_once __DIR__ . '/../../../includes/std_func.php'; // saldikrypt(), as the page stores a customer's password
require_once __DIR__ . '/../../../mysale/shopLookup.php'; // mySaleSignedInAs(), what the page's sign-in leaves in the session
require_once __DIR__ . '/../../TestCredentials.php';

use PHPUnit\Framework\Attributes\DataProvider;

final class MySaleForgotCodeTest extends CharacterizationTestCase
{
    /** The recovery file mysale.php writes temporary codes to (../temp/.ht_MyTmpPass from the directory it runs in). */
    private const TMP_PASS_FILE = 'temp/.ht_MyTmpPass';

    /**
     * This class's private copy of the checkout the page runs in (CHARTEST_MYSALE_CWD is its mysale/): every entry of
     * the checkout is a symlink, except temp/, which is its own, and mysale/, a directory of symlinks to the page's
     * files. So the recovery file the page writes is this run's alone, and the checkout's is never read or changed.
     */
    private static string $tree = '';

    /** The regnskab the page is opened for. */
    private static string $regnskab = '';

    /**
     * @var array<string, array{id:int, kontonr:string, email:string, link:string}>
     *   'plain' has an ordinary e-mail, 'quoted' one with an apostrophe in it, 'quotedNumber' and 'letterNumber' a
     *   customer number that is not numeric (an apostrophe, letters), 'withPassword' a Mit salg password (TestCredentials::password('mysale'), random per run)
     */
    private static array $people = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $tenant = PublicBookingDatabase::name('_fc_1');
        PublicBookingDatabase::create(static::class, $tenant);
        self::$regnskab = $tenant; // from here on tearDownAfterClass() drops it, whatever fails below
        self::$tree = self::privateTree();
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
            $emails = [
                'plain' => 'glemt.chartest@example.invalid', 'quoted' => "o'glemt.chartest@example.invalid",
                'quotedNumber' => 'tal.chartest@example.invalid', 'letterNumber' => 'bogstav.chartest@example.invalid',
                'withPassword' => 'kode.chartest@example.invalid',
            ];
            $numbers = ['quotedNumber' => "77'01", 'letterNumber' => 'AB77'];
            foreach ($emails as $who => $email) {
                $debtor = $fx->debtor(['firmanavn' => 'Glemt ' . $who, 'email' => $email] + (isset($numbers[$who]) ? ['kontonr' => $numbers[$who]] : []));
                // the Mit salg link: hex of id|kontonr@db@host
                $link = bin2hex($debtor['id'] . '|' . $debtor['kontonr'] . '@' . $tenant . '@localhost');
                self::$people[$who] = ['id' => $debtor['id'], 'kontonr' => $debtor['kontonr'], 'email' => $email, 'link' => $link];
            }
            // the page adds the column on the first visit to the password form, and stores saldikrypt(id, password)
            CharacterizationEnv::rows($conn, 'ALTER TABLE adresser ADD COLUMN IF NOT EXISTS password varchar(50)');
            $id = self::$people['withPassword']['id'];
            CharacterizationEnv::rows($conn, 'UPDATE adresser SET password = $1 WHERE id = $2', [saldikrypt($id, TestCredentials::password('mysale')), $id]);
        } finally {
            pg_close($conn);
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$tree !== '') {
            self::removeTree(self::$tree);
            self::$tree = '';
        }
        if (self::$regnskab !== '') {
            // the password form records the customer's Mit salg link in the master's mysale table; only this regnskab's
            $master = CharacterizationEnv::connect(CharacterizationEnv::masterDb());
            try {
                CharacterizationEnv::rows($master, 'DELETE FROM mysale WHERE db = $1', [self::$regnskab]);
            } finally {
                pg_close($master);
            }
            PublicBookingDatabase::drop(self::$regnskab); // with its regnskab row
            self::$regnskab = '';
        }
        parent::tearDownAfterClass();
    }

    /**
     * Makes this class's private copy of the checkout in the system temp directory (see $tree).
     *
     * @return string the copy's root
     */
    private static function privateTree(): string
    {
        $repo = CharacterizationEnv::repoRoot();
        $tree = sys_get_temp_dir() . '/chartest-mysale-' . bin2hex(random_bytes(8));
        if (!mkdir($tree . '/temp', 0700, true) || !mkdir($tree . '/mysale', 0700)) {
            throw new RuntimeException('could not make ' . $tree);
        }
        foreach (scandir($repo) as $entry) {
            if (!in_array($entry, ['.', '..', 'temp', 'mysale'], true) && !symlink($repo . '/' . $entry, $tree . '/' . $entry)) {
                throw new RuntimeException('could not link ' . $entry);
            }
        }
        foreach (scandir($repo . '/mysale') as $entry) {
            if (!in_array($entry, ['.', '..'], true) && !symlink($repo . '/mysale/' . $entry, $tree . '/mysale/' . $entry)) {
                throw new RuntimeException('could not link mysale/' . $entry);
            }
        }
        return $tree;
    }

    /**
     * Removes the private copy: its symlinks themselves (never what they point to) and its own files and directories.
     *
     * @param string $path the copy's root, or an entry in it
     * @return void
     */
    private static function removeTree(string $path): void
    {
        if (is_link($path) || !is_dir($path)) {
            unlink($path);
            return;
        }
        foreach (scandir($path) as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                self::removeTree($path . '/' . $entry);
            }
        }
        rmdir($path);
    }

    /**
     * Posts "Glemt kode" with the e-mail and customer number typed.
     *
     * @return array{html:string, rows:list<list<string>>, mails:list<array{to:list<string>, subject:string, body:string}>,
     *   mail_stop:bool, diagnostics:list<string>, online:int}
     *   what the page printed, the rows it added to the recovery file, the mails it sent (to the runner's stand-in),
     *   whether it stopped at loading PHPMailer itself, the PHP diagnostics of the run, and how many rows of the
     *   visitor's session are left in the master's online table
     */
    private function forgotCode(string $email, string $customerNumber): array
    {
        // From the 'plain' customer's link: the link only picks the regnskab (and must hold a numeric customer number);
        // the customer is looked up by the e-mail and number typed.
        return $this->postForm('plain', ['email' => $email, 'pw' => $customerNumber, 'resetPW' => 'Glemt kode']);
    }

    /**
     * Posts the password form from $who's Mit salg link with the fields given, as the browser sends them.
     *
     * @param array<string, string> $fields the form's fields: email, pw and the button pressed (ok or resetPW)
     * @return array{html:string, rows:list<list<string>>, mails:list<array{to:list<string>, subject:string, body:string}>,
     *   mail_stop:bool, diagnostics:list<string>, online:int, session:array<string, mixed>, sid:string}
     *   as forgotCode(), and the session the page left and its id
     */
    private function postForm(string $who, array $fields): array
    {
        $file = self::$tree . '/' . self::TMP_PASS_FILE; // this run's own; nothing else writes it
        $before = is_file($file) ? (string) file_get_contents($file) : '';
        $sid = 'chartest' . bin2hex(random_bytes(12));
        putenv('CHARTEST_MYSALE_CWD=' . self::$tree . '/mysale');
        try {
            $body = http_build_query($fields);
            $res = $this->runChildJson('run_mysale_page.php', ['id=' . self::$people[$who]['link'], $sid, 'mysale.php', $body]);
        } finally {
            putenv('CHARTEST_MYSALE_CWD');
        }
        $after = is_file($file) ? (string) file_get_contents($file) : '';
        $master = CharacterizationEnv::connect(CharacterizationEnv::masterDb());
        try {
            $online = (int) CharacterizationEnv::one($master, 'SELECT count(*) AS n FROM online WHERE session_id = $1', [$sid])['n'];
            CharacterizationEnv::rows($master, 'DELETE FROM online WHERE session_id = $1', [$sid]);
        } finally {
            pg_close($master);
        }
        $added = substr($after, strlen($before));
        $rows = [];
        foreach (array_filter(explode("\n", $added)) as $line) {
            $rows[] = explode(chr(9), $line);
        }
        return [
            'html' => (string) $res['html'], 'rows' => $rows, 'mails' => $res['mails'] ?? [], 'mail_stop' => ($res['mail_stop'] ?? false) === true,
            'diagnostics' => $res['diagnostics'] ?? [], 'online' => $online,
            'session' => is_array($res['session'] ?? null) ? $res['session'] : [], 'sid' => $sid,
        ];
    }

    /**
     * Fails unless every popup the page printed (<script>alert(...)</script>) is a valid JavaScript string literal, and
     * one of them says $text. A popup with an unescaped apostrophe in a quoted string is a script error in the browser.
     *
     * @param string $html what the page printed
     * @param string $text the popup's text as the visitor should see it
     * @return void
     */
    private function assertPopup(string $html, string $text): void
    {
        preg_match_all("~<script type='text/javascript'>alert\\((.*?)\\);</script>~s", $html, $m);
        $texts = [];
        foreach ($m[1] as $literal) {
            // one JavaScript string literal, single- or double-quoted, with every quote of its own kind escaped
            $valid = preg_match('~^(\'(?:[^\'\\\\\\n]|\\\\.)*\'|"(?:[^"\\\\\\n]|\\\\.)*")$~s', $literal) === 1;
            $this->assertTrue($valid, 'a popup that is not one valid string literal: alert(' . $literal . ')');
            $texts[] = $literal[0] === '"' ? json_decode($literal) : stripcslashes(substr($literal, 1, -1));
        }
        $this->assertContains($text, $texts, 'the popup');
    }

    /**
     * Fails on a PHP diagnostic raised in mysale.php, and on any deprecation (db_escape_string() given null was one).
     * The stack's db_modify() raises a warning of its own when the regnskab has no audit_log table (tbl_exists() in
     * includes/db_query.php); that one is not the page's and is left out.
     *
     * @param list<string> $diagnostics as the runner reports them, "<type> <message> at <file>:<line>"
     * @return void
     */
    private function assertNoRecoveryDiagnostics(array $diagnostics): void
    {
        $ours = array_values(array_filter($diagnostics, static fn(string $d): bool
            => str_starts_with($d, E_DEPRECATED . ' ') || preg_match('~/mysale/mysale\.php:\d+$~', $d) === 1));
        $this->assertSame([], $ours, 'PHP diagnostics from mysale.php, or deprecations: ' . implode('; ', $diagnostics));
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

        $res = $this->forgotCode($capitals ? strtoupper($person['email']) : $person['email'], $person['kontonr']);

        $this->assertCount(1, $res['rows'], 'one temporary code is issued: ' . $res['html']);
        [$email, $code, $db, $kontonr] = $res['rows'][0];
        $this->assertSame($person['email'], $email, 'the code is for the e-mail, in lower case');
        $this->assertSame(8, strlen($code), 'an eight-character code');
        $this->assertSame(self::$regnskab, $db, "the customer's regnskab");
        $this->assertSame($person['kontonr'], $kontonr, "the customer's number");
        $this->assertFalse($res['mail_stop'], 'the page sends with the PHPMailer it finds loaded');
        $this->assertCount(1, $res['mails'], 'one mail');
        $this->assertSame([$person['email']], $res['mails'][0]['to'], 'to the e-mail');
        $this->assertStringContainsString('?tmpcode=' . bin2hex($person['email'] . '|' . $code), $res['mails'][0]['body'], 'with the sign-in link for the code');
        $this->assertSame(0, $res['online'], "the visitor's row in the online table is removed again after the mail");
        $this->assertNoRecoveryDiagnostics($res['diagnostics']);
        $this->assertPopup($res['html'], 'Mail sent to ' . $person['email'] . ', kundenr. ' . $person['kontonr']);
    }

    /**
     * Customer numbers that are not the customer's.
     *
     * @return array<string, array{string}>
     */
    public static function otherNumbers(): array
    {
        return [
            'another number'                       => ['1'],
            'the right number followed by a quote' => ["<kontonr>'"],
        ];
    }

    #[DataProvider('otherNumbers')]
    public function test_a_number_that_is_not_the_customers_gets_no_code(string $customerNumber): void
    {
        $person = self::$people['plain'];

        $res = $this->forgotCode($person['email'], str_replace('<kontonr>', $person['kontonr'], $customerNumber));

        $this->assertSame([], $res['rows'], 'no temporary code is issued: ' . $res['html']);
        $this->assertSame([], $res['mails'], 'no mail is sent');
        $this->assertFalse($res['mail_stop'], 'the page did not get as far as the mail');
        $this->assertSame(0, $res['online'], "the visitor's row in the online table is removed again");
        $this->assertNoRecoveryDiagnostics($res['diagnostics']);
        $this->assertStringContainsString('matcher ikke konto', $res['html'], 'the page says the e-mail and number do not match');
    }

    public function test_an_e_mail_with_an_apostrophe_and_another_number_gets_a_valid_no_match_popup(): void
    {
        $person = self::$people['quoted'];

        $res = $this->forgotCode($person['email'], '1');

        $this->assertSame([], $res['rows'], 'no temporary code is issued: ' . $res['html']);
        $this->assertSame([], $res['mails'], 'no mail is sent');
        $this->assertNoRecoveryDiagnostics($res['diagnostics']);
        $this->assertPopup($res['html'], $person['email'] . ' matcher ikke konto 1');
    }

    /**
     * Customers whose number the sign-in refuses (mysale.php accepts only a numeric number in a link).
     *
     * @return array<string, array{string}>
     */
    public static function refusedNumbers(): array
    {
        return [
            'a customer number with an apostrophe in it' => ['quotedNumber'],
            'a customer number with letters in it'       => ['letterNumber'],
        ];
    }

    #[DataProvider('refusedNumbers')]
    public function test_a_customer_number_the_sign_in_refuses_gets_no_code(string $who): void
    {
        $person = self::$people[$who];

        $res = $this->forgotCode($person['email'], $person['kontonr']);

        $this->assertSame([], $res['rows'], 'no temporary code is issued: ' . $res['html']);
        $this->assertSame([], $res['mails'], 'no mail is sent');
        $this->assertFalse($res['mail_stop'], 'the page did not get as far as the mail');
        $this->assertSame(0, $res['online'], "the visitor's row in the online table is removed again");
        $this->assertNoRecoveryDiagnostics($res['diagnostics']);
        $this->assertStringContainsString('matcher ikke konto', $res['html'], 'the page says the e-mail and number do not match');
    }

    public function test_the_password_form_signs_the_customer_in_with_the_right_password(): void
    {
        $person = self::$people['withPassword'];

        $res = $this->postForm('withPassword', ['email' => $person['email'], 'pw' => TestCredentials::password('mysale'), 'ok' => 'OK']);

        $this->assertTrue(mySaleSignedInAs($res['session'], $res['sid'], $person['id'], self::$regnskab), 'signed in as the customer of this regnskab: ' . json_encode($res['session']));
        $this->assertStringContainsString("URL='mysale.php?id=" . $person['link'] . "'", $res['html'], 'and sent on to Mit salg');
        $this->assertSame([], $res['rows'], 'no temporary code');
        $this->assertSame([], $res['mails'], 'no mail');
        $this->assertNoRecoveryDiagnostics($res['diagnostics']);
    }

    public function test_the_password_form_does_not_sign_in_with_a_wrong_password(): void
    {
        $person = self::$people['withPassword'];

        $res = $this->postForm('withPassword', ['email' => $person['email'], 'pw' => TestCredentials::password('mysale') . 'x', 'ok' => 'OK']);

        $this->assertFalse(mySaleSignedInAs($res['session'], $res['sid'], $person['id'], self::$regnskab), 'not signed in');
        $this->assertStringContainsString("name = 'resetPW'", $res['html'], 'the password form is shown again');
        $this->assertNoRecoveryDiagnostics($res['diagnostics']);
    }
}
