<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * SST-841: the booking APIs answer JSON, so a failed lock query, booking DELETE or order DELETE must not put db_select()'s JavaScript
 * alert in front of the answer (Codex round 11 on PR #969). Uses the real includes/db_query.php and
 * includes/vibrantPayment.php on an isolated PostgreSQL schema; the failures are real (a trigger refuses the order
 * DELETE, another session holds the advisory lock while lock_timeout is short). Each case runs twice, as db_select()
 * stops the request when the same error repeats within a minute.
 *
 * History:
 * 20261104 CL/MMR Created (SST-841, Codex round 11 on PR #969).
 * 20261110 CL/MMR rental_payment_ready() looks at the active schema only (CodeRabbit on PR #969).
 * 20261111 CL/MMR A failed booking DELETE answers pending without output (Codex final re-test on PR #969).
 * 20261111 CL/MMR Uses the harness' owned SQL fixture database (TestDatabase::sqlFixture()) instead of SALDI_CHAR_PG_DSN.
 * 20261118 CL/MMR Codex round 22: loads the real std_func.php, as update_booking_payment() now uses ifset().
 * 20261130 CL/MMR Codex round 26: an invoice attempt that throws with its own transaction open or failed is rolled back,
 *                 the lock is free for another session, nothing is printed and the retry invoices once.
 * 20261130 CL/MMR Codex round 27: the depth assertion reads the global through ifset() (the real std_func.php is loaded).
 * 20261202 CL/MMR Codex round 32: the failing statement runs through pg_send_query() instead of a suppressed pg_query().
 * 20261202 CL/MMR Codex round 33: the new invoice-fault test reads the connection once through ifset() and its callbacks use it; it checks the expected PostgreSQL error.
 * 20261202 CL/MMR Codex round 34: booking_bind_payment_link(): binding, concurrent winner, closed booking, column limits and a refused write, without output.
 * 20261202 CL/MMR Codex round 35: the exact-limit test keeps the generated id in a variable instead of reading it back from the array.
 * 20261203 CL/MMR SST-913: rentalperiod has payment_amount; the binding stores the link's amount with it, and a concurrent call keeps the first amount.
 * 20261203 CL/MMR SST-913 Codex round 23: booking_invoice_preview() with the real momsupdat(): the amount, the rollback, and a failed write answered without output.
 * 20261203 CL/MMR SST-913 Codex round 24: an order with a stale item-line VAT rate gets no preview, and its lines are left as they are.
 * 20261203 CL/MMR SST-913 Codex round 25: a lock timeout on the item lines during the preview is answered without output; a later preview works.
 * 20261204 CL/MMR SST-913 Codex round 26: another session's row lock on the order stops the preview quietly before momsupdat().
 * 20261204 CL/MMR SST-913 Codex round 27: a VAT change another session commits while the preview waits for its lock is seen by the check.
 * 20261204 CL/MMR SST-913 Codex round 30: two VAT accounts on one sales account: the real posting dry run makes the preview unbalanced.
 * 20261204 CL/MMR SST-913 Codex round 46: booking_invoice_preview() with a real moms_periode_luk: a closed month gives period_error and changes nothing; reopened, the preview works.
 * 20261217 CL/MMR SST-913 Review (PR #971): the fixture order has procenttillag (ordrer has it since 3.3); without a session lock timeout the preview stops waiting for another session's row lock by itself after 5 seconds.
 */
#[RunTestsInSeparateProcesses]
final class bookingPaymentDbErrors extends TestCase
{
    /** @var \PgSql\Connection */
    private $holder;
    private string $schema = '';
    private string $work = '';

    protected function setUp(): void
    {
        // The shared SQL fixture database of the test harness; every table lives in a private schema per test.
        require_once __DIR__ . '/../characterization/support/database/TestDatabase.php';
        $reason = TestDatabase::unavailableReason();
        if ($reason !== null) {
            self::markTestSkipped($reason);
        }
        $name = TestDatabase::sqlFixture(static::class)->name();
        $main = TestDatabase::connect($name);
        $this->holder = TestDatabase::connect($name);
        $holder = $this->holder;
        $this->schema = 'booking_db_errors_' . bin2hex(random_bytes(6));
        $GLOBALS['connection'] = $main;
        $GLOBALS['db'] = $name;
        $GLOBALS['db_type'] = 'postgres';
        $GLOBALS['brugernavn'] = 'test';
        $_SERVER['REQUEST_URI'] = '/remoteBooking/api.php';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        // db_select() writes its error files under temp/<db> relative to the page
        $this->work = sys_get_temp_dir() . '/' . $this->schema;
        mkdir($this->work . '/temp/' . $GLOBALS['db'], 0777, true);
        chdir($this->work);
        // The real alert() prints a script element; the same output here shows when db_select()'s error path is taken.
        eval('function alert($msg) { echo "<script type=\'text/javascript\'>alert(\'$msg\');</script>"; }');
        require_once __DIR__ . '/../../includes/db_query.php';
        // update_booking_payment() reads the request through ifset(); the real helper, not a stub
        require_once __DIR__ . '/../../includes/std_func.php';
        require_once __DIR__ . '/../../includes/vibrantPayment.php';
        ini_set('error_log', $this->work . '/php.log');

        $s = $this->schema;
        pg_query($main, "CREATE SCHEMA $s; SET search_path TO $s");
        pg_query($holder, "SET search_path TO $s");
        pg_query($main, "CREATE TABLE ordrer (id integer PRIMARY KEY, fakturanr text)");
        pg_query($main, "CREATE TABLE rentalperiod (id serial PRIMARY KEY, order_id integer, expiry_time timestamp, payment_id varchar(100), payment_url varchar(500), payment_amount integer)");
        pg_query($main, "CREATE FUNCTION refuse_delete() RETURNS trigger AS \$\$ BEGIN RAISE EXCEPTION 'order % may not be deleted', OLD.id; END \$\$ LANGUAGE plpgsql");
        pg_query($main, "CREATE TRIGGER refuse_delete BEFORE DELETE ON ordrer FOR EACH ROW WHEN (OLD.id = 7) EXECUTE FUNCTION refuse_delete()");
        pg_query($main, "INSERT INTO ordrer VALUES (7, ''), (8, '')");
        pg_query($main, "INSERT INTO rentalperiod (id, order_id, expiry_time, payment_id) VALUES (1, 7, now() + interval '1 hour', ''), (2, 8, now() + interval '1 hour', ''), (3, 8, NULL, 'pi_3')");
    }

    protected function tearDown(): void
    {
        if ($this->schema !== '') {
            pg_query($this->holder, 'SELECT pg_advisory_unlock_all()');
            pg_query($GLOBALS['connection'], "RESET search_path; DROP SCHEMA IF EXISTS {$this->schema} CASCADE");
            pg_close($this->holder);
            pg_close($GLOBALS['connection']);
            $GLOBALS['connection'] = null;
            exec('rm -rf ' . escapeshellarg($this->work));
        }
    }

    /** @return array{0: string, 1: array<string, string>} the raw output and the answer */
    private static function call(array $data, callable $invoice): array
    {
        ob_start();
        try {
            $answer = update_booking_payment($GLOBALS['db'], $data, $invoice);
        } finally {
            $out = (string)ob_get_clean();
        }
        return [$out, $answer];
    }

    private static function rows(string $sql): int
    {
        return (int)pg_fetch_result(pg_query($GLOBALS['connection'], $sql), 0, 0);
    }

    private static function noInvoice(): callable
    {
        return static function (int $orderId) {
            throw new LogicException("order $orderId must not be invoiced");
        };
    }

    public function testPaymentColumnsInAnotherSchemaDoNotCountForTheActiveOne(): void
    {
        $main = $GLOBALS['connection'];
        $other = $this->schema . '_other';
        pg_query($main, "CREATE SCHEMA $other");
        try {
            pg_query($main, "CREATE TABLE $other.rentalperiod (id serial PRIMARY KEY, payment_id varchar(100), payment_url varchar(500), payment_amount integer)");
            pg_query($main, "ALTER TABLE rentalperiod DROP COLUMN payment_id, DROP COLUMN payment_url, DROP COLUMN payment_amount");
            $this->assertFalse(rental_payment_ready($GLOBALS['db']), 'the other schema must not answer for the active one');
            pg_query($main, "ALTER TABLE rentalperiod ADD COLUMN payment_id varchar(100)");
            $this->assertFalse(rental_payment_ready($GLOBALS['db']), 'one of three columns is not ready');
            pg_query($main, "ALTER TABLE rentalperiod ADD COLUMN payment_url varchar(500)");
            $this->assertFalse(rental_payment_ready($GLOBALS['db']), 'without payment_amount (SST-913) it is not ready');
            pg_query($main, "ALTER TABLE rentalperiod ADD COLUMN payment_amount integer");
            $this->assertTrue(rental_payment_ready($GLOBALS['db']));
        } finally {
            pg_query($main, "DROP SCHEMA IF EXISTS $other CASCADE");
        }
    }

    public function testAFailedOrderDeleteAnswersPendingWithoutOutputAndKeepsBothRows(): void
    {
        for ($i = 1; $i <= 2; $i++) {
            [$out, $answer] = self::call(['id' => 1, 'status' => 'rejected'], self::noInvoice());
            $this->assertSame('', $out, "nothing in front of the JSON answer (attempt $i)");
            $this->assertSame(['status' => 'pending'], $answer);
            $this->assertSame(1, self::rows('SELECT count(*) FROM rentalperiod WHERE id = 1'), 'the booking is rolled back');
            $this->assertSame(1, self::rows('SELECT count(*) FROM ordrer WHERE id = 7'), 'the order is kept');
        }
        $this->assertStringContainsString('order 7 may not be deleted', (string)file_get_contents($this->work . '/php.log'), 'the failure is logged on the server');

        [$out, $answer] = self::call(['id' => 2, 'status' => 'rejected'], self::noInvoice());
        $this->assertSame(['', ['status' => 'deleted']], [$out, $answer], 'a normal reject still deletes');
        $this->assertSame(0, self::rows('SELECT count(*) FROM rentalperiod WHERE id = 2') + self::rows('SELECT count(*) FROM ordrer WHERE id = 8'));
    }

    public function testAFailedBookingDeleteAnswersPendingWithoutOutputAndKeepsBothRows(): void
    {
        $main = $GLOBALS['connection'];
        pg_query($main, "INSERT INTO ordrer VALUES (9, '')");
        pg_query($main, "INSERT INTO rentalperiod (id, order_id, expiry_time, payment_id) VALUES (4, 9, now() + interval '1 hour', '')");
        pg_query($main, "CREATE FUNCTION refuse_booking_delete() RETURNS trigger AS \$\$ BEGIN RAISE EXCEPTION 'booking % may not be deleted', OLD.id; END \$\$ LANGUAGE plpgsql");
        pg_query($main, "CREATE TRIGGER refuse_booking_delete BEFORE DELETE ON rentalperiod FOR EACH ROW WHEN (OLD.id = 4) EXECUTE FUNCTION refuse_booking_delete()");
        for ($i = 1; $i <= 2; $i++) {
            [$out, $answer] = self::call(['id' => 4, 'status' => 'rejected'], self::noInvoice());
            $this->assertSame('', $out, "nothing in front of the JSON answer (attempt $i)");
            $this->assertSame(['status' => 'pending'], $answer);
            $this->assertSame(1, self::rows('SELECT count(*) FROM rentalperiod WHERE id = 4 AND expiry_time IS NOT NULL'), 'the booking is kept pending');
            $this->assertSame(1, self::rows('SELECT count(*) FROM ordrer WHERE id = 9'), 'the order is kept');
            $this->assertSame(1, self::rows("SELECT count(*) FROM ordrer WHERE id = 9 AND fakturanr = ''"), 'nothing is invoiced');
        }
        $this->assertStringContainsString('booking 4 may not be deleted', (string)file_get_contents($this->work . '/php.log'), 'the failure is logged on the server');
        $this->assertSame(PGSQL_TRANSACTION_IDLE, pg_transaction_status($main), 'the failed transaction is rolled back, not left open');

        pg_query($main, 'DROP TRIGGER refuse_booking_delete ON rentalperiod');
        [$out, $answer] = self::call(['id' => 4, 'status' => 'rejected'], self::noInvoice());
        $this->assertSame(['', ['status' => 'deleted']], [$out, $answer], 'once the failure is gone, the reject deletes');
        $this->assertSame(0, self::rows('SELECT count(*) FROM rentalperiod WHERE id = 4') + self::rows('SELECT count(*) FROM ordrer WHERE id = 9'));
    }

    public function testAFailedLockQueryAnswersInvoiceFailedWithoutOutputAndCanBeRetried(): void
    {
        pg_query($this->holder, 'SELECT pg_advisory_lock(841, 8)');
        pg_query($GLOBALS['connection'], "SET lock_timeout = '200ms'");
        for ($i = 1; $i <= 2; $i++) {
            [$out, $answer] = self::call(['id' => 3, 'status' => 'approved'], self::noInvoice());
            $this->assertSame('', $out, "nothing in front of the JSON answer (attempt $i)");
            $this->assertSame(['status' => 'invoice_failed'], $answer);
        }
        pg_query($this->holder, 'SELECT pg_advisory_unlock(841, 8)');
        pg_query($GLOBALS['connection'], 'RESET lock_timeout');
        $invoiced = [];
        [$out, $answer] = self::call(['id' => 3, 'status' => 'approved'], static function (int $orderId) use (&$invoiced) {
            $invoiced[] = $orderId;
            pg_query($GLOBALS['connection'], "UPDATE ordrer SET fakturanr = '1001' WHERE id = $orderId");
            return $orderId;
        });
        $this->assertSame(['', ['status' => 'approved'], [8]], [$out, $answer, $invoiced], 'the retry invoices once');
    }

    /** @return array<string, array{string}> how the failed invoice attempt leaves its transaction */
    public static function abandonedTransactions(): array
    {
        return ['left open' => ['open'], 'left failed' => ['failed']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('abandonedTransactions')]
    public function testAnInvoiceThatThrowsInsideItsOwnTransactionIsRolledBackAndCanBeRetried(string $how): void
    {
        $main = ifset($GLOBALS, 'connection');
        for ($i = 1; $i <= 2; $i++) {
            $faults = [];
            [$out, $answer] = self::call(['id' => 3, 'status' => 'approved'], static function (int $orderId) use ($how, $main, &$faults) {
                // as fakturer_ordre(): opens a transaction, writes, then fails before its commit
                transaktion('begin');
                pg_query($main, "UPDATE ordrer SET fakturanr = 'partial' WHERE id = $orderId");
                if ($how === 'failed') {
                    // a failing statement without a PHP warning: the transaction is now aborted
                    pg_send_query($main, 'SELECT no_such_column FROM ordrer');
                    while (($result = pg_get_result($main)) !== false) {
                        $faults[] = pg_result_error_field($result, PGSQL_DIAG_SQLSTATE);
                    }
                    $faults[] = pg_transaction_status($main) === PGSQL_TRANSACTION_INERROR ? 'aborted' : 'not aborted';
                }
                throw new RuntimeException('invoice step failed');
            });
            $this->assertSame($how === 'failed' ? ['42703', 'aborted'] : [], $faults, 'the fault happened as intended (undefined column, transaction aborted)');
            $this->assertSame('', $out, "nothing in front of the JSON answer (attempt $i)");
            $this->assertSame(['status' => 'invoice_failed'], $answer);
            $this->assertSame(PGSQL_TRANSACTION_IDLE, pg_transaction_status($main), 'the attempt\'s transaction is rolled back');
            $this->assertSame(0, (int)ifset($GLOBALS, 'db_transaktion_depth', 0), 'the transaction bookkeeping is reset');
            $this->assertSame('t', pg_fetch_result(pg_query($this->holder, 'SELECT pg_try_advisory_lock(841, 8)'), 0, 0), 'another session gets the order lock while this connection is still open');
            pg_query($this->holder, 'SELECT pg_advisory_unlock(841, 8)');
            $this->assertSame(1, self::rows("SELECT count(*) FROM ordrer WHERE id = 8 AND fakturanr = ''"), 'the partial write is dropped');
            $this->assertSame(1, self::rows('SELECT count(*) FROM rentalperiod WHERE id = 3 AND expiry_time IS NULL'), 'the booking stays approved');
        }
        $this->assertStringContainsString('invoicing order 8 failed: invoice step failed', (string)file_get_contents($this->work . '/php.log'));

        $invoiced = [];
        $invoice = static function (int $orderId) use (&$invoiced, $main) {
            $invoiced[] = $orderId;
            pg_query($main, "UPDATE ordrer SET fakturanr = '1001' WHERE id = $orderId");
            return $orderId;
        };
        [$out, $answer] = self::call(['id' => 3, 'status' => 'approved'], $invoice);
        $this->assertSame(['', ['status' => 'approved'], [8]], [$out, $answer, $invoiced], 'the retry invoices once');
        [$out, $answer] = self::call(['id' => 3, 'status' => 'approved'], $invoice);
        $this->assertSame(['', ['status' => 'approved'], [8]], [$out, $answer, $invoiced], 'a repeated call does not invoice again');
    }

    /** @return array{0: string, 1: mixed} the output and the result of booking_bind_payment_link() */
    private static function bind(int $bookingId, array $link, ?int $amount = null): array
    {
        ob_start();
        try {
            $result = booking_bind_payment_link($bookingId, $link, $amount);
        } finally {
            $out = (string)ob_get_clean();
        }
        return [$out, $result];
    }

    public function testALinkIsBoundToAnOpenBookingOnceAndAConcurrentCallGetsTheFirstBinding(): void
    {
        $firstId = str_repeat('i', 100);
        $first = ['id' => $firstId, 'url' => 'https://pay.example/' . str_repeat('u', 480)];
        $this->assertSame(['', $first], self::bind(1, $first), 'the exact column limits fit');
        $this->assertSame(1, self::rows("SELECT count(*) FROM rentalperiod WHERE id = 1 AND payment_id = '$firstId' AND length(payment_url) = 500"));
        $this->assertSame(['', $first], self::bind(1, ['id' => 'pi_later', 'url' => 'https://pay.example/later']), 'a later call gets the binding the booking has');
        $this->assertSame(0, self::rows("SELECT count(*) FROM rentalperiod WHERE payment_id = 'pi_later'"));
    }

    public function testTheLinksAmountIsStoredWithTheBindingAndAConcurrentCallKeepsTheFirst(): void
    {
        $first = ['id' => 'pi_first', 'url' => 'https://pay.example/first'];
        $this->assertSame(['', $first], self::bind(1, $first, 15625));
        $this->assertSame(1, self::rows("SELECT count(*) FROM rentalperiod WHERE id = 1 AND payment_id = 'pi_first' AND payment_amount = 15625"));
        $this->assertSame(['', $first], self::bind(1, ['id' => 'pi_later', 'url' => 'https://pay.example/later'], 15750), 'a later call gets the first binding');
        $this->assertSame(1, self::rows("SELECT count(*) FROM rentalperiod WHERE id = 1 AND payment_amount = 15625"), 'and its amount');
    }

    public function testAClosedBookingGetsNoBinding(): void
    {
        // booking 3 is approved (expiry_time NULL)
        $this->assertSame(['', 'closed'], self::bind(3, ['id' => 'pi_new', 'url' => 'https://pay.example/new']));
        $this->assertSame(1, self::rows("SELECT count(*) FROM rentalperiod WHERE id = 3 AND payment_id = 'pi_3'"), 'the existing payment is kept');
        $this->assertSame(['', 'closed'], self::bind(99, ['id' => 'pi_new', 'url' => 'https://pay.example/new']), 'a deleted booking');
    }

    public function testABindingThatCannotBeWrittenFailsWithoutOutput(): void
    {
        $main = ifset($GLOBALS, 'connection');
        for ($i = 1; $i <= 2; $i++) {
            // one byte over the column limits: PostgreSQL refuses it, nothing is cut short
            $this->assertSame(['', 'failed'], self::bind(1, ['id' => str_repeat('i', 101), 'url' => 'https://pay.example/ok']), "too long id (attempt $i)");
            $this->assertSame(['', 'failed'], self::bind(1, ['id' => 'pi_ok', 'url' => 'https://pay.example/' . str_repeat('u', 481)]), "too long link (attempt $i)");
        }
        pg_query($main, "CREATE FUNCTION refuse_binding() RETURNS trigger AS \$\$ BEGIN RAISE EXCEPTION 'booking % may not be bound', OLD.id; END \$\$ LANGUAGE plpgsql");
        pg_query($main, "CREATE TRIGGER refuse_binding BEFORE UPDATE ON rentalperiod FOR EACH ROW WHEN (OLD.id = 2) EXECUTE FUNCTION refuse_binding()");
        for ($i = 1; $i <= 2; $i++) {
            $this->assertSame(['', 'failed'], self::bind(2, ['id' => 'pi_ok', 'url' => 'https://pay.example/ok']), "refused write (attempt $i)");
        }
        $this->assertSame(PGSQL_TRANSACTION_IDLE, pg_transaction_status($main));
        $this->assertSame(2, self::rows("SELECT count(*) FROM rentalperiod WHERE id IN (1, 2) AND payment_id = '' AND payment_url IS NULL"), 'nothing was bound');
        $log = (string)file_get_contents($this->work . '/php.log');
        $this->assertStringContainsString('booking 2 may not be bound', $log, 'the failure is logged on the server');
    }

    /** Gives the fixture order 7 a header and two half lines (posnr 1 and -2) for momsupdat(), and loads includes/ordrefunc.php. */
    private static function previewFixture(): void
    {
        $main = ifset($GLOBALS, 'connection');
        pg_query($main, "ALTER TABLE ordrer ADD COLUMN art varchar(2), ADD COLUMN momssats numeric(15,3), ADD COLUMN sum numeric(15,3), ADD COLUMN moms numeric(15,3), ADD COLUMN valuta varchar(3), ADD COLUMN ordredate date, ADD COLUMN procenttillag numeric(15,3) DEFAULT 0");
        pg_query($main, "UPDATE ordrer SET art = 'DO', momssats = 25, sum = 125, moms = 31.25, valuta = 'DKK' WHERE id = 7");
        pg_query($main, "CREATE TABLE ordrelinjer (id serial PRIMARY KEY, ordre_id integer, posnr integer, vare_id integer, bogf_konto integer, vat_account integer,"
            . " antal numeric(15,3), pris numeric(15,3), rabat numeric(15,3), rabatart varchar(10), procent numeric(15,3), momssats numeric(15,3),"
            . " momsfri varchar(2), omvbet varchar(2), samlevare varchar(2), saet integer, projekt varchar(20))");
        pg_query($main, "INSERT INTO ordrelinjer (ordre_id, posnr, vare_id, bogf_konto, antal, pris, rabat, rabatart, procent, momssats, momsfri, omvbet, samlevare, saet, projekt)"
            . " VALUES (7, 1, 3, 1010, 0.5, 125, 0, '', 100, 25, '', '', '', 0, ''), (7, -2, 3, 1010, 0.5, 125, 0, '', 100, 25, '', '', '', 0, '')");
        require_once __DIR__ . '/../../includes/ordrefunc.php';
        // the account's base currency, as api.php sets it from settings before invoicing (this schema has no settings table)
        $GLOBALS['baseCurrency'] = 'DKK';
    }

    /** @return array{0: string, 1: mixed, 2: list<string>} the output, the result of booking_invoice_preview() and the PHP warnings it raised */
    private static function preview(int $orderId): array
    {
        $warnings = [];
        // A refused statement makes pg_query() in db_modify() warn; the test records it and checks it, it is expected here
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            // a warning the code silences itself (@pg_query() in booking_query_quiet()) is not printed by PHP either
            if (!(error_reporting() & $level)) {
                return true;
            }
            $warnings[] = $message;
            return true;
        }, E_WARNING);
        ob_start();
        try {
            $result = booking_invoice_preview($orderId);
        } finally {
            $out = (string)ob_get_clean();
            restore_error_handler();
        }
        return [$out, $result, $warnings];
    }

    public function testThePreviewGivesMomsupdatsAmountAndChangesNothing(): void
    {
        // Codex round 22 (SST-913): momsupdat() counts only posnr >= 0, so the stored 156.25 would be invoiced at 78.13
        self::previewFixture();
        [$out, $preview, $warnings] = self::preview(7);
        $this->assertSame(['', []], [$out, $warnings]);
        $this->assertSame(7813, ifset($preview, 'amount'));
        $this->assertSame(PGSQL_TRANSACTION_IDLE, pg_transaction_status(ifset($GLOBALS, 'connection')), 'the preview transaction is closed');
        $this->assertSame(1, self::rows("SELECT count(*) FROM ordrer WHERE id = 7 AND sum = 125 AND moms = 31.25"), 'the stored header is kept');
    }

    public function testAFailedWriteInThePreviewIsAnsweredAndRolledBack(): void
    {
        // Codex round 23 (SST-913): db_modify() stopped the request on a failed write, before the rollback and the JSON answer
        self::previewFixture();
        $main = ifset($GLOBALS, 'connection');
        pg_query($main, "CREATE FUNCTION refuse_header() RETURNS trigger AS \$\$ BEGIN RAISE EXCEPTION 'order % header may not change', OLD.id; END \$\$ LANGUAGE plpgsql");
        pg_query($main, "CREATE TRIGGER refuse_header BEFORE UPDATE ON ordrer FOR EACH ROW WHEN (OLD.id = 7) EXECUTE FUNCTION refuse_header()");
        $webserviceBefore = ifset($GLOBALS, 'webservice');
        for ($i = 1; $i <= 2; $i++) {
            [$out, $preview] = self::preview(7);
            $this->assertNull($preview, "no preview (attempt $i)");
            $this->assertSame('', $out, "nothing printed in front of the JSON answer (attempt $i)");
            $this->assertSame(PGSQL_TRANSACTION_IDLE, pg_transaction_status($main), "rolled back (attempt $i)");
        }
        $this->assertSame($webserviceBefore, ifset($GLOBALS, 'webservice'), 'the db_modify() mode is restored');
        $this->assertSame(1, self::rows("SELECT count(*) FROM ordrer WHERE id = 7 AND sum = 125 AND moms = 31.25"), 'the stored header is kept');
        $log = (string)file_get_contents($this->work . '/php.log');
        $this->assertStringContainsString('booking_invoice_preview: momsupdat() for order 7 answered: Database write failed', $log);
    }

    public function testAnOrderWithAStaleLineVatGetsNoPreview(): void
    {
        // Codex round 24 (SST-913): an item line at 0 % under a 125 + 31.25 header; momsupdat() would quietly set it to 25 %,
        // but fakturer_ordre() refuses the order before momsupdat() runs, so the link must not be handed out either
        self::previewFixture();
        $main = ifset($GLOBALS, 'connection');
        pg_query($main, "UPDATE ordrelinjer SET momssats = 0 WHERE ordre_id = 7");
        [$out, $preview, $warnings] = self::preview(7);
        $this->assertSame([null, '', []], [$preview, $out, $warnings]);
        $this->assertSame(PGSQL_TRANSACTION_IDLE, pg_transaction_status($main));
        $this->assertSame(2, self::rows("SELECT count(*) FROM ordrelinjer WHERE ordre_id = 7 AND momssats = 0"), 'the lines are left as they are');
        $this->assertStringContainsString('order 7 would not be invoiced: Error in amount', (string)file_get_contents($this->work . '/php.log'));
    }

    public function testAReadTimeoutInThePreviewIsAnsweredWithoutOutput(): void
    {
        // Codex round 25 (SST-913): a lock timeout on the item lines printed db_select()'s warning and error page before
        // the link page's JSON; now the read is quiet (logged), the preview answers null, and a later request works
        self::previewFixture();
        $main = ifset($GLOBALS, 'connection');
        pg_query($this->holder, "BEGIN");
        pg_query($this->holder, "LOCK TABLE ordrelinjer IN ACCESS EXCLUSIVE MODE");
        pg_query($main, "SET lock_timeout = '500ms'");
        try {
            for ($i = 1; $i <= 2; $i++) {
                [$out, $preview, $warnings] = self::preview(7);
                $this->assertSame([null, '', []], [$preview, $out, $warnings], "refused quietly (attempt $i)");
                $this->assertSame(PGSQL_TRANSACTION_IDLE, pg_transaction_status($main), "connection idle (attempt $i)");
            }
        } finally {
            pg_query($this->holder, "ROLLBACK");
            pg_query($main, "RESET lock_timeout");
        }
        $this->assertStringContainsString('booking_invoice_preview: order 7 could not be locked for the preview', (string)file_get_contents($this->work . '/php.log'));
        [$out, $preview] = self::preview(7);
        $this->assertSame(['', 7813], [$out, ifset($preview, 'amount')], 'once the lock is gone the preview works again');
        $this->assertSame(1, self::rows("SELECT count(*) FROM ordrer WHERE id = 7 AND sum = 125 AND moms = 31.25"), 'the stored header is kept');
    }

    public function testARowLockHeldElsewhereStopsThePreviewBeforeMomsupdat(): void
    {
        // Codex round 26 (SST-913): momsupdat()'s own reads go through db_select(), which prints (and on a repeat stops the
        // request); the preview first locks the order quietly, so another session's lock is answered before momsupdat() runs
        self::previewFixture();
        $main = ifset($GLOBALS, 'connection');
        pg_query($this->holder, "BEGIN");
        pg_query($this->holder, "SELECT id FROM ordrer WHERE id = 7 FOR UPDATE");
        // no lock timeout on the session (PostgreSQL's default waits for ever): the preview sets its own, 5 seconds
        pg_query($main, "SET lock_timeout = 0");
        try {
            for ($i = 1; $i <= 2; $i++) {
                $started = microtime(true);
                [$out, $preview, $warnings] = self::preview(7);
                $waited = microtime(true) - $started;
                $this->assertSame([null, '', []], [$preview, $out, $warnings], "refused quietly (attempt $i)");
                $this->assertSame(PGSQL_TRANSACTION_IDLE, pg_transaction_status($main), "rolled back (attempt $i)");
                $this->assertGreaterThanOrEqual(4.5, $waited, "it waited for the lock (attempt $i)");
                $this->assertLessThan(15.0, $waited, "it stopped waiting by itself (attempt $i)");
            }
        } finally {
            pg_query($this->holder, "ROLLBACK");
            pg_query($main, "RESET lock_timeout");
        }
        $this->assertStringContainsString('booking_invoice_preview: order 7 could not be locked for the preview', (string)file_get_contents($this->work . '/php.log'));
        [$out, $preview] = self::preview(7);
        $this->assertSame(['', 7813], [$out, ifset($preview, 'amount')], 'without the other lock the preview works');
    }

    public function testAVatChangeCommittedWhileThePreviewWaitsIsSeen(): void
    {
        // Codex round 27 (SST-913): another session sets the item lines to 0 % VAT and commits while the preview waits for
        // its lock; the preview locks first and checks after, so it sees the committed 0 % and refuses
        self::previewFixture();
        $main = ifset($GLOBALS, 'connection');
        pg_query($this->holder, "BEGIN");
        pg_query($this->holder, "UPDATE ordrelinjer SET momssats = 0 WHERE ordre_id = 7");
        // the other session commits one second from now, while this one waits for the lines
        pg_send_query($this->holder, "SELECT pg_sleep(1); COMMIT");
        pg_query($main, "SET lock_timeout = '20s'");
        try {
            [$out, $preview, $warnings] = self::preview(7);
        } finally {
            while (pg_get_result($this->holder)) {
                // drain the other session's answers
            }
            pg_query($main, "RESET lock_timeout");
        }
        $this->assertSame([null, '', []], [$preview, $out, $warnings]);
        $this->assertSame(PGSQL_TRANSACTION_IDLE, pg_transaction_status($main));
        $this->assertSame(2, self::rows("SELECT count(*) FROM ordrelinjer WHERE ordre_id = 7 AND momssats = 0"), 'the committed change is kept');
        $this->assertStringContainsString('order 7 would not be invoiced: Error in amount', (string)file_get_contents($this->work . '/php.log'));
    }

    public function testLinesOnOneAccountWithTwoVatAccountsAreUnbalanced(): void
    {
        // Codex round 30 (SST-913): both halves on sales account 1010, the second with VAT account 2020; bogfor_nu() leaves
        // the second out, so its own dry run (forkontrolPosteringsbalance()) reports a difference and no link may be made
        self::previewFixture();
        $main = ifset($GLOBALS, 'connection');
        pg_query($main, "UPDATE ordrelinjer SET posnr = 1, vat_account = CASE WHEN id = (SELECT max(id) FROM ordrelinjer WHERE ordre_id = 7) THEN 2020 ELSE NULL END WHERE ordre_id = 7");
        [$out, $preview, $warnings] = self::preview(7);
        $this->assertSame(['', []], [$out, $warnings]);
        $this->assertSame([15625, 15625, 'unbalanced'], [ifset($preview, 'charge'), ifset($preview, 'amount'), ifset($preview, 'posting')]);
        $this->assertSame(PGSQL_TRANSACTION_IDLE, pg_transaction_status($main));
        $this->assertStringContainsString('booking_invoice_preview: order 7 would not post: difference', (string)file_get_contents($this->work . '/php.log'));
        pg_query($main, "UPDATE ordrelinjer SET vat_account = NULL WHERE ordre_id = 7");
        [, $preview] = self::preview(7);
        $this->assertSame('ok', ifset($preview, 'posting'), 'one VAT account: posted together');
    }

    public function testAnOrderInAClosedVatPeriodGetsNoPreviewAmountUntilTheMonthIsReopened(): void
    {
        // Codex round 46 (SST-913): fakturer_ordre() invoices on the order date and bogfor() refuses a closed month
        self::previewFixture();
        $main = ifset($GLOBALS, 'connection');
        pg_query($main, "UPDATE ordrer SET ordredate = '2026-11-20' WHERE id = 7");
        pg_query($main, "CREATE TABLE moms_periode_luk (id serial PRIMARY KEY, kalender_aar integer, kalender_maaned integer, status varchar(10))");
        pg_query($main, "INSERT INTO moms_periode_luk (kalender_aar, kalender_maaned, status) VALUES (2026, 10, 'closed'), (2026, 11, 'closed'), (2026, 12, 'open')");
        [$out, $preview, $warnings] = self::preview(7);
        $this->assertSame(['', []], [$out, $warnings]);
        $this->assertSame(['the VAT period 11-2026 is closed for posting', null], [ifset($preview, 'period_error'), ifset($preview, 'amount')]);
        $this->assertSame(PGSQL_TRANSACTION_IDLE, pg_transaction_status($main));
        $this->assertSame(1, self::rows("SELECT count(*) FROM ordrer WHERE id = 7 AND sum = 125 AND moms = 31.25"), 'the stored header is kept');
        pg_query($main, "UPDATE moms_periode_luk SET status = 'open' WHERE kalender_maaned = 11");
        [$out, $preview, $warnings] = self::preview(7);
        $this->assertSame(['', [], '', 7813], [$out, $warnings, ifset($preview, 'period_error'), ifset($preview, 'amount')]);
    }
}
