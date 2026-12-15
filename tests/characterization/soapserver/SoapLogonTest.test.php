<?php
// tests/characterization/soapserver/SoapLogonTest.test.php
//
// MB-232: the SOAP logon (soapserver/logon.php) takes "<regnskab>\t<brugernavn>\t<password>"
// from the client. The account and the user name went into the SQL as they came, so a
// quote in either ended the request with a database error. The session row (online) was
// written with the user name before the password was checked, and the row was not removed
// again when the password was wrong: the delete ran after the switch to the company
// database, where the online table is not.
//
// Pins: a right password logs on as before ("0\t<session id>", the session row carries the
// user's rights and fiscal year); a wrong password, an unknown user, or an account or user
// name with a quote answers with the usual error text, raises no database error and leaves
// no session row; a user whose name has an apostrophe logs on with the right password.
//
// Runs against the class's own test database through support/run_soap_logon.php and skips
// cleanly when the database stack is not reachable.
//
// History:
// 20261215 CL/MMR MB-232 Created.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';
require_once __DIR__ . '/../../TestCredentials.php';

final class SoapLogonTest extends CharacterizationTestCase
{
    private const USER = 'soaptest';
    private const APOSTROPHE_USER = "soap'test";
    private const RIGHTS = '11111111111111111111';

    /** @var resource|\PgSql\Connection|null The master database, where the session rows are. */
    private static $master = null;

    /** @var list<string> Session ids this class used; their rows are removed in tearDownAfterClass(). */
    private static array $sessionIds = [];

    /** @var list<int> brugere rows this class created. */
    private static array $users = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$master = CharacterizationEnv::connect(CharacterizationEnv::masterDb());
        $password = md5(TestCredentials::password('soap_logon'));
        foreach ([self::USER, self::APOSTROPHE_USER] as $name) {
            $row = self::one(
                'INSERT INTO brugere (brugernavn, kode, rettigheder, regnskabsaar) VALUES ($1, $2, $3, $4) RETURNING id',
                [$name, $password, self::RIGHTS, self::$regnaar]
            );
            self::$users[] = (int) $row['id'];
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$master) {
            foreach (self::$sessionIds as $sid) {
                CharacterizationEnv::rows(self::$master, 'DELETE FROM online WHERE session_id = $1', [$sid]);
            }
            pg_close(self::$master);
            self::$master = null;
        }
        foreach (self::$users as $id) {
            self::rows('DELETE FROM brugere WHERE id = $1', [$id]);
        }
        self::$users = [];
        self::$sessionIds = [];
        if (isset(self::$tenant) && self::$tenant) {
            // the line a right password writes to the checkout's temp folder, named after this class's own database
            $log = CharacterizationEnv::repoRoot() . '/temp/.ht_' . CharacterizationEnv::testDb() . '.log';
            if (is_file($log)) {
                unlink($log);
            }
        }
        parent::tearDownAfterClass();
    }

    /** The account name the test database is registered under in the master's regnskab table. */
    private static function account(): string
    {
        return 'test_' . CharacterizationEnv::testDb();
    }

    /**
     * Call logon() in a child process with a fresh session id.
     *
     * @return array{sid: string, returned: ?string, output: string, warnings: list<string>}
     */
    private function logon(string $regnskab, string $brugernavn, string $password): array
    {
        $sid = 'mb232' . bin2hex(random_bytes(10));
        self::$sessionIds[] = $sid;
        $json = $this->runChildJson('run_soap_logon.php', [$sid, json_encode([$regnskab, $brugernavn, $password])]);
        $json['sid'] = $sid;
        return $json;
    }

    /** @return list<array<string, ?string>> The master's session rows for a session id. */
    private static function sessionRows(string $sid): array
    {
        return CharacterizationEnv::rows(
            self::$master,
            'SELECT brugernavn, db, rettigheder, regnskabsaar FROM online WHERE session_id = $1',
            [$sid]
        );
    }

    /** What the child raised on the way, for the failure message of an unexpected answer. */
    private static function why(array $result): string
    {
        $raised = array_values(array_filter($result['warnings'], static fn(string $w): bool => !str_contains($w, 'deprecated')));
        return "\nraised: " . implode("\n", $raised) . "\nprinted: " . substr(strip_tags($result['output']), 0, 300);
    }

    /** No database error was raised or shown on the way. */
    private function assertNoDatabaseError(array $result): void
    {
        $text = implode("\n", $result['warnings']) . "\n" . $result['output'];
        $this->assertDoesNotMatchRegularExpression('/syntax error|unterminated|Query failed|pg_query/i', $text,
            'no database error: ' . $text);
    }

    public function testTheRightPasswordLogsOnAsBefore(): void
    {
        $result = $this->logon(self::account(), self::USER, TestCredentials::password('soap_logon'));

        $this->assertSame('0' . chr(9) . $result['sid'], $result['returned'], 'the answer is 0, tab, the session id' . self::why($result));
        $this->assertNoDatabaseError($result);
        $rows = self::sessionRows($result['sid']);
        $this->assertCount(1, $rows, 'one session row');
        $this->assertSame(self::USER, $rows[0]['brugernavn']);
        $this->assertSame(CharacterizationEnv::testDb(), trim((string) $rows[0]['db']));
        $this->assertSame(self::RIGHTS, trim((string) $rows[0]['rettigheder']), 'the user\'s rights are on the session');
        $this->assertSame((string) self::$regnaar, trim((string) $rows[0]['regnskabsaar']), 'and the fiscal year');
    }

    public function testAUserNameWithAnApostropheLogsOn(): void
    {
        $result = $this->logon(self::account(), self::APOSTROPHE_USER, TestCredentials::password('soap_logon'));

        $this->assertSame('0' . chr(9) . $result['sid'], $result['returned'], self::why($result));
        $this->assertNoDatabaseError($result);
        $rows = self::sessionRows($result['sid']);
        $this->assertCount(1, $rows);
        $this->assertSame(self::APOSTROPHE_USER, $rows[0]['brugernavn'], 'the name is stored as typed');
    }

    public function testAWrongPasswordLeavesNoSessionRow(): void
    {
        $result = $this->logon(self::account(), self::USER, 'not-the-password');

        $this->assertSame([], self::sessionRows($result['sid']), 'no session row is left');
        $this->assertSame('1' . chr(9) . 'Username or password error', $result['returned'], self::why($result));
        $this->assertNoDatabaseError($result);
    }

    public function testAnUnknownUserNameWithAQuoteLeavesNoSessionRow(): void
    {
        $result = $this->logon(self::account(), "nobody'here", TestCredentials::password('soap_logon'));

        $this->assertSame([], self::sessionRows($result['sid']), 'no session row is left');
        $this->assertSame('1' . chr(9) . 'Username or password error', $result['returned'], self::why($result));
        $this->assertNoDatabaseError($result);
    }

    public function testAnAccountNameWithAQuoteIsAnUnknownAccount(): void
    {
        $result = $this->logon("no'such account", self::USER, TestCredentials::password('soap_logon'));

        $this->assertSame('1' . chr(9) . 'Unknown finacial report', $result['returned'], self::why($result));
        $this->assertNoDatabaseError($result);
        $this->assertSame([], self::sessionRows($result['sid']), 'no session row');
    }

    public function testAnUnknownAccountIsAnUnknownAccount(): void
    {
        $result = $this->logon('no such account', self::USER, TestCredentials::password('soap_logon'));

        $this->assertSame('1' . chr(9) . 'Unknown finacial report', $result['returned'], self::why($result));
        $this->assertNoDatabaseError($result);
        $this->assertSame([], self::sessionRows($result['sid']));
    }
}
