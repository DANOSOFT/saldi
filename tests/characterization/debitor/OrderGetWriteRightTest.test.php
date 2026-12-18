<?php
// 20261130 CL/MMR MB-178 The GET links that change an order on debitor/ordre.php need write, and links that only show it stay read.
//                 A read-only user is refused when role enforcement is 'deny'; in 'log' mode the request is logged.
//                 debitor/ordre.php prints on include, so the permission block is lifted from the source and run with a test $_GET.
//                 The customer move (konto_id without fokus) is decided by orderGetMovesCustomer() inside online.php's gate (Codex round 1).
//                 Codex round 2: the helper must find the same order as the page, which the test checks against the page's own id lines.
//                 Codex round 3: the move only runs when the gate let the request through for write; only the page's two expected warnings are ignored.
// 20261201 CL/MMR MB-178 Codex round 13: the helper is checked against a fixed table of what the move uses for each raw id, not against its own rule.
//                 The gate's check and the page's move are run side by side for every id form, and they always agree.
// 20261201 CL/MMR MB-178 Codex round 14: the page's block reads both ids before its first SQL.
//                 Its customer and afd lookups, the user lookup and the lev_ branch are run with the fixture database.
// 20261201 CL/MMR MB-178 Codex round 15: the lifted id lines read konto_id with ifset().
// 20261201 CL/MMR MB-178 Codex round 16: the check for a link that fills in an incomplete order is tested, and the page's fill-in is run beside it.
// 20261201 CL/MMR MB-178 Codex round 18: the move, the delivery-address update and the fill-in run through the page's calls of the named handlers.
// 20261201 CL/MMR MB-178 Codex round 19: the page's check is run for a request online.php has dropped, and must look nothing up.
// 20261201 CL/MMR MB-178 Codex round 20: a list value (key[]=...) read at the permission lines counts as missing, without a warning.
// 20261201 CL/MMR MB-178 Codex round 23: every helper with a return value documents it with @return.
// 20261201 CL/MMR MB-178 Codex round 24: a list value of a key that asks for write leaves the link a view link, without a warning.
// 20261203 CL/MMR MB-178 Codex round 28: the page prints nothing before online.php, so a refusal can answer 403 without output buffering.
// 20261204 CL/MMR MB-178 Codex round 31: the page includes online.php with __DIR__, and the checks look for that include.
//                 The lifted ordre_id fallback reads with ifset(), as the page now does.
// 20261204 CL/MMR MB-178 PR review: the move and fill-in matrices compare the check and the write-admitted action with outcomes written down apart from the check.
//                 A text lookup with tekst_id stays read, and a kundeordnr that matches no order asks for write.
//                 The user lookup and the lock check get the escaped and the raw user name as online.php sets them, and the card's pbs is trimmed.
// 20261204 CL/MMR MB-178 Codex round 35: the move matrix's description sits above its test again and describes the expected outcomes.
// 20261208 CL/MMR MB-178 Merge with SST-967: the lifted id lines read the id with (int) as the page now does, and the fill-in runs the page's case check first.
//                 After online.php the page takes konto_id from $_GET again; std_func.php is included once at the top level.
// 20261210 CL/MMR MB-178 Merge with master's #1199: an order link with a numeric konto_id asks for write with or without fokus, and the expectations say so.
//                 The check still decides for a konto_id that is not a number.
// 20261210 CL/MMR MB-178 Review (Greptile): the text lookup stops the page only for an id that (int) reads as other than 0, in the helper and at the permission lines.
// 20261218 CL/MMR MB-178 Merge with master: the one-line closures are arrow functions, so each line holds one statement (master's php-statements guardrail).

declare(strict_types=1);

namespace OrderGetWriteRightFixture {

    final class Rec
    {
        /** @var array<int, array<string, string>> Orders by id (konto_id, kundeordnr, and firmanavn / status where a test needs them). */
        public static array $orders = array();
        /** @var array<int, string> */
        public static array $queries = array();
        /** @var array<int, string> Statements sent to db_modify(). */
        public static array $writes = array();
        /** @var array<int, array<string, string>> Customer cards (adresser) by id. */
        public static array $customers = array();
        /** @var array<int, int> Order ids the page's case check refuses (sag_workflow_order_ok() below). */
        public static array $caseRefused = array();
        /** @var array<int, mixed> The ids sag_workflow_order_ok() was asked about. */
        public static array $caseChecks = array();
    }

    /** @return bool Always true, as the real db_modify() does for a statement that runs. */
    function db_modify($qtxt, $spor = '')
    {
        Rec::$writes[] = (string) $qtxt;
        return true;
    }

    /**
     * Answers the two queries orderGetMovesCustomer() makes from Rec::$orders.
     *
     * @return \ArrayIterator<int, array<string, mixed>> The rows the query finds in the fixture.
     */
    function db_select($qtxt, $spor = '')
    {
        $qtxt = (string) $qtxt;
        Rec::$queries[] = $qtxt;
        if (preg_match("/where kundeordnr = '(.*)'$/s", $qtxt, $m)) {
            $max = null;
            foreach (Rec::$orders as $id => $order) {
                if ($order['kundeordnr'] === str_replace("''", "'", $m[1])) {
                    $max = max((int) $max, $id);
                }
            }
            return new \ArrayIterator(array(array('id' => $max)));
        }
        if (preg_match("/^select \* from adresser where id = '(\d+)'$/", $qtxt, $m)) {
            return new \ArrayIterator(isset(Rec::$customers[(int) $m[1]]) ? array(Rec::$customers[(int) $m[1]]) : array());
        }
        if (preg_match("/^select firmanavn from adresser where id = '(\d+)'$/", $qtxt, $m)) {
            return new \ArrayIterator(isset(Rec::$customers[(int) $m[1]]) ? array(Rec::$customers[(int) $m[1]]) : array());
        }
        // orderGetFillsInCustomer(): the order with its status and whether its own customer card exists.
        if (preg_match("/ left join adresser on adresser\.id = ordrer\.konto_id where ordrer\.id = '(\d+)'$/", $qtxt, $m)) {
            if (!isset(Rec::$orders[(int) $m[1]])) {
                return new \ArrayIterator(array());
            }
            $o = Rec::$orders[(int) $m[1]];
            $card = isset(Rec::$customers[(int) $o['konto_id']]) ? $o['konto_id'] : null;
            return new \ArrayIterator(array(array('firmanavn' => $o['firmanavn'] ?? '', 'status' => $o['status'] ?? '0', 'adresse_id' => $card)));
        }
        // The page's status lookup with the raw id, which PostgreSQL reads in decimal (an inner join with the order's customer card).
        if (preg_match("/WHERE ordrer\.id = '([^']*)' AND adresser\.id=ordrer\.konto_id$/", $qtxt, $m)) {
            $n = preg_match('/^\s*\+?(\d+)\s*$/', $m[1], $d) ? (int) $d[1] : 0;
            if (!isset(Rec::$orders[$n]) || !isset(Rec::$customers[(int) Rec::$orders[$n]['konto_id']])) {
                return new \ArrayIterator(array());
            }
            return new \ArrayIterator(array(array('gruppe' => '1', 'status' => Rec::$orders[$n]['status'] ?? '0', 'sprog' => 'Dansk')));
        }
        if (preg_match("/where id = '(\d+)'$/", $qtxt, $m) && isset(Rec::$orders[(int) $m[1]])) {
            return new \ArrayIterator(array(Rec::$orders[(int) $m[1]]));
        }
        return new \ArrayIterator(array());
    }

    /** @return array<string, mixed>|false The next row, or false when there is none. */
    function db_fetch_array($q)
    {
        if (!$q instanceof \ArrayIterator || !$q->valid()) {
            return false;
        }
        $row = $q->current();
        $q->next();
        return $row;
    }

    /**
     * The town for a postal code; only reached when a customer card has a postnr without a bynavn.
     *
     * @return string A made-up town name.
     */
    function bynavn($postnr)
    {
        return 'By ' . $postnr;
    }

    /** @return string The value with single quotes doubled, as for PostgreSQL. */
    function db_escape_string($value)
    {
        return str_replace("'", "''", (string) $value);
    }

