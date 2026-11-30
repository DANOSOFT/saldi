<?php
// 20261130 CL/MMR MB-178 The GET links that change an order on debitor/ordre.php need write, and links that only show it stay read.
//                 A read-only user is refused when role enforcement is 'deny'; in 'log' mode the request is logged.
//                 debitor/ordre.php prints on include, so the permission block is lifted from the source and run with a test $_GET.
//                 The customer move (konto_id without fokus) is decided by orderGetMovesCustomer() inside online.php's gate (Codex round 1).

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

        /** Runs orderGetMovesCustomer() against Rec::$orders. */
        private static function moves(array $get): bool
        {
            $src = self::source(self::MOVES);
            $at = strpos($src, 'function orderGetMovesCustomer(');
            self::assertNotFalse($at);
            $code = substr($src, $at);
            $code = str_replace('function orderGetMovesCustomer(', 'return function (', $code);
            $code = rtrim($code) . ';';
            foreach (array('db_select', 'db_fetch_array', 'db_escape_string') as $fn) {
                $code = preg_replace('/(?<![\w\\\\>$])' . $fn . '\(/', '\\OrderGetWriteRightFixture\\' . $fn . '(', $code);
            }
            $fn = eval($code);
            return $fn($get);
        }

        public function testTheCheckIsTrueOnlyWhenTheCustomerDiffers(): void
        {
            Rec::$queries = array();
            Rec::$orders = array(7001 => array('konto_id' => '2', 'kundeordnr' => "KO-'77"), 7002 => array('konto_id' => '5', 'kundeordnr' => ''));
            self::assertFalse(self::moves(array('id' => '7001', 'konto_id' => '2')), 'own customer: the case pages');
            self::assertTrue(self::moves(array('id' => '7001', 'konto_id' => '3')));
            self::assertTrue(self::moves(array('ordre_id' => '7001', 'konto_id' => '3')));
            self::assertTrue(self::moves(array('id' => '7002', 'ordre_id' => '7001', 'konto_id' => '5')), 'either order id can be the one moved');
            self::assertFalse(self::moves(array('id' => '7001', 'kundeordnr' => "KO-'77", 'konto_id' => '2')), 'both name order 7001, own customer');
            self::assertTrue(self::moves(array('id' => '7002', 'kundeordnr' => "KO-'77", 'konto_id' => '5')), 'the kundeordnr order is checked too');
            self::assertFalse(self::moves(array('id' => '9999', 'konto_id' => '3')), 'no such order: nothing to move');
            self::assertFalse(self::moves(array('id' => '7001', 'konto_id' => 'abc')), 'the page only moves for a numeric konto_id');
            self::assertFalse(self::moves(array('id' => '7001', 'konto_id' => '0')));
            self::assertFalse(self::moves(array('id' => array('7001'), 'konto_id' => '3')), 'an array id names no order');
            self::assertContains("select konto_id from ordrer where id = '7001'", Rec::$queries, 'the order id is cast to an integer');
            self::assertContains("select max(id) as id from ordrer where kundeordnr = 'KO-''77'", Rec::$queries, 'kundeordnr is escaped');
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
