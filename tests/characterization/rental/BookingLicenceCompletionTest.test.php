<?php
// 20261219 CDX/ASR Verify existing payments can finish after booking is disabled without reopening booking operations.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';
require_once __DIR__ . '/support/PublicBookingDatabase.php';
require_once __DIR__ . '/support/VibrantMock.php';
require_once __DIR__ . '/../../../includes/stdFunc/rentalBookingCustomer.php';
require_once __DIR__ . '/../../../mysale/shopLookup.php';

use PHPUnit\Framework\Attributes\DataProvider;

final class BookingLicenceCompletionTest extends CharacterizationTestCase
{
    private static string $booking = '';
    /** @var array{stand:int,customer:int,other:int,sku:string} */
    private static array $fixture = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        VibrantMock::start();
        self::$booking = PublicBookingDatabase::name('_lc_1');
        PublicBookingDatabase::create(static::class, self::$booking);
        $conn = CharacterizationEnv::connect(self::$booking);
        try {
            $fx = new Fixtures($conn, self::$regnaar);
            $item = $fx->item();
            $stand = CharacterizationEnv::one($conn, 'INSERT INTO rentalitems (item_name, product_id) VALUES ($1, $2) RETURNING id', ['Stand', $item['id']]);
            self::$fixture = ['stand' => (int)$stand['id'], 'customer' => (int)$fx->debtor()['id'], 'other' => (int)$fx->debtor()['id'], 'sku' => $item['varenr']];
            CharacterizationEnv::rows($conn, 'INSERT INTO rentalpayment (id, apikey) VALUES (1, $1)', [bin2hex(random_bytes(16))]);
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
        VibrantMock::stop();
        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        self::licence('enabled');
        self::tenantRows('DELETE FROM rentalperiod');
        self::tenantRows('UPDATE rentalpayment SET apikey = $1 WHERE id = 1', [bin2hex(random_bytes(16))]);
    }

    /** @return array<string,array{string,string}> */
    public static function flows(): array
    {
        return [
            'booking revoked' => ['remoteBooking', 'disabled'],
            'booking expired' => ['remoteBooking', 'expired'],
            'Mit salg revoked' => ['mysale', 'disabled'],
            'Mit salg expired' => ['mysale', 'expired'],
        ];
    }

    private static function licence(string $state): void
    {
        $master = CharacterizationEnv::connect(CharacterizationEnv::masterDb());
        try {
            CharacterizationEnv::rows($master,
                "UPDATE license_features SET enabled = $1, expires_at = $2 WHERE feature_key = 'booking' AND regnskab_id IN (SELECT id FROM regnskab WHERE db = $3)",
                [$state !== 'disabled' ? 't' : 'f', $state === 'expired' ? '2000-01-01' : null, self::$booking]);
        } finally {
            pg_close($master);
        }
    }

    /** @param list<mixed> $params @return list<array<string,mixed>> */
    private static function tenantRows(string $query, array $params = []): array
    {
        $conn = CharacterizationEnv::connect(self::$booking);
        try {
            return CharacterizationEnv::rows($conn, $query, $params);
        } finally {
            pg_close($conn);
        }
    }

    /** @return string */
    private static function action(string $page, string $action): string
    {
        return $action . '&' . ($page === 'mysale' ? 'db' : 'id') . '=' . self::$booking;
    }

    /** @param array<string,mixed> $body @param array{sid:string,session:array<string,mixed>} $visitor @return array<string,mixed> */
    private function request(string $script, string $query, array $body, array $visitor): array
    {
        return $this->runChildJson('run_public_booking_api.php', [$script, $query, json_encode($body), $visitor['sid'], json_encode($visitor['session'])]);
    }

    /** @return array{id:int,intent:string,visitor:array{sid:string,session:array<string,mixed>}} */
    private function book(string $page, bool $bound = true): array
    {
        $sid = 'chartest' . bin2hex(random_bytes(12));
        $session = [];
        $customer = self::$fixture['customer'];
        if ($page === 'mysale') {
            mySaleSignIn($session, $sid, $customer, self::$booking);
        } else {
            $customer = rental_booking_customer_issue($session, self::$booking, $customer);
        }
        $visitor = ['sid' => $sid, 'session' => $session];
        $created = $this->request("$page/api.php", self::action($page, 'createBooking'), [
            'product_id' => 1, 'start_date' => '2027-03-01', 'end_date' => '2027-03-08', 'weeks' => 1,
            'price' => 100, 'item_id' => self::$fixture['stand'], 'cust_id' => $customer,
            'sku' => self::$fixture['sku'], 'unit' => 'stk',
        ], $visitor);
        $id = (int)(json_decode(trim($created['body']), true)['id'] ?? 0);
        $this->assertGreaterThan(0, $id, $created['body']);
        $visitor['session'] = $created['session'];
        $intent = 'pi_' . bin2hex(random_bytes(8));
        if ($bound) {
            self::tenantRows('UPDATE rentalperiod SET payment_id = $1, payment_url = $2 WHERE id = $3', [$intent, 'https://pay.example/' . $intent, $id]);
        }
        return ['id' => $id, 'intent' => $intent, 'visitor' => $visitor];
    }