    /** The page's SST-967 case check (debitor/ordre.php), recorded: an order id in Rec::$caseRefused is not of the admitted case. */
    final class CaseRefused extends \RuntimeException
    {
    }

    /** @return bool False for an order id listed in Rec::$caseRefused, as the page's check for an order of another case. */
    function sag_workflow_order_ok($order_id)
    {
        Rec::$caseChecks[] = $order_id;
        return !in_array((int) $order_id, Rec::$caseRefused, true);
    }

    /** @return void Never returns: the page's refusal ends the request, here with CaseRefused. */
    function sag_workflow_refuse()
    {
        throw new CaseRefused('refused');
    }
}

namespace Saldi\Tests\DebtorOrderGetWriteRight {

    use OrderGetWriteRightFixture\Rec;
    use PHPUnit\Framework\Attributes\DataProvider;
    use PHPUnit\Framework\TestCase;

    // The page's id lines use the real if_isset() (doc/ai/convention_ifset.md: require it, never stub it).
    require_once __DIR__ . '/../../../includes/std_func.php';

    final class OrderGetWriteRightTest extends TestCase
    {
        private const ORDRE = __DIR__ . '/../../../debitor/ordre.php';
        private const MOVES = __DIR__ . '/../../../debitor/orderIncludes/orderGetMovesCustomer.php';
        private const ACTIONS = __DIR__ . '/../../../debitor/orderIncludes/orderCustomerActions.php';
        private const ONLINE = __DIR__ . '/../../../includes/online.php';

        /** @return string The file's source text. */
        private static function source(string $file): string
        {
            $src = file_get_contents($file);
            self::assertNotFalse($src, "could not read $file");
            return (string) $src;
        }

        /**
         * The page's permission lines run with this query string: the level it declares for online.php's gate, whether it
         * hands the gate a check, and that check.
         *
         * @param array<string, mixed> $get
         * @return array{level: ?string, check: bool, closure: mixed, request: array<string, ?string>, fokus: ?string, konto: ?string}
         */
        private static function permissionBlock(array $get): array
        {
            $src = self::source(self::ORDRE);
            $at = strpos($src, "\$modulnr = 5;\n");
            self::assertNotFalse($at, 'the permission block no longer starts at $modulnr = 5;');
            $close = "\n\t\$permission_level = 'write';\n}\n";
            $end = strpos($src, $close, $at);
            self::assertNotFalse($end, 'the permission block no longer ends with the write declaration');
            $block = substr($src, $at, $end + strlen($close) - $at);
            self::assertStringNotContainsString('db_', $block, 'the block runs before online.php and must not query');
            // The page loads std_func.php (ifset()) at the top of this block; the test has already required the real file.
            $block = str_replace("include(__DIR__ . '/../includes/std_func.php');\n", '', $block);
            // The check loads the helper when online.php runs it; here loadHelper() has put it in the fixture namespace.
            $block = str_replace("\t\trequire_once __DIR__ . '/orderIncludes/orderGetMovesCustomer.php';\n", '', $block);
            self::loadHelper();
            $_GET = $get;
            $permission_level = null;
            $permission_level_check = null;
            eval("namespace OrderGetWriteRightFixture;\n" . $block);
            return array('level' => $permission_level, 'check' => $permission_level_check instanceof \Closure, 'closure' => $permission_level_check,
                'request' => $orderLinkRequest, 'fokus' => $getFokus, 'konto' => $getKontoId);
        }

        /**
         * The level the page declares for online.php's gate with this query string, and whether it hands the gate a check.
         *
         * @param array<string, mixed> $get
         * @return array{level: ?string, check: bool}
         */
        private static function declared(array $get): array
        {
            $declared = self::permissionBlock($get);
            return array('level' => $declared['level'], 'check' => $declared['check']);
        }

        /**
         * Codex round 20: the page drops list values (key[]=...) from $_GET after online.php, so the values read at the permission
         * lines treat them as missing too, and the page's own $fokus is that same value. No "Array to string" warning follows.
         */
        public function testAListValueCountsAsMissing(): void
        {
            set_error_handler(function (int $no, string $msg): bool {
                throw new \ErrorException($msg, 0, $no);
            });
            try {
                $declared = self::permissionBlock(array('id' => '7001', 'konto_id' => '3', 'fokus' => array('lev_navn')));
                self::assertNull($declared['fokus']);
                self::assertTrue($declared['check'], 'id and konto_id without a usable fokus: the gate gets the check');
                self::assertNull(self::permissionBlock(array('id' => '7001', 'konto_id' => array('3')))['konto'], 'a list konto_id: no customer action');
                self::assertNull(self::permissionBlock(array('id' => array('7001'), 'konto_id' => '3'))['request']['id']);
                self::assertSame(array('id' => '7001', 'ordre_id' => null, 'kundeordnr' => null, 'konto_id' => '3', 'fokus' => 'kontonr', 'ret_tekst' => null,
                    'funktion' => null, 'vis_lev_addr' => null, 'vare_id' => null, 'tekst_id' => null, 'tekst_sag_id' => null, 'updateOrderCost' => null,
                    'godkendt' => null, 'sag_id' => null), self::permissionBlock(array('id' => '7001', 'konto_id' => '3', 'fokus' => 'kontonr'))['request']);
                // Codex round 24: a list value of a key that asks for write is dropped by the page too, so the link stays a view
                // link; the same key as a single value still asks for write (vis_lev_addr and vare_id also as '0').
                $scalar = array('vis_lev_addr' => '0', 'vare_id' => '0', 'tekst_id' => '1', 'tekst_sag_id' => '1', 'updateOrderCost' => '1', 'godkendt' => 'OK');
                foreach ($scalar as $key => $value) {
                    self::assertSame('write', self::declared(array('id' => '7001', $key => $value))['level'], "$key=$value asks for write");
                    self::assertNull(self::declared(array('id' => '7001', $key => array($value)))['level'], "{$key}[] is dropped by the page: a view link");
                }
                self::assertSame('write', self::declared(array('funktion' => 'opret_ordre', 'sag_id' => '4'))['level']);
                self::assertNull(self::declared(array('funktion' => array('opret_ordre'), 'sag_id' => '4'))['level'], 'funktion[] is dropped by the page');
            } finally {
                restore_error_handler();
            }
            $src = self::source(self::ORDRE);
            self::assertStringContainsString("\$fokus     = \$getFokus;", $src, "the page's \$fokus is the value read at the permission lines");
            self::assertStringContainsString("if (is_array(\$value) || preg_match('/^(search|sort|offset|rowcount|menu)\\[/', \$key)) {\n\t\tunset(\$_GET[\$key]);", $src, 'the page still drops list values from $_GET');
        }

        /**
         * Codex round 19: online.php empties $_GET when it drops a request (another company was opened in the meantime) and
         * runs the page's check after that. The check then looks nothing up, and the page drops the customer link values too.
         */
        public function testTheCheckAndTheActionsSkipARequestOnlineDropped(): void
        {
            Rec::$orders = array(7001 => array('konto_id' => '2', 'kundeordnr' => ''));
            $check = self::permissionBlock(array('id' => '7001', 'konto_id' => '3'))['closure'];
            self::assertInstanceOf(\Closure::class, $check);
            Rec::$queries = array();
            self::assertTrue($check(), 'the link moves the order: write');
            self::assertNotSame(array(), Rec::$queries);
            Rec::$queries = array();
            $_GET = null;
            try {
                self::assertFalse($check(), 'a dropped request is not checked');
            } finally {
                $_GET = array();
            }
            self::assertSame(array(), Rec::$queries, 'no lookup for a dropped request');
            $src = self::source(self::ORDRE);
            $online = strpos($src, "include(__DIR__ . '/../includes/online.php');\n");
            $drop = strpos($src, "if (!is_array(\$_GET)) {\n\t\$getKontoId = null;\n\t\$getFokus = null;\n} else {\n\t\$requestKontoId = ifset(\$_GET, 'konto_id');\n\tif (is_scalar(\$requestKontoId)) {\n\t\t\$getKontoId = (string) \$requestKontoId;\n\t}\n}\n");
            $block = strpos($src, "if (!strstr((string) \$getFokus, 'lev_') && is_numeric(\$getKontoId)) {");
            self::assertNotFalse($online);
            self::assertNotFalse($drop, 'the page no longer drops the customer link values after online.php');
            self::assertNotFalse($block);
            self::assertLessThan($drop, $online);
            self::assertLessThan($block, $drop);
            self::assertStringContainsString("} elseif (strstr((string) \$getFokus, 'lev_') && is_numeric(\$getKontoId) && \$id) {", $src);
        }

