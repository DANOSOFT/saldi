<?php
// tests/characterization/index/ClosedUserLegacyStatusLoginTest.test.php
//
// Web login in an older PostgreSQL ledger whose brugere.status is still varchar (SST-1141).
// «Luk bruger» wrote the text 'false' there, which the login did not read as closed. includes/betweenUpdates.php
// makes the column boolean, but only during a login that has already passed the closed-user check, so the
// check itself must refuse the text 'false' before the conversion: such a user gets no session, not even the
// one login that runs the conversion. An active user's login runs it, and afterwards the user stays closed.
//
// History:
// 20261214 CL/MMR SST-1141 Created.
//                 A conversion PostgreSQL refuses (a view on the column) leaves the login working and the column as it was.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';
require_once dirname(__DIR__, 2) . '/TestCredentials.php';

final class ClosedUserLegacyStatusLoginTest extends CharacterizationTestCase
{
    private const CLOSED = 'Din bruger er lukket';
    private const EXPIRED = 'URL=../index/logud.php';

    private static string $baseUrl;
    private static string $account;
    private static string $password;
    /** @var resource|\PgSql\Connection */
    private static $master;
    /** @var list<string> */
    private static array $jars = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$baseUrl = rtrim(getenv('SALDI_CHAR_BASE_URL') ?: 'http://localhost/saldi', '/');
        self::$account = 'test_' . CharacterizationEnv::testDb();
        self::$password = TestCredentials::password('closed_legacy_status');
        self::$master = CharacterizationEnv::connect(CharacterizationEnv::masterDb());
        $probe = self::http('GET', '/index/index.php', [], null);
        if ($probe['status'] === 0) {
            self::markTestSkipped('Saldi web server not reachable at ' . self::$baseUrl);
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (isset(self::$master) && self::$master) {
            CharacterizationEnv::rows(self::$master, 'DELETE FROM online WHERE db = $1', [CharacterizationEnv::testDb()]);
            pg_close(self::$master);
            self::$master = null;
        }
        foreach (self::$jars as $jar) {
            if (is_file($jar)) {
                unlink($jar);
            }
        }
        self::$jars = [];
        parent::tearDownAfterClass();
    }

    public function testTextFalseIsRefusedBeforeAndAfterTheColumnBecomesBoolean(): void
    {
        // The test company's column as an older ledger has it: varchar, closed and active users kept.
        self::rows('ALTER TABLE brugere ALTER COLUMN status DROP DEFAULT');
        self::rows("ALTER TABLE brugere ALTER COLUMN status TYPE varchar USING CASE WHEN status IS FALSE THEN 'f' WHEN status THEN 't' END");
        $closed = $this->createUser('false');
        $active = $this->createUser(null);

        $jar = $this->newSession();
        $login = self::http('POST', '/index/login.php', $this->loginFields($closed), $jar);
        $this->assertStringContainsString(self::CLOSED, $login['body'], 'the login says the user is closed');
        $this->assertSame([], $this->onlineRowsOf($closed), 'no session for the closed user before the conversion');
        $this->assertSessionRefused($jar);
        $this->assertSame('character varying', $this->statusType(), 'the refused login does not reach the conversion');

        $jar = $this->newSession();
        self::http('POST', '/index/login.php', $this->loginFields($active), $jar);
        $this->assertSessionAccepted($jar);
        $this->assertSame('boolean', $this->statusType(), 'an active user\'s login converts the column');
        $row = self::one('SELECT status::text AS status FROM brugere WHERE brugernavn = $1', [$closed]);
        $this->assertSame('false', $row['status'], 'the text false became closed');

        $jar = $this->newSession();
        $login = self::http('POST', '/index/login.php', $this->loginFields($closed), $jar);
        $this->assertStringContainsString(self::CLOSED, $login['body'], 'the user stays closed after the conversion');
        $this->assertSame([], $this->onlineRowsOf($closed));
    }

