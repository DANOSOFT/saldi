<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * SST-841: vibrant_create_payment_link(), the Vibrant request of both booking pages' vibrantPaymentLink.php.
 * Review on PR #969: an answer without a string payment intent id or without a link must give no link at all
 * (the page answers "No payment link"), so a customer never gets a link that is not bound to the booking.
 * Vibrant is a loopback mock (php -S on 127.0.0.1); nothing leaves the machine.
 *
 * History:
 * 20261202 CL/MMR Created (SST-841, review on PR #969).
 * 20261202 CL/MMR Codex round 31: keyed reads in the mock and the test go through ifset() (real std_func.php).
 * 20261202 CL/MMR Codex round 32: no @ suppression; the mock's readiness is checked with curl and a failed start fails with its output.
 * 20261202 CL/MMR Codex round 34: the column limits: a 100-byte id and a 500-byte link are bound, one byte more gives no link.
 * 20261204 CL/MMR SST-913 Codex round 35: vibrant_payment_state() answers the status string, or null for anything else, without output.
 * 20261204 CL/MMR SST-913 Codex round 45: both payment-link pages read the posted fields only through ifset() or ??.
 * 20261210 CL/MMR SST-913 Review (CodeRabbit, PR #971): a direct read followed by ?? is allowed, as the test says; the booking id must pass the whole-number check.
 * 20261210 CL/MMR SST-913 Codex round 50: both link pages run over HTTP on a recording fixture: an id that is not one reads no booking and asks no provider; "5" and 5 read booking 5.
 * 20261210 CL/MMR SST-913 Codex round 51: the refusal gives the id as posted, null when there is none.
 * 20261217 CL/MMR SST-913 (master merge): the HTTP fixture has the visitor's session that master's SST-1045 check asks for, so an id that is not one is answered 403 before any booking is read.
 * 20261217 CL/MMR SST-913 Codex round 53: a page without the SST-1045 check (live) is held to its own "No order id found" answer with the id as posted; the 403 is asserted with its HTTP status.
 */
#[RunTestsInSeparateProcesses]
final class vibrantPaymentLink extends TestCase
{
    /** @var resource|null */
    private $server = null;
    private string $dir = '';
    private int $port = 0;

    protected function setUp(): void
    {
        if (!function_exists('curl_init')) {
            self::markTestSkipped('curl extension not loaded');
        }
        $this->dir = sys_get_temp_dir() . '/vibrant-link-mock-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
        // The answer is chosen by the API key; every request is logged so the test can check what was asked.
        $stdFunc = var_export(realpath(__DIR__ . '/../../includes/std_func.php'), true);
        file_put_contents($this->dir . '/router.php', "<?php\nrequire_once $stdFunc;\n" . <<<'PHP'
if (ifset($_SERVER, 'REQUEST_URI') === '/__ready') {
    // the test's readiness probe; not a Vibrant request, so it is not logged
    http_response_code(204);
    return true;
}
$key = (string)ifset($_SERVER, 'HTTP_APIKEY', '');
file_put_contents(__DIR__ . '/requests.log', json_encode([ifset($_SERVER, 'REQUEST_METHOD'), ifset($_SERVER, 'REQUEST_URI'), $key, file_get_contents('php://input')]) . "\n", FILE_APPEND);
$answers = [
    'ok' => [200, '{"paymentIntentId":"pi_ok","vibrantUrl":"https://pay.example/pi_ok"}'],
    'numeric-id' => [200, '{"paymentIntentId":12345,"vibrantUrl":"https://pay.example/intent-12345"}'],
    'no-url' => [200, '{"paymentIntentId":"pi_no_url"}'],
    'no-id' => [200, '{"vibrantUrl":"https://pay.example/no-id"}'],
    'empty' => [200, '{"paymentIntentId":"","vibrantUrl":""}'],
    'url-object' => [200, '{"paymentIntentId":"pi_obj","vibrantUrl":{"href":"https://pay.example/obj"}}'],
    'list' => [200, '[1,2]'],
    'not-json' => [200, '<html>maintenance</html>'],
    'server-error' => [500, '{"paymentIntentId":"pi_500","vibrantUrl":"https://pay.example/pi_500"}'],
    'unauthorized' => [401, '{"paymentIntentId":"pi_401","vibrantUrl":"https://pay.example/pi_401"}'],
    // rentalperiod.payment_id is varchar(100), payment_url varchar(500)
    'id-100' => [200, json_encode(['paymentIntentId' => str_repeat('i', 100), 'vibrantUrl' => 'https://pay.example/ok'])],
    'id-101' => [200, json_encode(['paymentIntentId' => str_repeat('i', 101), 'vibrantUrl' => 'https://pay.example/ok'])],
    'url-500' => [200, json_encode(['paymentIntentId' => 'pi_url', 'vibrantUrl' => 'https://pay.example/' . str_repeat('u', 480)])],
    'url-501' => [200, json_encode(['paymentIntentId' => 'pi_url', 'vibrantUrl' => 'https://pay.example/' . str_repeat('u', 481)])],
    // payment intent states for vibrant_payment_state()
    'state-succeeded' => [200, '{"id":"pi_1","status":"succeeded"}'],
    'state-number' => [200, '{"id":"pi_1","status":42}'],
];
[$code, $body] = ifset($answers, $key, [404, '{}']);
http_response_code($code);
header('Content-Type: application/json');
echo $body;
PHP);
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $this->port = (int)substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        $cmd = [PHP_BINARY, '-S', '127.0.0.1:' . $this->port, $this->dir . '/router.php'];
        $output = $this->dir . '/mock.out';
        $this->server = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', $output, 'w'], 2 => ['file', $output, 'a']], $pipes);
        $ready = false;
        for ($i = 0; $i < 50 && !$ready; $i++) {
            $probe = curl_init('http://127.0.0.1:' . $this->port . '/__ready');
            curl_setopt($probe, CURLOPT_RETURNTRANSFER, 1);
            curl_setopt($probe, CURLOPT_TIMEOUT_MS, 500);
            curl_exec($probe);
            $ready = (int)curl_getinfo($probe, CURLINFO_HTTP_CODE) === 204;
            curl_close($probe);
            if (!$ready) {
                usleep(100000);
            }
        }
        if (!$ready) {
            self::fail('the loopback Vibrant mock did not start on port ' . $this->port . ': ' . (string)file_get_contents($output));
        }
        putenv('SALDI_VIBRANT_API_BASE=http://127.0.0.1:' . $this->port);
        ini_set('error_log', $this->dir . '/php.log');
        // vibrant_create_payment_link() reads the answer through ifset(); the real helper, not a stub
        require_once __DIR__ . '/../../includes/std_func.php';
        require_once __DIR__ . '/../../includes/vibrantPayment.php';
    }

    protected function tearDown(): void
    {
        if (is_resource($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
        }
        putenv('SALDI_VIBRANT_API_BASE');
        if ($this->dir !== '') {
            exec('rm -rf ' . escapeshellarg($this->dir));
        }
    }

    /** @return list<array{0: string, 1: string, 2: string, 3: string}> one entry per request the mock got: method, path, API key, body */
    private function requestLog(): array
    {
        $log = $this->dir . '/requests.log';
        if (!file_exists($log)) {
            return []; // the mock has not been asked anything
        }
        $lines = file($log, FILE_IGNORE_NEW_LINES);
        self::assertIsArray($lines, 'the mock request log is readable');
        return array_map(static fn ($l) => json_decode($l, true), $lines);
    }

    /** @return list<array{string, string, string}> one line per request the mock got: method, path, API key */
    private function requests(): array
    {
        return array_map(static fn ($r) => array_slice($r, 0, 3), $this->requestLog());
    }

    public function testAnAnswerWithAPaymentIntentIdAndALinkGivesTheBinding(): void
    {
        ob_start();
        $link = vibrant_create_payment_link('ok', 12500);
        $this->assertSame('', ob_get_clean(), 'nothing printed');
        $this->assertSame(['id' => 'pi_ok', 'url' => 'https://pay.example/pi_ok'], $link);
        $this->assertSame([['POST', '/pos/v1/payment_link', 'ok']], $this->requests());
        $body = json_decode((string)ifset($this->requestLog(), [0, 3], ''), true);
        $this->assertEquals(['amount' => 12500], $body, 'the amount is sent');
    }

    /** @return array<string, array{string}> */
    public static function unusableAnswers(): array
    {
        return [
            'payment intent id is a number' => ['numeric-id'],
            'no link' => ['no-url'],
            'no payment intent id' => ['no-id'],
            'empty strings' => ['empty'],
            'link is an object' => ['url-object'],
            'a JSON list' => ['list'],
            'not JSON' => ['not-json'],
            'HTTP 500 with a link in the body' => ['server-error'],
            'HTTP 401 with a link in the body' => ['unauthorized'],
            'unknown key (404)' => ['unknown'],
            'payment intent id of 101 bytes' => ['id-101'],
            'link of 501 bytes' => ['url-501'],
        ];
    }

    #[DataProvider('unusableAnswers')]
    public function testAnAnswerThatCannotBeBoundGivesNoLink(string $key): void
    {
        set_error_handler(static function (int $no, string $msg): never {
            throw new ErrorException($msg, 0, $no);
        });
        try {
            ob_start();
            $link = vibrant_create_payment_link($key, 100);
            $out = ob_get_clean();
        } finally {
            restore_error_handler();
        }
        $this->assertSame('', $out, 'nothing printed in front of the JSON answer');
        $this->assertNull($link, 'no link the booking cannot be bound to');
        $this->assertCount(1, $this->requests(), 'one request to the mock');
    }

    public function testAnIdAndALinkThatJustFitTheBookingColumnsAreBound(): void
    {
        $this->assertSame(['id' => str_repeat('i', 100), 'url' => 'https://pay.example/ok'], vibrant_create_payment_link('id-100', 100));
        $link = vibrant_create_payment_link('url-500', 100);
        $this->assertSame(500, strlen((string)ifset($link, 'url', '')), 'a 500-byte link is kept whole');
    }

    public function testAnAnswerThatDoesNotFitIsLogged(): void
    {
        $this->assertNull(vibrant_create_payment_link('id-101', 100));
        $this->assertStringContainsString('payment intent id 101, link 22 bytes', (string)file_get_contents($this->dir . '/php.log'));
    }

    public function testNoAnswerAtAllGivesNoLinkAndIsLoggedNotPrinted(): void
    {
        proc_terminate($this->server);
        proc_close($this->server);
        $this->server = null;
        ob_start();
        $link = vibrant_create_payment_link('ok', 100);
        $this->assertSame('', ob_get_clean());
        $this->assertNull($link);
        $this->assertStringContainsString('vibrant_create_payment_link: the Vibrant request failed', (string)file_get_contents($this->dir . '/php.log'));
    }

    /** @return array<string, array{string, string|null}> */
    public static function paymentStates(): array
    {
        return [
            'a status' => ['state-succeeded', 'succeeded'],
            'a status that is not a string' => ['state-number', null],
            'no status (an unknown payment)' => ['no-id', null],
            'a list' => ['list', null],
            'not JSON' => ['not-json', null],
            'a 4xx answer' => ['unauthorized', null],
        ];
    }

    #[DataProvider('paymentStates')]
    public function testThePaymentStateIsVibrantsStatusStringOrNull(string $key, ?string $expected): void
    {
        // SST-913 Codex round 35: the answer is decoded as an array and its status read through ifset()
        ob_start();
        $state = vibrant_payment_state($key, 'pi_1');
        $this->assertSame('', ob_get_clean(), 'nothing printed');
        $this->assertSame($expected, $state);
        $this->assertSame([['GET', '/pos/v1/payment_intents/pi_1', $key]], $this->requests(), 'one request, no retry');
    }

    public function testThePaymentLinkPagesReadThePostedFieldsSafely(): void
    {
        // SST-913 Codex round 45: a request without "id" got a PHP warning in front of the JSON answer from a direct
        // $customerData["id"] read; every posted field must be read through ifset() (or ??), so the answer stays JSON only
        foreach (['mysale', 'remoteBooking'] as $page) {
            $source = (string)file_get_contents(__DIR__ . "/../../$page/vibrantPaymentLink.php");
            $this->assertStringContainsString('json_decode(file_get_contents("php://input"), true)', $source, $page);
            // a direct read is allowed only with ?? right after it
            $this->assertSame(0, preg_match('/\$customerData\s*\[[^\]]*\](?!\s*\?\?)/', $source), "$page reads a posted field directly");
            // a list or a float would cast to another booking's id: only a whole number or digits pass
            $this->assertStringContainsString('(is_int($requestedId) || (is_string($requestedId) && ctype_digit($requestedId))) ? (int)$requestedId : 0', $source, $page);
        }
    }

    /** @return array<string, array{mixed, bool}> the posted id and whether booking 5 is read */
    public static function postedIds(): array
    {
        return [
            'a list' => [[5], false],
            'a float' => [5.0, false],
            'digits with letters' => ['5abc', false],
            'zero' => [0, false],
            'no id' => [null, false],
            'digits as text' => ['5', true],
            'a whole number' => [5, true],
        ];
    }

    #[DataProvider('postedIds')]
    public function testOnlyABookingIdIsLookedUp($id, bool $readsBooking5): void
    {
        // Codex round 50: an id that is not one must be answered before any booking is read. Each page runs under php -S in a
        // copy of its tree whose includes/connect.php records every query (booking_query_quiet() and db_select() doubles).
        // The visitor's session has made booking 5 through the page (master's SST-1045 check; Mit salg is signed in as its
        // customer), so only the posted id decides.
        $root = $this->dir . '/site';
        foreach (['mysale', 'remoteBooking'] as $page) {
            exec('rm -rf ' . escapeshellarg($root));
            mkdir($root . '/includes/stdFunc', 0700, true);
            mkdir($root . '/' . $page, 0700);
            mkdir($root . '/sessions', 0700);
            copy(__DIR__ . "/../../$page/vibrantPaymentLink.php", "$root/$page/vibrantPaymentLink.php");
            foreach (['std_func.php', 'publicTenantDb.php', 'vibrantPayment.php', 'stdFunc/rentalBookingCustomer.php'] as $file) {
                symlink(realpath(__DIR__ . '/../../includes/' . $file), "$root/includes/$file");
            }
            if ($page === 'mysale') {
                symlink(realpath(__DIR__ . '/../../mysale/shopLookup.php'), "$root/mysale/shopLookup.php");
            }
            $sessionId = 'fixture' . bin2hex(random_bytes(8));
            $session = $page === 'mysale'
                ? ['rentalBookings' => ['mysale:fixture_1' => [5]], 'mySalePw' => $sessionId, 'mySaleAcId' => 7, 'mySaleDb' => 'fixture_1']
                : ['rentalBookings' => ['fixture_1' => [5]]];
            $sessionData = '';
            foreach ($session as $key => $value) {
                $sessionData .= $key . '|' . serialize($value); // PHP's default session format
            }
            file_put_contents("$root/sessions/sess_$sessionId", $sessionData);
            file_put_contents("$root/includes/ordrefunc.php", "<?php\n");
            file_put_contents("$root/includes/connect.php", <<<'PHP'
<?php
$sqhost = $squser = $sqpass = '';
$db_type = 'postgresql';
function db_connect(...$args) { return true; }
function booking_query_quiet($sql) {
    file_put_contents(__DIR__ . '/../queries.log', $sql . "\n", FILE_APPEND);
    return $sql === 'SELECT * FROM rentalperiod WHERE id = 5'
        ? ['order_id' => 1, 'payment_id' => 'pi_bound5', 'payment_url' => 'https://pay.example/bound5']
        : true;
}
function db_select($sql, ...$args) {
    file_put_contents(__DIR__ . '/../queries.log', $sql . "\n", FILE_APPEND);
    return stripos($sql, 'information_schema') !== false ? ['n' => 3] : false;
}
function db_fetch_array($result) { return is_array($result) ? $result : false; }
PHP);
            $socket = stream_socket_server('tcp://127.0.0.1:0');
            $port = (int)substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
            fclose($socket);
            $site = proc_open([PHP_BINARY, '-d', "session.save_path=$root/sessions", '-d', 'session.serialize_handler=php', '-S', '127.0.0.1:' . $port, '-t', $root], [0 => ['pipe', 'r'], 1 => ['file', "$root/site.out", 'w'], 2 => ['file', "$root/site.out", 'a']], $pipes);
            $body = false;
            $status = 0;
            try {
                for ($i = 0; $i < 50 && $body === false; $i++) {
                    $request = curl_init("http://127.0.0.1:$port/$page/vibrantPaymentLink.php");
                    curl_setopt($request, CURLOPT_RETURNTRANSFER, 1);
                    curl_setopt($request, CURLOPT_POST, 1);
                    $posted = ['db' => 'fixture_1'];
                    if ($id !== null) {
                        $posted['id'] = $id;
                    }
                    curl_setopt($request, CURLOPT_POSTFIELDS, json_encode($posted, JSON_PRESERVE_ZERO_FRACTION));
                    curl_setopt($request, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
                    curl_setopt($request, CURLOPT_COOKIE, session_name() . '=' . $sessionId);
                    $body = curl_exec($request);
                    $status = (int)curl_getinfo($request, CURLINFO_RESPONSE_CODE);
                    curl_close($request);
                    if ($body === false) {
                        usleep(100000);
                    }
                }
            } finally {
                proc_terminate($site);
                proc_close($site);
            }
            $this->assertIsString($body, "$page answered: " . (string)@file_get_contents("$root/site.out"));
            $answer = json_decode($body, true);
            $this->assertIsArray($answer, "$page answers one JSON document: $body");
            $queries = file_exists("$root/queries.log") ? file("$root/queries.log", FILE_IGNORE_NEW_LINES) : [];
            $rentalReads = array_values(array_filter($queries, static fn ($q) => stripos($q, 'FROM rentalperiod') !== false));
            $bookingReads = array_values(array_filter($rentalReads, static fn ($q) => strpos($q, 'SELECT * FROM rentalperiod WHERE id') !== false));
            if ($readsBooking5) {
                $this->assertSame(['SELECT * FROM rentalperiod WHERE id = 5'], $bookingReads, $page);
                $this->assertSame(['url' => 'https://pay.example/bound5', 'id' => 'pi_bound5'], $answer, $page);
            } else {
                $this->assertSame([], $rentalReads, "$page reads no booking for an id that is not one");
                if (strpos((string)file_get_contents("$root/$page/vibrantPaymentLink.php"), 'rental_booking_session_read()') !== false) {
                    // master's SST-1045 check refuses it first: it is not a booking this session made
                    $this->assertSame([403, ['error' => 'Unknown booking']], [$status, $answer], $page);
                } else {
                    // without that check (live before SST-1045) the page's own whole-number check answers, with the id as
                    // posted after json_encode() (the float 5.0 as 5), null when there is none
                    $this->assertSame(['error' => 'No order id found', 'id' => json_decode(json_encode($id), true)], $answer, $page);
                }
            }
            $this->assertSame([], $this->requests(), "$page asks the provider nothing");
        }
    }
}