        /** @return array<string, array{0: array<string, mixed>}> */
        public static function writeLinks(): array
        {
            return array(
                'delivery address shown'        => array(array('id' => '7001', 'returside' => 'x', 'vis_lev_addr' => '1')),
                'delivery address hidden'       => array(array('id' => '7001', 'vis_lev_addr' => '0')),
                'order found by kundeordnr'     => array(array('kundeordnr' => 'KO-77', 'vis_lev_addr' => '1')),
                'item pick'                     => array(array('id' => '7001', 'vare_id' => '9002', 'fokus' => 'vare0')),
                'item pick, ordre_id'           => array(array('ordre_id' => '7001', 'vare_id' => '9002')),
                'standard text line'            => array(array('id' => '7001', 'tekst_id' => '1')),
                'standard text deleted'         => array(array('id' => '7001', 'tekst_id' => '1', 'slet_tekst' => '1')),
                'text line, empty ret_tekst'    => array(array('id' => '7001', 'ret_tekst' => '', 'tekst_id' => '1')),
                'text line, ordre_id lookup'    => array(array('ordre_id' => '7001', 'ret_tekst' => '7001', 'tekst_id' => '1')),
                'text line, lookup id reads 0'  => array(array('id' => '0.0', 'ret_tekst' => '1', 'tekst_id' => '1')),
                'case scope text line'          => array(array('id' => '7001', 'tekst_sag_id' => '3')),
                'cost recalculated'             => array(array('id' => '7001', 'updateOrderCost' => '1')),
                'card payment approved'         => array(array('id' => '7001', 'godkendt' => 'OK', 'modtaget' => '125')),
                // Unchanged rules from before MB-178.
                'new order for a customer'      => array(array('konto_id' => '2')),
                'account lookup moves an order' => array(array('id' => '7001', 'konto_id' => '3', 'fokus' => 'kontonr')),
                'order created from a case'     => array(array('funktion' => 'opret_ordre', 'sag_id' => '4', 'konto_id' => '2')),
            );
        }

        /** @param array<string, mixed> $get */
        #[DataProvider('writeLinks')]
        public function testALinkThatChangesTheOrderNeedsWrite(array $get): void
        {
            self::assertSame('write', self::declared($get)['level']);
        }

        /** @return array<string, array{0: array<string, mixed>}> */
        public static function readLinks(): array
        {
            return array(
                'open an order'            => array(array('id' => '7001')),
                'open from the order list' => array(array('id' => '7001', 'returside' => 'ordreliste.php', 'tjek' => '7001')),
                'open by kundeordnr'       => array(array('kundeordnr' => 'KO-77')),
                'text lookup'              => array(array('id' => '7001', 'ret_tekst' => '7001')),
                'text lookup, tekst_id'    => array(array('id' => '7001', 'ret_tekst' => '7001', 'tekst_id' => '1')),
                'text lookup, case text'   => array(array('id' => '7001', 'ret_tekst' => '7001', 'tekst_sag_id' => '3')),
                'item lookup sort'         => array(array('id' => '7001', 'sort' => 'varenr', 'fokus' => 'vare0', 'funktion' => 'vareOpslag')),
                'card payment declined'    => array(array('id' => '7001', 'godkendt' => 'afvist')),
                'blank new order'          => array(array()),
            );
        }

        /** @param array<string, mixed> $get */
        #[DataProvider('readLinks')]
        public function testALinkThatOnlyShowsTheOrderStaysRead(array $get): void
        {
            self::assertSame(array('level' => null, 'check' => false), self::declared($get));
        }

        /**
         * konto_id with an order id and no fokus hands the gate the check, which it runs after the database is open. Since master's
         * #1199 a numeric konto_id asks for write in any case, so the check decides the level only for the other values.
         */
        public function testACustomerLinkWithoutFokusHandsTheGateACheck(): void
        {
            $caseQuote = array('sag_id' => '4', 'konto_id' => '2', 'tjek' => '7001', 'id' => '7001', 'returside' => 'sager');
            self::assertSame(array('level' => 'write', 'check' => true), self::declared($caseQuote));
            self::assertSame(array('level' => 'write', 'check' => true), self::declared(array('ordre_id' => '7001', 'konto_id' => '3')));
            self::assertSame(array('level' => null, 'check' => true), self::declared(array('id' => '7001', 'konto_id' => '3abc')), 'not a number: the check decides');
            self::assertFalse(self::declared(array('id' => '7001', 'konto_id' => '3', 'fokus' => 'kontonr'))['check'], 'fokus is decided before online.php');
            self::assertFalse(self::declared(array('kundeordnr' => 'KO-77', 'konto_id' => '3'))['check'], 'no order id: already write');
        }

        /**
         * Master's rule from #1199: an order link with a numeric konto_id needs write with or without fokus (is_numeric(), so also
         * '0', ' 3', '3.0' and '+3'). Another konto_id value, an empty one or a list value is left to the check or stays a view link.
         */
        public function testANumericKontoIdWithAnOrderIdNeedsWrite(): void
        {
            foreach (array('2', '3', '0', ' 3', '3.0', '+3', '-3') as $konto) {
                foreach (array(array('id' => '7001'), array('ordre_id' => '7001')) as $order) {
                    $get = $order + array('konto_id' => $konto);
                    self::assertSame('write', self::declared($get)['level'], (string) json_encode($get));
                }
            }
            foreach (array('abc', '3abc', '0x3') as $konto) {
                self::assertSame(array('level' => null, 'check' => true), self::declared(array('id' => '7001', 'konto_id' => $konto)), $konto);
            }
            self::assertSame(array('level' => null, 'check' => false), self::declared(array('id' => '7001', 'konto_id' => '')), 'an empty konto_id');
            self::assertSame(array('level' => null, 'check' => false), self::declared(array('id' => '7001', 'konto_id' => array('3'))), 'a list value');
        }

        /**
         * Review (Greptile): the page shows the text lookup and stops only when ret_tekst is set and (int) of the id is not 0
         * (its tekstopslag() line). The helper's orderGetTextLookupExits() and the permission lines' $orderTextLookup are
         * compared with outcomes written down by hand.
         */
        public function testTheTextLookupStopsThePageOnlyForAnIdOtherThanZero(): void
        {
            self::assertStringContainsString("if ((\$ret_tekst = if_isset(\$_GET, NULL, 'ret_tekst')) && (\$id = (int) if_isset(\$_GET, NULL, 'id'))) tekstopslag(\$sort, \$id);",
                self::source(self::ORDRE), 'the page still reads the lookup id with (int)');
            self::loadHelper();
            $stops = array('7001' => true, ' 7001' => true, '+7001' => true, '7001abc' => true, '1e3' => true, '-7001' => true,
                '0' => false, '0.0' => false, '00' => false, 'abc' => false, '' => false);
            foreach ($stops as $id => $expected) {
                $get = array('id' => (string) $id, 'ret_tekst' => '1');
                self::assertSame($expected, \OrderGetWriteRightFixture\orderGetTextLookupExits($get), 'helper: ' . json_encode($get));
                $block = self::permissionBlock($get + array('tekst_id' => '1'));
                self::assertSame($expected ? null : 'write', $block['level'], 'permission lines: ' . json_encode($get));
            }
            self::assertFalse(\OrderGetWriteRightFixture\orderGetTextLookupExits(array('id' => '7001')), 'no ret_tekst');
            self::assertFalse(\OrderGetWriteRightFixture\orderGetTextLookupExits(array('id' => '7001', 'ret_tekst' => '0')), "ret_tekst '0'");
            self::assertFalse(\OrderGetWriteRightFixture\orderGetTextLookupExits(array('id' => array('7001'), 'ret_tekst' => '1')), 'a list value');
        }