    public function testARejectedConversionLeavesTheLoginWorkingAndTheNextLoginConverts(): void
    {
        // smallint with a default and a view on the column: ALTER TYPE is refused, so the column must stay as it was.
        self::rows('ALTER TABLE brugere ALTER COLUMN status DROP DEFAULT');
        self::rows('ALTER TABLE brugere ALTER COLUMN status TYPE smallint USING CASE WHEN status IS FALSE THEN 0 WHEN status THEN 1 END');
        self::rows('ALTER TABLE brugere ALTER COLUMN status SET DEFAULT 1');
        self::rows('CREATE VIEW sst1141_brugere_status AS SELECT id, status FROM brugere');
        $active = $this->createUser(null);
        try {
            $jar = $this->newSession();
            $login = self::http('POST', '/index/login.php', $this->loginFields($active), $jar);
            // The login page has legacy warnings of its own; none may come from the refused conversion.
            $this->assertStringNotContainsString('cannot alter type', $login['body'], 'no PHP warning from the refused conversion');
            $this->assertStringNotContainsString('betweenUpdates.php', $login['body']);
            $this->assertSessionAccepted($jar);
            $this->assertSame('smallint', $this->statusType(), 'the refused conversion changed nothing');
            $this->assertSame('1', $this->statusDefault(), 'the default is kept');
        } finally {
            self::rows('DROP VIEW IF EXISTS sst1141_brugere_status');
        }

        $next = $this->createUser(null); // a user of its own, as the first one already has a session
        $jar = $this->newSession();
        self::http('POST', '/index/login.php', $this->loginFields($next), $jar);
        $this->assertSessionAccepted($jar);
        $this->assertSame('boolean', $this->statusType(), 'the next login converts the column');
        $this->assertNull($this->statusDefault());
    }

    private function statusDefault(): ?string
    {
        $row = self::one("SELECT column_default FROM information_schema.columns WHERE table_name = 'brugere' AND column_name = 'status' AND table_schema = current_schema()");
        return $row['column_default'] ?? null;
    }

    private function createUser(?string $status): string
    {
        $name = 'cls' . bin2hex(random_bytes(4));
        self::rows(
            'INSERT INTO brugere (id, brugernavn, kode, rettigheder, regnskabsaar, twofactor, status) VALUES ($1, $2, $3, $4, $5, $6, $7)',
            [CharacterizationEnv::nextId(self::$tenant, 'brugere'), $name, md5(self::$password), str_repeat('1', 30), self::$regnaar, 'f', $status]
        );
        return $name;
    }

    private function statusType(): string
    {
        $row = self::one("SELECT data_type FROM information_schema.columns WHERE table_name = 'brugere' AND column_name = 'status' AND table_schema = current_schema()");
        return (string) $row['data_type'];
    }

    /** @return array<string, string> */
    private function loginFields(string $user): array
    {
        return ['regnskab' => self::$account, 'brugernavn' => $user, 'password' => self::$password];
    }

    private function newSession(): string
    {
        $jar = tempnam(sys_get_temp_dir(), 'cls-jar-');
        self::$jars[] = $jar;
        return $jar;
    }

    /** @return list<array<string, string>> Every online row of the user, whatever its session key. */
    private function onlineRowsOf(string $user): array
    {
        return CharacterizationEnv::rows(self::$master, 'SELECT * FROM online WHERE brugernavn = $1 AND db = $2', [$user, CharacterizationEnv::testDb()]);
    }

    private function assertSessionRefused(string $jar): void
    {
        $page = self::http('GET', '/index/main.php', [], $jar);
        $this->assertStringContainsString(self::EXPIRED, $page['body'], 'a protected page refuses the session');
    }

    private function assertSessionAccepted(string $jar): void
    {
        $page = self::http('GET', '/index/main.php', [], $jar);
        $this->assertSame(200, $page['status']);
        $this->assertStringNotContainsString(self::EXPIRED, $page['body'], 'a protected page accepts the session');
    }

    /**
     * @param array<string, string> $fields
     * @return array{status: int, body: string, location: string}
     */
    private static function http(string $method, string $path, array $fields, ?string $jar): array
    {
        $ch = curl_init(self::$baseUrl . $path);
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_CONNECTTIMEOUT => 3,
        ];
        if ($jar !== null) {
            $options[CURLOPT_COOKIEFILE] = $jar;
            $options[CURLOPT_COOKIEJAR] = $jar;
        }
        if ($method === 'POST') {
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = http_build_query($fields);
        }
        curl_setopt_array($ch, $options);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $location = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        curl_close($ch);
        return ['status' => $status, 'body' => is_string($body) ? $body : '', 'location' => $location];
    }
}
