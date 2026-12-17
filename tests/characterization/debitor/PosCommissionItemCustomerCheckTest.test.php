<?php
// 20261217 CL/MMR SST-1020 Created (Codex round 1: consumer test for the POS check in debitor/func/pos_ordre_itemscan.php).
//
// When the till scans a kommission item (kb/kn, a 3-character shop code and the customer's account number) with sales
// price 0 and a cost price below 1, varescan() checks that the customer exists and alerts «Varenr ... er ikke
// tilknyttet en kunde» when not. It read the account as the 4 bytes from position 5, so kbsil10000 was checked
// against customer 1000, a shop code with ø moved the start (kbsø110000 → 110000), and kbsøl20000 was not checked.
// It now reads the account with commissionItemNoAccount().
//
// varescan() is a page function with dozens of globals and includes, so the block is lifted from the shipped source
// and run against sqlite (support/pos_call_sites_database.php), as PosPostedSaleTimeReadOnlyTest does.

namespace Saldi\Tests\PosCommissionItemCheck;

use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function Saldi\Tests\PosCallSites\liftBlock;
use function Saldi\Tests\PosCallSites\shipped;

function db_select($sql, $source = null)
{
    return \Saldi\Tests\PosCallSites\db_select($sql, $source);
}

function db_fetch_array($statement)
{
    return \Saldi\Tests\PosCallSites\db_fetch_array($statement);
}

function db_escape_string($qtext)
{
    return \Saldi\Tests\PosCallSites\db_escape_string($qtext);
}

function alert($message)
{
    \Saldi\Tests\PosCallSites\alert($message);
}

final class PosCommissionItemCustomerCheckTest extends TestCase
{
    private PDO $db;

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            self::markTestSkipped('pdo_sqlite is required for the isolated POS fixtures.');
        }
        require_once __DIR__ . '/support/pos_call_sites_database.php';
        require_once __DIR__ . '/../../../includes/commissionAccountNo.php';

        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $GLOBALS['posCallSitesDb'] = $this->db;
        $GLOBALS['posCallSitesSql'] = [];
        $GLOBALS['posCallSitesAlerts'] = [];

        $this->db->exec("CREATE TABLE varer (id INTEGER PRIMARY KEY, varenr TEXT, salgspris REAL, kostpris REAL)");
        $this->db->exec("CREATE TABLE adresser (id INTEGER PRIMARY KEY, art TEXT, kontonr TEXT)");
        // Customers 1000 and 10000 exist; 110000, 20000 and 99999 do not.
        $this->db->exec("INSERT INTO adresser (art, kontonr) VALUES ('D', '1000'), ('D', '10000')");
        foreach (['kbsil10000', 'knsil10000', 'kbab110000', 'kbsø110000', 'kbsøl10000', 'kbsøl20000', 'kbsil99999'] as $varenr) {
            $this->db->exec("INSERT INTO varer (varenr, salgspris, kostpris) VALUES ('$varenr', 0, 0.6)");
        }
        $this->db->exec("INSERT INTO varer (varenr, salgspris, kostpris) VALUES ('kbsil20000', 50, 0.6)");

        self::liftFragment();
    }

    private static function liftFragment(): void
    {
        static $lifted = false;
        if ($lifted) {
            return;
        }
        $block = liftBlock(shipped('debitor/func/pos_ordre_itemscan.php'), '$itemAccount = commissionItemNoAccount($varenr_ny);');
        eval('namespace ' . __NAMESPACE__ . '; function commission_item_check($varenr_ny) { ' . $block . "\n }");
        $lifted = true;
    }

    /** @return array<string, array{string, string}> case => [varenr, the customer the check looks up] */
    public static function existingCustomers(): array
    {
        return [
            'used, 5 digits'                 => ['kbsil10000', '10000'],
            'new, 5 digits'                  => ['knsil10000', '10000'],
            'shop code ending in a digit'    => ['kbab110000', '10000'],
            'multibyte shop code with digit' => ['kbsø110000', '10000'],
            'multibyte shop code'            => ['kbsøl10000', '10000'],
        ];
    }

    #[DataProvider('existingCustomers')]
    public function test_the_check_looks_up_the_customer_in_the_item_number(string $varenr, string $account): void
    {
        commission_item_check($varenr);

        $this->assertContains("select id from adresser where art = 'D' and kontonr = '$account'", $GLOBALS['posCallSitesSql']);
        $this->assertSame([], $GLOBALS['posCallSitesAlerts'], 'the customer exists, so no alert');
    }

    /** @return array<string, array{string}> */
    public static function missingCustomers(): array
    {
        return [
            'plain shop code'     => ['kbsil99999'],
            'multibyte shop code' => ['kbsøl20000'],
        ];
    }

    #[DataProvider('missingCustomers')]
    public function test_an_item_of_a_customer_that_does_not_exist_is_reported(string $varenr): void
    {
        commission_item_check($varenr);

        $this->assertSame(["Varenr $varenr er ikke tilknyttet en kunde"], $GLOBALS['posCallSitesAlerts']);
    }

    public function test_an_item_with_a_sales_price_is_not_checked(): void
    {
        commission_item_check('kbsil20000');

        $this->assertSame([], $GLOBALS['posCallSitesAlerts']);
        $this->assertCount(1, $GLOBALS['posCallSitesSql'], 'only the item is read');
    }

    public function test_an_item_that_is_not_a_kommission_item_is_not_checked(): void
    {
        commission_item_check('VARE10000');

        $this->assertSame([], $GLOBALS['posCallSitesSql']);
        $this->assertSame([], $GLOBALS['posCallSitesAlerts']);
    }
}