        /** Loads debitor/orderIncludes/orderGetMovesCustomer.php into the fixture namespace, so its queries reach the stubs. */
        private static function loadHelper(): void
        {
            if (function_exists('OrderGetWriteRightFixture\orderGetMovesCustomer')) {
                return;
            }
            foreach (array(self::MOVES, self::ACTIONS) as $file) {
                $src = self::source($file);
                self::assertStringStartsWith('<?php', $src);
                eval("namespace OrderGetWriteRightFixture;\n" . substr($src, 5));
            }
        }

        /**
         * @param array<string, mixed> $get
         * @return bool What orderGetMovesCustomer() says for this query string.
         */
        private static function moves(array $get): bool
        {
            self::loadHelper();
            return \OrderGetWriteRightFixture\orderGetMovesCustomer($get);
        }

        /**
         * The order debitor/ordre.php itself works on: its own id lines (the first $id read, the sag_id block, the kundeordnr
         * lookup and the ordre_id fallback) lifted from the page and run with this query string.
         *
         * @param array<string, mixed> $get
         * @return mixed The page's $id after its id lines: an int since SST-967 reads it with (int) (0 when the link names no order).
         */
        private static function pageRawOrderId(array $get, $sagId)
        {
            $src = self::source(self::ORDRE);
            $parts = array(
                "\$id        = if_isset(\$_GET, NULL, 'id');\n",
                "if (empty(\$sag_id)) { #20210715\n\t\$id = if_isset(\$_GET['id']);\n\tif (!\$id) \$id = if_isset(\$_GET['ordre_id']);\n\t\$id = (int) \$id;\n}\n",
                "if (isset(\$_GET['kundeordnr']) && \$_GET['kundeordnr']) { #20200407\n\t\$qtxt = \"select max(id) as id from ordrer where kundeordnr ='\" . db_escape_string(\$_GET['kundeordnr']) . \"'\";\n\t\$r = db_fetch_array(db_select(\$qtxt, __FILE__ . \" linje \" . __LINE__));\n\t\$id = (int) \$r['id'];\n}\n",
                "\nif (!\$id) \$id = ifset(\$_GET, 'ordre_id');\n\$id = (int) \$id;\n",
            );
            $at = 0;
            foreach ($parts as $part) {
                $found = strpos($src, $part, $at);
                self::assertNotFalse($found, "debitor/ordre.php no longer has: $part");
                $at = $found + strlen($part);
            }
            // The stub keeps kundeordnr as given; the page's query text differs only in spacing from the helper's.
            $code = str_replace("kundeordnr ='", "kundeordnr = '", implode('', $parts));
            $_GET = $get;
            $sag_id = $sagId;
            $id = null;
            // The sag_id block's legacy lines pass $_GET['id'] and $_GET['ordre_id'] by value to if_isset(), which warns when that
            // key is missing. That is today's page behaviour, not part of what is compared, so exactly those two warnings from the
            // lifted lines are let through. The last ordre_id fallback reads with ifset() and does not warn. Any other warning still
            // reaches PHPUnit.
            set_error_handler(function (int $no, string $msg, string $file): bool {
                return $no === E_WARNING
                    && in_array($msg, array('Undefined array key "id"', 'Undefined array key "ordre_id"'), true)
                    && strpos($file, __FILE__ . '(') === 0 && strpos($file, "eval()'d code") !== false;
            });
            try {
                eval("namespace OrderGetWriteRightFixture;\n" . $code);
            } finally {
                restore_error_handler();
            }
            return $id;
        }

        /**
         * The order the customer move uses for the page's id, written out by hand (not with the helper's rule). Since SST-967 the
         * page reads its id with (int), so the move gets a whole number: a positive one within the integer range is that order;
         * 0, a negative id and a value above the integer range name no order. ('7001.0' and ' 7001 ' reach the move as 7001,
         * 'abc' and '0x1B59' as 0, and a list value as 1, which the page never sees, as it drops list values before.)
         */
        private const MOVE_ORDER = array(
            '0' => 0, '1' => 1, '7001' => 7001, '7002' => 7002, '-7001' => 0, '2147483648' => 0,
        );

        /**
         * @param mixed $raw
         * @return int The order the move uses for that raw id, or 0 for none.
         */
        private static function moveOrder($raw): int
        {
            if ($raw === null || $raw === false || is_array($raw)) {
                return 0;
            }
            self::assertArrayHasKey((string) $raw, self::MOVE_ORDER, 'no expected order written down for ' . var_export($raw, true));
            return self::MOVE_ORDER[(string) $raw];
        }

        public function testTheHelperFindsTheSameOrderAsThePage(): void
        {
            self::loadHelper();
            Rec::$orders = array(7001 => array('konto_id' => '2', 'kundeordnr' => 'KO-77'), 7002 => array('konto_id' => '5', 'kundeordnr' => ''));
            $values = array(null, '', '0', '7001', '7002', 'abc', array('7001'), '+7001', ' 7001 ', '007001', "\t7002\n", '7001.0', '-7001', '2147483648', '0x1B59');
            $numbers = array(null, '', 'KO-77', 'none');
            foreach ($values as $id) {
                foreach ($values as $ordreId) {
                    foreach ($numbers as $kundeordnr) {
                        $get = array_filter(array('id' => $id, 'ordre_id' => $ordreId, 'kundeordnr' => $kundeordnr), fn ($v) => $v !== null);
                        foreach (array(null, '4') as $sagId) {
                            $label = json_encode($get) . ' sag_id ' . var_export($sagId, true);
                            // The page's $sag_id is the request's sag_id, which the permission lines pass on to the helper.
                            $withSag = $sagId === null ? $get : $get + array('sag_id' => $sagId);
                            self::assertSame(self::moveOrder(self::pageRawOrderId($get, $sagId)), \OrderGetWriteRightFixture\orderGetLinkOrderId($withSag), $label);
                        }
                    }
                }
            }
        }

        public function testTheCheckIsTrueOnlyWhenTheCustomerDiffers(): void
        {
            Rec::$queries = array();
            Rec::$orders = array(7001 => array('konto_id' => '2', 'kundeordnr' => "KO-'77"), 7002 => array('konto_id' => '5', 'kundeordnr' => ''));
            self::assertFalse(self::moves(array('id' => '7001', 'konto_id' => '2')), 'own customer: the case pages');
            self::assertFalse(self::moves(array('sag_id' => '4', 'konto_id' => '2', 'tjek' => '7001', 'id' => '7001', 'returside' => 'sager')), 'case page link');
            self::assertTrue(self::moves(array('id' => '7001', 'konto_id' => '3')));
            self::assertTrue(self::moves(array('ordre_id' => '7001', 'konto_id' => '3')));
            // Codex round 2: only the order the page works on counts. id wins over ordre_id, a kundeordnr wins over both.
            self::assertFalse(self::moves(array('id' => '7001', 'ordre_id' => '7002', 'konto_id' => '2')), 'id is the order; ordre_id is not used');
            self::assertTrue(self::moves(array('id' => '7001', 'ordre_id' => '7002', 'konto_id' => '5')));
            self::assertFalse(self::moves(array('id' => '7002', 'kundeordnr' => "KO-'77", 'konto_id' => '2')), 'the kundeordnr order is the order');
            self::assertTrue(self::moves(array('id' => '7002', 'kundeordnr' => "KO-'77", 'konto_id' => '5')));
            self::assertTrue(self::moves(array('id' => '7002', 'kundeordnr' => 'none', 'ordre_id' => '7001', 'konto_id' => '5')), 'no kundeordnr match: ordre_id');
            self::assertFalse(self::moves(array('id' => '7002', 'kundeordnr' => 'none', 'konto_id' => '2')), 'no kundeordnr match, no ordre_id: no order');
            self::assertFalse(self::moves(array('id' => '7001', 'ret_tekst' => '7001', 'konto_id' => '3')), 'the text lookup stops before the move');
            self::assertFalse(self::moves(array('id' => '9999', 'konto_id' => '3')), 'no such order: nothing to move');
            self::assertFalse(self::moves(array('id' => '7001', 'konto_id' => 'abc')), 'the page only moves for a numeric konto_id');
            self::assertFalse(self::moves(array('id' => '7001', 'konto_id' => '0')));
            self::assertFalse(self::moves(array('id' => array('7001'), 'konto_id' => '3')), 'an array id names no order');
            self::assertContains("select konto_id from ordrer where id = '7001'", Rec::$queries, 'the order id is cast to an integer');
            self::assertContains("select max(id) as id from ordrer where kundeordnr = 'KO-''77'", Rec::$queries, 'kundeordnr is escaped');
        }

