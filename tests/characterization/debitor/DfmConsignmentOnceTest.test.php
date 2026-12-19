<?php
// tests/characterization/debitor/DfmConsignmentOnceTest.test.php
//
// SST-1083: «Opret fragtbrev til Danske Fragtmænd» on an invoiced order (debitor/ordre.php, ordreside()) asks DFM for
// one consignment, and only once: a refresh or a second click of the POST, a second tab, or dfm_go in the address asks
// nothing more once the order has its consignment. Two overlapping POSTs (two users, a slow DFM) ask once.
// ordrer.fedex_label is only set when DFM answered with a consignment (201), so a failed attempt can be retried.
// The POST redirects to the order (Post/Redirect/Get), which then shows DFM's answer once.
// No DFM data is written to fixed debug files (/var/www/html/pblm/temp/..., ../../temp/dfm_api_temp).
//
// The page runs with a fake transport in place of cURL (run_debitor_order_page_dfm.php), so the real
// debitor/func/dfm_consignment.php runs and nothing is sent to DFM.
//
// History:
// 20261217 CL/MMR SST-1083 Created.
// 20261217 CL/MMR SST-1083 An unchecked private delivery and absent optional fields raise no warning (Codex round 1).

declare(strict_types=1);

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class DfmConsignmentOnceTest extends CharacterizationTestCase
{
    /** The transport dir of the fake DFM (answer, delay, calls.log). */
    private string $dfm = '';
    private bool $sessionB = false;
    /** @var list<string> the PHP warnings of the last request finish() waited for */
    private array $warnings = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        // opdat_4.0 adds the column on installed regnskaber
        self::rows('ALTER TABLE ordrer ADD COLUMN IF NOT EXISTS fedex_label bool DEFAULT false');
        self::rows("DELETE FROM settings WHERE var_grp IN ('DFM', 'DFM_Pickup')");
        foreach ([
            'dfm_id' => 'made-up-client', 'dfm_user' => 'made-up-user', 'dfm_pass' => 'made-up-pass', 'dfm_agree' => '12345',
            'dfm_hub' => '1', 'dfm_ship' => 'Dansk', 'dfm_good' => 'PL1', 'dfm_pay' => 'Sender',
            'dfm_url' => 'https://dfm.example.invalid', 'dfm_sercode' => 'AA',
        ] as $name => $value) {
            self::rows("INSERT INTO settings (var_grp, var_name, var_value) VALUES ('DFM', $1, $2)", [$name, $value]);
        }
    }

    protected function setUp(): void
    {
        $this->dfm = sys_get_temp_dir() . '/dfm-transport-' . bin2hex(random_bytes(6));
        mkdir($this->dfm);
        $this->answer('201');
    }

    protected function tearDown(): void
    {
        foreach (['answer', 'delay', 'calls.log'] as $file) {
            if (is_file("$this->dfm/$file")) {
                unlink("$this->dfm/$file");
            }
        }
        rmdir($this->dfm);
        if ($this->sessionB) {
            $master = CharacterizationEnv::connect(CharacterizationEnv::masterDb());
            CharacterizationEnv::rows($master, 'DELETE FROM online WHERE session_id = $1', [self::sessionB()]);
            pg_close($master);
            $this->sessionB = false;
        }
    }

    private function answer(string $status, int $delay = 0): void
    {
        file_put_contents("$this->dfm/answer", $status);
        file_put_contents("$this->dfm/delay", (string)$delay);
    }

    /** @return list<string> the consignments the page asked DFM for (token requests apart) */
    private function consignmentCalls(): array
    {
        $log = is_file("$this->dfm/calls.log") ? (string)file_get_contents("$this->dfm/calls.log") : '';
        return array_values(array_filter(explode("\n", $log), static fn(string $url): bool => str_contains($url, '/v1/Consignments')));
    }

    private function invoicedOrder(): int
    {
        $customer = self::$fx->debtor();
        $item = self::$fx->item(['salgspris' => 100]);
        $order = self::$fx->order($customer, [['item' => $item]], ['status' => 3]);
        self::rows("UPDATE ordrer SET fakturanr='9101', fakturadate=CURRENT_DATE, consignmentid=NULL, fedex_label=false WHERE id=$1", [$order['id']]);
        self::rows('UPDATE ordrelinjer SET leveret=antal WHERE ordre_id=$1', [$order['id']]);
        return (int)$order['id'];
    }

    /** @return array{consignmentid:?string, fedex_label:?string} */
    private static function order(int $id): array
    {
        return self::one('SELECT consignmentid, fedex_label FROM ordrer WHERE id=$1', [$id]);
    }

    /**
     * Starts a request to the order page without waiting for it.
     *
     * @param array<string, string> $post the form's fields, or [] for a GET
     * @return array{proc:resource, out:resource, err:resource, what:string}
     */
    private function start(string $query, array $post = [], ?string $session = null): array
    {
        $session ??= CharacterizationEnv::sessionId();
        $cmd = [PHP_BINARY, '-d', 'disable_functions=curl_init,curl_setopt,curl_exec,curl_getinfo',
            __DIR__ . '/../support/run_debitor_order_page_dfm.php', $this->dfm, $query, $session, $post === [] ? '' : http_build_query($post)];
        $err = tmpfile();
        $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => $err], $pipes);
        $this->assertIsResource($proc, 'the child php starts');
        fclose($pipes[0]);
        return ['proc' => $proc, 'out' => $pipes[1], 'err' => $err, 'what' => ($post === [] ? 'GET' : 'POST') . " ordre.php?$query"];
    }

    /**
     * Waits for a request start() began, and returns the page's HTML.
     *
     * @param array{proc:resource, out:resource, err:resource, what:string} $request
     */
    private function finish(array $request): string
    {
        $stdout = (string)stream_get_contents($request['out']);
        fclose($request['out']);
        proc_close($request['proc']);
        rewind($request['err']);
        $stderr = (string)stream_get_contents($request['err']);
        fclose($request['err']);
        $lines = array_values(array_filter(explode("\n", trim($stdout))));
        $res = $lines !== [] ? json_decode(end($lines), true) : null;
        $this->assertIsArray($res, "{$request['what']} answered no JSON line.\nstdout: $stdout\nstderr: $stderr");
        $this->assertStringNotContainsString('Fatal error', $stderr . $res['html'], "{$request['what']} crashed");
        $debugFiles = array_values(array_filter($res['warnings'], static fn(string $w): bool =>
            str_contains($w, 'pblm/temp') || str_contains($w, 'dfm_api_temp') || str_contains($w, 'debug_dfm')));
        $this->assertSame([], $debugFiles, "{$request['what']} writes no fixed debug file");
        $this->warnings = $res['warnings'];
        return (string)$res['html'];
    }

    /** @param array<string, string> $post */
    private function page(string $query, array $post = [], ?string $session = null): string
    {
        return $this->finish($this->start($query, $post, $session));
    }

    /** @return array<string, string> the DFM form's fields as the browser posts them on «Opret fragtbrev til Danske Fragtmænd» */
    private static function dfmForm(): array
    {
        return ['form_prodcode' => 'DayP', 'form_gooddes' => 'Testgods', 'tGrossWeight' => '0', 'dfm_pickup_group_id' => '0',
            'dfm_go' => 'Opret fragtbrev til Danske Fragtmænd'];
    }

    private static function assertRedirectsToTheOrder(int $id, string $html): void
    {
        self::assertMatchesRegularExpression('#<meta http-equiv="refresh" content="0;URL=ordre\.php\?id=' . $id . '(&amp;[^"]*)?">#', $html,
            'the POST redirects to the order (Post/Redirect/Get)');
        self::assertStringNotContainsString('name="dfm_go"', $html, 'the POST draws no form that a refresh could send again');
    }

    /** A second user's session, B's: two requests of one session would wait for each other at session_start(). */
    private function secondSession(): string
    {
        $master = CharacterizationEnv::connect(CharacterizationEnv::masterDb());
        try {
            CharacterizationEnv::rows($master, 'DELETE FROM online WHERE session_id = $1', [self::sessionB()]);
            CharacterizationEnv::rows($master,
                'INSERT INTO online (session_id, brugernavn, db, dbuser, rettigheder, regnskabsaar, logtime, revisor, language_id)
                 SELECT $1, brugernavn, db, dbuser, rettigheder, regnskabsaar, $2, revisor, language_id FROM online WHERE session_id = $3',
                [self::sessionB(), (string)time(), CharacterizationEnv::sessionId()]);
            $this->sessionB = true;
        } finally {
            pg_close($master);
        }
        return self::sessionB();
    }

    private static function sessionB(): string
    {
        return md5(CharacterizationEnv::sessionId() . ':B');
    }

    public function testOnePostAsksDfmOnceAndARefreshAsksNothing(): void
    {
        $id = $this->invoicedOrder();

        $opened = $this->page("id=$id");
        self::assertStringContainsString('name="dfm_go"', $opened, 'an invoiced order without a consignment offers the DFM button');

        self::assertRedirectsToTheOrder($id, $this->page("id=$id", self::dfmForm()));
        self::assertCount(1, $this->consignmentCalls(), 'one POST asks DFM for one consignment');
        $saved = self::order($id);
        self::assertNotSame('', trim((string)$saved['consignmentid']), 'the consignment number is saved');
        self::assertSame('t', $saved['fedex_label'], 'the label flag is set after DFM made the consignment');

        $shown = $this->page("id=$id");
        self::assertStringContainsString((string)$saved['consignmentid'], $shown, 'the order shows its consignment');
        self::assertStringNotContainsString('name="dfm_go"', $shown, 'and offers no second one');

        // F5 / «Send igen» of the POST, a double click, or a second tab that still has the form
        self::assertRedirectsToTheOrder($id, $this->page("id=$id", self::dfmForm()));
        self::assertCount(1, $this->consignmentCalls(), 'a second POST asks DFM nothing');
        self::assertSame($saved, self::order($id), 'and keeps the consignment');
    }

    public function testDfmGoInTheAddressAsksNothing(): void
    {
        $id = $this->invoicedOrder();

        $html = $this->page("id=$id&dfm_go=" . rawurlencode('Opret fragtbrev til Danske Fragtmænd'));

        self::assertSame([], $this->consignmentCalls(), 'a GET with dfm_go asks DFM nothing');
        self::assertSame(['consignmentid' => null, 'fedex_label' => 'f'], self::order($id));
        self::assertStringContainsString('name="dfm_go"', $html, 'the order still offers the button');
    }

    public function testAFailedAnswerSetsNoLabelAndCanBeRetried(): void
    {
        $id = $this->invoicedOrder();
        $this->answer('401');

        self::assertRedirectsToTheOrder($id, $this->page("id=$id", self::dfmForm()));
        self::assertCount(1, $this->consignmentCalls());
        self::assertSame(['consignmentid' => null, 'fedex_label' => 'f'], self::order($id), 'a refused consignment sets no label flag');

        $after = $this->page("id=$id");
        $refused = '#<p>[^<]*: 401<br />#'; // DFM's answer above the form: the error text and the status
        self::assertMatchesRegularExpression($refused, $after, "the order shows DFM's answer after the redirect");
        self::assertStringContainsString('name="dfm_go"', $after, 'and offers the button again');
        self::assertDoesNotMatchRegularExpression($refused, $this->page("id=$id"), 'once');

        $this->answer('201');
        self::assertRedirectsToTheOrder($id, $this->page("id=$id", self::dfmForm()));
        self::assertCount(2, $this->consignmentCalls(), 'the retry asks DFM once');
        $saved = self::order($id);
        self::assertNotSame('', trim((string)$saved['consignmentid']));
        self::assertSame('t', $saved['fedex_label']);
    }

    public function testTwoOverlappingPostsAskDfmOnce(): void
    {
        $id = $this->invoicedOrder();
        $this->answer('201', 2); // DFM takes 2 s: the second POST arrives while the first waits for it

        $first = $this->start("id=$id", self::dfmForm());
        usleep(300000);
        $second = $this->start("id=$id", self::dfmForm(), $this->secondSession());
        self::assertRedirectsToTheOrder($id, $this->finish($first));
        self::assertRedirectsToTheOrder($id, $this->finish($second));

        self::assertCount(1, $this->consignmentCalls(), 'two overlapping POSTs ask DFM for one consignment');
        self::assertNotSame('', trim((string)self::order($id)['consignmentid']));
    }

    public function testAnUncheckedPrivateDeliveryAndNoDescriptionRaiseNoWarning(): void
    {
        $id = $this->invoicedOrder();
        $post = self::dfmForm();
        unset($post['form_prodcode'], $post['form_gooddes'], $post['dfm_pickup_group_id']); // an unchecked checkbox posts no key

        self::assertRedirectsToTheOrder($id, $this->page("id=$id", $post));

        self::assertCount(1, $this->consignmentCalls());
        $own = array_values(array_filter($this->warnings, static fn(string $w): bool =>
            str_contains($w, 'form_prodcode') || str_contains($w, 'form_gooddes') || str_contains($w, 'dfm_pickup_group_id')));
        self::assertSame([], $own, 'the optional fields of the DFM form are read without warnings');
    }

    public function testTheReturnToTheOrderKeepsItsWayBack(): void
    {
        $id = $this->invoicedOrder();

        $html = $this->page("id=$id&returside=kassespor.php", self::dfmForm());

        self::assertStringContainsString('content="0;URL=ordre.php?id=' . $id . '&amp;returside=kassespor.php"', $html);
    }
}
