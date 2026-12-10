<?php
// tests/characterization/rental/PublicBookingLinkMailTest.test.php
//
// The booking pages' payment link (vibrantPaymentLink.php) and confirmation
// mail (sendMail.php), in remoteBooking/ and mysale/, act only on a booking
// the visitor's own session made through that page, as updateBooking in the
// page's api.php asks (rental_booking_noted()). In Mit salg the session must
// also still be signed in as the booking's customer at that regnskab
// (mySaleSignedInAs()). Any other request is answered 403 before the booking
// is read, and the booking is left as it was.
//
// Mit salg's mail goes to the booking's customer, whatever customer the
// request names. Sending it needs PHPMailer from the server's vendor folder
// next to the installation, which the test stack does not have, so the mail
// itself is not sent here: what is checked is that every refusal comes
// before anything is read or sent.
//
// Driven through the scripts themselves in a child process
// (support/run_public_booking_api.php), with the session the booking page
// left (createBooking), against a fresh installation copied under a name the
// public scripts accept (support/PublicBookingDatabase.php).
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261210 CL/MMR SST-1045 Created.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';
require_once __DIR__ . '/support/PublicBookingDatabase.php';
require_once __DIR__ . '/../../../includes/std_func.php'; // ifset()
require_once __DIR__ . '/../../../includes/stdFunc/rentalBookingCustomer.php';
require_once __DIR__ . '/../../../mysale/shopLookup.php';

use PHPUnit\Framework\Attributes\DataProvider;

final class PublicBookingLinkMailTest extends CharacterizationTestCase
{
    /** The regnskab the public scripts are asked about: a name they accept. */
    private static string $booking = '';

    /** @var array{stand:int, customer:int, other:int, sku:string} a stand, the customer booking it and another customer */
    private static array $fixture = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $booking = PublicBookingDatabase::name('_lm_1');
        PublicBookingDatabase::create(static::class, $booking);
        self::$booking = $booking; // from here on tearDownAfterClass() drops it, whatever fails below