        /**
         * Text in debitor/ordre.php from $from up to and including $through (searched after $from).
         *
         * @return string The source text from $from up to and including $through.
         */
        private static function lift(string $from, string $through): string
        {
            $src = self::source(self::ORDRE);
            $at = strpos($src, $from);
            self::assertNotFalse($at, "debitor/ordre.php no longer has: $from");
            $end = strpos($src, $through, $at);
            self::assertNotFalse($end, "debitor/ordre.php no longer reaches: $through");
            return substr($src, $at, $end + strlen($through) - $at);
        }

        /** The two lines at the top of the customer block that read both ids as whole numbers, before any SQL there. */
        private const READ_IDS = "\t\$konto_id = orderGetPositiveInt(\$getKontoId);\n\t\$moveOrderId = orderGetPositiveInt(\$id);\n";
        /** The page's line that tells whether the gate admitted the request for write. */
        private const ADMITTED = "\$orderWriteAdmitted = (isset(\$permission_level) && \$permission_level === 'write') || ifset(\$_SERVER, 'REQUEST_METHOD') === 'POST';\n";
        /** The page's calls of the named handlers. */
        private const MOVE_CALL = "\torderMoveToCustomer(\$moveOrderId, \$konto_id, \$orderWriteAdmitted, orderPickCustomerValues(get_defined_vars()));\n";
        private const FILL_CALL = "\t\$fillOrderId = orderGetPositiveInt(\$id);\n"
            . "\t// SST-967 an order without a firmanavn is checked against the case that admitted the page before it is filled in, as on master.\n"
            . "\t\$filled = orderFillInCustomer(\$fillOrderId, \$orderWriteAdmitted, orderPickCustomerValues(get_defined_vars()), function () use (\$id) {\n"
            . "\t\tif (\$id && !sag_workflow_order_ok(\$id)) {\n\t\t\tsag_workflow_refuse();\n\t\t}\n\t});\n";
        /** SST-967's case check just before the page's call of orderMoveToCustomer(). */
        private const MOVE_CASE_CHECK = "\tif (\$id && !sag_workflow_order_ok(\$id)) {\n\t\tsag_workflow_refuse();\n\t}\n"
            . "\t// MB-178 The customer move (another customer than the order has) is the named handler orderMoveToCustomer().\n";
        private const LEV_CALL = "\t\$konto_id = orderGetPositiveInt(\$getKontoId);\n\t\$delivery = orderSetDeliveryCustomer(orderGetPositiveInt(\$id), \$konto_id);\n";

        /**
         * The page's customer move: the two id lines at the top of the customer block, the page's admission line and its call of
         * orderMoveToCustomer(), run with the fixture's database. Returns the statements sent to db_modify().
         *
         * @param mixed $id The page's raw $id.
         * @param mixed $konto_id The konto_id request value ($getKontoId in the page).
         * @param array<string, string> $values Page variables the update writes.
         * @return array<int, string>
         */
        private static function runMove($id, $konto_id, ?string $permission_level, string $method, array $values = array()): array
        {
            self::loadHelper();
            $src = self::source(self::ORDRE);
            $block = strpos($src, "if (!strstr((string) \$getFokus, 'lev_') && is_numeric(\$getKontoId)) {");
            self::assertNotFalse($block, 'the customer block is gone');
            $load = "\trequire_once __DIR__ . '/orderIncludes/orderGetMovesCustomer.php';\n\trequire_once __DIR__ . '/orderIncludes/orderCustomerActions.php';\n" . self::READ_IDS;
            $at = strpos($src, $load, $block);
            self::assertNotFalse($at, 'the block no longer loads the helpers and reads both ids first');
            self::assertFalse(strpos(substr($src, $block, $at - $block), 'db_select'), 'SQL runs before the ids are read');
            self::assertLessThan($block, strpos($src, self::ADMITTED), 'the admission is read before the block');
            self::assertNotFalse(strpos($src, self::MOVE_CALL, $at), 'the block no longer calls orderMoveToCustomer()');
            $code = self::READ_IDS . self::ADMITTED . self::MOVE_CALL;
            Rec::$writes = array();
            $run = function () use ($code, $id, $konto_id, $permission_level, $method, $values): void {
                $kontonr = $kundeordnr = $firmanavn = $addr1 = $addr2 = $postnr = $bynavn = $land = $kontakt = '';
                $lev_navn = $lev_addr1 = $lev_addr2 = $lev_postnr = $lev_bynavn = $lev_email = $lev_land = $lev_kontakt = '';
                $vis_lev_addr = $betalingsdage = $betalingsbet = $cvrnr = $ean = $momssats = $institution = $email = '';
                $mail_fakt = $phone = $udskriv_til = $notes = $tidspkt = $pbs = $afd = '';
                $felt_1 = $felt_2 = $felt_3 = $felt_4 = $felt_5 = '';
                extract($values);
                $getKontoId = $konto_id;
                $_SERVER['REQUEST_METHOD'] = $method;
                eval("namespace OrderGetWriteRightFixture;\n" . $code);
            };
            try {
                $run();
            } finally {
                unset($_SERVER['REQUEST_METHOD']);
            }
            return Rec::$writes;
        }

        /**
         * Codex round 14: the block's first lookups (the customer card and the order's afd) and the lev_ branch use the whole
         * numbers, not the raw request values; the user lookup escapes brugernavn.
         */
        public function testTheBlockLookupsUseTheWholeNumbers(): void
        {
            self::loadHelper();
            $run = function (string $code, array $vars): array {
                Rec::$queries = Rec::$writes = array();
                extract($vars);
                eval("namespace OrderGetWriteRightFixture;\n" . $code);
                return array_merge(Rec::$queries, Rec::$writes);
            };
            $customer = self::READ_IDS . "\t\$q = db_select(\"select * from adresser where id = '\$konto_id'\", __FILE__ . \" linje \" . __LINE__);\n";
            self::assertStringContainsString($customer, self::source(self::ORDRE));
            self::assertSame(array("select * from adresser where id = '3'"), $run($customer, array('id' => ' 7001', 'getKontoId' => '+3')));
            Rec::$orders = array(7001 => array('konto_id' => '2', 'kundeordnr' => '', 'afd' => '1'));
            $afd = self::lift("\tif (!\$afd && \$moveOrderId) {", "\t}\n");
            self::assertSame(array("select afd,ref from ordrer where id = '7001'"), $run($afd, array('afd' => 0, 'moveOrderId' => 7001)));
            self::assertSame(array(), $run($afd, array('afd' => 0, 'moveOrderId' => 0)), 'no order: no lookup');
            $user = self::lift("\t\$qtxt = \"select id,ansat_id from brugere where brugernavn = '\"", "\$r = db_fetch_array(db_select(\$qtxt, __FILE__ . \" linje \" . __LINE__));\n");
            // online.php sets $brugernavn escaped and $brugernavn_raw as stored; the lookup escapes the stored name once.
            $names = array('brugernavn' => "o''neil", 'brugernavn_raw' => "o'neil");
            self::assertSame(array("select id,ansat_id from brugere where brugernavn = 'o''neil'"), $run($user, $names));
            $lock = self::lift("\t\t\$query = db_select(\"select hvem from ordrer where id = '\$fillOrderId'", "__FILE__ . \" linje \" . __LINE__);\n");
            self::assertSame(array("select hvem from ordrer where id = '7001' and hvem != '' and hvem != 'o''neil'"), $run($lock, $names + array('fillOrderId' => 7001)));
            // The card's pbs is trimmed as before MB-178: a padded 'FI ' reaches the order as 'FI'; a missing value stays empty.
            $pbsLine = self::lift("\t\t\$pbs = trim((string) ifset(\$r, 'pbs', ''));", "\n");
            foreach (array('FI ' => 'FI', ' 01 ' => '01', '' => '') as $stored => $want) {
                $r = array('pbs' => $stored);
                eval($pbsLine);
                self::assertSame($want, $pbs, var_export($stored, true));
            }
            $r = array();
            eval($pbsLine);
            self::assertSame('', $pbs, 'no pbs on the card');
            // The lev_ branch (fokus starting with lev_): its update named the order by the raw id, unquoted.
            self::assertStringContainsString("\trequire_once __DIR__ . '/orderIncludes/orderCustomerActions.php';\n" . self::LEV_CALL, self::source(self::ORDRE));
            $lev = self::LEV_CALL;
            Rec::$customers = array(3 => array('firmanavn' => "Kunde's", 'addr1' => 'Vej 1', 'addr2' => '', 'postnr' => '1000', 'bynavn' => 'By', 'kontakt' => '', 'land' => 'DK'));
            $q = $run($lev, array('id' => '+7001', 'getKontoId' => '3'));
            self::assertSame("select * from adresser where id = '3'", $q[0]);
            self::assertStringEndsWith(" where id = '7001'", $q[1]);
            self::assertStringContainsString("lev_navn='Kunde''s'", $q[1]);
            self::assertSame(array("select * from adresser where id = '3'"), $run($lev, array('id' => '7001x', 'getKontoId' => '3')), 'not a whole number: no update');
            Rec::$customers = array();
        }

