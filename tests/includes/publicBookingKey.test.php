<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

// 20261130 CL/MMR SST-1045 Created. The per-booking key of the public booking (includes/publicBookingKey.php):
//                 a key fits only its own booking, the secret is created once and reused, and the Mit Salg check needs
//                 the same session, customer and account. The DB functions are stubbed in a separate process.
// 20261130 CL/MMR SST-1045 Codex round 1: the real ifset() from includes/std_func.php is used (no stub).
//                 New cases: an empty or broken oldest secret row, and two first bookings storing a secret at the same time.
// 20261130 CL/MMR SST-1045 Codex round 2: creating the secret takes the lock first; a request that waited for it reuses the stored secret.
//                 Only broken rows: the oldest is repaired instead of a new row added. The session test starts its session without @.
// 20261130 CL/MMR SST-1045 Codex round 3: MySQL GET_LOCK() success (1), timeout (0) and error (NULL); no write without the lock.
// 20261130 CL/MMR SST-1045 Codex round 4: public_booking_guard_problem(): createBooking 503 without a secret, key and login checks.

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
    /** A secret another request stores while ours waits for the lock (two first bookings at the same moment), or ''. */
    public static string $racingSecret = '';
    /** @var string[] Lock statements in the order they ran. */
    public static array $locks = [];
    /** What MySQL's GET_LOCK() answers: '1', '0' (timeout) or null (error). */
    public static ?string $mysqlLock = '1';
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
                if (preg_match('/^SELECT GET_LOCK\((.+), 30\) AS locked$/', $qtxt, $m)) {
                    PublicBookingKeyFakeDb::$locks[] = 'GET_LOCK(' . $m[1];
                    return new ArrayIterator([['locked' => PublicBookingKeyFakeDb::$mysqlLock]]);
                }
                if (preg_match('/^SELECT RELEASE_LOCK\((.+)\)$/', $qtxt, $m)) {
                    PublicBookingKeyFakeDb::$locks[] = 'RELEASE_LOCK(' . $m[1];
                    return new ArrayIterator([[1]]);
                }
                if (preg_match('/pg_advisory(_xact)?_(un)?lock\(/', $qtxt, $m)) {
                    PublicBookingKeyFakeDb::$locks[] = $m[0];
                    if ($m[0] !== 'pg_advisory_unlock(' && PublicBookingKeyFakeDb::$racingSecret !== '') {
                        // the other request held the lock and stored its secret before releasing it
                        PublicBookingKeyFakeDb::$settings[] = ['var_name' => 'publicBookingKeySecret', 'var_grp' => 'rental', 'var_value' => PublicBookingKeyFakeDb::$racingSecret];
                    }
                    return new ArrayIterator([[1]]);
                }
                if (strpos($qtxt, "SELECT id FROM settings") !== false) {
                    $ids = array_keys(PublicBookingKeyFakeDb::$settings);
                    return new ArrayIterator($ids ? [['id' => $ids[0]]] : []);
                }
                if (strpos($qtxt, "var_name = 'publicBookingKeySecret'") !== false) {
                    // all rows, oldest first (ORDER BY id)
                    return new ArrayIterator(array_map(function ($row) {
                        return ['var_value' => $row['var_value']];
                    }, array_values(PublicBookingKeyFakeDb::$settings)));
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
                if (preg_match("/^UPDATE settings SET var_value = '([0-9a-f]{64})' WHERE id = (\d+)$/", $qtxt, $m)) {
                    PublicBookingKeyFakeDb::$settings[(int)$m[2]]['var_value'] = $m[1];
                    return;
                }
                if (!preg_match("/INSERT INTO settings .*VALUES \('publicBookingKeySecret', 'rental', '([0-9a-f]{64})'/", $qtxt, $m)) {
                    throw new RuntimeException('unexpected statement ' . $qtxt);
                }
                PublicBookingKeyFakeDb::$inserts++;
                PublicBookingKeyFakeDb::$settings[] = ['var_name' => 'publicBookingKeySecret', 'var_grp' => 'rental', 'var_value' => $m[1]];
            }
            PHP);
        }
        require_once __DIR__ . '/../../includes/publicBookingKey.php';
        PublicBookingKeyFakeDb::$settings = [];
        PublicBookingKeyFakeDb::$bookings = [7 => 3, 8 => 3, 9 => 4];
        PublicBookingKeyFakeDb::$inserts = 0;
        PublicBookingKeyFakeDb::$racingSecret = '';
        PublicBookingKeyFakeDb::$locks = [];
        PublicBookingKeyFakeDb::$mysqlLock = '1';
        unset($GLOBALS['db_transaktion_depth']);
        $GLOBALS['db_type'] = 'postgresql';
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

    public function testEmptyOrBrokenOldestSecretIsSkipped(): void
    {
        PublicBookingKeyFakeDb::$settings[] = ['var_name' => 'publicBookingKeySecret', 'var_grp' => 'rental', 'var_value' => ''];
        PublicBookingKeyFakeDb::$settings[] = ['var_name' => 'publicBookingKeySecret', 'var_grp' => 'rental', 'var_value' => 'not-a-secret'];
        $key = public_booking_key(7);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $key);
        $this->assertSame(0, PublicBookingKeyFakeDb::$inserts, 'the oldest broken row is repaired, no row is added');
        $this->assertCount(2, PublicBookingKeyFakeDb::$settings);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', PublicBookingKeyFakeDb::$settings[0]['var_value']);
        $this->assertSame(hash_hmac('sha256', 'booking|7|3', PublicBookingKeyFakeDb::$settings[0]['var_value']), $key);
        $this->assertTrue(public_booking_key_valid(7, $key));
    }

    public function testOldestValidSecretWinsOverNewerOnes(): void
    {
        $old = str_repeat('12', 32);
        PublicBookingKeyFakeDb::$settings[] = ['var_name' => 'publicBookingKeySecret', 'var_grp' => 'rental', 'var_value' => ''];
        PublicBookingKeyFakeDb::$settings[] = ['var_name' => 'publicBookingKeySecret', 'var_grp' => 'rental', 'var_value' => $old];
        PublicBookingKeyFakeDb::$settings[] = ['var_name' => 'publicBookingKeySecret', 'var_grp' => 'rental', 'var_value' => str_repeat('34', 32)];
        $this->assertSame(hash_hmac('sha256', 'booking|7|3', $old), public_booking_key(7));
        $this->assertSame(0, PublicBookingKeyFakeDb::$inserts);
    }

    public function testTwoFirstBookingsAtOnceUseOneSecret(): void
    {
        // another request stores its secret while ours waits for the lock: ours must reuse it and store nothing
        $other = str_repeat('cd', 32);
        PublicBookingKeyFakeDb::$racingSecret = $other;
        $key = public_booking_key(7);
        $this->assertSame(0, PublicBookingKeyFakeDb::$inserts);
        $this->assertCount(1, PublicBookingKeyFakeDb::$settings);
        $this->assertSame(['pg_advisory_lock(', 'pg_advisory_unlock('], PublicBookingKeyFakeDb::$locks);
        $this->assertSame(hash_hmac('sha256', 'booking|7|3', $other), $key, 'the key must come from the stored secret');
        // the other request computes its keys from the same row, so a key it handed out is accepted here
        $this->assertTrue(public_booking_key_valid(8, hash_hmac('sha256', 'booking|8|3', $other)));
    }

    public function testInsideATransactionTheLockIsHeldUntilCommit(): void
    {
        $GLOBALS['db_transaktion_depth'] = 1;
        $key = public_booking_key(7);
        $this->assertSame(1, PublicBookingKeyFakeDb::$inserts);
        $this->assertSame(['pg_advisory_xact_lock('], PublicBookingKeyFakeDb::$locks, 'the commit releases the lock, not an unlock call');
        $this->assertTrue(public_booking_key_valid(7, $key));
    }

    public function testMySqlWritesOnlyWithTheLock(): void
    {
        $GLOBALS['db_type'] = 'mysqli';
        $key = public_booking_key(7);
        $this->assertSame(1, PublicBookingKeyFakeDb::$inserts);
        $this->assertTrue(public_booking_key_valid(7, $key));
        $name = "CONCAT('saldi:publicBookingKeySecret:', MD5(DATABASE()))";
        $this->assertSame(['GET_LOCK(' . $name, 'RELEASE_LOCK(' . $name], PublicBookingKeyFakeDb::$locks, 'the lock name holds the account database');
    }

    public function testMySqlLockTimeoutWritesNothing(): void
    {
        $GLOBALS['db_type'] = 'mysqli';
        PublicBookingKeyFakeDb::$mysqlLock = '0';
        $this->assertSame('', public_booking_key(7));
        $this->assertSame(0, PublicBookingKeyFakeDb::$inserts);
        $this->assertSame([], PublicBookingKeyFakeDb::$settings);
        $this->assertCount(1, PublicBookingKeyFakeDb::$locks, 'no RELEASE_LOCK for a lock this request does not hold');
        $this->assertFalse(public_booking_key_valid(7, str_repeat('0', 64)));
    }

    public function testMySqlLockErrorWritesNothing(): void
    {
        $GLOBALS['db_type'] = 'mysql';
        PublicBookingKeyFakeDb::$mysqlLock = null;
        PublicBookingKeyFakeDb::$settings[] = ['var_name' => 'publicBookingKeySecret', 'var_grp' => 'rental', 'var_value' => ''];
        $this->assertSame('', public_booking_key(7));
        $this->assertSame(0, PublicBookingKeyFakeDb::$inserts);
        $this->assertSame('', PublicBookingKeyFakeDb::$settings[0]['var_value'], 'the broken row is not repaired without the lock');
    }

    public function testMySqlLockIsKeptInsideATransaction(): void
    {
        $GLOBALS['db_type'] = 'mysqli';
        $GLOBALS['db_transaktion_depth'] = 1;
        public_booking_key(7);
        $this->assertSame(1, PublicBookingKeyFakeDb::$inserts);
        $this->assertCount(1, PublicBookingKeyFakeDb::$locks, 'released when the connection closes, after the commit');
    }

    public function testCreateBookingIsRefusedBeforeStoringWhenNoSecretIsAvailable(): void
    {
        $GLOBALS['db_type'] = 'mysqli';
        PublicBookingKeyFakeDb::$mysqlLock = '0';
        $this->assertSame([503, 'Booking is not available right now, try again'], public_booking_guard_problem('shop_1', ['createBooking' => ''], ''));
        $this->assertSame(0, PublicBookingKeyFakeDb::$inserts);
        // the lock is free again: the retry gets a secret, and the booking may be stored
        PublicBookingKeyFakeDb::$mysqlLock = '1';
        $this->assertNull(public_booking_guard_problem('shop_1', ['createBooking' => ''], ''));
        $this->assertSame(1, PublicBookingKeyFakeDb::$inserts);
    }

    public function testGuardChecksKeysAndLogin(): void
    {
        $key = public_booking_key(7);
        $this->assertSame([403, 'Forbidden'], public_booking_guard_problem('shop_1', ['updateBooking' => ''], json_encode(['id' => 7, 'status' => 'rejected'])));
        $this->assertSame([403, 'Forbidden'], public_booking_guard_problem('shop_1', ['updateBooking' => ''], 'not json'));
        $this->assertSame([403, 'Forbidden'], public_booking_guard_problem('shop_1', ['updateBooking' => ''], json_encode(['id' => 8, 'status' => 'approved', 'key' => $key])));
        $this->assertNull(public_booking_guard_problem('shop_1', ['updateBooking' => ''], json_encode(['id' => 7, 'status' => 'approved', 'key' => $key])));
        $this->assertSame([403, 'Forbidden'], public_booking_guard_problem('shop_1', ['getOrder' => '7'], ''));
        $this->assertNull(public_booking_guard_problem('shop_1', ['getOrder' => '7', 'key' => $key], ''));
        $this->assertSame([403, 'Forbidden'], public_booking_guard_problem('shop_1', ['getUser' => '5'], ''));
        $this->assertSame([403, 'Forbidden'], public_booking_guard_problem('shop_1', ['getAllBookingsByUser' => '5'], ''));
        $this->assertNull(public_booking_guard_problem('shop_1', ['getAllProducts' => ''], ''));
    }

    public function testNoLockWhenTheSecretExists(): void
    {
        PublicBookingKeyFakeDb::$settings[] = ['var_name' => 'publicBookingKeySecret', 'var_grp' => 'rental', 'var_value' => str_repeat('ef', 32)];
        public_booking_key(7);
        $this->assertSame([], PublicBookingKeyFakeDb::$locks);
    }

    public function testMySaleCustomerNeedsSameSessionCustomerAndAccount(): void
    {
        $this->assertFalse(public_booking_mysale_customer(5, 'shop_1'), 'no session cookie');
        // no cookie or cache headers are needed in this CLI process, so the session starts after PHPUnit's output
        ini_set('session.use_cookies', '0');
        ini_set('session.cache_limiter', '');
        ini_set('session.save_path', sys_get_temp_dir());
        session_id('sst1045testsession');
        $_COOKIE[session_name()] = 'sst1045testsession';
        $this->assertTrue(session_start());
        $_SESSION = ['mySalePw' => 'sst1045testsession', 'mySaleAcId' => '5', 'mySaleDb' => 'shop_1'];
        $this->assertTrue(public_booking_mysale_customer(5, 'shop_1'));
        $this->assertFalse(public_booking_mysale_customer(6, 'shop_1'), 'another customer');
        $this->assertFalse(public_booking_mysale_customer(5, 'shop_2'), 'same customer number in another account');
        $_SESSION['mySaleDb'] = null;
        $this->assertFalse(public_booking_mysale_customer(5, 'shop_1'), 'a session from before SST-1045 has no account');
        $_SESSION['mySaleDb'] = 'shop_1';
        $_SESSION['mySalePw'] = 'another-session';
        $this->assertFalse(public_booking_mysale_customer(5, 'shop_1'), 'not logged in in this session');
        session_destroy();
    }
}
