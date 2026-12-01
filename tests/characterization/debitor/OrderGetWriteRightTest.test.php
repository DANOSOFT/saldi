<?php
// 20261130 CL/MMR MB-178 The GET links that change an order on debitor/ordre.php need write, and links that only show it stay read.
//                 A read-only user is refused when role enforcement is 'deny'; in 'log' mode the request is logged.
//                 debitor/ordre.php prints on include, so the permission block is lifted from the source and run with a test $_GET.
//                 The customer move (konto_id without fokus) is decided by orderGetMovesCustomer() inside online.php's gate (Codex round 1).
//                 Codex round 2: the helper must find the same order as the page, which the test checks against the page's own id lines.
//                 Codex round 3: the move only runs when the gate let the request through for write; only the page's two expected warnings are ignored.

declare(strict_types=1);

namespace OrderGetWriteRightFixture {

    final class Rec
    {
        /** @var array<int, array{konto_id: string, kundeordnr: string}> Orders by id. */
        public static array $orders = array();
        /** @var array<int, string> */
        public static array $queries = array();
    }

    /** Answers the two queries orderGetMovesCustomer() makes from Rec::$orders. */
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
        if (preg_match("/where id = '(\d+)'$/", $qtxt, $m) && isset(Rec::$orders[(int) $m[1]])) {
            return new \ArrayIterator(array(Rec::$orders[(int) $m[1]]));
        }
        return new \ArrayIterator(array());
    }

    function db_fetch_array($q)
    {
        if (!$q instanceof \ArrayIterator || !$q->valid()) {
            return false;
        }
        $row = $q->current();
        $q->next();
        return $row;
    }

    function db_escape_string($value)
    {
        return str_replace("'", "''", (string) $value);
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
        private const ONLINE = __DIR__ . '/../../../includes/online.php';

        private static function source(string $file): string
        {
            $src = file_get_contents($file);
            self::assertNotFalse($src, "could not read $file");
            return (string) $src;
        }

        /**
         * The level the page declares for online.php's gate with this query string, and whether it hands the gate a check.
         *
         * @param array<string, mixed> $get
         * @return array{level: ?string, check: bool}
         */
        private static function declared(array $get): array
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
            $_GET = $get;
            $permission_level = null;
            $permission_level_check = null;
            eval($block);
            return array('level' => $permission_level, 'check' => $permission_level_check instanceof \Closure);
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

        /** konto_id with an order id and no fokus: the level is left to the check, which the gate runs after the database is open. */
        public function testACustomerLinkWithoutFokusHandsTheGateACheck(): void
        {
            $caseQuote = array('sag_id' => '4', 'konto_id' => '2', 'tjek' => '7001', 'id' => '7001', 'returside' => 'sager');
            self::assertSame(array('level' => null, 'check' => true), self::declared($caseQuote));
            self::assertSame(array('level' => null, 'check' => true), self::declared(array('ordre_id' => '7001', 'konto_id' => '3')));
            self::assertFalse(self::declared(array('id' => '7001', 'konto_id' => '3', 'fokus' => 'kontonr'))['check'], 'fokus is decided before online.php');
            self::assertFalse(self::declared(array('kundeordnr' => 'KO-77', 'konto_id' => '3'))['check'], 'no order id: already write');
        }

        /** Loads debitor/orderIncludes/orderGetMovesCustomer.php into the fixture namespace, so its queries reach the stubs. */
        private static function loadHelper(): void
        {
            if (function_exists('OrderGetWriteRightFixture\orderGetMovesCustomer')) {
                return;
            }
            $src = self::source(self::MOVES);
            self::assertStringStartsWith('<?php', $src);
            eval("namespace OrderGetWriteRightFixture;\n" . substr($src, 5));
        }

        /** @param array<string, mixed> $get */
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
         */
        private static function pageOrderId(array $get, $sagId): int
        {
            $src = self::source(self::ORDRE);
            $parts = array(
                "\$id        = if_isset(\$_GET, NULL, 'id');\n",
                "if (empty(\$sag_id)) { #20210715\n\t\$id = if_isset(\$_GET['id']);\n\tif (!\$id) \$id = if_isset(\$_GET['ordre_id']);\n}\n",
                "if (isset(\$_GET['kundeordnr']) && \$_GET['kundeordnr']) { #20200407\n\t\$qtxt = \"select max(id) as id from ordrer where kundeordnr ='\" . db_escape_string(\$_GET['kundeordnr']) . \"'\";\n\t\$r = db_fetch_array(db_select(\$qtxt, __FILE__ . \" linje \" . __LINE__));\n\t\$id = \$r['id'];\n}\n",
                "\nif (!\$id) \$id = if_isset(\$_GET['ordre_id']);\n",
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
            // The page's legacy lines pass $_GET['id'] and $_GET['ordre_id'] by value to if_isset(), which warns when that key
            // is missing. That is today's page behaviour, not part of what is compared, so exactly those two warnings from the
            // lifted lines are let through. Any other warning still reaches PHPUnit.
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
            return (is_scalar($id) && ctype_digit(trim((string) $id)) && (int) $id > 0) ? (int) $id : 0;
        }

        public function testTheHelperFindsTheSameOrderAsThePage(): void
        {
            self::loadHelper();
            Rec::$orders = array(7001 => array('konto_id' => '2', 'kundeordnr' => 'KO-77'), 7002 => array('konto_id' => '5', 'kundeordnr' => ''));
            $values = array(null, '', '0', '7001', '7002', 'abc', array('7001'));
            $numbers = array(null, '', 'KO-77', 'none');
            foreach ($values as $id) {
                foreach ($values as $ordreId) {
                    foreach ($numbers as $kundeordnr) {
                        $get = array_filter(array('id' => $id, 'ordre_id' => $ordreId, 'kundeordnr' => $kundeordnr), function ($v) { return $v !== null; });
                        foreach (array(null, '4') as $sagId) {
                            $label = json_encode($get) . ' sag_id ' . var_export($sagId, true);
                            self::assertSame(self::pageOrderId($get, $sagId), \OrderGetWriteRightFixture\orderGetLinkOrderId($get), $label);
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
         * The customer move runs only for a request the gate admitted for write, so a GET admitted for read cannot move the
         * order even if it changed between the gate's lookup and the move.
         */
        public function testTheMoveOnlyRunsForARequestAdmittedForWrite(): void
        {
            $src = self::source(self::ORDRE);
            $admitted = strpos($src, '$customerMoveAdmitted = (isset($permission_level) && $permission_level === \'write\')');
            $move = strpos($src, "if (\$konto_id && \$r['konto_id'] != \$konto_id && \$customerMoveAdmitted) {");
            $update = strpos($src, "\$qtxt = \"update ordrer set konto_id='\$konto_id'");
            self::assertNotFalse($admitted);
            self::assertNotFalse($move, 'the move must depend on the admitted flag');
            self::assertNotFalse($update);
            self::assertLessThan($move, $admitted);
            self::assertLessThan($update, $move);
            $end = strpos($src, "\n", $move);
            $code = substr($src, $admitted, $end - $admitted) . ' return true; } return false;';
            $run = function ($permission_level, string $method, $stored, $konto_id) use ($code): bool {
                $_SERVER['REQUEST_METHOD'] = $method;
                $r = array('konto_id' => $stored);
                return eval($code);
            };
            self::assertFalse($run(null, 'GET', '5', '3'), 'admitted for read: no move, even when the stored customer now differs');
            self::assertFalse($run('read', 'GET', '5', '3'));
            self::assertTrue($run('write', 'GET', '2', '3'), 'admitted for write: the move runs as before');
            self::assertTrue($run(null, 'POST', '2', '3'), 'a POST was checked for write by the gate');
            self::assertFalse($run('write', 'GET', '3', '3'), 'same customer: nothing to move');
            unset($_SERVER['REQUEST_METHOD']);
        }

        /** The permission lines read the request with ifset(), so the page loads std_func.php before them and before online.php. */
        public function testStdFuncIsLoadedBeforeThePermissionLines(): void
        {
            $src = self::source(self::ORDRE);
            $block = strpos($src, "\$modulnr = 5;\n");
            $include = strpos($src, "include(__DIR__ . '/../includes/std_func.php');", (int) $block);
            $firstIfset = strpos($src, "ifset(\$_GET, 'godkendt')", (int) $block);
            $online = strpos($src, 'include("../includes/online.php");');
            self::assertNotFalse($block);
            self::assertNotFalse($include, 'std_func.php is no longer included at the top of the permission block');
            self::assertNotFalse($firstIfset);
            self::assertNotFalse($online);
            self::assertLessThan($firstIfset, $include);
            self::assertLessThan($online, $include);
            self::assertSame(1, substr_count($src, "includes/std_func.php\")") + substr_count($src, "includes/std_func.php')"), 'std_func.php is included once');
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
            self::assertSame('write', $run(function () { return true; }));
            self::assertNull($run(function () { return false; }));
            self::assertNull($run('phpinfo'), 'a function name is never called');
            self::assertNull($run(null));
        }
    }
}
