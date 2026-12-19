<?php
// tests/characterization/rental/ExpiredHoldCleanupTest.test.php
//
// SST-946: rental/rental.php removes the expired holds of the booking pages on every staff request
// (cleanUpExpiredBookings(), booking_cleanup_expired_holds() in includes/vibrantPayment.php). A hold gets its payment
// bound (rentalperiod.payment_id) when the customer reaches Vibrant's page, before paying, so an expired hold with a
// payment is decided by Vibrant: paid is kept (no longer expires, not invoiced here); failed or cancelled goes; unpaid
// goes an hour after the expiry; without an answer it stays. A hold that goes takes its order and the order's lines.
// Vibrant is the loopback mock (support/VibrantMock.php), which answers by the payment id.
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261217 CL/SS SST-946 Created.
// 20261217 CL/SS SST-946 CodeRabbit on PR #1400: a 4xx for one payment does not hold back the holds after it, and an order staff invoices while the clean-up runs keeps its hold and lines.
// 20261217 CL/SS SST-946 CodeRabbit on PR #1400: the concurrency test fails when the staff request errors, not only when its rows change.
// 20261217 CL/SS SST-946 momocoder14 on PR #1400: several payments Vibrant refuses don't hold back the holds after them, and without a key a hold with a payment goes after the hour.
// 20261218 CL/SS SST-946 CodeRabbit and a Claude review on PR #1400: a later request reaches the holds that 8 refusals or an unanswered hold kept the first one from (payment_checked).

declare(strict_types=1);

require_once __DIR__ . '/../support/CharacterizationTestCase.php';
require_once __DIR__ . '/support/VibrantMock.php';

