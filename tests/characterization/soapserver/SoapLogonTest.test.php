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
// Review (PR #1354): the SOAP logon refuses what the web and REST logins refuse, before the
// session row is written and with an error answer instead of HTML: a closed account
// (regnskab.lukket), a closed user (brugere.status false) and a client address outside the
// user's IP limit (brugere.ip_address). A password stored with saldikrypt() logs on, as there.
//
// Runs against the class's own test database through support/run_soap_logon.php and skips
// cleanly when the database stack is not reachable.
//
// History:
// 20261215 CL/MMR MB-232 Created.
// 20261216 CL/MMR MB-232 Review: closed account, closed user, IP limit and saldikrypt() password.
//                 No null engine warnings from includes/db_query.php on the way.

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
            // the line a right password writes to the checkout's temp folder, named after this class's own database:
            // temp/.ht_<db>.log, or temp/<db>/.ht_<db>.log where the line goes through includes/applicationLog.php
            $db = CharacterizationEnv::testDb();
            foreach (['/temp/.ht_' . $db . '.log', '/temp/' . $db . '/.ht_' . $db . '.log'] as $file) {
                $log = CharacterizationEnv::repoRoot() . $file;
                if (is_file($log)) {
                    unlink($log);
                }
            }
        }
        parent::tearDownAfterClass();
    }

    /**
     * Add a user with the class's password and rights; tearDownAfterClass() removes it.
     *
     * @param array<string, string|null> $set Further brugere columns to set, such as status or ip_address.
     * @return int The new user's id.
     */
    private static function addUser(string $name, array $set = []): int
    {
        $row = self::one(
            'INSERT INTO brugere (brugernavn, kode, rettigheder, regnskabsaar) VALUES ($1, $2, $3, $4) RETURNING id',
            [$name, md5(TestCredentials::password('soap_logon')), self::RIGHTS, self::$regnaar]
        );
        $id = (int) $row['id'];
        self::$users[] = $id;
        foreach ($set as $column => $value) {
            self::rows('UPDATE brugere SET ' . pg_escape_identifier(self::$tenant, $column) . ' = $1 WHERE id = $2', [$value, $id]);
        }
        return $id;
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

    /**
     * No database error was raised or shown on the way, and the database helpers got the engine
     * ($db_type from connect.php) instead of null.
     */
    private function assertNoDatabaseError(array $result): void
    {
        $text = implode("\n", $result['warnings']) . "\n" . $result['output'];
        $this->assertDoesNotMatchRegularExpression('/syntax error|unterminated|Query failed|pg_query/i', $text,
            'no database error: ' . $text);
        $nullEngine = array_filter($result['warnings'], static fn(string $w): bool =>
            str_contains($w, 'strtolower(): Passing null') && str_contains($w, 'db_query.php'));
        $this->assertSame([], array_values($nullEngine), 'the database helpers know the engine');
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

    public function testAClosedAccountIsRefusedWithoutASessionRow(): void
    {
        CharacterizationEnv::rows(self::$master, "UPDATE regnskab SET lukket = 'on' WHERE regnskab = $1", [self::account()]);
        try {
            $result = $this->logon(self::account(), self::USER, TestCredentials::password('soap_logon'));
        } finally {
            CharacterizationEnv::rows(self::$master, "UPDATE regnskab SET lukket = '' WHERE regnskab = $1", [self::account()]);
        }

        $this->assertSame([], self::sessionRows($result['sid']), 'no session row');
        $this->assertSame('1' . chr(9) . 'Financial report is closed', $result['returned'], self::why($result));
        $this->assertSame('', trim($result['output']), 'an error answer, no page');
        $this->assertNoDatabaseError($result);
    }

    public function testAClosedUserIsRefusedWithoutASessionRow(): void
    {
        self::addUser('soapclosed', ['status' => 'f']);

        $result = $this->logon(self::account(), 'soapclosed', TestCredentials::password('soap_logon'));

        $this->assertSame([], self::sessionRows($result['sid']), 'no session row');
        $this->assertSame('1' . chr(9) . 'Username or password error', $result['returned'], self::why($result));
        $this->assertNoDatabaseError($result);
    }

    public function testAnAddressOutsideTheUsersIpLimitIsRefused(): void
    {
        $id = self::addUser('soapip', ['ip_address' => '10.9.9.9']);

        // the runner calls from 127.0.0.1
        $result = $this->logon(self::account(), 'soapip', TestCredentials::password('soap_logon'));
        $this->assertSame([], self::sessionRows($result['sid']), 'no session row');
        $this->assertSame('1' . chr(9) . 'IP address not approved', $result['returned'], self::why($result));
        $this->assertNoDatabaseError($result);

        self::rows('UPDATE brugere SET ip_address = $1 WHERE id = $2', ['10.9.9.9, 127.0.0.1', $id]);
        $result = $this->logon(self::account(), 'soapip', TestCredentials::password('soap_logon'));
        $this->assertSame('0' . chr(9) . $result['sid'], $result['returned'], 'an address on the list logs on' . self::why($result));
        $this->assertCount(1, self::sessionRows($result['sid']));
    }

    public function testAPasswordStoredWithSaldikryptLogsOn(): void
    {
        // loaded here, not at file level, so the rest of the suite is discovered without it
        require_once __DIR__ . '/../../../includes/std_func.php'; // saldikrypt(), as the user pages store a password
        $id = self::addUser('soapkrypt');
        self::rows('UPDATE brugere SET kode = $1 WHERE id = $2', [saldikrypt($id, TestCredentials::password('soap_logon')), $id]);

        $result = $this->logon(self::account(), 'soapkrypt', TestCredentials::password('soap_logon'));
        $this->assertSame('0' . chr(9) . $result['sid'], $result['returned'], self::why($result));
        $this->assertNoDatabaseError($result);
        $this->assertCount(1, self::sessionRows($result['sid']));

        $result = $this->logon(self::account(), 'soapkrypt', 'not-the-password');
        $this->assertSame('1' . chr(9) . 'Username or password error', $result['returned'], self::why($result));
        $this->assertSame([], self::sessionRows($result['sid']), 'a wrong password still gets no row');
    }
}