        $conn = CharacterizationEnv::connect($booking);
        try {
            $fx = new Fixtures($conn, self::$regnaar);
            $item = $fx->item();
            $stand = (int) CharacterizationEnv::one($conn, 'INSERT INTO rentalitems (item_name, product_id) VALUES ($1, $2) RETURNING id', ['Stand 1', $item['id']])['id'];
            self::$fixture = ['stand' => $stand, 'customer' => (int) $fx->debtor()['id'], 'other' => (int) $fx->debtor()['id'], 'sku' => $item['varenr']];
        } finally {
            pg_close($conn);
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$booking !== '') {
            PublicBookingDatabase::drop(self::$booking);
            self::$booking = '';
        }
        parent::tearDownAfterClass();
    }

    /** Every test starts with the stand free. */
    protected function setUp(): void
    {
        $conn = CharacterizationEnv::connect(self::$booking);
        try {
            CharacterizationEnv::rows($conn, 'DELETE FROM rentalperiod');
        } finally {
            pg_close($conn);
        }
    }

    /** @return array<string, array{string, string}> the page's folder and the query parameter its api.php takes the regnskab from */
    public static function pages(): array
    {
        return [
            'remoteBooking' => ['remoteBooking', 'id'],
            'mysale'        => ['mysale', 'db'],
        ];
    }

    private static function sessionId(): string
    {
        return 'chartest' . bin2hex(random_bytes(12));
    }

    /**
     * A visitor's browser before it books: a session cookie, and the session the page left. For Mit salg that is the
     * customer signed in at this regnskab (mysale.php, mySaleSignIn()).
     *
     * @return array{sid:string, session:array<string, mixed>}
     */
    private static function visitor(string $page, int $customer): array
    {
        $sid = self::sessionId();
        $session = [];
        if ($page === 'mysale') {
            mySaleSignIn($session, $sid, (string) $customer, self::$booking);
        }
        return ['sid' => $sid, 'session' => $session];
    }

    /**
     * The booking the page made on the stand for a week from 01-03-2027, and the visitor's session after it.
     *
     * @return array{hold:int, visitor:array{sid:string, session:array<string, mixed>}}
     */
    private function hold(string $page, string $param): array
    {
        $customer = self::$fixture['customer'];
        $visitor = self::visitor($page, $customer);
        if ($page === 'remoteBooking') { // its page names the customer by the handle createCust gave the session
            $customer = rental_booking_customer_issue($visitor['session'], self::$booking, $customer);
        }
        $body = json_encode([
            'product_id' => 1,
            'start_date' => '2027-03-01',
            'end_date' => '2027-03-08',
            'weeks' => 1,
            'price' => 100,
            'item_id' => self::$fixture['stand'],
            'cust_id' => $customer,
            'sku' => self::$fixture['sku'],
            'unit' => 'stk',
        ]);
        $res = $this->runChildJson('run_public_booking_api.php', ["$page/api.php", 'createBooking&' . $param . '=' . rawurlencode(self::$booking), $body, $visitor['sid'], json_encode($visitor['session'])]);
        $hold = (int) ifset(json_decode(trim($res['body']), true), 'id', 0);
        $this->assertGreaterThan(0, $hold, "$page/api.php made no booking; it said: " . $res['body']);
        $this->assertIsArray($res['session'], 'the visitor keeps the session');
        return ['hold' => $hold, 'visitor' => ['sid' => $visitor['sid'], 'session' => $res['session']]];
    }

    /** The booking's row as it is now: its order and payment binding. */
    private static function bookingRow(int $hold): string
    {
        $conn = CharacterizationEnv::connect(self::$booking);
        try {
            return json_encode(CharacterizationEnv::rows($conn, 'SELECT id, order_id, payment_id, payment_url, expiry_time FROM rentalperiod WHERE id = $1', [$hold]));
        } finally {
            pg_close($conn);
        }
    }

    /**
     * What the script answered the page's request about this booking id, from this session (no session cookie when
     * null).
     *
     * @param array<string, mixed> $body
     * @param array{sid:string, session:array<string, mixed>}|null $visitor
     * @return array{status:int|false, body:string}
     */
    private function ask(string $script, array $body, ?array $visitor): array
    {
        $args = [$script, '', json_encode($body)];
        if ($visitor !== null) {
            array_push($args, $visitor['sid'], json_encode($visitor['session']));
        }
        $res = $this->runChildJson('run_public_booking_api.php', $args);
        return ['status' => $res['status'], 'body' => trim($res['body'])];
    }

    /** @return array<string, mixed> the payment link request the page sends */
    private static function linkBody(mixed $id): array
    {
        return ['price' => 100, 'id' => $id, 'db' => self::$booking];
    }

    /** @return array<string, mixed> the confirmation mail request the page sends (Mit salg adds the signed-in customer as user) */
    private static function mailBody(mixed $id, ?int $user = null): array
    {
        $body = ['booking_id' => $id, 'price' => 100, 'product_id' => 1, 'start_date' => '2027-03-01', 'end_date' => '2027-03-08', 'db' => self::$booking];
        if ($user !== null) {
            $body['user'] = $user;
        }
        return $body;
    }

    #[DataProvider('pages')]
    public function test_the_visitor_who_made_the_booking_gets_past_the_check_for_the_payment_link(string $page, string $param): void
    {
        $made = $this->hold($page, $param);
        $res = $this->ask("$page/vibrantPaymentLink.php", self::linkBody($made['hold']), $made['visitor']);
        $this->assertNotSame(403, $res['status'], $res['body']);
        $this->assertStringNotContainsString('Unknown booking', $res['body']);
        $this->assertStringNotContainsString('Not signed in', $res['body']);
    }

    /** @return array<string, array{string, string, string}> */
    public static function strangers(): array
    {
        $cases = [];
        foreach (self::pages() as $name => [$page, $param]) {
            foreach (['another visitor', 'no session cookie'] as $who) {
                foreach (['vibrantPaymentLink.php', 'sendMail.php'] as $script) {
                    $cases["$name $script, $who"] = [$page, $param, "$script|$who"];
                }
            }
        }
        return $cases;
    }

    #[DataProvider('strangers')]
    public function test_a_session_that_did_not_make_the_booking_is_refused_and_the_booking_stays(string $page, string $param, string $case): void
    {
        [$script, $who] = explode('|', $case);
        $made = $this->hold($page, $param);
        $before = self::bookingRow($made['hold']);
        // another visitor: for Mit salg the other customer signed in in a session of their own
        $visitor = $who === 'another visitor' ? self::visitor($page, self::$fixture['other']) : null;
        $body = $script === 'sendMail.php' ? self::mailBody($made['hold'], $page === 'mysale' ? self::$fixture['other'] : null) : self::linkBody($made['hold']);
        $res = $this->ask("$page/$script", $body, $visitor);
        $this->assertSame(403, $res['status'], $res['body']);
        $this->assertSame($before, self::bookingRow($made['hold']), 'the booking is left as it was');
        if ($script === 'sendMail.php') {
            $this->assertFalse(ifset(json_decode($res['body'], true), 'sent'), 'no mail');
        }
    }

    /** @return array<string, array{string, string, mixed}> */
    public static function notBookingIds(): array
    {
        $cases = [];
        foreach (self::pages() as $name => [$page, $param]) {
            foreach (['a list' => ['ID'], 'a float' => 'ID.5', 'true' => true, 'text' => 'IDabc'] as $what => $id) {
                $cases["$name $what"] = [$page, $param, $id];
            }
        }
        return $cases;
    }

    #[DataProvider('notBookingIds')]
    public function test_an_id_that_is_not_a_booking_id_is_refused_for_the_payment_link(string $page, string $param, mixed $id): void
    {
        $made = $this->hold($page, $param);
        $sent = is_array($id) ? [$made['hold']] : (is_string($id) ? str_replace('ID', (string) $made['hold'], $id) : $id);
        if (is_string($sent) && str_contains($sent, '.')) {
            $sent = (float) $sent;
        }
        $res = $this->ask("$page/vibrantPaymentLink.php", self::linkBody($sent), $made['visitor']);
        $this->assertSame(403, $res['status'], $res['body']);
    }

    #[DataProvider('pages')]
    public function test_a_booking_made_through_one_page_is_refused_through_the_other(string $page, string $param): void
    {
        $made = $this->hold($page, $param);
        $other = $page === 'mysale' ? 'remoteBooking' : 'mysale';
        foreach (['vibrantPaymentLink.php' => self::linkBody($made['hold']), 'sendMail.php' => self::mailBody($made['hold'])] as $script => $body) {
            $res = $this->ask("$other/$script", $body, $made['visitor']);
            $this->assertSame(403, $res['status'], "$other/$script: " . $res['body']);
        }
    }

    public function test_mit_salg_refuses_a_session_that_has_signed_out_since_it_booked(): void
    {
        $made = $this->hold('mysale', 'db');
        $before = self::bookingRow($made['hold']);
        $signedOut = $made['visitor'];
        $signedOut['session']['mySaleDb'] = $signedOut['session']['mySaleAcId'] = $signedOut['session']['mySalePw'] = null; // as mysale.php's sign-out leaves it
        foreach (['vibrantPaymentLink.php' => self::linkBody($made['hold']), 'sendMail.php' => self::mailBody($made['hold'])] as $script => $body) {
            $res = $this->ask("mysale/$script", $body, $signedOut);
            $this->assertSame(403, $res['status'], "mysale/$script: " . $res['body']);
            $this->assertStringContainsString('Not signed in', $res['body']);
        }
        $this->assertSame($before, self::bookingRow($made['hold']), 'the booking is left as it was');
    }
}
