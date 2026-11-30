<?php
// 20261130 CL/MMR MB-178 The GET links that change an order on debitor/ordre.php need write, so a read-only user is refused when
//                 role enforcement is 'deny' (and logged in 'log' mode). Links that only show the order stay read.
//                 debitor/ordre.php prints on include, so the permission block is lifted from the source and run with a test $_GET.

declare(strict_types=1);

namespace Saldi\Tests\DebtorOrderGetWriteRight;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OrderGetWriteRightTest extends TestCase
{
    private const ORDRE = __DIR__ . '/../../../debitor/ordre.php';

    private static function source(): string
    {
        $src = file_get_contents(self::ORDRE);
        self::assertNotFalse($src, 'could not read debitor/ordre.php');
        return (string) $src;
    }

    /**
     * The level the page declares for online.php's gate with this query string.
     *
     * @param array<string, mixed> $get
     */
    private static function declaredLevel(array $get): ?string
    {
        $src = self::source();
        $at = strpos($src, "\$modulnr = 5;\n");
        self::assertNotFalse($at, 'the permission block no longer starts at $modulnr = 5;');
        $close = "\n\t\$permission_level = 'write';\n}\n";
        $end = strpos($src, $close, $at);
        self::assertNotFalse($end, 'the permission block no longer ends with the write declaration');
        $block = substr($src, $at, $end + strlen($close) - $at);
        self::assertStringNotContainsString('db_', $block, 'the block runs before online.php and must not query');
        $_GET = $get;
        $permission_level = null;
        eval($block);
        return $permission_level;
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
        self::assertSame('write', self::declaredLevel($get));
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function readLinks(): array
    {
        return array(
            'open an order'                  => array(array('id' => '7001')),
            'open from the order list'       => array(array('id' => '7001', 'returside' => 'ordreliste.php', 'tjek' => '7001')),
            'open a case quote'              => array(array('sag_id' => '4', 'konto_id' => '2', 'tjek' => '7001', 'id' => '7001', 'returside' => 'sager')),
            'open by kundeordnr'             => array(array('kundeordnr' => 'KO-77')),
            'text lookup'                    => array(array('id' => '7001', 'ret_tekst' => '7001')),
            'item lookup sort'               => array(array('id' => '7001', 'sort' => 'varenr', 'fokus' => 'vare0', 'funktion' => 'vareOpslag')),
            'card payment declined'          => array(array('id' => '7001', 'godkendt' => 'afvist')),
            'blank new order'                => array(array()),
        );
    }

    /** @param array<string, mixed> $get */
    #[DataProvider('readLinks')]
    public function testALinkThatOnlyShowsTheOrderStaysRead(array $get): void
    {
        self::assertNull(self::declaredLevel($get));
    }

    /**
     * A konto_id with an order id and no fokus moves the order only when the customer differs (the case pages send the order's
     * own customer), so that write is checked where the move happens, before the update.
     */
    public function testMovingTheOrderToAnotherCustomerIsCheckedBeforeTheUpdate(): void
    {
        $src = self::source();
        $move = strpos($src, "if (\$konto_id && \$r['konto_id'] != \$konto_id) {");
        self::assertNotFalse($move, 'the customer move is gone');
        $check = strpos($src, "perm_enforce_request(null, 'write', false, (int) \$modulnr);", $move);
        $update = strpos($src, "\$qtxt = \"update ordrer set konto_id='\$konto_id'", $move);
        self::assertNotFalse($check, 'the move must ask for write');
        self::assertNotFalse($update);
        self::assertLessThan($update, $check, 'the write check must come before the update');
        self::assertSame(1, substr_count($src, "perm_enforce_request(null, 'write', false, (int) \$modulnr);"));
    }
}
