<?php
// tests/characterization/includes/NotificationBankExpiredTest.test.php
//
// The bell item "Bankintegration: forbindelsen er udløbet" (source_key 'bank:expired', texts 5632/5633) has to follow the
// Enable Banking connections, the same rule as the status indicator (ebNormalizeStatus()): it is raised while an account
// that fetches (state new, active or paused) has bank access that has passed valid_until, been expired or revoked by the
// bank, or failed with consent_expired. On live the function still read the removed Aiia login ($_SESSION['OAuth'] and
// bank_integration/includes/persist.php, which live does not have), so every user of a company with the bank feed on got
// the item while the feed was fetching fine.
//
// The tests run in the SQL fixture TestDatabase owns and skip with its reason when no test PostgreSQL is there. Each test
// owns a randomized schema with the columns ebListConnections()/ebListAccounts() read and drops it again.
// bankIntegrationEnabled() is a double: it needs the Enable Banking application configured on the server.
// notification_read has no cascading key, so removing the item must remove the user's read mark on it as well.
//
// History:
// 20261210 CL/MMR Created.
// 20261211 CL/MMR An unreadable bank state (the read fails) keeps the item and its read mark and gives no PHP warning.

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class NotificationBankExpiredTest extends TestCase
{
    private const USER = 7;

    private $connection;
    private string $schema;

    protected function setUp(): void
    {
        require_once __DIR__ . '/../support/database/TestDatabase.php';
        $reason = TestDatabase::unavailableReason();
        if ($reason !== null) {
            self::markTestSkipped($reason);
        }
        $this->connection = TestDatabase::connect(TestDatabase::sqlFixture(static::class)->name());
        $this->schema = 'notif_bank_' . bin2hex(random_bytes(8));
        pg_query($this->connection, 'CREATE SCHEMA ' . $this->schema);
        pg_query($this->connection, 'SET search_path TO ' . $this->schema);
        // The tables includes/betweenUpdates.php and bank_integration/includes/ebSchema.php create, with the columns read here.
        pg_query($this->connection, 'CREATE TABLE notifications (id SERIAL PRIMARY KEY NOT NULL, user_id integer, type varchar(30) NOT NULL, title text, body text, link text, created timestamp DEFAULT now(), expires date, source_key varchar(80))');
        pg_query($this->connection, 'CREATE TABLE notification_read (notification_id integer NOT NULL, user_id integer NOT NULL, read_at timestamp DEFAULT now(), PRIMARY KEY (notification_id, user_id))');
        pg_query($this->connection, "CREATE TABLE bank_connections (id SERIAL PRIMARY KEY, status varchar(20) NOT NULL DEFAULT 'active', environment varchar(20) NOT NULL DEFAULT 'production', aspsp_name varchar(200) NOT NULL DEFAULT 'Testbank', aspsp_country varchar(2) NOT NULL DEFAULT 'DK', psu_type varchar(20) NOT NULL DEFAULT 'business', valid_until timestamp, created_at timestamp NOT NULL DEFAULT now(), last_error text)");
        pg_query($this->connection, "CREATE TABLE bank_accounts (id SERIAL PRIMARY KEY, connection_id integer, display_name varchar(200) NOT NULL DEFAULT 'Konto', display_identity varchar(200) NOT NULL DEFAULT '', currency varchar(3) NOT NULL DEFAULT 'DKK', cash_account_type varchar(20) NOT NULL DEFAULT 'CACC', state varchar(20) NOT NULL DEFAULT 'active', ledger_account integer, import_from date, fetched_through date, last_fetch_at timestamp, last_import_at timestamp, next_fetch_at timestamp, last_error_code varchar(80), last_error text)");

        $GLOBALS['db_type'] = 'postgresql';
        $GLOBALS['db_encode'] = 'UTF8';
        $GLOBALS['connection'] = $this->connection;
        $GLOBALS['notifConnection'] = $this->connection;
        $GLOBALS['notifQueries'] = [];
        $GLOBALS['bankFeedOn'] = true;
        if (!function_exists('bankIntegrationEnabled')) {
            eval('function bankIntegrationEnabled(): bool { return $GLOBALS["bankFeedOn"]; }');
        }
        if (!function_exists('findtekst')) {
            eval('function findtekst($key, $sprog_id) { return explode("|", (string) $key, 2)[1]; }');
        }
        // notif_ready() (used by notif_mark_read()) asks for the tables in this schema.
        if (!function_exists('tbl_exists')) {
            eval('function tbl_exists($table) { return (bool) pg_fetch_result(pg_query_params($GLOBALS["connection"], "SELECT count(*) FROM information_schema.tables WHERE table_schema = current_schema() AND table_name = $1", [$table]), 0, 0); }');
        }
        if (!function_exists('saldi_schema_filter')) {
            eval('function saldi_schema_filter() { return " and table_schema = current_schema()"; }');
        }
        require_once __DIR__ . '/support/notification_database.php';
        require_once dirname(__DIR__, 3) . '/includes/notifications.php';
    }

    protected function tearDown(): void
    {
        if ($this->connection) {
            if (isset($this->schema)) {
                pg_query($this->connection, 'DROP SCHEMA ' . $this->schema . ' CASCADE');
            }
            pg_close($this->connection);
        }
    }

    public function testAConnectionThatFetchesFineGivesNoItemAndRemovesTheOneFromBefore(): void
    {
        $this->connectionWith("'active'", "now() + interval '173 days'");
        $this->account('active');
        $this->staleItem();

        notif_source_bank(self::USER, 1);

        self::assertSame([], $this->items(), 'The bank feed fetches fine, yet the user is told the connection has expired');
    }

    public function testAccessPastValidUntilRaisesTheItemLinkingToTheFeed(): void
    {
        $this->connectionWith("'active'", "now() - interval '1 hour'");
        $this->account('active');

        notif_source_bank(self::USER, 1);

        self::assertSame([self::USER . ' Bankintegration: forbindelsen er udløbet /bank_integration/feed.php'], $this->items());
    }

    public function testAccessTheBankRevokedRaisesTheItem(): void
    {
        $this->connectionWith("'revoked'", "now() + interval '173 days'");
        $this->account('active');

        notif_source_bank(self::USER, 1);

        self::assertCount(1, $this->items());
    }

    public function testAnAccountStoppedWithConsentExpiredRaisesTheItem(): void
    {
        $this->connectionWith("'active'", "now() + interval '173 days'");
        $this->account('active', 'consent_expired');

        notif_source_bank(self::USER, 1);

        self::assertCount(1, $this->items());
    }

    public function testAPausedAccountStillCountsAsFetching(): void
    {
        $this->connectionWith("'expired'", "now() - interval '1 day'");
        $this->account('paused');

        notif_source_bank(self::USER, 1);

        self::assertCount(1, $this->items());
    }

    public function testExpiredAccessOnAnAccountNoLongerInUseGivesNoItem(): void
    {
        $this->connectionWith("'revoked'", "now() - interval '1 day'");
        $this->account('disconnected');

        notif_source_bank(self::USER, 1);

        self::assertSame([], $this->items());
    }

    public function testTheFeedSwitchedOnWithoutAnyBankAccountGivesNoItem(): void
    {
        $this->staleItem();

        notif_source_bank(self::USER, 1);

        self::assertSame([], $this->items(), 'No bank account is linked, so there is no connection to renew');
    }

    public function testTheFeedSwitchedOffRemovesTheItem(): void
    {
        $GLOBALS['bankFeedOn'] = false;
        $this->connectionWith("'revoked'", "now() - interval '1 day'");
        $this->account('active');
        $this->staleItem();

        notif_source_bank(self::USER, 1);

        self::assertSame([], $this->items());
    }

    public static function clearingCases(): array
    {
        return [
            'the connection fetches fine' => [true],
            'the feed is switched off' => [false],
        ];
    }

    #[DataProvider('clearingCases')]
    public function testRemovingAReadItemRemovesItsReadMarkAndNoOtherOne(bool $feedOn): void
    {
        $GLOBALS['bankFeedOn'] = $feedOn;
        $this->connectionWith("'active'", "now() + interval '173 days'");
        $this->account('active');
        $bankItem = $this->staleItem();
        pg_query($this->connection, "INSERT INTO notifications (user_id, type, title, link, source_key) VALUES (" . self::USER . ", 'warning', 'Varer med udløb', '/lager/udlobsrapport.php', 'batch:expiry')");
        $otherItem = (int) pg_fetch_result(pg_query($this->connection, 'SELECT max(id) FROM notifications'), 0, 0);
        pg_query($this->connection, "INSERT INTO notification_read (notification_id, user_id) VALUES ($bankItem, " . self::USER . "), ($otherItem, " . self::USER . ")");

        notif_source_bank(self::USER, 1);
        notif_source_bank(self::USER, 1);

        self::assertSame([], $this->items());
        $marks = pg_fetch_all_columns(pg_query($this->connection, 'SELECT notification_id FROM notification_read ORDER BY notification_id'));
        self::assertSame([(string) $otherItem], $marks, 'The read mark of the removed bank item is left behind, or another item lost its read mark');
    }

    public function testAClickOnAnItemRemovedMeanwhileLeavesNoReadMark(): void
    {
        $this->connectionWith("'active'", "now() + interval '173 days'");
        $this->account('active');
        $bankItem = $this->staleItem();
        pg_query($this->connection, "INSERT INTO notifications (user_id, type, title, link, source_key) VALUES (" . self::USER . ", 'warning', 'Varer med udløb', '/lager/udlobsrapport.php', 'batch:expiry')");
        $otherItem = (int) pg_fetch_result(pg_query($this->connection, 'SELECT max(id) FROM notifications'), 0, 0);

        // Another tab polls and the bank item goes; this tab still shows it and the user clicks it, then the other item.
        notif_source_bank(self::USER, 1);
        notif_mark_read(self::USER, $bankItem);
        notif_mark_read(self::USER, $otherItem);
        notif_mark_read(self::USER, $otherItem);
        notif_source_bank(self::USER, 1);

        $marks = pg_fetch_all_columns(pg_query($this->connection, 'SELECT notification_id FROM notification_read ORDER BY notification_id'));
        self::assertSame([(string) $otherItem], $marks, 'The click on the removed item left a read mark without its item, or the other item was not marked once');
    }

    public function testAClickWhileAnotherRequestIsClearingTheItemWaitsAndLeavesNoReadMark(): void
    {
        $bankItem = $this->staleItem();
        pg_query($this->connection, "INSERT INTO notifications (user_id, type, title, link, source_key) VALUES (" . self::USER . ", 'warning', 'Varer med udløb', '/lager/udlobsrapport.php', 'batch:expiry')");
        $otherItem = (int) pg_fetch_result(pg_query($this->connection, 'SELECT max(id) FROM notifications'), 0, 0);
        pg_query($this->connection, "SET statement_timeout = '10s'");
        // The other request runs notif_bank_clear()'s statements under the notifications lock: the read marks are gone,
        // and the item goes a second later. The click comes in between.
        $rival = TestDatabase::connect(TestDatabase::sqlFixture(static::class)->name());
        pg_query($rival, 'SET search_path TO ' . $this->schema);
        pg_query($rival, "SELECT pg_advisory_lock(hashtext('saldi:notifications:' || current_schema()))");
        pg_query($rival, "DELETE FROM notification_read WHERE notification_id IN (SELECT id FROM notifications WHERE source_key = 'bank:expired' AND user_id = " . self::USER . ")");
        // A query string with several statements is one transaction unless it says otherwise: COMMIT before the unlock, as db_modify() commits each statement.
        self::assertTrue(pg_send_query($rival, "BEGIN; SELECT pg_sleep(1); DELETE FROM notifications WHERE source_key = 'bank:expired' AND user_id = " . self::USER . "; COMMIT; SELECT pg_advisory_unlock(hashtext('saldi:notifications:' || current_schema()))"));

        notif_mark_read(self::USER, $bankItem);
        notif_mark_read(self::USER, $otherItem);

        while (($result = pg_get_result($rival)) !== false) {
            self::assertContains(pg_result_status($result), [PGSQL_COMMAND_OK, PGSQL_TUPLES_OK], (string) pg_result_error($result));
        }
        pg_close($rival);
        $marks = pg_fetch_all_columns(pg_query($this->connection, 'SELECT notification_id FROM notification_read ORDER BY notification_id'));
        self::assertSame([(string) $otherItem], $marks, 'The click marked the item the other request was removing, so its read mark outlived it');
    }

    public function testAnUnreadableBankStateKeepsTheItemAndItsReadMarkWithoutAWarning(): void
    {
        // The feed is on, but the connection read fails (here a column is missing), as during a half-run schema update.
        pg_query($this->connection, 'ALTER TABLE bank_connections DROP COLUMN last_error');
        $bankItem = $this->staleItem();
        pg_query($this->connection, "INSERT INTO notification_read (notification_id, user_id) VALUES ($bankItem, " . self::USER . ")");
        $warnings = [];
        set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
            $warnings[] = $message;
            return true;
        });
        try {
            notif_source_bank(self::USER, 1);
        } finally {
            restore_error_handler();
        }

        self::assertSame([], $warnings, 'The failing bank read reached the bell poll as a PHP warning');
        self::assertSame([self::USER . ' Bankintegration: forbindelsen er udløbet /finans/kladdeliste.php'], $this->items(), 'An unreadable bank state must leave the item as it is');
        $marks = pg_fetch_all_columns(pg_query($this->connection, 'SELECT notification_id FROM notification_read'));
        self::assertSame([(string) $bankItem], $marks, 'An unreadable bank state must leave the read mark as it is');
    }

    private function connectionWith(string $status, string $validUntil): void
    {
        pg_query($this->connection, "INSERT INTO bank_connections (status, valid_until) VALUES ($status, $validUntil)");
    }

    private function account(string $state, ?string $errorCode = null): void
    {
        pg_query_params($this->connection, "INSERT INTO bank_accounts (connection_id, state, last_error_code, last_fetch_at) VALUES ((SELECT max(id) FROM bank_connections), $1, $2, now() - interval '2 hours')", [$state, $errorCode]);
    }

    /** The item a poll before the fix left behind. @return int Its id. */
    private function staleItem(): int
    {
        return (int) pg_fetch_result(pg_query($this->connection, "INSERT INTO notifications (user_id, type, title, body, link, expires, source_key) VALUES (" . self::USER . ", 'system', 'Bankintegration: forbindelsen er udløbet', 'Forny forbindelsen til banken, før nye posteringer kan hentes', '/finans/kladdeliste.php', current_date + 1, 'bank:expired') RETURNING id"), 0, 0);
    }

    /** @return string[] "user title link" per stored bank:expired item. */
    private function items(): array
    {
        $out = [];
        $result = pg_query($this->connection, "SELECT user_id, title, link FROM notifications WHERE source_key = 'bank:expired' ORDER BY id");
        while ($row = pg_fetch_assoc($result)) {
            $out[] = $row['user_id'] . ' ' . $row['title'] . ' ' . $row['link'];
        }
        return $out;
    }
}
