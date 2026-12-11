<?php
// 20261130 CL/MMR MB-179 Opening a posted POS sale (pos_ordre.php?id=, a plain GET) must not write the order for a user with read-only POS rights.
//                 varescan() fills a missing ordrer.tidspkt from the posting log when a posted sale is shown.
//                 The time is still shown to everyone; only a user with pos.kasse write stores it on the order.
//
// varescan() is a page function with dozens of globals and includes, so the block is lifted from the shipped source
// and run against sqlite (support/pos_call_sites_database.php). perm_can() is a stub in this namespace, so the
// test does not depend on the role tables or on includes/permissions.php's per-request level cache.

namespace Saldi\Tests\PosPostedSaleTime;

use PDO;
use PHPUnit\Framework\TestCase;

use function Saldi\Tests\PosCallSites\liftBlock;
use function Saldi\Tests\PosCallSites\shipped;

/** Stub of includes/permissions.php perm_can(): the levels come from the test. */
function perm_can(string $key, string $level = 'read'): bool
{
    $GLOBALS['mb179PermCalls'][] = [$key, $level];
    $rank = ['none' => 0, 'read' => 1, 'write' => 2];
    $have = $GLOBALS['mb179PosLevels'][$key] ?? 'none';
    return $rank[$have] >= $rank[$level];
}

function db_select($sql, $source = null)
{
    return \Saldi\Tests\PosCallSites\db_select($sql, $source);
}

function db_fetch_array($statement)
{
    return \Saldi\Tests\PosCallSites\db_fetch_array($statement);
}

function db_modify($sql, $source = null)
{
    return \Saldi\Tests\PosCallSites\db_modify($sql, $source);
}

final class PosPostedSaleTimeReadOnlyTest extends TestCase
{
    private const SALE = 41;

    private PDO $db;

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            self::markTestSkipped('pdo_sqlite is required for the isolated POS fixtures.');
        }
        require_once __DIR__ . '/support/pos_call_sites_database.php';

        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $GLOBALS['posCallSitesDb'] = $this->db;
        $GLOBALS['posCallSitesSql'] = [];
        $GLOBALS['mb179PermCalls'] = [];
        $GLOBALS['mb179PosLevels'] = [];

        $this->db->exec("CREATE TABLE ordrer (id INTEGER PRIMARY KEY, status INTEGER, fakturadate TEXT, tidspkt TEXT)");
        $this->db->exec("CREATE TABLE transaktioner (id INTEGER PRIMARY KEY, ordre_id INTEGER, logtime TEXT)");
        // A booked sale whose time was never stored, with its posting logged at 17:40.
        $this->db->exec("INSERT INTO ordrer (id,status,fakturadate,tidspkt) VALUES (" . self::SALE . ",3,'2026-10-29','')");
        $this->db->exec("INSERT INTO transaktioner (ordre_id,logtime) VALUES (" . self::SALE . ",'17:40:00')");

        self::liftFragment();
    }

    /**
     * posted_sale_time() runs the block as master ships it (includes/permissions.php loaded on every page);
     * posted_sale_time_without_permissions() as on an install without the permission helpers, where perm_can()
     * does not exist.
     */
    private static function liftFragment(): void
    {
        static $lifted = false;
        if ($lifted) {
            return;
        }
        $block = liftBlock(shipped('debitor/func/pos_ordre_itemscan.php'), 'if (!$tidspkt) {');
        $withPermissions = str_replace("function_exists('perm_can')", 'true', $block);
        $withoutPermissions = str_replace("function_exists('perm_can')", 'false', $block);
        $body = '$r = db_fetch_array(db_select("select * from ordrer where id = " . (int) $id)); '
            . '$tidspkt = substr($r[\'tidspkt\'], -5); ';
        eval('namespace ' . __NAMESPACE__ . '; '
            . 'function posted_sale_time($id) { ' . $body . $withPermissions . "\n return \$tidspkt; } "
            . 'function posted_sale_time_without_permissions($id) { ' . $body . $withoutPermissions . "\n return \$tidspkt; }");
        $lifted = true;
    }

    private function storedTime(): string
    {
        return (string)$this->db->query("SELECT tidspkt FROM ordrer WHERE id = " . self::SALE)->fetchColumn();
    }

    private function writes(): array
    {
        return array_values(array_filter($GLOBALS['posCallSitesSql'], static fn($sql) => stripos($sql, 'update ordrer') !== false));
    }

    public function testAReadOnlyPosUserSeesTheTimeButTheOrderIsNotWritten(): void
    {
        $GLOBALS['mb179PosLevels'] = ['pos.kasse' => 'read'];

        self::assertSame('17:40', posted_sale_time(self::SALE), 'the time from the posting log is still shown');
        self::assertSame([], $this->writes(), 'opening the sale wrote the order for a read-only user');
        self::assertSame('', $this->storedTime());
        self::assertContains(['pos.kasse', 'write'], $GLOBALS['mb179PermCalls'], 'the write right for POS decides');
    }

    public function testAUserWithoutPosRightsDoesNotWriteEither(): void
    {
        self::assertSame('17:40', posted_sale_time(self::SALE));
        self::assertSame([], $this->writes());
        self::assertSame('', $this->storedTime());
    }

    public function testAPosUserWithWriteRightsStoresTheTimeAsBefore(): void
    {
        $GLOBALS['mb179PosLevels'] = ['pos.kasse' => 'write'];

        self::assertSame('17:40', posted_sale_time(self::SALE));
        self::assertCount(1, $this->writes());
        self::assertSame('2026-10-29 17:40', $this->storedTime(), 'a user with full POS rights sees no change');
    }

    public function testWithoutThePermissionHelpersTheTimeIsStoredAsBefore(): void
    {
        self::assertSame('17:40', posted_sale_time_without_permissions(self::SALE));
        self::assertSame('2026-10-29 17:40', $this->storedTime());
        self::assertSame([], $GLOBALS['mb179PermCalls'], 'perm_can() is not called where it does not exist');
    }

    public function testTheOrderIdIsAnIntegerInBothStatements(): void
    {
        $GLOBALS['mb179PosLevels'] = ['pos.kasse' => 'write'];

        self::assertSame('17:40', posted_sale_time(self::SALE . "' or '1'='1"));
        $block = array_values(array_filter($GLOBALS['posCallSitesSql'],
            static fn($sql) => stripos($sql, 'transaktioner') !== false || stripos($sql, 'update ordrer') !== false));
        self::assertSame([
            "select logtime from transaktioner where ordre_id = '" . self::SALE . "'",
            "update ordrer set tidspkt = '2026-10-29 17:40' where id = '" . self::SALE . "'",
        ], $block);
    }

    public function testAStoredTimeIsShownAndNothingIsWritten(): void
    {
        $GLOBALS['mb179PosLevels'] = ['pos.kasse' => 'write'];
        $this->db->exec("UPDATE ordrer SET tidspkt = '10:33' WHERE id = " . self::SALE);

        self::assertSame('10:33', posted_sale_time(self::SALE));
        self::assertSame([], $this->writes());
    }
}