        /**
         * The customer move runs only for a request the gate admitted for write, so a GET admitted for read cannot move the
         * order even if it changed between the gate's lookup and the move. Its SQL uses the whole numbers and escapes the
         * customer card values read raw.
         */
        public function testTheMoveOnlyRunsForARequestAdmittedForWrite(): void
        {
            Rec::$orders = array(7001 => array('konto_id' => '5', 'kundeordnr' => ''));
            self::assertSame(array(), self::runMove('7001', '3', null, 'GET'), 'admitted for read: no move, even when the stored customer now differs');
            self::assertSame(array(), self::runMove('7001', '3', 'read', 'GET'));
            $raw = array('kontonr' => "K'1", 'phone' => "O'Hara", 'betalingsbet' => "Net'to", 'mail_fakt' => "o'n", 'pbs' => "B'S", 'betalingsdage' => "8'");
            $w = self::runMove('7001', '3', 'write', 'GET', $raw);
            self::assertCount(1, $w, 'admitted for write: the move runs as before');
            self::assertStringStartsWith("update ordrer set konto_id='3',kontonr='K''1',kundeordnr=''", $w[0]);
            self::assertStringEndsWith("where id='7001'", $w[0]);
            $escaped = array("phone='O''Hara'", "betalingsbet='Net''to'", "mail_fakt='o''n'", "pbs='B''S'", "betalingsdage='8'''");
            foreach ($escaped as $part) {
                self::assertStringContainsString($part, $w[0]);
            }
            self::assertCount(1, self::runMove('7001', '3', null, 'POST'), 'a POST was checked for write by the gate');
            self::assertSame(array(), self::runMove('7001', '5', 'write', 'GET'), 'same customer: nothing to move');
            // Codex round 13: '+7001' and ' 7001' name the same order as '7001', and the SQL gets the plain number.
            $w = self::runMove('+7001', '+3', 'write', 'GET', array('felt_1' => 'x'));
            self::assertCount(2, $w);
            self::assertStringStartsWith("update ordrer set konto_id='3',", $w[0]);
            self::assertStringEndsWith("where id='7001'", $w[0]);
            self::assertSame("update ordrer set felt_1='x' where id = '7001'", $w[1]);
            self::assertCount(1, self::runMove(' 7001', '3', 'write', 'GET'));
            self::assertSame(array(), self::runMove('7001.0', '3', 'write', 'GET'), 'no order: nothing to move');
            self::assertSame(array(), self::runMove('7001', '3.0', 'write', 'GET'), 'not a whole customer id: nothing to move');
            self::assertSame(array(), self::runMove('9999', '3', 'write', 'GET'), 'no such order: nothing to move');
        }

        /**
         * The order each id form names in the matrices below, written down apart from orderGetPositiveInt(). The page reads its id
         * with (int) (SST-967), so '7001.0' names order 7001 too; the other forms not listed name no order.
         */
        private const ORDER_OF = array('7001' => 7001, '+7001' => 7001, ' 7001 ' => 7001, '007001' => 7001, '7001.0' => 7001, '7002' => 7002);
        /** The customer each konto_id form names. */
        private const KONTO_OF = array('2' => 2, '3' => 3, '5' => 5, '+3' => 3, ' 3' => 3, '03' => 3);

        /**
         * Codex round 13, PR review: the gate's check and the page's move are each compared with an outcome written down apart
         * from the check (ORDER_OF, KONTO_OF and the stored customer), for every form of the ids. The move always gets write
         * admission here, so a check that wrongly says «no move» fails instead of hiding behind a read-admitted move. The page
         * only reaches the move for an is_numeric() konto_id. The read-admission checks are in testTheMoveOnlyRunsForARequestAdmittedForWrite().
         */
        public function testTheGateCheckAndTheMoveAgree(): void
        {
            Rec::$orders = array(7001 => array('konto_id' => '2', 'kundeordnr' => 'KO-77'), 7002 => array('konto_id' => '5', 'kundeordnr' => ''));
            $ids = array('7001', '+7001', ' 7001 ', '007001', '7002', '7001.0', '-7001', '2147483648', '0x1B59', 'abc', '9999');
            $kontos = array('2', '3', '5', '+3', ' 3', '03', '3.0', '-3', 'abc', '0');
            foreach ($ids as $id) {
                foreach ($kontos as $konto) {
                    $get = array('id' => $id, 'konto_id' => $konto);
                    $expected = isset(self::ORDER_OF[$id], self::KONTO_OF[$konto])
                        && (int) Rec::$orders[self::ORDER_OF[$id]]['konto_id'] !== self::KONTO_OF[$konto];
                    self::assertSame($expected, self::moves($get), 'check: ' . json_encode($get));
                    // The move admitted for write, whatever the check says: it moves exactly the expected links.
                    $moved = is_numeric($konto) && self::runMove(self::pageRawOrderId($get, null), $konto, 'write', 'GET') !== array();
                    self::assertSame($expected, $moved, 'move: ' . json_encode($get));
                }
            }
            self::assertTrue(self::moves(array('id' => '+7001', 'konto_id' => '3')), "'+7001' is order 7001: a move, so write");
            self::assertFalse(self::moves(array('id' => '+7001', 'konto_id' => '2')), "'+7001' with its own customer stays a view link");
        }

        /**
         * @param array<string, mixed> $get
         * @return bool What orderGetFillsInCustomer() says for this query string.
         */
        private static function fills(array $get): bool
        {
            self::loadHelper();
            return \OrderGetWriteRightFixture\orderGetFillsInCustomer($get);
        }

        /**
         * Codex round 16: a customer link with the order's own customer still writes when the order is incomplete (status below
         * 3, no firmanavn): the page copies the customer card onto it. The gate's check asks for write exactly then.
         */
        public function testTheCheckAsksForWriteWhenTheLinkFillsInAnIncompleteOrder(): void
        {
            Rec::$customers = array(2 => array('firmanavn' => 'Kunde 2'), 4 => array('firmanavn' => ''), 6 => array('firmanavn' => '0'));
            Rec::$orders = array(
                7001 => array('konto_id' => '2', 'kundeordnr' => '', 'firmanavn' => '', 'status' => '1'),
                7002 => array('konto_id' => '2', 'kundeordnr' => '', 'firmanavn' => 'Kunde 2', 'status' => '1'),
                7003 => array('konto_id' => '2', 'kundeordnr' => '', 'firmanavn' => '', 'status' => '3'),
                7004 => array('konto_id' => '9', 'kundeordnr' => '', 'firmanavn' => '', 'status' => '3'),
            );
            self::assertTrue(self::fills(array('id' => '7001', 'konto_id' => '2')), 'incomplete order, own customer: the details are filled in');
            self::assertTrue(self::fills(array('id' => '+7001', 'konto_id' => ' 2')));
            self::assertTrue(self::fills(array('sag_id' => '4', 'konto_id' => '2', 'tjek' => '7001', 'id' => '7001', 'returside' => 'sager')), 'the case page link too');
            self::assertFalse(self::fills(array('id' => '7002', 'konto_id' => '2')), 'the order has a firmanavn: nothing is filled in');
            self::assertFalse(self::fills(array('id' => '7003', 'konto_id' => '2')), 'status 3 or more: nothing is filled in');
            self::assertTrue(self::fills(array('id' => '7004', 'konto_id' => '2')), "the order's own customer card is missing: the page reads status 0");
            self::assertFalse(self::fills(array('id' => '7001', 'konto_id' => '4')), 'the customer card has no firmanavn');
            self::assertFalse(self::fills(array('id' => '7001', 'konto_id' => '6')), "a firmanavn '0' is empty for the page");
            self::assertFalse(self::fills(array('id' => '7001', 'konto_id' => '5')), 'no such customer card');
            self::assertFalse(self::fills(array('id' => '9999', 'konto_id' => '2')), 'no such order');
            self::assertFalse(self::fills(array('id' => '7001', 'konto_id' => '2', 'ret_tekst' => '1')), 'the text lookup stops first');
            self::assertSame(array('level' => 'write', 'check' => true), self::declared(array('id' => '7001', 'konto_id' => '2')), 'the page hands the gate the check (and a numeric konto_id asks for write anyway)');
            self::assertStringContainsString('return orderGetMovesCustomer($orderLinkRequest) || orderGetFillsInCustomer($orderLinkRequest) || orderGetCreatesOrder($orderLinkRequest);', self::source(self::ORDRE));
            Rec::$customers = array();
        }

