<?php
// tests/characterization/admin/AdminRestoreLinkTest.test.php
//
// SST-1061: Gendan sikkerhedskopi from the admin panel.
//
// 1. A ledger whose database is missing: admin/aaben_regnskab.php linked to
//    "Indlæs sikkerhedskopi" (restore.php?db=...), which restore.php refuses
//    with text 6933 since #1033. The page now shows text 6933 itself and no
//    link that only leads to a refusal.
// 2. admin/restore.php?db[]=x: refused with 403 as before, but without the
//    PHP warning "Array to string conversion" the (string) cast logged.
// 3. Unchanged: a ledger with a database still opens the admin restore page
//    (the upload form, status 200), and the "mangler indhold" link for an
//    existing but empty database is not touched.
//
// The admin panel runs in the master database, so the test adds its own
// master user with the admin flag and an `online` row for it (db = the master
// database), plus a regnskab row whose database does not exist. tearDown()
// removes all three (rows only: the missing ledger's database is never created
// or dropped by the test, and a page that created it fails the test). The admin
// user gets a process-random password (tests/TestCredentials.php). The ledger
// with a database is the class's own tenant, released by TestDatabase.
//
// Requires the docker-compose stack (or SALDI_CHAR_* for a host install) -
// skips cleanly otherwise.
//
// History:
// 20261218 CL/MMR Created (SST-1061).

require_once __DIR__ . '/../support/CharacterizationTestCase.php';
require_once __DIR__ . '/../../TestCredentials.php';

final class AdminRestoreLinkTest extends CharacterizationTestCase
{
    private const MISSING_DB_TEXT = 'Regnskabets database findes ikke. Opret regnskabet, før en sikkerhedskopi indlæses.';

    private string $sessionId = '';
    private string $user = '';
    private ?int $userId = null;
    private ?int $missingId = null;
    private ?int $tenantId = null;
    private string $missingDb = '';

    protected function setUp(): void
    {
        $hex = bin2hex(random_bytes(11));
        $this->sessionId = 'sst1061' . $hex;
        $this->user = 'sst1061_' . $hex;
        // Same shape as a test tenant's name (varchar(25)), never created.
        $this->missingDb = 't' . $hex . '_9';

        $this->assertMissingDatabaseAbsent('the name for the missing ledger is not in use (nothing is registered or dropped for it)');
        $master = CharacterizationEnv::connect(CharacterizationEnv::masterDb());
        try {
            $this->userId = (int) CharacterizationEnv::one(
                $master,
                "INSERT INTO brugere (brugernavn, kode, rettigheder) VALUES ($1, $2, 'on,on,on,*') RETURNING id",
                [$this->user, md5(TestCredentials::password('admin_restore_link'))]
            )['id'];
            CharacterizationEnv::rows(
                $master,
                'INSERT INTO online (session_id, brugernavn, db, dbuser, rettigheder, regnskabsaar, logtime, language_id)
                 VALUES ($1, $2, $3, $4, $5, 0, $6, 0)',
                [$this->sessionId, $this->user, CharacterizationEnv::masterDb(), CharacterizationEnv::pgUser(), '', (string) time()]
            );
            CharacterizationEnv::rows($master, 'BEGIN');
            CharacterizationEnv::rows($master, 'LOCK TABLE regnskab IN SHARE ROW EXCLUSIVE MODE');
            $this->missingId = (int) CharacterizationEnv::one(
                $master,
                "INSERT INTO regnskab (id, regnskab, dbhost, dbuser, db, version, sidst, brugerantal, posteringer, lukket, administrator)
                 SELECT LEAST(COALESCE(MIN(id), 0), 0) - 1, $1, $2, $3, $4, '', $5, 1, 1, '', '' FROM regnskab RETURNING id",
                ['sst1061 missing ' . $hex, CharacterizationEnv::pgHost(), CharacterizationEnv::pgUser(), $this->missingDb, (string) time()]
            )['id'];
            CharacterizationEnv::rows($master, 'COMMIT');
            $tenant = CharacterizationEnv::one($master, 'SELECT id FROM regnskab WHERE db = $1', [CharacterizationEnv::testDb()]);
            $this->assertNotNull($tenant, 'the class tenant has a regnskab row');
            $this->tenantId = (int) $tenant['id'];
        } finally {
            pg_close($master);
        }
    }

