<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

// 20261218 CL/ASR Created. The item card showed and saved prices without VAT for a ledger whose chart of accounts changed between two fiscal years (customer report, ssl3).

require_once __DIR__ . '/../support/database/TestDatabase.php';

/**
 * vatPercent() (lager/productCardIncludes/itemVat.php) gives the VAT rate the item card adds to Salgspris when
 * "Vis priser med moms på varekort" (settings items/vatOnItemCard) is on. lager/varekort.php adds it when it shows the
 * card and takes it out again when it saves.
 *
 * Item groups (grupper art VG), accounts (kontoplan) and VAT rates (grupper art SM) have one row per fiscal year.
 * vatPercent() read the item group without the year, so it got the row of the first year, and the account with
 * "order by id desc", so it got the newest year. A ledger that started on the restaurant chart (group 1 on account
 * 1000 Salg restaurant, S1) and later moved to its own chart (group 1 on 1010, and 1000 a heading without VAT) got
 * account 1000 from the newest year: no VAT code, so 0 %. The item list and orders read the year in use and added
 * 25 %, so only the card was wrong.
 *
 * Runs vatPercent() against this class's own fresh tenant, with $regnaar set as includes/online.php sets it.
 */
final class ItemCardVatPercentTest extends TestCase
{
    private static ?TestDatabase $database = null;
    private static bool $connected = false;
    private static string $repoRoot;
    private static string $originalCwd;

    public static function setUpBeforeClass(): void
    {
        $reason = TestDatabase::unavailableReason();
        if ($reason !== null) {
            self::markTestSkipped($reason);
        }
        self::$database = TestDatabase::create(static::class);

        // Before the require below: connect.php's top-level assignments must land in the global scope db_connect() reads.
        global $sqhost, $squser, $sqpass, $sqdb, $db_type, $db_encode, $connection, $db;

        self::$repoRoot = dirname(__DIR__, 3);
        self::$originalCwd = getcwd();
        $_SERVER['REQUEST_URI'] = '/saldi/lager/varekort.php';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        chdir(self::$repoRoot . '/lager');
        ob_start();
        require_once self::$repoRoot . '/includes/connect.php';
        require_once self::$repoRoot . '/includes/std_func.php';
        require_once self::$repoRoot . '/lager/productCardIncludes/itemVat.php';
        ob_end_clean();

        $db = self::$database->name();
        $db_type = 'postgresql';
        $connection = TestDatabase::connect($db);
        self::$connected = true;

        // VAT code S9 = 25 % in both fiscal years.
        self::sql("insert into grupper (beskrivelse, art, kodenr, box2, fiscal_year) values
            ('Salgsmoms 25%', 'SM', 9, '25', 1), ('Salgsmoms 25%', 'SM', 9, '25', 2)");
        // Accounts: 90100 is a sales account in year 1 and a heading without VAT in year 2 (the restaurant chart replaced),
        // 90200 is the sales account of year 2, and 90300 is a sales account in both years.
        self::sql("insert into kontoplan (kontonr, beskrivelse, kontotype, moms, regnskabsaar) values
            (90100, 'Salg restaurant', 'D', 'S9', 1), (90100, 'RESULTATOPGØRELSE', 'H', '', 2),
            (90200, 'Omsætning klip', 'D', 'S9', 2),
            (90300, 'Varesalg', 'D', 'S9', 1), (90300, 'Varesalg', 'D', 'S9', 2)");
        // Group 9001: account 90100 in year 1, 90200 in year 2 (the customer's case). Year 1 is inserted first, as it was created first.
        // Group 9002: VAT-free (box7) from year 2 only.
        // Group 9003: box7 NULL instead of '' in the year in use.
        self::sql("insert into grupper (beskrivelse, art, kodenr, box4, box7, fiscal_year) values
            ('Mad', 'VG', 9001, '90100', '', 1), ('Service', 'VG', 9001, '90200', '', 2),
            ('Varer', 'VG', 9002, '90300', '', 1), ('Varer', 'VG', 9002, '90300', 'on', 2),
            ('Ydelser', 'VG', 9003, '90300', NULL, 2)");
    }

    public static function tearDownAfterClass(): void
    {
        if (!self::$connected) {
            return;
        }
        global $connection;
        pg_close($connection);
        $connection = null;
        self::$connected = false;
        self::$database->release();
        self::$database = null;
        chdir(self::$originalCwd);
    }

    private static function sql(string $qtxt): void
    {
        db_modify($qtxt, __FILE__ . ' linje ' . __LINE__);
    }

    private static function vatPercentIn(int $fiscalYear, int $group)
    {
        global $regnaar;
        $regnaar = $fiscalYear;
        return vatPercent($group);
    }

    public function testAGroupWhoseAccountChangedUsesTheAccountOfTheYearInUse(): void
    {
        // Before the fix: group row of year 1 (account 90100), account row of year 2 (a heading without VAT), so 0.
        self::assertEquals(25, self::vatPercentIn(2, 9001));
        self::assertEquals(25, self::vatPercentIn(1, 9001));
    }

    public function testAGroupThatBecameVatFreeIsVatFreeInThatYearOnly(): void
    {
        // Before the fix: box7!='on' skipped the year 2 row and read year 1, so 25 in both years.
        self::assertEquals(0, self::vatPercentIn(2, 9002));
        self::assertEquals(25, self::vatPercentIn(1, 9002));
    }

    public function testAGroupWithBox7NullIsNotVatFree(): void
    {
        // Before the fix: NULL != 'on' is not true in SQL, so the group was not found and the card added no VAT.
        self::assertEquals(25, self::vatPercentIn(2, 9003));
    }

    public function testAnUnknownGroupGivesZero(): void
    {
        self::assertSame(0, self::vatPercentIn(2, 9999));
    }
}