        /**
         * PR review: a customer link with an order id whose kundeordnr matches no order (and no ordre_id to fall back on) leaves
         * the page without an order, and the page then creates one for konto_id. The check asks for write exactly then.
         */
        public function testTheCheckAsksForWriteWhenTheLinkCreatesAnOrder(): void
        {
            self::loadHelper();
            Rec::$orders = array(7001 => array('konto_id' => '2', 'kundeordnr' => 'KO-77'), 7002 => array('konto_id' => '5', 'kundeordnr' => ''));
            $creates = function (array $get): bool {
                return \OrderGetWriteRightFixture\orderGetCreatesOrder($get);
            };
            self::assertTrue($creates(array('id' => '7001', 'kundeordnr' => 'none', 'konto_id' => '3')), 'no kundeordnr match: a new order');
            self::assertFalse($creates(array('id' => '7001', 'kundeordnr' => 'none', 'ordre_id' => '7002', 'konto_id' => '3')), 'ordre_id is the order then');
            self::assertFalse($creates(array('id' => '7001', 'kundeordnr' => 'KO-77', 'konto_id' => '3')), 'the kundeordnr order is the order');
            self::assertFalse($creates(array('id' => '7001', 'konto_id' => '3')));
            self::assertFalse($creates(array('id' => '7001', 'kundeordnr' => 'none', 'konto_id' => 'abc')), 'the page only creates for a whole-number konto_id');
            self::assertFalse($creates(array('id' => '7001', 'kundeordnr' => 'none', 'konto_id' => '0')));
            self::assertFalse($creates(array('id' => '7001', 'kundeordnr' => 'none', 'ret_tekst' => '7001', 'konto_id' => '3')), 'the text lookup stops first');
            // Review (Greptile): the page reads the lookup's id with (int), so '0.0' is no lookup and the page creates an order.
            self::assertTrue($creates(array('id' => '0.0', 'ret_tekst' => '1', 'konto_id' => '3')), "'0.0' is no text lookup: a new order");
            self::assertSame(0, self::pageRawOrderId(array('id' => '0.0', 'ret_tekst' => '1', 'konto_id' => '3'), null), 'the page agrees: no order');
            self::assertSame('write', self::declared(array('id' => '0.0', 'ret_tekst' => '1', 'konto_id' => '3'))['level']);
            self::assertTrue((self::permissionBlock(array('id' => '0.0', 'ret_tekst' => '1', 'konto_id' => '3abc', 'kundeordnr' => 'none'))['check']));
            // SST-967: the page reads its id with (int), so an id that is not a number leaves it without an order.
            self::assertTrue($creates(array('id' => 'abc', 'konto_id' => '3')), "'abc' is no order on the page: a new order");
            self::assertFalse($creates(array('id' => 'abc', 'ordre_id' => '7002', 'konto_id' => '3')), 'without a sag_id the ordre_id fallback applies');
            // The page agrees: its own id lines leave it without an order exactly when the check says so.
            foreach (array('7001', 'abc', '9999') as $id) {
                foreach (array(null, '7002') as $ordreId) {
                    foreach (array(null, 'KO-77', 'none') as $kundeordnr) {
                        $get = array_filter(array('id' => $id, 'ordre_id' => $ordreId, 'kundeordnr' => $kundeordnr, 'konto_id' => '3'), fn ($v) => $v !== null);
                        self::assertSame(!self::pageRawOrderId($get, null), $creates($get), (string) json_encode($get));
                        self::assertSame(!self::pageRawOrderId($get, '4'), $creates($get + array('sag_id' => '4')), json_encode($get) . ' sag_id 4');
                    }
                }
            }
            // The page hands the gate the check, and the check asks for write.
            $declared = self::permissionBlock(array('id' => '7001', 'kundeordnr' => 'none', 'konto_id' => '3'));
            self::assertSame('write', $declared['level'], 'a numeric konto_id asks for write anyway (master, #1199)');
            self::assertTrue(($declared['closure'])());
            self::assertFalse((self::permissionBlock(array('id' => '7001', 'kundeordnr' => 'KO-77', 'konto_id' => '2'))['closure'])(), 'own customer, order found: view');
        }

        /**
         * The page's fill-in, lifted from debitor/ordre.php together with the page's own status lookup, and run with the fixture
         * database. Returns the statements sent to db_modify().
         *
         * @param mixed $id The page's raw $id.
         * @param array<string, string> $values Page variables (firmanavn comes from the customer card in the page).
         * @return array<int, string>
         */
        private static function runFill($id, ?string $permission_level, string $method, array $values): array
        {
            self::loadHelper();
            $status = "\$status = null;\n" . self::lift("if (\$id && is_numeric(\$id)) {\n\t\$r = db_fetch_array(db_select(\"SELECT adresser.gruppe,ordrer.status,ordrer.sprog FROM ordrer,adresser WHERE ordrer.id = '\$id' AND adresser.id=ordrer.konto_id\"", "\t\$status = if_isset(\$r, 0, 'status');\n") . "}\n";
            $src = self::source(self::ORDRE);
            $branch = strpos($src, "} elseif (\$status < 3 && \$id && \$firmanavn) {\n");
            self::assertNotFalse($branch, 'the fill-in branch is gone');
            self::assertNotFalse(strpos($src, "\trequire_once __DIR__ . '/orderIncludes/orderCustomerActions.php';\n" . self::FILL_CALL, $branch), 'the branch no longer calls orderFillInCustomer()');
            self::assertLessThan($branch, strpos($src, self::ADMITTED));
            // The branch's own condition, as in the page, around its call of the handler.
            $code = $status . self::ADMITTED . "if (\$status < 3 && \$id && \$firmanavn) {\n" . self::FILL_CALL . "}\n";
            Rec::$writes = array();
            $run = function () use ($code, $id, $permission_level, $method, $values): void {
                $kontonr = $kundeordnr = $firmanavn = $addr1 = $addr2 = $postnr = $bynavn = $land = $kontakt = '';
                $lev_navn = $lev_addr1 = $lev_addr2 = $lev_postnr = $lev_bynavn = $lev_email = $lev_land = $lev_kontakt = '';
                $vis_lev_addr = $betalingsdage = $betalingsbet = $cvrnr = $ean = $momssats = $institution = $email = '';
                $mail_fakt = $phone = $udskriv_til = $notes = $tidspkt = $pbs = $afd = $restordre = '';
                $felt_1 = $felt_2 = $felt_3 = $felt_4 = $felt_5 = '';
                extract($values);
                $_SERVER['REQUEST_METHOD'] = $method;
                eval("namespace OrderGetWriteRightFixture;\n" . $code);
            };
            try {
                $run();
            } finally {
                unset($_SERVER['REQUEST_METHOD']);
            }
            return Rec::$writes;
        }