    protected function tearDown(): void
    {
        $master = CharacterizationEnv::connect(CharacterizationEnv::masterDb());
        try {
            CharacterizationEnv::rows($master, 'DELETE FROM online WHERE session_id = $1', [$this->sessionId]);
            if ($this->userId !== null) {
                CharacterizationEnv::rows($master, 'DELETE FROM brugere WHERE id = $1 AND brugernavn = $2', [$this->userId, $this->user]);
            }
            if ($this->missingId !== null) {
                CharacterizationEnv::rows($master, 'DELETE FROM regnskab WHERE id = $1 AND db = $2', [$this->missingId, $this->missingDb]);
            }
        } finally {
            pg_close($master);
        }
    }

    /** The test never creates or drops the missing ledger's database; a page that created it fails the test. */
    private function assertMissingDatabaseAbsent(string $message): void
    {
        $master = CharacterizationEnv::connect(CharacterizationEnv::masterDb());
        try {
            $exists = CharacterizationEnv::one($master, 'SELECT 1 AS x FROM pg_database WHERE datname = $1', [$this->missingDb]);
        } finally {
            pg_close($master);
        }
        $this->assertNull($exists, $message);
    }

    /**
     * restore.php's refusal (restore_deny()) closes every output buffer, the runner's too, and prints straight to
     * stdout; that text comes before the runner's JSON line and is put in front of the buffered html here.
     *
     * @return array{status:int, html:string, warnings:list<string>}
     */
    private function page(string $page, string $query): array
    {
        $res = self::runChild('run_admin_page.php', [$page, $query, '', $this->sessionId]);
        $out = rtrim($res['stdout']);
        $cut = strrpos($out, "\n");
        $json = json_decode($cut === false ? $out : substr($out, $cut + 1), true);
        $this->assertIsArray($json, "run_admin_page.php must emit JSON on its last stdout line.\nstdout: {$res['stdout']}\nstderr: {$res['stderr']}");
        $json['html'] = ($cut === false ? '' : substr($out, 0, $cut)) . $json['html'];
        return $json;
    }

    public function test_a_ledger_without_a_database_shows_text_6933_and_no_restore_link(): void
    {
        $res = $this->page('aaben_regnskab.php', 'db_id=' . $this->missingId);

        $this->assertStringContainsString('eksisterer ikke', $res['html'], 'the page reached the missing-database branch: ' . $res['html']);
        $this->assertStringNotContainsString('restore.php', $res['html'], 'no link to a restore that only refuses');
        $this->assertStringContainsString(self::MISSING_DB_TEXT, $res['html']);
        $this->assertStringContainsString("href='vis_regnskaber.php'", $res['html'], 'the way back to the list stays');
        $this->assertSame([], $res['warnings']);
        $this->assertMissingDatabaseAbsent('the page created no database');
    }

    public function test_the_restore_page_still_refuses_a_ledger_without_a_database(): void
    {
        $res = $this->page('restore.php', 'db=' . rawurlencode($this->missingDb));

        $this->assertSame(403, $res['status']);
        $this->assertStringContainsString(self::MISSING_DB_TEXT, $res['html']);
        $this->assertMissingDatabaseAbsent('the refusal created no database');
    }

    public function test_a_db_value_that_is_not_a_string_is_refused_without_a_warning(): void
    {
        $res = $this->page('restore.php', 'db[]=' . rawurlencode(CharacterizationEnv::testDb()));

        $this->assertSame(403, $res['status']);
        $this->assertStringContainsString('Adgang nægtet', $res['html']);
        $this->assertSame([], array_values(array_filter(
            $res['warnings'],
            static fn(string $w): bool => str_contains($w, 'Array to string conversion')
        )), 'no "Array to string conversion" warning');
        $this->assertSame([], $res['warnings']);
    }

    public function test_a_ledger_with_a_database_still_opens_the_admin_restore_page(): void
    {
        $res = $this->page('restore.php', 'db=' . rawurlencode(CharacterizationEnv::testDb()));

        $this->assertSame(200, $res['status'], $res['html']);
        $this->assertStringContainsString('restore.php?db=' . CharacterizationEnv::testDb(), $res['html'], 'the upload form posts back to the same ledger');
        $this->assertStringNotContainsString(self::MISSING_DB_TEXT, $res['html']);
    }
}
