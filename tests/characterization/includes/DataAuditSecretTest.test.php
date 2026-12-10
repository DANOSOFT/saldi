<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * The activity log (includes/dataAudit.php) never writes a secret's value.
 *
 * The company's own row in adresser (art S) keeps the SMTP password in felt_3 (documents.email.smtp_password in
 * systemdata/settingsDefinitions.php). Saving a new password under Indstillinger sends
 * "update adresser set felt_3 = ... where id = ...", and the log wrote "felt_3: <old> → <new>" into audit_log (Saul on
 * PR #1199). The entry now names the field and shows *** for both values; a customer's felt_3 (Ekstrafelt 3) is logged as
 * before.
 *
 * Runs on a real Postgres with search_path set to pg_temp, as DataAuditTransactionTest does: adresser is a TEMP table of
 * this session. Each test runs in a process of its own.
 *
 * History:
 * 20261207 CL/LH Created.
 */
#[RunTestsInSeparateProcesses]
final class DataAuditSecretTest extends TestCase
{
    /** @var \PgSql\Connection|null */
    private static $conn = null;

    protected function setUp(): void
    {
        if (!extension_loaded('pgsql')) {
            self::markTestSkipped('the pgsql extension is required to run the activity log against PostgreSQL.');
        }
        require_once __DIR__ . '/../support/database/TestDatabase.php';
        $reason = TestDatabase::unavailableReason();
        if ($reason !== null) {
            self::markTestSkipped($reason);
        }
        self::$conn = TestDatabase::connect(TestDatabase::sqlFixture(static::class)->name());
        $GLOBALS['db_type'] = 'postgresql';
        $GLOBALS['__das_log'] = [];
        // The activity log itself (includes/permissions.php): ready, and every entry is kept with its details.
        eval('
            function audit_ready(): bool { return true; }
            function audit_log(string $handling, string $detaljer = "", string $objektType = "", string $objektId = "", string $kilde = "ui", bool $system = false): void {
                $GLOBALS["__das_log"][] = [$handling, $objektType, $detaljer];
            }
        ');
        require_once dirname(__DIR__, 3) . '/includes/dataAudit.php';

        self::exec('SET search_path TO pg_temp');
        self::exec('CREATE TEMP TABLE adresser (id serial PRIMARY KEY, kontonr text, firmanavn text, art text, felt_1 text, felt_3 text)');
        self::exec("INSERT INTO adresser (id, kontonr, firmanavn, art, felt_1, felt_3) VALUES (1, '', 'Eget Firma ApS', 'S', 'smtp.example.test', 'gammelt-hemmeligt-kodeord')");
        self::exec("INSERT INTO adresser (id, kontonr, firmanavn, art, felt_1, felt_3) VALUES (2, '1000', 'Kunde A/S', 'D', '', 'gammel note')");
    }

    private static function exec(string $sql): void
    {
        if (@pg_query(self::$conn, $sql) === false) {
            throw new \RuntimeException(pg_last_error(self::$conn) . ' in: ' . $sql);
        }
    }

    /** One write as db_modify() runs it: the look before, the statement, the look after. */
    private static function write(string $sql): void
    {
        $ctx = data_audit_before($sql, false, self::$conn);
        $res = @pg_query(self::$conn, $sql);
        if ($res === false) {
            throw new \RuntimeException(pg_last_error(self::$conn) . ' in: ' . $sql);
        }
        if ($ctx) {
            data_audit_after($ctx, $res);
        }
    }

    public function testANewSmtpPasswordIsLoggedAsChangedWithoutEitherValue(): void
    {
        // The statement SettingsService::write() sends for documents.email.smtp_password.
        self::write("update adresser set felt_3 = 'nyt-hemmeligt-kodeord' where id = 1");

        self::assertCount(1, $GLOBALS['__das_log']);
        [$handling, $type, $details] = $GLOBALS['__das_log'][0];
        self::assertSame(['data.updated', 'Eget firma'], [$handling, $type]);
        self::assertStringNotContainsString('hemmeligt', $details, 'no password reaches audit_log');
        self::assertSame('SMTP-adgangskode: *** → ***', $details, 'the entry names the field that changed');
    }

    public function testAnotherFieldOfTheCompanyRowIsLoggedWithItsValues(): void
    {
        self::write("update adresser set felt_1 = 'smtp.ny.test', felt_3 = 'nyt-hemmeligt-kodeord' where id = 1");

        $details = $GLOBALS['__das_log'][0][2];
        self::assertStringContainsString('felt_1: smtp.example.test → smtp.ny.test', $details);
        self::assertStringContainsString('SMTP-adgangskode: *** → ***', $details);
        self::assertStringNotContainsString('hemmeligt', $details);
    }

    public function testACustomersExtraFieldIsLoggedAsBefore(): void
    {
        self::write("update adresser set felt_3 = 'ny note' where id = 2");

        self::assertSame([['data.updated', 'Kunde', 'felt_3: gammel note → ny note']], $GLOBALS['__das_log']);
    }
}
