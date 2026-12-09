<?php
// 20261207 CL/LH Created (review #1199, Loe4g): lagerreguler() books the lagerstatus row stock_rows_condition() finds.
//
// lagerreguler() (includes/std_func.php) looked its lagerstatus row up by lager = <warehouse> and variant_id = <variant>,
// while its batches, lager/optalling.php's set_warehouse_stock() and the REST API's LagerStatusModel take warehouse 1 to
// include a row saved with lager 0 or NULL, and variant 0 one with variant_id NULL (stock_rows_condition()). For an item
// whose only row was such a row it inserted a second row and booked the whole new stock as bought, so the readers counted
// both rows and the batches held more than the item had.
//
// lagerreguler() and stock_rows_condition() are lifted from the shipped source and run on an in-memory sqlite database that
// returns every value as a string, as pg_fetch_array() does. sync_shop_vare() is a stand-in: no shop is set up here.

namespace Saldi\Tests\LagerregulerStockRow;

use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

function db_select($sql, $source = null) {
    // sqlite has no row locks; the test runs one request.
    return $GLOBALS['lagerregulerDb']->query(preg_replace('/\s+for update\s*$/i', '', $sql));
}

function db_fetch_array($statement) {
    return $statement === false ? false : $statement->fetch(PDO::FETCH_ASSOC);
}

function db_modify($sql, $source = null) {
    $GLOBALS['lagerregulerDb']->exec($sql);
    return "0\tquery accepted";
}

function db_escape_string($text) {
    return str_replace("'", "''", (string) $text);
}

function fefo_order_clause() {
    return 'id';
}

function sync_shop_vare($vare_id, $variant_id, $lager, $mode = 'all') {
    return 'no api';
}

