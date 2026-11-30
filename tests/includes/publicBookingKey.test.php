<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

// 20261130 CL/MMR SST-1045 Created. The per-booking key of the public booking (includes/publicBookingKey.php):
//                 a key fits only its own booking, the secret is created once and reused, and the Mit Salg check needs
//                 the same session, customer and account. The DB functions are stubbed in a separate process.

/**
 * Stubbed tables for the separate test process: settings (the secret) and rentalperiod (id => cust_id).
 */
final class PublicBookingKeyFakeDb
{
    /** @var array<int, array{var_name: string, var_grp: string, var_value: string}> */
    public static array $settings = [];
    /** @var array<int, int> */
    public static array $bookings = [];
    public static int $inserts = 0;
}

#[RunTestsInSeparateProcesses]
final class publicBookingKey extends TestCase
{
    protected function setUp(): void
    {
        if (!function_exists('db_select')) {
            eval(<<<'PHP'
            function db_select($qtxt, $spor, $global = false) {
                if (preg_match('/FROM rentalperiod WHERE id = (\d+)/', $qtxt, $m)) {
                    $id = (int)$m[1];
                    return new ArrayIterator(isset(PublicBookingKeyFakeDb::$bookings[$id]) ? [['cust_id' => PublicBookingKeyFakeDb::$bookings[$id]]] : []);
                }
                if (strpos($qtxt, "var_name = 'publicBookingKeySecret'") !== false) {
                    $rows = array_values(PublicBookingKeyFakeDb::$settings);
                    return new ArrayIterator($rows ? [['var_value' => $rows[0]['var_value']]] : []);
                }
                throw new RuntimeException('unexpected query ' . $qtxt);
            }
            function db_fetch_array($q) {
                if (!$q->valid()) return false;
                $row = $q->current();
                $q->next();
                return $row;
            }
            function db_modify($qtxt, $spor, $global = false) {
                if (!preg_match("/INSERT INTO settings .*VALUES \('publicBookingKeySecret', 'rental', '([0-9a-f]{64})'/", $qtxt, $m)) {
                    throw new RuntimeException('unexpected statement ' . $qtxt);
                }
                PublicBookingKeyFakeDb::$inserts++;
                PublicBookingKeyFakeDb::$settings[] = ['var_name' => 'publicBookingKeySecret', 'var_grp' => 'rental', 'var_value' => $m[1]];
            }
            function ifset($arr, $key = null, $default = null) {
                return is_array($arr) && array_key_exists($key, $arr) ? $arr[$key] : $default;
            }
            PHP);
        }
        require_once __DIR__ . '/../../includes/publicBookingKey.php';
        PublicBookingKeyFakeDb::$settings = [];
        PublicBookingKeyFakeDb::$bookings = [7 => 3, 8 => 3, 9 => 4];
        PublicBookingKeyFakeDb::$inserts = 0;
    }

    public function testKeyFitsOnlyItsOwnBooking(): void
    {
        $key = public_booking_key(7);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $key);
        $this->assertTrue(public_booking_key_valid(7, $key));
        $this->assertFalse(public_booking_key_valid(8, $key), 'a key must not open another booking of the same customer');
        $this->assertFalse(public_booking_key_valid(9, $key));
        $this->assertNotSame($key, public_booking_key(8));
    }

    public function testMissingOrMalformedKeyIsRefused(): void
    {
        $this->assertFalse(public_booking_key_valid(7, ''));
        $this->assertFalse(public_booking_key_valid(7, null));
        $this->assertFalse(public_booking_key_valid(7, ['x']));
        $this->assertFalse(public_booking_key_valid(7, str_repeat('0', 64)));
        $this->assertFalse(public_booking_key_valid(7, strtoupper(public_booking_key(7))));
    }

    public function testUnknownBookingHasNoKey(): void
    {
        $this->assertSame('', public_booking_key(999));
        $this->assertSame('', public_booking_key(0));
        $this->assertFalse(public_booking_key_valid(999, public_booking_key(7)));
    }

    public function testSecretIsCreatedOnceAndReused(): void
    {
        $key = public_booking_key(7);
        $this->assertSame(1, PublicBookingKeyFakeDb::$inserts);
        $this->assertSame($key, public_booking_key(7));
        $this->assertSame(1, PublicBookingKeyFakeDb::$inserts);
    }

    public function testStoredSecretIsUsed(): void
    {
        $secret = str_repeat('ab', 32);
        PublicBookingKeyFakeDb::$settings[] = ['var_name' => 'publicBookingKeySecret', 'var_grp' => 'rental', 'var_value' => $secret];
        $this->assertSame(hash_hmac('sha256', 'booking|7|3', $secret), public_booking_key(7));
        $this->assertSame(0, PublicBookingKeyFakeDb::$inserts);
    }

    public function testMySaleCustomerNeedsSameSessionCustomerAndAccount(): void
    {
        $this->assertFalse(public_booking_mysale_customer(5, 'shop_1'), 'no session cookie');
        session_id('sst1045testsession');
        $_COOKIE[session_name()] = 'sst1045testsession';
        @session_start(); // headers are already sent by PHPUnit in this process
        $_SESSION = ['mySalePw' => 'sst1045testsession', 'mySaleAcId' => '5', 'mySaleDb' => 'shop_1'];
        $this->assertTrue(public_booking_mysale_customer(5, 'shop_1'));
        $this->assertFalse(public_booking_mysale_customer(6, 'shop_1'), 'another customer');
        $this->assertFalse(public_booking_mysale_customer(5, 'shop_2'), 'same customer number in another account');
        $_SESSION['mySaleDb'] = null;
        $this->assertFalse(public_booking_mysale_customer(5, 'shop_1'), 'a session from before SST-1045 has no account');
        $_SESSION['mySaleDb'] = 'shop_1';
        $_SESSION['mySalePw'] = 'another-session';
        $this->assertFalse(public_booking_mysale_customer(5, 'shop_1'), 'not logged in in this session');
    }
}