        /**
         * Codex round 16: the fill-in only runs for a request admitted for write, uses the whole-number order id and escapes the
         * raw customer card values; and the gate's check and the page's fill-in agree for every id form.
         */
        public function testTheFillInOnlyRunsForARequestAdmittedForWrite(): void
        {
            Rec::$customers = array(2 => array('firmanavn' => 'Kunde 2'));
            Rec::$orders = array(
                7001 => array('konto_id' => '2', 'kundeordnr' => '', 'firmanavn' => '', 'status' => '1'),
                7002 => array('konto_id' => '2', 'kundeordnr' => '', 'firmanavn' => 'Kunde 2', 'status' => '1'),
                7003 => array('konto_id' => '2', 'kundeordnr' => '', 'firmanavn' => '', 'status' => '3'),
            );
            $card = array('firmanavn' => 'Kunde 2', 'kontonr' => "K'2", 'phone' => "O'Hara", 'pbs' => "B'S", 'betalingsbet' => 'Netto', 'afd' => 0);
            self::assertSame(array(), self::runFill('7001', null, 'GET', $card), 'admitted for read: nothing is filled in');
            self::assertSame(array(), self::runFill('7001', 'read', 'GET', $card));
            $w = self::runFill('7001', 'write', 'GET', $card);
            self::assertCount(1, $w, 'admitted for write: filled in as before');
            self::assertStringStartsWith("update ordrer set kontonr='K''2',kundeordnr='',firmanavn='Kunde 2',", $w[0]);
            self::assertStringContainsString("phone='O''Hara'", $w[0]);
            self::assertStringContainsString("pbs='B''S'", $w[0]);
            self::assertStringEndsWith("where id = '7001'", $w[0]);
            self::assertCount(1, self::runFill('+7001', 'write', 'GET', $card));
            self::assertCount(1, self::runFill('7001', null, 'POST', $card), 'a POST was checked for write by the gate');
            self::assertSame(array(), self::runFill('7002', 'write', 'GET', $card), 'the order has a firmanavn');
            self::assertSame(array(), self::runFill('7003', 'write', 'GET', $card), 'status 3');
            self::assertSame(array(), self::runFill('7001', 'write', 'GET', array('firmanavn' => '') + $card), 'no customer card name');
            // Side by side, against outcomes written down apart from the check: only the incomplete order 7001 is filled in, in
            // every id form; the check asks for write exactly then, and the fill-in admitted for write fills in exactly then.
            foreach (array('7001', '+7001', ' 7001 ', '007001', '7002', '7003', '7001.0', '0x1B59', '9999') as $id) {
                $get = array('id' => $id, 'konto_id' => '2');
                $expected = (self::ORDER_OF[$id] ?? 0) === 7001;
                self::assertSame($expected, self::moves($get) || self::fills($get), 'check: ' . json_encode($get));
                $filled = self::runFill(self::pageRawOrderId($get, null), 'write', 'GET', $card) !== array();
                self::assertSame($expected, $filled, 'fill-in: ' . json_encode($get));
            }
            Rec::$customers = array();
        }

        /**
         * Merge with SST-967: the page's case check runs before the fill-in of an order without a firmanavn, also for a request
         * admitted for read (master refuses there, before its update), and a refusal stops it before any write. An order that
         * has a firmanavn is not checked there, as on master. The move has the same check just before its call.
         */
        public function testTheCaseCheckRunsBeforeTheFillInAndTheMove(): void
        {
            Rec::$customers = array(2 => array('firmanavn' => 'Kunde 2'));
            Rec::$orders = array(
                7001 => array('konto_id' => '2', 'kundeordnr' => '', 'firmanavn' => '', 'status' => '1'),
                7002 => array('konto_id' => '2', 'kundeordnr' => '', 'firmanavn' => 'Kunde 2', 'status' => '1'),
            );
            $card = array('firmanavn' => 'Kunde 2', 'kontonr' => 'K2');
            try {
                Rec::$caseRefused = array(7001);
                foreach (array('write', null) as $level) {
                    Rec::$caseChecks = array();
                    try {
                        self::runFill(7001, $level, 'GET', $card);
                        self::fail('an order of another case was filled in, level ' . var_export($level, true));
                    } catch (\OrderGetWriteRightFixture\CaseRefused $e) {
                        self::assertSame(array(), Rec::$writes, 'refused before any write');
                        self::assertSame(array(7001), Rec::$caseChecks);
                    }
                }
                Rec::$caseChecks = array();
                self::assertSame(array(), self::runFill(7002, 'write', 'GET', $card), 'the order has a firmanavn');
                self::assertSame(array(), Rec::$caseChecks, 'an order with a firmanavn is not checked there, as on master');
                Rec::$caseRefused = array();
                self::assertCount(1, self::runFill(7001, 'write', 'GET', $card), 'an order of the case is filled in');
                self::assertSame(array(7001), Rec::$caseChecks);
            } finally {
                Rec::$caseRefused = Rec::$caseChecks = array();
                Rec::$customers = array();
            }
            self::assertNotFalse(strpos(self::source(self::ORDRE), self::MOVE_CASE_CHECK . self::MOVE_CALL), 'the case check sits just before the move');
        }

        /** The permission lines read the request with ifset(), so the page loads std_func.php before them and before online.php. */
        public function testStdFuncIsLoadedBeforeThePermissionLines(): void
        {
            $src = self::source(self::ORDRE);
            $block = strpos($src, "\$modulnr = 5;\n");
            $include = strpos($src, "include(__DIR__ . '/../includes/std_func.php');", (int) $block);
            $firstIfset = strpos($src, 'ifset($_GET', (int) $block);
            $online = strpos($src, "include(__DIR__ . '/../includes/online.php');");
            self::assertNotFalse($block);
            self::assertNotFalse($include, 'std_func.php is no longer included at the top of the permission block');
            self::assertNotFalse($firstIfset);
            self::assertNotFalse($online);
            self::assertLessThan($firstIfset, $include);
            self::assertLessThan($online, $include);
            // sag_workflow_refuse() (SST-967) loads it again with include_once inside the function, which is harmless.
            self::assertSame(1, substr_count($src, "\ninclude(\"../includes/std_func.php\");") + substr_count($src, "\ninclude(__DIR__ . '/../includes/std_func.php');"), 'std_func.php is included once at the top level');
        }

        /**
         * Codex round 28: online.php's refusal can only answer 403 while no output has been sent, also with PHP output buffering off.
         * So the page prints nothing before it includes online.php: no inline HTML, no closing tag, no echo or print.
         */
        public function testThePagePrintsNothingBeforeThePermissionGate(): void
        {
            $src = self::source(self::ORDRE);
            $online = strpos($src, "include(__DIR__ . '/../includes/online.php');");
            self::assertNotFalse($online, 'online.php is no longer included with __DIR__');
            $printing = array(T_INLINE_HTML, T_CLOSE_TAG, T_ECHO, T_PRINT, T_OPEN_TAG_WITH_ECHO);
            $found = array();
            foreach (token_get_all(substr($src, 0, (int) $online)) as $token) {
                if (is_array($token) && in_array($token[0], $printing, true)) {
                    $found[] = token_name($token[0]) . ' on line ' . $token[2];
                }
            }
            self::assertSame(array(), $found, 'debitor/ordre.php prints before online.php');
        }

        /** The gate runs the page's check before perm_enforce_request() and before online.php prints the page head. */
        public function testOnlineRunsTheCheckBeforeTheGateAndBeforeAnyOutput(): void
        {
            $src = self::source(self::ONLINE);
            $hook = strpos($src, 'if (isset($permission_level_check) && $permission_level_check instanceof Closure && $permission_level_check()) {');
            self::assertNotFalse($hook, 'the hook is gone');
            $gate = strpos($src, 'perm_enforce_request(', $hook);
            $doctype = strpos($src, 'print "<!DOCTYPE html', $hook);
            self::assertNotFalse($gate);
            self::assertNotFalse($doctype);
            self::assertLessThan($gate, $hook);
            self::assertLessThan($doctype, $gate);
            $end = strpos($src, "\n\t}\n", $hook);
            $block = substr($src, $hook, $end + 3 - $hook);
            $run = function ($permission_level_check) use ($block) {
                $permission_level = null;
                eval($block);
                return $permission_level;
            };
            self::assertSame('write', $run(fn () => true));
            self::assertNull($run(fn () => false));
            self::assertNull($run('phpinfo'), 'a function name is never called');
            self::assertNull($run(null));
        }
    }
}