    #[DataProvider('flows')]
    public function test_only_the_issued_payment_can_be_polled_and_completed(string $page, string $state): void
    {
        $made = $this->book($page);
        self::licence($state);
        $body = ['id' => $made['id'], 'status' => 'approved'];
        foreach (['createBooking', 'getAllProducts', 'updateBooking&getAllProducts'] as $action) {
            $result = $this->request("$page/api.php", self::action($page, $action), $body, $made['visitor']);
            $this->assertSame(403, $result['status'], $action . ': ' . $result['body']);
        }
        foreach (['rejected', 'timeout'] as $status) {
            $result = $this->request("$page/api.php", self::action($page, 'updateBooking'), ['id' => $made['id'], 'status' => $status], $made['visitor']);
            $this->assertSame(403, $result['status'], $result['body']);
        }
        $link = $this->request("$page/vibrantPaymentLink.php", '', ['db' => self::$booking, 'id' => $made['id']], $made['visitor']);
        $this->assertSame(403, $link['status']);
        $mail = $this->request("$page/sendMail.php", '', ['db' => self::$booking, 'booking_id' => $made['id'], 'start_date' => '', 'end_date' => '', 'price' => 0], $made['visitor']);
        $this->assertSame(403, $mail['status'], 'a pending hold must not send a paid confirmation');
        $stranger = ['sid' => 'chartest' . bin2hex(random_bytes(12)), 'session' => []];
        $unknown = $this->request("$page/api.php", self::action($page, 'updateBooking'), $body, $stranger);
        $this->assertSame(403, $unknown['status']);
        foreach ([[$made['id']], true, $made['id'] + 0.5, $made['id'] . 'abc'] as $invalidId) {
            $unknown = $this->request("$page/api.php", self::action($page, 'updateBooking'), ['id' => $invalidId, 'status' => 'approved'], $made['visitor']);
            $this->assertSame(403, $unknown['status']);
        }
        $wrongTenant = $this->request("$page/vibrantPaymentIntent.php", 'id=' . $made['intent'], ['db' => self::$booking . '_2'], $made['visitor']);
        $this->assertSame(403, $wrongTenant['status']);
        foreach ([$stranger, $made['visitor']] as $visitor) {
            $intent = $visitor === $stranger ? $made['intent'] : 'another-intent';
            $unknown = $this->request("$page/vibrantPaymentIntent.php", 'id=' . $intent, ['db' => self::$booking], $visitor);
            $this->assertSame(403, $unknown['status']);
        }
        $otherPage = $page === 'mysale' ? 'remoteBooking' : 'mysale';
        $wrongFlow = $this->request("$otherPage/vibrantPaymentIntent.php", 'id=' . $made['intent'], ['db' => self::$booking], $made['visitor']);
        $this->assertSame(403, $wrongFlow['status']);
        if ($page === 'mysale') {
            $signedOut = $made['visitor'];
            unset($signedOut['session']['mySalePw']);
            $unknown = $this->request("$page/api.php", self::action($page, 'updateBooking'), $body, $signedOut);
            $this->assertSame(403, $unknown['status']);
            $wrongCustomer = $made['visitor'];
            $wrongCustomer['session']['mySaleAcId'] = self::$fixture['customer'] + 1;
            $unknown = $this->request("$page/api.php", self::action($page, 'updateBooking'), $body, $wrongCustomer);
            $this->assertSame(403, $unknown['status']);
        }
        $poll = $this->request("$page/vibrantPaymentIntent.php", 'id=' . $made['intent'], ['db' => self::$booking], $made['visitor']);
        $this->assertSame(['state' => 'succeeded'], json_decode(trim($poll['body']), true), $poll['body']);
        $approved = $this->request("$page/api.php", self::action($page, 'updateBooking'), $body, $made['visitor']);
        $this->assertSame(['status' => 'approved'], json_decode(trim($approved['body']), true), $approved['body']);
        $row = self::tenantRows('SELECT p.expiry_time, o.fakturanr FROM rentalperiod p JOIN ordrer o ON o.id = p.order_id WHERE p.id = $1', [$made['id']])[0];
        $this->assertNull($row['expiry_time']);
        $this->assertNotContains(trim((string)$row['fakturanr']), ['', '0']);
        $confirmation = $this->runChildJson('run_booking_confirmation.php', [
            "$page/sendMail.php", '', json_encode(['db' => self::$booking, 'booking_id' => $made['id'], 'user' => self::$fixture['other'], 'start_date' => '2027-03-01', 'end_date' => '2027-03-08', 'price' => 100]),
            $made['visitor']['sid'], json_encode($made['visitor']['session']),
        ]);
        $confirmationBody = json_decode(trim($confirmation['body']), true);
        $this->assertTrue($confirmationBody['sent'] ?? false, $confirmation['body']);
        $customerEmail = self::tenantRows('SELECT email FROM adresser WHERE id = $1', [self::$fixture['customer']])[0]['email'];
        $this->assertSame('Mail sendt til ' . $customerEmail, $confirmationBody['msg'] ?? '', 'the caller cannot redirect confirmation to another customer');
        $postings = self::tenantRows('SELECT count(*) AS n FROM transaktioner');
        $again = $this->request("$page/api.php", self::action($page, 'updateBooking'), $body, $made['visitor']);
        $this->assertSame(['status' => 'approved'], json_decode(trim($again['body']), true), $again['body']);
        $this->assertSame($postings, self::tenantRows('SELECT count(*) AS n FROM transaktioner'), 'retry must not invoice twice');
    }