final class ExpiredHoldCleanupTest extends CharacterizationTestCase
{
    private static int $from = 0;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        // includes/betweenUpdates.php adds them at login, includes/opretfunc.php for a new account
        self::rows('ALTER TABLE rentalperiod ADD COLUMN IF NOT EXISTS payment_id varchar(100), ADD COLUMN IF NOT EXISTS payment_url varchar(500), ADD COLUMN IF NOT EXISTS payment_checked bigint');
        self::rows("INSERT INTO rentalpayment (id, apikey) VALUES (1, 'chartest') ON CONFLICT (id) DO UPDATE SET apikey = 'chartest'");
        VibrantMock::start();
    }

    public static function tearDownAfterClass(): void
    {
        VibrantMock::stop();
        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        self::rows('DELETE FROM rentalperiod');
    }

    /** The staff page in the Danish time the page compares the expiry in (includes/online.php). */
    private static function at(string $when): string
    {
        return (new DateTime($when, new DateTimeZone('Europe/Copenhagen')))->format('Y-m-d H:i:s');
    }

    /** A hold that expired (or expires) at $expiry, with an order of 2 lines unless $order is given, and $payment bound. */
    private function hold(string $expiry, ?string $payment = null, ?int $order = null): array
    {
        if ($order === null) {
            $item = self::$fx->item();
            $order = (int)self::$fx->order(self::$fx->debtor(), [['item' => $item, 'antal' => 1, 'pris' => 100.00], ['item' => $item, 'antal' => 1, 'pris' => 50.00]])['id'];
        }
        self::$from += 7 * 86400;
        $id = (int)self::one(
            'INSERT INTO rentalperiod (item_id, cust_id, rt_from, rt_to, order_id, expiry_time, payment_id, payment_url)
             VALUES (1, 1, $1, $2, $3, $4, $5, $6) RETURNING id',
            [1900000000 + self::$from, 1900000000 + self::$from + 6 * 86400, $order, self::at($expiry), $payment, $payment === null ? null : 'https://pay.example/' . $payment]
        )['id'];
        return ['hold' => $id, 'order' => $order];
    }

    private function staffRequest(): void
    {
        $res = $this->runChildJson('run_rental_api.php', ['getRemoteLink', CharacterizationEnv::sessionId(), 'localhost:5000', 'http']);
        $this->assertIsString(json_decode((string)$res['body'], true), 'the staff page answered after its clean-up; it said: ' . $res['body']);
    }

    private static function rowCount(string $sql, int $id): int
    {
        return (int)self::one($sql, [$id])['n'];
    }

    private function assertGone(array $made, string $why): void
    {
        $this->assertSame(0, self::rowCount('SELECT count(*) AS n FROM rentalperiod WHERE id = $1', $made['hold']), "the hold goes: $why");
        $this->assertSame(0, self::rowCount('SELECT count(*) AS n FROM ordrer WHERE id = $1', $made['order']), "its order goes: $why");
        $this->assertSame(0, self::rowCount('SELECT count(*) AS n FROM ordrelinjer WHERE ordre_id = $1', $made['order']), "and its lines: $why");
    }

    private function assertKept(array $made, bool $expires, string $why): void
    {
        $row = self::one('SELECT expiry_time FROM rentalperiod WHERE id = $1', [$made['hold']]);
        $this->assertNotNull($row, "the hold stays: $why");
        $this->assertSame($expires, $row['expiry_time'] !== null, $expires ? "it still expires: $why" : "it no longer expires: $why");
        $this->assertSame(2, self::rowCount('SELECT count(*) AS n FROM ordrelinjer WHERE ordre_id = $1', $made['order']), "its order and lines stay: $why");
    }

    public function test_an_expired_hold_without_a_payment_goes_with_its_order(): void
    {
        $made = $this->hold('-20 minutes');
        $this->staffRequest();
        $this->assertGone($made, 'no payment was bound');
    }

    public function test_a_hold_whose_payment_failed_goes_with_its_order(): void
    {
        $made = $this->hold('-20 minutes', 'pi_failed_1');
        $this->staffRequest();
        $this->assertGone($made, 'Vibrant says the payment failed');
    }

    public function test_an_unpaid_payment_keeps_its_hold_for_an_hour_after_the_expiry(): void
    {
        $recent = $this->hold('-20 minutes', 'pi_unpaid_1');
        $old = $this->hold('-3 hours', 'pi_unpaid_2');
        $this->staffRequest();
        $this->assertKept($recent, true, 'the customer may still be paying');
        $this->assertGone($old, 'still unpaid an hour after the expiry: the customer left the payment page');
    }

    public function test_a_payment_that_succeeded_after_the_expiry_keeps_its_hold_and_does_not_invoice(): void
    {
        $made = $this->hold('-3 hours', 'pi_paid_1');
        $this->staffRequest();
        $this->assertKept($made, false, 'the customer paid');
        $order = self::one('SELECT status, fakturanr FROM ordrer WHERE id = $1', [$made['order']]);
        $this->assertLessThan(3, (int)$order['status'], 'not invoiced by the clean-up');
        $this->assertSame('', trim((string)$order['fakturanr']), 'no invoice number');
    }

    public function test_without_an_answer_from_vibrant_the_hold_stays(): void
    {
        $made = $this->hold('-3 hours', 'pi_down_1');
        $this->staffRequest();
        $this->assertKept($made, true, 'Vibrant did not answer; a later request asks again');
    }

    public function test_an_order_another_booking_points_at_stays(): void
    {
        $made = $this->hold('-20 minutes');
        $other = $this->hold('+2 days', null, $made['order']);
        $this->staffRequest();
        $this->assertSame(0, self::rowCount('SELECT count(*) AS n FROM rentalperiod WHERE id = $1', $made['hold']), 'the expired hold goes');
        $this->assertKept($other, true, 'the order belongs to another booking too');
    }

    public function test_vibrant_is_asked_about_at_most_two_holds_per_request(): void
    {
        $holds = [$this->hold('-30 minutes', 'pi_failed_2'), $this->hold('-25 minutes', 'pi_failed_3'), $this->hold('-20 minutes', 'pi_failed_4')];
        $this->staffRequest();
        $this->assertSame(1, (int)self::one('SELECT count(*) AS n FROM rentalperiod')['n'], 'two asked about and gone, the newest waits');
        $this->staffRequest();
        foreach ($holds as $made) {
            $this->assertGone($made, 'asked about by the next request');
        }
    }

    public function test_after_a_hold_vibrant_did_not_answer_for_the_rest_wait(): void
    {
        $down = $this->hold('-3 hours', 'pi_down_2');
        $failed = $this->hold('-2 hours', 'pi_failed_6');
        $this->staffRequest();
        $this->assertKept($down, true, 'Vibrant did not answer');
        $this->assertKept($failed, true, 'not asked about while Vibrant does not answer; a later request asks');
    }

    public function test_a_payment_vibrant_refuses_does_not_hold_back_the_holds_after_it(): void
    {
        $gone = $this->hold('-3 hours', 'pi_gone_1');
        $failed = $this->hold('-2 hours', 'pi_failed_7');
        $this->staffRequest();
        $this->assertKept($gone, true, 'Vibrant answers 404 for its payment, which decides nothing');
        $this->assertGone($failed, 'the 404 was an answer, so the next hold is asked about');
    }

    public function test_payments_vibrant_keeps_refusing_do_not_hold_back_the_holds_after_them(): void
    {
        $gone = [$this->hold('-4 hours', 'pi_gone_2'), $this->hold('-3 hours', 'pi_gone_3'), $this->hold('-170 minutes', 'pi_gone_4')];
        $failed = $this->hold('-2 hours', 'pi_failed_8');
        $this->staffRequest();
        foreach ($gone as $made) {
            $this->assertKept($made, true, 'Vibrant answers 404 for its payment, which decides nothing');
        }
        $this->assertGone($failed, 'refused payments use none of the two lookups, so the hold after them is asked about');
    }

    public function test_without_a_vibrant_key_a_hold_with_a_payment_goes_an_hour_after_its_expiry(): void
    {
        self::rows("UPDATE rentalpayment SET apikey = '' WHERE id = 1");
        try {
            $recent = $this->hold('-20 minutes', 'pi_succeeded_nokey_1');
            $old = $this->hold('-3 hours', 'pi_succeeded_nokey_2');
            $this->staffRequest();
            $this->assertKept($recent, true, 'no key to ask Vibrant with: kept for the hour, as an unpaid one');
            $this->assertGone($old, 'without a key no payment can be confirmed, so the hold goes after the hour as before this PR at expiry');
        } finally {
            self::rows("UPDATE rentalpayment SET apikey = 'chartest' WHERE id = 1");
        }
    }

    /** CodeRabbit on PR #1400: more refused payments than one request takes (8) used to keep the holds behind them from ever being asked about. */
    public function test_more_refused_payments_than_one_request_takes_still_let_a_later_request_reach_the_rest(): void
    {
        $gone = [];
        for ($i = 0; $i < 9; $i++) {
            $gone[] = $this->hold('-' . (5 * 60 - $i) . ' minutes', 'pi_gone_many_' . $i);
        }
        $failed = $this->hold('-2 hours', 'pi_failed_9');
        $this->staffRequest();
        $this->assertKept($failed, true, 'the first request stops after 8 refusals, before it');
        $this->staffRequest();
        $this->assertGone($failed, 'the next request starts with the holds not asked about yet');
        foreach ($gone as $made) {
            $this->assertKept($made, true, 'a refused payment decides nothing');
        }
    }

    /** The Claude review: a hold Vibrant never answers for used to stop every request before the holds after it. */
    public function test_a_hold_vibrant_never_answers_for_does_not_stop_the_next_request_at_it(): void
    {
        $down = $this->hold('-3 hours', 'pi_down_3');
        $failed = $this->hold('-2 hours', 'pi_failed_10');
        $this->staffRequest();
        $this->assertKept($failed, true, 'the first request stops after the unanswered hold');
        $this->staffRequest();
        $this->assertGone($failed, 'the next request asks about it first, as it was asked about least recently');
        $this->assertKept($down, true, 'still no answer for it');
    }

    public function test_before_the_update_has_added_payment_checked_the_cleanup_works_as_before(): void
    {
        self::rows('ALTER TABLE rentalperiod DROP COLUMN payment_checked');
        try {
            $failed = $this->hold('-2 hours', 'pi_failed_11');
            $this->staffRequest();
            $this->assertGone($failed, 'asked about oldest first, as before');
        } finally {
            self::rows('ALTER TABLE rentalperiod ADD COLUMN IF NOT EXISTS payment_checked bigint');
        }
    }

    public function test_the_update_step_adds_payment_checked_once_and_only_where_rentalperiod_is(): void
    {
        self::rows('ALTER TABLE rentalperiod DROP COLUMN IF EXISTS payment_checked');
        try {
            $this->assertTrue($this->schemaStep(), 'added');
            $this->assertFalse($this->schemaStep(), 'no change on a repeat');
            self::rows('ALTER TABLE rentalperiod RENAME TO rentalperiod_away');
            try {
                $this->assertFalse($this->schemaStep(), 'an account without rental gets nothing');
                $this->assertNull(self::one("SELECT 1 AS x FROM information_schema.tables WHERE table_schema = current_schema() AND table_name = 'rentalperiod'"), 'and no rentalperiod table');
            } finally {
                self::rows('ALTER TABLE rentalperiod_away RENAME TO rentalperiod');
            }
        } finally {
            self::rows('ALTER TABLE rentalperiod ADD COLUMN IF NOT EXISTS payment_checked bigint');
        }
    }

    private function schemaStep(): bool
    {
        return (bool)$this->runChildJson('run_rental_payment_checked_schema.php', [CharacterizationEnv::testDb()])['result'];
    }

    /**
     * Staff invoices the hold's order while the clean-up runs: the order row is updated in a transaction that has not
     * committed yet. The clean-up waits for it, then sees the order invoiced and keeps the hold, the order and its lines.
     */
    public function test_an_order_staff_invoices_while_the_cleanup_runs_keeps_its_hold_and_lines(): void
    {
        $made = $this->hold('-20 minutes');
        $staff = CharacterizationEnv::connect(CharacterizationEnv::testDb());
        $observer = CharacterizationEnv::connect(CharacterizationEnv::testDb());
        try {
            CharacterizationEnv::rows($staff, 'BEGIN');
            CharacterizationEnv::rows($staff, "UPDATE ordrer SET status = 3, fakturanr = 'T946' WHERE id = $1", [$made['order']]);
            $err = tmpfile();
            $cmd = [PHP_BINARY, dirname(__DIR__) . '/support/run_rental_api.php', 'getRemoteLink', CharacterizationEnv::sessionId(), 'localhost:5000', 'http'];
            $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => $err], $pipes);
            $this->assertIsResource($proc, 'could not start the staff request');
            fclose($pipes[0]);
            $deadline = microtime(true) + 30;
            $waits = "SELECT count(*) AS n FROM pg_stat_activity WHERE datname = $1 AND wait_event_type = 'Lock'";
            while ((int)CharacterizationEnv::one($observer, $waits, [CharacterizationEnv::testDb()])['n'] < 1) {
                $this->assertTrue(proc_get_status($proc)['running'], 'the clean-up went ahead without waiting for the order being invoiced');
                $this->assertLessThan($deadline, microtime(true), 'the staff request never waited for the order');
                usleep(20000);
            }
            CharacterizationEnv::rows($staff, 'COMMIT');
            $out = (string)stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            $exit = proc_close($proc);
            rewind($err);
            $stderr = (string)stream_get_contents($err);
            fclose($err);
            $lines = array_values(array_filter(explode("\n", trim($out))));
            $res = $lines !== [] ? json_decode(end($lines), true) : null;
            $this->assertSame(0, $exit, "the staff request finished without an error.\nstdout: $out\nstderr: $stderr");
            $this->assertIsArray($res, "the staff request reported its answer.\nstdout: $out\nstderr: $stderr");
            $this->assertIsString(json_decode((string)$res['body'], true), 'the staff page answered after its clean-up; it said: ' . $res['body'] . "\nstderr: $stderr");
        } finally {
            pg_close($staff);
            pg_close($observer);
        }
        $this->assertSame(1, self::rowCount('SELECT count(*) AS n FROM rentalperiod WHERE id = $1', $made['hold']), 'the hold of the invoiced order stays');
        $this->assertSame(2, self::rowCount('SELECT count(*) AS n FROM ordrelinjer WHERE ordre_id = $1', $made['order']), 'the invoiced order keeps its lines');
        $this->assertSame('3', self::one('SELECT status FROM ordrer WHERE id = $1', [$made['order']])['status']);
    }

    public function test_a_hold_that_has_not_expired_stays_as_it_is(): void
    {
        $made = $this->hold('+2 days', 'pi_failed_5');
        $this->staffRequest();
        $this->assertKept($made, true, 'it has not expired');
    }
}
