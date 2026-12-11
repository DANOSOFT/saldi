<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

// 20261210 CL/MMR SST-1045 Created. Whether Mit salg's payment link and confirmation mail may act on a booking for the
//                 session (mySaleBookingAccess(), mysale/shopLookup.php), and the read-only session those pages read
//                 (rental_booking_session_read(), includes/stdFunc/rentalBookingCustomer.php). No database: the booking's
//                 customer comes from a stand-in for rental_booking_cust_id().
//                 tests/characterization/rental/PublicBookingLinkMailTest.test.php drives the pages themselves.

require_once __DIR__ . '/../../includes/std_func.php'; // ifset() for mySaleBookingAccess()
require_once __DIR__ . '/../../mysale/shopLookup.php';

final class mySaleBookingAccess extends TestCase
{
    private const DB = 'saldi_7';
    private const SID = 'sess-abc';
    private const BOOKING = 41;
    private const CUSTOMER = 12;

    /** A Mit salg session signed in as the customer at saldi_7 that made booking 41 through Mit salg. */
    private static function session(): array
    {
        $session = [];
        mySaleSignIn($session, self::SID, (string) self::CUSTOMER, self::DB);
        rental_booking_note($session, rental_booking_mysale_notes(self::DB), self::BOOKING);
        return $session;
    }

    /** @param list<int> $asked */
    private static function customerOf(int $customer, array &$asked): callable
    {
        return function ($bookingId) use ($customer, &$asked) {
            $asked[] = $bookingId;
            return $customer;
        };
    }

    public function test_the_session_that_made_the_booking_while_its_customer_is_signed_in_may_act(): void
    {
        $asked = [];
        $this->assertSame('ok', mySaleBookingAccess(self::session(), self::SID, self::BOOKING, self::DB, self::customerOf(self::CUSTOMER, $asked)));
        $this->assertSame([self::BOOKING], $asked, 'the customer of the booking is asked about');
        $this->assertSame('ok', mySaleBookingAccess(self::session(), self::SID, (string) self::BOOKING, self::DB, self::customerOf(self::CUSTOMER, $asked)), 'the id as digits');
    }

    public function test_a_booking_the_session_did_not_make_is_unknown_and_its_customer_is_not_asked_for(): void
    {
        $asked = [];
        $this->assertSame('unknown', mySaleBookingAccess(self::session(), self::SID, 42, self::DB, self::customerOf(self::CUSTOMER, $asked)));
        $this->assertSame('unknown', mySaleBookingAccess([], self::SID, self::BOOKING, self::DB, self::customerOf(self::CUSTOMER, $asked)), 'no session');
        $this->assertSame([], $asked, 'nothing is read about a booking that is not the session\'s');
    }

    public function test_a_booking_the_session_made_through_the_booking_page_is_unknown_to_mit_salg(): void
    {
        $session = [];
        mySaleSignIn($session, self::SID, (string) self::CUSTOMER, self::DB);
        rental_booking_note($session, self::DB, self::BOOKING); // remoteBooking/api.php keeps it under the database name
        $asked = [];
        $this->assertSame('unknown', mySaleBookingAccess($session, self::SID, self::BOOKING, self::DB, self::customerOf(self::CUSTOMER, $asked)));
    }

    public function test_the_same_booking_id_at_another_regnskab_is_unknown(): void
    {
        $asked = [];
        $this->assertSame('unknown', mySaleBookingAccess(self::session(), self::SID, self::BOOKING, 'saldi_8', self::customerOf(self::CUSTOMER, $asked)));
    }

    /** @return array<string, array{mixed}> */
    public static function notBookingIds(): array
    {
        return ['a list' => [[41]], 'a float' => [41.5], 'true' => [true], 'text' => ['41abc'], 'padded' => [' 41'], 'null' => [null]];
    }

    #[DataProvider('notBookingIds')]
    public function test_an_id_that_is_not_a_booking_id_is_unknown(mixed $id): void
    {
        $asked = [];
        $this->assertSame('unknown', mySaleBookingAccess(self::session(), self::SID, $id, self::DB, self::customerOf(self::CUSTOMER, $asked)));
        $this->assertSame([], $asked);
    }

    public function test_the_session_is_signed_out_when_another_customer_is_signed_in(): void
    {
        $asked = [];
        $this->assertSame('signed_out', mySaleBookingAccess(self::session(), self::SID, self::BOOKING, self::DB, self::customerOf(99, $asked)));
    }

    public function test_the_session_is_signed_out_after_mit_salg_signed_it_out_or_in_another_request_session(): void
    {
        $asked = [];
        $session = self::session();
        $session['mySaleDb'] = $session['mySaleAcId'] = $session['mySalePw'] = null; // as mysale.php's sign-out leaves it
        $this->assertSame('signed_out', mySaleBookingAccess($session, self::SID, self::BOOKING, self::DB, self::customerOf(self::CUSTOMER, $asked)));
        $this->assertSame('signed_out', mySaleBookingAccess(self::session(), 'other-sid', self::BOOKING, self::DB, self::customerOf(self::CUSTOMER, $asked)), 'the sign-in is for its own session id');
    }

    public function test_a_booking_that_is_gone_asks_about_the_customer_the_session_is_signed_in_as(): void
    {
        $asked = [];
        $this->assertSame('ok', mySaleBookingAccess(self::session(), self::SID, self::BOOKING, self::DB, self::customerOf(0, $asked)));
        $signedOut = self::session();
        $signedOut['mySalePw'] = null;
        $this->assertSame('signed_out', mySaleBookingAccess($signedOut, self::SID, self::BOOKING, self::DB, self::customerOf(0, $asked)));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_without_a_session_cookie_no_session_is_started_and_nothing_is_read(): void
    {
        unset($_COOKIE[session_name()]);
        $this->assertSame([], rental_booking_session_read());
        $this->assertSame(PHP_SESSION_NONE, session_status());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_with_a_session_cookie_the_session_is_read_and_closed_again(): void
    {
        $dir = sys_get_temp_dir() . '/mysale-access-' . bin2hex(random_bytes(6));
        mkdir($dir);
        ini_set('session.save_path', $dir);
        ini_set('session.use_cookies', '0');
        ini_set('session.cache_limiter', '');
        try {
            session_id('chartestread1');
            session_start();
            $_SESSION = self::session();
            session_write_close();
            $_SESSION = [];
            session_id('chartestread1');
            $_COOKIE[session_name()] = 'chartestread1';

            $read = rental_booking_session_read();
            $this->assertSame(self::session(), $read);
            $this->assertSame(PHP_SESSION_NONE, session_status(), 'read-only: closed again, not held');
            $this->assertSame('chartestread1', session_id());
        } finally {
            array_map('unlink', glob($dir . '/*') ?: []);
            rmdir($dir);
        }
    }
}
