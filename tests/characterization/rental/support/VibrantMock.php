<?php
// tests/characterization/rental/support/VibrantMock.php
//
// A loopback Vibrant for the public booking tests. Since SST-841 (#969) updateBooking approves a booking only on a
// payment the server confirms with Vibrant (includes/vibrantPayment.php, update_booking_payment()): the hold must
// carry the payment the booking page bound to it (rentalperiod.payment_id), the account its Vibrant key
// (rentalpayment.apikey), and Vibrant must answer that payment as succeeded. This starts php -S on 127.0.0.1, which
// answers every payment intent as succeeded, and points SALDI_VIBRANT_API_BASE at it; the child processes the tests
// run the booking APIs in inherit that. Nothing leaves the machine.
//
// History:
// 20261208 CL/LH Created for the merge of master into #1199: the approvals of BookingOrderVatTest and RemoteBookingRejectTest pay through it.
// 20261217 CL/SS SST-946 A payment intent id holding _failed_ answers failed, _unpaid_ requires_payment_method, _down_ HTTP 503 and _gone_ HTTP 404 (the expiry cleanup's cases).
//                Every other id still answers succeeded.

final class VibrantMock
{
    /** @var resource|null */
    private static $server = null;
    private static string $dir = '';

    public static function start(): void
    {
        if (self::$server !== null) {
            return;
        }
        if (!function_exists('curl_init')) {
            throw new RuntimeException('VibrantMock needs the curl extension, as vibrant_payment_state() does');
        }
        self::$dir = sys_get_temp_dir() . '/vibrant-booking-mock-' . bin2hex(random_bytes(6));
        mkdir(self::$dir);
        file_put_contents(self::$dir . '/router.php', <<<'PHP'
<?php
$uri = (string)($_SERVER['REQUEST_URI'] ?? '');
if ($uri === '/__ready') {
    http_response_code(204);
    return true;
}
header('Content-Type: application/json');
if (preg_match('#^/pos/v1/payment_intents/[^/]+$#', $uri)) {
    if (strpos($uri, '_down_') !== false) {
        http_response_code(503);
        echo '{}';
        return true;
    }
    if (strpos($uri, '_gone_') !== false) {
        http_response_code(404);
        echo '{}';
        return true;
    }
    $status = strpos($uri, '_failed_') !== false ? 'failed' : (strpos($uri, '_unpaid_') !== false ? 'requires_payment_method' : 'succeeded');
    echo json_encode(['status' => $status]);
    return true;
}
http_response_code(404);
echo '{}';
PHP);
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int)substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        $output = self::$dir . '/mock.out';
        $server = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, self::$dir . '/router.php'], [0 => ['pipe', 'r'], 1 => ['file', $output, 'w'], 2 => ['file', $output, 'a']], $pipes);
        if (!is_resource($server)) {
            throw new RuntimeException('the loopback Vibrant mock could not be started');
        }
        self::$server = $server;
        for ($i = 0; $i < 50; $i++) {
            $probe = curl_init('http://127.0.0.1:' . $port . '/__ready');
            curl_setopt($probe, CURLOPT_RETURNTRANSFER, 1);
            curl_setopt($probe, CURLOPT_TIMEOUT_MS, 500);
            curl_exec($probe);
            $ready = (int)curl_getinfo($probe, CURLINFO_HTTP_CODE) === 204;
            curl_close($probe);
            if ($ready) {
                putenv('SALDI_VIBRANT_API_BASE=http://127.0.0.1:' . $port);
                return;
            }
            usleep(100000);
        }
        self::stop();
        throw new RuntimeException('the loopback Vibrant mock did not start on port ' . $port);
    }

    public static function stop(): void
    {
        putenv('SALDI_VIBRANT_API_BASE');
        if (is_resource(self::$server)) {
            proc_terminate(self::$server);
            proc_close(self::$server);
        }
        self::$server = null;
        if (self::$dir !== '' && is_dir(self::$dir)) {
            foreach ((array)glob(self::$dir . '/*') as $file) {
                @unlink((string)$file);
            }
            @rmdir(self::$dir);
        }
        self::$dir = '';
    }

    /**
     * Binds a payment to a hold, as the booking page's vibrantPaymentLink.php does before it polls, and gives the
     * account a Vibrant key when it has none.
     */
    public static function bindPayment(string $db, int $booking): void
    {
        $conn = CharacterizationEnv::connect($db);
        try {
            CharacterizationEnv::rows($conn, "INSERT INTO rentalpayment (id, apikey) VALUES (1, 'chartest') ON CONFLICT (id) DO NOTHING");
            CharacterizationEnv::rows($conn, 'UPDATE rentalperiod SET payment_id = $1, payment_url = $2 WHERE id = $3', ['pi_chartest_' . $booking, 'https://pay.example/pi_chartest_' . $booking, $booking]);
        } finally {
            pg_close($conn);
        }
    }
}