    #[DataProvider('flows')]
    public function test_no_unbound_booking_or_unconfirmed_payment_is_approved(string $page, string $state): void
    {
        $made = $this->book($page, false);
        self::licence($state);
        $body = ['id' => $made['id'], 'status' => 'approved'];
        $result = $this->request("$page/api.php", self::action($page, 'updateBooking'), $body, $made['visitor']);
        $this->assertSame(403, $result['status']);
        self::tenantRows('UPDATE rentalperiod SET payment_id = $1, payment_url = $2 WHERE id = $3', [$made['intent'], 'https://pay.example/' . $made['intent'], $made['id']]);
        self::tenantRows("UPDATE rentalpayment SET apikey = '' WHERE id = 1");
        $result = $this->request("$page/api.php", self::action($page, 'updateBooking'), $body, $made['visitor']);
        $this->assertSame(['status' => 'pending'], json_decode(trim($result['body']), true), $result['body']);
        $row = self::tenantRows('SELECT p.expiry_time, o.fakturanr FROM rentalperiod p JOIN ordrer o ON o.id = p.order_id WHERE p.id = $1', [$made['id']])[0];
        $this->assertNotNull($row['expiry_time']);
        $this->assertContains(trim((string)$row['fakturanr']), ['', '0']);
    }

    public function test_reenabling_does_not_clean_up_an_unresolved_issued_payment(): void
    {
        $made = $this->book('remoteBooking');
        self::tenantRows("UPDATE rentalperiod SET expiry_time = now() - interval '1 day' WHERE id = $1", [$made['id']]);
        self::tenantRows("INSERT INTO rentalperiod (item_id, cust_id, rt_from, rt_to, order_id, expiry_time) VALUES ($1, $2, 1, 2, 0, now() - interval '1 day')", [self::$fixture['stand'], self::$fixture['customer']]);
        self::licence('disabled');
        self::licence('enabled');
        $master = CharacterizationEnv::connect(CharacterizationEnv::masterDb());
        try {
            CharacterizationEnv::rows($master, 'UPDATE online SET db = $1 WHERE session_id = $2', [self::$booking, CharacterizationEnv::sessionId()]);
            $res = $this->runChildJson('run_rental_api.php', ['getAllProducts', CharacterizationEnv::sessionId(), 'localhost', 'http']);
            $this->assertNotSame(403, $res['status'], $res['body']);
        } finally {
            CharacterizationEnv::rows($master, 'UPDATE online SET db = $1 WHERE session_id = $2', [CharacterizationEnv::testDb(), CharacterizationEnv::sessionId()]);
            pg_close($master);
        }
        $remaining = self::tenantRows('SELECT id, expiry_time FROM rentalperiod');
        $this->assertCount(1, $remaining, 'only the issued payment needs reconciliation; an unbound expired hold is removed');
        $this->assertSame($made['id'], (int)$remaining[0]['id']);
        $this->assertNotNull($remaining[0]['expiry_time'], 'preserving an issued payment must not mark it paid');
    }
}