final class LagerregulerStockRowTest extends TestCase
{
    private const STD_FUNC = __DIR__ . '/../../../includes/std_func.php';

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            self::markTestSkipped('pdo_sqlite is required for the isolated stock database.');
        }
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
        $db->exec("CREATE TABLE grupper (id INTEGER PRIMARY KEY, art TEXT, box4 TEXT)");
        $db->exec("CREATE TABLE varer (id INTEGER PRIMARY KEY, beholdning NUMERIC DEFAULT 0)");
        $db->exec("CREATE TABLE variant_varer (id INTEGER PRIMARY KEY, vare_id INTEGER, variant_beholdning NUMERIC DEFAULT 0)");
        $db->exec("CREATE TABLE lagerstatus (id INTEGER PRIMARY KEY AUTOINCREMENT, lager INTEGER, vare_id INTEGER, variant_id INTEGER, beholdning NUMERIC)");
        $db->exec("CREATE TABLE batch_kob (id INTEGER PRIMARY KEY AUTOINCREMENT, vare_id INTEGER, variant_id INTEGER, linje_id INTEGER,
            kobsdate TEXT, fakturadate TEXT, ordre_id INTEGER, antal NUMERIC, pris NUMERIC, rest NUMERIC, lager INTEGER, due_date TEXT)");
        $db->exec("CREATE TABLE batch_salg (id INTEGER PRIMARY KEY AUTOINCREMENT, batch_kob_id INTEGER, vare_id INTEGER, variant_id INTEGER,
            linje_id INTEGER, salgsdate TEXT, fakturadate TEXT, ordre_id INTEGER, antal NUMERIC, pris NUMERIC, lev_nr INTEGER, lager INTEGER)");
        $db->exec("INSERT INTO varer (id, beholdning) VALUES (5, 3)");
        $GLOBALS['lagerregulerDb'] = $db;
        $GLOBALS['db'] = 'lagerreguler_test';
        self::lift();
    }

    private static function lift(): void
    {
        static $lifted = false;
        if ($lifted) {
            return;
        }
        $std = file_get_contents(self::STD_FUNC);
        self::assertNotFalse($std, 'could not read includes/std_func.php');
        $from = strpos($std, 'function stock_rows_condition(');
        $to = strpos($std, "\n\t}\n", (int) $from);
        self::assertNotFalse($from, 'stock_rows_condition() is no longer in includes/std_func.php');
        $code = substr($std, $from, $to + 3 - $from);
        $from = strpos($std, 'function lagerreguler(');
        $to = strpos($std, "\n} #\tendfunc lagerreguler", (int) $from);
        self::assertNotFalse($from, 'lagerreguler() is no longer in includes/std_func.php');
        self::assertNotFalse($to, 'lagerreguler() no longer ends with "} #\tendfunc lagerreguler"');
        $code .= "\n" . substr($std, $from, $to - $from);
        eval('namespace ' . __NAMESPACE__ . '; ' . $code);
        $lifted = true;
    }

    /** @return list<array{lager: ?string, variant_id: ?string, beholdning: string}> */
    private static function rows(): array
    {
        return $GLOBALS['lagerregulerDb']->query('SELECT lager, variant_id, beholdning FROM lagerstatus WHERE vare_id = 5 ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    }

    /** What the batches hold: bought less sold. */
    private static function batchStock(): float
    {
        $db = $GLOBALS['lagerregulerDb'];
        $bought = (float) $db->query('SELECT coalesce(sum(antal), 0) FROM batch_kob WHERE vare_id = 5')->fetchColumn();
        $sold = (float) $db->query('SELECT coalesce(sum(antal), 0) FROM batch_salg WHERE vare_id = 5')->fetchColumn();
        return round($bought - $sold, 3);
    }

    /** @return array<string, array{?int, ?int}> lager, variant_id of the item's only row as it was saved */
    public static function onlyRows(): array
    {
        return [
            'warehouse 0, variant NULL' => [0, null],
            'warehouse NULL, variant 0' => [null, 0],
            'warehouse 1, variant NULL' => [1, null],
        ];
    }

    #[DataProvider('onlyRows')]
    public function testTheItemsOnlyRowIsBookedAndNotDuplicated(?int $lager, ?int $variant): void
    {
        $db = $GLOBALS['lagerregulerDb'];
        $db->prepare('INSERT INTO lagerstatus (lager, vare_id, variant_id, beholdning) VALUES (?, 5, ?, 3)')->execute([$lager, $variant]);
        $db->prepare("INSERT INTO batch_kob (vare_id, variant_id, linje_id, kobsdate, fakturadate, ordre_id, antal, pris, rest, lager)
            VALUES (5, ?, 0, '2026-11-01', '2026-11-01', 0, 3, 10, 3, ?)")->execute([$variant, $lager]);

        lagerreguler(5, 5, 10, 1, '2026-12-07', 0);

        self::assertCount(1, self::rows(), 'a second row was inserted for warehouse 1 and variant 0');
        self::assertEquals(['lager' => '1', 'variant_id' => '0', 'beholdning' => '5'], self::rows()[0]);
        self::assertSame(5.0, self::batchStock(), 'the batches do not hold the new stock');
        self::assertEquals(5, $db->query('SELECT beholdning FROM varer WHERE id = 5')->fetchColumn());

        lagerreguler(5, 1, 10, 1, '2026-12-08', 0);

        self::assertCount(1, self::rows());
        self::assertEquals('1', self::rows()[0]['beholdning']);
        self::assertSame(1.0, self::batchStock());
        self::assertEquals(1, $db->query('SELECT beholdning FROM varer WHERE id = 5')->fetchColumn());
    }

    /** @return array<string, array{float, float}> stock on the older row saved with warehouse 0, stock on the warehouse-1 row */
    public static function twoRows(): array
    {
        return [
            'the stock on the warehouse-1 row' => [0, 7],
            'the stock on both rows' => [3, 7],
        ];
    }

    #[DataProvider('twoRows')]
    public function testAnItemWithAnOldRowAndAWarehouseOneRowEndsAtTheStockSet(float $old, float $canonical): void
    {
        $db = $GLOBALS['lagerregulerDb'];
        $db->prepare('INSERT INTO lagerstatus (lager, vare_id, variant_id, beholdning) VALUES (0, 5, NULL, ?), (1, 5, 0, ?)')->execute([$old, $canonical]);
        $db->prepare("INSERT INTO batch_kob (vare_id, variant_id, linje_id, kobsdate, fakturadate, ordre_id, antal, pris, rest, lager)
            VALUES (5, 0, 0, '2026-11-01', '2026-11-01', 0, ?, 10, ?, 1)")->execute([$old + $canonical, $old + $canonical]);

        lagerreguler(5, 4, 10, 1, '2026-12-07', 0);

        $total = array_sum(array_map(static fn($r) => (float) $r['beholdning'], self::rows()));
        self::assertSame(4.0, $total, 'the rows the readers count do not hold the stock set');
        self::assertSame(4.0, self::batchStock(), 'the batches do not hold the stock set');
        // The warehouse-1 row keeps the stock; the old row is left at 0 as it was saved.
        self::assertEquals([
            ['lager' => '0', 'variant_id' => null, 'beholdning' => '0'],
            ['lager' => '1', 'variant_id' => '0', 'beholdning' => '4'],
        ], self::rows());
    }

    /**
     * lager/varekort.php shows a variant's stock per warehouse and saves it through lagerreguler() on every Gem. It must
     * read the rows lagerreguler() books, or a row saved with warehouse 0 shows 0 and a Gem books its stock out. The page
     * needs a whole ledger to run, so this reads its source.
     */
    public function testTheItemCardReadsAVariantsStockFromTheRowsLagerregulerBooks(): void
    {
        $src = (string) file_get_contents(__DIR__ . '/../../../lager/varekort.php');
        $at = strpos($src, '$variantVarerQty[$x][$l] = 0;');
        self::assertNotFalse($at, "the item card no longer reads a variant's stock per warehouse");
        $read = substr($src, $at, 400);
        self::assertStringContainsString('stock_rows_condition($id, $l, $variantVarerId[$x])', $read);
        self::assertStringContainsString('sum(beholdning)', $read);
    }

    public function testAnotherWarehousesRowIsLeftAlone(): void
    {
        $db = $GLOBALS['lagerregulerDb'];
        $db->exec('INSERT INTO lagerstatus (lager, vare_id, variant_id, beholdning) VALUES (2, 5, 0, 3)');

        lagerreguler(5, 4, 10, 1, '2026-12-07', 0);

        self::assertEquals([
            ['lager' => '2', 'variant_id' => '0', 'beholdning' => '3'],
            ['lager' => '1', 'variant_id' => '0', 'beholdning' => '4'],
        ], self::rows());
        self::assertEquals(7, $db->query('SELECT beholdning FROM varer WHERE id = 5')->fetchColumn());
    }
}
