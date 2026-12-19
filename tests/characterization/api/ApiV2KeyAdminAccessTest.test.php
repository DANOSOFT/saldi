<?php
// 20261217 CL/SZ SD-661 api/v2 key administration answers only a logged-in administrator of the master database.

declare(strict_types=1);

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

/**
 * api/v2/manage_api_keys.php creates, lists and deactivates the keys that open a ledger's data through api/v2.
 * Without a session it answers 401, and inside a ledger (not the master database) it answers 403, before it
 * reads or writes a key. The debug scripts that held a fixed key are gone.
 */
final class ApiV2KeyAdminAccessTest extends CharacterizationTestCase
{
    private const ROOT = __DIR__ . '/../../..';

    /** @var resource|\PgSql\Connection|null */
    private static $master = null;

    /** @var list<int> master brugere rows this class created */
    private static array $users = [];

    /** @var list<string> master online rows this class created */
    private static array $sessions = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$master = CharacterizationEnv::connect(CharacterizationEnv::masterDb());
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$master) {
            foreach (self::$sessions as $sid) {
                CharacterizationEnv::rows(self::$master, 'DELETE FROM online WHERE session_id = $1', [$sid]);
            }
            foreach (self::$users as $id) {
                CharacterizationEnv::rows(self::$master, 'DELETE FROM brugere WHERE id = $1', [$id]);
            }
            pg_close(self::$master);
            self::$master = null;
        }
        parent::tearDownAfterClass();
    }

    /**
     * A user of the master database with the given rights, logged in to the master database.
     * @return string The session id.
     */
    private function masterSession(string $rights): string
    {
        $name = 'sd661_' . bin2hex(random_bytes(4));
        $row = CharacterizationEnv::one(self::$master,
            'INSERT INTO brugere (brugernavn, kode, rettigheder) VALUES ($1, $2, $3) RETURNING id', [$name, '', $rights]);
        self::$users[] = (int)$row['id'];
        $sid = 'sd661master' . bin2hex(random_bytes(8));
        CharacterizationEnv::rows(self::$master,
            'INSERT INTO online (session_id, brugernavn, db, dbuser, rettigheder, regnskabsaar, logtime, revisor, language_id)
            VALUES ($1, $2, $3, $4, $5, 1, $6, NULL, 0)',
            [$sid, $name, CharacterizationEnv::masterDb(), CharacterizationEnv::pgUser(), $rights, (string)time()]);
        self::$sessions[] = $sid;
        return $sid;
    }

    /** @return array{status: int|false, body: string} */
    private function request(string $sessionId, array $request): array
    {
        $output = (string)tempnam(sys_get_temp_dir(), 'api-v2-keys-');
        try {
            $result = CharacterizationEnv::runChild(
                __DIR__ . '/../support/run_api_v2_manage_keys.php',
                [$sessionId, json_encode($request, JSON_THROW_ON_ERROR), $output]
            );
            self::assertSame(0, $result['exit'], $result['stderr']);
            $status = json_decode((string)file_get_contents($output), true, 512, JSON_THROW_ON_ERROR)['status'];
            return ['status' => $status, 'body' => $result['stdout']];
        } finally {
            unlink($output);
        }
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function actions(): array
    {
        return [
            'list' => [['method' => 'GET', 'get' => ['action' => 'list']]],
            'create' => [['method' => 'POST', 'get' => ['action' => 'create'], 'post' => ['database' => 'saldi_x', 'description' => 'test']]],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('actions')]
    public function testWithoutASessionTheAnswerIs401(array $request): void
    {
        $response = $this->request('sd661nosession' . bin2hex(random_bytes(8)), $request);
        self::assertSame(401, $response['status']);
        self::assertSame(['error' => true, 'message' => 'Access denied'], json_decode($response['body'], true));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('actions')]
    public function testInsideALedgerTheAnswerIs403(array $request): void
    {
        $response = $this->request(CharacterizationEnv::sessionId(), $request);
        self::assertSame(403, $response['status']);
        self::assertSame(['error' => true, 'message' => 'Access denied'], json_decode($response['body'], true));
    }

    /** @return array<string, array{string}> rights => [brugere.rettigheder of a master user without the admin flag] */
    public static function rightsWithoutAdmin(): array
    {
        return [
            'empty rights' => [''],
            'other rights but no admin flag' => [',on,on,'],
        ];
    }

    /**
     * A session of a closed ledger: online.php prints its "ledger closed" page and exits for those, so the
     * refusal must come before it, as JSON.
     */
    public function testInsideAClosedLedgerTheAnswerIs403AsJson(): void
    {
        $sid = 'sd661closed' . bin2hex(random_bytes(8));
        CharacterizationEnv::rows(self::$master,
            'INSERT INTO online (session_id, brugernavn, db, dbuser, rettigheder, regnskabsaar, logtime, revisor, language_id)
            VALUES ($1, $2, $3, $4, $5, 1, $6, NULL, 0)',
            [$sid, 'chartest', CharacterizationEnv::testDb(), CharacterizationEnv::pgUser(), '1', (string)time()]);
        self::$sessions[] = $sid;
        $before = CharacterizationEnv::one(self::$master, 'SELECT lukket FROM regnskab WHERE db = $1', [CharacterizationEnv::testDb()]);
        CharacterizationEnv::rows(self::$master, "UPDATE regnskab SET lukket = 'on' WHERE db = $1", [CharacterizationEnv::testDb()]);
        try {
            $response = $this->request($sid, ['method' => 'GET', 'get' => ['action' => 'list']]);
        } finally {
            CharacterizationEnv::rows(self::$master, 'UPDATE regnskab SET lukket = $1 WHERE db = $2',
                [$before['lukket'] ?? null, CharacterizationEnv::testDb()]);
        }
        self::assertSame(403, $response['status']);
        self::assertSame(['error' => true, 'message' => 'Access denied'], json_decode($response['body'], true));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rightsWithoutAdmin')]
    public function testMasterUserWithoutTheAdminFlagGets403(string $rights): void
    {
        $response = $this->request($this->masterSession($rights), ['method' => 'GET', 'get' => ['action' => 'list']]);
        self::assertSame(403, $response['status']);
        self::assertSame(['error' => true, 'message' => 'Access denied'], json_decode($response['body'], true));
    }

    /** A master administrator passes the check; without an action the page answers before it reads api_keys. */
    public function testMasterAdministratorGetsThrough(): void
    {
        $response = $this->request($this->masterSession('on,on,on,'), ['method' => 'GET', 'get' => []]);
        self::assertNotContains($response['status'], [401, 403]);
        self::assertSame(['error' => true, 'message' => 'Invalid request'], json_decode($response['body'], true));
    }

    public function testDebugScriptsWithAFixedKeyAreGone(): void
    {
        foreach (['setup_api_key.php', 'verify_api_key.php', 'test.php', 'manage_api_keys.html'] as $file) {
            self::assertFileDoesNotExist(self::ROOT . '/api/v2/' . $file);
        }
        foreach (glob(self::ROOT . '/api/v2/{,includes/}*.php', GLOB_BRACE) as $file) {
            self::assertDoesNotMatchRegularExpression('/\$apiKey\s*=\s*[\'"][0-9a-f]{32,}[\'"]/i', (string)file_get_contents($file), $file);
        }
    }
}
